<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\StaffAttendance;
use App\Models\Teacher;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Pure read-only reporting, enrichment, and export engine for Staff Attendance.
 * Supports Daily Logs (with unpunched active staff under D1=A), Monthly / Custom Date-Range
 * Staff Summary Matrix (`Logged Days` formula under D6=A), and Chronological Detail Logs
 * (never truncated to 30 rows by default pagination).
 */
class StaffAttendanceReportService
{
    public const TIMEZONE = 'Asia/Dhaka';
    public const MAX_RANGE_DAYS = 366;
    public const MAX_DETAIL_ROWS = 5000;

    /**
     * All supported statuses across DB rows and derived flags.
     *
     * @var list<string>
     */
    public const STATUS_OPTIONS = [
        'logged',
        'Present',
        'Late',
        'Absent',
        'Pending',
        'Missing Out',
        'Not Punched',
    ];

    public function __construct(
        protected StaffTimingResolver $timingResolver
    ) {
    }

    /**
     * Parse and validate filter query parameters for index, print, and export routes.
     *
     * @return array{
     *     mode: string,
     *     view: string,
     *     date: string,
     *     from_date: string,
     *     to_date: string,
     *     search: string,
     *     status: string,
     *     shift: string,
     *     designation: string,
     *     teacher_id: ?int,
     *     preset: string
     * }
     */
    public function resolveFilters(Request $request): array
    {
        $today = Carbon::today(self::TIMEZONE);
        $rawMode = strtolower(trim((string) $request->input('mode', 'daily')));
        $mode = in_array($rawMode, ['daily', 'range'], true) ? $rawMode : 'daily';

        $date = $this->parseDateOrDefault($request->input('date'), $today->toDateString());
        $defaultFrom = $today->copy()->startOfMonth()->toDateString();
        $defaultTo = $today->toDateString();

        $fromDate = $this->parseDateOrDefault($request->input('from_date'), $defaultFrom);
        $toDate = $this->parseDateOrDefault($request->input('to_date'), $defaultTo);

        if ($mode === 'range') {
            $fromCarbon = Carbon::parse($fromDate, self::TIMEZONE)->startOfDay();
            $toCarbon = Carbon::parse($toDate, self::TIMEZONE)->startOfDay();

            if ($toCarbon->lessThan($fromCarbon)) {
                throw ValidationException::withMessages([
                    'to_date' => 'End date must be on or after the start date.',
                ]);
            }

            $daySpan = (int) $fromCarbon->diffInDays($toCarbon) + 1;
            if ($daySpan > self::MAX_RANGE_DAYS) {
                throw ValidationException::withMessages([
                    'to_date' => 'Date range cannot exceed ' . self::MAX_RANGE_DAYS . ' days.',
                ]);
            }
        }

        $teacherId = null;
        if ($request->filled('teacher_id') && is_numeric($request->input('teacher_id'))) {
            $candidate = (int) $request->input('teacher_id');
            if ($candidate > 0) {
                $exists = Teacher::excludeSuperAdmin()->where('id', $candidate)->exists();
                if ($exists) {
                    $teacherId = $candidate;
                }
            }
        }

        $rawView = strtolower(trim((string) $request->input('view', '')));
        if ($mode === 'range') {
            if (!in_array($rawView, ['summary', 'detail'], true)) {
                $view = $teacherId !== null ? 'detail' : 'summary';
            } else {
                $view = $rawView;
            }
        } else {
            $view = 'daily';
        }

        $rawStatus = trim((string) $request->input('status', ''));
        $status = in_array($rawStatus, self::STATUS_OPTIONS, true) ? $rawStatus : '';

        $rawShift = trim((string) $request->input('shift', ''));
        $shift = ($rawShift === 'custom' || $rawShift === 'default' || ctype_digit($rawShift)) ? $rawShift : '';

        $search = trim((string) $request->input('search', ''));
        $designation = preg_replace('/\s+/u', ' ', trim((string) $request->input('designation', ''))) ?? '';
        $preset = strtolower(trim((string) $request->input('preset', 'custom')));
        if (!in_array($preset, ['this_month', 'last_month', 'custom'], true)) {
            $preset = 'custom';
        }

        return [
            'mode'        => $mode,
            'view'        => $view,
            'date'        => $date,
            'from_date'   => $fromDate,
            'to_date'     => $toDate,
            'search'      => $search,
            'status'      => $status,
            'shift'       => $shift,
            'designation' => $designation,
            'teacher_id'  => $teacherId,
            'preset'      => $preset,
        ];
    }

    /**
     * Build the report payload matching the resolved mode (`daily` or `range`).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildReport(array $filters): array
    {
        return ($filters['mode'] ?? 'daily') === 'range'
            ? $this->buildRangeReport($filters)
            : $this->buildDailyReport($filters);
    }

    /**
     * Daily Attendance report including unpunched active non-Super-Admin staff (`D1 = A`).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildDailyReport(array $filters): array
    {
        $date = (string) $filters['date'];
        $defaultShift = $this->timingResolver->getDefaultStaffShift();

        $teachers = $this->loadFilteredTeachers($filters);
        $teacherIds = $teachers->pluck('id')->all();

        $logsByTeacher = empty($teacherIds)
            ? collect()
            : StaffAttendance::query()
                ->with(['teacher.user', 'teacher.shift'])
                ->where('date', $date)
                ->whereIn('teacher_id', $teacherIds)
                ->get()
                ->keyBy('teacher_id');

        $allRows = [];
        $lateDeltas = [];
        $kpi = [
            'total_staff'       => 0,
            'logged_count'      => 0,
            'present_count'     => 0,
            'late_count'        => 0,
            'absent_count'      => 0,
            'pending_count'     => 0,
            'missing_out_count' => 0,
            'not_punched_count' => 0,
            'avg_late_minutes'  => 0,
            'attendance_pct'    => 0.0,
        ];

        foreach ($teachers as $teacher) {
            /** @var StaffAttendance|null $log */
            $log = $logsByTeacher->get($teacher->id);
            $summary = $this->timingResolver->resolveSummary($teacher, $defaultShift);
            $row = $this->buildAttendanceRow($teacher, $log, $date, $summary);

            $allRows[] = $row;
            $kpi['total_staff']++;

            if ($row['is_logged']) {
                $kpi['logged_count']++;
                match ($row['status']) {
                    'Present' => $kpi['present_count']++,
                    'Late'    => $kpi['late_count']++,
                    'Absent'  => $kpi['absent_count']++,
                    'Pending' => $kpi['pending_count']++,
                    default   => null,
                };
                if ($row['missing_out']) {
                    $kpi['missing_out_count']++;
                }
                if ($row['status'] === 'Late' && $row['late_minutes'] > 0) {
                    $lateDeltas[] = $row['late_minutes'];
                }
            } else {
                $kpi['not_punched_count']++;
            }
        }

        if (!empty($lateDeltas)) {
            $kpi['avg_late_minutes'] = (int) round(array_sum($lateDeltas) / count($lateDeltas));
        }

        $kpi['attendance_pct'] = $kpi['logged_count'] > 0
            ? round((($kpi['present_count'] + $kpi['late_count']) / $kpi['logged_count']) * 100, 1)
            : 0.0;

        usort($allRows, static fn (array $a, array $b): int => strcasecmp($a['display_name'], $b['display_name']));

        $statusFilter = (string) ($filters['status'] ?? '');
        $filteredRows = array_values(array_filter(
            $allRows,
            fn (array $row): bool => $this->rowMatchesStatusFilter($row, $statusFilter)
        ));

        return [
            'mode'             => 'daily',
            'view'             => 'daily',
            'filters'          => $filters,
            'period_label'     => Carbon::parse($date, self::TIMEZONE)->format('d M, Y (l)'),
            'filter_badges'    => $this->describeActiveFilters($filters, $teachers),
            'kpi'              => $kpi,
            'rows'             => $filteredRows,
            'summary_rows'     => [],
            'detail_rows'      => [],
            'detail_total'     => count($filteredRows),
            'detail_truncated' => false,
            'generated_at'     => Carbon::now(self::TIMEZONE)->format('d M, Y h:i:s A'),
            'selected_teacher' => $filters['teacher_id']
                ? $this->formatTeacherOption($teachers->firstWhere('id', $filters['teacher_id']))
                : null,
        ];
    }

    /**
     * Monthly / Custom Date-Range report returning BOTH Staff Summary Matrix (`D6 = A`)
     * and chronologically sorted Detail Logs (`date ASC, display_name ASC`).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildRangeReport(array $filters): array
    {
        $fromDate = (string) $filters['from_date'];
        $toDate = (string) $filters['to_date'];
        $defaultShift = $this->timingResolver->getDefaultStaffShift();
        $statusFilter = (string) ($filters['status'] ?? '');

        $teachers = $this->loadFilteredTeachers($filters);
        $teacherMap = $teachers->keyBy('id');
        $teacherIds = $teachers->pluck('id')->all();

        $timingCache = [];
        foreach ($teachers as $teacher) {
            $timingCache[$teacher->id] = $this->timingResolver->resolveSummary($teacher, $defaultShift);
        }

        $logs = empty($teacherIds)
            ? collect()
            : StaffAttendance::query()
                ->with(['teacher.user', 'teacher.shift'])
                ->whereBetween('date', [$fromDate, $toDate])
                ->whereIn('teacher_id', $teacherIds)
                ->orderBy('date', 'asc')
                ->orderBy('teacher_id', 'asc')
                ->get();

        $summaryBuckets = [];
        foreach ($teachers as $teacher) {
            $summary = $timingCache[$teacher->id];
            $summaryBuckets[$teacher->id] = [
                'teacher_id'          => (int) $teacher->id,
                'display_name'        => $teacher->display_name,
                'employee_id'         => (string) ($teacher->employee_id ?? ''),
                'designation'         => (string) ($teacher->designation ?? ''),
                'department'          => (string) ($teacher->department ?? ''),
                'biometric_id'        => (string) ($teacher->biometric_id ?? ''),
                'photo'               => $teacher->photo,
                'initials'            => $this->makeInitials($teacher->display_name),
                'has_login'           => $teacher->user_id !== null,
                'schedule'            => $summary,
                'logged_days'         => 0,
                'present'             => 0,
                'late'                => 0,
                'absent'              => 0,
                'pending'             => 0,
                'missing_out'         => 0,
                'matched_status_hits' => 0,
                'total_minutes'       => 0,
                'total_hours_display' => '—',
                'attendance_pct'      => null,
            ];
        }

        $detailRows = [];
        $kpi = [
            'tracked_staff'       => $teachers->count(),
            'total_logged_days'   => 0,
            'present_count'       => 0,
            'late_count'          => 0,
            'absent_count'        => 0,
            'pending_count'       => 0,
            'missing_out_count'   => 0,
            'total_minutes'       => 0,
            'total_hours_display' => '—',
            'attendance_pct'      => 0.0,
            'day_span'            => (int) Carbon::parse($fromDate, self::TIMEZONE)->diffInDays(Carbon::parse($toDate, self::TIMEZONE)) + 1,
        ];

        foreach ($logs as $log) {
            /** @var Teacher|null $teacher */
            $teacher = $teacherMap->get($log->teacher_id) ?? $log->teacher;
            if (!$teacher) {
                continue;
            }
            $summary = $timingCache[$teacher->id] ?? $this->timingResolver->resolveSummary($teacher, $defaultShift);
            $row = $this->buildAttendanceRow($teacher, $log, (string) $log->date, $summary);

            // Accumulate per-staff & overall KPI metrics on all logged rows for the staff cohort
            $kpi['total_logged_days']++;
            $summaryBuckets[$teacher->id]['logged_days']++;

            switch ($row['status']) {
                case 'Present':
                    $kpi['present_count']++;
                    $summaryBuckets[$teacher->id]['present']++;
                    break;
                case 'Late':
                    $kpi['late_count']++;
                    $summaryBuckets[$teacher->id]['late']++;
                    break;
                case 'Absent':
                    $kpi['absent_count']++;
                    $summaryBuckets[$teacher->id]['absent']++;
                    break;
                case 'Pending':
                    $kpi['pending_count']++;
                    $summaryBuckets[$teacher->id]['pending']++;
                    break;
            }

            if ($row['missing_out']) {
                $kpi['missing_out_count']++;
                $summaryBuckets[$teacher->id]['missing_out']++;
            }

            if ($row['duration_minutes'] !== null && $row['duration_minutes'] > 0) {
                $kpi['total_minutes'] += $row['duration_minutes'];
                $summaryBuckets[$teacher->id]['total_minutes'] += $row['duration_minutes'];
            }

            if ($this->rowMatchesStatusFilter($row, $statusFilter)) {
                $summaryBuckets[$teacher->id]['matched_status_hits']++;
                $detailRows[] = $row;
            }
        }

        $kpi['total_hours_display'] = $this->formatDuration($kpi['total_minutes'] > 0 ? $kpi['total_minutes'] : null);
        $kpi['attendance_pct'] = $kpi['total_logged_days'] > 0
            ? round((($kpi['present_count'] + $kpi['late_count']) / $kpi['total_logged_days']) * 100, 1)
            : 0.0;

        $summaryRows = [];
        foreach ($summaryBuckets as $bucket) {
            if ($statusFilter !== '' && $statusFilter !== 'Not Punched' && $bucket['matched_status_hits'] === 0) {
                continue;
            }
            if ($statusFilter === 'Not Punched' && $bucket['logged_days'] > 0) {
                continue;
            }
            $bucket['total_hours_display'] = $this->formatDuration($bucket['total_minutes'] > 0 ? $bucket['total_minutes'] : null);
            $bucket['attendance_pct'] = $bucket['logged_days'] > 0
                ? round((($bucket['present'] + $bucket['late']) / $bucket['logged_days']) * 100, 1)
                : null;
            $summaryRows[] = $bucket;
        }

        usort($summaryRows, static fn (array $a, array $b): int => strcasecmp($a['display_name'], $b['display_name']));

        // Chronological detail sort: strictly `date ASC, display_name ASC`
        usort($detailRows, static function (array $a, array $b): int {
            $cmp = strcmp($a['date'], $b['date']);
            return $cmp !== 0 ? $cmp : strcasecmp($a['display_name'], $b['display_name']);
        });

        $detailTotal = count($detailRows);
        $detailTruncated = $detailTotal > self::MAX_DETAIL_ROWS;
        if ($detailTruncated) {
            $detailRows = array_slice($detailRows, 0, self::MAX_DETAIL_ROWS);
        }

        $periodLabel = Carbon::parse($fromDate, self::TIMEZONE)->format('d M, Y')
            . ' – '
            . Carbon::parse($toDate, self::TIMEZONE)->format('d M, Y');

        return [
            'mode'             => 'range',
            'view'             => (string) $filters['view'],
            'filters'          => $filters,
            'period_label'     => $periodLabel,
            'filter_badges'    => $this->describeActiveFilters($filters, $teachers),
            'kpi'              => $kpi,
            'rows'             => $filters['view'] === 'detail' ? $detailRows : $summaryRows,
            'summary_rows'     => $summaryRows,
            'detail_rows'      => $detailRows,
            'detail_total'     => $detailTotal,
            'detail_truncated' => $detailTruncated,
            'generated_at'     => Carbon::now(self::TIMEZONE)->format('d M, Y h:i:s A'),
            'selected_teacher' => $filters['teacher_id']
                ? $this->formatTeacherOption($teachers->firstWhere('id', $filters['teacher_id']))
                : null,
        ];
    }

    /**
     * Load filter dropdown options (designations, staff shifts, active non-Super-Admin staff).
     *
     * @return array{
     *     designations: list<string>,
     *     shifts: list<array{id: string, label: string}>,
     *     staff: list<array<string, mixed>>
     * }
     */
    public function loadFilterOptions(): array
    {
        $teachers = Teacher::excludeSuperAdmin()
            ->with('user')
            ->get(['id', 'user_id', 'name', 'employee_id', 'designation', 'biometric_id']);

        $seenDesig = [];
        $designations = [];
        foreach ($teachers as $t) {
            $cleaned = preg_replace('/\s+/u', ' ', trim((string) ($t->designation ?? ''))) ?? '';
            if ($cleaned === '') {
                continue;
            }
            $key = mb_strtolower($cleaned, 'UTF-8');
            if (!isset($seenDesig[$key])) {
                $seenDesig[$key] = true;
                $designations[] = $cleaned;
            }
        }
        natcasesort($designations);

        $staffShifts = Shift::query()
            ->where('type', 'staff')
            ->orderBy('in_time_start')
            ->orderBy('id')
            ->get(['id', 'name', 'shift_name', 'in_time_end', 'in_time_start', 'out_time'])
            ->map(static function (Shift $shift): array {
                $base = (string) ($shift->name ?: $shift->shift_name ?: 'Staff Shift');
                $in = $shift->in_time_end ?: $shift->in_time_start;
                $out = $shift->out_time;
                $range = ($in && $out)
                    ? ' (' . Carbon::parse("2000-01-01 {$in}", self::TIMEZONE)->format('h:i A')
                        . ' – ' . Carbon::parse("2000-01-01 {$out}", self::TIMEZONE)->format('h:i A') . ')'
                    : '';

                return [
                    'id'    => (string) $shift->id,
                    'label' => $base . $range,
                ];
            })
            ->values()
            ->all();

        $staffList = $teachers
            ->map(fn (Teacher $t): ?array => $this->formatTeacherOption($t))
            ->filter()
            ->sort(static fn (array $a, array $b): int => strcasecmp($a['display_name'], $b['display_name']))
            ->values()
            ->all();

        return [
            'designations' => array_values($designations),
            'shifts'       => $staffShifts,
            'staff'        => $staffList,
        ];
    }

    /**
     * Neutralize spreadsheet formula-injection payloads (`=`, `+`, `-`, `@`, `\t`, `\r`).
     */
    public function sanitizeExportCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        if (preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Build a shared export table consumed identically by `.xlsx` (`SimpleXLSXGen`) and `.csv`.
     *
     * @param  array<string, mixed>  $report
     * @return array{
     *     filename_base: string,
     *     title: string,
     *     sheet_name: string,
     *     metadata: list<list<string>>,
     *     headings: list<string>,
     *     rows: list<list<mixed>>
     * }
     */
    public function buildExportTable(array $report): array
    {
        $mode = (string) $report['mode'];
        $view = (string) $report['view'];
        $filters = $report['filters'];
        $kpi = $report['kpi'];

        $filterSummary = empty($report['filter_badges'])
            ? 'None'
            : implode(' | ', array_map(static fn (array $b): string => "{$b['label']}: {$b['value']}", $report['filter_badges']));

        if ($mode === 'daily') {
            $title = 'DAILY STAFF ATTENDANCE REPORT';
            $sheetName = 'Daily Attendance';
            $filenameBase = 'staff_attendance_daily_' . str_replace('-', '', (string) $filters['date']);
            $metadata = [
                ['MACS SCHOOL & COLLEGE'],
                ['Jalalpur, Pabna Sadar, Pabna | Phone: 01896-220299, 01896-220300'],
                ['Report Title', $title],
                ['Attendance Date', $this->sanitizeExportCell($report['period_label'])],
                ['Active Filters', $this->sanitizeExportCell($filterSummary)],
                ['Generated At', $this->sanitizeExportCell($report['generated_at'] . ' (Asia/Dhaka)')],
                [
                    'Summary KPIs',
                    "Total Staff: {$kpi['total_staff']}",
                    "Present: {$kpi['present_count']}",
                    "Late: {$kpi['late_count']}",
                    "Absent: {$kpi['absent_count']}",
                    "Pending: {$kpi['pending_count']}",
                    "Missing Out: {$kpi['missing_out_count']}",
                    "Not Punched: {$kpi['not_punched_count']}",
                ],
            ];
            $headings = [
                'SL', 'Employee ID', 'Bio ID', 'Staff Name', 'Designation', 'Department',
                'Login Account', 'Schedule (In-Out)', 'Schedule Source', 'Check-In',
                'Late Delta', 'Check-Out', 'Out Flag', 'Work Duration', 'Status', 'Remarks',
            ];
            $rows = [];
            foreach ($report['rows'] as $idx => $r) {
                $rows[] = [
                    $idx + 1,
                    $this->sanitizeExportCell($r['employee_id']),
                    $this->sanitizeExportCell($r['biometric_id']),
                    $this->sanitizeExportCell($r['display_name']),
                    $this->sanitizeExportCell($r['designation']),
                    $this->sanitizeExportCell($r['department']),
                    $r['has_login'] ? 'Active/Linked' : 'No Login',
                    $this->sanitizeExportCell($r['schedule']['display_range']),
                    $this->sanitizeExportCell($r['schedule']['source_label']),
                    $this->sanitizeExportCell($r['check_in_display']),
                    $this->sanitizeExportCell($r['late_label']),
                    $this->sanitizeExportCell($r['check_out_display']),
                    $this->sanitizeExportCell($r['missing_out'] ? 'Missing Out' : $r['early_out_label']),
                    $this->sanitizeExportCell($r['duration_display']),
                    $this->sanitizeExportCell($r['status']),
                    $this->sanitizeExportCell($r['remarks'] ?? ''),
                ];
            }
        } elseif ($view === 'summary') {
            $title = 'STAFF ATTENDANCE SUMMARY REPORT (LOGGED DAYS)';
            $sheetName = 'Staff Summary';
            $filenameBase = 'staff_attendance_summary_'
                . str_replace('-', '', (string) $filters['from_date']) . '_'
                . str_replace('-', '', (string) $filters['to_date']);
            $metadata = [
                ['MACS SCHOOL & COLLEGE'],
                ['Jalalpur, Pabna Sadar, Pabna | Phone: 01896-220299, 01896-220300'],
                ['Report Title', $title],
                ['Date Range', $this->sanitizeExportCell($report['period_label'])],
                ['Attendance Formula', '(Present + Late) / Logged Days * 100'],
                ['Active Filters', $this->sanitizeExportCell($filterSummary)],
                ['Generated At', $this->sanitizeExportCell($report['generated_at'] . ' (Asia/Dhaka)')],
                [
                    'Summary KPIs',
                    "Tracked Staff: {$kpi['tracked_staff']}",
                    "Logged Entries: {$kpi['total_logged_days']}",
                    "Present: {$kpi['present_count']}",
                    "Late: {$kpi['late_count']}",
                    "Absent: {$kpi['absent_count']}",
                    "Pending: {$kpi['pending_count']}",
                    "Missing Out: {$kpi['missing_out_count']}",
                    "Total Hours: {$kpi['total_hours_display']}",
                    "Avg Rate: {$kpi['attendance_pct']}%",
                ],
            ];
            $headings = [
                'SL', 'Employee ID', 'Bio ID', 'Staff Name', 'Designation', 'Department',
                'Login Account', 'Schedule (In-Out)', 'Schedule Source', 'Logged Days',
                'Present', 'Late', 'Absent', 'Pending', 'Missing Out', 'Total Work Hours', 'Attendance %',
            ];
            $rows = [];
            foreach ($report['summary_rows'] as $idx => $r) {
                $rows[] = [
                    $idx + 1,
                    $this->sanitizeExportCell($r['employee_id']),
                    $this->sanitizeExportCell($r['biometric_id']),
                    $this->sanitizeExportCell($r['display_name']),
                    $this->sanitizeExportCell($r['designation']),
                    $this->sanitizeExportCell($r['department']),
                    $r['has_login'] ? 'Active/Linked' : 'No Login',
                    $this->sanitizeExportCell($r['schedule']['display_range']),
                    $this->sanitizeExportCell($r['schedule']['source_label']),
                    $r['logged_days'],
                    $r['present'],
                    $r['late'],
                    $r['absent'],
                    $r['pending'],
                    $r['missing_out'],
                    $this->sanitizeExportCell($r['total_hours_display']),
                    $r['attendance_pct'] !== null ? $r['attendance_pct'] : '—',
                ];
            }
        } else {
            $title = 'STAFF ATTENDANCE CHRONOLOGICAL DETAIL REPORT';
            $sheetName = 'Detailed Logs';
            $filenameBase = 'staff_attendance_detail_'
                . str_replace('-', '', (string) $filters['from_date']) . '_'
                . str_replace('-', '', (string) $filters['to_date']);
            $metadata = [
                ['MACS SCHOOL & COLLEGE'],
                ['Jalalpur, Pabna Sadar, Pabna | Phone: 01896-220299, 01896-220300'],
                ['Report Title', $title],
                ['Date Range', $this->sanitizeExportCell($report['period_label'])],
                ['Active Filters', $this->sanitizeExportCell($filterSummary)],
                ['Generated At', $this->sanitizeExportCell($report['generated_at'] . ' (Asia/Dhaka)')],
                [
                    'Summary KPIs',
                    "Rows: {$report['detail_total']}" . ($report['detail_truncated'] ? ' (capped at ' . self::MAX_DETAIL_ROWS . ')' : ''),
                    "Present: {$kpi['present_count']}",
                    "Late: {$kpi['late_count']}",
                    "Absent: {$kpi['absent_count']}",
                    "Pending: {$kpi['pending_count']}",
                    "Missing Out: {$kpi['missing_out_count']}",
                    "Total Hours: {$kpi['total_hours_display']}",
                ],
            ];
            $headings = [
                'SL', 'Date', 'Day', 'Employee ID', 'Bio ID', 'Staff Name', 'Designation',
                'Schedule (In-Out)', 'Schedule Source', 'Check-In', 'Late Delta',
                'Check-Out', 'Out Flag', 'Work Duration', 'Status', 'Remarks',
            ];
            $rows = [];
            foreach ($report['detail_rows'] as $idx => $r) {
                $rows[] = [
                    $idx + 1,
                    $this->sanitizeExportCell($r['date']),
                    $this->sanitizeExportCell($r['day_name']),
                    $this->sanitizeExportCell($r['employee_id']),
                    $this->sanitizeExportCell($r['biometric_id']),
                    $this->sanitizeExportCell($r['display_name']),
                    $this->sanitizeExportCell($r['designation']),
                    $this->sanitizeExportCell($r['schedule']['display_range']),
                    $this->sanitizeExportCell($r['schedule']['source_label']),
                    $this->sanitizeExportCell($r['check_in_display']),
                    $this->sanitizeExportCell($r['late_label']),
                    $this->sanitizeExportCell($r['check_out_display']),
                    $this->sanitizeExportCell($r['missing_out'] ? 'Missing Out' : $r['early_out_label']),
                    $this->sanitizeExportCell($r['duration_display']),
                    $this->sanitizeExportCell($r['status']),
                    $this->sanitizeExportCell($r['remarks'] ?? ''),
                ];
            }
        }

        return [
            'filename_base' => $filenameBase,
            'title'         => $title,
            'sheet_name'    => $sheetName,
            'metadata'      => $metadata,
            'headings'      => $headings,
            'rows'          => $rows,
        ];
    }

    /**
     * Load active non-Super-Admin teachers matching search, shift, designation, and teacher_id.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Teacher>
     */
    private function loadFilteredTeachers(array $filters): Collection
    {
        $query = Teacher::excludeSuperAdmin()->with(['user', 'shift']);

        if (!empty($filters['teacher_id'])) {
            $query->where('id', (int) $filters['teacher_id']);
        }

        if (!empty($filters['designation'])) {
            $designation = mb_strtolower((string) $filters['designation'], 'UTF-8');
            $query->whereRaw('LOWER(TRIM(designation)) = ?', [$designation]);
        }

        if (!empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(static function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhere('biometric_id', 'like', "%{$search}%")
                    ->orWhere('designation', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhereHas('user', static function ($uq) use ($search): void {
                        $uq->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $shiftFilter = (string) ($filters['shift'] ?? '');
        if ($shiftFilter === 'custom') {
            $query->whereNotNull('custom_in_time')->whereNotNull('custom_out_time');
        } elseif ($shiftFilter === 'default') {
            $query->whereNull('shift_id')->where(static function ($q): void {
                $q->whereNull('custom_in_time')->orWhereNull('custom_out_time');
            });
        } elseif ($shiftFilter !== '' && ctype_digit($shiftFilter)) {
            $query->where('shift_id', (int) $shiftFilter)
                ->where(static function ($q): void {
                    $q->whereNull('custom_in_time')->orWhereNull('custom_out_time');
                });
        }

        return $query->get();
    }

    /**
     * Build one enriched attendance row for Daily or Chronological Detail views.
     *
     * @param  array<string, mixed>  $schedule
     * @return array<string, mixed>
     */
    private function buildAttendanceRow(Teacher $teacher, ?StaffAttendance $log, string $date, array $schedule): array
    {
        $dateCarbon = Carbon::parse($date, self::TIMEZONE);
        $isLogged = $log !== null;
        $status = $isLogged ? (string) ($log->status ?: 'Pending') : 'Not Punched';

        $checkInRaw = $isLogged ? $this->timingResolver->normalizeTime($log->check_in) : null;
        $checkOutRaw = $isLogged ? $this->timingResolver->normalizeTime($log->check_out) : null;

        $checkInCarbon = $checkInRaw ? Carbon::parse("{$date} {$checkInRaw}", self::TIMEZONE) : null;
        $checkOutCarbon = $checkOutRaw ? Carbon::parse("{$date} {$checkOutRaw}", self::TIMEZONE) : null;

        // Calculate late minutes past resolved schedule `in_time` using canonical strict 1-minute rule
        $lateMinutes = 0;
        $lateLabel = '';
        $schedInNorm = $this->timingResolver->normalizeTime($schedule['in_time'] ?? null);
        if ($checkInCarbon && $schedInNorm && strcasecmp($status, 'Absent') !== 0) {
            $lateEval = $this->timingResolver->evaluateCheckInStatus($checkInCarbon, $schedInNorm, $date);
            $lateMinutes = $lateEval['late_minutes'];
            $lateLabel = $lateEval['late_label'];
        }

        // Calculate early-out delta vs resolved schedule `out_time`
        $earlyOut = false;
        $earlyOutMinutes = 0;
        $schedOutNorm = $this->timingResolver->normalizeTime($schedule['out_time'] ?? null);
        if ($checkOutCarbon && $schedOutNorm) {
            $schedOutCarbon = Carbon::parse("{$date} {$schedOutNorm}", self::TIMEZONE);
            if ($checkOutCarbon->lessThan($schedOutCarbon)) {
                $earlyOut = true;
                $earlyOutMinutes = (int) $checkOutCarbon->diffInMinutes($schedOutCarbon);
            }
        }

        $missingOut = $checkInCarbon !== null && $checkOutCarbon === null;

        $durationMinutes = null;
        if ($checkInCarbon && $checkOutCarbon && $checkOutCarbon->greaterThan($checkInCarbon)) {
            $durationMinutes = (int) $checkInCarbon->diffInMinutes($checkOutCarbon);
        }

        return [
            'id'                => $log?->id,
            'teacher_id'        => (int) $teacher->id,
            'user_id'           => $teacher->user_id,
            'has_login'         => $teacher->user_id !== null,
            'display_name'      => $teacher->display_name,
            'employee_id'       => (string) ($teacher->employee_id ?? ''),
            'designation'       => (string) ($teacher->designation ?? ''),
            'department'        => (string) ($teacher->department ?? ''),
            'biometric_id'      => (string) ($teacher->biometric_id ?? ''),
            'photo'             => $teacher->photo,
            'initials'          => $this->makeInitials($teacher->display_name),
            'date'              => $date,
            'date_display'      => $dateCarbon->format('d M, Y'),
            'day_name'          => $dateCarbon->format('D'),
            'schedule'          => $schedule,
            'is_logged'         => $isLogged,
            'check_in'          => $checkInRaw,
            'check_in_display'  => $checkInCarbon ? $checkInCarbon->format('h:i A') : '—',
            'check_out'         => $checkOutRaw,
            'check_out_display' => $checkOutCarbon ? $checkOutCarbon->format('h:i A') : '—',
            'late_minutes'      => $lateMinutes,
            'late_label'        => $lateLabel,
            'early_out'         => $earlyOut,
            'early_out_minutes' => $earlyOutMinutes,
            'early_out_label'   => $earlyOut && $earlyOutMinutes > 0 ? "Early Out (-{$earlyOutMinutes}m)" : '',
            'missing_out'       => $missingOut,
            'duration_minutes'  => $durationMinutes,
            'duration_display'  => $this->formatDuration($durationMinutes),
            'status'            => $status,
            'remarks'           => $isLogged ? ($log->remarks ?: null) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowMatchesStatusFilter(array $row, string $statusFilter): bool
    {
        if ($statusFilter === '') {
            return true;
        }
        if ($statusFilter === 'logged') {
            return (bool) $row['is_logged'];
        }
        if ($statusFilter === 'Missing Out') {
            return (bool) $row['missing_out'];
        }
        if ($statusFilter === 'Not Punched') {
            return !$row['is_logged'];
        }

        return strcasecmp((string) $row['status'], $statusFilter) === 0;
    }

    private function formatDuration(?int $minutes): string
    {
        if ($minutes === null || $minutes <= 0) {
            return '—';
        }
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        if ($hours > 0 && $mins > 0) {
            return "{$hours}h {$mins}m";
        }
        if ($hours > 0) {
            return "{$hours}h 0m";
        }

        return "{$mins}m";
    }

    private function makeInitials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
            }
        }

        return $initials !== '' ? $initials : 'ST';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, Teacher>  $teachers
     * @return list<array{label: string, value: string}>
     */
    private function describeActiveFilters(array $filters, Collection $teachers): array
    {
        $badges = [];
        if (!empty($filters['search'])) {
            $badges[] = ['label' => 'Search', 'value' => (string) $filters['search']];
        }
        if (!empty($filters['status'])) {
            $statusLabel = $filters['status'] === 'logged' ? 'Logged Only' : (string) $filters['status'];
            $badges[] = ['label' => 'Status', 'value' => $statusLabel];
        }
        if (!empty($filters['shift'])) {
            $shiftVal = (string) $filters['shift'];
            if ($shiftVal === 'custom') {
                $badges[] = ['label' => 'Schedule', 'value' => 'Custom Override'];
            } elseif ($shiftVal === 'default') {
                $badges[] = ['label' => 'Schedule', 'value' => 'Default Shift'];
            } else {
                $shift = Shift::query()->find((int) $shiftVal, ['name', 'shift_name']);
                $badges[] = ['label' => 'Schedule', 'value' => (string) ($shift?->name ?: $shift?->shift_name ?: "Shift #{$shiftVal}")];
            }
        }
        if (!empty($filters['designation'])) {
            $badges[] = ['label' => 'Designation', 'value' => (string) $filters['designation']];
        }
        if (!empty($filters['teacher_id'])) {
            $teacher = $teachers->firstWhere('id', (int) $filters['teacher_id']);
            if ($teacher) {
                $badges[] = ['label' => 'Staff', 'value' => $teacher->display_name];
            }
        }

        return $badges;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatTeacherOption(?Teacher $teacher): ?array
    {
        if (!$teacher) {
            return null;
        }

        return [
            'id'           => (int) $teacher->id,
            'display_name' => $teacher->display_name,
            'employee_id'  => (string) ($teacher->employee_id ?? ''),
            'designation'  => (string) ($teacher->designation ?? ''),
            'biometric_id' => (string) ($teacher->biometric_id ?? ''),
            'has_login'    => $teacher->user_id !== null,
        ];
    }

    private function parseDateOrDefault(mixed $raw, string $fallback): string
    {
        if (!is_string($raw)) {
            return $fallback;
        }
        $trimmed = trim($raw);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return $fallback;
        }
        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $trimmed, self::TIMEZONE);
            if ($parsed && $parsed->format('Y-m-d') === $trimmed) {
                return $trimmed;
            }
        } catch (\Throwable) {
            // fall through to fallback
        }

        return $fallback;
    }
}
