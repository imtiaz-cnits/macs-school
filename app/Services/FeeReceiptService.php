<?php

namespace App\Services;

use App\Helpers\NumberToWords;
use App\Models\AdmissionInvoiceHeadAllocation;
use App\Models\AdmissionPaymentHeadAllocation;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Shared read-only presenter and BCMath aggregator for Single Invoice POS,
 * A5 Master Receipts, and Bulk Individual POS Slips across both
 * Multi-Head Admission Packages and Legacy Fee Invoices.
 */
class FeeReceiptService
{
    private const MONTH_ORDER_MAP = [
        'january' => 1,
        'february' => 2,
        'march' => 3,
        'april' => 4,
        'may' => 5,
        'june' => 6,
        'july' => 7,
        'august' => 8,
        'september' => 9,
        'october' => 10,
        'november' => 11,
        'december' => 12,
    ];

    public function admissionTablesAvailable(): bool
    {
        return Schema::hasTable('admission_fee_structures')
            && Schema::hasTable('admission_invoice_head_allocations')
            && Schema::hasTable('admission_payment_head_allocations');
    }

    /**
     * Eager-load graph required for Single Invoice POS receipts.
     *
     * @return array<int, string>
     */
    public function invoiceReceiptRelations(): array
    {
        $relations = [
            'student.schoolClass',
            'student.section',
            'student.sessionYear',
            'student.branch',
            'feeSetup.category',
            'user',
            'payments.collector',
            'payments.reversedBy',
        ];

        if ($this->admissionTablesAvailable()) {
            $relations = array_merge($relations, [
                'branch',
                'sessionYear',
                'admissionFeeStructure',
                'admissionHeadAllocations.category',
                'payments.admissionHeadAllocations',
            ]);
        }

        return $relations;
    }

    /**
     * Eager-load graph required for Master Receipts and Bulk Individual POS Slips.
     *
     * @return array<int, string>
     */
    public function masterPaymentRelations(): array
    {
        $relations = [
            'invoice.student.schoolClass',
            'invoice.student.section',
            'invoice.student.sessionYear',
            'invoice.student.branch',
            'invoice.feeSetup.category',
            'invoice.user',
            'invoice.payments.collector',
            'invoice.payments.reversedBy',
            'student.schoolClass',
            'student.section',
            'student.sessionYear',
            'student.branch',
            'collector',
            'reversedBy',
        ];

        if ($this->admissionTablesAvailable()) {
            $relations = array_merge($relations, [
                'invoice.branch',
                'invoice.sessionYear',
                'invoice.admissionFeeStructure',
                'invoice.admissionHeadAllocations.category',
                'admissionHeadAllocations',
            ]);
        }

        return $relations;
    }

    /**
     * Fetch all payments strictly matching a master receipt or exact child receipt
     * without LIKE wildcard exposure or prefix collision.
     *
     * @return Collection<int, FeePayment>
     */
    public function fetchPaymentsForMasterReceipt(string $receiptNo): Collection
    {
        return FeePayment::with($this->masterPaymentRelations())
            ->forMasterReceipt($receiptNo)
            ->orderBy('id', 'asc')
            ->get()
            ->filter(fn (FeePayment $payment): bool => $payment->belongsToMasterReceipt($receiptNo))
            ->values();
    }

    /**
     * Fetch selected payments by ID with full receipt eager loads.
     *
     * @param  array<int, int|string>  $paymentIds
     * @return Collection<int, FeePayment>
     */
    public function fetchPaymentsByIds(array $paymentIds): Collection
    {
        $cleanIds = collect($paymentIds)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        if (empty($cleanIds)) {
            return collect();
        }

        return FeePayment::with($this->masterPaymentRelations())
            ->whereIn('id', $cleanIds)
            ->orderBy('id', 'asc')
            ->get();
    }

    /**
     * Sort payment lines deterministically across Legacy Monthly, Non-Monthly,
     * and Multi-Head Admission Invoices without triggering HistoricalSnapshotCorruptException.
     *
     * @param  Collection<int, FeePayment>  $payments
     * @return Collection<int, FeePayment>
     */
    public function sortPaymentsForReceipt(Collection $payments): Collection
    {
        return $payments->sort(function (FeePayment $a, FeePayment $b): int {
            $monthA = $this->resolvePaymentSortMonthOrder($a);
            $monthB = $this->resolvePaymentSortMonthOrder($b);
            if ($monthA !== $monthB) {
                return $monthA <=> $monthB;
            }

            $catA = $this->resolvePaymentSortLabel($a);
            $catB = $this->resolvePaymentSortLabel($b);
            $catCmp = strcasecmp($catA, $catB);
            if ($catCmp !== 0) {
                return $catCmp;
            }

            $invA = (int) ($a->fee_invoice_id ?? ($a->invoice->id ?? 0));
            $invB = (int) ($b->fee_invoice_id ?? ($b->invoice->id ?? 0));
            if ($invA !== $invB) {
                return $invA <=> $invB;
            }

            return (int) ($a->id ?? 0) <=> (int) ($b->id ?? 0);
        })->values();
    }

    /**
     * Build presentation data for a Single Invoice POS card (supports both Invoice-wide POS
     * and Receipt-Scoped Individual Slips).
     *
     * @return array<string, mixed>
     */
    public function buildSingleInvoiceReceiptData(FeeInvoice $invoice, ?FeePayment $scopedPayment = null): array
    {
        $isAdmission = $invoice->isAdmissionInvoice();
        $isWaived = $invoice->isZeroPayableWaived();
        $isCancelled = $invoice->isCancelled();
        $scopedIsReversed = $scopedPayment ? $scopedPayment->isReversed() : false;

        /** @var Collection<int, FeePayment> $allPayments */
        $allPayments = $invoice->relationLoaded('payments')
            ? $invoice->payments
            : $invoice->payments()->with(['collector', 'reversedBy', 'admissionHeadAllocations'])->get();

        $activePayments = $allPayments
            ->filter(fn (FeePayment $p): bool => !$p->isReversed())
            ->sort(fn (FeePayment $a, FeePayment $b): int => [$b->payment_date ?? '', $b->id ?? 0] <=> [$a->payment_date ?? '', $a->id ?? 0])
            ->values();

        $reversedPayments = $allPayments
            ->filter(fn (FeePayment $p): bool => $p->isReversed())
            ->sort(fn (FeePayment $a, FeePayment $b): int => [(string) ($b->reversed_at ?? ''), $b->id ?? 0] <=> [(string) ($a->reversed_at ?? ''), $a->id ?? 0])
            ->values();

        $primaryActivePayment = $scopedPayment
            ? ($scopedIsReversed ? null : $scopedPayment)
            : $activePayments->first();

        $grossTotal = $this->toDecimal($invoice->amount);
        $discountTotal = $this->toDecimal($invoice->discount);
        $netTotal = $this->toDecimal($invoice->net_amount);
        $fineTotal = $isAdmission ? '0.00' : $invoice->fineAmountDecimal();
        $hasFine = bccomp($fineTotal, '0.00', 2) > 0;
        $totalPayable = bcadd($netTotal, $fineTotal, 2);

        // Compute authoritative active paid amount from active ledger rows when available.
        $activeLedgerPaid = '0.00';
        $activeLedgerFinePaid = '0.00';
        foreach ($activePayments as $ap) {
            $activeLedgerPaid = bcadd($activeLedgerPaid, $this->toDecimal($ap->paid_amount), 2);
            if (!$isAdmission) {
                $activeLedgerFinePaid = bcadd($activeLedgerFinePaid, $ap->fineAmountDecimal(), 2);
            }
        }
        $invoicePaidTotal = $activePayments->isNotEmpty() || $reversedPayments->isNotEmpty()
            ? $activeLedgerPaid
            : $this->toDecimal($invoice->paid_amount);

        $rawInvoiceDue = bcsub($totalPayable, $invoicePaidTotal, 2);
        $invoiceDueTotal = bccomp($rawInvoiceDue, '0.00', 2) > 0 ? $rawInvoiceDue : '0.00';

        $scopedPaidTotal = $scopedPayment
            ? ($scopedIsReversed ? '0.00' : $this->toDecimal($scopedPayment->paid_amount))
            : $invoicePaidTotal;

        $scopedReversedTotal = ($scopedPayment && $scopedIsReversed)
            ? $this->toDecimal($scopedPayment->reversed_amount ?: $scopedPayment->paid_amount)
            : '0.00';

        // Compute itemized tuition vs fine paid amounts (pure BCMath)
        if ($scopedPayment) {
            if ($scopedIsReversed) {
                $displayFinePaid = '0.00';
                $displayTuitionPaid = '0.00';
            } else {
                $displayFinePaid = $isAdmission ? '0.00' : $scopedPayment->fineAmountDecimal();
                $displayTuitionPaid = $isAdmission ? $scopedPaidTotal : $scopedPayment->tuitionAmountDecimal();
            }
        } else {
            if ($hasFine) {
                if (bccomp($activeLedgerFinePaid, '0.00', 2) > 0) {
                    $displayFinePaid = bccomp($activeLedgerFinePaid, $fineTotal, 2) <= 0 ? $activeLedgerFinePaid : $fineTotal;
                } elseif (bccomp($invoicePaidTotal, $netTotal, 2) > 0) {
                    $overNet = bcsub($invoicePaidTotal, $netTotal, 2);
                    $displayFinePaid = bccomp($overNet, $fineTotal, 2) <= 0 ? $overNet : $fineTotal;
                } else {
                    $displayFinePaid = '0.00';
                }
            } else {
                $displayFinePaid = '0.00';
            }
            $tuitionPaidRaw = bcsub($invoicePaidTotal, $displayFinePaid, 2);
            $displayTuitionPaid = bccomp($tuitionPaidRaw, '0.00', 2) > 0 ? $tuitionPaidRaw : '0.00';
        }

        $structure = $isAdmission ? $invoice->admissionFeeStructure : null;
        $packageLabel = $structure?->displayPackageLabel() ?? 'Admission Fee Package';
        $structureType = (string) ($structure?->structure_type ?? 'new_admission');
        $structureName = trim((string) ($structure?->structure_name ?? '')) !== ''
            ? trim((string) $structure->structure_name)
            : $packageLabel;

        $tuitionMonthLabel = null;
        if ($isAdmission && $structure && $structure->includes_monthly_tuition && !empty($structure->tuition_month_number)) {
            $mNum = (int) $structure->tuition_month_number;
            if ($mNum >= 1 && $mNum <= 12) {
                $tuitionMonthLabel = Carbon::createFromDate(2026, $mNum, 1)->format('F');
            }
        }

        $branchName = trim((string) ($invoice->branch_name_snapshot ?? ''));
        if ($branchName === '') {
            $branchName = trim((string) ($invoice->branch?->branch_name ?? $invoice->student?->branch?->branch_name ?? 'Jalalpur Branch'));
        }
        if ($branchName === '') {
            $branchName = 'Jalalpur Branch';
        }

        $monthLabel = $this->resolveLegacyOrAdmissionMonth($invoice);

        // Status label strictly respects REVERSED (on scoped reversed slip), CANCELLED, WAIVED, and PAID/PARTIAL/UNPAID.
        if ($scopedIsReversed) {
            $statusLabel = 'REVERSED';
        } elseif ($isCancelled) {
            $statusLabel = 'CANCELLED';
        } else {
            $statusLabel = strtoupper((string) $invoice->display_status);
        }

        // Strict Payment Metadata Rule: never show fake Cash method on Waived invoices or expose Reversed metadata as Active.
        $paymentMeta = $this->resolveSinglePaymentMeta(
            $invoice,
            $isAdmission,
            $isWaived,
            $scopedPayment,
            $scopedIsReversed,
            $primaryActivePayment,
            $activePayments,
            $reversedPayments
        );

        // Head breakdown for Admission Invoices.
        $headRows = [];
        $headAllocationAudit = [
            'has_status_mismatch' => false,
            'missing_expected_allocations' => false,
            'used_provenance_fallback' => false,
        ];
        if ($isAdmission) {
            $headBreakdown = $this->buildAdmissionInvoiceHeadRows($invoice, $scopedPayment);
            $headRows = $headBreakdown['rows'];
            $headAllocationAudit = $headBreakdown['audit'];
        }

        $dateRaw = $scopedPayment
            ? ($scopedPayment->payment_date ?: $scopedPayment->created_at ?: $invoice->created_at)
            : $invoice->created_at;

        $paidAmountForWords = !is_null($scopedPayment)
            ? ($scopedIsReversed ? '0.00' : $scopedPaidTotal)
            : $invoicePaidTotal;

        return [
            'invoice' => $invoice,
            'is_admission' => $isAdmission,
            'is_scoped_payment' => !is_null($scopedPayment),
            'scoped_payment' => $scopedPayment,
            'scoped_is_reversed' => $scopedIsReversed,
            'is_cancelled' => $isCancelled,
            'is_waived' => $isWaived,
            'status_label' => $statusLabel,
            'branch_name' => $branchName,
            'structure_type' => $structureType,
            'package_label' => $packageLabel,
            'structure_name' => $structureName,
            'tuition_month_label' => $tuitionMonthLabel,
            'month_label' => $monthLabel,
            'legacy_category_name' => !$isAdmission ? ($invoice->feeSetup->category->name ?? 'Fee Payment') : $structureName,
            'head_rows' => $headRows,
            'head_allocation_audit' => $headAllocationAudit,
            'has_discount' => bccomp($discountTotal, '0.00', 2) > 0,
            'gross_total' => $grossTotal,
            'gross_total_formatted' => $this->formatAmount($grossTotal),
            'discount_total' => $discountTotal,
            'discount_total_formatted' => $this->formatAmount($discountTotal),
            'net_total' => $netTotal,
            'net_total_formatted' => $this->formatAmount($netTotal),
            'has_fine' => $hasFine,
            'fine_total' => $fineTotal,
            'fine_total_formatted' => $this->formatAmount($fineTotal),
            'fine_source' => $invoice->fine_source ?? null,
            'fine_reason' => $invoice->fine_reason ?? null,
            'total_payable' => $totalPayable,
            'total_payable_formatted' => $this->formatAmount($totalPayable),
            'tuition_paid_total' => $displayTuitionPaid,
            'tuition_paid_total_formatted' => $this->formatAmount($displayTuitionPaid),
            'fine_paid_total' => $displayFinePaid,
            'fine_paid_total_formatted' => $this->formatAmount($displayFinePaid),
            'invoice_paid_total' => $invoicePaidTotal,
            'invoice_paid_total_formatted' => $this->formatAmount($invoicePaidTotal),
            'invoice_due_total' => $invoiceDueTotal,
            'invoice_due_total_formatted' => $this->formatAmount($invoiceDueTotal),
            'scoped_paid_total' => $scopedPaidTotal,
            'scoped_paid_total_formatted' => $this->formatAmount($scopedPaidTotal),
            'scoped_reversed_total' => $scopedReversedTotal,
            'scoped_reversed_total_formatted' => $this->formatAmount($scopedReversedTotal),
            'paid_in_words' => NumberToWords::convert($paidAmountForWords),
            'active_payments' => $activePayments,
            'reversed_payments' => $reversedPayments,
            'primary_active_payment' => $primaryActivePayment,
            'payment_meta' => $paymentMeta,
            'date_display' => $dateRaw ? date('d-M-Y', strtotime((string) $dateRaw)) : 'N/A',
        ];
    }

    /**
     * Build the single canonical A5 receipt dataset across Single, Multi-Invoice (`PAY SELECTED`),
     * Multi-Student (`REC-BULK-*`), Selected Batch, and Zero-Payment Invoice views.
     *
     * Multi-student payment collections are split automatically into 1 canonical A5 card per student.
     *
     * @param  Collection<int, FeePayment>  $payments
     * @return array{
     *     title: string,
     *     receipt_no: string,
     *     is_multiple_students: bool,
     *     cards: array<int, array<string, mixed>>
     * }
     */
    public function buildCanonicalReceiptData(
        Collection $payments,
        string $receiptNo,
        ?FeeInvoice $fallbackInvoice = null,
        bool $isInvoiceMode = false
    ): array {
        $sortedAll = $this->sortPaymentsForReceipt($payments);

        if ($sortedAll->isEmpty() && $fallbackInvoice !== null) {
            return [
                'title' => 'Fee Receipt - ' . $fallbackInvoice->invoice_no,
                'receipt_no' => $fallbackInvoice->invoice_no,
                'is_multiple_students' => false,
                'cards' => [$this->buildCanonicalInvoiceOnlyCard($fallbackInvoice)],
            ];
        }

        // Preserve first-appearance ordering of students after deterministic receipt sorting
        $groupedByStudent = [];
        foreach ($sortedAll as $payment) {
            $sid = (int) ($payment->student_id ?? $payment->invoice?->student_id ?? 0);
            $groupedByStudent[$sid][] = $payment;
        }

        $isMultiStudent = count($groupedByStudent) > 1;
        $cards = [];

        foreach ($groupedByStudent as $studentPaymentRows) {
            $groupCollection = collect($studentPaymentRows)->values();
            $cards[] = $this->buildCanonicalCardForStudent(
                $groupCollection,
                $receiptNo,
                $isInvoiceMode ? $fallbackInvoice : null,
                $isInvoiceMode
            );
        }

        $titleRef = $isInvoiceMode && $fallbackInvoice ? $fallbackInvoice->invoice_no : $receiptNo;

        return [
            'title' => 'Fee Receipt - ' . $titleRef,
            'receipt_no' => $receiptNo,
            'is_multiple_students' => $isMultiStudent,
            'cards' => $cards,
        ];
    }

    /**
     * Build one student's canonical A5 receipt card from a collection of payments.
     *
     * @param  Collection<int, FeePayment>  $payments
     * @return array<string, mixed>
     */
    private function buildCanonicalCardForStudent(
        Collection $payments,
        string $receiptNo,
        ?FeeInvoice $invoiceContext,
        bool $isInvoiceMode
    ): array {
        $activePayments = $payments->filter(fn (FeePayment $p): bool => !$p->isReversed())->values();
        $reversedPayments = $payments->filter(fn (FeePayment $p): bool => $p->isReversed())->values();

        $activeItems = $activePayments
            ->map(fn (FeePayment $p): array => $this->formatCanonicalPaymentItem($p))
            ->values();
        $reversedItems = $reversedPayments
            ->map(fn (FeePayment $p): array => $this->formatCanonicalPaymentItem($p))
            ->values();

        $isFullyReversed = $activePayments->isEmpty() && $reversedPayments->isNotEmpty();
        $hasPartialReversals = $activePayments->isNotEmpty() && $reversedPayments->isNotEmpty();

        $primaryPayment = $activePayments->first() ?? $payments->first();
        $primaryInvoice = $invoiceContext ?? $primaryPayment?->invoice;
        $student = $primaryPayment?->student ?? $primaryInvoice?->student;
        $collector = $primaryPayment?->collector;

        // Fix backdated receipts: prioritize explicit payment_date over created_at
        $dateRaw = $primaryPayment?->payment_date ?: $primaryPayment?->created_at ?: $primaryInvoice?->created_at;
        $dateDisplay = $dateRaw ? date('d-M-Y', strtotime((string) $dateRaw)) : 'N/A';

        $branchName = $this->resolveBranchName($primaryInvoice, $primaryPayment, $student);
        $branchAddressLine = $this->resolveBranchAddressLine($branchName);

        // Deduplicate invoice-level totals by fee_invoice_id so multi-installment invoices
        // printed together never double-count Gross/Discount/Fine/Net/Prev/Due.
        $grossTotal = '0.00';
        $discountTotal = '0.00';
        $fineTotal = '0.00';
        $netTotal = '0.00';
        $payableTotal = '0.00';
        $prevPaidTotal = '0.00';
        $paidNowTotal = '0.00';
        $dueAfterTotal = '0.00';
        $currentDueTotal = '0.00';
        $hasAnyLiveFallback = false;
        $hasAnyAdmission = false;

        $activeByInvoice = $activeItems->groupBy(fn (array $it): int => (int) ($it['invoice']?->id ?? 0));
        foreach ($activeByInvoice as $group) {
            $first = $group->first();
            $last = $group->last();

            $grossTotal = bcadd($grossTotal, $first['gross'], 2);
            $discountTotal = bcadd($discountTotal, $first['discount'], 2);
            $fineTotal = bcadd($fineTotal, $first['fine'], 2);
            $netTotal = bcadd($netTotal, $first['net'], 2);
            $payableTotal = bcadd($payableTotal, $first['payable'], 2);
            $prevPaidTotal = bcadd($prevPaidTotal, $first['prev_paid'], 2);
            $dueAfterTotal = bcadd($dueAfterTotal, $last['due_after'], 2);
            $currentDueTotal = bcadd($currentDueTotal, $last['current_due'], 2);

            if ($first['is_admission']) {
                $hasAnyAdmission = true;
            }

            foreach ($group as $itemRow) {
                $paidNowTotal = bcadd($paidNowTotal, $itemRow['paid_amount'], 2);
                if (!$itemRow['is_snapshot']) {
                    $hasAnyLiveFallback = true;
                }
            }
        }

        $reversedGrandTotal = '0.00';
        foreach ($reversedItems as $rItem) {
            $reversedGrandTotal = bcadd($reversedGrandTotal, $rItem['reversed_amount'], 2);
            if ($rItem['is_admission']) {
                $hasAnyAdmission = true;
            }
        }

        $isCancelled = $primaryInvoice ? $primaryInvoice->isCancelled() : false;
        $isWaived = $primaryInvoice ? ($primaryInvoice->isZeroPayableWaived() && $activePayments->isEmpty()) : false;

        if ($isFullyReversed) {
            $statusLabel = 'REVERSED';
        } elseif ($isCancelled) {
            $statusLabel = 'CANCELLED';
        } elseif ($isWaived) {
            $statusLabel = 'WAIVED';
        } elseif (bccomp($dueAfterTotal, '0.00', 2) <= 0 && bccomp($currentDueTotal, '0.00', 2) <= 0) {
            $statusLabel = 'PAID';
        } elseif (bccomp($paidNowTotal, '0.00', 2) > 0 || bccomp($prevPaidTotal, '0.00', 2) > 0) {
            $statusLabel = 'PARTIAL';
        } else {
            $statusLabel = strtoupper((string) ($primaryInvoice?->display_status ?? 'UNPAID'));
        }

        $latestReversed = $reversedPayments
            ->sort(fn (FeePayment $a, FeePayment $b): int => [(string) ($b->reversed_at ?? ''), $b->id ?? 0] <=> [(string) ($a->reversed_at ?? ''), $a->id ?? 0])
            ->first();

        $reversalRefs = $reversedPayments->pluck('reversal_reference')->filter()->unique()->values();
        $activeReceiptNos = $activePayments->pluck('receipt_no')->filter()->unique()->values()->all();

        $primaryNote = $activePayments
            ->pluck('note')
            ->map(static fn ($n): string => trim((string) ($n ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->join(' | ');

        $primaryTrxId = $activePayments
            ->pluck('transaction_id')
            ->map(static fn ($t): string => trim((string) ($t ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->join(', ');

        $methodsList = $activePayments
            ->pluck('payment_method')
            ->map(static fn ($m): string => strtoupper(trim((string) ($m ?: 'Cash'))))
            ->filter()
            ->unique()
            ->values()
            ->join(', ');

        $displayReceiptNo = $isInvoiceMode && $activePayments->count() === 1
            ? (string) $activePayments->first()->receipt_no
            : ($isInvoiceMode ? null : $receiptNo);

        // If a multi-invoice card uses child receipt numbers on invoice mode, keep the invoice number prominent
        $hasDueDiff = !$isFullyReversed && bccomp($currentDueTotal, $dueAfterTotal, 2) !== 0;

        return [
            'is_invoice_mode' => $isInvoiceMode,
            'receipt_no' => $displayReceiptNo,
            'invoice_no' => $primaryInvoice?->invoice_no,
            'single_invoice_mode' => $activeItems->count() === 1 || ($isInvoiceMode && $primaryInvoice !== null),
            'student' => $student,
            'collector' => $collector,
            'branch_name' => $branchName,
            'branch_address_line' => $branchAddressLine,
            'date_display' => $dateDisplay,
            'print_date_display' => Carbon::now('Asia/Dhaka')->format('d-M-Y'),
            'status_label' => $statusLabel,
            'is_fully_reversed' => $isFullyReversed,
            'has_partial_reversals' => $hasPartialReversals,
            'is_cancelled' => $isCancelled,
            'is_waived' => $isWaived,
            'has_any_admission' => $hasAnyAdmission,
            'has_discount' => bccomp($discountTotal, '0.00', 2) > 0,
            'has_fine' => bccomp($fineTotal, '0.00', 2) > 0,
            'has_any_live_fallback' => $hasAnyLiveFallback,
            'has_due_diff' => $hasDueDiff,
            'active_items' => $activeItems,
            'reversed_items' => $reversedItems,
            'gross_total' => $grossTotal,
            'gross_total_formatted' => $this->formatAmount($grossTotal),
            'discount_total' => $discountTotal,
            'discount_total_formatted' => $this->formatAmount($discountTotal),
            'fine_total' => $fineTotal,
            'fine_total_formatted' => $this->formatAmount($fineTotal),
            'net_total' => $netTotal,
            'net_total_formatted' => $this->formatAmount($netTotal),
            'payable_total' => $payableTotal,
            'payable_total_formatted' => $this->formatAmount($payableTotal),
            'prev_paid_total' => $prevPaidTotal,
            'prev_paid_total_formatted' => $this->formatAmount($prevPaidTotal),
            'paid_now_total' => $paidNowTotal,
            'paid_now_total_formatted' => $this->formatAmount($paidNowTotal),
            'paid_in_words' => NumberToWords::convert($paidNowTotal),
            'due_after_total' => $dueAfterTotal,
            'due_after_total_formatted' => $this->formatAmount($dueAfterTotal),
            'current_due_total' => $currentDueTotal,
            'current_due_total_formatted' => $this->formatAmount($currentDueTotal),
            'reversed_grand_total' => $reversedGrandTotal,
            'reversed_grand_total_formatted' => $this->formatAmount($reversedGrandTotal),
            'payment_meta' => [
                'mode' => $isFullyReversed ? 'scoped_reversed' : ($isWaived ? 'waived' : ($activePayments->isNotEmpty() ? 'active' : 'no_active_payment')),
                'method' => $activePayments->isNotEmpty() ? ($methodsList ?: 'CASH') : null,
                'trx_id' => $activePayments->isNotEmpty() && $primaryTrxId !== '' ? $primaryTrxId : null,
                'note' => $activePayments->isNotEmpty() && $primaryNote !== '' ? $primaryNote : null,
                'receipt_no' => $isFullyReversed ? ($primaryPayment?->receipt_no ?? $receiptNo) : $displayReceiptNo,
                'active_receipt_nos' => $activeReceiptNos,
                'collector_name' => $collector?->name,
                'reversal_references' => $reversalRefs,
                'reversal_reference' => $reversalRefs->join(', ') ?: null,
                'reversed_at_formatted' => $latestReversed?->reversed_at
                    ? Carbon::parse($latestReversed->reversed_at)->timezone('Asia/Dhaka')->format('d-M-Y h:i A')
                    : ($latestReversed?->payment_date ? date('d-M-Y', strtotime((string) $latestReversed->payment_date)) : 'N/A'),
                'reversed_by_name' => $latestReversed?->reversedBy?->name ?? ($latestReversed?->reversed_by ? 'Admin #' . $latestReversed->reversed_by : 'Authorized Admin'),
                'reversal_reason' => trim((string) ($latestReversed?->reversal_reason ?? '')) ?: 'No reason recorded',
                'reversed_excluded_summary' => $reversedPayments
                    ->map(fn (FeePayment $rp): string => $rp->receipt_no . ($rp->reversal_reference ? ' (' . $rp->reversal_reference . ')' : ''))
                    ->join(', '),
            ],
        ];
    }

    /**
     * Build one student's canonical A5 receipt card when an invoice has ZERO payment rows
     * (e.g., Unpaid, 100%-Waived, or Cancelled invoice preview).
     *
     * @return array<string, mixed>
     */
    private function buildCanonicalInvoiceOnlyCard(FeeInvoice $invoice): array
    {
        $single = $this->buildSingleInvoiceReceiptData($invoice);
        $branchName = (string) ($single['branch_name'] ?? 'Jalalpur Branch');
        $isAdmission = (bool) $single['is_admission'];
        $isWaived = (bool) $single['is_waived'];
        $isCancelled = (bool) $single['is_cancelled'];

        $headLines = [];
        if ($isAdmission && !empty($single['head_rows'])) {
            foreach ($single['head_rows'] as $hr) {
                $headLines[] = [
                    'head_name' => $hr['head_name'],
                    'category_name' => $hr['category_name'],
                    'is_tuition_head' => (bool) $hr['is_tuition_head'],
                    'gross_formatted' => $hr['gross_formatted'],
                    'discount_formatted' => $hr['discount_formatted'],
                    'net_formatted' => $hr['net_formatted'],
                    'allocated_paid' => '0.00',
                    'allocated_paid_formatted' => '0.00',
                    'due_formatted' => $hr['due_formatted'],
                    'is_reversed' => false,
                    'is_unsynced_original' => false,
                ];
            }
        }

        $syntheticItem = [
            'payment' => null,
            'invoice' => $invoice,
            'student' => $invoice->student,
            'is_admission' => $isAdmission,
            'is_reversed' => false,
            'receipt_no' => null,
            'invoice_no' => $invoice->invoice_no,
            'label' => $isAdmission
                ? (($single['package_label'] ?? 'Admission Fee Package') . ' — ' . ($single['structure_name'] ?? 'Admission Fee Package'))
                : ($single['legacy_category_name'] ?? 'Fee Payment'),
            'tuition_month_label' => $single['tuition_month_label'] ?? null,
            'month_label' => $single['month_label'] ?? 'One Time',
            'gross' => $single['gross_total'],
            'gross_formatted' => $single['gross_total_formatted'],
            'discount' => $single['discount_total'],
            'discount_formatted' => $single['discount_total_formatted'],
            'fine' => $single['fine_total'],
            'fine_formatted' => $single['fine_total_formatted'],
            'has_fine' => (bool) $single['has_fine'],
            'fine_source' => $single['fine_source'] ?? null,
            'net' => $single['net_total'],
            'net_formatted' => $single['net_total_formatted'],
            'payable' => $single['total_payable'],
            'payable_formatted' => $single['total_payable_formatted'],
            'prev_paid' => '0.00',
            'prev_paid_formatted' => '0.00',
            'paid_amount' => '0.00',
            'paid_amount_formatted' => '0.00',
            'tuition_paid' => '0.00',
            'tuition_paid_formatted' => '0.00',
            'fine_paid' => '0.00',
            'fine_paid_formatted' => '0.00',
            'due_after' => $single['invoice_due_total'],
            'due_after_formatted' => $single['invoice_due_total_formatted'],
            'current_due' => $single['invoice_due_total'],
            'current_due_formatted' => $single['invoice_due_total_formatted'],
            'has_due_diff' => false,
            'is_snapshot' => true,
            'reversed_amount' => '0.00',
            'reversed_amount_formatted' => '0.00',
            'reversal_reference' => null,
            'reversal_reason' => null,
            'head_lines' => $headLines,
            'has_alloc_status_mismatch' => false,
            'missing_expected_allocations' => false,
            'used_alloc_provenance_fallback' => false,
        ];

        $metaMode = $isWaived ? 'waived' : ($single['payment_meta']['mode'] ?? 'no_active_payment');

        return [
            'is_invoice_mode' => true,
            'receipt_no' => null,
            'invoice_no' => $invoice->invoice_no,
            'single_invoice_mode' => true,
            'student' => $invoice->student,
            'collector' => null,
            'branch_name' => $branchName,
            'branch_address_line' => $this->resolveBranchAddressLine($branchName),
            'date_display' => $single['date_display'],
            'print_date_display' => Carbon::now('Asia/Dhaka')->format('d-M-Y'),
            'status_label' => $single['status_label'],
            'is_fully_reversed' => false,
            'has_partial_reversals' => false,
            'is_cancelled' => $isCancelled,
            'is_waived' => $isWaived,
            'has_any_admission' => $isAdmission,
            'has_discount' => (bool) $single['has_discount'],
            'has_fine' => (bool) $single['has_fine'],
            'has_any_live_fallback' => false,
            'has_due_diff' => false,
            'active_items' => collect([$syntheticItem]),
            'reversed_items' => collect(),
            'gross_total' => $single['gross_total'],
            'gross_total_formatted' => $single['gross_total_formatted'],
            'discount_total' => $single['discount_total'],
            'discount_total_formatted' => $single['discount_total_formatted'],
            'fine_total' => $single['fine_total'],
            'fine_total_formatted' => $single['fine_total_formatted'],
            'net_total' => $single['net_total'],
            'net_total_formatted' => $single['net_total_formatted'],
            'payable_total' => $single['total_payable'],
            'payable_total_formatted' => $single['total_payable_formatted'],
            'prev_paid_total' => '0.00',
            'prev_paid_total_formatted' => '0.00',
            'paid_now_total' => '0.00',
            'paid_now_total_formatted' => '0.00',
            'paid_in_words' => NumberToWords::convert('0.00'),
            'due_after_total' => $single['invoice_due_total'],
            'due_after_total_formatted' => $single['invoice_due_total_formatted'],
            'current_due_total' => $single['invoice_due_total'],
            'current_due_total_formatted' => $single['invoice_due_total_formatted'],
            'reversed_grand_total' => '0.00',
            'reversed_grand_total_formatted' => '0.00',
            'payment_meta' => [
                'mode' => $metaMode,
                'method' => $single['payment_meta']['method'] ?? null,
                'trx_id' => null,
                'note' => null,
                'settlement_text' => $single['payment_meta']['settlement_text'] ?? null,
                'receipt_no' => null,
                'active_receipt_nos' => [],
                'collector_name' => null,
                'reversal_references' => collect(),
                'reversal_reference' => null,
                'reversed_at_formatted' => null,
                'reversed_by_name' => null,
                'reversal_reason' => null,
                'reversed_excluded_summary' => '',
            ],
        ];
    }

    /**
     * Format one canonical payment item with snapshot-first balance math
     * (`Gross`, `Discount`, `Fine`, `Net Payable`, `Prev. Paid`, `Paid Now`, `Due After`, `Current Due`).
     *
     * @return array<string, mixed>
     */
    private function formatCanonicalPaymentItem(FeePayment $payment): array
    {
        $base = $this->formatMasterReceiptItem($payment);
        $invoice = $payment->invoice;
        $isAdmission = (bool) $base['is_admission'];
        $isReversed = (bool) $base['is_reversed'];

        $allInvPayments = $invoice
            ? ($invoice->relationLoaded('payments')
                ? $invoice->payments
                : $invoice->payments()->get(['id', 'fee_invoice_id', 'paid_amount', 'payment_date', 'status']))
            : collect();

        $activeInvPayments = $allInvPayments->filter(fn (FeePayment $p): bool => !$p->isReversed());
        $currentActivePaid = '0.00';
        foreach ($activeInvPayments as $ap) {
            $currentActivePaid = bcadd($currentActivePaid, $this->toDecimal($ap->paid_amount), 2);
        }

        $liveGross = $invoice ? $this->toDecimal($invoice->amount) : $base['paid_amount'];
        $liveDiscount = $invoice ? $this->toDecimal($invoice->discount) : '0.00';
        $liveFine = ($invoice && !$isAdmission) ? $invoice->fineAmountDecimal() : '0.00';
        $liveNet = $invoice ? $this->toDecimal($invoice->net_amount) : $liveGross;
        $livePayable = bcadd($liveNet, $liveFine, 2);
        $currentDueRaw = bcsub($livePayable, $currentActivePaid, 2);
        $currentDue = bccomp($currentDueRaw, '0.00', 2) > 0 ? $currentDueRaw : '0.00';

        $isSnapshot = method_exists($payment, 'hasBalanceSnapshot') && $payment->hasBalanceSnapshot();
        if ($isSnapshot) {
            $gross = $this->toDecimal($payment->invoice_gross_snapshot ?? $liveGross);
            $discount = $this->toDecimal($payment->invoice_discount_snapshot ?? $liveDiscount);
            $fine = $isAdmission ? '0.00' : $this->toDecimal($payment->invoice_fine_snapshot ?? $liveFine);
            $net = $this->toDecimal($payment->invoice_net_snapshot ?? $liveNet);
            $payable = bcadd($net, $fine, 2);
            $prevPaid = $this->toDecimal($payment->prev_paid_snapshot);
            $dueAfter = $this->toDecimal($payment->remaining_due_snapshot);
        } else {
            $gross = $liveGross;
            $discount = $liveDiscount;
            $fine = $liveFine;
            $net = $liveNet;
            $payable = $livePayable;

            $payDateStr = (string) ($payment->payment_date ?? '');
            $payId = (int) ($payment->id ?? 0);
            $prevPaid = '0.00';
            foreach ($activeInvPayments as $ap) {
                if ((int) ($ap->id ?? 0) === $payId) {
                    continue;
                }
                $apDate = (string) ($ap->payment_date ?? '');
                $apId = (int) ($ap->id ?? 0);
                if ($apDate < $payDateStr || ($apDate === $payDateStr && $apId < $payId)) {
                    $prevPaid = bcadd($prevPaid, $this->toDecimal($ap->paid_amount), 2);
                }
            }

            $paidEffective = $isReversed ? '0.00' : $base['paid_amount'];
            $dueAfterRaw = bcsub($payable, bcadd($prevPaid, $paidEffective, 2), 2);
            $dueAfter = bccomp($dueAfterRaw, '0.00', 2) > 0 ? $dueAfterRaw : '0.00';
        }

        $hasDueDiff = !$isReversed && bccomp($currentDue, $dueAfter, 2) !== 0;

        // Also enrich admission head_lines with head-level gross/discount/net/due snapshot when available
        $headLines = $base['head_lines'];
        if ($isAdmission && !empty($headLines) && $invoice) {
            $invHeads = $invoice->relationLoaded('admissionHeadAllocations')
                ? $invoice->admissionHeadAllocations
                : $invoice->admissionHeadAllocations()->get();
            $invHeadByName = [];
            foreach ($invHeads as $ih) {
                $invHeadByName[strtolower(trim((string) $ih->head_name_snapshot))] = $ih;
            }
            $headLines = array_map(function (array $hl) use ($invHeadByName): array {
                $match = $invHeadByName[strtolower(trim((string) $hl['head_name']))] ?? null;
                $hl['gross_formatted'] = $match ? $this->formatAmount($match->amount) : null;
                $hl['discount_formatted'] = $match ? $this->formatAmount($match->discount) : null;
                $hl['net_formatted'] = $match ? $this->formatAmount($match->net_amount) : null;
                $hl['due_formatted'] = $match ? $this->formatAmount($match->due_amount) : null;
                return $hl;
            }, $headLines);
        }

        return array_merge($base, [
            'head_lines' => $headLines,
            'gross' => $gross,
            'gross_formatted' => $this->formatAmount($gross),
            'discount' => $discount,
            'discount_formatted' => $this->formatAmount($discount),
            'fine' => $fine,
            'fine_formatted' => $this->formatAmount($fine),
            'net' => $net,
            'net_formatted' => $this->formatAmount($net),
            'payable' => $payable,
            'payable_formatted' => $this->formatAmount($payable),
            'prev_paid' => $prevPaid,
            'prev_paid_formatted' => $this->formatAmount($prevPaid),
            'due_after' => $dueAfter,
            'due_after_formatted' => $this->formatAmount($dueAfter),
            'current_due' => $currentDue,
            'current_due_formatted' => $this->formatAmount($currentDue),
            'has_due_diff' => $hasDueDiff,
            'is_snapshot' => $isSnapshot,
        ]);
    }

    public function resolveBranchName(?FeeInvoice $invoice, ?FeePayment $payment, $student): string
    {
        $branchName = trim((string) ($invoice?->branch_name_snapshot ?? ''));
        if ($branchName === '') {
            $branchName = trim((string) ($invoice?->branch?->branch_name ?? $payment?->branch?->branch_name ?? $student?->branch?->branch_name ?? ''));
        }

        return $branchName !== '' ? $branchName : 'Jalalpur Branch';
    }

    public function resolveBranchAddressLine(string $branchName): string
    {
        $clean = trim($branchName) ?: 'Jalalpur Branch';

        return stripos($clean, 'jalalpur') !== false
            ? "Jalalpur, Pabna Sadar, Pabna ({$clean})"
            : "{$clean}, Pabna";
    }

    /**
     * Build presentation data for an A5 Master Receipt supporting Legacy, Admission,
     * Mixed Admission + Legacy, Partial Reversals, and Full VOID / Reversed Audit Receipts.
     *
     * @param  Collection<int, FeePayment>  $payments
     * @return array<string, mixed>
     */
    public function buildMasterReceiptData(Collection $payments, string $receiptNo): array
    {
        $sortedAll = $this->sortPaymentsForReceipt($payments);

        $activePayments = $sortedAll->filter(fn (FeePayment $p): bool => !$p->isReversed())->values();
        $reversedPayments = $sortedAll->filter(fn (FeePayment $p): bool => $p->isReversed())->values();

        $activeItems = $activePayments->map(fn (FeePayment $p): array => $this->formatMasterReceiptItem($p))->values();
        $reversedItems = $reversedPayments->map(fn (FeePayment $p): array => $this->formatMasterReceiptItem($p))->values();

        $activeGrandTotal = '0.00';
        foreach ($activePayments as $ap) {
            $activeGrandTotal = bcadd($activeGrandTotal, $this->toDecimal($ap->paid_amount), 2);
        }

        $reversedGrandTotal = '0.00';
        foreach ($reversedPayments as $rp) {
            $reversedGrandTotal = bcadd($reversedGrandTotal, $this->toDecimal($rp->reversed_amount ?: $rp->paid_amount), 2);
        }

        $isFullyReversed = $activePayments->isEmpty() && $reversedPayments->isNotEmpty();
        $hasPartialReversals = $activePayments->isNotEmpty() && $reversedPayments->isNotEmpty();

        $primaryPayment = $activePayments->first() ?? $sortedAll->first();
        $scopeCollection = $activePayments->isNotEmpty() ? $activePayments : $sortedAll;

        $student = $primaryPayment?->student;
        $collector = $primaryPayment?->collector;
        $date = $primaryPayment?->created_at ?: $primaryPayment?->payment_date;
        $isMultipleStudents = $sortedAll->pluck('student_id')->unique()->count() > 1;

        $branchName = trim((string) ($primaryPayment?->invoice?->branch_name_snapshot ?? ''));
        if ($branchName === '') {
            $branchName = trim((string) ($primaryPayment?->branch?->branch_name ?? $student?->branch?->branch_name ?? 'Jalalpur Branch'));
        }
        if ($branchName === '') {
            $branchName = 'Jalalpur Branch';
        }

        // Reversal audit metadata (sorted newest reversal first for top banner summary)
        $latestReversed = $reversedPayments
            ->sort(fn (FeePayment $a, FeePayment $b): int => [(string) ($b->reversed_at ?? ''), $b->id ?? 0] <=> [(string) ($a->reversed_at ?? ''), $a->id ?? 0])
            ->first();

        $reversalRefs = $reversedPayments
            ->pluck('reversal_reference')
            ->filter()
            ->unique()
            ->values();

        $primaryActiveMethod = $activePayments->isNotEmpty()
            ? strtoupper((string) ($activePayments->first()->payment_method ?: 'Cash'))
            : null;

        $primaryActiveTrxId = $activePayments->isNotEmpty()
            ? trim((string) ($activePayments->first()->transaction_id ?? ''))
            : '';

        return [
            'receipt_no' => $receiptNo,
            'sorted_payments' => $sortedAll,
            'active_payments' => $activePayments,
            'reversed_payments' => $reversedPayments,
            'active_items' => $activeItems,
            'reversed_items' => $reversedItems,
            'is_fully_reversed' => $isFullyReversed,
            'has_partial_reversals' => $hasPartialReversals,
            'active_grand_total' => $activeGrandTotal,
            'active_grand_total_formatted' => $this->formatAmount($activeGrandTotal),
            'active_grand_total_words' => NumberToWords::convert($activeGrandTotal),
            'reversed_grand_total' => $reversedGrandTotal,
            'reversed_grand_total_formatted' => $this->formatAmount($reversedGrandTotal),
            'student' => $student,
            'collector' => $collector,
            'date' => $date,
            'branch_name' => $branchName,
            'is_multiple_students' => $isMultipleStudents,
            'scope_count' => $scopeCollection->count(),
            'primary_active_method' => $primaryActiveMethod,
            'primary_active_trx_id' => $primaryActiveTrxId !== '' ? $primaryActiveTrxId : null,
            'latest_reversed_payment' => $latestReversed,
            'reversal_references' => $reversalRefs,
            'reversed_at_formatted' => $latestReversed?->reversed_at
                ? Carbon::parse($latestReversed->reversed_at)->timezone('Asia/Dhaka')->format('d-M-Y h:i A')
                : ($latestReversed?->payment_date ? date('d-M-Y', strtotime((string) $latestReversed->payment_date)) : 'N/A'),
            'reversed_by_name' => $latestReversed?->reversedBy?->name ?? ($latestReversed?->reversed_by ? 'Admin #' . $latestReversed->reversed_by : 'Authorized Admin'),
            'reversal_reason' => trim((string) ($latestReversed?->reversal_reason ?? '')) ?: 'No reason recorded',
        ];
    }

    /**
     * Build slip items for Bulk Individual POS or Selected Payments Individual POS.
     *
     * @param  Collection<int, FeePayment>  $payments
     * @return array<string, mixed>
     */
    public function buildBulkIndividualReceiptData(Collection $payments, string $receiptNo, bool $isSelectedMode = false): array
    {
        $validPayments = $payments
            ->filter(fn (FeePayment $p): bool => $p->invoice !== null)
            ->values();

        $orderedPayments = $isSelectedMode
            ? $validPayments->sortBy(fn (FeePayment $p): int => (int) $p->id)->values()
            : $this->sortPaymentsForReceipt($validPayments);

        $slipCards = $orderedPayments
            ->map(fn (FeePayment $payment): array => $this->buildSingleInvoiceReceiptData($payment->invoice, $payment))
            ->values();

        $invoices = $orderedPayments
            ->map(fn (FeePayment $payment): FeeInvoice => $payment->invoice)
            ->unique('id')
            ->values();

        return [
            'receipt_no' => $receiptNo,
            'slip_cards' => $slipCards,
            'invoices' => $invoices,
            'is_selected_mode' => $isSelectedMode,
        ];
    }

    /**
     * Format one Master Receipt payment line using strictly that payment's own
     * AdmissionPaymentHeadAllocation records (never invoice-level cumulative totals).
     *
     * @return array<string, mixed>
     */
    private function formatMasterReceiptItem(FeePayment $payment): array
    {
        $invoice = $payment->invoice;
        $isAdmission = $invoice ? $invoice->isAdmissionInvoice() : false;
        $isReversed = $payment->isReversed();

        $tuitionMonthLabel = null;
        if ($isAdmission && $invoice->admissionFeeStructure?->includes_monthly_tuition && !empty($invoice->admissionFeeStructure->tuition_month_number)) {
            $mNum = (int) $invoice->admissionFeeStructure->tuition_month_number;
            if ($mNum >= 1 && $mNum <= 12) {
                $tuitionMonthLabel = Carbon::createFromDate(2026, $mNum, 1)->format('F');
            }
        }

        if ($isAdmission) {
            $admStruct = $invoice->admissionFeeStructure;
            $pkgLabel = $admStruct?->displayPackageLabel() ?? 'Admission Fee Package';
            $structureName = trim((string) ($admStruct?->structure_name ?? ''));
            $label = $structureName !== ''
                ? "{$pkgLabel} — {$structureName}"
                : $pkgLabel;
            $monthLabel = $invoice->month_name ?: 'One Time';
        } else {
            $label = $invoice?->feeSetup?->category?->name ?? 'Fee Payment';
            $monthLabel = $invoice ? $this->resolveLegacyOrAdmissionMonth($invoice) : 'One Time';
        }

        $headLines = [];
        $headSelection = [
            'has_status_mismatch' => false,
            'missing_expected_allocations' => false,
            'used_provenance_fallback' => false,
        ];

        if ($isAdmission) {
            $headSelection = $this->selectOrderedPaymentHeadAllocations($payment);

            foreach ($headSelection['allocations'] as $alloc) {
                $allocDecimal = $this->toDecimal($alloc->allocated_paid_amount);
                $invHeadId = (int) $alloc->admission_invoice_head_allocation_id;
                $actualStatus = $alloc->status !== null ? (string) $alloc->status : null;
                $allocIsReversed = $alloc->isReversed();

                $headLines[] = [
                    'head_name' => $alloc->head_name_snapshot,
                    'category_name' => $alloc->fee_category_name_snapshot,
                    'is_tuition_head' => (bool) ($headSelection['tuition_map'][$invHeadId] ?? false),
                    'allocated_paid' => $allocDecimal,
                    'allocated_paid_formatted' => $this->formatAmount($allocDecimal),
                    'actual_status' => $actualStatus,
                    'is_reversed' => $allocIsReversed,
                    'is_unsynced_original' => $isReversed && !$allocIsReversed,
                ];
            }
        }

        $paidAmount = $this->toDecimal($payment->paid_amount);
        $reversedAmount = $isReversed
            ? $this->toDecimal($payment->reversed_amount ?: $payment->paid_amount)
            : '0.00';
        $finePaid = !$isAdmission ? $payment->fineAmountDecimal() : '0.00';
        $hasFine = bccomp($finePaid, '0.00', 2) > 0;
        $tuitionPaid = $hasFine ? $payment->tuitionAmountDecimal() : $paidAmount;

        return [
            'payment' => $payment,
            'invoice' => $invoice,
            'student' => $payment->student,
            'is_admission' => $isAdmission,
            'is_reversed' => $isReversed,
            'receipt_no' => $payment->receipt_no,
            'invoice_no' => $invoice?->invoice_no ?? 'N/A',
            'label' => $label,
            'tuition_month_label' => $tuitionMonthLabel,
            'month_label' => $monthLabel,
            'has_fine' => $hasFine,
            'fine_source' => $invoice?->fine_source ?? null,
            'tuition_paid' => $tuitionPaid,
            'tuition_paid_formatted' => $this->formatAmount($tuitionPaid),
            'fine_paid' => $finePaid,
            'fine_paid_formatted' => $this->formatAmount($finePaid),
            'paid_amount' => $paidAmount,
            'paid_amount_formatted' => $this->formatAmount($paidAmount),
            'reversed_amount' => $reversedAmount,
            'reversed_amount_formatted' => $this->formatAmount($reversedAmount),
            'reversal_reference' => $payment->reversal_reference,
            'reversal_reason' => $payment->reversal_reason,
            'reversed_at_formatted' => $payment->reversed_at
                ? Carbon::parse($payment->reversed_at)->timezone('Asia/Dhaka')->format('d-M-Y h:i A')
                : null,
            'reversed_by_name' => $payment->reversedBy?->name,
            'head_lines' => $headLines,
            'has_alloc_status_mismatch' => $headSelection['has_status_mismatch'],
            'missing_expected_allocations' => $headSelection['missing_expected_allocations'],
            'used_alloc_provenance_fallback' => $headSelection['used_provenance_fallback'],
        ];
    }

    /**
     * Select and deterministically order a single FeePayment's AdmissionPaymentHeadAllocation
     * rows with strict status isolation:
     * - Active payments accept ONLY explicit `status === 'Active'` rows (NULL, missing,
     *   Reversed, or any other status is never treated as Active).
     * - Reversed payments use explicit `status === 'Reversed'` rows, and may surface
     *   clear-provenance unsynced explicit `status === 'Active'` original rows
     *   (`fee_payment_id` + `fee_invoice_id` match) only as explicitly tagged audit
     *   provenance (never classified as active collected amounts or fake Reversed).
     *
     * @return array{
     *     allocations: Collection<int, AdmissionPaymentHeadAllocation>,
     *     is_payment_reversed: bool,
     *     used_provenance_fallback: bool,
     *     has_status_mismatch: bool,
     *     missing_expected_allocations: bool,
     *     tuition_map: array<int, bool>
     * }
     */
    public function selectOrderedPaymentHeadAllocations(FeePayment $payment): array
    {
        $invoice = $payment->invoice;
        $sortOrderByInvoiceHeadId = [];
        $tuitionMap = [];

        if ($invoice) {
            /** @var Collection<int, AdmissionInvoiceHeadAllocation> $invHeads */
            $invHeads = $invoice->relationLoaded('admissionHeadAllocations')
                ? $invoice->admissionHeadAllocations
                : $invoice->admissionHeadAllocations()->get();

            foreach ($invHeads as $invHead) {
                $headId = (int) $invHead->id;
                $sortOrderByInvoiceHeadId[$headId] = (int) $invHead->sort_order;
                $tuitionMap[$headId] = (bool) $invHead->is_tuition_head;
            }
        }

        /** @var Collection<int, AdmissionPaymentHeadAllocation> $payAllocs */
        $payAllocs = $payment->relationLoaded('admissionHeadAllocations')
            ? $payment->admissionHeadAllocations
            : $payment->admissionHeadAllocations()->get();

        // Restrict strictly to proven child rows of this exact payment & invoice.
        $provenanceScoped = $payAllocs->filter(
            fn (AdmissionPaymentHeadAllocation $alloc): bool => (int) $alloc->fee_payment_id === (int) $payment->id
                && (int) $alloc->fee_invoice_id === (int) $payment->fee_invoice_id
        )->values();

        $isPaymentReversed = $payment->isReversed();
        $usedProvenanceFallback = false;
        $hasStatusMismatch = false;
        $missingExpectedAllocations = false;

        if (!$isPaymentReversed) {
            // Active payment: strictly explicit Active allocations ONLY (NULL, missing, or Reversed never count).
            $selected = $provenanceScoped
                ->filter(fn (AdmissionPaymentHeadAllocation $alloc): bool => $alloc->status === 'Active')
                ->values();

            if ($selected->isEmpty()) {
                $missingExpectedAllocations = true;
                $hasStatusMismatch = $provenanceScoped->isNotEmpty();
            }
        } else {
            // Reversed payment: prefer strictly explicit Reversed allocations.
            $selected = $provenanceScoped
                ->filter(fn (AdmissionPaymentHeadAllocation $alloc): bool => $alloc->status === 'Reversed')
                ->values();

            if ($selected->isEmpty()) {
                $missingExpectedAllocations = true;
                // Only preserve unambiguous unsynced explicit Active original rows on the Reversed audit path.
                $unsyncedOriginals = $provenanceScoped
                    ->filter(fn (AdmissionPaymentHeadAllocation $alloc): bool => $alloc->status === 'Active')
                    ->values();

                if ($unsyncedOriginals->isNotEmpty()) {
                    $selected = $unsyncedOriginals;
                    $usedProvenanceFallback = true;
                    $hasStatusMismatch = true;
                }
            }
        }

        $ordered = $selected->sort(function (AdmissionPaymentHeadAllocation $a, AdmissionPaymentHeadAllocation $b) use ($sortOrderByInvoiceHeadId): int {
            $invHeadA = (int) $a->admission_invoice_head_allocation_id;
            $invHeadB = (int) $b->admission_invoice_head_allocation_id;

            $orderA = $sortOrderByInvoiceHeadId[$invHeadA] ?? PHP_INT_MAX;
            $orderB = $sortOrderByInvoiceHeadId[$invHeadB] ?? PHP_INT_MAX;
            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }

            if ($invHeadA !== $invHeadB) {
                return $invHeadA <=> $invHeadB;
            }

            return (int) $a->id <=> (int) $b->id;
        })->values();

        return [
            'allocations' => $ordered,
            'is_payment_reversed' => $isPaymentReversed,
            'used_provenance_fallback' => $usedProvenanceFallback,
            'has_status_mismatch' => $hasStatusMismatch,
            'missing_expected_allocations' => $missingExpectedAllocations,
            'tuition_map' => $tuitionMap,
        ];
    }

    /**
     * Build head-wise breakdown rows for an Admission Invoice POS or Receipt-Scoped Slip.
     *
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     audit: array{has_status_mismatch: bool, missing_expected_allocations: bool, used_provenance_fallback: bool}
     * }
     */
    private function buildAdmissionInvoiceHeadRows(FeeInvoice $invoice, ?FeePayment $scopedPayment): array
    {
        /** @var Collection<int, AdmissionInvoiceHeadAllocation> $invoiceHeads */
        $invoiceHeads = $invoice->relationLoaded('admissionHeadAllocations')
            ? $invoice->admissionHeadAllocations
            : $invoice->admissionHeadAllocations()->with('category')->get();

        $orderedHeads = $invoiceHeads
            ->sort(fn (AdmissionInvoiceHeadAllocation $a, AdmissionInvoiceHeadAllocation $b): int => [$a->sort_order, $a->id] <=> [$b->sort_order, $b->id])
            ->values();

        $scopedAllocByInvHeadId = collect();
        $audit = [
            'has_status_mismatch' => false,
            'missing_expected_allocations' => false,
            'used_provenance_fallback' => false,
        ];

        if ($scopedPayment) {
            $selection = $this->selectOrderedPaymentHeadAllocations($scopedPayment);
            $scopedAllocByInvHeadId = $selection['allocations']->groupBy('admission_invoice_head_allocation_id');
            $audit = [
                'has_status_mismatch' => $selection['has_status_mismatch'],
                'missing_expected_allocations' => $selection['missing_expected_allocations'],
                'used_provenance_fallback' => $selection['used_provenance_fallback'],
            ];
        }

        $rows = [];
        foreach ($orderedHeads as $head) {
            $gross = $this->toDecimal($head->amount);
            $discount = $this->toDecimal($head->discount);
            $net = $this->toDecimal($head->net_amount);
            $due = $this->toDecimal($head->due_amount);

            if ($scopedPayment) {
                $matched = $scopedAllocByInvHeadId->get($head->id, collect());
                $scopedSum = '0.00';
                foreach ($matched as $allocRow) {
                    $scopedSum = bcadd($scopedSum, $this->toDecimal($allocRow->allocated_paid_amount), 2);
                }

                $paid = $scopedPayment->isReversed() ? '0.00' : $scopedSum;
                $reversedPaid = $scopedPayment->isReversed() ? $scopedSum : '0.00';
            } else {
                $paid = $this->toDecimal($head->allocated_paid_amount);
                $reversedPaid = '0.00';
            }

            $rows[] = [
                'head_name' => $head->head_name_snapshot,
                'category_name' => $head->fee_category_name_snapshot,
                'is_tuition_head' => (bool) $head->is_tuition_head,
                'is_discountable' => (bool) $head->is_discountable,
                'gross' => $gross,
                'gross_formatted' => $this->formatAmount($gross),
                'discount' => $discount,
                'discount_formatted' => $this->formatAmount($discount),
                'net' => $net,
                'net_formatted' => $this->formatAmount($net),
                'paid' => $paid,
                'paid_formatted' => $this->formatAmount($paid),
                'reversed_paid' => $reversedPaid,
                'reversed_paid_formatted' => $this->formatAmount($reversedPaid),
                'due' => $due,
                'due_formatted' => $this->formatAmount($due),
            ];
        }

        return [
            'rows' => $rows,
            'audit' => $audit,
        ];
    }

    /**
     * Resolve authoritative payment metadata without ever exposing a Reversed payment
     * as active tender or synthesizing a fake method on a Waived invoice.
     *
     * @param  Collection<int, FeePayment>  $activePayments
     * @param  Collection<int, FeePayment>  $reversedPayments
     * @return array<string, mixed>
     */
    private function resolveSinglePaymentMeta(
        FeeInvoice $invoice,
        bool $isAdmission,
        bool $isWaived,
        ?FeePayment $scopedPayment,
        bool $scopedIsReversed,
        ?FeePayment $primaryActivePayment,
        Collection $activePayments,
        Collection $reversedPayments
    ): array {
        if ($scopedPayment && $scopedIsReversed) {
            return [
                'mode' => 'scoped_reversed',
                'method' => null,
                'trx_id' => null,
                'receipt_no' => $scopedPayment->receipt_no,
                'active_receipt_nos' => [],
                'collector_name' => $scopedPayment->collector?->name,
                'reversal_reference' => $scopedPayment->reversal_reference,
                'reversal_reason' => trim((string) ($scopedPayment->reversal_reason ?? '')) ?: 'No reason recorded',
                'reversed_by_name' => $scopedPayment->reversedBy?->name ?? ($scopedPayment->reversed_by ? 'Admin #' . $scopedPayment->reversed_by : 'Authorized Admin'),
                'reversed_at_formatted' => $scopedPayment->reversed_at
                    ? Carbon::parse($scopedPayment->reversed_at)->timezone('Asia/Dhaka')->format('d-M-Y h:i A')
                    : null,
            ];
        }

        if ($isWaived && $activePayments->isEmpty()) {
            return [
                'mode' => 'waived',
                'method' => null,
                'trx_id' => null,
                'receipt_no' => null,
                'active_receipt_nos' => [],
                'collector_name' => null,
                'settlement_text' => '100% Discount Waived (No Payment Required)',
            ];
        }

        if ($primaryActivePayment) {
            $trxId = trim((string) ($primaryActivePayment->transaction_id ?? ''));
            return [
                'mode' => 'active',
                'method' => strtoupper((string) ($primaryActivePayment->payment_method ?: 'Cash')),
                'trx_id' => $trxId !== '' ? $trxId : null,
                'receipt_no' => $primaryActivePayment->receipt_no,
                'active_receipt_nos' => $scopedPayment
                    ? [$primaryActivePayment->receipt_no]
                    : $activePayments->pluck('receipt_no')->filter()->values()->all(),
                'collector_name' => $primaryActivePayment->collector?->name,
            ];
        }

        // Preserve original Legacy unpaid behavior strictly when Legacy has zero reversals.
        if (!$isAdmission && $reversedPayments->isEmpty()) {
            return [
                'mode' => 'legacy_unpaid',
                'method' => 'CASH',
                'trx_id' => null,
                'receipt_no' => null,
                'active_receipt_nos' => [],
                'collector_name' => null,
            ];
        }

        return [
            'mode' => 'no_active_payment',
            'method' => null,
            'trx_id' => null,
            'receipt_no' => null,
            'active_receipt_nos' => [],
            'collector_name' => null,
        ];
    }

    private function resolveLegacyOrAdmissionMonth(FeeInvoice $invoice): string
    {
        if ($invoice->isAdmissionInvoice() || $invoice->isAdmissionInvoiceNumber()) {
            return 'One Time';
        }

        $monthName = 'One Time';
        if ($invoice->feeSetup) {
            if ($invoice->feeSetup->fee_month && strtolower((string) $invoice->feeSetup->fee_month) !== 'monthly') {
                $monthName = (string) $invoice->feeSetup->fee_month;
            } elseif ($invoice->due_date) {
                $monthName = date('F', strtotime((string) $invoice->due_date));
            } else {
                $monthName = date('F', strtotime((string) $invoice->created_at));
            }
        }

        return $monthName;
    }

    private function resolvePaymentSortMonthOrder(FeePayment $payment): int
    {
        $invoice = $payment->invoice;
        if (!$invoice || $invoice->isAdmissionInvoice()) {
            return 99;
        }

        $setupMonth = strtolower(trim((string) ($invoice->feeSetup->fee_month ?? '')));
        if ($setupMonth !== '' && isset(self::MONTH_ORDER_MAP[$setupMonth])) {
            return self::MONTH_ORDER_MAP[$setupMonth];
        }

        if ($invoice->invoice_no && preg_match('/^INV-\d{4}(0[1-9]|1[0-2])-/i', (string) $invoice->invoice_no, $matches)) {
            return (int) $matches[1];
        }

        $monthName = strtolower(trim((string) ($invoice->month_name ?? '')));
        if ($monthName !== '' && isset(self::MONTH_ORDER_MAP[$monthName])) {
            return self::MONTH_ORDER_MAP[$monthName];
        }

        return 99;
    }

    private function resolvePaymentSortLabel(FeePayment $payment): string
    {
        $invoice = $payment->invoice;
        if (!$invoice) {
            return '';
        }

        if ($invoice->isAdmissionInvoice()) {
            return trim((string) ($invoice->admissionFeeStructure?->structure_name ?? 'Admission Fee Package'));
        }

        return trim((string) ($invoice->feeSetup?->category?->name ?? ''));
    }

    public function toDecimal(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }

        $cleaned = trim(str_replace([',', ' '], '', (string) $value));
        if ($cleaned === '' || !is_numeric($cleaned)) {
            return '0.00';
        }

        return bcadd($cleaned, '0.00', 2);
    }

    public function formatAmount(mixed $value): string
    {
        return NumberToWords::formatDecimal($this->toDecimal($value));
    }
}
