<?php

namespace App\Console\Commands;

use App\Models\AdmissionFeeStructure;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\SessionYear;
use App\Models\Student;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use App\Services\FeeGenerationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Dry-run-by-default backfill command to issue Promoted / Session Fee (`structure_type = 'promoted'`)
 * package invoices for already-promoted students in a target academic session, reconciling any
 * existing standalone Monthly Fee invoice matching the package's included tuition month (Option 4A).
 */
class GeneratePromotedSessionInvoices extends Command
{
    protected $signature = 'fees:generate-promoted-session-invoices
        {session : Target session year ID or session name (e.g. 2027)}
        {--branch= : Optional branch ID or branch name substring filter}
        {--class= : Optional class ID or class name filter}
        {--commit : Persist invoices and unpaid Monthly cancellations (defaults to dry-run)}';

    protected $description = 'Backfill Promoted / Session Fee packages for already-promoted students (dry-run by default).';

    public function handle(
        AdmissionFeeStructureService $structureService,
        AdmissionInvoiceService $invoiceService,
        FeeGenerationService $feeGenerationService
    ): int {
        if (
            !Schema::hasTable('admission_fee_structures')
            || !Schema::hasColumn('admission_fee_structures', 'structure_type')
            || !Schema::hasTable('student_academic_histories')
        ) {
            $this->error('Required migrations are pending (admission_fee_structures.structure_type / student_academic_histories).');

            return self::FAILURE;
        }

        $sessionArg = trim((string) $this->argument('session'));
        $session = ctype_digit($sessionArg)
            ? (SessionYear::find((int) $sessionArg) ?? SessionYear::where('session_name', $sessionArg)->first())
            : SessionYear::where('session_name', $sessionArg)->first();

        if (!$session) {
            $this->error("Academic session '{$sessionArg}' could not be found.");

            return self::FAILURE;
        }

        $branchId = $this->resolveBranchId($this->option('branch'));
        if ($branchId === false) {
            return self::FAILURE;
        }

        $classId = $this->resolveClassId($this->option('class'));
        if ($classId === false) {
            return self::FAILURE;
        }

        $commit = (bool) $this->option('commit');
        $actorUserId = $commit ? $feeGenerationService->resolveActorUserId(null) : null;

        $this->line($commit
            ? "<comment>[COMMIT MODE]</comment> Issuing Promoted / Session Fee invoices for Session {$session->session_name} (ID {$session->id})."
            : "<info>[DRY-RUN MODE]</info> No database changes will be made for Session {$session->session_name} (ID {$session->id}). Pass --commit to execute.");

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

        $students = $studentsQuery->get();

        if ($students->isEmpty()) {
            $this->info('No active promoted students matched the specified filters.');

            return self::SUCCESS;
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

        $legacyInvoicesByStudent = FeeInvoice::with('feeSetup.category')
            ->whereIn('student_id', $studentIds)
            ->where('session_year_id', $session->id)
            ->whereNotNull('fee_setup_id')
            ->where('status', '!=', 'Cancelled')
            ->get()
            ->groupBy('student_id');

        $structureCache = [];
        $summaryByClass = [];
        $totals = [
            'eligible' => $students->count(),
            'skipped_existing_package' => 0,
            'skipped_no_promoted_structure' => 0,
            'will_issue_full' => 0,
            'will_cancel_unpaid_monthly' => 0,
            'will_exclude_paid_tuition' => 0,
            'committed' => 0,
            'failed' => 0,
            'expected_gross_total' => '0.00',
            'cancelled_monthly_total' => '0.00',
        ];

        foreach ($students as $student) {
            $bId = (int) $student->branch_id;
            $cId = (int) $student->class_id;
            $branchLabel = (string) ($student->branch?->branch_name ?? "Branch #{$bId}");
            $classLabel = (string) ($student->schoolClass?->class_name ?? "Class #{$cId}");
            $groupKey = "{$branchLabel} | {$classLabel}";

            if (!isset($summaryByClass[$groupKey])) {
                $summaryByClass[$groupKey] = [
                    'scope' => $groupKey,
                    'students' => 0,
                    'existing_pkg' => 0,
                    'no_struct' => 0,
                    'full' => 0,
                    'cancel_jan' => 0,
                    'excl_jan' => 0,
                    'expected' => '0.00',
                    'status' => 'Pending',
                ];
            }
            $summaryByClass[$groupKey]['students']++;

            if (isset($existingPackages["{$student->id}:{$bId}"])) {
                $totals['skipped_existing_package']++;
                $summaryByClass[$groupKey]['existing_pkg']++;
                continue;
            }

            $structKey = "{$bId}:{$cId}:{$session->id}";
            if (!array_key_exists($structKey, $structureCache)) {
                $structureCache[$structKey] = $structureService->resolveActiveStructure(
                    $bId,
                    $cId,
                    (int) $session->id,
                    lockForUpdate: false,
                    structureType: AdmissionFeeStructure::TYPE_PROMOTED
                );
            }

            /** @var ?AdmissionFeeStructure $structure */
            $structure = $structureCache[$structKey];
            if (!$structure) {
                $totals['skipped_no_promoted_structure']++;
                $summaryByClass[$groupKey]['no_struct']++;
                $summaryByClass[$groupKey]['status'] = 'No active promoted structure';
                continue;
            }

            $summaryByClass[$groupKey]['status'] = $structure->structure_name . ' (v' . $structure->version . ')';

            $studentLegacy = $legacyInvoicesByStudent->get($student->id, collect());
            $matchingMonthly = ($structure->includes_monthly_tuition && !empty($structure->tuition_month_number))
                ? $invoiceService->findMatchingLegacyMonthlyInvoices($student, (int) $structure->tuition_month_number, $studentLegacy)
                : collect();

            $hasPaidOrPartial = false;
            $unpaidAmount = '0.00';
            foreach ($matchingMonthly as $mInv) {
                $paidDec = bcadd((string) ($mInv->paid_amount ?? '0'), '0.00', 2);
                $hasActivePay = FeePayment::where('fee_invoice_id', $mInv->id)->where('status', 'Active')->exists();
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

            $totals['expected_gross_total'] = bcadd($totals['expected_gross_total'], $expectedAmount, 2);
            $summaryByClass[$groupKey]['expected'] = bcadd($summaryByClass[$groupKey]['expected'], $expectedAmount, 2);

            if ($commit) {
                try {
                    $res = $invoiceService->generateForStudent($student, [
                        'structure_type' => AdmissionFeeStructure::TYPE_PROMOTED,
                    ], $actorUserId);
                    if (!empty($res['created'])) {
                        $totals['committed']++;
                    }
                } catch (Throwable $e) {
                    $totals['failed']++;
                    $this->warn("Failed for student ID {$student->id}: {$e->getMessage()}");
                }
            }
        }

        $tableRows = [];
        foreach ($summaryByClass as $row) {
            $tableRows[] = [
                $row['scope'],
                $row['students'],
                $row['existing_pkg'],
                $row['no_struct'],
                $row['full'],
                $row['cancel_jan'],
                $row['excl_jan'],
                '৳ ' . $row['expected'],
                $row['status'],
            ];
        }

        $this->table(
            ['Branch | Class', 'Promoted', 'Has Pkg', 'No Struct', 'Full Issue', 'Cancel Unpaid Mon.', 'Excl. Paid Tuition', 'Projected Total', 'Structure'],
            $tableRows
        );

        $this->newLine();
        $this->line('Summary:');
        $this->line('  Eligible promoted students        : ' . $totals['eligible']);
        $this->line('  Skipped (already has package)     : ' . $totals['skipped_existing_package']);
        $this->line('  Skipped (no promoted structure)   : ' . $totals['skipped_no_promoted_structure']);
        $this->line('  Full package issues               : ' . $totals['will_issue_full']);
        $this->line('  Unpaid monthly to auto-cancel     : ' . $totals['will_cancel_unpaid_monthly'] . ' (৳ ' . $totals['cancelled_monthly_total'] . ')');
        $this->line('  Paid/partial monthly (excl. head) : ' . $totals['will_exclude_paid_tuition']);
        $this->line('  Projected package total           : ৳ ' . $totals['expected_gross_total']);

        if ($commit) {
            $this->line('  Committed invoices                : ' . $totals['committed']);
            $this->line('  Failed                            : ' . $totals['failed']);
        } else {
            $this->comment('Dry-run complete. Re-run with --commit after verifying structures and totals.');
        }

        return $totals['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function resolveBranchId(mixed $raw): int|null|false
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }

        $branch = ctype_digit($val)
            ? Branch::find((int) $val)
            : Branch::where('branch_name', 'like', "%{$val}%")->first();

        if (!$branch) {
            $this->error("Branch filter '{$val}' could not be resolved.");

            return false;
        }

        return (int) $branch->id;
    }

    private function resolveClassId(mixed $raw): int|null|false
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }

        $class = ctype_digit($val)
            ? Classes::find((int) $val)
            : Classes::where('class_name', $val)->first();

        if (!$class) {
            $this->error("Class filter '{$val}' could not be resolved.");

            return false;
        }

        return (int) $class->id;
    }
}
