<?php

namespace App\Services\Website;

use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Strictly read-only, single-student Exam Results projection for the Website Student Portal.
 *
 * Aligns GPA, letter grade, full marks, and pass/fail logic with `App\Http\Controllers\ResultController`
 * and `exam_schedules`, while honoring `config('website.student_portal.results_visibility')`.
 */
class StudentPortalResultService
{
    /**
     * @return array<string, mixed>
     */
    public function getResultsData(Student $student, ?int $examId = null): array
    {
        $visibility = $this->resolveVisibilityPolicy();

        $query = Mark::query()
            ->where('student_id', $student->id)
            ->whereHas('subject')
            ->whereHas('exam', function ($q) use ($visibility): void {
                if ($visibility === 'published_only') {
                    $q->where('status', 'published');
                }
            })
            ->when($visibility === 'portal_published', static function ($q) use ($student): void {
                $fallbackBranchId = (int) ($student->branch_id ?? 0);
                $q->whereExists(static function ($sub) use ($fallbackBranchId): void {
                    $sub->select(DB::raw(1))
                        ->from('web_published_results as wpr')
                        ->whereColumn('wpr.exam_id', 'marks.exam_id')
                        ->whereColumn('wpr.class_id', 'marks.class_id')
                        ->whereRaw('wpr.branch_id = COALESCE(marks.branch_id, ?)', [$fallbackBranchId])
                        ->where('wpr.is_published', true);
                });
            })
            ->with([
                'exam:id,name,session_year_id,branch_id,start_date,end_date,status',
                'exam.sessionYear:id,session_name',
                'sessionYear:id,session_name',
                'classes:id,class_name',
                'subject:id,subject_name,subject_code,subject_type',
            ]);

        if ($examId !== null) {
            $query->where('exam_id', $examId);
        }

        $marks = $query->get();

        if ($marks->isEmpty()) {
            return [
                'visibilityPolicy' => $visibility,
                'summary'          => [
                    'avgGpa'           => null,
                    'totalExams'       => 0,
                    'passedExams'      => 0,
                    'failedExams'      => 0,
                    'highestMark'      => null,
                    'highestSubjectEn' => null,
                    'highestSubjectBn' => null,
                ],
                'exams' => [],
            ];
        }

        $classIds = $marks->pluck('class_id')->filter()->unique()->values()->all();
        $schedules = $this->loadClassSchedules($classIds);

        $grouped = $marks->groupBy('exam_id');
        $exams = [];
        $highestMark = null;
        $highestSubjectEn = null;
        $highestSubjectBn = null;

        foreach ($grouped as $groupExamId => $examMarks) {
            $firstMark = $examMarks->first();
            $exam = $firstMark?->exam;
            if (!$exam) {
                continue;
            }

            $sortedMarks = $examMarks->sortBy(function (Mark $m): string {
                $code = str_pad(trim((string) ($m->subject?->subject_code ?? '')), 10, '0', STR_PAD_LEFT);

                return $code . '-' . str_pad((string) $m->subject_id, 10, '0', STR_PAD_LEFT);
            })->values();

            $subjects = [];
            $totalObtained = 0.0;
            $totalFullMarks = 0.0;
            $totalGradePoints = 0.0;
            $failedSubjectCount = 0;

            foreach ($sortedMarks as $mark) {
                $subject = $mark->subject;
                if (!$subject) {
                    continue;
                }

                $schedule = $this->resolveSchedule(
                    $schedules,
                    (int) $mark->class_id,
                    (int) ($mark->branch_id ?? 0),
                    (int) $groupExamId,
                    (int) $mark->subject_id
                );

                $fullMarks = ($schedule && (float) $schedule->full_marks > 0)
                    ? round((float) $schedule->full_marks, 2)
                    : 100.0;

                $passMarks = ($schedule && (float) $schedule->pass_marks > 0)
                    ? round((float) $schedule->pass_marks, 2)
                    : round($fullMarks * 0.33, 2);

                $isAbsent = (bool) ($mark->is_absent ?? false);
                $ctMark = round((float) ($mark->ct_mark ?? 0), 2);
                $writtenMark = round((float) ($mark->written_mark ?? 0), 2);
                $mcqMark = round((float) ($mark->mcq_mark ?? 0), 2);
                $practicalMark = round((float) ($mark->practical_mark ?? 0), 2);
                $totalMark = round((float) ($mark->total_mark ?? 0), 2);

                $gradeInfo = $this->evaluateGradeAndPoint($totalMark, $fullMarks);
                $belowPassMark = $passMarks > 0 && $totalMark < $passMarks;

                if ($isAbsent || $belowPassMark || $gradeInfo['grade'] === 'F') {
                    $letterGrade = 'F';
                    $gradePoint = 0.0;
                    $subjectPassed = false;
                    $failedSubjectCount++;
                } else {
                    $letterGrade = $gradeInfo['grade'];
                    $gradePoint = $gradeInfo['point'];
                    $subjectPassed = true;
                }

                $nameBn = trim((string) ($subject->subject_name ?? ''));
                $nameEn = trim((string) ($subject->translated_name ?? '')) ?: $nameBn;
                $code = is_string($subject->subject_code) && trim($subject->subject_code) !== ''
                    ? trim($subject->subject_code)
                    : null;

                $subjects[] = [
                    'code'          => $code,
                    'nameEn'        => $nameEn,
                    'nameBn'        => $nameBn,
                    'fullMarks'     => $fullMarks,
                    'passMarks'     => $passMarks,
                    'ctMark'        => $ctMark,
                    'writtenMark'   => $writtenMark,
                    'mcqMark'       => $mcqMark,
                    'practicalMark' => $practicalMark,
                    'totalMark'     => $totalMark,
                    'grade'         => $letterGrade,
                    'gradePoint'    => $gradePoint,
                    'isAbsent'      => $isAbsent,
                    'passed'        => $subjectPassed,
                ];

                $totalObtained += $totalMark;
                $totalFullMarks += $fullMarks;
                $totalGradePoints += $gradePoint;

                if (!$isAbsent && ($highestMark === null || $totalMark > $highestMark)) {
                    $highestMark = $totalMark;
                    $highestSubjectEn = $nameEn;
                    $highestSubjectBn = $nameBn;
                }
            }

            $subjectCount = count($subjects);
            if ($subjectCount === 0) {
                continue;
            }

            $examPassed = $failedSubjectCount === 0;
            $gpa = $examPassed ? round($totalGradePoints / $subjectCount, 2) : 0.0;
            $finalGrade = $examPassed ? $this->gradeFromGpa($gpa) : 'F';
            $percentage = $totalFullMarks > 0
                ? round(($totalObtained / $totalFullMarks) * 100, 2)
                : 0.0;

            $sessionYear = $firstMark?->sessionYear?->session_name
                ?? $exam->sessionYear?->session_name
                ?? null;

            $exams[] = [
                'examKey'            => 'exam-' . (int) $exam->id,
                'examName'           => trim((string) $exam->name),
                'sessionYear'        => $sessionYear !== null ? trim((string) $sessionYear) : null,
                'className'          => $firstMark?->classes?->class_name
                    ? trim((string) $firstMark->classes->class_name)
                    : null,
                'examStatus'         => (string) ($exam->status ?? 'upcoming'),
                'startDate'          => !empty($exam->start_date) ? substr((string) $exam->start_date, 0, 10) : null,
                'totalObtained'      => round($totalObtained, 2),
                'totalFullMarks'     => round($totalFullMarks, 2),
                'percentage'         => $percentage,
                'gpa'                => $gpa,
                'grade'              => $finalGrade,
                'passed'             => $examPassed,
                'resultStatus'       => $examPassed ? 'Passed' : 'Failed',
                'subjectCount'       => $subjectCount,
                'failedSubjectCount' => $failedSubjectCount,
                'subjects'           => $subjects,
                '_sortDate'          => !empty($exam->start_date) ? substr((string) $exam->start_date, 0, 10) : '0000-00-00',
                '_sortId'            => (int) $exam->id,
            ];
        }

        usort($exams, static function (array $a, array $b): int {
            $dateCmp = strcmp($b['_sortDate'], $a['_sortDate']);
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            return $b['_sortId'] <=> $a['_sortId'];
        });

        $cleanExams = array_map(static function (array $item): array {
            unset($item['_sortDate'], $item['_sortId']);

            return $item;
        }, $exams);

        $totalExams = count($cleanExams);
        $passedExams = count(array_filter($cleanExams, static fn (array $e): bool => (bool) $e['passed']));
        $failedExams = $totalExams - $passedExams;
        $avgGpa = $totalExams > 0
            ? round(array_sum(array_column($cleanExams, 'gpa')) / $totalExams, 2)
            : null;

        return [
            'visibilityPolicy' => $visibility,
            'summary'          => [
                'avgGpa'           => $avgGpa,
                'totalExams'       => $totalExams,
                'passedExams'      => $passedExams,
                'failedExams'      => $failedExams,
                'highestMark'      => $highestMark,
                'highestSubjectEn' => $highestSubjectEn,
                'highestSubjectBn' => $highestSubjectBn,
            ],
            'exams' => $cleanExams,
        ];
    }

    /**
     * Lightweight overall mean GPA for `/api/v1/website/student/me`.
     */
    public function getOverallGpaSummary(Student $student): ?float
    {
        $data = $this->getResultsData($student);

        return $data['summary']['avgGpa'];
    }

    private function resolveVisibilityPolicy(): string
    {
        $raw = strtolower(trim((string) config('website.student_portal.results_visibility', 'portal_published')));

        return match ($raw) {
            'published_only' => 'published_only',
            'marks_present'  => 'marks_present',
            default          => 'portal_published',
        };
    }

    /**
     * @param  list<int|string>  $classIds
     * @return Collection<int, ExamSchedule>
     */
    private function loadClassSchedules(array $classIds): Collection
    {
        if (empty($classIds)) {
            return collect();
        }

        return ExamSchedule::query()
            ->whereIn('class_id', $classIds)
            ->get([
                'id',
                'branch_id',
                'exam_id',
                'class_id',
                'subject_id',
                'full_marks',
                'pass_marks',
            ]);
    }

    /**
     * Resolve schedule preferring exact `(class, branch, exam, subject)` down to shared `(class, *, null, subject)`.
     *
     * @param  Collection<int, ExamSchedule>  $schedules
     */
    private function resolveSchedule(
        Collection $schedules,
        int $classId,
        int $branchId,
        int $examId,
        int $subjectId
    ): ?ExamSchedule {
        $candidates = $schedules->filter(
            fn (ExamSchedule $s): bool => (int) $s->class_id === $classId && (int) $s->subject_id === $subjectId
        );

        if ($candidates->isEmpty()) {
            return null;
        }

        $tiers = [
            fn (ExamSchedule $s): bool => (int) $s->branch_id === $branchId && (int) ($s->exam_id ?? 0) === $examId,
            fn (ExamSchedule $s): bool => (int) $s->branch_id === $branchId && $s->exam_id === null,
            fn (ExamSchedule $s): bool => (int) ($s->exam_id ?? 0) === $examId,
            fn (ExamSchedule $s): bool => $s->exam_id === null,
        ];

        foreach ($tiers as $matcher) {
            $hit = $candidates->first($matcher);
            if ($hit instanceof ExamSchedule) {
                return $hit;
            }
        }

        return $candidates->first();
    }

    /**
     * Matches `App\Http\Controllers\ResultController::getGradeAndPoint()`.
     *
     * @return array{grade: string, point: float}
     */
    private function evaluateGradeAndPoint(float $obtainedMarks, float $fullMarks): array
    {
        $divisor = $fullMarks > 0 ? $fullMarks : 100.0;
        $pct = ($obtainedMarks / $divisor) * 100.0;

        if ($pct >= 80.0) {
            return ['grade' => 'A+', 'point' => 5.0];
        }
        if ($pct >= 70.0) {
            return ['grade' => 'A', 'point' => 4.0];
        }
        if ($pct >= 60.0) {
            return ['grade' => 'A-', 'point' => 3.5];
        }
        if ($pct >= 50.0) {
            return ['grade' => 'B', 'point' => 3.0];
        }
        if ($pct >= 40.0) {
            return ['grade' => 'C', 'point' => 2.0];
        }
        if ($pct >= 33.0) {
            return ['grade' => 'D', 'point' => 1.0];
        }

        return ['grade' => 'F', 'point' => 0.0];
    }

    /**
     * Matches `App\Http\Controllers\ResultController::getFinalGrade()`.
     */
    private function gradeFromGpa(float $gpa): string
    {
        if ($gpa >= 5.0) {
            return 'A+';
        }
        if ($gpa >= 4.0) {
            return 'A';
        }
        if ($gpa >= 3.5) {
            return 'A-';
        }
        if ($gpa >= 3.0) {
            return 'B';
        }
        if ($gpa >= 2.0) {
            return 'C';
        }
        if ($gpa >= 1.0) {
            return 'D';
        }

        return 'F';
    }
}
