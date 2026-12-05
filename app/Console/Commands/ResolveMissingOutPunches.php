<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\StaffAttendance;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ResolveMissingOutPunches extends Command
{
    private const TIMEZONE = 'Asia/Dhaka';
    private const MISSING_OUT_TAG = '[Missing Out Punch]';
    private const LEGACY_MISSING_OUT_TAG = '[Resolve: Missing Out Punch]';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:resolve-missing-out-punches {--date= : Target date YYYY-MM-DD (defaults to today in Asia/Dhaka)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Flag missing check-out punches in remarks while strictly preserving Present/Late arrival status';

    public function __construct()
    {
        parent::__construct();
        $this->setAliases(['attendance:resolve-missing-out']);
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $dateOption = $this->option('date');
        $today = ($dateOption !== null && trim((string) $dateOption) !== '')
            ? Carbon::parse(trim((string) $dateOption), self::TIMEZONE)->format('Y-m-d')
            : Carbon::today(self::TIMEZONE)->format('Y-m-d');

        $this->info("Flagging missing check-out punches for date: {$today}");

        // 1. Students (status Present/Late without "Out: " in remarks) — NEVER overwrite status to 'Pending'
        $studentRecords = Attendance::where('attendance_date', $today)
            ->whereIn('status', ['Present', 'Late'])
            ->where(function ($query): void {
                $query->whereNull('remarks')
                    ->orWhere('remarks', 'not like', '%Out: %');
            })
            ->get();

        $studentCount = 0;
        foreach ($studentRecords as $record) {
            $existingRemarks = trim((string) ($record->remarks ?? ''));
            if (
                str_contains($existingRemarks, self::MISSING_OUT_TAG)
                || str_contains($existingRemarks, self::LEGACY_MISSING_OUT_TAG)
            ) {
                continue;
            }

            $record->update([
                'remarks' => $existingRemarks !== ''
                    ? $existingRemarks . ' | ' . self::MISSING_OUT_TAG
                    : self::MISSING_OUT_TAG,
            ]);
            $studentCount++;
        }
        $this->info("Flagged {$studentCount} student record(s) with " . self::MISSING_OUT_TAG . ' (arrival status preserved).');

        // 2. Staff / Teachers (check_in set, check_out null, status Present/Late) — NEVER overwrite status to 'Pending'
        $staffRecords = StaffAttendance::where('date', $today)
            ->whereNotNull('check_in')
            ->whereNull('check_out')
            ->whereIn('status', ['Present', 'Late'])
            ->get();

        $staffCount = 0;
        foreach ($staffRecords as $record) {
            $existingRemarks = trim((string) ($record->remarks ?? ''));
            if (
                str_contains($existingRemarks, self::MISSING_OUT_TAG)
                || str_contains($existingRemarks, self::LEGACY_MISSING_OUT_TAG)
            ) {
                continue;
            }

            $record->update([
                'remarks' => $existingRemarks !== ''
                    ? $existingRemarks . ' | ' . self::MISSING_OUT_TAG
                    : self::MISSING_OUT_TAG,
            ]);
            $staffCount++;
        }
        $this->info("Flagged {$staffCount} staff record(s) with " . self::MISSING_OUT_TAG . ' (arrival status preserved).');

        return self::SUCCESS;
    }
}
