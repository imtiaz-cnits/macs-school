<?php

namespace App\Services\Website;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Student;
use App\Models\User;
use App\Models\Website\WebPublishedResult;
use App\Services\ActivityLogger;
use App\Services\Students\StudentCohortResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Isolated Exam Result Publishing & Readiness Calculator Service.
 *
 * Strictly read-only against core ERP tables (`branches`, `exams`, `classes`, `students`, `marks`, `exam_schedules`).
 * Persists publication state exclusively inside `web_published_results` keyed by `(branch_id, exam_id, class_id)`
 * with explicit `result_mode` (`single` | `combined`), and writes immutable operational audit entries under `module = 'Website'`.
 */
class WebResultPublishService
{
    public const READINESS_READY      = 'ready';
    public const READINESS_INCOMPLETE = 'incomplete';
    public const READINESS_NO_MARKS   = 'no_marks';

    public const READY_STUDENT_COVERAGE_THRESHOLD = 80.0;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    /**
     * Resolve the default active branch (Jalalpur Branch id=3 / name match / first branch).
     */
    public function resolveDefaultBranch(?Exam $exam = null): ?Branch
    {
        if ($exam !== null && $exam->branch_id !== null) {
            $examBranch = Branch::query()->find((int) $exam->branch_id);
            if ($examBranch instanceof Branch) {
                return $examBranch;
            }
        }

        $jalalpur = Branch::query()->where('id', 3)->first()
            ?? Branch::query()->whereRaw('LOWER(branch_name) LIKE ?', ['%jalalpur%'])->orderBy('id')->first();

        if ($jalalpur instanceof Branch) {
            return $jalalpur;
        }

        return Branch::query()
            ->orderBy('id')
            ->first();
    }

    /**
     * Build the full Play -> Ten readiness and publication matrix for a single (Exam, Branch) pair.
     *
     * Uses grouped aggregate queries (zero N+1 queries).
     *
     * @return array{
     *     branch: array{id: int|null, name: string},
     *     defaultResultMode: string,
     *     hasBranchSchedules: bool,
     *     summary: array{
     *         totalClasses: int,
     *         publishedCount: int,
     *         readyCount: int,
     *         readyUnpublishedCount: int,
     *         incompleteCount: int,
     *         noMarksCount: int
     *     },
     *     readyUnpublishedClasses: list<array{classId: int, className: string, studentsWithMarksCount: int, activeStudentsCount: int, subjectsWithMarksCount: int, scheduledSubjectsCount: int}>,
     *     rows: list<array<string, mixed>>
     * }
     */
    public function getExamMatrix(Exam $exam, ?Branch $branch = null): array
    {
        $resolvedBranch = $branch ?? $this->resolveDefaultBranch($exam);
        $branchId = $resolvedBranch?->id !== null ? (int) $resolvedBranch->id : null;
        $branchName = $resolvedBranch ? trim((string) $resolvedBranch->branch_name) : 'All Branches';
        $defaultResultMode = WebPublishedResult::defaultResultModeForExam($exam->name);

        $classes = Classes::query()->get(['id', 'class_name']);

        // 1. Eligible student counts per class strictly inside the selected (branch, exam session) — Active + Promoted/Graduated history
        $examSessionId = $exam->session_year_id ? (int) $exam->session_year_id : null;
        $cohortResolver = app(StudentCohortResolver::class);
        $activeStudentsByClass = collect();
        if ($examSessionId !== null && $examSessionId > 0) {
            foreach ($classes as $cls) {
                $clsId = (int) $cls->id;
                $activeStudentsByClass->put(
                    $clsId,
                    count($cohortResolver->resolveCohortIds($examSessionId, $branchId, $clsId, null, null, false))
                );
            }
        } else {
            $activeStudentsByClass = Student::query()
                ->where('status', 'Active')
                ->when($branchId !== null, static function ($query) use ($branchId): void {
                    $query->where('branch_id', $branchId);
                })
                ->selectRaw('class_id, COUNT(*) as cnt')
                ->groupBy('class_id')
                ->pluck('cnt', 'class_id');
        }

        // 2. Marks aggregates per class strictly inside the selected branch for this exam
        $marksByClass = Mark::query()
            ->where('exam_id', $exam->id)
            ->when($branchId !== null, static function ($query) use ($branchId): void {
                $query->where('branch_id', $branchId);
            })
            ->selectRaw(
                'class_id, COUNT(*) as total_mark_rows, COUNT(DISTINCT student_id) as students_with_marks, COUNT(DISTINCT subject_id) as subjects_with_marks, SUM(CASE WHEN is_absent = 1 OR COALESCE(total_mark, 0) <= 0 THEN 1 ELSE 0 END) as zero_or_absent_count'
            )
            ->groupBy('class_id')
            ->get()
            ->keyBy('class_id');

        // 3. Scheduled distinct subjects per class (branch-specific OR shared branch_id IS NULL)
        $schedulesByClass = ExamSchedule::query()
            ->where(static function ($query) use ($exam): void {
                $query->where('exam_id', $exam->id)
                    ->orWhereNull('exam_id');
            })
            ->when($branchId !== null, static function ($query) use ($branchId): void {
                $query->where(static function ($branchQuery) use ($branchId): void {
                    $branchQuery->where('branch_id', $branchId)
                        ->orWhereNull('branch_id');
                });
            })
            ->selectRaw('class_id, COUNT(DISTINCT subject_id) as scheduled_subjects')
            ->groupBy('class_id')
            ->pluck('scheduled_subjects', 'class_id');

        $hasBranchSchedules = $schedulesByClass->isNotEmpty();

        // 4. Current publication records for this (branch, exam)
        $publicationsByClass = WebPublishedResult::query()
            ->where('exam_id', $exam->id)
            ->when($branchId !== null, static function ($query) use ($branchId): void {
                $query->where('branch_id', $branchId);
            })
            ->with(['publisher:id,name', 'unpublisher:id,name'])
            ->get()
            ->keyBy('class_id');

        $rows = [];
        $readyUnpublishedClasses = [];
        $publishedCount = 0;
        $readyCount = 0;
        $readyUnpublishedCount = 0;
        $incompleteCount = 0;
        $noMarksCount = 0;

        foreach ($classes as $schoolClass) {
            $classId = (int) $schoolClass->id;
            $markStats = $marksByClass->get($classId);
            $pub = $publicationsByClass->get($classId);

            $activeStudentsCount = (int) ($activeStudentsByClass->get($classId) ?? 0);
            $studentsWithMarksCount = (int) ($markStats->students_with_marks ?? 0);
            $scheduledSubjectsCount = (int) ($schedulesByClass->get($classId) ?? 0);
            $subjectsWithMarksCount = (int) ($markStats->subjects_with_marks ?? 0);
            $totalMarkRows = (int) ($markStats->total_mark_rows ?? 0);
            $zeroOrAbsentCount = (int) ($markStats->zero_or_absent_count ?? 0);

            $studentCoveragePercent = $activeStudentsCount > 0
                ? round(min(100.0, ($studentsWithMarksCount / $activeStudentsCount) * 100.0), 1)
                : ($studentsWithMarksCount > 0 ? 100.0 : 0.0);

            $subjectCoveragePercent = $scheduledSubjectsCount > 0
                ? round(min(100.0, ($subjectsWithMarksCount / $scheduledSubjectsCount) * 100.0), 1)
                : ($subjectsWithMarksCount > 0 ? 100.0 : 0.0);

            $readinessStatus = $this->classifyReadiness(
                $totalMarkRows,
                $studentsWithMarksCount,
                $activeStudentsCount,
                $studentCoveragePercent,
                $subjectsWithMarksCount,
                $scheduledSubjectsCount
            );

            $isPublished = (bool) ($pub?->is_published ?? false);
            $rowResultMode = $this->normalizeResultMode($pub?->result_mode, $defaultResultMode);

            if ($isPublished) {
                $publishedCount++;
            }

            if ($readinessStatus === self::READINESS_READY) {
                $readyCount++;
                if (!$isPublished) {
                    $readyUnpublishedCount++;
                    $readyUnpublishedClasses[] = [
                        'classId'                => $classId,
                        'className'              => trim((string) $schoolClass->class_name),
                        'studentsWithMarksCount' => $studentsWithMarksCount,
                        'activeStudentsCount'    => $activeStudentsCount,
                        'subjectsWithMarksCount' => $subjectsWithMarksCount,
                        'scheduledSubjectsCount' => $scheduledSubjectsCount,
                    ];
                }
            } elseif ($readinessStatus === self::READINESS_INCOMPLETE) {
                $incompleteCount++;
            } else {
                $noMarksCount++;
            }

            $rows[] = [
                'branchId'               => $branchId,
                'branchName'             => $branchName,
                'classId'                => $classId,
                'className'              => trim((string) $schoolClass->class_name),
                'activeStudentsCount'    => $activeStudentsCount,
                'studentsWithMarksCount' => $studentsWithMarksCount,
                'scheduledSubjectsCount' => $scheduledSubjectsCount,
                'subjectsWithMarksCount' => $subjectsWithMarksCount,
                'totalMarkRows'          => $totalMarkRows,
                'zeroOrAbsentCount'      => $zeroOrAbsentCount,
                'studentCoveragePercent' => $studentCoveragePercent,
                'subjectCoveragePercent' => $subjectCoveragePercent,
                'readinessStatus'        => $readinessStatus,
                'isPublished'            => $isPublished,
                'resultMode'             => $rowResultMode,
                'defaultResultMode'      => $defaultResultMode,
                'publishedAt'            => $pub?->published_at,
                'publishedAtFormatted'   => $pub?->published_at?->timezone(config('app.timezone', 'Asia/Dhaka'))->format('d M Y, h:i A'),
                'publishedByName'        => $pub?->publisher?->name,
                'unpublishedAt'          => $pub?->unpublished_at,
                'unpublishedAtFormatted' => $pub?->unpublished_at?->timezone(config('app.timezone', 'Asia/Dhaka'))->format('d M Y, h:i A'),
                'unpublishedByName'      => $pub?->unpublisher?->name,
                'publishNote'            => $pub?->publish_note,
            ];
        }

        return [
            'branch' => [
                'id'   => $branchId,
                'name' => $branchName,
            ],
            'defaultResultMode'  => $defaultResultMode,
            'hasBranchSchedules' => $hasBranchSchedules,
            'summary'            => [
                'totalClasses'          => count($rows),
                'publishedCount'        => $publishedCount,
                'readyCount'            => $readyCount,
                'readyUnpublishedCount' => $readyUnpublishedCount,
                'incompleteCount'       => $incompleteCount,
                'noMarksCount'          => $noMarksCount,
            ],
            'readyUnpublishedClasses' => $readyUnpublishedClasses,
            'rows'                    => $rows,
        ];
    }

    /**
     * Publish a single `(branch_id, exam_id, class_id)` with server-side readiness enforcement
     * and explicit `result_mode` (`single` | `combined`).
     *
     * @throws ValidationException
     */
    public function publishClass(
        Exam $exam,
        Classes $class,
        User $actor,
        ?string $note = null,
        bool $confirmIncomplete = false,
        ?Branch $branch = null,
        ?string $resultMode = null
    ): WebPublishedResult {
        $resolvedBranch = $branch ?? $this->resolveDefaultBranch($exam);
        if (!$resolvedBranch instanceof Branch) {
            throw ValidationException::withMessages([
                'branch_id' => 'A valid branch is required to publish exam results.',
            ]);
        }

        $branchId = (int) $resolvedBranch->id;
        $branchName = trim((string) $resolvedBranch->branch_name);
        $metrics = $this->getSingleClassMetrics($exam, $class, $resolvedBranch);
        $className = trim((string) $class->class_name);
        $examName = trim((string) $exam->name);
        $effectiveMode = $this->normalizeResultMode(
            $resultMode,
            WebPublishedResult::defaultResultModeForExam($examName)
        );

        if ($metrics['readinessStatus'] === self::READINESS_NO_MARKS) {
            throw ValidationException::withMessages([
                'class_id' => "Cannot publish \"{$examName}\" for Class {$className} ({$branchName}) because 0 marks have been entered.",
            ]);
        }

        if ($metrics['readinessStatus'] === self::READINESS_INCOMPLETE && !$confirmIncomplete) {
            throw ValidationException::withMessages([
                'confirm_incomplete' => "Marks for \"{$examName}\" (Class {$className}, {$branchName}) are incomplete ({$metrics['studentsWithMarksCount']}/{$metrics['activeStudentsCount']} students, {$metrics['subjectsWithMarksCount']}/{$metrics['scheduledSubjectsCount']} subjects). Explicit confirmation is required to publish incomplete results.",
            ]);
        }

        $cleanNote = $this->normalizeNote($note);

        return DB::transaction(function () use ($resolvedBranch, $branchId, $branchName, $exam, $class, $actor, $cleanNote, $confirmIncomplete, $metrics, $examName, $className, $effectiveMode): WebPublishedResult {
            $existing = WebPublishedResult::query()
                ->where('branch_id', $branchId)
                ->where('exam_id', $exam->id)
                ->where('class_id', $class->id)
                ->first();

            $wasPublished = (bool) ($existing?->is_published ?? false);
            $previousMode = $existing?->result_mode;

            $record = WebPublishedResult::updateOrCreate(
                [
                    'branch_id' => $branchId,
                    'exam_id'   => $exam->id,
                    'class_id'  => $class->id,
                ],
                [
                    'result_mode'    => $effectiveMode,
                    'is_published'   => true,
                    'published_at'   => now(),
                    'published_by'   => $actor->getKey(),
                    'unpublished_at' => null,
                    'unpublished_by' => null,
                    'publish_note'   => $cleanNote,
                ]
            );

            $record->setRelation('branch', $resolvedBranch);
            $record->setRelation('exam', $exam);
            $record->setRelation('schoolClass', $class);

            $modeLabel = $effectiveMode === WebPublishedResult::MODE_COMBINED ? 'Combined 3-Terms' : 'Single Term';
            $description = "Published {$modeLabel} results for {$branchName} · {$examName} — Class {$className}";
            if ($metrics['readinessStatus'] === self::READINESS_INCOMPLETE) {
                $description .= ' (explicitly confirmed incomplete)';
            }

            $this->activityLogger->logAction(
                'website.results.published',
                'Website',
                $description,
                $record,
                [
                    'is_published' => $wasPublished,
                    'result_mode'  => $previousMode,
                ],
                [
                    'branch_id'                => $branchId,
                    'branch_name'              => $branchName,
                    'exam_id'                  => (int) $exam->id,
                    'exam_name'                => $examName,
                    'class_id'                 => (int) $class->id,
                    'class_name'               => $className,
                    'result_mode'              => $effectiveMode,
                    'is_published'             => true,
                    'readiness_status'         => $metrics['readinessStatus'],
                    'confirm_incomplete'       => $confirmIncomplete,
                    'active_students'          => $metrics['activeStudentsCount'],
                    'students_with_marks'      => $metrics['studentsWithMarksCount'],
                    'scheduled_subjects'       => $metrics['scheduledSubjectsCount'],
                    'subjects_with_marks'      => $metrics['subjectsWithMarksCount'],
                    'total_mark_rows'          => $metrics['totalMarkRows'],
                    'zero_or_absent_count'     => $metrics['zeroOrAbsentCount'],
                    'student_coverage_percent' => $metrics['studentCoveragePercent'],
                    'subject_coverage_percent' => $metrics['subjectCoveragePercent'],
                    'publish_note'             => $cleanNote,
                ],
                ['is_published', 'result_mode', 'published_at', 'published_by'],
                $actor
            );

            return $record;
        });
    }

    /**
     * Update `result_mode` (`single` | `combined`) for a published `(branch_id, exam_id, class_id)` row.
     */
    public function updateResultMode(
        Branch $branch,
        Exam $exam,
        Classes $class,
        string $resultMode,
        User $actor
    ): WebPublishedResult {
        $effectiveMode = $this->normalizeResultMode(
            $resultMode,
            WebPublishedResult::defaultResultModeForExam($exam->name)
        );
        $branchId = (int) $branch->id;
        $branchName = trim((string) $branch->branch_name);
        $examName = trim((string) $exam->name);
        $className = trim((string) $class->class_name);

        return DB::transaction(function () use ($branch, $branchId, $branchName, $exam, $class, $effectiveMode, $actor, $examName, $className): WebPublishedResult {
            $record = WebPublishedResult::query()
                ->where('branch_id', $branchId)
                ->where('exam_id', $exam->id)
                ->where('class_id', $class->id)
                ->firstOrFail();

            $previousMode = $record->result_mode;
            $record->result_mode = $effectiveMode;
            $record->save();

            $record->setRelation('branch', $branch);
            $record->setRelation('exam', $exam);
            $record->setRelation('schoolClass', $class);

            $modeLabel = $effectiveMode === WebPublishedResult::MODE_COMBINED ? 'Combined 3-Terms' : 'Single Term';
            $this->activityLogger->logAction(
                'website.results.mode_updated',
                'Website',
                "Updated result mode to {$modeLabel} for {$branchName} · {$examName} — Class {$className}",
                $record,
                ['result_mode' => $previousMode],
                [
                    'branch_id'   => $branchId,
                    'branch_name' => $branchName,
                    'exam_id'     => (int) $exam->id,
                    'exam_name'   => $examName,
                    'class_id'    => (int) $class->id,
                    'class_name'  => $className,
                    'result_mode' => $effectiveMode,
                ],
                ['result_mode'],
                $actor
            );

            return $record;
        });
    }

    /**
     * Immediately hide a `(branch_id, exam_id, class_id)` result from the Public Website & Student Portal.
     */
    public function unpublishClass(
        Exam $exam,
        Classes $class,
        User $actor,
        ?string $note = null,
        ?Branch $branch = null
    ): WebPublishedResult {
        $resolvedBranch = $branch ?? $this->resolveDefaultBranch($exam);
        if (!$resolvedBranch instanceof Branch) {
            throw ValidationException::withMessages([
                'branch_id' => 'A valid branch is required to unpublish exam results.',
            ]);
        }

        $branchId = (int) $resolvedBranch->id;
        $branchName = trim((string) $resolvedBranch->branch_name);
        $cleanNote = $this->normalizeNote($note);
        $className = trim((string) $class->class_name);
        $examName = trim((string) $exam->name);

        return DB::transaction(function () use ($resolvedBranch, $branchId, $branchName, $exam, $class, $actor, $cleanNote, $examName, $className): WebPublishedResult {
            $existing = WebPublishedResult::query()
                ->where('branch_id', $branchId)
                ->where('exam_id', $exam->id)
                ->where('class_id', $class->id)
                ->first();

            $wasPublished = (bool) ($existing?->is_published ?? false);
            $effectiveNote = $cleanNote ?? $existing?->publish_note;
            $effectiveMode = $this->normalizeResultMode(
                $existing?->result_mode,
                WebPublishedResult::defaultResultModeForExam($examName)
            );

            $record = WebPublishedResult::updateOrCreate(
                [
                    'branch_id' => $branchId,
                    'exam_id'   => $exam->id,
                    'class_id'  => $class->id,
                ],
                [
                    'result_mode'    => $effectiveMode,
                    'is_published'   => false,
                    'unpublished_at' => now(),
                    'unpublished_by' => $actor->getKey(),
                    'publish_note'   => $effectiveNote,
                ]
            );

            $record->setRelation('branch', $resolvedBranch);
            $record->setRelation('exam', $exam);
            $record->setRelation('schoolClass', $class);

            $this->activityLogger->logAction(
                'website.results.unpublished',
                'Website',
                "Unpublished results for {$branchName} · {$examName} — Class {$className}",
                $record,
                [
                    'is_published' => $wasPublished,
                ],
                [
                    'branch_id'    => $branchId,
                    'branch_name'  => $branchName,
                    'exam_id'      => (int) $exam->id,
                    'exam_name'    => $examName,
                    'class_id'     => (int) $class->id,
                    'class_name'   => $className,
                    'result_mode'  => $effectiveMode,
                    'is_published' => false,
                    'publish_note' => $effectiveNote,
                ],
                ['is_published', 'unpublished_at', 'unpublished_by'],
                $actor
            );

            return $record;
        });
    }

    /**
     * Publish ONLY ready, currently unpublished classes for the given (Branch, Exam) in a single transaction.
     * Strictly skips `incomplete` and `no_marks` classes.
     *
     * @return array{publishedCount: int, skippedIncompleteCount: int, skippedNoMarksCount: int, classNames: list<string>, resultMode: string}
     */
    public function bulkPublishReadyClasses(
        Exam $exam,
        User $actor,
        ?string $note = null,
        ?Branch $branch = null,
        ?string $resultMode = null
    ): array {
        $resolvedBranch = $branch ?? $this->resolveDefaultBranch($exam);
        if (!$resolvedBranch instanceof Branch) {
            throw ValidationException::withMessages([
                'branch_id' => 'A valid branch is required for bulk publishing.',
            ]);
        }

        $branchId = (int) $resolvedBranch->id;
        $branchName = trim((string) $resolvedBranch->branch_name);
        $examName = trim((string) $exam->name);
        $effectiveMode = $this->normalizeResultMode(
            $resultMode,
            WebPublishedResult::defaultResultModeForExam($examName)
        );

        $matrix = $this->getExamMatrix($exam, $resolvedBranch);
        $readyToPublish = array_values(array_filter(
            $matrix['rows'],
            static fn (array $row): bool => $row['readinessStatus'] === self::READINESS_READY && !$row['isPublished']
        ));

        $skippedIncompleteCount = count(array_filter(
            $matrix['rows'],
            static fn (array $row): bool => $row['readinessStatus'] === self::READINESS_INCOMPLETE && !$row['isPublished']
        ));

        $skippedNoMarksCount = count(array_filter(
            $matrix['rows'],
            static fn (array $row): bool => $row['readinessStatus'] === self::READINESS_NO_MARKS
        ));

        if (empty($readyToPublish)) {
            return [
                'publishedCount'         => 0,
                'skippedIncompleteCount' => $skippedIncompleteCount,
                'skippedNoMarksCount'    => $skippedNoMarksCount,
                'classNames'             => [],
                'resultMode'             => $effectiveMode,
            ];
        }

        $cleanNote = $this->normalizeNote($note);
        $classNames = array_values(array_map(
            static fn (array $row): string => (string) $row['className'],
            $readyToPublish
        ));

        DB::transaction(function () use ($branchId, $branchName, $exam, $actor, $readyToPublish, $cleanNote, $examName, $classNames, $skippedIncompleteCount, $skippedNoMarksCount, $effectiveMode): void {
            $now = now();

            foreach ($readyToPublish as $row) {
                WebPublishedResult::updateOrCreate(
                    [
                        'branch_id' => $branchId,
                        'exam_id'   => $exam->id,
                        'class_id'  => $row['classId'],
                    ],
                    [
                        'result_mode'    => $effectiveMode,
                        'is_published'   => true,
                        'published_at'   => $now,
                        'published_by'   => $actor->getKey(),
                        'unpublished_at' => null,
                        'unpublished_by' => null,
                        'publish_note'   => $cleanNote,
                    ]
                );
            }

            $publishedCount = count($readyToPublish);
            $modeLabel = $effectiveMode === WebPublishedResult::MODE_COMBINED ? 'Combined 3-Terms' : 'Single Term';
            $this->activityLogger->logAction(
                'website.results.bulk_published',
                'Website',
                "Bulk published {$modeLabel} results for {$branchName} · {$examName} across {$publishedCount} ready class(es): " . implode(', ', $classNames),
                $exam,
                null,
                [
                    'branch_id'                => $branchId,
                    'branch_name'              => $branchName,
                    'exam_id'                  => (int) $exam->id,
                    'exam_name'                => $examName,
                    'result_mode'              => $effectiveMode,
                    'published_count'          => $publishedCount,
                    'published_classes'        => $classNames,
                    'skipped_incomplete_count' => $skippedIncompleteCount,
                    'skipped_no_marks_count'   => $skippedNoMarksCount,
                    'publish_note'             => $cleanNote,
                ],
                ['is_published', 'result_mode'],
                $actor
            );
        });

        return [
            'publishedCount'         => count($readyToPublish),
            'skippedIncompleteCount' => $skippedIncompleteCount,
            'skippedNoMarksCount'    => $skippedNoMarksCount,
            'classNames'             => $classNames,
            'resultMode'             => $effectiveMode,
        ];
    }

    /**
     * Recompute fresh readiness metrics for a single `(branch, exam, class)` triple inside mutation guards.
     *
     * @return array<string, mixed>
     */
    private function getSingleClassMetrics(Exam $exam, Classes $class, Branch $branch): array
    {
        $branchId = (int) $branch->id;

        $examSessionId = $exam->session_year_id ? (int) $exam->session_year_id : null;
        $activeStudentsCount = ($examSessionId !== null && $examSessionId > 0)
            ? count(app(StudentCohortResolver::class)->resolveCohortIds($examSessionId, $branchId, (int) $class->id, null, null, false))
            : Student::query()
                ->where('status', 'Active')
                ->where('class_id', $class->id)
                ->where('branch_id', $branchId)
                ->count();

        $markStats = Mark::query()
            ->where('exam_id', $exam->id)
            ->where('class_id', $class->id)
            ->where('branch_id', $branchId)
            ->selectRaw(
                'COUNT(*) as total_mark_rows, COUNT(DISTINCT student_id) as students_with_marks, COUNT(DISTINCT subject_id) as subjects_with_marks, SUM(CASE WHEN is_absent = 1 OR COALESCE(total_mark, 0) <= 0 THEN 1 ELSE 0 END) as zero_or_absent_count'
            )
            ->first();

        $scheduledSubjectsCount = (int) ExamSchedule::query()
            ->where('class_id', $class->id)
            ->where(static function ($query) use ($exam): void {
                $query->where('exam_id', $exam->id)
                    ->orWhereNull('exam_id');
            })
            ->where(static function ($branchQuery) use ($branchId): void {
                $branchQuery->where('branch_id', $branchId)
                    ->orWhereNull('branch_id');
            })
            ->selectRaw('COUNT(DISTINCT subject_id) as cnt')
            ->value('cnt');

        $studentsWithMarksCount = (int) ($markStats->students_with_marks ?? 0);
        $subjectsWithMarksCount = (int) ($markStats->subjects_with_marks ?? 0);
        $totalMarkRows = (int) ($markStats->total_mark_rows ?? 0);
        $zeroOrAbsentCount = (int) ($markStats->zero_or_absent_count ?? 0);

        $studentCoveragePercent = $activeStudentsCount > 0
            ? round(min(100.0, ($studentsWithMarksCount / $activeStudentsCount) * 100.0), 1)
            : ($studentsWithMarksCount > 0 ? 100.0 : 0.0);

        $subjectCoveragePercent = $scheduledSubjectsCount > 0
            ? round(min(100.0, ($subjectsWithMarksCount / $scheduledSubjectsCount) * 100.0), 1)
            : ($subjectsWithMarksCount > 0 ? 100.0 : 0.0);

        $readinessStatus = $this->classifyReadiness(
            $totalMarkRows,
            $studentsWithMarksCount,
            $activeStudentsCount,
            $studentCoveragePercent,
            $subjectsWithMarksCount,
            $scheduledSubjectsCount
        );

        return [
            'activeStudentsCount'    => $activeStudentsCount,
            'studentsWithMarksCount' => $studentsWithMarksCount,
            'scheduledSubjectsCount' => $scheduledSubjectsCount,
            'subjectsWithMarksCount' => $subjectsWithMarksCount,
            'totalMarkRows'          => $totalMarkRows,
            'zeroOrAbsentCount'      => $zeroOrAbsentCount,
            'studentCoveragePercent' => $studentCoveragePercent,
            'subjectCoveragePercent' => $subjectCoveragePercent,
            'readinessStatus'        => $readinessStatus,
        ];
    }

    private function classifyReadiness(
        int $totalMarkRows,
        int $studentsWithMarksCount,
        int $activeStudentsCount,
        float $studentCoveragePercent,
        int $subjectsWithMarksCount,
        int $scheduledSubjectsCount
    ): string {
        if ($totalMarkRows === 0) {
            return self::READINESS_NO_MARKS;
        }

        $subjectsComplete = $scheduledSubjectsCount === 0 || $subjectsWithMarksCount >= $scheduledSubjectsCount;
        $studentsComplete = $activeStudentsCount === 0 || $studentCoveragePercent >= self::READY_STUDENT_COVERAGE_THRESHOLD;

        if ($studentsWithMarksCount > 0 && $subjectsComplete && $studentsComplete) {
            return self::READINESS_READY;
        }

        return self::READINESS_INCOMPLETE;
    }

    private function normalizeResultMode(?string $mode, string $fallback): string
    {
        if ($mode === WebPublishedResult::MODE_SINGLE || $mode === WebPublishedResult::MODE_COMBINED) {
            return $mode;
        }

        return $fallback === WebPublishedResult::MODE_COMBINED
            ? WebPublishedResult::MODE_COMBINED
            : WebPublishedResult::MODE_SINGLE;
    }

    private function normalizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }

        $trimmed = trim($note);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 255);
    }
}
