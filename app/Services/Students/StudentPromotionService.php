<?php

namespace App\Services\Students;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use App\Models\StudentStatusLog;
use App\Services\FeeGenerationService;
use App\Services\Results\CombinedTabulationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StudentPromotionService
{
    public function __construct(
        private readonly CombinedTabulationService $tabulationService
    ) {
    }

    /**
     * Initial dropdown context and smart auto-defaults for `/student/promotion`.
     *
     * @return array<string, mixed>
     */
    public function getInitialContext(): array
    {
        // Note: live `branches` table has no `status` column.
        $branches = Branch::query()
            ->orderBy('id')
            ->get(['id', 'branch_name']);

        $defaultBranch = $branches->first(
            static fn (Branch $b): bool => (int) $b->id === 3
                || stripos((string) $b->branch_name, 'jalalpur') !== false
        ) ?? $branches->first();

        $sessions = SessionYear::query()
            ->orderBy('session_name')
            ->get(['id', 'session_name']);

        // Prefer the session with the most active students / marks (e.g., 2026)
        $sessionPopulations = DB::table('students')
            ->where('status', 'Active')
            ->select('session_year_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('session_year_id')
            ->pluck('cnt', 'session_year_id');

        $defaultFromSession = $sessions
            ->sortByDesc(static fn (SessionYear $s): int => (int) ($sessionPopulations[$s->id] ?? 0))
            ->first() ?? $sessions->first();

        $defaultToSession = null;
        if ($defaultFromSession instanceof SessionYear) {
            $orderedSessions = $sessions->values();
            $fromIdx = $orderedSessions->search(
                static fn (SessionYear $s): bool => (int) $s->id === (int) $defaultFromSession->id
            );
            if ($fromIdx !== false && isset($orderedSessions[$fromIdx + 1])) {
                $defaultToSession = $orderedSessions[$fromIdx + 1];
            }
        }

        // Classes global scope `custom_order` orders Play -> Nursery -> One -> ... -> Ten
        $orderedClasses = Classes::query()->get(['id', 'class_name'])->values();
        $classesPayload = [];
        $classCount = $orderedClasses->count();

        foreach ($orderedClasses as $idx => $cls) {
            $nextCls = $orderedClasses->get($idx + 1);
            $isTop = ($idx === $classCount - 1) || strtolower(trim((string) $cls->class_name)) === 'ten';

            $classesPayload[] = [
                'id'            => (int) $cls->id,
                'class_name'    => (string) $cls->class_name,
                'next_class_id' => $isTop ? null : ($nextCls instanceof Classes ? (int) $nextCls->id : null),
                'is_top_class'  => $isTop,
            ];
        }

        $shifts = Shift::query()
            ->where('type', 'student')
            ->orderBy('id')
            ->get(['id', 'name', 'shift_name'])
            ->map(static fn (Shift $sh): array => [
                'id'         => (int) $sh->id,
                'shift_name' => (string) ($sh->shift_name ?: $sh->name ?: 'Shift ' . $sh->id),
            ])
            ->values()
            ->all();

        $sections = Section::query()
            ->orderBy('id')
            ->get(['id', 'section_name']);

        $defaultSection = $sections->first(
            static fn (Section $sec): bool => stripos((string) $sec->section_name, 'section a') !== false
        ) ?? $sections->first();

        return [
            'branches'               => $branches->map(static fn (Branch $b): array => [
                'id'          => (int) $b->id,
                'branch_name' => (string) $b->branch_name,
            ])->values()->all(),
            'sessions'               => $sessions->map(static fn (SessionYear $s): array => [
                'id'           => (int) $s->id,
                'session_name' => (string) $s->session_name,
            ])->values()->all(),
            'classes'                => $classesPayload,
            'shifts'                 => $shifts,
            'sections'               => $sections->map(static fn (Section $sec): array => [
                'id'           => (int) $sec->id,
                'section_name' => (string) $sec->section_name,
            ])->values()->all(),
            'defaultBranchId'        => $defaultBranch instanceof Branch ? (int) $defaultBranch->id : null,
            'defaultFromSessionId'   => $defaultFromSession instanceof SessionYear ? (int) $defaultFromSession->id : null,
            'defaultToSessionId'     => $defaultToSession instanceof SessionYear ? (int) $defaultToSession->id : null,
            'defaultSectionId'       => $defaultSection instanceof Section ? (int) $defaultSection->id : null,
        ];
    }

    /**
     * Inspect already-occupied Active student rolls inside a target cohort.
     *
     * @param  list<int>  $excludeStudentIds
     * @return array{existing_count: int, occupied_rolls: list<int>, occupied_roll_strings: list<string>, next_free_roll: int, max_existing_roll: int}
     */
    public function getTargetOccupancy(
        int $branchId,
        int $sessionId,
        int $classId,
        ?int $sectionId = null,
        array $excludeStudentIds = [],
        bool $lockForUpdate = false
    ): array {
        $query = Student::query()
            ->where('status', 'Active')
            ->where('branch_id', $branchId)
            ->where('session_year_id', $sessionId)
            ->where('class_id', $classId)
            ->when($sectionId !== null && $sectionId > 0, static fn ($q) => $q->where('section_id', $sectionId))
            ->when(!empty($excludeStudentIds), static fn ($q) => $q->whereNotIn('id', $excludeStudentIds));

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $rawRolls = $query->pluck('roll_number');
        $existingCount = $rawRolls->count();

        $occupiedInts = [];
        $occupiedStrings = [];
        foreach ($rawRolls as $raw) {
            $trimmed = trim((string) $raw);
            if ($trimmed === '') {
                continue;
            }
            $occupiedStrings[] = $trimmed;
            if (ctype_digit($trimmed) && (int) $trimmed > 0) {
                $occupiedInts[] = (int) $trimmed;
            }
        }

        $occupiedInts = array_values(array_unique($occupiedInts));
        sort($occupiedInts, SORT_NUMERIC);
        $occupiedStrings = array_values(array_unique($occupiedStrings));
        natcasesort($occupiedStrings);
        $occupiedStrings = array_values($occupiedStrings);

        $occupiedSet = array_fill_keys($occupiedInts, true);
        $nextFreeRoll = 1;
        while (isset($occupiedSet[$nextFreeRoll])) {
            $nextFreeRoll++;
        }

        $maxExistingRoll = !empty($occupiedInts) ? (int) end($occupiedInts) : 0;

        return [
            'existing_count'        => $existingCount,
            'occupied_rolls'        => $occupiedInts,
            'occupied_roll_strings' => $occupiedStrings,
            'next_free_roll'        => $nextFreeRoll,
            'max_existing_roll'     => $maxExistingRoll,
        ];
    }

    /**
     * Build the smart, result-ranked promotion preview payload for a source cohort.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function buildPromotionPreview(array $filters): array
    {
        $branchId = (int) $filters['branch_id'];
        $sessionYearId = (int) $filters['session_year_id'];
        $classId = (int) $filters['class_id'];
        $shiftId = isset($filters['shift_id']) && $filters['shift_id'] !== '' && $filters['shift_id'] !== 'all'
            ? (int) $filters['shift_id']
            : null;
        $sectionId = isset($filters['section_id']) && $filters['section_id'] !== '' && $filters['section_id'] !== 'all'
            ? (int) $filters['section_id']
            : null;
        $requestedBasis = trim((string) ($filters['result_basis'] ?? 'auto'));
        if ($requestedBasis === '') {
            $requestedBasis = 'auto';
        }

        $branch = Branch::query()->findOrFail($branchId, ['id', 'branch_name']);
        $session = SessionYear::query()->findOrFail($sessionYearId, ['id', 'session_name']);
        $schoolClass = Classes::withoutGlobalScopes()->findOrFail($classId, ['id', 'class_name']);
        $sectionModel = $sectionId ? Section::query()->find($sectionId, ['id', 'section_name']) : null;

        // Strictly Active students in source cohort
        $activeStudents = Student::query()
            ->with(['section:id,section_name', 'shift:id,name,shift_name'])
            ->where('status', 'Active')
            ->where('branch_id', $branchId)
            ->where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->when($shiftId !== null, static fn ($q) => $q->where('shift_id', $shiftId))
            ->when($sectionId !== null, static fn ($q) => $q->where('section_id', $sectionId))
            ->get();

        // Count excluded Inactive / Graduated students for transparency
        $excludedInactiveCount = Student::query()
            ->where('status', '!=', 'Active')
            ->where('branch_id', $branchId)
            ->where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->when($shiftId !== null, static fn ($q) => $q->where('shift_id', $shiftId))
            ->when($sectionId !== null, static fn ($q) => $q->where('section_id', $sectionId))
            ->count();

        // Discover real exams & marks coverage (never trusting orphan exam_ids in marks)
        $basisDiscovery = $this->discoverResultBases(
            $branch,
            $session,
            $schoolClass,
            $activeStudents->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all()
        );

        $resolved = $this->resolveResultBasis($requestedBasis, $basisDiscovery);
        $resolvedBasisKey = $resolved['key'];
        $resolvedBasisLabel = $resolved['label'];
        $resolvedExams = $resolved['exams'];
        $completenessWarning = $resolved['warning'];

        $studentRows = [];
        $passedCount = 0;
        $failedCount = 0;
        $noMarksCount = 0;

        if ($activeStudents->isNotEmpty()) {
            if ($resolvedBasisKey === 'current_roll' || $resolvedExams->isEmpty()) {
                $sorted = $activeStudents->sort(static function (Student $a, Student $b): int {
                    return strnatcmp((string) ($a->roll_number ?? ''), (string) ($b->roll_number ?? ''));
                })->values();

                foreach ($sorted as $idx => $student) {
                    $noMarksCount++;
                    $studentRows[] = $this->formatStudentPreviewRow(
                        $student,
                        $idx + 1,
                        'No Marks',
                        null,
                        null,
                        null,
                        null,
                        true // Option 3A: in current_roll fallback mode (e.g., Ekdanto), default all Active to checked
                    );
                }
            } else {
                $tabulation = $this->tabulationService->buildTabulationData(
                    $session,
                    $branch,
                    $schoolClass,
                    $resolvedExams,
                    $sectionModel,
                    'merit'
                );

                $activeById = $activeStudents->keyBy(static fn (Student $s): int => (int) $s->id);
                $seenIds = [];

                foreach ($tabulation['studentData'] ?? [] as $row) {
                    $sid = (int) ($row->student->id ?? 0);
                    if (!$activeById->has($sid)) {
                        continue; // Respects shift filter / active cohort guard
                    }

                    $seenIds[$sid] = true;
                    /** @var Student $student */
                    $student = $activeById->get($sid);
                    $status = (string) ($row->status ?? 'No Marks');

                    if ($status === 'Pass') {
                        $passedCount++;
                    } elseif ($status === 'Fail') {
                        $failedCount++;
                    } else {
                        $noMarksCount++;
                    }

                    $hasMarks = $status !== 'No Marks';

                    $studentRows[] = $this->formatStudentPreviewRow(
                        $student,
                        $hasMarks ? (is_numeric($row->merit_rank) ? (int) $row->merit_rank : null) : null,
                        $status,
                        $hasMarks ? round((float) ($row->grand_total ?? 0), 2) : null,
                        $hasMarks ? round((float) ($row->grand_full_marks ?? 0), 2) : null,
                        $hasMarks ? number_format((float) ($row->cgpa_value ?? 0), 2, '.', '') : null,
                        $hasMarks ? (string) ($row->final_grade ?? '') : null,
                        $status === 'Pass' // Option 3A: only Passed auto-checked; Failed & No Marks unchecked by default
                    );
                }

                // Safety net: append any Active student not returned by tabulation as No Marks
                foreach ($activeStudents as $student) {
                    $sid = (int) $student->id;
                    if (isset($seenIds[$sid])) {
                        continue;
                    }
                    $noMarksCount++;
                    $studentRows[] = $this->formatStudentPreviewRow(
                        $student,
                        null,
                        'No Marks',
                        null,
                        null,
                        null,
                        null,
                        false
                    );
                }
            }
        }

        // Compute optional target occupancy if target parameters supplied
        $targetOccupancy = null;
        $toBranch = isset($filters['to_branch']) && $filters['to_branch'] !== '' ? (int) $filters['to_branch'] : null;
        $toSession = isset($filters['to_session']) && $filters['to_session'] !== '' ? (int) $filters['to_session'] : null;
        $toClass = isset($filters['to_class']) && $filters['to_class'] !== '' ? (int) $filters['to_class'] : null;
        $toSection = isset($filters['to_section']) && $filters['to_section'] !== '' ? (int) $filters['to_section'] : null;

        if ($toBranch && $toSession && $toClass) {
            $targetOccupancy = $this->getTargetOccupancy($toBranch, $toSession, $toClass, $toSection);
        }

        return [
            'status'                => 'success',
            'students'              => $studentRows,
            'data'                  => $studentRows, // backwards-compatible alias
            'counts'                => [
                'total_active'      => count($studentRows),
                'passed'            => $passedCount,
                'failed'            => $failedCount,
                'no_marks'          => $noMarksCount,
                'excluded_inactive' => $excludedInactiveCount,
            ],
            'requested_basis'       => $requestedBasis,
            'resolved_basis'        => $resolvedBasisKey,
            'resolved_basis_label'  => $resolvedBasisLabel,
            'available_bases'       => $basisDiscovery['available_bases'],
            'completeness_warning'  => $completenessWarning,
            'is_top_class'          => $this->isTopClass($schoolClass),
            'target_occupancy'      => $targetOccupancy,
        ];
    }

    /**
     * Atomically promote or graduate selected Active students with server-verified
     * academic snapshots, double-promotion guards, and zero-overwrite roll collision checks.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function executePromotion(array $data, int $actorId): array
    {
        $action = (string) ($data['action'] ?? 'promote');
        $fromBranchId = (int) $data['from_branch'];
        $fromSessionId = (int) $data['from_session'];
        $fromClassId = (int) $data['from_class'];
        $resultBasis = trim((string) ($data['result_basis'] ?? 'auto'));

        $toBranchId = $action === 'promote' ? (int) $data['to_branch'] : $fromBranchId;
        $toSessionId = $action === 'promote' ? (int) $data['to_session'] : $fromSessionId;
        $toClassId = $action === 'promote' ? (int) $data['to_class'] : $fromClassId;
        $toSectionId = $action === 'promote' ? (int) $data['to_section'] : null;
        $toShiftId = ($action === 'promote' && isset($data['to_shift']) && $data['to_shift'] !== '' && $data['to_shift'] !== null)
            ? (int) $data['to_shift']
            : null;

        /** @var list<array{student_id: int, new_roll: string|null}> $items */
        $items = [];
        foreach ($data['items'] as $rawItem) {
            $sid = (int) ($rawItem['student_id'] ?? 0);
            $newRoll = isset($rawItem['new_roll']) ? trim((string) $rawItem['new_roll']) : null;
            $items[] = [
                'student_id' => $sid,
                'new_roll'   => $newRoll === '' ? null : $newRoll,
            ];
        }

        $studentIds = array_values(array_unique(array_column($items, 'student_id')));
        if (empty($studentIds)) {
            throw ValidationException::withMessages([
                'items' => ['Please select at least one student to process.'],
            ]);
        }

        // Check in-batch duplicate new rolls before opening transaction
        if ($action === 'promote') {
            $seenRolls = [];
            $dupRolls = [];
            foreach ($items as $item) {
                if ($item['new_roll'] === null) {
                    throw ValidationException::withMessages([
                        'items' => ['Every selected student must have a valid new roll number.'],
                    ]);
                }
                $rollKey = strtolower($item['new_roll']);
                if (isset($seenRolls[$rollKey])) {
                    $dupRolls[] = $item['new_roll'];
                }
                $seenRolls[$rollKey] = true;
            }

            if (!empty($dupRolls)) {
                $dupList = implode(', ', array_unique($dupRolls));
                throw ValidationException::withMessages([
                    'items' => ["Duplicate new roll numbers detected in selection: {$dupList}."],
                ]);
            }
        }

        // Compute server-trusted academic results snapshot (never trusting client marks/grades)
        $preview = $this->buildPromotionPreview([
            'branch_id'       => $fromBranchId,
            'session_year_id' => $fromSessionId,
            'class_id'        => $fromClassId,
            'result_basis'    => $resultBasis,
        ]);

        $verifiedByStudentId = [];
        foreach ($preview['students'] as $pRow) {
            $verifiedByStudentId[(int) $pRow['id']] = $pRow;
        }

        $rollRangeLabel = null;
        $processedCount = 0;

        DB::transaction(function () use (
            $action,
            $fromBranchId,
            $fromSessionId,
            $fromClassId,
            $toBranchId,
            $toSessionId,
            $toClassId,
            $toSectionId,
            $toShiftId,
            $items,
            $studentIds,
            $verifiedByStudentId,
            $preview,
            $actorId,
            &$rollRangeLabel,
            &$processedCount
        ): void {
            // Lock all targeted students for atomic state validation
            $students = Student::query()
                ->whereIn('id', $studentIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($students->count() !== count($studentIds)) {
                throw ValidationException::withMessages([
                    'items' => ['One or more selected student records no longer exist.'],
                ]);
            }

            // Lock existing histories for (student_id, from_session, from_class) to prevent double promotion/graduation
            $existingHistoryStudentIds = StudentAcademicHistory::query()
                ->whereIn('student_id', $studentIds)
                ->where('session_year_id', $fromSessionId)
                ->where('class_id', $fromClassId)
                ->lockForUpdate()
                ->pluck('student_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            foreach ($items as $item) {
                $sid = $item['student_id'];
                /** @var Student $student */
                $student = $students->get($sid);

                if ((string) $student->status !== 'Active') {
                    throw ValidationException::withMessages([
                        'items' => ["Student {$student->student_identity} is not Active (current status: {$student->status}) and cannot be processed."],
                    ]);
                }

                if ((int) $student->branch_id !== $fromBranchId
                    || (int) $student->session_year_id !== $fromSessionId
                    || (int) $student->class_id !== $fromClassId) {
                    throw ValidationException::withMessages([
                        'items' => ["Student {$student->student_identity} no longer belongs to the selected source class/session/branch. Please refresh the list."],
                    ]);
                }

                if (in_array($sid, $existingHistoryStudentIds, true)) {
                    throw ValidationException::withMessages([
                        'items' => ["Student {$student->student_identity} already has a promotion/graduation history record for this class and session."],
                    ]);
                }

                if ($action === 'promote'
                    && $fromBranchId === $toBranchId
                    && $fromSessionId === $toSessionId
                    && $fromClassId === $toClassId
                    && (int) $student->section_id === (int) $toSectionId) {
                    throw ValidationException::withMessages([
                        'to_class' => ['Target branch, session, class, and section cannot be identical to the source cohort.'],
                    ]);
                }
            }

            // Lock target cohort and reject ANY collision with existing occupied Active rolls
            if ($action === 'promote' && $toSectionId !== null) {
                $occupancy = $this->getTargetOccupancy(
                    $toBranchId,
                    $toSessionId,
                    $toClassId,
                    $toSectionId,
                    $studentIds,
                    true
                );

                $occupiedLookup = [];
                foreach ($occupancy['occupied_roll_strings'] as $occStr) {
                    $occupiedLookup[strtolower($occStr)] = $occStr;
                }

                $collisions = [];
                foreach ($items as $item) {
                    $key = strtolower((string) $item['new_roll']);
                    if (isset($occupiedLookup[$key])) {
                        $collisions[] = (string) $item['new_roll'];
                    }
                }

                if (!empty($collisions)) {
                    $collisionList = implode(', ', array_unique($collisions));
                    throw ValidationException::withMessages([
                        'items' => ["New roll number(s) collide with existing students in the target section: {$collisionList}. Please adjust rolls or re-fetch."],
                    ]);
                }
            }

            $todayDhaka = Carbon::today('Asia/Dhaka')->toDateString();
            $assignedNumericRolls = [];

            foreach ($items as $item) {
                $sid = $item['student_id'];
                /** @var Student $student */
                $student = $students->get($sid);
                $verified = $verifiedByStudentId[$sid] ?? null;

                $totalMarksSnapshot = ($verified && $verified['total_marks'] !== null)
                    ? rtrim(rtrim(number_format((float) $verified['total_marks'], 2, '.', ''), '0'), '.')
                    : null;

                $gradeSnapshot = null;
                if ($verified && $verified['result_status'] !== 'No Marks') {
                    $gpaPart = $verified['cgpa'] ?? '0.00';
                    $gradePart = $verified['final_grade'] ?? '';
                    $gradeSnapshot = $gradePart !== '' ? "{$gpaPart} ({$gradePart})" : $gpaPart;
                }

                if ($action === 'graduate') {
                    StudentAcademicHistory::create([
                        'student_id'      => $student->id,
                        'session_year_id' => $student->session_year_id,
                        'class_id'        => $student->class_id,
                        'section_id'      => $student->section_id,
                        'branch_id'       => $student->branch_id,
                        'shift_id'        => $student->shift_id,
                        'roll_number'     => (string) $student->roll_number,
                        'total_marks'     => $totalMarksSnapshot,
                        'cgpa_or_grade'   => $gradeSnapshot,
                        'status'          => 'Graduated',
                    ]);

                    $student->update([
                        'status' => 'Graduated',
                    ]);

                    StudentStatusLog::create([
                        'student_id'             => $student->id,
                        'user_id'                => $actorId > 0 ? $actorId : null,
                        'previous_status'        => 'Active',
                        'new_status'             => 'Graduated',
                        'action_type'            => 'graduation',
                        'effective_date'         => $todayDhaka,
                        'reason'                 => 'Graduated / Passed Out via Student Promotion (' . ($preview['resolved_basis_label'] ?? 'Result Basis') . ')',
                        'reconciled_amount'      => 0,
                    ]);
                } else {
                    $newRoll = (string) $item['new_roll'];
                    if (ctype_digit($newRoll)) {
                        $assignedNumericRolls[] = (int) $newRoll;
                    }

                    StudentAcademicHistory::create([
                        'student_id'      => $student->id,
                        'session_year_id' => $student->session_year_id,
                        'class_id'        => $student->class_id,
                        'section_id'      => $student->section_id,
                        'branch_id'       => $student->branch_id,
                        'shift_id'        => $student->shift_id,
                        'roll_number'     => (string) $student->roll_number,
                        'total_marks'     => $totalMarksSnapshot,
                        'cgpa_or_grade'   => $gradeSnapshot,
                        'status'          => 'Promoted',
                    ]);

                    $student->update([
                        'branch_id'       => $toBranchId,
                        'session_year_id' => $toSessionId,
                        'class_id'        => $toClassId,
                        'section_id'      => $toSectionId,
                        'shift_id'        => $toShiftId ?? $student->shift_id,
                        'roll_number'     => $newRoll,
                    ]);
                }

                $processedCount++;
            }

            if (!empty($assignedNumericRolls)) {
                sort($assignedNumericRolls, SORT_NUMERIC);
                $rollRangeLabel = reset($assignedNumericRolls) . ' → ' . end($assignedNumericRolls);
            }
        });

        // Post-commit fee session readiness hook (strictly for promotions, never graduations).
        // Issue active Promoted / Session Fee packages FIRST so FeeGenerationService suppresses included Jan tuition automatically.
        $sessionPackagesIssued = 0;
        if ($action === 'promote') {
            $promotedStudentIds = array_values(array_filter(array_map('intval', $studentIds), static fn (int $id): bool => $id > 0));

            if (!empty($promotedStudentIds)) {
                try {
                    $structureSvc = app(\App\Services\AdmissionFeeStructureService::class);
                    $invoiceSvc = app(\App\Services\AdmissionInvoiceService::class);
                    $hasPromotedStructure = $structureSvc->resolveActiveStructure(
                        $toBranchId,
                        $toClassId,
                        $toSessionId,
                        lockForUpdate: false,
                        structureType: \App\Models\AdmissionFeeStructure::TYPE_PROMOTED
                    );

                    if ($hasPromotedStructure) {
                        $promotedStudents = Student::whereIn('id', $promotedStudentIds)->orderBy('id')->get();
                        foreach ($promotedStudents as $promotedStu) {
                            try {
                                $res = $invoiceSvc->generateForStudent($promotedStu, [
                                    'structure_type' => \App\Models\AdmissionFeeStructure::TYPE_PROMOTED,
                                ], $actorId);
                                if (!empty($res['created'])) {
                                    $sessionPackagesIssued++;
                                }
                            } catch (\Throwable $studentFeeErr) {
                                Log::info('Skipped promoted session fee package for student ID ' . $promotedStu->id . ': ' . $studentFeeErr->getMessage());
                            }
                        }
                    }
                } catch (\Throwable $pkgErr) {
                    Log::warning('Promoted session fee package hook failed: ' . $pkgErr->getMessage());
                }
            }

            try {
                app(FeeGenerationService::class)->evaluateAndGenerateForSession($toSessionId, $actorId);
            } catch (\Throwable $e) {
                Log::warning('Fee generation evaluation after student promotion failed: ' . $e->getMessage());
            }
        }

        $message = $action === 'graduate'
            ? "{$processedCount} student(s) marked as Graduated / Passed Out successfully."
            : "{$processedCount} student(s) promoted successfully"
                . ($rollRangeLabel ? " (assigned rolls {$rollRangeLabel})" : '')
                . ($sessionPackagesIssued > 0 ? " and {$sessionPackagesIssued} Session Fee package(s) generated" : '')
                . '.';

        return [
            'status'          => 'success',
            'action'          => $action,
            'processed_count' => $processedCount,
            'roll_range'      => $rollRangeLabel,
            'message'         => $message,
        ];
    }

    /**
     * Discover real exams in `session_year_id` (ignoring orphan marks.exam_id rows)
     * and compute completeness against `exam_schedules`.
     *
     * @param  list<int>  $activeStudentIds
     * @return array<string, mixed>
     */
    private function discoverResultBases(
        Branch $branch,
        SessionYear $session,
        Classes $schoolClass,
        array $activeStudentIds
    ): array {
        $exams = Exam::query()
            ->where('session_year_id', $session->id)
            ->orderBy('id')
            ->get();

        $orderedExams = $this->tabulationService->orderExamsChronologically($exams);

        $availableBases = [];
        $examStats = [];
        $maxSubjectsAcrossExams = 0;

        if (!empty($activeStudentIds) && $orderedExams->isNotEmpty()) {
            $markAggs = Mark::query()
                ->where('branch_id', $branch->id)
                ->where('session_year_id', $session->id)
                ->where('class_id', $schoolClass->id)
                ->whereIn('exam_id', $orderedExams->pluck('id')->all())
                ->whereIn('student_id', $activeStudentIds)
                ->whereHas('subject')
                ->select(
                    'exam_id',
                    DB::raw('COUNT(DISTINCT student_id) as students_marked'),
                    DB::raw('COUNT(DISTINCT subject_id) as subjects_marked')
                )
                ->groupBy('exam_id')
                ->get()
                ->keyBy('exam_id');

            foreach ($markAggs as $agg) {
                $maxSubjectsAcrossExams = max($maxSubjectsAcrossExams, (int) $agg->subjects_marked);
            }

            $allClassSchedules = ExamSchedule::query()
                ->where('class_id', $schoolClass->id)
                ->whereHas('subject')
                ->get(['branch_id', 'exam_id', 'subject_id']);

            $branchSchedules = $allClassSchedules->filter(
                static fn (ExamSchedule $s): bool => (int) $s->branch_id === (int) $branch->id
            );
            $effectiveSchedules = $branchSchedules->isNotEmpty() ? $branchSchedules : $allClassSchedules;

            foreach ($orderedExams as $exam) {
                $agg = $markAggs->get($exam->id);
                $studentsMarked = $agg ? (int) $agg->students_marked : 0;
                $subjectsMarked = $agg ? (int) $agg->subjects_marked : 0;

                if ($studentsMarked === 0 || $subjectsMarked === 0) {
                    continue;
                }

                $scheduledSubjectCount = $effectiveSchedules
                    ->filter(static fn (ExamSchedule $s): bool => $s->exam_id === null || (int) $s->exam_id === (int) $exam->id)
                    ->pluck('subject_id')
                    ->unique()
                    ->count();

                $expectedSubjects = max($scheduledSubjectCount, $maxSubjectsAcrossExams);
                $isAnnual = $this->isAnnualOrFinalExam($exam);
                $isIncomplete = $expectedSubjects > 0 && $subjectsMarked < $expectedSubjects;

                $examStats[(int) $exam->id] = [
                    'exam'              => $exam,
                    'students_marked'   => $studentsMarked,
                    'subjects_marked'   => $subjectsMarked,
                    'expected_subjects' => $expectedSubjects,
                    'is_annual'         => $isAnnual,
                    'is_incomplete'     => $isIncomplete,
                ];
            }
        }

        $markedExamsOrdered = collect($examStats)->pluck('exam')->values();
        $annualEntry = collect($examStats)->first(static fn (array $e): bool => $e['is_annual']);
        $preAnnualExams = collect($examStats)
            ->filter(static fn (array $e): bool => !$e['is_annual'])
            ->pluck('exam')
            ->values();

        if ($annualEntry !== null && $markedExamsOrdered->count() >= 2) {
            $termLabel = 'Combined ' . $markedExamsOrdered->count() . '-Terms (' . $markedExamsOrdered->pluck('name')->implode(' + ') . ')';
            $availableBases[] = [
                'key'           => 'combined',
                'label'         => 'Combined ' . $markedExamsOrdered->count() . '-Terms (Consolidated Annual)',
                'detail'        => $termLabel,
                'is_incomplete' => (bool) $annualEntry['is_incomplete'],
                'warning'       => $annualEntry['is_incomplete']
                    ? "{$annualEntry['exam']->name} has marks for only {$annualEntry['subjects_marked']}/{$annualEntry['expected_subjects']} subjects in {$schoolClass->class_name}."
                    : null,
            ];
        }

        if ($preAnnualExams->count() >= 2 && $annualEntry !== null) {
            $preAnnualIncomplete = collect($examStats)
                ->filter(static fn (array $e): bool => !$e['is_annual'] && $e['is_incomplete'])
                ->isNotEmpty();

            $availableBases[] = [
                'key'           => 'combined_t1_t2',
                'label'         => 'Combined ' . $preAnnualExams->count() . ' Pre-Annual Terms (' . $preAnnualExams->pluck('name')->implode(' + ') . ')',
                'detail'        => $preAnnualExams->pluck('name')->implode(' + '),
                'is_incomplete' => $preAnnualIncomplete,
                'warning'       => null,
            ];
        }

        foreach (array_reverse($examStats, true) as $exId => $stat) {
            /** @var Exam $exModel */
            $exModel = $stat['exam'];
            $availableBases[] = [
                'key'           => 'exam:' . $exId,
                'label'         => $exModel->name . ($stat['is_incomplete'] ? " ({$stat['subjects_marked']}/{$stat['expected_subjects']} subj)" : ''),
                'detail'        => "{$stat['students_marked']} student(s), {$stat['subjects_marked']} subject(s)",
                'is_incomplete' => $stat['is_incomplete'],
                'warning'       => $stat['is_incomplete']
                    ? "{$exModel->name} has marks for only {$stat['subjects_marked']}/{$stat['expected_subjects']} subjects in {$schoolClass->class_name}."
                    : null,
            ];
        }

        $availableBases[] = [
            'key'           => 'current_roll',
            'label'         => 'Current Roll Order (No Marks Ranking)',
            'detail'        => 'Ranks by existing roll number ascending',
            'is_incomplete' => false,
            'warning'       => null,
        ];

        return [
            'available_bases' => $availableBases,
            'exam_stats'      => $examStats,
            'marked_exams'    => $markedExamsOrdered,
            'annual_entry'    => $annualEntry,
            'pre_annual'      => $preAnnualExams,
            'class_name'      => (string) $schoolClass->class_name,
        ];
    }

    /**
     * Resolve requested basis key (`auto` or explicit) into concrete Exam collection + warning.
     *
     * @param  array<string, mixed>  $discovery
     * @return array{key: string, label: string, exams: EloquentCollection<int, Exam>, warning: string|null}
     */
    private function resolveResultBasis(string $requested, array $discovery): array
    {
        /** @var array<int, array<string, mixed>> $examStats */
        $examStats = $discovery['exam_stats'];
        /** @var \Illuminate\Support\Collection<int, Exam> $markedExams */
        $markedExams = $discovery['marked_exams'];
        $annualEntry = $discovery['annual_entry'];
        /** @var \Illuminate\Support\Collection<int, Exam> $preAnnual */
        $preAnnual = $discovery['pre_annual'];
        $className = (string) $discovery['class_name'];

        $emptyExams = new EloquentCollection();

        if ($requested === 'current_roll' || empty($examStats)) {
            return [
                'key'     => 'current_roll',
                'label'   => 'Current Roll Order',
                'exams'   => $emptyExams,
                'warning' => null,
            ];
        }

        if ($requested === 'combined' && $annualEntry !== null && $markedExams->count() >= 2) {
            $warning = $annualEntry['is_incomplete']
                ? "{$annualEntry['exam']->name} is incomplete ({$annualEntry['subjects_marked']}/{$annualEntry['expected_subjects']} subjects entered in Class {$className}). Review failed statuses carefully before promoting."
                : null;

            return [
                'key'     => 'combined',
                'label'   => 'Combined ' . $markedExams->count() . '-Terms',
                'exams'   => new EloquentCollection($markedExams->all()),
                'warning' => $warning,
            ];
        }

        if ($requested === 'combined_t1_t2' && $preAnnual->count() >= 2) {
            return [
                'key'     => 'combined_t1_t2',
                'label'   => 'Combined ' . $preAnnual->count() . ' Pre-Annual Terms',
                'exams'   => new EloquentCollection($preAnnual->all()),
                'warning' => null,
            ];
        }

        if (str_starts_with($requested, 'exam:')) {
            $exId = (int) substr($requested, 5);
            if (isset($examStats[$exId])) {
                $stat = $examStats[$exId];
                $warning = $stat['is_incomplete']
                    ? "{$stat['exam']->name} is incomplete ({$stat['subjects_marked']}/{$stat['expected_subjects']} subjects entered in Class {$className})."
                    : null;

                return [
                    'key'     => 'exam:' . $exId,
                    'label'   => (string) $stat['exam']->name,
                    'exams'   => new EloquentCollection([$stat['exam']]),
                    'warning' => $warning,
                ];
            }
        }

        // Smart `auto` selection (Option 1A)
        if ($annualEntry !== null && $markedExams->count() >= 2 && !$annualEntry['is_incomplete']) {
            return [
                'key'     => 'combined',
                'label'   => 'Combined ' . $markedExams->count() . '-Terms',
                'exams'   => new EloquentCollection($markedExams->all()),
                'warning' => null,
            ];
        }

        if ($annualEntry !== null && $annualEntry['is_incomplete']) {
            $warning = "{$annualEntry['exam']->name} has marks for only {$annualEntry['subjects_marked']}/{$annualEntry['expected_subjects']} subjects in Class {$className}. ";

            if ($preAnnual->count() >= 2) {
                return [
                    'key'     => 'combined_t1_t2',
                    'label'   => 'Combined ' . $preAnnual->count() . ' Pre-Annual Terms',
                    'exams'   => new EloquentCollection($preAnnual->all()),
                    'warning' => $warning . 'Auto-selected completed pre-annual terms (you can switch to Combined 3-Terms or any exam anytime).',
                ];
            }

            $latestComplete = collect($examStats)
                ->reverse()
                ->first(static fn (array $e): bool => !$e['is_incomplete']);

            if ($latestComplete !== null) {
                return [
                    'key'     => 'exam:' . $latestComplete['exam']->id,
                    'label'   => (string) $latestComplete['exam']->name,
                    'exams'   => new EloquentCollection([$latestComplete['exam']]),
                    'warning' => $warning . "Auto-selected {$latestComplete['exam']->name} instead.",
                ];
            }

            return [
                'key'     => 'combined',
                'label'   => 'Combined ' . $markedExams->count() . '-Terms',
                'exams'   => new EloquentCollection($markedExams->all()),
                'warning' => $warning . 'No complete fallback exam found.',
            ];
        }

        // Latest marked exam (e.g., Class Ten -> 2nd Term Exam 2026)
        $latestStat = end($examStats);
        if (is_array($latestStat)) {
            $warning = $latestStat['is_incomplete']
                ? "{$latestStat['exam']->name} is incomplete ({$latestStat['subjects_marked']}/{$latestStat['expected_subjects']} subjects entered in Class {$className})."
                : null;

            return [
                'key'     => 'exam:' . $latestStat['exam']->id,
                'label'   => (string) $latestStat['exam']->name,
                'exams'   => new EloquentCollection([$latestStat['exam']]),
                'warning' => $warning,
            ];
        }

        return [
            'key'     => 'current_roll',
            'label'   => 'Current Roll Order',
            'exams'   => $emptyExams,
            'warning' => null,
        ];
    }

    /**
     * Format a single student row for the promotion preview JSON response.
     *
     * @return array<string, mixed>
     */
    private function formatStudentPreviewRow(
        Student $student,
        ?int $meritRank,
        string $resultStatus,
        ?float $totalMarks,
        ?float $fullMarks,
        ?string $cgpa,
        ?string $finalGrade,
        bool $defaultSelected
    ): array {
        return [
            'id'                   => (int) $student->id,
            'student_identity'     => (string) ($student->student_identity ?? ''),
            'student_name'         => (string) ($student->student_name ?? 'Unknown'),
            'current_roll'         => (string) ($student->roll_number ?? ''),
            'current_section_id'   => $student->section_id ? (int) $student->section_id : null,
            'current_section_name' => (string) ($student->section?->section_name ?? ''),
            'current_shift_id'     => $student->shift_id ? (int) $student->shift_id : null,
            'photo'                => $student->photo,
            'merit_rank'           => $meritRank,
            'total_marks'          => $totalMarks,
            'full_marks'           => $fullMarks,
            'cgpa'                 => $cgpa,
            'final_grade'          => $finalGrade,
            'result_status'        => $resultStatus,
            'default_selected'     => $defaultSelected,
        ];
    }

    private function isAnnualOrFinalExam(Exam $exam): bool
    {
        return (bool) preg_match('/\b(annual|final|year[- ]?end)\b/i', (string) $exam->name);
    }

    private function isTopClass(Classes $schoolClass): bool
    {
        $orderedClasses = Classes::query()->get(['id', 'class_name'])->values();
        $last = $orderedClasses->last();

        return strtolower(trim((string) $schoolClass->class_name)) === 'ten'
            || ($last instanceof Classes && (int) $last->id === (int) $schoolClass->id);
    }
}
