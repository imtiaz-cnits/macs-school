<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\SessionYear;
use App\Services\FeeGenerationService;
use App\Services\MonthlyFeeReconciliationService;
use Illuminate\Console\Command;

/**
 * Dry-run-by-default command to reconcile standalone Monthly Fee invoices in a target
 * session to updated FeeSetup rates after removing prior-session custom fee carry-over
 * (Options A2-3, A3-2).
 */
class ResetPromotedMonthlyDiscounts extends Command
{
    protected $signature = 'fees:reset-promoted-monthly-discounts
        {session : Target session year ID or session name (e.g. 2027)}
        {--branch= : Optional branch ID or branch name substring filter}
        {--class= : Optional class ID or class name filter}
        {--skip-new-admissions : Skip brand-new/non-promoted Unpaid invoices}
        {--skip-zero-paid : Skip Paid invoices with paid_amount = 0.00 (100% waivers)}
        {--commit : Persist invoice recalculations and FeeAdjustmentLog entries (defaults to dry-run)}';

    protected $description = 'Reconcile target-session standalone Monthly Fee invoices to updated FeeSetup rates (dry-run by default).';

    public function handle(
        MonthlyFeeReconciliationService $reconciliationService,
        FeeGenerationService $feeGenerationService
    ): int {
        if (!$reconciliationService->schemaReady()) {
            $this->error('Required migrations are pending (student_custom_fees.session_year_id / fee_adjustment_logs).');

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

        $includeNewAdmissions = !$this->option('skip-new-admissions');
        $reopenZeroCashPaid = !$this->option('skip-zero-paid');
        $commit = (bool) $this->option('commit');

        $this->line($commit
            ? "<comment>[COMMIT MODE]</comment> Reconciling standalone Monthly Fee invoices for Session {$session->session_name} (ID {$session->id})."
            : "<info>[DRY-RUN MODE]</info> No database changes will be made for Session {$session->session_name} (ID {$session->id}). Pass --commit to execute.");

        if ($commit) {
            $actorUserId = $feeGenerationService->resolveActorUserId(null);
            $result = $reconciliationService->reconcile(
                $session,
                $actorUserId,
                $branchId,
                $classId,
                $includeNewAdmissions,
                $reopenZeroCashPaid
            );
        } else {
            $result = $reconciliationService->preview(
                $session,
                $branchId,
                $classId,
                $includeNewAdmissions,
                $reopenZeroCashPaid
            );
        }

        if (!empty($result['warning'])) {
            $this->warn((string) $result['warning']);
        }

        $tableRows = [];
        foreach ($result['rows'] as $row) {
            $tableRows[] = [
                $row['branch_name'] . ' | ' . $row['class_name'],
                $row['bucket'],
                $row['old_status'],
                $row['count'],
                '৳ ' . $row['old_net'],
                '৳ ' . $row['new_net'],
                '৳ ' . $row['delta'],
            ];
        }

        if (!empty($tableRows)) {
            $this->table(
                ['Branch | Class', 'Bucket', 'Old Status', 'Count', 'Old Net', 'New Net', 'Delta'],
                $tableRows
            );
        } else {
            $this->info('No eligible Monthly Fee invoices require updating.');
        }

        $t = $result['totals'];
        $this->newLine();
        $this->line('Summary:');
        $this->line('  Eligible invoices                  : ' . $t['eligible_count']);
        $this->line('    - Promoted Unpaid                : ' . $t['promoted_unpaid_count']);
        $this->line('    - Promoted Zero-Cash Paid->Unpaid: ' . $t['promoted_zero_paid_count']);
        $this->line('    - New Admission Unpaid           : ' . $t['new_admission_unpaid_count']);
        $this->line('  Skipped (Cancelled)                : ' . $t['skipped_cancelled']);
        $this->line('  Skipped (Cash paid / active pay)   : ' . $t['skipped_cash_paid']);
        $this->line('  Skipped (No active Monthly setup)  : ' . $t['skipped_no_setup']);
        $this->line('  Already synced                     : ' . $t['already_synced']);
        $this->line('  Preserved Exam/Term 0.00 waivers   : ' . $t['preserved_exam_waivers_count']);
        $this->line('  Total Old Net                      : ৳ ' . $t['total_old_net']);
        $this->line('  Total New Net                      : ৳ ' . $t['total_new_net']);
        $this->line('  Net Delta                          : ৳ ' . $t['net_delta']);

        if ($commit) {
            $this->line('  Updated invoices                   : ' . ($result['updated_count'] ?? 0));
            $this->line('  FeeAdjustmentLog entries written   : ' . ($result['logged_count'] ?? 0));
            $this->line('  Skipped under row lock             : ' . ($result['skipped_on_lock'] ?? 0));
        } else {
            $this->comment('Dry-run complete. Re-run with --commit after verifying counts and totals.');
        }

        return self::SUCCESS;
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
