<?php

namespace App\Console\Commands;

use App\Exceptions\ZktecoBusyException;
use App\Services\ZktecoService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class SyncStaffAttendance extends Command
{
    private const TIMEZONE = 'Asia/Dhaka';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'staff-attendance:sync
                            {--date= : Target date YYYY-MM-DD (defaults to today in Asia/Dhaka)}
                            {--force : Bypass recent-sync cooldown skip window}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Fallback scheduled sync for staff biometric attendance (skips when attendance:monitor synced within 25s)';

    public function handle(ZktecoService $zkService): int
    {
        if ($zkService->getMode() === 'simulation' && app()->isProduction()) {
            $this->error('Simulation mode is strictly blocked in production.');
            return self::FAILURE;
        }

        $dateOpt = $this->option('date');
        $todayStr = Carbon::today(self::TIMEZONE)->toDateString();

        if ($dateOpt !== null && trim((string) $dateOpt) !== '') {
            $trimmed = trim((string) $dateOpt);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
                $this->error("Invalid --date value '{$trimmed}'. Expected YYYY-MM-DD.");
                return self::FAILURE;
            }
            $parsed = Carbon::createFromFormat('Y-m-d', $trimmed, self::TIMEZONE);
            if (!$parsed || $parsed->format('Y-m-d') !== $trimmed) {
                $this->error("Invalid calendar date '{$trimmed}'. Expected YYYY-MM-DD.");
                return self::FAILURE;
            }
            $targetDate = $trimmed;
        } else {
            $targetDate = $todayStr;
        }

        $force = (bool) $this->option('force');

        if (
            !$force
            && $targetDate === $todayStr
            && $zkService->wasStaffSyncedWithin(ZktecoService::STAFF_CRON_SKIP_WINDOW_SECONDS)
        ) {
            $lastAt = $zkService->getLastStaffSyncedAt()?->format('H:i:s') ?? 'recently';
            $this->info("Skipped staff biometric sync: already synced at {$lastAt} (< " . ZktecoService::STAFF_CRON_SKIP_WINDOW_SECONDS . 's ago).');
            return self::SUCCESS;
        }

        try {
            $count = $zkService->syncLogs($targetDate);
            $this->info("Synced {$count} staff attendance log(s) for {$targetDate}.");
            return self::SUCCESS;
        } catch (ZktecoBusyException $e) {
            $this->warn('Skipped staff biometric sync (device busy): ' . $e->getMessage());
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Staff biometric sync failed: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
