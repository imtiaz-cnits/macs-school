<?php

namespace App\Services\Website;

use App\Models\Attendance;
use App\Models\Student;
use App\Services\StudentAttendanceScheduleResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Strictly read-only, single-student Attendance projection for the Website Student Portal.
 */
class StudentPortalAttendanceService
{
    private const TIMEZONE = 'Asia/Dhaka';
    private const MAX_AVAILABLE_MONTHS = 24;

    public function __construct(
        private readonly StudentAttendanceScheduleResolver $scheduleResolver,
    ) {
    }

    /**
     * Build full monthly attendance records, month/overall summaries, available months,
     * and today's resolved schedule for ONE authenticated student.
     *
     * @return array<string, mixed>
     */
    public function getAttendanceData(Student $student, ?string $month = null): array
    {
        $allLightweight = Attendance::query()
            ->where('student_id', $student->id)
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->get(['attendance_date', 'status', 'session_year_id']);

        $availableMonths = $this->extractAvailableMonths($allLightweight);
        $overallSummary = $this->computeOverallSummary($student, $allLightweight);

        $selectedMonth = $this->resolveSelectedMonth($student, $month, $allLightweight, $availableMonths);
        [$monthStart, $monthEnd] = $this->monthDateBounds($selectedMonth);

        $monthRows = Attendance::query()
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', '>=', $monthStart)
            ->whereDate('attendance_date', '<=', $monthEnd)
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->get([
                'attendance_date',
                'status',
                'schedule_mode',
                'schedule_slot_name',
                'remarks',
            ]);

        $records = $monthRows->map(fn (Attendance $row): array => $this->mapAttendanceRow($row))
            ->values()
            ->all();

        $monthSummary = $this->summarizeStatuses($monthRows->pluck('status')->all());

        return [
            'selectedMonth'   => $selectedMonth,
            'availableMonths' => $availableMonths,
            'summary'         => $monthSummary,
            'overallSummary'  => $overallSummary,
            'activeSchedule'  => $this->resolveActiveSchedule($student),
            'records'         => $records,
        ];
    }

    /**
     * Lightweight KPI summary for `/api/v1/website/student/me`.
     *
     * @return array{
     *     totalDays: int,
     *     presentCount: int,
     *     lateCount: int,
     *     absentCount: int,
     *     leaveCount: int,
     *     pendingCount: int,
     *     attendanceRate: ?float
     * }
     */
    public function getCurrentAttendanceSummary(Student $student): array
    {
        $rows = Attendance::query()
            ->where('student_id', $student->id)
            ->get(['status', 'session_year_id']);

        return $this->computeOverallSummary($student, $rows);
    }

    /**
     * @param  Collection<int, Attendance>  $rows
     * @return list<string>
     */
    private function extractAvailableMonths(Collection $rows): array
    {
        $months = [];
        foreach ($rows as $row) {
            $ym = $this->extractYearMonth($row->attendance_date);
            if ($ym !== null && !isset($months[$ym])) {
                $months[$ym] = true;
                if (count($months) >= self::MAX_AVAILABLE_MONTHS) {
                    break;
                }
            }
        }

        return array_keys($months);
    }

    /**
     * @param  Collection<int, Attendance>  $allRows
     * @param  list<string>  $availableMonths
     */
    private function resolveSelectedMonth(
        Student $student,
        ?string $requestedMonth,
        Collection $allRows,
        array $availableMonths
    ): string {
        if ($requestedMonth !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $requestedMonth) === 1) {
            return $requestedMonth;
        }

        if (!empty($student->session_year_id)) {
            foreach ($allRows as $row) {
                if ((int) ($row->session_year_id ?? 0) === (int) $student->session_year_id) {
                    $ym = $this->extractYearMonth($row->attendance_date);
                    if ($ym !== null) {
                        return $ym;
                    }
                }
            }
        }

        if (!empty($availableMonths)) {
            return $availableMonths[0];
        }

        return Carbon::now(self::TIMEZONE)->format('Y-m');
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function monthDateBounds(string $yearMonth): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $yearMonth . '-01', self::TIMEZONE)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return [$start->toDateString(), $end->toDateString()];
    }

    /**
     * @param  Collection<int, Attendance>  $rows
     * @return array{
     *     totalDays: int,
     *     presentCount: int,
     *     lateCount: int,
     *     absentCount: int,
     *     leaveCount: int,
     *     pendingCount: int,
     *     attendanceRate: ?float
     * }
     */
    private function computeOverallSummary(Student $student, Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return $this->summarizeStatuses([]);
        }

        $targetRows = $rows;
        if (!empty($student->session_year_id)) {
            $sessionRows = $rows->filter(
                fn (Attendance $r): bool => (int) ($r->session_year_id ?? 0) === (int) $student->session_year_id
            );
            if ($sessionRows->isNotEmpty()) {
                $targetRows = $sessionRows;
            }
        }

        return $this->summarizeStatuses($targetRows->pluck('status')->all());
    }

    /**
     * @param  list<mixed>  $statuses
     * @return array{
     *     totalDays: int,
     *     presentCount: int,
     *     lateCount: int,
     *     absentCount: int,
     *     leaveCount: int,
     *     pendingCount: int,
     *     attendanceRate: ?float
     * }
     */
    private function summarizeStatuses(array $statuses): array
    {
        $present = 0;
        $late = 0;
        $absent = 0;
        $leave = 0;
        $pending = 0;

        foreach ($statuses as $rawStatus) {
            $normalized = $this->normalizeStatus($rawStatus);
            match ($normalized) {
                'Present' => $present++,
                'Late'    => $late++,
                'Absent'  => $absent++,
                'Leave'   => $leave++,
                'Pending' => $pending++,
                default   => null,
            };
        }

        $totalDays = $present + $late + $absent + $leave + $pending;
        $attendanceRate = $totalDays > 0
            ? round((($present + $late) / $totalDays) * 100, 1)
            : null;

        return [
            'totalDays'      => $totalDays,
            'presentCount'   => $present,
            'lateCount'      => $late,
            'absentCount'    => $absent,
            'leaveCount'     => $leave,
            'pendingCount'   => $pending,
            'attendanceRate' => $attendanceRate,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAttendanceRow(Attendance $row): array
    {
        $dateString = $this->normalizeDateString($row->attendance_date);
        $dayName = null;
        if ($dateString !== null) {
            try {
                $dayName = Carbon::createFromFormat('Y-m-d', $dateString, self::TIMEZONE)->format('l');
            } catch (\Throwable) {
                $dayName = null;
            }
        }

        $remarks = is_string($row->remarks) ? $row->remarks : '';
        $inTime = $this->parseClockFromRemarks($remarks, 'In');
        $outTime = $this->parseClockFromRemarks($remarks, 'Out');
        $isMissingOut = preg_match('/missing\s*out/i', $remarks) === 1;

        $scheduleMode = is_string($row->schedule_mode) && trim($row->schedule_mode) !== ''
            ? strtolower(trim($row->schedule_mode))
            : null;
        if ($scheduleMode !== null && !in_array($scheduleMode, ['normal', 'exam'], true)) {
            $scheduleMode = null;
        }

        $slotName = is_string($row->schedule_slot_name) && trim($row->schedule_slot_name) !== ''
            ? trim($row->schedule_slot_name)
            : null;

        return [
            'date'             => $dateString,
            'dayName'          => $dayName,
            'status'           => $this->normalizeStatus($row->status),
            'inTime'           => $inTime,
            'outTime'          => $outTime,
            'scheduleMode'     => $scheduleMode,
            'scheduleSlotName' => $slotName,
            'isMissingOut'     => $isMissingOut,
        ];
    }

    /**
     * @return array<string, string|null>|null
     */
    private function resolveActiveSchedule(Student $student): ?array
    {
        try {
            $resolved = $this->scheduleResolver->resolveForStudentOnDate(
                $student,
                Carbon::now(self::TIMEZONE)
            );
            if ($resolved === null) {
                return null;
            }

            return [
                'mode'         => $resolved->mode,
                'scheduleName' => $resolved->scheduleName,
                'slotName'     => $resolved->slotName,
                'onTimeStart'  => $this->formatClock12h($resolved->onTimeStart),
                'onTimeEnd'    => $this->formatClock12h($resolved->onTimeEnd),
                'lateEnd'      => $this->formatClock12h($resolved->lateEnd),
                'checkOutFrom' => $this->formatClock12h($resolved->checkOutFrom),
                'checkOutEnd'  => $resolved->checkOutEnd ? $this->formatClock12h($resolved->checkOutEnd) : null,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseClockFromRemarks(string $remarks, string $label): ?string
    {
        if ($remarks === '') {
            return null;
        }

        $pattern = '/' . preg_quote($label, '/') . ':\s*([0-9]{1,2}:[0-9]{2}(?::[0-9]{2})?)/i';
        if (preg_match($pattern, $remarks, $matches) !== 1) {
            return null;
        }

        return $this->formatClock12h($matches[1]);
    }

    private function formatClock12h(?string $rawTime): ?string
    {
        if ($rawTime === null || trim($rawTime) === '') {
            return null;
        }

        $clean = trim($rawTime);
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $clean, $m) === 1) {
            $hour = (int) $m[1];
            $minute = (int) $m[2];
            $second = isset($m[3]) ? (int) $m[3] : 0;
            if ($hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59 && $second >= 0 && $second <= 59) {
                return Carbon::createFromTime($hour, $minute, $second, self::TIMEZONE)->format('h:i A');
            }
        }

        return null;
    }

    private function normalizeStatus(mixed $raw): string
    {
        $key = strtolower(trim((string) ($raw ?? '')));

        return match ($key) {
            'present' => 'Present',
            'late'    => 'Late',
            'absent'  => 'Absent',
            'leave'   => 'Leave',
            'pending' => 'Pending',
            default   => 'Pending',
        };
    }

    private function normalizeDateString(mixed $raw): ?string
    {
        if ($raw instanceof \DateTimeInterface) {
            return $raw->format('Y-m-d');
        }

        $str = trim((string) ($raw ?? ''));
        if ($str === '') {
            return null;
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $str, $m) === 1) {
            return $m[1];
        }

        try {
            return Carbon::parse($str, self::TIMEZONE)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function extractYearMonth(mixed $raw): ?string
    {
        $date = $this->normalizeDateString($raw);

        return $date !== null ? substr($date, 0, 7) : null;
    }
}
