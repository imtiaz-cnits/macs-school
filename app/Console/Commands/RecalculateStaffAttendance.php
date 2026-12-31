<?php

namespace App\Console\Commands;

use App\Models\StaffAttendance;
use App\Services\StaffTimingResolver;
use Carbon\Carbon;
use Illuminate\Console\Command;

class RecalculateStaffAttendance extends Command
{
    private const TIMEZONE = 'Asia/Dhaka';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'staff-attendance:recalculate
                            {--from= : Start date YYYY-MM-DD (required)}
                            {--to= : End date YYYY-MM-DD (required)}
                            {--dry-run : Preview status transitions without modifying database rows}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Opt-in recalculation of punched staff_attendances statuses using the strict 1-minute late threshold rule';

    public function handle(StaffTimingResolver $timingResolver): int
    {
        $from = $this->parseStrictYmd($this->option('from'));
        $to = $this->parseStrictYmd($this->option('to'));

        if ($from === null || $to === null) {
            $this->error('Both --from=YYYY-MM-DD and --to=YYYY-MM-DD are required to prevent accidental rewriting of older rows without schedule snapshots.');
            return self::FAILURE;
        }

        if ($from > $to) {
            $this->error("Invalid date range: --from ({$from}) must be less than or equal to --to ({$to}).");
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $defaultShift = $timingResolver->getDefaultStaffShift();

        $rows = StaffAttendance::query()
            ->with(['teacher.shift'])
            ->whereBetween('date', [$from, $to])
            ->whereNotNull('check_in')
            ->orderBy('date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        if ($rows->isEmpty()) {
            $this->info("No punched staff_attendances rows found between {$from} and {$to}.");
            return self::SUCCESS;
        }

        $transitions = [];
        $updated = 0;
        $unchanged = 0;
        $skippedNoSchedule = 0;

        foreach ($rows as $row) {
            $teacher = $row->teacher;
            if (!$teacher) {
                $skippedNoSchedule++;
                continue;
            }

            $shift = $timingResolver->resolveEffectiveShift($teacher, $defaultShift);
            $schedIn = $shift ? ($shift->in_time_end ?: $shift->in_time_start) : null;
            $normIn = $timingResolver->normalizeTime($schedIn);
            $normCheckIn = $timingResolver->normalizeTime($row->check_in);

            if ($normIn === null || $normCheckIn === null) {
                $skippedNoSchedule++;
                continue;
            }

            $checkInCarbon = Carbon::createFromFormat('Y-m-d H:i:s', "{$row->date} {$normCheckIn}", self::TIMEZONE);
            $eval = $timingResolver->evaluateCheckInStatus($checkInCarbon, $normIn, (string) $row->date);

            $oldStatus = (string) ($row->status ?: 'NULL');
            $newStatus = $eval['status'];
            $key = "{$oldStatus} -> {$newStatus}";

            if (strcasecmp($oldStatus, $newStatus) === 0) {
                $unchanged++;
                continue;
            }

            $transitions[$key] = ($transitions[$key] ?? 0) + 1;

            if (!$dryRun) {
                $row->status = $newStatus;
                $row->save();
            }

            $updated++;
        }

        ksort($transitions);

        $this->info(sprintf(
            'Staff attendance recalculation (%s to %s) — Mode: %s',
            $from,
            $to,
            $dryRun ? 'DRY RUN (0 rows modified)' : 'LIVE UPDATE'
        ));
        $this->line("Scanned punched rows: {$rows->count()} | Changed: {$updated} | Unchanged: {$unchanged} | Skipped: {$skippedNoSchedule}");

        if (!empty($transitions)) {
            $tableRows = [];
            foreach ($transitions as $label => $count) {
                $tableRows[] = [$label, $count];
            }
            $this->table(['Status Transition', 'Row Count'], $tableRows);
        } else {
            $this->info('All scanned rows already match the strict 1-minute threshold rule.');
        }

        return self::SUCCESS;
    }

    private function parseStrictYmd(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $trimmed = trim($raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }
        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $trimmed, self::TIMEZONE);
            return ($parsed && $parsed->format('Y-m-d') === $trimmed) ? $trimmed : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
