<?php

namespace App\Services;

use App\Models\AdmissionFeeStructure;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\SessionYear;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Shared cohort preview and synchronous bulk invoice generation engine for
 * Promoted / Session Fee (`structure_type = 'promoted'`) packages.
 *
 * Reused identically by both `fees:generate-promoted-session-invoices` CLI and
 * the `/fees/admission-structures` UI modal so business rules never diverge.
 */
class PromotedSessionInvoiceService
{
    public const MAX_ERROR_DETAILS = 20;

    public function __construct(
        protected AdmissionFeeStructureService $structureService,
        protected AdmissionInvoiceService $invoiceService
    ) {
    }

    /**
     * Metadata-only schema readiness check (executes zero data queries against pending tables).
     */
    public function schemaReady(): bool
    {
        return Schema::hasTable('admission_fee_structures')
            && Schema::hasColumn('admission_fee_structures', 'structure_type')
            && Schema::hasTable('admission_invoice_head_allocations')
            && Schema::hasTable('student_academic_histories')
            && Schema::hasColumn('fee_invoices', 'admission_fee_structure_id')
            && Schema::hasColumn('fee_payments', 'status');
    }

    /**
     * Strictly read-only dry-run preview (0 DB writes).
     *
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function preview(
        SessionYear $session,
        ?int $branchId = null,
        ?int $classId = null,
        ?int $expectedStructureId = null
    ): array {
        $eval = $this->evaluateCohort($session, $branchId, $classId, $expectedStructureId);
        unset($eval['pending_students']);

        return $eval;
    }

    /**
     * Synchronously generate Promoted / Session Fee invoices via per-student atomic
     * deadlock-retried transactions (Option 3A).
     *
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function generate(
        SessionYear $session,
        int $actorUserId,
        ?int $branchId = null,
        ?int $classId = null,
        ?int $expectedStructureId = null
    ): array {
        if (!app()->runningUnitTests()) {
            @set_time_limit(120);
        }

        $eval = $this->evaluateCohort($session, $branchId, $classId, $expectedStructureId);

        if ($expectedStructureId !== null && !empty($eval['has_override_mismatch'])) {
            throw ValidationException::withMessages([
                'structure_id' => [(string) ($eval['override_warning'] ?: 'Active structure mismatch for the selected branch, class, and session.')],
            ]);
        }

        /** @var array<int, Student> $pendingStudents */
        $pendingStudents = $eval['pending_students'];
        unset($eval['pending_students']);

        $committed = 0;
        $failed = 0;
        $errors = [];

        foreach ($pendingStudents as $student) {
            try {
                $res = $this->invoiceService->generateForStudent($student, [
                    'structure_type' => AdmissionFeeStructure::TYPE_PROMOTED,
                ], $actorUserId);

                if (!empty($res['created'])) {
                    $committed++;
                }
            } catch (Throwable $e) {
                $failed++;
                if (count($errors) < self::MAX_ERROR_DETAILS) {
                    $errors[] = [
                        'student_id' => (int) $student->id,
                        'message' => $e->getMessage(),
                    ];
                }
            }
        }

        $eval['committed'] = $committed;
        $eval['failed'] = $failed;
        $eval['errors'] = $errors;

        return $eval;
    }

    /**
     * Evaluate active promoted cohort, preload existing invoices/payments in batches
     * (eliminating N+1 queries), and classify January tuition reconciliation outcomes.
     *
     * @return array<string, mixed>
     * @throws ValidationException
     */
    protected function evaluateCohort(
        SessionYear $session,
        ?int $branchId = null,
        ?int $classId = null,
        ?int $expectedStructureId = null
    ): array {
        $expectedStructurePayload = null;
        $effectiveStructurePayload = null;
        $overrideWarning = null;
        $hasOverrideMismatch = false;

        if ($expectedStructureId !== null) {
            $expected = AdmissionFeeStructure::with(['branch', 'schoolClass', 'sessionYear'])
                ->findOrFail($expectedStructureId);

            if (($expected->structure_type ?? AdmissionFeeStructure::TYPE_NEW_ADMISSION) !== AdmissionFeeStructure::TYPE_PROMOTED) {
                throw ValidationException::withMessages([
                    'structure_type' => ['Invoices can only be generated from Promoted / Session Fee structures.'],
                ]);
            }

            if ($expected->status !== AdmissionFeeStructureService::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'status' => ['Only Active Promoted / Session Fee structures can generate invoices.'],
                ]);
            }

            if ($expected->session_year_id !== null && (int) $expected->session_year_id !== (int) $session->id) {
                $fixedName = (string) ($expected->sessionYear?->session_name ?? ('ID ' . $expected->session_year_id));
                throw ValidationException::withMessages([
                    'session_year_id' => ["This package is scoped strictly to Session {$fixedName} and cannot generate invoices for Session {$session->session_name}."],
                ]);
            }

            $branchId = (int) $expected->branch_id;
            $classId = (int) $expected->class_id;

            $expectedStructurePayload = [
                'id' => (int) $expected->id,
                'structure_name' => (string) $expected->structure_name,
                'version' => (int) $expected->version,
                'session_year_id' => $expected->session_year_id ? (int) $expected->session_year_id : null,
                'session_name' => $expected->sessionYear?->session_name ? (string) $expected->sessionYear->session_name : null,
                'branch_name' => (string) ($expected->branch?->branch_name ?? "Branch #{$branchId}"),
                'class_name' => (string) ($expected->schoolClass?->class_name ?? "Class #{$classId}"),
            ];

            $effective = $this->structureService->resolveActiveStructure(
                $branchId,
                $classId,
                (int) $session->id,
                lockForUpdate: false,
                structureType: AdmissionFeeStructure::TYPE_PROMOTED
            );

            if ($effective) {
                $effectiveStructurePayload = [
                    'id' => (int) $effective->id,
                    'structure_name' => (string) $effective->structure_name,
                    'version' => (int) $effective->version,
                    'session_year_id' => $effective->session_year_id ? (int) $effective->session_year_id : null,
                    'session_name' => $effective->sessionYear?->session_name ? (string) $effective->sessionYear->session_name : null,
                ];

                if ((int) $effective->id !== (int) $expected->id) {
                    $hasOverrideMismatch = true;
                    $scopeNote = $effective->session_year_id
                        ? "Session {$session->session_name} override"
                        : 'newer active package';
                    $overrideWarning = "Another {$scopeNote} '{$effective->structure_name}' (v{$effective->version}) takes precedence over '{$expected->structure_name}' (v{$expected->version}) for Session {$session->session_name}. Open Generate Invoices from that active package instead.";
                }
            } else {
                $hasOverrideMismatch = true;
                $overrideWarning = "No active Promoted / Session Fee structure resolves for Session {$session->session_name} in this branch and class.";
            }
        }

        $studentsQuery = Student::query()
            ->with(['branch', 'schoolClass'])
            ->where('session_year_id', $session->id)
            ->where('status', 'Active')
            ->whereExists(function ($sub) use ($session): void {
                $sub->select(DB::raw(1))
                    ->from('student_academic_histories as sah')
                    ->whereColumn('sah.student_id', 'students.id')
                    ->where('sah.session_year_id', '<', $session->id);
            })
            ->orderBy('branch_id')
            ->orderBy('class_id')
            ->orderBy('id');

        if ($branchId !== null) {
            $studentsQuery->where('branch_id', $branchId);
        }
        if ($classId !== null) {
            $studentsQuery->where('class_id', $classId);
        }

        /** @var Collection<int, Student> $students */
        $students = $studentsQuery->get();

        $totals = [
            'eligible' => $students->count(),
            'pending_count' => 0,
            'skipped_existing_package' => 0,
            'skipped_no_promoted_structure' => 0,
            'will_issue_full' => 0,
            'will_cancel_unpaid_monthly' => 0,
            'will_exclude_paid_tuition' => 0,
            'expected_gross_total' => '0.00',
            'cancelled_monthly_total' => '0.00',
        ];

        if ($students->isEmpty()) {
            foreach ($summaryByClass as &$groupRow) {
            if ($groupRow['students'] > 0 && $groupRow['existing_pkg'] === $groupRow['students']) {
                $groupRow['status'] = $groupRow['structure_name'] !== null
                    ? 'All Issued — ' . $groupRow['structure_name'] . ' (v' . $groupRow['structure_version'] . ')'
                    : 'All Issued (No Active Structure)';
            }
        }
        unset($groupRow);

        return [
                'session' => [
                    'id' => (int) $session->id,
                    'session_name' => (string) $session->session_name,
                ],
                'expected_structure' => $expectedStructurePayload,
                'effective_structure' => $effectiveStructurePayload,
                'has_override_mismatch' => $hasOverrideMismatch,
                'override_warning' => $overrideWarning,
                'totals' => $totals,
                'rows' => [],
                'pending_students' => [],
            ];
        }

        $studentIds = $students->pluck('id')->all();

        $existingPackages = FeeInvoice::query()
            ->whereIn('student_id', $studentIds)
            ->where('session_year_id', $session->id)
            ->whereNotNull('admission_fee_structure_id')
            ->where('status', '!=', 'Cancelled')
            ->get(['student_id', 'branch_id'])
            ->mapWithKeys(fn (FeeInvoice $i): array => ["{$i->student_id}:{$i->branch_id}" => true])
            ->all();

        $legacyInvoices = FeeInvoice::with('feeSetup.category')
            ->whereIn('student_id', $studentIds)
            ->where('session_year_id', $session->id)
            ->whereNotNull('fee_setup_id')
            ->where('status', '!=', 'Cancelled')
            ->get();

        // Single batched query to detect active FeePayment rows (eliminates N+1 inside loop).
        $legacyInvoiceIds = $legacyInvoices->pluck('id')->all();
        $activePaymentInvoiceIds = !empty($legacyInvoiceIds)
            ? FeePayment::query()
                ->whereIn('fee_invoice_id', $legacyInvoiceIds)
                ->where('status', 'Active')
                ->distinct()
                ->pluck('fee_invoice_id')
                ->flip()
                ->all()
            : [];

        $legacyInvoicesByStudent = $legacyInvoices->groupBy('student_id');

        $structureCache = [];
        $summaryByClass = [];
        $pendingStudents = [];

        foreach ($students as $student) {
            $bId = (int) $student->branch_id;
            $cId = (int) $student->class_id;
            $branchLabel = (string) ($student->branch?->branch_name ?? "Branch #{$bId}");
            $classLabel = (string) ($student->schoolClass?->class_name ?? "Class #{$cId}");
            $groupKey = "{$branchLabel} | {$classLabel}";

            if (!isset($summaryByClass[$groupKey])) {
                $summaryByClass[$groupKey] = [
                    'branch_id' => $bId,
                    'class_id' => $cId,
                    'scope' => $groupKey,
                    'students' => 0,
                    'existing_pkg' => 0,
                    'no_struct' => 0,
                    'full' => 0,
                    'cancel_jan' => 0,
                    'excl_jan' => 0,
                    'expected' => '0.00',
                    'status' => 'Pending',
                    'structure_id' => null,
                    'structure_name' => null,
                    'structure_version' => null,
                ];
            }
            $summaryByClass[$groupKey]['students']++;

            $structKey = "{$bId}:{$cId}:{$session->id}";
            if (!array_key_exists($structKey, $structureCache)) {
                $structureCache[$structKey] = $this->structureService->resolveActiveStructure(
                    $bId,
                    $cId,
                    (int) $session->id,
                    lockForUpdate: false,
                    structureType: AdmissionFeeStructure::TYPE_PROMOTED
                );
            }

            /** @var ?AdmissionFeeStructure $structure */
            $structure = $structureCache[$structKey];

            if ($structure) {
                $summaryByClass[$groupKey]['structure_id'] = (int) $structure->id;
                $summaryByClass[$groupKey]['structure_name'] = (string) $structure->structure_name;
                $summaryByClass[$groupKey]['structure_version'] = (int) $structure->version;
                $summaryByClass[$groupKey]['status'] = $structure->structure_name . ' (v' . $structure->version . ')';
            } else {
                $summaryByClass[$groupKey]['status'] = 'No active promoted structure';
            }

            if (isset($existingPackages["{$student->id}:{$bId}"])) {
                $totals['skipped_existing_package']++;
                $summaryByClass[$groupKey]['existing_pkg']++;
                continue;
            }

            if (!$structure) {
                $totals['skipped_no_promoted_structure']++;
                $summaryByClass[$groupKey]['no_struct']++;
                continue;
            }

            $studentLegacy = $legacyInvoicesByStudent->get($student->id, collect());
            $matchingMonthly = ($structure->includes_monthly_tuition && !empty($structure->tuition_month_number))
                ? $this->invoiceService->findMatchingLegacyMonthlyInvoices($student, (int) $structure->tuition_month_number, $studentLegacy)
                : collect();

            $hasPaidOrPartial = false;
            $unpaidAmount = '0.00';
            foreach ($matchingMonthly as $mInv) {
                $paidDec = bcadd((string) ($mInv->paid_amount ?? '0'), '0.00', 2);
                $hasActivePay = array_key_exists($mInv->id, $activePaymentInvoiceIds);
                if ($hasActivePay || $mInv->status !== 'Unpaid' || bccomp($paidDec, '0.00', 2) > 0) {
                    $hasPaidOrPartial = true;
                } else {
                    $unpaidAmount = bcadd($unpaidAmount, bcadd((string) $mInv->due_amount, '0.00', 2), 2);
                }
            }

            if ($hasPaidOrPartial) {
                $expectedAmount = '0.00';
                foreach ($structure->items as $item) {
                    if (!(bool) $item->is_tuition_head) {
                        $expectedAmount = bcadd($expectedAmount, bcadd((string) $item->amount, '0.00', 2), 2);
                    }
                }
                $totals['will_exclude_paid_tuition']++;
                $summaryByClass[$groupKey]['excl_jan']++;
            } else {
                $expectedAmount = bcadd((string) $structure->total_amount, '0.00', 2);
                $totals['will_issue_full']++;
                $summaryByClass[$groupKey]['full']++;

                if ($matchingMonthly->isNotEmpty()) {
                    $totals['will_cancel_unpaid_monthly'] += $matchingMonthly->count();
                    $summaryByClass[$groupKey]['cancel_jan'] += $matchingMonthly->count();
                    $totals['cancelled_monthly_total'] = bcadd($totals['cancelled_monthly_total'], $unpaidAmount, 2);
                }
            }

            $totals['pending_count']++;
            $totals['expected_gross_total'] = bcadd($totals['expected_gross_total'], $expectedAmount, 2);
            $summaryByClass[$groupKey]['expected'] = bcadd($summaryByClass[$groupKey]['expected'], $expectedAmount, 2);
            $pendingStudents[] = $student;
        }

        foreach ($summaryByClass as &$groupRow) {
            if ($groupRow['students'] > 0 && $groupRow['existing_pkg'] === $groupRow['students']) {
                $groupRow['status'] = $groupRow['structure_name'] !== null
                    ? 'All Issued — ' . $groupRow['structure_name'] . ' (v' . $groupRow['structure_version'] . ')'
                    : 'All Issued (No Active Structure)';
            }
        }
        unset($groupRow);

        return [
            'session' => [
                'id' => (int) $session->id,
                'session_name' => (string) $session->session_name,
            ],
            'expected_structure' => $expectedStructurePayload,
            'effective_structure' => $effectiveStructurePayload,
            'has_override_mismatch' => $hasOverrideMismatch,
            'override_warning' => $overrideWarning,
            'totals' => $totals,
            'rows' => array_values($summaryByClass),
            'pending_students' => $pendingStudents,
        ];
    }
}
