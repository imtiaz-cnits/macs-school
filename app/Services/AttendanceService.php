<?php

namespace App\Services;

use Carbon\Carbon;
use App\Models\Shift;

class AttendanceService
{
    /**
     * Calculate Attendance Status based on Shift Rules (explicitly anchored in Asia/Dhaka).
     */
    public function calculateStatus(Carbon $punchTime, Shift $shift): string
    {
        $punch = $punchTime->copy()->timezone('Asia/Dhaka');
        $dateStr = $punch->toDateString();

        $inEnd = !empty($shift->in_time_end)
            ? Carbon::parse("{$dateStr} {$shift->in_time_end}", 'Asia/Dhaka')
            : null;
        $lateEnd = !empty($shift->late_time_end)
            ? Carbon::parse("{$dateStr} {$shift->late_time_end}", 'Asia/Dhaka')
            : null;
        $absentAt = !empty($shift->absent_time)
            ? Carbon::parse("{$dateStr} {$shift->absent_time}", 'Asia/Dhaka')
            : null;

        // 1. Check if punch is within On-Time Present timeframe
        if ($inEnd !== null && $punch->lessThanOrEqualTo($inEnd)) {
            return 'Present';
        }

        // 2. Check if punch is within Late grace window (honoring both late_time_end and absent_time)
        if ($lateEnd !== null) {
            $withinLateEnd = $punch->lessThanOrEqualTo($lateEnd);
            $beforeAbsent = $absentAt === null || $punch->lessThan($absentAt);

            if ($withinLateEnd && $beforeAbsent) {
                return 'Late';
            }
        } elseif ($absentAt !== null && $punch->lessThan($absentAt)) {
            return 'Late';
        }

        // 3. Punched past Late threshold / at or after Absent time
        return 'Absent';
    }
}
