<?php

namespace App\Services\Students;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Single Source of Truth for resolving academic-session cohorts after student promotion.
 *
 * Strictly read-only: NEVER mutates live `students` rows in the database.
 * Projects historical `(session_year_id, class_id, section_id, roll_number, branch_id?, shift_id?)`
 * onto in-memory cloned `Student` instances with transient metadata:
 *   - `is_historical` (bool)
 *   - `historical_status` ('Promoted' | 'Graduated' | null)
 *   - `promoted_to_label` (e.g. 'Nursery · 2027' or 'Graduated')
 *   - `current_session_id`, `current_session_name`, `current_class_id`, `current_class_name`,
 *     `current_section_name`, `current_roll_number`
 */
class StudentCohortResolver
{
    /** @var bool|null */
    private static ?bool $hasHistoryBranchCol = null;

    /** @var bool|null */
    private static ?bool $hasHistoryShiftCol = null;

    /**
     * Resolve deduplicated Student models for a given academic session & optional scope filters.
     *
     * @param  list<string>  $with
     * @return Collection<int, Student>
     */
    public function forCohort(
        int $sessionYearId,
        ?int $branchId = null,
        ?int $classId = null,
        ?int $sectionId = null,
        ?int $shiftId = null,
        bool $includeInactive = true,
        array $with = ['branch', 'schoolClass', 'section', 'shift', 'sessionYear']
    ): Collection {
        $relations = array_values(array_unique(array_merge(
            ['branch', 'schoolClass', 'section', 'shift', 'sessionYear'],
            $with
        )));

        // 1. Students currently sitting in this exact cohort
        $currentQuery = Student::query()
            ->with($relations)
            ->where('session_year_id', $sessionYearId)
            ->when($branchId !== null && $branchId > 0, static fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($classId !== null && $classId > 0, static fn (Builder $q) => $q->where('class_id', $classId))
            ->when($sectionId !== null && $sectionId > 0, static fn (Builder $q) => $q->where('section_id', $sectionId))
            ->when($shiftId !== null && $shiftId > 0, static fn (Builder $q) => $q->where('shift_id', $shiftId))
            ->when(!$includeInactive, static fn (Builder $q) => $q->where('status', 'Active'));

        $currentStudents = $currentQuery->get();

        /** @var array<int, Student> $resolvedById */
        $resolvedById = [];
        foreach ($currentStudents as $student) {
            $student->setAttribute('is_historical', false);
            $student->setAttribute('historical_status', null);
            $student->setAttribute('promoted_to_label', null);
            $resolvedById[(int) $student->id] = $student;
        }

        // 2. Historical cohort rows from `student_academic_histories`
        $historyQuery = StudentAcademicHistory::query()
            ->where('session_year_id', $sessionYearId)
            ->when($classId !== null && $classId > 0, static fn (Builder $q) => $q->where('class_id', $classId))
            ->when($sectionId !== null && $sectionId > 0, static fn (Builder $q) => $q->where('section_id', $sectionId))
            ->orderByDesc('id');

        if ($branchId !== null && $branchId > 0 && $this->hasHistoryBranchColumn()) {
            $historyQuery->where(static function (Builder $q) use ($branchId): void {
                $q->where('branch_id', $branchId)
                    ->orWhere(static function (Builder $sub) use ($branchId): void {
                        $sub->whereNull('branch_id')
                            ->whereHas('student', static fn (Builder $sq) => $sq->where('branch_id', $branchId));
                    });
            });
        } elseif ($branchId !== null && $branchId > 0) {
            $historyQuery->whereHas('student', static fn (Builder $sq) => $sq->where('branch_id', $branchId));
        }

        if ($shiftId !== null && $shiftId > 0 && $this->hasHistoryShiftColumn()) {
            $historyQuery->where(static function (Builder $q) use ($shiftId): void {
                $q->where('shift_id', $shiftId)
                    ->orWhere(static function (Builder $sub) use ($shiftId): void {
                        $sub->whereNull('shift_id')
                            ->whereHas('student', static fn (Builder $sq) => $sq->where('shift_id', $shiftId));
                    });
            });
        } elseif ($shiftId !== null && $shiftId > 0) {
            $historyQuery->whereHas('student', static fn (Builder $sq) => $sq->where('shift_id', $shiftId));
        }

        $histories = $historyQuery->get();
        if ($histories->isEmpty()) {
            return $this->sortByRoll(collect(array_values($resolvedById)));
        }

        // Keep only the latest history row per student for this session and skip students already live in it
        $missingHistories = $histories
            ->filter(static fn (StudentAcademicHistory $h): bool => !isset($resolvedById[(int) $h->student_id]))
            ->unique('student_id')
            ->values();

        if ($missingHistories->isEmpty()) {
            return $this->sortByRoll(collect(array_values($resolvedById)));
        }

        $missingIds = $missingHistories->pluck('student_id')->map(static fn ($id): int => (int) $id)->all();
        $liveStudents = Student::query()
            ->with($relations)
            ->whereIn('id', $missingIds)
            ->get()
            ->keyBy(static fn (Student $s): int => (int) $s->id);

        // Preload lookup maps for zero N+1 relation wiring
        $sessionsById = SessionYear::query()->get(['id', 'session_name'])->keyBy(static fn (SessionYear $s): int => (int) $s->id)->all();
        $classesById = Classes::withoutGlobalScopes()->get(['id', 'class_name'])->keyBy(static fn (Classes $c): int => (int) $c->id)->all();
        $sectionsById = Section::query()->get(['id', 'section_name'])->keyBy(static fn (Section $s): int => (int) $s->id)->all();
        $branchesById = Branch::query()->get(['id', 'branch_name'])->keyBy(static fn (Branch $b): int => (int) $b->id)->all();
        $shiftsById = Shift::query()->get(['id', 'name', 'shift_name'])->keyBy(static fn (Shift $s): int => (int) $s->id)->all();

        foreach ($missingHistories as $history) {
            $studentId = (int) $history->student_id;
            /** @var Student|null $live */
            $live = $liveStudents->get($studentId);
            if (!$live instanceof Student) {
                continue;
            }

            // If `$includeInactive === false`, exclude plain Inactive dropouts while retaining Promoted / Graduated alumni
            if (!$includeInactive && !in_array((string) $history->status, ['Promoted', 'Graduated'], true) && (string) $live->status !== 'Active') {
                continue;
            }

            $projected = $this->applyHistoricalProjection(
                $live,
                $history,
                $sessionsById,
                $classesById,
                $sectionsById,
                $branchesById,
                $shiftsById
            );

            $resolvedById[$studentId] = $projected;
        }

        return $this->sortByRoll(collect(array_values($resolvedById)));
    }

    /**
     * Resolve deduplicated student IDs belonging to a cohort (current + historical).
     *
     * @return list<int>
     */
    public function resolveCohortIds(
        int $sessionYearId,
        ?int $branchId = null,
        ?int $classId = null,
        ?int $sectionId = null,
        ?int $shiftId = null,
        bool $includeInactive = true
    ): array {
        $currentIds = Student::query()
            ->where('session_year_id', $sessionYearId)
            ->when($branchId !== null && $branchId > 0, static fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($classId !== null && $classId > 0, static fn (Builder $q) => $q->where('class_id', $classId))
            ->when($sectionId !== null && $sectionId > 0, static fn (Builder $q) => $q->where('section_id', $sectionId))
            ->when($shiftId !== null && $shiftId > 0, static fn (Builder $q) => $q->where('shift_id', $shiftId))
            ->when(!$includeInactive, static fn (Builder $q) => $q->where('status', 'Active'))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $historyQuery = StudentAcademicHistory::query()
            ->where('session_year_id', $sessionYearId)
            ->when($classId !== null && $classId > 0, static fn (Builder $q) => $q->where('class_id', $classId))
            ->when($sectionId !== null && $sectionId > 0, static fn (Builder $q) => $q->where('section_id', $sectionId));

        if ($branchId !== null && $branchId > 0 && $this->hasHistoryBranchColumn()) {
            $historyQuery->where(static function (Builder $q) use ($branchId): void {
                $q->where('branch_id', $branchId)
                    ->orWhere(static function (Builder $sub) use ($branchId): void {
                        $sub->whereNull('branch_id')
                            ->whereHas('student', static fn (Builder $sq) => $sq->where('branch_id', $branchId));
                    });
            });
        } elseif ($branchId !== null && $branchId > 0) {
            $historyQuery->whereHas('student', static fn (Builder $sq) => $sq->where('branch_id', $branchId));
        }

        if ($shiftId !== null && $shiftId > 0 && $this->hasHistoryShiftColumn()) {
            $historyQuery->where(static function (Builder $q) use ($shiftId): void {
                $q->where('shift_id', $shiftId)
                    ->orWhere(static function (Builder $sub) use ($shiftId): void {
                        $sub->whereNull('shift_id')
                            ->whereHas('student', static fn (Builder $sq) => $sq->where('shift_id', $shiftId));
                    });
            });
        } elseif ($shiftId !== null && $shiftId > 0) {
            $historyQuery->whereHas('student', static fn (Builder $sq) => $sq->where('shift_id', $shiftId));
        }

        if (!$includeInactive) {
            $historyQuery->where(static function (Builder $q): void {
                $q->whereIn('status', ['Promoted', 'Graduated'])
                    ->orWhereHas('student', static fn (Builder $sq) => $sq->where('status', 'Active'));
            });
        }

        $historyIds = $historyQuery
            ->pluck('student_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($currentIds, $historyIds)));
    }

    /**
     * Resolve a single student's in-memory snapshot for a specific academic session.
     * Never mutates the database row.
     *
     * When `$strictMatch` is true, returns `null` if neither `student_academic_histories`
     * nor live `students` matches `($sessionYearId, $classId)`. History rows with
     * `branch_id = NULL` inherit `$student->branch_id` inside `applyHistoricalProjection()`.
     */
    public function resolveForStudentSession(
        Student $student,
        int $sessionYearId,
        ?int $classId = null,
        bool $strictMatch = false
    ): ?Student {
        $student->loadMissing(['branch', 'schoolClass', 'section', 'shift', 'sessionYear']);

        if (!$strictMatch) {
            if ((int) $student->session_year_id === $sessionYearId
                && ($classId === null || (int) $student->class_id === $classId)) {
                $copy = clone $student;
                $copy->setAttribute('is_historical', false);
                $copy->setAttribute('historical_status', null);
                $copy->setAttribute('promoted_to_label', null);

                return $copy;
            }
        }

        // Check `student_academic_histories` first for the requested session/class.
        $history = StudentAcademicHistory::query()
            ->where('student_id', $student->id)
            ->where('session_year_id', $sessionYearId)
            ->when($classId !== null && $classId > 0, static fn (Builder $q) => $q->where('class_id', $classId))
            ->orderByDesc('id')
            ->first();

        if (!$history instanceof StudentAcademicHistory) {
            if ($strictMatch) {
                if ((int) $student->session_year_id === $sessionYearId
                    && ($classId === null || (int) $student->class_id === $classId)) {
                    $copy = clone $student;
                    $copy->setAttribute('is_historical', false);
                    $copy->setAttribute('historical_status', null);
                    $copy->setAttribute('promoted_to_label', null);

                    return $copy;
                }

                return null;
            }

            $copy = clone $student;
            $copy->setAttribute('is_historical', false);
            $copy->setAttribute('historical_status', null);
            $copy->setAttribute('promoted_to_label', null);

            return $copy;
        }

        $sessionsById = SessionYear::query()
            ->whereIn('id', array_filter([(int) $history->session_year_id, (int) $student->session_year_id]))
            ->get(['id', 'session_name'])
            ->keyBy(static fn (SessionYear $s): int => (int) $s->id)
            ->all();

        $classesById = Classes::withoutGlobalScopes()
            ->whereIn('id', array_filter([(int) $history->class_id, (int) $student->class_id]))
            ->get(['id', 'class_name'])
            ->keyBy(static fn (Classes $c): int => (int) $c->id)
            ->all();

        $sectionsById = Section::query()
            ->whereIn('id', array_filter([(int) $history->section_id, (int) $student->section_id]))
            ->get(['id', 'section_name'])
            ->keyBy(static fn (Section $s): int => (int) $s->id)
            ->all();

        $branchIds = array_filter([(int) ($history->branch_id ?? 0), (int) ($student->branch_id ?? 0)]);
        $branchesById = empty($branchIds)
            ? []
            : Branch::query()->whereIn('id', $branchIds)->get(['id', 'branch_name'])->keyBy(static fn (Branch $b): int => (int) $b->id)->all();

        $shiftIds = array_filter([(int) ($history->shift_id ?? 0), (int) ($student->shift_id ?? 0)]);
        $shiftsById = empty($shiftIds)
            ? []
            : Shift::query()->whereIn('id', $shiftIds)->get(['id', 'name', 'shift_name'])->keyBy(static fn (Shift $s): int => (int) $s->id)->all();

        return $this->applyHistoricalProjection(
            $student,
            $history,
            $sessionsById,
            $classesById,
            $sectionsById,
            $branchesById,
            $shiftsById
        );
    }

    /**
     * Project historical snapshot attributes and relations onto an in-memory clone.
     *
     * @param  array<int, SessionYear>  $sessionsById
     * @param  array<int, Classes>      $classesById
     * @param  array<int, Section>      $sectionsById
     * @param  array<int, Branch>       $branchesById
     * @param  array<int, Shift>        $shiftsById
     */
    private function applyHistoricalProjection(
        Student $live,
        StudentAcademicHistory $history,
        array $sessionsById,
        array $classesById,
        array $sectionsById,
        array $branchesById,
        array $shiftsById
    ): Student {
        $projected = clone $live;

        $currSessionId = $live->session_year_id ? (int) $live->session_year_id : null;
        $currClassId = $live->class_id ? (int) $live->class_id : null;
        $currSessionName = $currSessionId && isset($sessionsById[$currSessionId])
            ? (string) $sessionsById[$currSessionId]->session_name
            : (string) ($live->sessionYear?->session_name ?? '');
        $currClassName = $currClassId && isset($classesById[$currClassId])
            ? (string) $classesById[$currClassId]->class_name
            : (string) ($live->schoolClass?->class_name ?? '');
        $currSectionName = (string) ($live->section?->section_name ?? '');

        $projected->setAttribute('current_session_id', $currSessionId);
        $projected->setAttribute('current_session_name', $currSessionName);
        $projected->setAttribute('current_class_id', $currClassId);
        $projected->setAttribute('current_class_name', $currClassName);
        $projected->setAttribute('current_section_name', $currSectionName);
        $projected->setAttribute('current_roll_number', (string) ($live->roll_number ?? ''));

        // Project historical snapshot (strictly in-memory; NEVER call save())
        $histSessionId = (int) $history->session_year_id;
        $histClassId = (int) $history->class_id;
        $histSectionId = $history->section_id ? (int) $history->section_id : null;
        $histBranchId = $this->hasHistoryBranchColumn() && !empty($history->branch_id) ? (int) $history->branch_id : null;
        $histShiftId = $this->hasHistoryShiftColumn() && !empty($history->shift_id) ? (int) $history->shift_id : null;

        $projected->setAttribute('session_year_id', $histSessionId);
        $projected->setAttribute('class_id', $histClassId);
        if ($histSectionId !== null) {
            $projected->setAttribute('section_id', $histSectionId);
        }
        if (trim((string) $history->roll_number) !== '') {
            $projected->setAttribute('roll_number', trim((string) $history->roll_number));
        }
        if ($histBranchId !== null) {
            $projected->setAttribute('branch_id', $histBranchId);
            if (isset($branchesById[$histBranchId])) {
                $projected->setRelation('branch', $branchesById[$histBranchId]);
            }
        }
        if ($histShiftId !== null) {
            $projected->setAttribute('shift_id', $histShiftId);
            if (isset($shiftsById[$histShiftId])) {
                $projected->setRelation('shift', $shiftsById[$histShiftId]);
            }
        }

        if (isset($sessionsById[$histSessionId])) {
            $projected->setRelation('sessionYear', $sessionsById[$histSessionId]);
        }
        if (isset($classesById[$histClassId])) {
            $projected->setRelation('schoolClass', $classesById[$histClassId]);
        }
        if ($histSectionId !== null && isset($sectionsById[$histSectionId])) {
            $projected->setRelation('section', $sectionsById[$histSectionId]);
        }

        $histStatus = (string) ($history->status ?: 'Promoted');
        $promotedLabel = $histStatus === 'Graduated'
            ? 'Graduated'
            : trim(($currClassName !== '' ? $currClassName : 'Next Class') . ($currSessionName !== '' ? ' · ' . $currSessionName : ''));

        $projected->setAttribute('is_historical', true);
        $projected->setAttribute('historical_status', $histStatus);
        $projected->setAttribute('promoted_to_label', $promotedLabel);

        return $projected;
    }

    /**
     * Natural ascending roll sort (`1, 2, ..., 10, 10A`), tie-broken by student_identity then ID.
     *
     * @param  Collection<int, Student>  $students
     * @return Collection<int, Student>
     */
    public function sortByRoll(Collection $students): Collection
    {
        return $students->sort(static function (Student $a, Student $b): int {
            $cmp = strnatcasecmp(trim((string) ($a->roll_number ?? '')), trim((string) ($b->roll_number ?? '')));
            if ($cmp !== 0) {
                return $cmp;
            }

            $idCmp = strcmp((string) ($a->student_identity ?? ''), (string) ($b->student_identity ?? ''));

            return $idCmp !== 0 ? $idCmp : ((int) $a->id <=> (int) $b->id);
        })->values();
    }

    private function hasHistoryBranchColumn(): bool
    {
        if (self::$hasHistoryBranchCol === null) {
            self::$hasHistoryBranchCol = Schema::hasTable('student_academic_histories')
                && Schema::hasColumn('student_academic_histories', 'branch_id');
        }

        return self::$hasHistoryBranchCol;
    }

    private function hasHistoryShiftColumn(): bool
    {
        if (self::$hasHistoryShiftCol === null) {
            self::$hasHistoryShiftCol = Schema::hasTable('student_academic_histories')
                && Schema::hasColumn('student_academic_histories', 'shift_id');
        }

        return self::$hasHistoryShiftCol;
    }

    /**
     * Reset cached column checks (useful inside PHPUnit migrations/tests).
     */
    public static function resetSchemaCache(): void
    {
        self::$hasHistoryBranchCol = null;
        self::$hasHistoryShiftCol = null;
    }
}
