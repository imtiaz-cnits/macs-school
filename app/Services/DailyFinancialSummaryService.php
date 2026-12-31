<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Authoritative "Today" (Asia/Dhaka) Daily Financial Summary service shared across
 * Accounts, Financial Statement, Class-Wise Report, Fee Reports, Category Summary,
 * Admission Report, Receipts List, and Expenses List.
 *
 * Guarantees:
 * - Always resolves "Today" in `Asia/Dhaka` (independent of custom report date filters).
 * - Uses PHP-computed storage-timezone bounds (`whereBetween`) for timestamp tables so
 *   queries behave identically on MySQL and `sqlite :memory:` (zero MySQL-only `CONVERT_TZ`).
 * - Pure BCMath decimal arithmetic (`bcadd`, `bcsub`, `bccomp`) with zero float drift.
 * - Strict active ledger isolation (`fee_payments.status = 'Active'`, excludes cancelled invoices).
 * - Canonical branch scoping (`COALESCE(fee_invoices.branch_id, students.branch_id)` for fees
 *   and discounts; `expenses.branch_id` for expenses).
 * - RBAC gating: restricted queries are skipped and unauthorized totals return `null`.
 */
class DailyFinancialSummaryService
{
    public const TIMEZONE = 'Asia/Dhaka';

    /**
     * Build the RBAC-gated daily financial summary payload for Today (Asia/Dhaka).
     *
     * @return array{
     *     date_iso: string,
     *     date_label: string,
     *     timezone: string,
     *     branch_id: ?int,
     *     branch_label: string,
     *     permissions: array{
     *         can_view_collections: bool,
     *         can_view_admission: bool,
     *         can_view_discounts: bool,
     *         can_view_expenses: bool,
     *         can_view_net_cashflow: bool
     *     },
     *     fee_collection_total: ?string,
     *     fee_collection_total_formatted: ?string,
     *     receipt_count: ?int,
     *     admission_collection_total: ?string,
     *     admission_collection_total_formatted: ?string,
     *     admission_payment_count: ?int,
     *     discounts_granted_total: ?string,
     *     discounts_granted_total_formatted: ?string,
     *     discount_adjustment_count: ?int,
     *     expenses_total: ?string,
     *     expenses_total_formatted: ?string,
     *     expense_count: ?int,
     *     net_cashflow: ?string,
     *     net_cashflow_formatted: ?string
     * }
     */
    public function forToday(?int $branchId = null, ?User $user = null, ?string $dateOverride = null): array
    {
        $normalizedBranchId = ($branchId !== null && $branchId > 0) ? $branchId : null;
        $todayCarbon = $this->resolveDhakaDate($dateOverride);
        $todayIso = $todayCarbon->toDateString();

        $branchLabel = 'All Branches';
        if ($normalizedBranchId !== null && Schema::hasTable('branches')) {
            $branchName = Branch::whereKey($normalizedBranchId)->value('branch_name');
            $branchLabel = is_string($branchName) && trim($branchName) !== ''
                ? trim($branchName)
                : ('Branch #' . $normalizedBranchId);
        }

        $permissions = $this->resolvePermissions($user);

        // 1. Active Fee Collections & Admission/Session Share (Today, Asia/Dhaka)
        $feeCollectionTotal = '0.00';
        $receiptCount = 0;
        $admissionCollectionTotal = '0.00';
        $admissionPaymentCount = 0;

        if (($permissions['can_view_collections'] || $permissions['can_view_admission']) && Schema::hasTable('fee_payments')) {
            $hasPaymentStatus = Schema::hasColumn('fee_payments', 'status');
            $hasInvoicesTable = Schema::hasTable('fee_invoices');
            $hasStudentsTable = Schema::hasTable('students');
            $hasAdmissionCol = $hasInvoicesTable
                && app(FeeReceiptService::class)->admissionTablesAvailable()
                && Schema::hasColumn('fee_invoices', 'admission_fee_structure_id');

            $paymentQuery = DB::table('fee_payments')
                ->whereDate('fee_payments.payment_date', $todayIso);

            if ($hasPaymentStatus) {
                $paymentQuery->where('fee_payments.status', 'Active');
            }

            if ($hasInvoicesTable) {
                $paymentQuery->leftJoin('fee_invoices', 'fee_invoices.id', '=', 'fee_payments.fee_invoice_id')
                    ->where(function ($q): void {
                        $q->whereNull('fee_invoices.id')
                          ->orWhere('fee_invoices.status', '!=', 'Cancelled');
                    });
            }

            if ($hasStudentsTable) {
                $paymentQuery->leftJoin('students', 'students.id', '=', 'fee_payments.student_id');
            }

            if ($normalizedBranchId !== null) {
                if ($hasInvoicesTable && $hasStudentsTable) {
                    $paymentQuery->whereRaw('COALESCE(fee_invoices.branch_id, students.branch_id) = ?', [$normalizedBranchId]);
                } elseif ($hasInvoicesTable) {
                    $paymentQuery->where('fee_invoices.branch_id', $normalizedBranchId);
                } elseif ($hasStudentsTable) {
                    $paymentQuery->where('students.branch_id', $normalizedBranchId);
                }
            }

            $selectCols = [
                'fee_payments.paid_amount',
                'fee_payments.receipt_no',
            ];
            if ($hasAdmissionCol) {
                $selectCols[] = 'fee_invoices.admission_fee_structure_id';
            }

            $distinctReceipts = [];
            $emptyReceiptRows = 0;

            foreach ($paymentQuery->select($selectCols)->cursor() as $row) {
                $paidAmount = $this->toDecimal($row->paid_amount ?? '0');
                $feeCollectionTotal = bcadd($feeCollectionTotal, $paidAmount, 2);

                $receiptNo = trim((string) ($row->receipt_no ?? ''));
                if ($receiptNo !== '') {
                    $distinctReceipts[$receiptNo] = true;
                } else {
                    $emptyReceiptRows++;
                }

                if ($hasAdmissionCol && !empty($row->admission_fee_structure_id)) {
                    $admissionCollectionTotal = bcadd($admissionCollectionTotal, $paidAmount, 2);
                    $admissionPaymentCount++;
                }
            }

            $receiptCount = count($distinctReceipts) + $emptyReceiptRows;
        }

        // 2. Discounts Granted Today (fee_adjustment_logs, storage-TZ safe window)
        $discountsGrantedTotal = '0.00';
        $discountAdjustmentCount = 0;

        if ($permissions['can_view_discounts'] && Schema::hasTable('fee_adjustment_logs')) {
            $storageTz = (string) (config('app.timezone') ?: self::TIMEZONE);
            $dayStart = $todayCarbon->startOfDay()->setTimezone($storageTz)->format('Y-m-d H:i:s');
            $dayEnd = $todayCarbon->endOfDay()->setTimezone($storageTz)->format('Y-m-d H:i:s');

            $hasInvoicesTable = Schema::hasTable('fee_invoices');
            $hasStudentsTable = Schema::hasTable('students');

            $discountQuery = DB::table('fee_adjustment_logs')
                ->whereBetween('fee_adjustment_logs.created_at', [$dayStart, $dayEnd]);

            if ($hasInvoicesTable) {
                $discountQuery->leftJoin('fee_invoices', 'fee_invoices.id', '=', 'fee_adjustment_logs.fee_invoice_id')
                    ->where(function ($q): void {
                        $q->whereNull('fee_invoices.id')
                          ->orWhere('fee_invoices.status', '!=', 'Cancelled');
                    });
            }

            if ($hasStudentsTable) {
                $discountQuery->leftJoin('students', 'students.id', '=', 'fee_adjustment_logs.student_id');
            }

            if ($normalizedBranchId !== null) {
                if ($hasInvoicesTable && $hasStudentsTable) {
                    $discountQuery->whereRaw('COALESCE(fee_invoices.branch_id, students.branch_id) = ?', [$normalizedBranchId]);
                } elseif ($hasInvoicesTable) {
                    $discountQuery->where('fee_invoices.branch_id', $normalizedBranchId);
                } elseif ($hasStudentsTable) {
                    $discountQuery->where('students.branch_id', $normalizedBranchId);
                }
            }

            foreach ($discountQuery->select([
                'fee_adjustment_logs.previous_discount',
                'fee_adjustment_logs.new_discount',
            ])->cursor() as $log) {
                $prevDisc = $this->toDecimal($log->previous_discount ?? '0');
                $newDisc = $this->toDecimal($log->new_discount ?? '0');
                $delta = bcsub($newDisc, $prevDisc, 2);

                if (bccomp($delta, '0.00', 2) > 0) {
                    $discountsGrantedTotal = bcadd($discountsGrantedTotal, $delta, 2);
                    $discountAdjustmentCount++;
                }
            }
        }

        // 3. Expenses Today (Asia/Dhaka + branch_id)
        $expensesTotal = '0.00';
        $expenseCount = 0;

        if ($permissions['can_view_expenses'] && Schema::hasTable('expenses')) {
            $expenseQuery = DB::table('expenses')
                ->whereDate('expense_date', $todayIso);

            if ($normalizedBranchId !== null) {
                $expenseQuery->where('branch_id', $normalizedBranchId);
            }

            foreach ($expenseQuery->select(['amount'])->cursor() as $exp) {
                $expensesTotal = bcadd($expensesTotal, $this->toDecimal($exp->amount ?? '0'), 2);
                $expenseCount++;
            }
        }

        // 4. Net Cashflow (Collection - Expenses, only when user can view both)
        $netCashflow = $permissions['can_view_net_cashflow']
            ? bcsub($feeCollectionTotal, $expensesTotal, 2)
            : null;

        return [
            'date_iso' => $todayIso,
            'date_label' => $todayCarbon->format('d M Y'),
            'timezone' => self::TIMEZONE,
            'branch_id' => $normalizedBranchId,
            'branch_label' => $branchLabel,
            'permissions' => $permissions,
            'fee_collection_total' => $permissions['can_view_collections'] ? $feeCollectionTotal : null,
            'fee_collection_total_formatted' => $permissions['can_view_collections'] ? $this->formatAmount($feeCollectionTotal) : null,
            'receipt_count' => $permissions['can_view_collections'] ? $receiptCount : null,
            'admission_collection_total' => $permissions['can_view_admission'] ? $admissionCollectionTotal : null,
            'admission_collection_total_formatted' => $permissions['can_view_admission'] ? $this->formatAmount($admissionCollectionTotal) : null,
            'admission_payment_count' => $permissions['can_view_admission'] ? $admissionPaymentCount : null,
            'discounts_granted_total' => $permissions['can_view_discounts'] ? $discountsGrantedTotal : null,
            'discounts_granted_total_formatted' => $permissions['can_view_discounts'] ? $this->formatAmount($discountsGrantedTotal) : null,
            'discount_adjustment_count' => $permissions['can_view_discounts'] ? $discountAdjustmentCount : null,
            'expenses_total' => $permissions['can_view_expenses'] ? $expensesTotal : null,
            'expenses_total_formatted' => $permissions['can_view_expenses'] ? $this->formatAmount($expensesTotal) : null,
            'expense_count' => $permissions['can_view_expenses'] ? $expenseCount : null,
            'net_cashflow' => $netCashflow,
            'net_cashflow_formatted' => $netCashflow !== null ? $this->formatAmount($netCashflow) : null,
        ];
    }

    /**
     * Resolve RBAC visibility flags for daily financial metrics.
     *
     * @return array{
     *     can_view_collections: bool,
     *     can_view_admission: bool,
     *     can_view_discounts: bool,
     *     can_view_expenses: bool,
     *     can_view_net_cashflow: bool
     * }
     */
    protected function resolvePermissions(?User $user): array
    {
        $hasAny = static function (?User $actor, array $slugs): bool {
            if (!$actor || !method_exists($actor, 'hasAccess')) {
                return false;
            }
            foreach ($slugs as $slug) {
                if ($actor->hasAccess($slug)) {
                    return true;
                }
            }
            return false;
        };

        $canViewCollections = $hasAny($user, [
            'fees.payments.view',
            'fees.collection.view',
            'fees.collection.collect',
            'reports.fee_collections.view',
            'reports.category_summary.view',
            'reports.financial_statement.view',
            'reports.class_wise.view',
            'reports.admission.view',
        ]);

        $canViewAdmission = $hasAny($user, [
            'reports.admission.view',
            'reports.financial_statement.view',
        ]);

        $canViewDiscounts = $hasAny($user, [
            'fees.collection.view',
            'fees.payments.view',
            'reports.fee_collections.view',
            'reports.admission.view',
            'reports.financial_statement.view',
        ]);

        $canViewExpenses = $hasAny($user, [
            'expenses.view',
            'expenses.create',
            'expenses.edit',
            'reports.financial_statement.view',
        ]);

        return [
            'can_view_collections' => $canViewCollections,
            'can_view_admission' => $canViewAdmission,
            'can_view_discounts' => $canViewDiscounts,
            'can_view_expenses' => $canViewExpenses,
            'can_view_net_cashflow' => $canViewCollections && $canViewExpenses,
        ];
    }

    protected function resolveDhakaDate(?string $dateOverride): CarbonImmutable
    {
        if ($dateOverride !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($dateOverride)) === 1) {
            return CarbonImmutable::createFromFormat('Y-m-d', trim($dateOverride), self::TIMEZONE);
        }

        return CarbonImmutable::now(self::TIMEZONE);
    }

    protected function toDecimal(mixed $value): string
    {
        $raw = trim((string) ($value ?? '0'));
        if ($raw === '' || !is_numeric($raw)) {
            return '0.00';
        }

        // Format via number_format only when scientific notation appears (e.g. SQLite floats).
        if (stripos($raw, 'e') !== false) {
            return number_format((float) $raw, 2, '.', '');
        }

        return bcadd($raw, '0.00', 2);
    }

    protected function formatAmount(string $decimal): string
    {
        return number_format((float) $this->toDecimal($decimal), 2);
    }
}
