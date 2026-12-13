<?php

namespace App\Services\Website;

use App\Models\AdmissionInvoiceHeadAllocation;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Strictly read-only, single-student Fee Invoices & Payment Receipts projection
 * for the Website Student Portal.
 *
 * CRITICAL SAFETY INVARIANT:
 * Never invokes `$invoice->feeSetup()` on Admission Invoices (`isAdmissionInvoice()` / `isAdmissionInvoiceNumber()`),
 * eliminating any risk of `HistoricalSnapshotCorruptException`.
 */
class StudentPortalFeeService
{
    private const TIMEZONE = 'Asia/Dhaka';

    /**
     * @return array<string, mixed>
     */
    public function getFeesData(Student $student): array
    {
        $today = Carbon::now(self::TIMEZONE)->toDateString();

        $invoices = FeeInvoice::query()
            ->where('student_id', $student->id)
            ->where('status', '!=', 'Cancelled')
            ->with([
                'admissionFeeStructure:id,structure_name',
                'admissionHeadAllocations:id,fee_invoice_id,fee_category_name_snapshot,head_name_snapshot,net_amount,allocated_paid_amount,due_amount,sort_order',
            ])
            ->orderByDesc('id')
            ->get();

        // Batch-load FeeSetup ONLY for non-admission invoices (zero N+1, zero withDefault snapshot triggers)
        $setupIds = $invoices
            ->filter(fn (FeeInvoice $inv): bool => !$this->isAdmission($inv) && !empty($inv->fee_setup_id))
            ->pluck('fee_setup_id')
            ->unique()
            ->values()
            ->all();

        /** @var Collection<int, FeeSetup> $feeSetupsById */
        $feeSetupsById = empty($setupIds)
            ? collect()
            : FeeSetup::query()
                ->with('category:id,name')
                ->whereIn('id', $setupIds)
                ->get(['id', 'fee_category_id', 'fee_month'])
                ->keyBy('id');

        $mappedInvoices = [];
        $invoiceMetaById = [];

        $totalBilled = 0.0;
        $totalDiscount = 0.0;
        $totalLateFine = 0.0;
        $totalPaid = 0.0;
        $totalDue = 0.0;
        $paidCount = 0;
        $partialCount = 0;
        $unpaidCount = 0;
        $overdueCount = 0;

        foreach ($invoices as $invoice) {
            $isAdmission = $this->isAdmission($invoice);
            $setup = (!$isAdmission && !empty($invoice->fee_setup_id))
                ? $feeSetupsById->get((int) $invoice->fee_setup_id)
                : null;

            $title = $this->resolveInvoiceTitle($invoice, $setup, $isAdmission);
            $type = $this->resolveInvoiceType($title, $isAdmission);
            [$billingMonth, $billingMonthLabel, $sortPeriod] = $this->resolveBillingPeriod($invoice, $setup, $isAdmission);
            $dueDate = $this->normalizeDate($invoice->due_date);

            $baseAmount = round((float) ($invoice->amount ?? 0), 2);
            $discount = round((float) ($invoice->discount ?? 0), 2);
            $lateFine = round((float) $invoice->fineAmountDecimal(), 2);
            $netPayable = round((float) $invoice->totalPayableAmount(), 2);
            $paidAmount = round((float) ($invoice->paid_amount ?? 0), 2);
            $dueAmount = round(max(0.0, (float) ($invoice->due_amount ?? 0)), 2);

            $status = $this->resolveInvoiceStatus($invoice, $dueAmount, $dueDate, $today);

            $totalBilled += $netPayable;
            $totalDiscount += $discount;
            $totalLateFine += $lateFine;
            $totalPaid += $paidAmount;
            $totalDue += $dueAmount;

            match ($status) {
                'Paid'    => $paidCount++,
                'Partial' => $partialCount++,
                'Overdue' => (function () use (&$unpaidCount, &$overdueCount): void {
                    $unpaidCount++;
                    $overdueCount++;
                })(),
                default   => $unpaidCount++,
            };

            $heads = [];
            if ($isAdmission && $invoice->relationLoaded('admissionHeadAllocations')) {
                $heads = $invoice->admissionHeadAllocations
                    ->map(static fn (AdmissionInvoiceHeadAllocation $h): array => [
                        'headName'     => trim((string) ($h->head_name_snapshot ?: $h->fee_category_name_snapshot)),
                        'categoryName' => trim((string) $h->fee_category_name_snapshot),
                        'netAmount'    => round((float) ($h->net_amount ?? 0), 2),
                        'paidAmount'   => round((float) ($h->allocated_paid_amount ?? 0), 2),
                        'dueAmount'    => round(max(0.0, (float) ($h->due_amount ?? 0)), 2),
                    ])
                    ->values()
                    ->all();
            }

            $invoiceNo = trim((string) $invoice->invoice_no);
            $invoiceMetaById[(int) $invoice->id] = [
                'invoiceNo' => $invoiceNo,
                'title'     => $title,
            ];

            $mappedInvoices[] = [
                'invoiceNo'         => $invoiceNo,
                'title'             => $title,
                'type'              => $type,
                'billingMonth'      => $billingMonth,
                'billingMonthLabel' => $billingMonthLabel,
                'dueDate'           => $dueDate,
                'baseAmount'        => $baseAmount,
                'lateFine'          => $lateFine,
                'discount'          => $discount,
                'netPayable'        => $netPayable,
                'paidAmount'        => $paidAmount,
                'dueAmount'         => $dueAmount,
                'status'            => $status,
                'heads'             => $heads,
                '_sortPeriod'       => $sortPeriod,
                '_sortId'           => (int) $invoice->id,
            ];
        }

        usort($mappedInvoices, static function (array $a, array $b): int {
            $periodCmp = strcmp($b['_sortPeriod'], $a['_sortPeriod']);
            if ($periodCmp !== 0) {
                return $periodCmp;
            }

            return $b['_sortId'] <=> $a['_sortId'];
        });

        $cleanInvoices = array_map(static function (array $item): array {
            unset($item['_sortPeriod'], $item['_sortId']);

            return $item;
        }, $mappedInvoices);

        $receipts = $this->buildReceipts($student, $invoiceMetaById);

        return [
            'summary' => [
                'totalBilled'   => round($totalBilled, 2),
                'totalDiscount' => round($totalDiscount, 2),
                'totalLateFine' => round($totalLateFine, 2),
                'totalPaid'     => round($totalPaid, 2),
                'totalDue'      => round($totalDue, 2),
                'currency'      => 'BDT',
                'paidCount'     => $paidCount,
                'partialCount'  => $partialCount,
                'unpaidCount'   => $unpaidCount,
                'overdueCount'  => $overdueCount,
            ],
            'invoices' => $cleanInvoices,
            'receipts' => $receipts,
        ];
    }

    /**
     * Lightweight fee summary for `/api/v1/website/student/me`.
     * Never calls `$invoice->feeSetup()`.
     *
     * @return array{
     *     totalBilled: float,
     *     totalDiscount: float,
     *     totalLateFine: float,
     *     totalPaid: float,
     *     totalDue: float,
     *     currency: string
     * }
     */
    public function getDueSummary(Student $student): array
    {
        $rows = FeeInvoice::query()
            ->where('student_id', $student->id)
            ->where('status', '!=', 'Cancelled')
            ->get(['net_amount', 'discount', 'fine_amount', 'paid_amount', 'due_amount']);

        $totalBilled = 0.0;
        $totalDiscount = 0.0;
        $totalLateFine = 0.0;
        $totalPaid = 0.0;
        $totalDue = 0.0;

        foreach ($rows as $row) {
            $fine = round((float) $row->fineAmountDecimal(), 2);
            $net = round((float) ($row->net_amount ?? 0), 2);
            $totalBilled += $net + $fine;
            $totalDiscount += round((float) ($row->discount ?? 0), 2);
            $totalLateFine += $fine;
            $totalPaid += round((float) ($row->paid_amount ?? 0), 2);
            $totalDue += round(max(0.0, (float) ($row->due_amount ?? 0)), 2);
        }

        return [
            'totalBilled'   => round($totalBilled, 2),
            'totalDiscount' => round($totalDiscount, 2),
            'totalLateFine' => round($totalLateFine, 2),
            'totalPaid'     => round($totalPaid, 2),
            'totalDue'      => round($totalDue, 2),
            'currency'      => 'BDT',
        ];
    }

    /**
     * @param  array<int, array{invoiceNo: string, title: string}>  $invoiceMetaById
     * @return list<array<string, mixed>>
     */
    private function buildReceipts(Student $student, array $invoiceMetaById): array
    {
        $payments = FeePayment::query()
            ->where('student_id', $student->id)
            ->where('status', 'Active')
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->get([
                'id',
                'receipt_no',
                'fee_invoice_id',
                'paid_amount',
                'fine_amount',
                'payment_date',
                'payment_method',
                'note',
                'created_at',
            ]);

        if ($payments->isEmpty()) {
            return [];
        }

        // Resolve any referenced invoice belonging to THIS student that was absent from active invoice map
        $missingInvoiceIds = $payments
            ->pluck('fee_invoice_id')
            ->filter(fn ($id): bool => !empty($id) && !isset($invoiceMetaById[(int) $id]))
            ->unique()
            ->values()
            ->all();

        if (!empty($missingInvoiceIds)) {
            $extraInvoices = FeeInvoice::query()
                ->where('student_id', $student->id)
                ->whereIn('id', $missingInvoiceIds)
                ->get(['id', 'invoice_no']);
            foreach ($extraInvoices as $extra) {
                $invoiceMetaById[(int) $extra->id] = [
                    'invoiceNo' => trim((string) $extra->invoice_no),
                    'title'     => 'School Fee',
                ];
            }
        }

        // Consolidate bulk payment rows by master receipt number
        $grouped = [];
        foreach ($payments as $payment) {
            $masterNo = FeePayment::extractMasterReceiptNo($payment->receipt_no);
            if (!isset($grouped[$masterNo])) {
                $grouped[$masterNo] = [
                    'receiptNo'         => $masterNo,
                    'paidAt'            => $this->formatPaidAtIso($payment),
                    'paidDateFormatted' => $this->formatPaidDateDisplay($payment),
                    'paymentMethod'     => trim((string) ($payment->payment_method ?: 'Cash')),
                    'totalAmount'       => 0.0,
                    'fineAmount'        => 0.0,
                    'remarks'           => $this->sanitizeReceiptRemarks($payment->note),
                    'items'             => [],
                ];
            }

            $paid = round((float) ($payment->paid_amount ?? 0), 2);
            $fine = round((float) $payment->fineAmountDecimal(), 2);
            $grouped[$masterNo]['totalAmount'] = round($grouped[$masterNo]['totalAmount'] + $paid, 2);
            $grouped[$masterNo]['fineAmount'] = round($grouped[$masterNo]['fineAmount'] + $fine, 2);

            if ($grouped[$masterNo]['remarks'] === null) {
                $grouped[$masterNo]['remarks'] = $this->sanitizeReceiptRemarks($payment->note);
            }

            $meta = $invoiceMetaById[(int) ($payment->fee_invoice_id ?? 0)] ?? null;
            $grouped[$masterNo]['items'][] = [
                'invoiceNo'  => $meta['invoiceNo'] ?? 'N/A',
                'title'      => $meta['title'] ?? 'School Fee',
                'amountPaid' => $paid,
            ];
        }

        return array_values($grouped);
    }

    private function isAdmission(FeeInvoice $invoice): bool
    {
        return $invoice->isAdmissionInvoice() || $invoice->isAdmissionInvoiceNumber();
    }

    private function resolveInvoiceTitle(FeeInvoice $invoice, ?FeeSetup $setup, bool $isAdmission): string
    {
        if ($isAdmission) {
            $structureName = trim((string) ($invoice->admissionFeeStructure?->structure_name ?? ''));
            if ($structureName !== '') {
                return $structureName;
            }

            if ($invoice->relationLoaded('admissionHeadAllocations')) {
                $firstAlloc = $invoice->admissionHeadAllocations->first();
                $snapshotName = trim((string) ($firstAlloc?->fee_category_name_snapshot ?: $firstAlloc?->head_name_snapshot ?: ''));
                if ($snapshotName !== '') {
                    return $snapshotName;
                }
            }

            return 'Admission Fee';
        }

        $categoryName = trim((string) ($setup?->category?->name ?? ''));

        return $categoryName !== '' ? $categoryName : 'School Fee';
    }

    private function resolveInvoiceType(string $title, bool $isAdmission): string
    {
        if ($isAdmission) {
            return 'admission';
        }

        $lower = strtolower($title);
        if (str_contains($lower, 'admission')) {
            return 'admission';
        }
        if (str_contains($lower, 'exam')) {
            return 'exam';
        }
        if (str_contains($lower, 'monthly') || str_contains($lower, 'tuition')) {
            return 'monthly';
        }

        return 'other';
    }

    /**
     * Safely resolve `[billingMonth, billingMonthLabel, sortKey]` without ever invoking `$invoice->feeSetup()`.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function resolveBillingPeriod(FeeInvoice $invoice, ?FeeSetup $setup, bool $isAdmission): array
    {
        $parsed = FeeInvoice::extractYearMonthFromInvoiceNo($invoice->invoice_no);
        if ($parsed !== null) {
            $ym = $parsed['year'] . '-' . $parsed['month'];
            $label = $isAdmission
                ? 'One Time'
                : $this->formatYearMonthLabel((int) $parsed['year'], (int) $parsed['month']);

            return [$ym, $label, $ym];
        }

        if ($isAdmission) {
            $fallbackDate = $this->normalizeDate($invoice->due_date)
                ?? $this->normalizeDate($invoice->created_at)
                ?? Carbon::now(self::TIMEZONE)->toDateString();
            $ym = substr($fallbackDate, 0, 7);

            return [$ym, 'One Time', $ym];
        }

        $setupMonth = trim((string) ($setup?->fee_month ?? ''));
        $monthNum = $setupMonth !== '' ? Student::resolveMonthNumber($setupMonth) : null;
        $refDate = $this->normalizeDate($invoice->due_date)
            ?? $this->normalizeDate($invoice->created_at)
            ?? Carbon::now(self::TIMEZONE)->toDateString();
        $year = (int) substr($refDate, 0, 4);

        if ($monthNum !== null) {
            $ym = sprintf('%04d-%02d', $year, (int) $monthNum);

            return [$ym, $this->formatYearMonthLabel($year, (int) $monthNum), $ym];
        }

        $ym = substr($refDate, 0, 7);
        $lowerSetup = strtolower($setupMonth);
        if (in_array($lowerSetup, ['one time', 'one_time', 'yearly'], true)) {
            return [$ym, ucwords(str_replace('_', ' ', $lowerSetup)), $ym];
        }

        return [$ym, $this->formatYearMonthLabel($year, (int) substr($ym, 5, 2)), $ym];
    }

    private function formatYearMonthLabel(int $year, int $month): string
    {
        if ($month >= 1 && $month <= 12) {
            return Carbon::createFromDate($year, $month, 1, self::TIMEZONE)->format('F Y');
        }

        return (string) $year;
    }

    private function resolveInvoiceStatus(
        FeeInvoice $invoice,
        float $dueAmount,
        ?string $dueDate,
        string $today
    ): string {
        if ($invoice->isZeroPayableWaived()) {
            return 'Paid';
        }

        $rawStatus = (string) ($invoice->status ?? 'Unpaid');
        if ($rawStatus === 'Paid' || $dueAmount <= 0.0) {
            return 'Paid';
        }

        if ($rawStatus === 'Partial') {
            return 'Partial';
        }

        if ($dueDate !== null && $dueDate < $today) {
            return 'Overdue';
        }

        return 'Unpaid';
    }

    private function formatPaidAtIso(FeePayment $payment): string
    {
        $dateStr = $this->normalizeDate($payment->payment_date);
        if ($dateStr !== null) {
            try {
                if ($payment->created_at instanceof \DateTimeInterface) {
                    $created = Carbon::instance($payment->created_at)->timezone(self::TIMEZONE);
                    if ($created->toDateString() === $dateStr) {
                        return $created->toIso8601String();
                    }
                }

                return Carbon::createFromFormat('Y-m-d', $dateStr, self::TIMEZONE)
                    ->startOfDay()
                    ->toIso8601String();
            } catch (\Throwable) {
                // Fall through
            }
        }

        return Carbon::now(self::TIMEZONE)->toIso8601String();
    }

    private function formatPaidDateDisplay(FeePayment $payment): string
    {
        $dateStr = $this->normalizeDate($payment->payment_date);
        if ($dateStr !== null) {
            try {
                return Carbon::createFromFormat('Y-m-d', $dateStr, self::TIMEZONE)->format('d M Y');
            } catch (\Throwable) {
                return $dateStr;
            }
        }

        return Carbon::now(self::TIMEZONE)->format('d M Y');
    }

    /**
     * Strip URLs, emails, phone numbers, and internal staff tokens from receipt notes.
     */
    private function sanitizeReceiptRemarks(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }

        $clean = trim(preg_replace('/\s+/', ' ', strip_tags($raw)) ?? '');
        if ($clean === '') {
            return null;
        }

        // Drop notes containing URLs, internal paths, emails, or staff/admin markers
        if (
            preg_match('#https?://|/admin|/pos|@|\b01[3-9]\d{8}\b|internal|staff\s*note#i', $clean) === 1
        ) {
            return null;
        }

        return mb_substr($clean, 0, 160);
    }

    private function normalizeDate(mixed $raw): ?string
    {
        if ($raw instanceof \DateTimeInterface) {
            return $raw->format('Y-m-d');
        }

        $str = trim((string) ($raw ?? ''));
        if ($str === '') {
            return null;
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $str, $m) === 1) {
            return $m[1];
        }

        try {
            return Carbon::parse($str, self::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
