<?php

namespace App\Services\Website;

use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Student;
use App\Models\User;
use App\Models\Website\WebPublishedResult;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Isolated Student Portal Exam Result Publishing & Readiness Calculator Service.
 *
 * Strictly read-only against core ERP tables (`exams`, `classes`, `students`, `marks`, `exam_schedules`).
 * Persists publication state exclusively inside `web_published_results` keyed by `(exam_id, class_id)`
 * and writes immutable operational audit entries under `module = 'Website'`.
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
     * Build the full Play -> Ten readiness and publication matrix for a single Exam.
     *
     * Uses grouped aggregate queries (zero N+1 queries).
     *
     * @return array{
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
    public function getExamMatrix(Exam $exam): array
    {
        $classes = Classes::query()->get(['id', 'class_name']);

        // 1. Active student counts per class
        $activeStudentsByClass = Student::query()
            ->where('status', 'Active')
            ->when($exam->branch_id !== null, static function ($query) use ($exam): void {
                $query->where('branch_id', $exam->branch_id);
            })
            ->selectRaw('class_id, COUNT(*) as cnt')
            ->groupBy('class_id')
            ->pluck('cnt', 'class_id');

        // 2. Marks aggregates per class for this exam
        $marksByClass = Mark::query()
            ->where('exam_id', $exam->id)
            ->selectRaw(
                'class_id, COUNT(*) as total_mark_rows, COUNT(DISTINCT student_id) as students_with_marks, COUNT(DISTINCT subject_id) as subjects_with_marks, SUM(CASE WHEN is_absent = 1 OR COALESCE(total_mark, 0) <= 0 THEN 1 ELSE 0 END) as zero_or_absent_count'
            )
            ->groupBy('class_id')
            ->get()
            ->keyBy('class_id');

        // 3. Scheduled distinct subjects per class (exam-specific OR shared exam_id IS NULL, matching StudentPortalResultService)
        $schedulesByClass = ExamSchedule::query()
            ->where(static function ($query) use ($exam): void {
                $query->where('exam_id', $exam->id)
                    ->orWhereNull('exam_id');
            })
            ->when($exam->branch_id !== null, static function ($query) use ($exam): void {
                $query->where(static function ($branchQuery) use ($exam): void {
                    $branchQuery->where('branch_id', $exam->branch_id)
                        ->orWhereNull('branch_id');
                });
            })
            ->selectRaw('class_id, COUNT(DISTINCT subject_id) as scheduled_subjects')
            ->groupBy('class_id')
            ->pluck('scheduled_subjects', 'class_id');

        // 4. Current publication records for this exam
        $publicationsByClass = WebPublishedResult::query()
            ->where('exam_id', $exam->id)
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
            'summary' => [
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
     * Publish a single `(exam_id, class_id)` to the Student Portal with server-side readiness enforcement.
     *
     * @throws ValidationException
     */
    public function publishClass(
        Exam $exam,
        Classes $class,
        User $actor,
        ?string $note = null,
        bool $confirmIncomplete = false
    ): WebPublishedResult {
        $metrics = $this->getSingleClassMetrics($exam, $class);
        $className = trim((string) $class->class_name);
        $examName = trim((string) $exam->name);

        if ($metrics['readinessStatus'] === self::READINESS_NO_MARKS) {
            throw ValidationException::withMessages([
                'class_id' => "Cannot publish \"{$examName}\" for Class {$className} because 0 marks have been entered.",
            ]);
        }

        if ($metrics['readinessStatus'] === self::READINESS_INCOMPLETE && !$confirmIncomplete) {
            throw ValidationException::withMessages([
                'confirm_incomplete' => "Marks for \"{$examName}\" (Class {$className}) are incomplete ({$metrics['studentsWithMarksCount']}/{$metrics['activeStudentsCount']} students, {$metrics['subjectsWithMarksCount']}/{$metrics['scheduledSubjectsCount']} subjects). Explicit confirmation is required to publish incomplete results.",
            ]);
        }

        $cleanNote = $this->normalizeNote($note);

        return DB::transaction(function () use ($exam, $class, $actor, $cleanNote, $confirmIncomplete, $metrics, $examName, $className): WebPublishedResult {
            $existing = WebPublishedResult::query()
                ->where('exam_id', $exam->id)
                ->where('class_id', $class->id)
                ->first();

            $wasPublished = (bool) ($existing?->is_published ?? false);

            $record = WebPublishedResult::updateOrCreate(
                [
                    'exam_id'  => $exam->id,
                    'class_id' => $class->id,
                ],
                [
                    'is_published'   => true,
                    'published_at'   => now(),
                    'published_by'   => $actor->getKey(),
                    'unpublished_at' => null,
                    'unpublished_by' => null,
                    'publish_note'   => $cleanNote,
                ]
            );

            $record->setRelation('exam', $exam);
            $record->setRelation('schoolClass', $class);

            $description = "Published Student Portal results for {$examName} — Class {$className}";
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
                ],
                [
                    'exam_id'                  => (int) $exam->id,
                    'exam_name'                => $examName,
                    'class_id'                 => (int) $class->id,
                    'class_name'               => $className,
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
                ['is_published', 'published_at', 'published_by'],
                $actor
            );

            return $record;
        });
    }

    /**
     * Immediately hide a `(exam_id, class_id)` result from the Student Portal.
     */
    public function unpublishClass(
        Exam $exam,
        Classes $class,
        User $actor,
        ?string $note = null
    ): WebPublishedResult {
        $cleanNote = $this->normalizeNote($note);
        $className = trim((string) $class->class_name);
        $examName = trim((string) $exam->name);

        return DB::transaction(function () use ($exam, $class, $actor, $cleanNote, $examName, $className): WebPublishedResult {
            $existing = WebPublishedResult::query()
                ->where('exam_id', $exam->id)
                ->where('class_id', $class->id)
                ->first();

            $wasPublished = (bool) ($existing?->is_published ?? false);
            $effectiveNote = $cleanNote ?? $existing?->publish_note;

            $record = WebPublishedResult::updateOrCreate(
                [
                    'exam_id'  => $exam->id,
                    'class_id' => $class->id,
                ],
                [
                    'is_published'   => false,
                    'unpublished_at' => now(),
                    'unpublished_by' => $actor->getKey(),
                    'publish_note'   => $effectiveNote,
                ]
            );

            $record->setRelation('exam', $exam);
            $record->setRelation('schoolClass', $class);

            $this->activityLogger->logAction(
                'website.results.unpublished',
                'Website',
                "Unpublished Student Portal results for {$examName} — Class {$className}",
                $record,
                [
                    'is_published' => $wasPublished,
                ],
                [
                    'exam_id'      => (int) $exam->id,
                    'exam_name'    => $examName,
                    'class_id'     => (int) $class->id,
                    'class_name'   => $className,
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
     * Publish ONLY ready, currently unpublished classes for the given Exam in a single transaction.
     * Strictly skips `incomplete` and `no_marks` classes.
     *
     * @return array{publishedCount: int, skippedIncompleteCount: int, skippedNoMarksCount: int, classNames: list<string>}
     */
    public function bulkPublishReadyClasses(
        Exam $exam,
        User $actor,
        ?string $note = null
    ): array {
        $matrix = $this->getExamMatrix($exam);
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
            ];
        }

        $cleanNote = $this->normalizeNote($note);
        $examName = trim((string) $exam->name);
        $classNames = array_values(array_map(
            static fn (array $row): string => (string) $row['className'],
            $readyToPublish
        ));

        DB::transaction(function () use ($exam, $actor, $readyToPublish, $cleanNote, $examName, $classNames, $skippedIncompleteCount, $skippedNoMarksCount): void {
            $now = now();

            foreach ($readyToPublish as $row) {
                WebPublishedResult::updateOrCreate(
                    [
                        'exam_id'  => $exam->id,
                        'class_id' => $row['classId'],
                    ],
                    [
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
            $this->activityLogger->logAction(
                'website.results.bulk_published',
                'Website',
                "Bulk published Student Portal results for {$examName} across {$publishedCount} ready class(es): " . implode(', ', $classNames),
                $exam,
                null,
                [
                    'exam_id'                  => (int) $exam->id,
                    'exam_name'                => $examName,
                    'published_count'          => $publishedCount,
                    'published_classes'        => $classNames,
                    'skipped_incomplete_count' => $skippedIncompleteCount,
                    'skipped_no_marks_count'   => $skippedNoMarksCount,
                    'publish_note'             => $cleanNote,
                ],
                ['is_published'],
                $actor
            );
        });

        return [
            'publishedCount'         => count($readyToPublish),
            'skippedIncompleteCount' => $skippedIncompleteCount,
            'skippedNoMarksCount'    => $skippedNoMarksCount,
            'classNames'             => $classNames,
        ];
    }

    /**
     * Recompute fresh readiness metrics for a single `(exam, class)` pair inside mutation guards.
     *
     * @return array<string, mixed>
     */
    private function getSingleClassMetrics(Exam $exam, Classes $class): array
    {
        $activeStudentsCount = Student::query()
            ->where('status', 'Active')
            ->where('class_id', $class->id)
            ->when($exam->branch_id !== null, static function ($query) use ($exam): void {
                $query->where('branch_id', $exam->branch_id);
            })
            ->count();

        $markStats = Mark::query()
            ->where('exam_id', $exam->id)
            ->where('class_id', $class->id)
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
            ->when($exam->branch_id !== null, static function ($query) use ($exam): void {
                $query->where(static function ($branchQuery) use ($exam): void {
                    $branchQuery->where('branch_id', $exam->branch_id)
                        ->orWhereNull('branch_id');
                });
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

    private function normalizeNote(?string $note): ?string
    {
        if ($note === null) {
            return null;
        }

        $trimmed = trim($note);

        return $trimmed === '' ? null : mb_substr($trimmed, 0, 255);
    }
}
