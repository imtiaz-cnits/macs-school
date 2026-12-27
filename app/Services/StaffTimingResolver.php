<?php

namespace App\Services;

use App\Models\Shift;
use App\Models\Teacher;
use Carbon\Carbon;

/**
 * Single source of truth for resolving a teacher/staff member's effective check-in/out schedule.
 *
 * Precedence:
 *   1. Profile custom override (`teachers.custom_in_time` + `teachers.custom_out_time`)
 *   2. Assigned staff shift (`teachers.shift_id` -> `shifts`)
 *   3. Global default staff shift (`Shift::where('type', 'staff')->orderBy('id')->first()`)
 */
class StaffTimingResolver
{
    public const TIMEZONE = 'Asia/Dhaka';
    public const DEFAULT_GRACE_MINUTES = 30;

    public function getDefaultStaffShift(): ?Shift
    {
        return Shift::query()
            ->where('type', 'staff')
            ->orderBy('id')
            ->first();
    }

    /**
     * Resolve an effective `Shift`-compatible model instance for `ZktecoService` & `AttendanceService`.
     * Custom profile overrides return an in-memory `Shift` instance (never persisted to DB).
     */
    public function resolveEffectiveShift(Teacher $teacher, ?Shift $defaultShift = null): ?Shift
    {
        $customIn = $this->normalizeTime($teacher->custom_in_time ?? null);
        $customOut = $this->normalizeTime($teacher->custom_out_time ?? null);

        if ($customIn !== null && $customOut !== null) {
            $inCarbon = Carbon::parse("2000-01-01 {$customIn}", self::TIMEZONE);
            $outCarbon = Carbon::parse("2000-01-01 {$customOut}", self::TIMEZONE);

            $customLate = $this->normalizeTime($teacher->custom_late_time_end ?? null);
            if ($customLate !== null) {
                $lateCarbon = Carbon::parse("2000-01-01 {$customLate}", self::TIMEZONE);
            } else {
                $lateCarbon = $inCarbon->copy()->addMinutes(self::DEFAULT_GRACE_MINUTES);
            }

            if ($lateCarbon->lessThan($inCarbon)) {
                $lateCarbon = $inCarbon->copy();
            }
            if ($lateCarbon->greaterThanOrEqualTo($outCarbon)) {
                $maxLate = $outCarbon->copy()->subMinute();
                $lateCarbon = $maxLate->greaterThanOrEqualTo($inCarbon) ? $maxLate : $inCarbon->copy();
            }

            $absentCarbon = $lateCarbon->copy()->addMinute();

            $virtualShift = new Shift();
            $virtualShift->forceFill([
                'name'          => 'Custom Timing',
                'shift_name'    => 'Custom Timing',
                'type'          => 'staff',
                'in_time_start' => $inCarbon->format('H:i:s'),
                'in_time_end'   => $inCarbon->format('H:i:s'),
                'late_time_end' => $lateCarbon->format('H:i:s'),
                'absent_time'   => $absentCarbon->format('H:i:s'),
                'out_time'      => $outCarbon->format('H:i:s'),
            ]);

            return $virtualShift;
        }

        if ($teacher->relationLoaded('shift') && $teacher->shift instanceof Shift) {
            return $teacher->shift;
        }

        if ($teacher->shift_id) {
            $assigned = Shift::query()->find((int) $teacher->shift_id);
            if ($assigned instanceof Shift) {
                return $assigned;
            }
        }

        return $defaultShift ?? $this->getDefaultStaffShift();
    }

    /**
     * Resolve UI-ready timing metadata for directory rows, profile cards, and form fallback hints.
     *
     * @return array{
     *     source: string,
     *     source_label: string,
     *     in_time: ?string,
     *     out_time: ?string,
     *     late_time_end: ?string,
     *     in_display: string,
     *     out_display: string,
     *     late_display: string,
     *     display_range: string,
     *     shift_name: ?string
     * }
     */
    public function resolveSummary(Teacher $teacher, ?Shift $defaultShift = null): array
    {
        $customIn = $this->normalizeTime($teacher->custom_in_time ?? null);
        $customOut = $this->normalizeTime($teacher->custom_out_time ?? null);

        if ($customIn !== null && $customOut !== null) {
            $effective = $this->resolveEffectiveShift($teacher, $defaultShift);

            return $this->formatSummary(
                'custom',
                'Custom',
                $effective?->in_time_end,
                $effective?->out_time,
                $effective?->late_time_end,
                $teacher->shift?->name ?? $teacher->shift?->shift_name
            );
        }

        $assigned = null;
        if ($teacher->relationLoaded('shift') && $teacher->shift instanceof Shift) {
            $assigned = $teacher->shift;
        } elseif ($teacher->shift_id) {
            $assigned = Shift::query()->find((int) $teacher->shift_id);
        }

        if ($assigned instanceof Shift) {
            $shiftLabel = (string) ($assigned->name ?: $assigned->shift_name ?: 'Shift');

            return $this->formatSummary(
                'shift',
                $shiftLabel,
                $assigned->in_time_end ?: $assigned->in_time_start,
                $assigned->out_time,
                $assigned->late_time_end,
                $shiftLabel
            );
        }

        return $this->getDefaultSummary($defaultShift);
    }

    /**
     * Format the global default staff shift fallback summary.
     *
     * @return array{
     *     source: string,
     *     source_label: string,
     *     in_time: ?string,
     *     out_time: ?string,
     *     late_time_end: ?string,
     *     in_display: string,
     *     out_display: string,
     *     late_display: string,
     *     display_range: string,
     *     shift_name: ?string
     * }
     */
    public function getDefaultSummary(?Shift $defaultShift = null): array
    {
        $fallback = $defaultShift ?? $this->getDefaultStaffShift();
        if (!$fallback instanceof Shift) {
            return [
                'source'        => 'unset',
                'source_label'  => 'Not Set',
                'in_time'       => null,
                'out_time'      => null,
                'late_time_end' => null,
                'in_display'    => '--',
                'out_display'   => '--',
                'late_display'  => '--',
                'display_range' => 'Not Set',
                'shift_name'    => null,
            ];
        }

        $shiftName = (string) ($fallback->name ?: $fallback->shift_name ?: 'Default Shift');

        return $this->formatSummary(
            'default',
            'Default',
            $fallback->in_time_end ?: $fallback->in_time_start,
            $fallback->out_time,
            $fallback->late_time_end,
            $shiftName
        );
    }

    /**
     * Normalize `H:i` or `H:i:s` string into `H:i:s` (or null when empty/invalid).
     */
    public function normalizeTime(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $trimmed, $m) !== 1) {
            return null;
        }

        $hour = (int) $m[1];
        $min = (int) $m[2];
        $sec = isset($m[3]) ? (int) $m[3] : 0;

        if ($hour < 0 || $hour > 23 || $min < 0 || $min > 59 || $sec < 0 || $sec > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $hour, $min, $sec);
    }

    /**
     * @return array{
     *     source: string,
     *     source_label: string,
     *     in_time: ?string,
     *     out_time: ?string,
     *     late_time_end: ?string,
     *     in_display: string,
     *     out_display: string,
     *     late_display: string,
     *     display_range: string,
     *     shift_name: ?string
     * }
     */
    private function formatSummary(
        string $source,
        string $sourceLabel,
        ?string $inTime,
        ?string $outTime,
        ?string $lateTimeEnd,
        ?string $shiftName
    ): array {
        $normIn = $this->normalizeTime($inTime);
        $normOut = $this->normalizeTime($outTime);
        $normLate = $this->normalizeTime($lateTimeEnd);

        $inDisp = $normIn ? Carbon::parse("2000-01-01 {$normIn}", self::TIMEZONE)->format('h:i A') : '--';
        $outDisp = $normOut ? Carbon::parse("2000-01-01 {$normOut}", self::TIMEZONE)->format('h:i A') : '--';
        $lateDisp = $normLate ? Carbon::parse("2000-01-01 {$normLate}", self::TIMEZONE)->format('h:i A') : '--';

        $range = ($normIn && $normOut) ? "{$inDisp} – {$outDisp}" : ($normIn ? $inDisp : ($normOut ? $outDisp : 'Not Set'));

        return [
            'source'        => $source,
            'source_label'  => $sourceLabel,
            'in_time'       => $normIn ? substr($normIn, 0, 5) : null,
            'out_time'      => $normOut ? substr($normOut, 0, 5) : null,
            'late_time_end' => $normLate ? substr($normLate, 0, 5) : null,
            'in_display'    => $inDisp,
            'out_display'   => $outDisp,
            'late_display'  => $lateDisp,
            'display_range' => $range,
            'shift_name'    => $shiftName,
        ];
    }
}
