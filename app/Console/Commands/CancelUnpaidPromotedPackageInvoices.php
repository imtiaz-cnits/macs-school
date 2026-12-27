<?php

namespace App\Console\Commands;

use App\Models\AdmissionFeeStructure;
use App\Models\FeeInvoice;
use App\Models\User;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Safely cancel unpaid multi-head Promoted / Session Fee package invoices (e.g. upgrading v1 -> v2).
 *
 * Defaults strictly to DRY-RUN (zero database writes). Never hard-deletes invoices or alters
 * immutable `admission_invoice_head_allocations`; delegates every cancellation directly to
 * `AdmissionInvoiceService::cancelUnpaidInvoice()` so locking, math guards, and `FeeAdjustmentLog`
 * audit trails match the core domain invariants identically.
 */
class CancelUnpaidPromotedPackageInvoices extends Command
{
    protected $signature = 'fees:cancel-unpaid-promoted-package
        {structure_id : Target admission_fee_structures.id (must be structure_type=promoted)}
        {--reason= : Audit reason recorded in FeeAdjustmentLog (required with --commit)}
        {--actor=1 : Valid users.id acting as canceller}
        {--allow-active : Allow cancelling even if the target structure status is still Active}
        {--commit : Apply changes (default is strictly DRY-RUN)}';

    protected $description = 'Dry-run preview or safely cancel unpaid promoted session fee package invoices via AdmissionInvoiceService::cancelUnpaidInvoice().';

    public function handle(AdmissionInvoiceService $invoiceService): int
    {
        $rawStructId = trim((string) $this->argument('structure_id'));
        if (!ctype_digit($rawStructId) || (int) $rawStructId <= 0) {
            $this->error("Invalid structure_id '{$rawStructId}'. Must be a positive integer.");
            return self::FAILURE;
        }
        $structureId = (int) $rawStructId;

        $structure = AdmissionFeeStructure::with(['branch', 'schoolClass', 'sessionYear'])->find($structureId);
        if (!$structure) {
            $this->error("AdmissionFeeStructure #{$structureId} was not found.");
            return self::FAILURE;
        }

        if (($structure->structure_type ?? AdmissionFeeStructure::TYPE_NEW_ADMISSION) !== AdmissionFeeStructure::TYPE_PROMOTED) {
            $this->error("Structure #{$structureId} has structure_type='{$structure->structure_type}'. Only 'promoted' structures are allowed.");
            return self::FAILURE;
        }

        $rawActorId = trim((string) $this->option('actor'));
        if (!ctype_digit($rawActorId) || (int) $rawActorId <= 0 || !User::query()->whereKey((int) $rawActorId)->exists()) {
            $this->error("Invalid --actor '{$rawActorId}'. Must reference an existing users.id.");
            return self::FAILURE;
        }
        $actorId = (int) $rawActorId;

        $allowActive = (bool) $this->option('allow-active');
        if ($structure->status !== AdmissionFeeStructureService::STATUS_ARCHIVED && !$allowActive) {
            $this->error(
                "Safety guard: Structure #{$structure->id} ('{$structure->structure_name}' v{$structure->version}) currently has status '{$structure->status}'. "
                . "Archive/supersede it first (recommended), or pass --allow-active explicitly if intended."
            );
            return self::FAILURE;
        }

        $isCommit = (bool) $this->option('commit');
        $reason = trim((string) $this->option('reason'));
        if ($isCommit && $reason === '') {
            $this->error('A non-empty --reason="..." is required when running with --commit.');
            return self::FAILURE;
        }
        if ($reason === '') {
            $reason = "Dry-run preview: cancel unpaid promoted package {$structure->structure_name} (v{$structure->version}, #{$structure->id})";
        }

        $invoices = FeeInvoice::query()
            ->with(['payments', 'admissionHeadAllocations'])
            ->where('admission_fee_structure_id', $structure->id)
            ->orderBy('id', 'asc')
            ->get();

        $eligible = [];
        $alreadyCancelled = 0;
        $protected = 0;
        $eligibleSumDue = '0.00';
        $warningDiscountCount = 0;
        $warningFineCount = 0;

        foreach ($invoices as $invoice) {
            if ($invoice->status === 'Cancelled') {
                $alreadyCancelled++;
                continue;
            }

            $paidDec = bcadd((string) ($invoice->paid_amount ?? '0'), '0.00', 2);
            $hasAnyPayment = $invoice->payments->isNotEmpty();
            $hasAllocatedHeadPayment = $invoice->admissionHeadAllocations->contains(
                static fn ($h): bool => bccomp(bcadd((string) ($h->allocated_paid_amount ?? '0'), '0.00', 2), '0.00', 2) > 0
            );

            if (
                $invoice->status !== 'Unpaid'
                || bccomp($paidDec, '0.00', 2) > 0
                || $hasAnyPayment
                || $hasAllocatedHeadPayment
            ) {
                $protected++;
                continue;
            }

            $eligible[] = $invoice;
            $eligibleSumDue = bcadd($eligibleSumDue, bcadd((string) ($invoice->due_amount ?? '0'), '0.00', 2), 2);

            if (bccomp(bcadd((string) ($invoice->discount ?? '0'), '0.00', 2), '0.00', 2) > 0) {
                $warningDiscountCount++;
            }
            if (bccomp(bcadd((string) ($invoice->fine_amount ?? '0'), '0.00', 2), '0.00', 2) > 0) {
                $warningFineCount++;
            }
        }

        $branchName = (string) ($structure->branch?->branch_name ?? "Branch #{$structure->branch_id}");
        $className = (string) ($structure->schoolClass?->class_name ?? "Class #{$structure->class_id}");
        $sessionLabel = $structure->sessionYear?->session_name ?? 'All Sessions (Global)';

        $this->line('');
        $this->info(($isCommit ? 'COMMIT MODE' : 'DRY-RUN MODE (Zero DB Writes)') . " — Promoted Package #{$structure->id}");
        $this->table(
            ['Field', 'Value'],
            [
                ['Structure', "{$structure->structure_name} (v{$structure->version})"],
                ['Status', $structure->status],
                ['Scope', "{$branchName} | Class {$className} | {$sessionLabel}"],
                ['Total Invoices Linked', (string) $invoices->count()],
                ['Eligible to Cancel (Unpaid, 0 Pay)', (string) count($eligible)],
                ['Eligible Total Due (BDT)', $eligibleSumDue],
                ['Skipped (Already Cancelled)', (string) $alreadyCancelled],
                ['Protected / Blocked (Paid/Partial/Payments)', (string) $protected],
                ['Warning: Eligible with discount > 0', (string) $warningDiscountCount],
                ['Warning: Eligible with fine > 0', (string) $warningFineCount],
                ['Actor User ID', (string) $actorId],
                ['Reason', $reason],
            ]
        );

        if ($warningDiscountCount > 0 || $warningFineCount > 0) {
            $this->warn('Some eligible unpaid invoices carry a discount or fine. Verify before re-issuing v2 (v2 starts at discount = 0.00).');
        }

        if (!$isCommit) {
            $this->comment('Dry-run complete. Re-run with --commit and --reason="..." to execute safe cancellations.');
            return self::SUCCESS;
        }

        $cancelled = 0;
        $failed = 0;
        $errors = [];

        foreach ($eligible as $invoice) {
            try {
                $invoiceService->cancelUnpaidInvoice((int) $invoice->id, $reason, $actorId);
                $cancelled++;
            } catch (Throwable $e) {
                $failed++;
                $errors[] = "Invoice #{$invoice->id} ({$invoice->invoice_no}): {$e->getMessage()}";
            }
        }

        // Post-commit aggregate verification
        $afterRows = FeeInvoice::query()
            ->where('admission_fee_structure_id', $structure->id)
            ->selectRaw('status, COUNT(*) as cnt, COALESCE(SUM(due_amount), 0) as sum_due')
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $this->line('');
        $this->info("Commit summary: Newly Cancelled = {$cancelled}, Already Cancelled = {$alreadyCancelled}, Protected = {$protected}, Failed = {$failed}");

        $this->table(
            ['Post-Commit Status', 'Count', 'Sum Due (BDT)'],
            $afterRows->map(static fn ($r): array => [
                (string) $r->status,
                (string) $r->cnt,
                number_format((float) $r->sum_due, 2, '.', ''),
            ])->all()
        );

        if ($failed > 0) {
            foreach ($errors as $msg) {
                $this->error($msg);
            }
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
