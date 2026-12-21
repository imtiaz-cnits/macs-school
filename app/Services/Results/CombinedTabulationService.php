<?php

namespace App\Services\Results;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Students\StudentCohortResolver;
use Illuminate\Support\Collection;

/**
 * Stateless, strictly read-only, N+1-free calculation engine for the
 * Combined Multi-Term (N >= 2) Tabulation Sheet.
 *
 * Locked Business Rules:
 * - Rule 1A: Compact per-subject display (Combined Average Mark + Letter Grade).
 * - Rule 2A: All N selected terms form the denominator (missing term = 0.0).
 * - Rule 3A: Grading & Pass/Fail strictly from unrounded (sumObtained / sumFullMarks) ratio (>= 33%).
 * - Rule 4A: Operates strictly on full term totals (All Components).
 */
class CombinedTabulationService
{
    public function __construct(
        protected AcademicProgressReportService $reportService
    ) {
    }

    /**
     * Build complete payload for the Combined Multi-Term Tabulation Sheet PDF.
     *
     * @param  Collection<int, Exam>  $exams
     * @return array<string, mixed>
     */
    public function buildTabulationData(
        SessionYear $session,
        Branch $branch,
        Classes $class,
        Collection $exams,
        ?Section $section = null,
        string $sortBy = 'roll'
    ): array {
        $sortBy = in_array($sortBy, ['roll', 'merit'], true) ? $sortBy : 'roll';
        $orderedExams = $this->orderExamsChronologically($exams);
        $examIds = $orderedExams->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();
        $termCount = count($examIds);
        $termColumns = $orderedExams->values()->map(static fn (Exam $exam, int $idx): array => [
            'id'          => (int) $exam->id,
            'short_label' => 'T' . ($idx + 1),
            'name'        => (string) $exam->name,
        ])->all();
        $examLegendLabel = implode(' • ', array_map(
            static fn (array $col): string => $col['short_label'] . ': ' . $col['name'],
            $termColumns
        ));

        // Query 1: Active + historical (promoted/graduated) students in the requested cohort
        $students = app(StudentCohortResolver::class)->forCohort(
            (int) $session->id,
            (int) $branch->id,
            (int) $class->id,
            $section?->id !== null ? (int) $section->id : null,
            null,
            false,
            ['section']
        );

        if ($students->isEmpty()) {
            return [
                'has_students'     => false,
                'has_subjects'     => false,
                'sessionYear'      => $session,
                'branch'           => $branch,
                'schoolClass'      => $class,
                'section'          => $section,
                'exams'            => $orderedExams,
                'termColumns'      => $termColumns,
                'examNamesLabel'   => $orderedExams->pluck('name')->implode(' + '),
                'examLegendLabel'  => $examLegendLabel,
                'termCount'        => $termCount,
                'subjects'         => collect(),
                'subjectChunks'    => collect(),
                'totalSubjects'    => 0,
                'studentData'      => [],
                'sortBy'           => $sortBy,
                'summaryStats'     => [
                    'total_students' => 0,
                    'passed'         => 0,
                    'failed'         => 0,
                    'no_marks'       => 0,
                ],
            ];
        }

        // Query 2: All schedules for this class (with valid subjects) for deterministic per-(exam, subject) full-mark resolution
        $allClassSchedules = ExamSchedule::with('subject')
            ->where('class_id', $class->id)
            ->whereHas('subject')
            ->get();

        // Query 3: Single bulk query for all student marks across selected exams (strictly excluding orphan subjects)
        $studentIds = $students->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all();

        $allMarks = Mark::with('subject')
            ->where('session_year_id', $session->id)
            ->where('branch_id', $branch->id)
            ->where('class_id', $class->id)
            ->whereIn('exam_id', $examIds)
            ->whereIn('student_id', $studentIds)
            ->whereHas('subject')
            ->get();

        // Index marks in memory: [student_id][subject_id][exam_id] => Mark (O(1) lookup)
        /** @var array<int, array<int, array<int, Mark>>> $marksMatrix */
        $marksMatrix = [];
        /** @var array<int, Subject> $subjectsById */
        $subjectsById = [];

        // Include subjects that have branch/global schedules matching the selected exams (or global exam_id IS NULL)
        $applicableSchedules = $allClassSchedules->filter(static function (ExamSchedule $sched) use ($branch, $examIds): bool {
            $branchOk = ($sched->branch_id === null || (int) $sched->branch_id === (int) $branch->id);
            $examOk = ($sched->exam_id === null || in_array((int) $sched->exam_id, $examIds, true));

            return $branchOk && $examOk;
        });

        if ($applicableSchedules->isEmpty()) {
            $applicableSchedules = $allClassSchedules;
        }

        foreach ($applicableSchedules as $sched) {
            if ($sched->subject instanceof Subject) {
                $subjectsById[(int) $sched->subject_id] = $sched->subject;
            }
        }

        // Union with all marked subjects (excluding orphans, already enforced by whereHas('subject'))
        foreach ($allMarks as $mark) {
            $stId = (int) $mark->student_id;
            $subId = (int) $mark->subject_id;
            $exId = (int) $mark->exam_id;

            $marksMatrix[$stId][$subId][$exId] = $mark;

            if (!isset($subjectsById[$subId]) && $mark->subject instanceof Subject) {
                $subjectsById[$subId] = $mark->subject;
            }
        }

        // Sort subjects strictly by subject_id ASC for deterministic column order matching Single Tabulation
        ksort($subjectsById, SORT_NUMERIC);

        // Index all class schedules by subject_id for O(1) priority resolution per (exam_id, subject_id)
        $schedulesBySubject = $allClassSchedules->groupBy(static fn (ExamSchedule $s): int => (int) $s->subject_id);

        $subjects = collect();
        foreach ($subjectsById as $subId => $subjectModel) {
            /** @var Collection<int, ExamSchedule> $subSchedules */
            $subSchedules = $schedulesBySubject->get($subId, collect());

            $examFullMarks = [];
            $combinedFullMarks = 0.0;

            foreach ($examIds as $exId) {
                $resolvedFull = $this->resolveFullMarksForExam($subSchedules, (int) $branch->id, $exId);
                $examFullMarks[$exId] = $resolvedFull;
                $combinedFullMarks += $resolvedFull;
            }

            $averageFullMarks = $termCount > 0 ? ($combinedFullMarks / $termCount) : $combinedFullMarks;

            $subjects->push((object) [
                'subject_id'          => $subId,
                'subject'             => $subjectModel,
                'short_name'          => AcademicProgressReportService::formatSubjectName($subjectModel->subject_name ?? '', true),
                'full_name'           => AcademicProgressReportService::formatSubjectName($subjectModel->subject_name ?? '', false),
                'exam_full_marks'     => $examFullMarks,
                'combined_full_marks' => $combinedFullMarks,
                'average_full_marks'  => $averageFullMarks,
            ]);
        }

        if ($subjects->isEmpty()) {
            return [
                'has_students'     => true,
                'has_subjects'     => false,
                'sessionYear'      => $session,
                'branch'           => $branch,
                'schoolClass'      => $class,
                'section'          => $section,
                'exams'            => $orderedExams,
                'termColumns'      => $termColumns,
                'examNamesLabel'   => $orderedExams->pluck('name')->implode(' + '),
                'examLegendLabel'  => $examLegendLabel,
                'termCount'        => $termCount,
                'subjects'         => collect(),
                'subjectChunks'    => collect(),
                'totalSubjects'    => 0,
                'studentData'      => [],
                'sortBy'           => $sortBy,
                'summaryStats'     => [
                    'total_students' => $students->count(),
                    'passed'         => 0,
                    'failed'         => 0,
                    'no_marks'       => $students->count(),
                ],
            ];
        }

        // Evaluate every student across all subjects using locked Rules 1A, 2A, 3A, 4A
        $studentData = [];
        $passedCount = 0;
        $failedCount = 0;
        $noMarksCount = 0;

        foreach ($students as $student) {
            $stId = (int) $student->id;
            $subjectResults = [];
            $grandTotal = 0.0;
            $grandFullMarks = 0.0;
            $totalGradePoints = 0.0;
            $gradedSubjectCount = 0;
            $isFailed = false;
            $termObtainedSums = [];
            $termHasMarks = [];

            foreach ($examIds as $exId) {
                $termObtainedSums[$exId] = 0.0;
                $termHasMarks[$exId] = false;
            }

            foreach ($subjects as $subMeta) {
                $subId = (int) $subMeta->subject_id;
                $studentSubMarks = $marksMatrix[$stId][$subId] ?? [];
                $hasAnyMarkRow = !empty($studentSubMarks);

                // Clean ungraded guard (e.g., S.B.A with zero entered marks across all selected exams)
                if (!$hasAnyMarkRow) {
                    $subjectResults[$subId] = (object) [
                        'subject_id'          => $subId,
                        'has_mark'            => false,
                        'is_graded'           => false,
                        'sum_obtained'        => 0.0,
                        'avg_obtained'        => null,
                        'avg_display'         => '-',
                        'letter_grade'        => '-',
                        'grade_point'         => null,
                        'is_failed'           => false,
                        'terms_appeared'      => 0,
                        'combined_full_marks' => (float) $subMeta->combined_full_marks,
                        'average_full_marks'  => (float) $subMeta->average_full_marks,
                        'term_marks'          => [],
                    ];

                    continue;
                }

                // Rule 2A: All N selected terms form denominator; missing term counts as 0.0
                $sumObtained = 0.0;
                $termsAppeared = 0;
                $termMarks = [];

                foreach ($examIds as $exId) {
                    $markRow = $studentSubMarks[$exId] ?? null;
                    if ($markRow !== null) {
                        $termsAppeared++;
                        $val = (float) $markRow->total_mark;
                        $termMarks[$exId] = $val;
                        $sumObtained += $val;
                        $termObtainedSums[$exId] += $val;
                        $termHasMarks[$exId] = true;
                    } else {
                        $termMarks[$exId] = null;
                    }
                }

                $avgObtained = $termCount > 0 ? ($sumObtained / $termCount) : $sumObtained;

                // Rule 3A: Grade strictly from unrounded (sumObtained / combinedFullMarks) ratio
                $gradeInfo = $this->reportService->getGradeAndPoint(
                    $sumObtained,
                    (float) $subMeta->combined_full_marks
                );

                $isSubFailed = ($gradeInfo['grade'] === 'F');
                if ($isSubFailed) {
                    $isFailed = true;
                }

                $totalGradePoints += (float) $gradeInfo['point'];
                $gradedSubjectCount++;
                $grandTotal += $sumObtained;
                $grandFullMarks += (float) $subMeta->combined_full_marks;

                $subjectResults[$subId] = (object) [
                    'subject_id'          => $subId,
                    'has_mark'            => true,
                    'is_graded'           => true,
                    'sum_obtained'        => round($sumObtained, 2),
                    'avg_obtained'        => round($avgObtained, 2),
                    'avg_display'         => number_format($avgObtained, 2, '.', ''),
                    'letter_grade'        => (string) $gradeInfo['grade'],
                    'grade_point'         => (float) $gradeInfo['point'],
                    'is_failed'           => $isSubFailed,
                    'terms_appeared'      => $termsAppeared,
                    'combined_full_marks' => (float) $subMeta->combined_full_marks,
                    'average_full_marks'  => (float) $subMeta->average_full_marks,
                    'term_marks'          => $termMarks,
                ];
            }

            $grandAverage = $termCount > 0 ? ($grandTotal / $termCount) : $grandTotal;
            $grandAverageFullMarks = $termCount > 0 ? ($grandFullMarks / $termCount) : $grandFullMarks;
            $percentage = $grandFullMarks > 0.0 ? round(($grandTotal / $grandFullMarks) * 100.0, 2) : 0.0;

            $cgpaValue = (!$isFailed && $gradedSubjectCount > 0)
                ? round($totalGradePoints / $gradedSubjectCount, 2)
                : 0.00;
            $cgpaFormatted = number_format($cgpaValue, 2, '.', '');

            if ($gradedSubjectCount === 0) {
                $finalGrade = '-';
                $status = 'No Marks';
                $noMarksCount++;
            } elseif ($isFailed) {
                $finalGrade = 'F';
                $status = 'Fail';
                $failedCount++;
            } else {
                $finalGrade = $this->reportService->getFinalGrade($cgpaValue);
                $status = 'Pass';
                $passedCount++;
            }

            $termTotals = [];
            foreach ($examIds as $exId) {
                $termSum = $termObtainedSums[$exId];
                $hasTerm = $termHasMarks[$exId];
                $termTotals[$exId] = [
                    'obtained'  => round($termSum, 2),
                    'has_marks' => $hasTerm,
                    'display'   => $hasTerm ? $this->formatCleanNumber($termSum) : '-',
                ];
            }

            $studentData[] = (object) [
                'student'                  => $student,
                'subject_results'          => collect($subjectResults),
                'graded_subject_count'     => $gradedSubjectCount,
                'term_totals'              => $termTotals,
                'grand_total'              => round($grandTotal, 2),
                'grand_total_raw'          => $grandTotal,
                'grand_average'            => round($grandAverage, 2),
                'grand_average_display'    => $gradedSubjectCount > 0 ? number_format($grandAverage, 2, '.', '') : '-',
                'grand_full_marks'         => round($grandFullMarks, 2),
                'grand_average_full_marks' => round($grandAverageFullMarks, 2),
                'percentage'               => $percentage,
                'cgpa'                     => $cgpaFormatted,
                'cgpa_value'               => $cgpaValue,
                'final_grade'              => $finalGrade,
                'status'                   => $status,
                'merit_rank'               => '-',
                'merit_rank_numeric'       => PHP_INT_MAX,
            ];
        }

        // Step A: Sort strictly for dense merit ranking (Pass < Fail < No Marks, then CGPA DESC, then Grand Total DESC)
        usort($studentData, static function (object $a, object $b): int {
            $statusOrder = static fn (string $st): int => match ($st) {
                'Pass'  => 0,
                'Fail'  => 1,
                default => 2,
            };

            $aGroup = $statusOrder($a->status);
            $bGroup = $statusOrder($b->status);
            if ($aGroup !== $bGroup) {
                return $aGroup <=> $bGroup;
            }

            $cgpaCmp = round((float) $b->cgpa_value, 2) <=> round((float) $a->cgpa_value, 2);
            if ($cgpaCmp !== 0) {
                return $cgpaCmp;
            }

            return round((float) $b->grand_total_raw, 4) <=> round((float) $a->grand_total_raw, 4);
        });

        // Step B: Assign dense merit ranks (ties share identical rank: 1, 1, 2, 3...; No Marks -> '-')
        $currentRank = 0;
        $prevScoreKey = null;

        foreach ($studentData as $item) {
            if ($item->status === 'No Marks') {
                $item->merit_rank = '-';
                $item->merit_rank_numeric = PHP_INT_MAX;
                continue;
            }

            $scoreKey = ($item->status === 'Fail' ? 'FAIL_' : 'PASS_')
                . number_format((float) $item->cgpa_value, 2, '.', '')
                . '_'
                . number_format((float) $item->grand_total_raw, 4, '.', '');

            if ($scoreKey !== $prevScoreKey) {
                $currentRank++;
                $prevScoreKey = $scoreKey;
            }

            $item->merit_rank = $currentRank;
            $item->merit_rank_numeric = $currentRank;
        }

        // Step C: Apply final display sort (roll vs merit)
        if ($sortBy === 'roll') {
            usort($studentData, static function (object $a, object $b): int {
                $rollA = (string) ($a->student->roll_number ?? $a->student->student_identity ?? '');
                $rollB = (string) ($b->student->roll_number ?? $b->student->student_identity ?? '');
                $cmp = strnatcmp($rollA, $rollB);
                if ($cmp !== 0) {
                    return $cmp;
                }

                return $a->merit_rank_numeric <=> $b->merit_rank_numeric;
            });
        } else {
            usort($studentData, static function (object $a, object $b): int {
                if ($a->merit_rank_numeric !== $b->merit_rank_numeric) {
                    return $a->merit_rank_numeric <=> $b->merit_rank_numeric;
                }

                $rollA = (string) ($a->student->roll_number ?? $a->student->student_identity ?? '');
                $rollB = (string) ($b->student->roll_number ?? $b->student->student_identity ?? '');

                return strnatcmp($rollA, $rollB);
            });
        }

        // Balanced horizontal subject chunking:
        // For <= 3 terms, up to 14 subjects fit cleanly on 1 A4 Landscape width;
        // For 4+ terms, cap at 11 subjects per part so 12+ subject sheets remain crisp & overflow-free.
        $totalSubjects = $subjects->count();
        $maxSubjectsPerPart = $termCount >= 4 ? 11 : 14;
        if ($totalSubjects <= $maxSubjectsPerPart) {
            $subjectChunks = collect([$subjects]);
        } else {
            $partCount = (int) ceil($totalSubjects / $maxSubjectsPerPart);
            $chunkSize = (int) ceil($totalSubjects / $partCount);
            $subjectChunks = $subjects->chunk($chunkSize)->values();
        }

        return [
            'has_students'    => true,
            'has_subjects'    => true,
            'sessionYear'     => $session,
            'branch'          => $branch,
            'schoolClass'     => $class,
            'section'         => $section,
            'exams'           => $orderedExams,
            'termColumns'     => $termColumns,
            'examNamesLabel'  => $orderedExams->pluck('name')->implode(' + '),
            'examLegendLabel' => $examLegendLabel,
            'termCount'       => $termCount,
            'subjects'        => $subjects,
            'subjectChunks'   => $subjectChunks,
            'totalSubjects'   => $totalSubjects,
            'studentData'     => $studentData,
            'sortBy'          => $sortBy,
            'summaryStats'    => [
                'total_students' => count($studentData),
                'passed'         => $passedCount,
                'failed'         => $failedCount,
                'no_marks'       => $noMarksCount,
            ],
        ];
    }

    protected function formatCleanNumber(float $val): string
    {
        return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
    }

    /**
     * Order selected exams chronologically using `start_date` when available,
     * falling back to natural term ordering (1st -> 2nd -> 3rd -> 4th -> Annual/Final) and `id ASC`.
     *
     * @param  Collection<int, Exam>  $exams
     * @return Collection<int, Exam>
     */
    public function orderExamsChronologically(Collection $exams): Collection
    {
        return $exams->values()->sort(function (Exam $a, Exam $b): int {
            $dateA = !empty($a->start_date) ? (string) $a->start_date : null;
            $dateB = !empty($b->start_date) ? (string) $b->start_date : null;

            if ($dateA !== null && $dateB !== null) {
                $dateCmp = strcmp($dateA, $dateB);
                if ($dateCmp !== 0) {
                    return $dateCmp;
                }
            }

            $rankA = $this->termOrderWeight((string) $a->name);
            $rankB = $this->termOrderWeight((string) $b->name);
            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }

            return (int) $a->id <=> (int) $b->id;
        })->values();
    }

    protected function termOrderWeight(string $examName): int
    {
        $n = strtolower(trim($examName));

        if (str_contains($n, '1st') || str_contains($n, 'first')) {
            return 10;
        }
        if (str_contains($n, '2nd') || str_contains($n, 'second')) {
            return 20;
        }
        if (str_contains($n, 'half')) {
            return 25;
        }
        if (str_contains($n, '3rd') || str_contains($n, 'third')) {
            return 30;
        }
        if (str_contains($n, '4th') || str_contains($n, 'fourth')) {
            return 40;
        }
        if (str_contains($n, 'pre-test') || str_contains($n, 'pretest')) {
            return 45;
        }
        if (str_contains($n, 'annual') || str_contains($n, 'final')) {
            return 50;
        }

        return 60;
    }

    /**
     * Resolve subject full marks for a specific exam with strict deterministic priority:
     * 1. (exam_id + branch_id)
     * 2. (exam_id + null branch)
     * 3. (null exam_id + branch_id)
     * 4. (null exam_id + null branch)
     * 5. Same branch fallback from another exam schedule (handles classes whose schedules are attached to one exam)
     * 6. Any class schedule fallback
     * 7. Default 100.00
     *
     * @param  Collection<int, ExamSchedule>  $subjectSchedules
     */
    protected function resolveFullMarksForExam(Collection $subjectSchedules, int $branchId, int $examId): float
    {
        if ($subjectSchedules->isEmpty()) {
            return 100.00;
        }

        $bestPriority = PHP_INT_MAX;
        $bestFullMarks = null;

        foreach ($subjectSchedules as $sched) {
            $full = (float) ($sched->full_marks ?? 0);
            if ($full <= 0.0) {
                continue;
            }

            $sExam = $sched->exam_id !== null ? (int) $sched->exam_id : null;
            $sBranch = $sched->branch_id !== null ? (int) $sched->branch_id : null;

            $priority = match (true) {
                $sExam === $examId && $sBranch === $branchId => 1,
                $sExam === $examId && $sBranch === null      => 2,
                $sExam === null && $sBranch === $branchId    => 3,
                $sExam === null && $sBranch === null         => 4,
                $sBranch === $branchId                       => 5,
                default                                      => 6,
            };

            if ($priority < $bestPriority) {
                $bestPriority = $priority;
                $bestFullMarks = $full;
            }
        }

        return $bestFullMarks ?? 100.00;
    }
}
