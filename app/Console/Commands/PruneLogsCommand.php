<?php

namespace App\Console\Commands;

use App\Models\Mark;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PruneLogsCommand extends Command
{
    protected $signature = 'macs:prune-logs
        {--dry-run : Preview row counts eligible for pruning without deleting anything}
        {--days=180 : Prune records strictly older than this many days (minimum 30)}
        {--target=all : Which log table to inspect/prune: all, activity, or sms}
        {--mark-only : For user_activity_logs, target only noisy App\\Models\\Mark cell-level rows}
        {--force : Required to execute actual deletion when --dry-run is not set}';

    protected $description = 'Manual opt-in maintenance command to preview or safely prune old user_activity_logs and sms_logs rows in chunks.';

    private const MIN_RETENTION_DAYS = 30;
    private const CHUNK_SIZE = 1000;

    public function handle(): int
    {
        $days = (int) $this->option('days');
        if ($days < self::MIN_RETENTION_DAYS) {
            $this->error(sprintf(
                'Refusing to prune logs newer than %d days (--days=%d is below the safety minimum of %d).',
                self::MIN_RETENTION_DAYS,
                $days,
                self::MIN_RETENTION_DAYS
            ));

            return self::INVALID;
        }

        $target = strtolower(trim((string) $this->option('target')));
        if (!in_array($target, ['all', 'activity', 'sms'], true)) {
            $this->error("Invalid --target '{$target}'. Allowed values: all, activity, sms.");

            return self::INVALID;
        }

        $markOnly = (bool) $this->option('mark-only');
        $explicitDryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $isDryRun = $explicitDryRun || !$force;

        if (!$explicitDryRun && !$force) {
            $this->warn('Safety notice: neither --dry-run nor --force was specified. Defaulting to DRY-RUN preview mode (0 rows deleted). Pass --force to execute.');
        }

        $cutoff = now()->subDays($days);
        $cutoffStr = $cutoff->toDateTimeString();

        $summaryRows = [];

        if ($target === 'all' || $target === 'activity') {
            $summaryRows[] = $this->processActivityLogs($cutoffStr, $markOnly, $isDryRun);
        }

        if ($target === 'all' || $target === 'sms') {
            $summaryRows[] = $this->processSmsLogs($cutoffStr, $isDryRun);
        }

        $this->info(sprintf(
            'Log Maintenance Summary [mode=%s, cutoff<%s (%d days), target=%s%s]',
            $isDryRun ? 'DRY-RUN' : 'EXECUTE',
            $cutoffStr,
            $days,
            $target,
            $markOnly ? ', mark-only=ON' : ''
        ));

        $this->table(
            ['Table', 'Scope', 'Eligible Rows', 'Deleted Rows', 'Status'],
            $summaryRows
        );

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function processActivityLogs(string $cutoffStr, bool $markOnly, bool $isDryRun): array
    {
        if (!Schema::hasTable('user_activity_logs')) {
            return ['user_activity_logs', $markOnly ? 'Mark cell-level' : 'All rows', '0', '0', 'Table missing'];
        }

        $scopeLabel = $markOnly ? 'App\\Models\\Mark (model.created/updated)' : 'All activity logs';

        $baseQuery = static function () use ($cutoffStr, $markOnly) {
            $q = DB::table('user_activity_logs')->where('created_at', '<', $cutoffStr);
            if ($markOnly) {
                $q->where('subject_type', Mark::class)
                    ->whereIn('event_type', ['model.created', 'model.updated']);
            }

            return $q;
        };

        $eligible = (int) $baseQuery()->count();
        $deleted = 0;

        if (!$isDryRun && $eligible > 0) {
            while (true) {
                $ids = $baseQuery()
                    ->orderBy('id')
                    ->limit(self::CHUNK_SIZE)
                    ->pluck('id')
                    ->all();

                if (empty($ids)) {
                    break;
                }

                $deleted += DB::table('user_activity_logs')->whereIn('id', $ids)->delete();
            }
        }

        return [
            'user_activity_logs',
            $scopeLabel,
            (string) $eligible,
            (string) $deleted,
            $isDryRun ? 'Dry-run preview' : 'Pruned in chunks',
        ];
    }

    /**
     * @return list<string>
     */
    private function processSmsLogs(string $cutoffStr, bool $isDryRun): array
    {
        if (!Schema::hasTable('sms_logs')) {
            return ['sms_logs', 'All SMS logs', '0', '0', 'Table missing'];
        }

        $baseQuery = static fn () => DB::table('sms_logs')->where('created_at', '<', $cutoffStr);
        $eligible = (int) $baseQuery()->count();
        $deleted = 0;

        if (!$isDryRun && $eligible > 0) {
            while (true) {
                $ids = $baseQuery()
                    ->orderBy('id')
                    ->limit(self::CHUNK_SIZE)
                    ->pluck('id')
                    ->all();

                if (empty($ids)) {
                    break;
                }

                $deleted += DB::table('sms_logs')->whereIn('id', $ids)->delete();
            }
        }

        return [
            'sms_logs',
            'All SMS logs',
            (string) $eligible,
            (string) $deleted,
            $isDryRun ? 'Dry-run preview' : 'Pruned in chunks',
        ];
    }
}
