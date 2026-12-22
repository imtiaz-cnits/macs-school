<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\SessionYear;
use App\Services\FeeGenerationService;
use App\Services\PromotedSessionInvoiceService;
use Illuminate\Console\Command;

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
        PromotedSessionInvoiceService $promotedInvoiceService,
        FeeGenerationService $feeGenerationService
    ): int {
        if (!$promotedInvoiceService->schemaReady()) {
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

        $this->line($commit
            ? "<comment>[COMMIT MODE]</comment> Issuing Promoted / Session Fee invoices for Session {$session->session_name} (ID {$session->id})."
            : "<info>[DRY-RUN MODE]</info> No database changes will be made for Session {$session->session_name} (ID {$session->id}). Pass --commit to execute.");

        if ($commit) {
            $actorUserId = $feeGenerationService->resolveActorUserId(null);
            $result = $promotedInvoiceService->generate($session, $actorUserId, $branchId, $classId);
        } else {
            $result = $promotedInvoiceService->preview($session, $branchId, $classId);
        }

        $totals = $result['totals'];
        if (($totals['eligible'] ?? 0) === 0) {
            $this->info('No active promoted students matched the specified filters.');

            return self::SUCCESS;
        }

        $tableRows = [];
        foreach ($result['rows'] as $row) {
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

        if ($commit && !empty($result['errors'])) {
            foreach ($result['errors'] as $err) {
                $this->warn("Failed for student ID {$err['student_id']}: {$err['message']}");
            }
        }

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
            $this->line('  Committed invoices                : ' . ($result['committed'] ?? 0));
            $this->line('  Failed                            : ' . ($result['failed'] ?? 0));
        } else {
            $this->comment('Dry-run complete. Re-run with --commit after verifying structures and totals.');
        }

        return (($result['failed'] ?? 0) > 0) ? self::FAILURE : self::SUCCESS;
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
