<?php

namespace App\Console\Commands;

use App\Models\AdmissionFeeStructure;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\SessionYear;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dry-run-by-default command to safely enable `is_discountable = 1` on existing `promoted`
 * structure items and unpaid `INV-SES-*` invoice head allocations without touching any
 * monetary columns or payment records (Option 4A).
 */
class SyncPromotedDiscountableHeads extends Command
{
    protected $signature = 'fees:sync-promoted-discountable-heads
        {--branch= : Optional branch ID or branch name substring filter}
        {--class= : Optional class ID or class name filter}
        {--session= : Optional session year ID or session name filter}
        {--include-non-tuition : Mark all non-tuition heads discountable (default: Session Fee only)}
        {--commit : Persist strictly is_discountable flag updates (default is dry-run)}';

    protected $description = 'Enable is_discountable=1 on existing promoted structure items and unpaid INV-SES-* allocations (dry-run by default).';

    public function handle(): int
    {
        if (
            !Schema::hasTable('admission_fee_structures')
            || !Schema::hasColumn('admission_fee_structures', 'structure_type')
            || !Schema::hasTable('admission_fee_structure_items')
            || !Schema::hasTable('admission_invoice_head_allocations')
        ) {
            $this->error('Required admission/promoted fee tables or structure_type column are missing.');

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

        $sessionId = $this->resolveSessionId($this->option('session'));
        if ($sessionId === false) {
            return self::FAILURE;
        }

        $includeNonTuition = (bool) $this->option('include-non-tuition');
        $commit = (bool) $this->option('commit');

        $modeLabel = $commit ? '<comment>[COMMIT MODE]</comment>' : '<info>[DRY-RUN MODE]</info>';
        $ruleLabel = $includeNonTuition ? 'All non-tuition heads (is_tuition_head = 0)' : 'Session Fee only';
        $this->line("{$modeLabel} Target rule: {$ruleLabel}. Strictly updates `is_discountable = 1` (zero monetary mutations).");

        // 1. Structure items belonging to `promoted` structures
        $structItemsQuery = DB::table('admission_fee_structure_items as afsi')
            ->join('admission_fee_structures as afs', 'afs.id', '=', 'afsi.admission_fee_structure_id')
            ->leftJoin('fee_categories as fc', 'fc.id', '=', 'afsi.fee_category_id')
            ->leftJoin('branches as br', 'br.id', '=', 'afs.branch_id')
            ->leftJoin('classes as cl', 'cl.id', '=', 'afs.class_id')
            ->where('afs.structure_type', AdmissionFeeStructure::TYPE_PROMOTED)
            ->where('afsi.is_discountable', 0)
            ->where('afsi.is_tuition_head', 0);

        if ($branchId !== null) {
            $structItemsQuery->where('afs.branch_id', $branchId);
        }
        if ($classId !== null) {
            $structItemsQuery->where('afs.class_id', $classId);
        }
        if ($sessionId !== null) {
            $structItemsQuery->where('afs.session_year_id', $sessionId);
        }
        if (!$includeNonTuition) {
            $structItemsQuery->where(function ($q): void {
                $q->whereRaw("LOWER(TRIM(COALESCE(fc.name, ''))) = ?", ['session fee'])
                    ->orWhereRaw('LOWER(TRIM(afsi.head_name)) = ?', ['session fee']);
            });
        }

        $structItemRows = $structItemsQuery
            ->select([
                'afsi.id',
                DB::raw("COALESCE(br.branch_name, 'Unknown Branch') as branch_name"),
                DB::raw("COALESCE(cl.class_name, 'Unknown Class') as class_name"),
                'afsi.head_name',
            ])
            ->orderBy('afsi.id')
            ->get();

        // 2. Invoice head allocations on non-cancelled INV-SES-* invoices linked to `promoted` structures with due_amount > 0
        $allocQuery = DB::table('admission_invoice_head_allocations as aiha')
            ->join('fee_invoices as fi', 'fi.id', '=', 'aiha.fee_invoice_id')
            ->join('admission_fee_structures as afs', 'afs.id', '=', 'fi.admission_fee_structure_id')
            ->leftJoin('branches as br', 'br.id', '=', 'fi.branch_id')
            ->leftJoin('classes as cl', 'cl.id', '=', 'afs.class_id')
            ->where('afs.structure_type', AdmissionFeeStructure::TYPE_PROMOTED)
            ->where('fi.invoice_no', 'like', 'INV-SES-%')
            ->where('fi.status', '<>', 'Cancelled')
            ->where('aiha.is_discountable', 0)
            ->where('aiha.is_tuition_head', 0)
            ->where('aiha.due_amount', '>', 0);

        if ($branchId !== null) {
            $allocQuery->where('fi.branch_id', $branchId);
        }
        if ($classId !== null) {
            $allocQuery->where('afs.class_id', $classId);
        }
        if ($sessionId !== null) {
            $allocQuery->where('fi.session_year_id', $sessionId);
        }
        if (!$includeNonTuition) {
            $allocQuery->where(function ($q): void {
                $q->whereRaw("LOWER(TRIM(COALESCE(aiha.fee_category_name_snapshot, ''))) = ?", ['session fee'])
                    ->orWhereRaw('LOWER(TRIM(aiha.head_name_snapshot)) = ?', ['session fee']);
            });
        }

        $allocRows = $allocQuery
            ->select([
                'aiha.id',
                DB::raw("COALESCE(br.branch_name, 'Unknown Branch') as branch_name"),
                DB::raw("COALESCE(cl.class_name, 'Unknown Class') as class_name"),
                'aiha.head_name_snapshot as head_name',
            ])
            ->orderBy('aiha.id')
            ->get();

        // Aggregate strictly non-PII summary rows
        $structSummary = $this->aggregateRows($structItemRows, 'structure_item');
        $allocSummary = $this->aggregateRows($allocRows, 'invoice_head (due > 0)');
        $tableRows = array_merge($structSummary, $allocSummary);

        if (empty($tableRows)) {
            $this->info('0 rows require updating. Everything matching the filter is already synced.');

            return self::SUCCESS;
        }

        $this->table(
            ['Target', 'Branch', 'Class', 'Head Name', 'Count'],
            $tableRows
        );

        $this->line('Summary:');
        $this->line('  Structure items to enable : ' . $structItemRows->count());
        $this->line('  Unpaid INV-SES heads      : ' . $allocRows->count());

        if (!$commit) {
            $this->comment('Dry-run complete. 0 rows modified. Re-run with --commit to apply strictly is_discountable=1.');

            return self::SUCCESS;
        }

        $updatedStructCount = 0;
        $updatedAllocCount = 0;

        DB::transaction(function () use ($structItemRows, $allocRows, &$updatedStructCount, &$updatedAllocCount): void {
            $structIds = $structItemRows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            if (!empty($structIds)) {
                foreach (array_chunk($structIds, 500) as $chunk) {
                    $updatedStructCount += DB::table('admission_fee_structure_items')
                        ->whereIn('id', $chunk)
                        ->where('is_discountable', 0)
                        ->where('is_tuition_head', 0)
                        ->update(['is_discountable' => 1]);
                }
            }

            $allocIds = $allocRows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            if (!empty($allocIds)) {
                foreach (array_chunk($allocIds, 500) as $chunk) {
                    $updatedAllocCount += DB::table('admission_invoice_head_allocations')
                        ->whereIn('id', $chunk)
                        ->where('is_discountable', 0)
                        ->where('is_tuition_head', 0)
                        ->where('due_amount', '>', 0)
                        ->update(['is_discountable' => 1]);
                }
            }
        });

        $this->info("Committed successfully: {$updatedStructCount} structure item(s) and {$updatedAllocCount} unpaid INV-SES head allocation(s) updated to is_discountable=1.");

        return self::SUCCESS;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: int}>
     */
    private function aggregateRows($rows, string $targetLabel): array
    {
        $buckets = [];
        foreach ($rows as $row) {
            $key = "{$row->branch_name}|{$row->class_name}|{$row->head_name}";
            if (!isset($buckets[$key])) {
                $buckets[$key] = [
                    $targetLabel,
                    (string) $row->branch_name,
                    (string) $row->class_name,
                    (string) $row->head_name,
                    0,
                ];
            }
            $buckets[$key][4]++;
        }

        return array_values($buckets);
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

    private function resolveSessionId(mixed $raw): int|null|false
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return null;
        }

        $session = ctype_digit($val)
            ? (SessionYear::find((int) $val) ?? SessionYear::where('session_name', $val)->first())
            : SessionYear::where('session_name', $val)->first();

        if (!$session) {
            $this->error("Session filter '{$val}' could not be resolved.");

            return false;
        }

        return (int) $session->id;
    }
}
