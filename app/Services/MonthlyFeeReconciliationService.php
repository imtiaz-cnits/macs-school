<?php

namespace App\Services;

use App\Models\FeeAdjustmentLog;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\SessionYear;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shared read-only preview & transactional bulk reconciliation engine for syncing
 * standalone `Monthly Fee` invoices to the target session's active `FeeSetup` rate
 * after removing prior-session custom fee carry-over (Options A2-3, A3-2).
 *
 * Strictly skips:
 * - Cancelled invoices
 * - Any invoice with paid_amount > 0 or any active FeePayment row
 * - Admission / Promoted Session Fee packages (`admission_fee_structure_id IS NOT NULL`)
 * - All non-target sessions (e.g., 2026)
 * - All Monthly Exam Fee & Term Exam Fee invoices (preserving exam/term waivers)
 */
class MonthlyFeeReconciliationService
{
    public const CHUNK_SIZE = 100;

    /**
     * Metadata-only schema readiness check (zero data queries).
     */
    public function schemaReady(): bool
    {
        return Schema::hasTable('fee_invoices')
            && Schema::hasTable('fee_setups')
            && Schema::hasTable('fee_adjustment_logs')
            && Schema::hasTable('fee_payments')
            && Schema::hasTable('student_custom_fees')
            && Schema::hasColumn('student_custom_fees', 'session_year_id');
    }

    /**
     * Strictly read-only dry-run preview (0 DB writes, zero PII).
     *
     * @return array<string, mixed>
     */
    public function preview(
        SessionYear $session,
        ?int $branchId = null,
        ?int $classId = null,
        bool $includeNewAdmissions = true,
        bool $reopenZeroCashPaid = true
    ): array {
        $eval = $this->evaluateInvoices($session, $branchId, $classId, $includeNewAdmissions, $reopenZeroCashPaid);
        unset($eval['candidates']);

        return $eval;
    }

    /**
     * Execute chunked transactional reconciliation with `lockForUpdate()` safety
     * and full `FeeAdjustmentLog` before/after snapshots (Option A2-3, A3-2).
     *
     * @return array<string, mixed>
     */
    public function reconcile(
        SessionYear $session,
        int $actorUserId,
        ?int $branchId = null,
        ?int $classId = null,
        bool $includeNewAdmissions = true,
        bool $reopenZeroCashPaid = true
    ): array {
        if (!app()->runningUnitTests()) {
            @set_time_limit(180);
        }

        $eval = $this->evaluateInvoices($session, $branchId, $classId, $includeNewAdmissions, $reopenZeroCashPaid);
        $candidates = $eval['candidates'];
        unset($eval['candidates']);

        $updatedCount = 0;
        $loggedCount = 0;
        $skippedOnLock = 0;
        $actualDelta = '0.00';

        if (!empty($candidates)) {
            $sessionLabel = (string) $session->session_name;

            foreach (array_chunk($candidates, self::CHUNK_SIZE) as $chunk) {
                $chunkMap = [];
                $chunkIds = [];
                foreach ($chunk as $item) {
                    $chunkMap[(int) $item['invoice_id']] = $item;
                    $chunkIds[] = (int) $item['invoice_id'];
                }

                DB::transaction(function () use (
                    $chunkIds,
                    $chunkMap,
                    $actorUserId,
                    $sessionLabel,
                    &$updatedCount,
                    &$loggedCount,
                    &$skippedOnLock,
                    &$actualDelta
                ): void {
                    $lockedInvoices = FeeInvoice::query()
                        ->whereIn('id', $chunkIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    $activePaymentIds = FeePayment::query()
                        ->whereIn('fee_invoice_id', $chunkIds)
                        ->where('status', 'Active')
                        ->distinct()
                        ->pluck('fee_invoice_id')
                        ->flip()
                        ->all();

                    $studentIds = $lockedInvoices->pluck('student_id')->map(static fn ($id): int => (int) $id)->unique()->all();
                    $identities = !empty($studentIds)
                        ? Student::whereIn('id', $studentIds)->pluck('student_identity', 'id')->all()
                        : [];

                    foreach ($lockedInvoices as $inv) {
                        $meta = $chunkMap[(int) $inv->id] ?? null;
                        if (!$meta) {
                            continue;
                        }

                        // Re-verify invariants under row lock.
                        if (
                            $inv->admission_fee_structure_id !== null
                            || $inv->status === 'Cancelled'
                            || bccomp((string) ($inv->paid_amount ?? '0'), '0.00', 2) !== 0
                            || array_key_exists($inv->id, $activePaymentIds)
                        ) {
                            $skippedOnLock++;
                            continue;
                        }

                        $prevAmount = bcadd((string) $inv->amount, '0.00', 2);
                        $prevDiscount = bcadd((string) $inv->discount, '0.00', 2);
                        $prevNet = bcadd((string) $inv->net_amount, '0.00', 2);
                        $prevDue = bcadd((string) $inv->due_amount, '0.00', 2);
                        $prevStatus = (string) $inv->status;

                        $newAmount = (string) $meta['new_amount'];
                        $newDiscount = '0.00';
                        $newNet = $newAmount;
                        $fineAmt = $inv->fineAmountDecimal();
                        $newDue = bcadd($newNet, $fineAmt, 2);
                        $newStatus = bccomp($newDue, '0.00', 2) <= 0 ? 'Paid' : 'Unpaid';

                        if (
                            $prevStatus === $newStatus
                            && bccomp($prevAmount, $newAmount, 2) === 0
                            && bccomp($prevDiscount, $newDiscount, 2) === 0
                            && bccomp($prevNet, $newNet, 2) === 0
                            && bccomp($prevDue, $newDue, 2) === 0
                        ) {
                            $skippedOnLock++;
                            continue;
                        }

                        $inv->amount = $newAmount;
                        $inv->discount = $newDiscount;
                        $inv->net_amount = $newNet;
                        $inv->due_amount = $newDue;
                        $inv->status = $newStatus;
                        $inv->save();

                        $deltaRaw = bcsub($newNet, $prevNet, 2);
                        $absDelta = bccomp($deltaRaw, '0.00', 2) < 0 ? bcmul($deltaRaw, '-1', 2) : $deltaRaw;

                        $reason = match ($meta['bucket']) {
                            'promoted_zero_paid_reopen' => "Session {$sessionLabel} monthly fee reset: reopened 0-cash waived invoice to updated FeeSetup.",
                            'promoted_unpaid' => "Session {$sessionLabel} monthly fee reset: synced to updated FeeSetup (prior-session discount cleared).",
                            default => "Session {$sessionLabel} monthly fee synced to updated FeeSetup.",
                        };

                        FeeAdjustmentLog::create([
                            'fee_invoice_id' => $inv->id,
                            'student_id' => $inv->student_id,
                            'user_id' => $actorUserId > 0 ? $actorUserId : null,
                            'invoice_no' => $inv->invoice_no,
                            'student_identity' => $identities[$inv->student_id] ?? null,
                            'mode' => 'set_amount',
                            'scope' => 'single',
                            'adjustment_amount' => $absDelta,
                            'previous_amount' => $prevAmount,
                            'previous_discount' => $prevDiscount,
                            'previous_net_amount' => $prevNet,
                            'previous_due_amount' => $prevDue,
                            'new_amount' => $newAmount,
                            'new_discount' => $newDiscount,
                            'new_net_amount' => $newNet,
                            'new_due_amount' => $newDue,
                            'paid_amount' => '0.00',
                            'reason' => mb_substr($reason, 0, 255),
                        ]);

                        $updatedCount++;
                        $loggedCount++;
                        $actualDelta = bcadd($actualDelta, $deltaRaw, 2);
                    }
                });
            }
        }

        $eval['updated_count'] = $updatedCount;
        $eval['logged_count'] = $loggedCount;
        $eval['skipped_on_lock'] = $skippedOnLock;
        $eval['actual_net_delta'] = $actualDelta;

        return $eval;
    }

    /**
     * Evaluate all standalone Monthly Fee invoices in target session without mutating DB state.
     *
     * @return array<string, mixed>
     */
    protected function evaluateInvoices(
        SessionYear $session,
        ?int $branchId = null,
        ?int $classId = null,
        bool $includeNewAdmissions = true,
        bool $reopenZeroCashPaid = true
    ): array {
        $totals = [
            'eligible_count' => 0,
            'promoted_unpaid_count' => 0,
            'promoted_zero_paid_count' => 0,
            'new_admission_unpaid_count' => 0,
            'new_admission_zero_paid_count' => 0,
            'skipped_cancelled' => 0,
            'skipped_cash_paid' => 0,
            'skipped_no_setup' => 0,
            'skipped_zero_paid_disabled' => 0,
            'skipped_new_admissions_disabled' => 0,
            'already_synced' => 0,
            'total_old_net' => '0.00',
            'total_new_net' => '0.00',
            'net_delta' => '0.00',
            'preserved_exam_waivers_count' => 0,
        ];

        $monthlyCatId = FeeCategory::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', ['monthly fee'])
            ->value('id');

        if ($monthlyCatId === null) {
            return [
                'session' => ['id' => (int) $session->id, 'session_name' => (string) $session->session_name],
                'warning' => 'Monthly Fee category could not be resolved.',
                'totals' => $totals,
                'rows' => [],
                'candidates' => [],
            ];
        }
        $monthlyCatId = (int) $monthlyCatId;

        // Read-only count of preserved Exam / Term Fee 0.00 waivers for promoted students in target session.
        if (Schema::hasTable('student_academic_histories')) {
            $examCatIds = FeeCategory::query()
                ->whereRaw('LOWER(TRIM(name)) IN (?, ?)', ['monthly exam fee', 'term exam fee'])
                ->pluck('id')
                ->all();

            if (!empty($examCatIds)) {
                $waiverQuery = DB::table('student_custom_fees as scf')
                    ->join('students as s', 's.id', '=', 'scf.student_id')
                    ->whereIn('scf.fee_category_id', $examCatIds)
                    ->where('scf.amount', '=', '0.00')
                    ->where('s.session_year_id', $session->id)
                    ->whereExists(function ($sub) use ($session): void {
                        $sub->select(DB::raw(1))
                            ->from('student_academic_histories as sah')
                            ->whereColumn('sah.student_id', 's.id')
                            ->where('sah.session_year_id', '<', $session->id);
                    });

                if (Schema::hasColumn('student_custom_fees', 'session_year_id')) {
                    $waiverQuery->where('scf.session_year_id', $session->id);
                }
                if ($branchId !== null) {
                    $waiverQuery->where('s.branch_id', $branchId);
                }
                if ($classId !== null) {
                    $waiverQuery->where('s.class_id', $classId);
                }
                $totals['preserved_exam_waivers_count'] = (int) $waiverQuery->count();
            }
        }

        // Map active monthly recurring setups by (branch_id:class_id)
        $activeSetups = FeeSetup::query()
            ->where('session_year_id', $session->id)
            ->where('fee_category_id', $monthlyCatId)
            ->where('status', 'Active')
            ->whereRaw('LOWER(TRIM(fee_month)) = ?', ['monthly'])
            ->get()
            ->keyBy(static fn (FeeSetup $s): string => "{$s->branch_id}:{$s->class_id}");

        $invoicesQuery = FeeInvoice::query()
            ->with(['feeSetup.branch', 'feeSetup.schoolClass'])
            ->whereNotNull('fee_setup_id')
            ->whereNull('admission_fee_structure_id')
            ->whereHas('feeSetup', function ($q) use ($session, $monthlyCatId, $branchId, $classId): void {
                $q->where('session_year_id', $session->id)
                    ->where('fee_category_id', $monthlyCatId)
                    ->whereRaw('LOWER(TRIM(fee_month)) = ?', ['monthly']);

                if ($branchId !== null) {
                    $q->where('branch_id', $branchId);
                }
                if ($classId !== null) {
                    $q->where('class_id', $classId);
                }
            })
            ->orderBy('id');

        $invoices = $invoicesQuery->get();

        if ($invoices->isEmpty()) {
            return [
                'session' => ['id' => (int) $session->id, 'session_name' => (string) $session->session_name],
                'warning' => null,
                'totals' => $totals,
                'rows' => [],
                'candidates' => [],
            ];
        }

        // Batched active FeePayment lookup (chunked for SQLite parameter limit safety).
        $invoiceIds = $invoices->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $activePaymentInvoiceIds = [];
        foreach (array_chunk($invoiceIds, 500) as $idChunk) {
            $paidIds = FeePayment::query()
                ->whereIn('fee_invoice_id', $idChunk)
                ->where('status', 'Active')
                ->distinct()
                ->pluck('fee_invoice_id')
                ->all();
            foreach ($paidIds as $pid) {
                $activePaymentInvoiceIds[(int) $pid] = true;
            }
        }

        // Batched promoted-student lookup for target session.
        $studentIds = $invoices->pluck('student_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $promotedStudentIds = [];
        if (Schema::hasTable('student_academic_histories')) {
            foreach (array_chunk($studentIds, 500) as $stuChunk) {
                $rows = DB::table('student_academic_histories')
                    ->whereIn('student_id', $stuChunk)
                    ->where('session_year_id', '<', $session->id)
                    ->distinct()
                    ->pluck('student_id')
                    ->all();
                foreach ($rows as $sid) {
                    $promotedStudentIds[(int) $sid] = true;
                }
            }
        }

        $grouped = [];
        $candidates = [];

        foreach ($invoices as $inv) {
            if ($inv->status === 'Cancelled') {
                $totals['skipped_cancelled']++;
                continue;
            }

            $paidAmt = bcadd((string) ($inv->paid_amount ?? '0'), '0.00', 2);
            if (bccomp($paidAmt, '0.00', 2) > 0 || isset($activePaymentInvoiceIds[(int) $inv->id])) {
                $totals['skipped_cash_paid']++;
                continue;
            }

            $fs = $inv->feeSetup;
            if (!$fs) {
                $totals['skipped_no_setup']++;
                continue;
            }

            $scopeKey = "{$fs->branch_id}:{$fs->class_id}";
            /** @var ?FeeSetup $activeSetup */
            $activeSetup = $activeSetups->get($scopeKey);
            if (!$activeSetup) {
                $totals['skipped_no_setup']++;
                continue;
            }

            $oldAmount = bcadd((string) $inv->amount, '0.00', 2);
            $oldDiscount = bcadd((string) $inv->discount, '0.00', 2);
            $oldNet = bcadd((string) $inv->net_amount, '0.00', 2);
            $oldDue = bcadd((string) $inv->due_amount, '0.00', 2);
            $oldStatus = (string) $inv->status;

            $newAmount = bcadd((string) $activeSetup->amount, '0.00', 2);
            $newDiscount = '0.00';
            $newNet = $newAmount;
            $fineAmt = $inv->fineAmountDecimal();
            $newDue = bcadd($newNet, $fineAmt, 2);
            $newStatus = bccomp($newDue, '0.00', 2) <= 0 ? 'Paid' : 'Unpaid';

            if (
                $oldStatus === $newStatus
                && bccomp($oldAmount, $newAmount, 2) === 0
                && bccomp($oldDiscount, $newDiscount, 2) === 0
                && bccomp($oldNet, $newNet, 2) === 0
                && bccomp($oldDue, $newDue, 2) === 0
            ) {
                $totals['already_synced']++;
                continue;
            }

            $isPromoted = isset($promotedStudentIds[(int) $inv->student_id]);
            $isZeroCashPaid = $oldStatus === 'Paid';

            if ($isZeroCashPaid && !$reopenZeroCashPaid) {
                $totals['skipped_zero_paid_disabled']++;
                continue;
            }
            if (!$isPromoted && !$includeNewAdmissions) {
                $totals['skipped_new_admissions_disabled']++;
                continue;
            }

            if ($isPromoted && $isZeroCashPaid) {
                $bucket = 'promoted_zero_paid_reopen';
                $totals['promoted_zero_paid_count']++;
            } elseif ($isPromoted) {
                $bucket = 'promoted_unpaid';
                $totals['promoted_unpaid_count']++;
            } elseif ($isZeroCashPaid) {
                $bucket = 'new_admission_zero_paid_reopen';
                $totals['new_admission_zero_paid_count']++;
            } else {
                $bucket = 'new_admission_unpaid';
                $totals['new_admission_unpaid_count']++;
            }

            $delta = bcsub($newNet, $oldNet, 2);

            $totals['eligible_count']++;
            $totals['total_old_net'] = bcadd($totals['total_old_net'], $oldNet, 2);
            $totals['total_new_net'] = bcadd($totals['total_new_net'], $newNet, 2);
            $totals['net_delta'] = bcadd($totals['net_delta'], $delta, 2);

            $branchName = (string) ($fs->branch?->branch_name ?? "Branch #{$fs->branch_id}");
            $className = (string) ($fs->schoolClass?->class_name ?? "Class #{$fs->class_id}");
            $groupKey = "{$branchName}|{$className}|{$bucket}|{$oldStatus}";

            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'branch_name' => $branchName,
                    'class_name' => $className,
                    'bucket' => $bucket,
                    'old_status' => $oldStatus,
                    'count' => 0,
                    'old_net' => '0.00',
                    'new_net' => '0.00',
                    'delta' => '0.00',
                ];
            }

            $grouped[$groupKey]['count']++;
            $grouped[$groupKey]['old_net'] = bcadd($grouped[$groupKey]['old_net'], $oldNet, 2);
            $grouped[$groupKey]['new_net'] = bcadd($grouped[$groupKey]['new_net'], $newNet, 2);
            $grouped[$groupKey]['delta'] = bcadd($grouped[$groupKey]['delta'], $delta, 2);

            $candidates[] = [
                'invoice_id' => (int) $inv->id,
                'bucket' => $bucket,
                'new_amount' => $newAmount,
            ];
        }

        ksort($grouped);

        return [
            'session' => [
                'id' => (int) $session->id,
                'session_name' => (string) $session->session_name,
            ],
            'warning' => null,
            'totals' => $totals,
            'rows' => array_values($grouped),
            'candidates' => $candidates,
        ];
    }
}
