<?php

namespace App\Services\Results;

use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\Subject;
use App\Services\Students\StudentCohortResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfInstance;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Stateless, strictly read-only service powering both the ERP `/results/generate`
 * Academic Progress Report PDF and the isolated Public Result Search PDF API.
 */
class AcademicProgressReportService
{
    private const PLACEHOLDER_PHOTO_PATHS = [
        'img/boy.png',
        'img/girl.png',
        'img/boy_thumb.png',
        'img/girl_thumb.png',
        'img/default-student.png',
        'student_photos/boy.png',
        'student_photos/girl.png',
    ];
    /**
     * Build a complete single-student Academic Progress Report payload for a given
     * student, exam, and session year — safely supporting historical/promoted/inactive records.
     *
     * @return array<string, mixed>|null
     */
    public function buildSingleStudentReport(
        Student $student,
        Exam $exam,
        SessionYear $sessionYear,
        ?int $historicalClassId = null,
        ?int $historicalSectionId = null,
        ?string $historicalRollNumber = null
    ): ?array {
        $displayStudent = clone $student;
        $displayStudent->loadMissing(['schoolClass', 'branch', 'section', 'shift', 'sessionYear']);

        $effectiveClassId = $historicalClassId ?? (int) $displayStudent->class_id;

        if ($historicalClassId !== null && (int) $displayStudent->class_id !== $historicalClassId) {
            $historicalClass = Classes::withoutGlobalScope('custom_order')->find($historicalClassId);
            if ($historicalClass instanceof Classes) {
                $displayStudent->class_id = $historicalClassId;
                $displayStudent->setRelation('schoolClass', $historicalClass);
            }
        }

        if ($historicalSectionId !== null && (int) ($displayStudent->section_id ?? 0) !== $historicalSectionId) {
            $historicalSection = Section::find($historicalSectionId);
            if ($historicalSection instanceof Section) {
                $displayStudent->section_id = $historicalSectionId;
                $displayStudent->setRelation('section', $historicalSection);
            }
        }

        if ($historicalRollNumber !== null && trim($historicalRollNumber) !== '') {
            $displayStudent->roll_number = trim($historicalRollNumber);
        }

        $branchId = $displayStudent->branch_id ? (int) $displayStudent->branch_id : null;
        $schedules = $this->getClassSchedules($effectiveClassId, $branchId);
        $topMarks = $this->getClassTopMarks((int) $sessionYear->id, $effectiveClassId, (int) $exam->id, $branchId);
        $totalClassStudents = $this->getTotalClassStudents($effectiveClassId, (int) $sessionYear->id, (int) $exam->id, $branchId);
        $meritMap = $this->getClassMeritMap((int) $sessionYear->id, $effectiveClassId, (int) $exam->id, true, $branchId);

        return $this->buildSingleReportData(
            $displayStudent,
            $exam,
            $sessionYear,
            $schedules,
            $topMarks,
            $totalClassStudents,
            $this->resolveLogoPath(),
            $this->resolveSignaturePath(),
            $meritMap,
            $historicalClassId
        );
    }

    /**
     * Build single student report data package (exact parity with ERP `/results/generate`).
     *
     * @param  mixed  $schedules
     * @param  mixed  $topMarks
     * @param  mixed  $precomputedMeritMap
     * @return array<string, mixed>|null
     */
    public function buildSingleReportData(
        Student $student,
        Exam $exam,
        SessionYear $sessionYear,
        $schedules,
        $topMarks,
        int $totalClassStudents,
        string $logoSrc,
        string $signatureSrc,
        $precomputedMeritMap = null,
        ?int $classIdOverride = null,
        ?Collection $preloadedMarks = null,
        ?Subject $preloadedSbaSubject = null,
        bool $sbaSubjectResolved = false
    ): ?array {
        $effectiveClassId = $classIdOverride ?? (int) $student->class_id;

        $marks = $preloadedMarks ?? Mark::with('subject')
            ->where('student_id', $student->id)
            ->where('exam_id', $exam->id)
            ->where('session_year_id', $sessionYear->id)
            ->when($classIdOverride !== null, static fn ($q) => $q->where('class_id', $classIdOverride))
            ->whereHas('subject')
            ->get();

        if ($marks->isEmpty()) {
            return null;
        }

        $subjectResults = [];
        $totalMarks = 0.0;
        $totalGradePoints = 0.0;
        $hasFailed = false;

        foreach ($marks as $mark) {
            $subId = $mark->subject_id;
            $fullMarks = isset($schedules[$subId]) ? (float) $schedules[$subId]->full_marks : 100.00;
            if ($fullMarks <= 0) {
                $fullMarks = 100.00;
            }

            $total = (float) $mark->total_mark;
            $gradeInfo = $this->getGradeAndPoint($total, $fullMarks);

            if ($gradeInfo['grade'] === 'F') {
                $hasFailed = true;
            }

            $subjectResults[] = [
                'subject_name' => self::formatSubjectName($mark->subject->subject_name),
                'subject_code' => $mark->subject->subject_code ?? '',
                'full_marks'   => (int) $fullMarks,
                'ct_mark'      => (float) $mark->ct_mark,
                'mcq_mark'     => (float) $mark->mcq_mark,
                'written_mark' => (float) $mark->written_mark,
                'total_mark'   => $total,
                'letter_grade' => $gradeInfo['grade'],
                'grade_point'  => $gradeInfo['point'],
                'top_mark'     => (float) ($topMarks[$subId] ?? $total),
            ];

            $totalMarks += $total;
            $totalGradePoints += $gradeInfo['point'];
        }

        // Ensure S.B.A is present in the report if not already entered in student's marks
        $existingSubIds = $marks->pluck('subject_id')->toArray();
        $sbaSubject = null;
        $sbaSchedule = null;

        if (isset($schedules)) {
            foreach ($schedules as $sSubId => $sch) {
                $schSub = $sch->subject ?? Subject::find($sSubId);
                if ($schSub && stripos((string) $schSub->subject_name, 'S.B.A') !== false) {
                    $sbaSubject = $schSub;
                    $sbaSchedule = $sch;
                    break;
                }
            }
        }

        if (!$sbaSubject) {
            if ($sbaSubjectResolved) {
                $sbaSubject = $preloadedSbaSubject;
            } else {
                $sbaSubject = Subject::where('class_id', $effectiveClassId)
                    ->where('subject_name', 'like', '%S.B.A%')
                    ->first();
            }
        }

        if ($sbaSubject && !in_array($sbaSubject->id, $existingSubIds, true)) {
            $fullMarks = $sbaSchedule && $sbaSchedule->full_marks > 0 ? (float) $sbaSchedule->full_marks : 100.00;
            $subjectResults[] = [
                'subject_name' => self::formatSubjectName($sbaSubject->subject_name),
                'subject_code' => $sbaSubject->subject_code ?? '',
                'full_marks'   => (int) $fullMarks,
                'ct_mark'      => 0.0,
                'mcq_mark'     => 0.0,
                'written_mark' => 0.0,
                'total_mark'   => 0.0,
                'letter_grade' => '-',
                'grade_point'  => 0.0,
                'top_mark'     => (float) ($topMarks[$sbaSubject->id] ?? 0.0),
            ];
        }

        $gradedSubjects = array_filter($subjectResults, static fn (array $r): bool => $r['letter_grade'] !== '-');
        $subjectCount = count($gradedSubjects);
        $cgpa = (!$hasFailed && $subjectCount > 0) ? round($totalGradePoints / $subjectCount, 2) : 0.00;
        $finalGrade = $hasFailed ? 'F' : $this->getFinalGrade($cgpa);
        $remark = $this->getRemark($cgpa, $hasFailed);

        $meritPosition = $this->calculateMeritPositions(
            (int) $sessionYear->id,
            $student->branch_id,
            $effectiveClassId,
            (int) $exam->id,
            (int) $student->id,
            $student->section_id,
            $student->shift_id,
            $precomputedMeritMap
        );

        $attendance = $this->getAttendanceForStudent((int) $student->id, (int) $sessionYear->id);
        $photoSrc = $this->resolveStudentPhotoPath($student);

        return [
            'student'            => $student,
            'exam'               => $exam,
            'sessionYear'        => $sessionYear,
            'subjectResults'     => $subjectResults,
            'totalMarks'         => $totalMarks,
            'cgpa'               => $cgpa,
            'finalGrade'         => $finalGrade,
            'remark'             => $remark,
            'meritPosition'      => $meritPosition,
            'attendance'         => $attendance,
            'totalClassStudents' => $totalClassStudents,
            'logoSrc'            => $logoSrc,
            'photoSrc'           => $photoSrc,
            'signatureSrc'       => $signatureSrc,
        ];
    }

    /**
     * Render one or more single-exam report packages using the exact ERP A4 Portrait template.
     *
     * @param  list<array<string, mixed>>  $reports
     */
    public function renderSingleReportPdf(array $reports, ?string $publishDateFormatted = null): DomPdfInstance
    {
        $resolvedPublishDate = ($publishDateFormatted !== null && trim($publishDateFormatted) !== '')
            ? trim($publishDateFormatted)
            : Carbon::now('Asia/Dhaka')->format('d M, Y');

        $data = array_merge([
            'reports'              => $reports,
            'publishDateFormatted' => $resolvedPublishDate,
        ], self::getFontPaths());

        return Pdf::setPaper('a4', 'portrait')
            ->loadView('pages.results.marksheet_single_pdf', $data);
    }

    /**
     * Render a single-student report package directly to raw PDF binary bytes.
     *
     * @param  array<string, mixed>  $report
     */
    public function renderSingleReportPdfBinary(array $report, ?string $publishDateFormatted = null): string
    {
        return $this->renderSingleReportPdf([$report], $publishDateFormatted)->output();
    }

    /**
     * Resolve the 3 terminal exams strictly inside a single `session_year_id`.
     * Never calls `Exam::all()`, preventing future cross-session collisions.
     *
     * @return array{exam1: ?Exam, exam2: ?Exam, exam3: ?Exam}
     */
    public function resolveSessionTermExams(int $sessionYearId, ?int $preferredFinalExamId = null): array
    {
        $sessionExams = Exam::query()
            ->where('session_year_id', $sessionYearId)
            ->orderBy('id')
            ->get();

        if ($sessionExams->isEmpty()) {
            return ['exam1' => null, 'exam2' => null, 'exam3' => null];
        }

        $exam3 = null;
        if ($preferredFinalExamId !== null && $preferredFinalExamId > 0) {
            $exam3 = $sessionExams->firstWhere('id', $preferredFinalExamId);
        }
        if (!$exam3 instanceof Exam) {
            $exam3 = $sessionExams->first(
                static fn (Exam $e): bool => stripos((string) $e->name, 'annual') !== false
                    || stripos((string) $e->name, '3rd') !== false
            ) ?? $sessionExams->first(
                static fn (Exam $e): bool => stripos((string) $e->name, 'final') !== false
            );
        }

        $exam3Id = $exam3 instanceof Exam ? (int) $exam3->id : null;

        $exam1 = $sessionExams->first(
            static fn (Exam $e): bool => (int) $e->id !== $exam3Id
                && stripos((string) $e->name, '1st') !== false
                && stripos((string) $e->name, 'term') !== false
        ) ?? $sessionExams->first(
            static fn (Exam $e): bool => (int) $e->id !== $exam3Id
                && stripos((string) $e->name, '1st') !== false
        );

        $exam1Id = $exam1 instanceof Exam ? (int) $exam1->id : null;

        $exam2 = $sessionExams->first(
            static fn (Exam $e): bool => (int) $e->id !== $exam3Id
                && (int) $e->id !== $exam1Id
                && stripos((string) $e->name, '2nd') !== false
                && stripos((string) $e->name, 'term') !== false
        ) ?? $sessionExams->first(
            static fn (Exam $e): bool => (int) $e->id !== $exam3Id
                && (int) $e->id !== $exam1Id
                && stripos((string) $e->name, '2nd') !== false
        );

        $usedIds = array_values(array_filter([
            $exam1 instanceof Exam ? (int) $exam1->id : null,
            $exam2 instanceof Exam ? (int) $exam2->id : null,
            $exam3 instanceof Exam ? (int) $exam3->id : null,
        ]));

        foreach ($sessionExams as $candidate) {
            if (in_array((int) $candidate->id, $usedIds, true)) {
                continue;
            }
            if (!$exam1 instanceof Exam) {
                $exam1 = $candidate;
                $usedIds[] = (int) $candidate->id;
            } elseif (!$exam2 instanceof Exam) {
                $exam2 = $candidate;
                $usedIds[] = (int) $candidate->id;
            } elseif (!$exam3 instanceof Exam) {
                $exam3 = $candidate;
                $usedIds[] = (int) $candidate->id;
            }
        }

        return [
            'exam1' => $exam1 instanceof Exam ? $exam1 : null,
            'exam2' => $exam2 instanceof Exam ? $exam2 : null,
            'exam3' => $exam3 instanceof Exam ? $exam3 : null,
        ];
    }

    /**
     * Resolve `[exam1Id, exam2Id, exam3Id]` strictly within the given `session_year_id`.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public function resolveSessionTermExamIds(int $sessionYearId, ?int $preferredFinalExamId = null): array
    {
        $terms = $this->resolveSessionTermExams($sessionYearId, $preferredFinalExamId);

        return [
            $terms['exam1'] ? (int) $terms['exam1']->id : 0,
            $terms['exam2'] ? (int) $terms['exam2']->id : 0,
            $terms['exam3'] ? (int) $terms['exam3']->id : 0,
        ];
    }

    /**
     * Build a complete single-student Combined 3-Terms Academic Progress Report payload,
     * strictly branch-scoped and supporting historical/promoted/inactive student records.
     *
     * @return array<string, mixed>|null
     */
    public function buildCombinedStudentReport(
        Student $student,
        SessionYear $sessionYear,
        ?int $preferredFinalExamId = null,
        ?int $historicalClassId = null,
        ?int $historicalSectionId = null,
        ?string $historicalRollNumber = null
    ): ?array {
        $displayStudent = clone $student;
        $displayStudent->loadMissing(['schoolClass', 'branch', 'section', 'shift', 'sessionYear']);

        $effectiveClassId = $historicalClassId ?? (int) $displayStudent->class_id;

        if ($historicalClassId !== null && (int) $displayStudent->class_id !== $historicalClassId) {
            $historicalClass = Classes::withoutGlobalScope('custom_order')->find($historicalClassId);
            if ($historicalClass instanceof Classes) {
                $displayStudent->class_id = $historicalClassId;
                $displayStudent->setRelation('schoolClass', $historicalClass);
            }
        }

        if ($historicalSectionId !== null && (int) ($displayStudent->section_id ?? 0) !== $historicalSectionId) {
            $historicalSection = Section::find($historicalSectionId);
            if ($historicalSection instanceof Section) {
                $displayStudent->section_id = $historicalSectionId;
                $displayStudent->setRelation('section', $historicalSection);
            }
        }

        if ($historicalRollNumber !== null && trim($historicalRollNumber) !== '') {
            $displayStudent->roll_number = trim($historicalRollNumber);
        }

        $branchId = $displayStudent->branch_id ? (int) $displayStudent->branch_id : null;
        $terms = $this->resolveSessionTermExams((int) $sessionYear->id, $preferredFinalExamId);
        $exam1 = $terms['exam1'];
        $exam2 = $terms['exam2'];
        $exam3 = $terms['exam3'];

        $exam1Id = $exam1 ? (int) $exam1->id : 0;
        $exam2Id = $exam2 ? (int) $exam2->id : 0;
        $exam3Id = $exam3 ? (int) $exam3->id : 0;
        $validExamIds = array_values(array_filter([$exam1Id, $exam2Id, $exam3Id]));

        if (empty($validExamIds)) {
            return null;
        }

        $schedules = $this->getClassSchedules($effectiveClassId, $branchId);
        $topMarksTerm3 = $exam3Id > 0
            ? $this->getClassTopMarks((int) $sessionYear->id, $effectiveClassId, $exam3Id, $branchId)
            : collect();
        $combinedTopMarks = $this->getClassCombinedTopMarks(
            (int) $sessionYear->id,
            $effectiveClassId,
            $validExamIds,
            $branchId
        );
        $cohortFallbackExamId = $exam3Id > 0 ? $exam3Id : ($exam2Id > 0 ? $exam2Id : $exam1Id);
        $totalClassStudents = $this->getTotalClassStudents(
            $effectiveClassId,
            (int) $sessionYear->id,
            $cohortFallbackExamId,
            $branchId
        );

        $meritMaps = [];
        foreach ([$exam1Id, $exam2Id, $exam3Id] as $termId) {
            if ($termId > 0) {
                $meritMaps[$termId] = $this->getClassMeritMap(
                    (int) $sessionYear->id,
                    $effectiveClassId,
                    $termId,
                    true,
                    $branchId
                );
            }
        }

        return $this->buildCombinedReportData(
            $displayStudent,
            $sessionYear,
            $exam1,
            $exam2,
            $exam3,
            $schedules,
            $topMarksTerm3,
            $combinedTopMarks,
            $totalClassStudents,
            $this->resolveLogoPath(),
            $this->resolveSignaturePath(),
            $meritMaps,
            null,
            null,
            null,
            false,
            $effectiveClassId,
            $branchId
        );
    }

    /**
     * Build combined 3-term student report data package (exact parity with ERP `/results/generate`).
     * Filters marks strictly to the 3 resolved term exams (preventing orphan mark leakage)
     * and scopes merit calculations to `$classIdOverride` & `$branchId`.
     *
     * @param  mixed  $schedules
     * @param  mixed  $topMarksTerm3
     * @param  mixed  $combinedTopMarks
     * @return array<string, mixed>|null
     */
    public function buildCombinedReportData(
        Student $student,
        SessionYear $sessionYear,
        ?Exam $exam1,
        ?Exam $exam2,
        ?Exam $exam3,
        $schedules,
        $topMarksTerm3,
        $combinedTopMarks,
        int $totalClassStudents,
        string $logoSrc,
        string $signatureSrc,
        array $meritMaps = [],
        ?Collection $preloadedMarks = null,
        ?Collection $preloadedSubjects = null,
        ?Subject $preloadedSbaSubject = null,
        bool $sbaSubjectResolved = false,
        ?int $classIdOverride = null,
        ?int $branchId = null
    ): ?array {
        $exam1Id = $exam1 ? (int) $exam1->id : 0;
        $exam2Id = $exam2 ? (int) $exam2->id : 0;
        $exam3Id = $exam3 ? (int) $exam3->id : 0;
        $validTermExamIds = array_values(array_filter([$exam1Id, $exam2Id, $exam3Id]));

        if (empty($validTermExamIds)) {
            return null;
        }

        $effectiveClassId = $classIdOverride ?? (int) $student->class_id;
        $effectiveBranchId = $branchId !== null && $branchId > 0
            ? $branchId
            : ($student->branch_id ? (int) $student->branch_id : null);

        if ($preloadedMarks !== null) {
            $allStudentMarks = $preloadedMarks
                ->filter(static fn ($m): bool => in_array((int) $m->exam_id, $validTermExamIds, true))
                ->values();
        } else {
            $allStudentMarks = Mark::with('subject')
                ->where('student_id', $student->id)
                ->where('session_year_id', $sessionYear->id)
                ->whereIn('exam_id', $validTermExamIds)
                ->when($classIdOverride !== null, static fn ($q) => $q->where('class_id', $classIdOverride))
                ->whereHas('subject')
                ->get();
        }

        if ($allStudentMarks->isEmpty()) {
            return null;
        }

        $marks1 = $allStudentMarks->where('exam_id', $exam1Id)->keyBy('subject_id');
        $marks2 = $allStudentMarks->where('exam_id', $exam2Id)->keyBy('subject_id');
        $marks3 = $allStudentMarks->where('exam_id', $exam3Id)->keyBy('subject_id');

        $subjectIds = $allStudentMarks->pluck('subject_id')->unique();

        // Ensure S.B.A is present in subjects list if scheduled for class
        if (isset($schedules)) {
            foreach ($schedules as $sSubId => $sch) {
                $schSub = $sch->subject
                    ?? ($preloadedSubjects ? $preloadedSubjects->get($sSubId) : null)
                    ?? ($sbaSubjectResolved ? null : Subject::find($sSubId));
                if ($schSub && stripos((string) $schSub->subject_name, 'S.B.A') !== false) {
                    if (!$subjectIds->contains($sSubId)) {
                        $subjectIds->push($sSubId);
                    }
                }
            }
        }
        if ($preloadedSbaSubject && !$subjectIds->contains($preloadedSbaSubject->id) && isset($schedules[$preloadedSbaSubject->id])) {
            $subjectIds->push($preloadedSbaSubject->id);
        }

        if ($preloadedSubjects !== null) {
            $subjects = $preloadedSubjects->only($subjectIds->all());
            $missingIds = $subjectIds->diff($subjects->keys());
            if ($missingIds->isNotEmpty()) {
                $extra = Subject::whereIn('id', $missingIds->all())->get()->keyBy('id');
                $subjects = $subjects->union($extra);
            }
        } else {
            $subjects = Subject::whereIn('id', $subjectIds)->get()->keyBy('id');
        }

        $combinedSubjectResults = [];
        $grandTotalMarks = 0;
        $totalGradePoints = 0;
        $hasFailed = false;

        $term1TotalMarks = 0.0;
        $term2TotalMarks = 0.0;
        $term3TotalMarks = 0.0;

        $term1GradePoints = 0.0;
        $term2GradePoints = 0.0;
        $term3GradePoints = 0.0;

        $term1GradedCount = 0;
        $term2GradedCount = 0;
        $term3GradedCount = 0;

        $term1HasFailed = false;
        $term2HasFailed = false;
        $term3HasFailed = false;

        foreach ($subjects as $subId => $subject) {
            $m1 = $marks1->get($subId);
            $m2 = $marks2->get($subId);
            $m3 = $marks3->get($subId);

            $fullMark = isset($schedules[$subId]) ? (float) $schedules[$subId]->full_marks : 100.00;
            if ($fullMark <= 0) {
                $fullMark = 100.00;
            }

            $t1Total = $m1 ? (float) $m1->total_mark : 0.00;
            $t2Total = $m2 ? (float) $m2->total_mark : 0.00;
            $t3Total = $m3 ? (float) $m3->total_mark : 0.00;

            $term1Grade = $this->getGradeAndPoint($t1Total, $fullMark);
            $term2Grade = $this->getGradeAndPoint($t2Total, $fullMark);
            $term3Grade = $this->getGradeAndPoint($t3Total, $fullMark);

            $finalTotal = $t1Total + $t2Total + $t3Total;
            $finalFullMarks = $fullMark * 3;
            $finalGradeInfo = $this->getGradeAndPoint($finalTotal, $finalFullMarks);

            $hasAnyMarks = ($m1 !== null || $m2 !== null || $m3 !== null);
            if ($hasAnyMarks && $finalGradeInfo['grade'] === 'F') {
                $hasFailed = true;
            }

            $term1TotalMarks += $t1Total;
            $term2TotalMarks += $t2Total;
            $term3TotalMarks += $t3Total;

            if ($m1 !== null) {
                $term1GradedCount++;
                $term1GradePoints += $term1Grade['point'];
                if ($term1Grade['grade'] === 'F') {
                    $term1HasFailed = true;
                }
            }
            if ($m2 !== null) {
                $term2GradedCount++;
                $term2GradePoints += $term2Grade['point'];
                if ($term2Grade['grade'] === 'F') {
                    $term2HasFailed = true;
                }
            }
            if ($m3 !== null) {
                $term3GradedCount++;
                $term3GradePoints += $term3Grade['point'];
                if ($term3Grade['grade'] === 'F') {
                    $term3HasFailed = true;
                }
            }

            $combinedSubjectResults[] = [
                'subject_name' => self::formatSubjectName($subject->subject_name),
                'full_marks'   => (int) $fullMark,
                'term1'        => [
                    'ct'           => $m1 ? (float) $m1->ct_mark : 0.00,
                    'mt'           => $m1 ? (float) $m1->mcq_mark : 0.00,
                    'terminal'     => $m1 ? (float) $m1->written_mark : 0.00,
                    'total'        => $t1Total,
                    'letter_grade' => $term1Grade['grade'],
                    'grade_point'  => $term1Grade['point'],
                ],
                'term2'        => [
                    'ct'           => $m2 ? (float) $m2->ct_mark : 0.00,
                    'mt'           => $m2 ? (float) $m2->mcq_mark : 0.00,
                    'terminal'     => $m2 ? (float) $m2->written_mark : 0.00,
                    'total'        => $t2Total,
                    'letter_grade' => $term2Grade['grade'],
                    'grade_point'  => $term2Grade['point'],
                ],
                'term3'        => [
                    'ct'           => $m3 ? (float) $m3->ct_mark : 0.00,
                    'mt'           => $m3 ? (float) $m3->mcq_mark : 0.00,
                    'terminal'     => $m3 ? (float) $m3->written_mark : 0.00,
                    'total'        => $t3Total,
                    'letter_grade' => $term3Grade['grade'],
                    'grade_point'  => $term3Grade['point'],
                    'top_mark'     => (float) ($topMarksTerm3[$subId] ?? $t3Total),
                ],
                'final'        => [
                    'total'        => $finalTotal,
                    'letter_grade' => $finalGradeInfo['grade'],
                    'grade_point'  => $finalGradeInfo['point'],
                    'top_mark'     => (float) ($combinedTopMarks[$subId] ?? $finalTotal),
                ],
            ];

            $grandTotalMarks += $finalTotal;
            $totalGradePoints += $finalGradeInfo['point'];
        }

        // Preserve exact existing ERP Combined CGPA denominator for 100% parity
        $subjectCount = count($combinedSubjectResults);
        $cgpa = (!$hasFailed && $subjectCount > 0) ? round($totalGradePoints / $subjectCount, 2) : 0.00;
        $finalGrade = $hasFailed ? 'F' : $this->getFinalGrade($cgpa);
        $remark = $this->getRemark($cgpa, $hasFailed);

        $term1HasMarks = $term1GradedCount > 0;
        $term2HasMarks = $term2GradedCount > 0;
        $term3HasMarks = $term3GradedCount > 0;

        $term1Cgpa = ($term1HasMarks && !$term1HasFailed) ? round($term1GradePoints / $term1GradedCount, 2) : 0.00;
        $term1FinalGrade = $term1HasMarks ? ($term1HasFailed ? 'F' : $this->getFinalGrade($term1Cgpa)) : '-';

        $term2Cgpa = ($term2HasMarks && !$term2HasFailed) ? round($term2GradePoints / $term2GradedCount, 2) : 0.00;
        $term2FinalGrade = $term2HasMarks ? ($term2HasFailed ? 'F' : $this->getFinalGrade($term2Cgpa)) : '-';

        $term3Cgpa = ($term3HasMarks && !$term3HasFailed) ? round($term3GradePoints / $term3GradedCount, 2) : 0.00;
        $term3FinalGrade = $term3HasMarks ? ($term3HasFailed ? 'F' : $this->getFinalGrade($term3Cgpa)) : '-';

        $examMerits = [];
        $activeTerms = [
            ['exam' => $exam3, 'id' => $exam3Id],
            ['exam' => $exam2, 'id' => $exam2Id],
            ['exam' => $exam1, 'id' => $exam1Id],
        ];

        foreach ($activeTerms as $t) {
            if (!$t['exam']) {
                continue;
            }
            $termMeritMap = $meritMaps[$t['id']] ?? null;
            $pos = $this->calculateMeritPositions(
                (int) $sessionYear->id,
                $effectiveBranchId,
                $effectiveClassId,
                $t['id'],
                (int) $student->id,
                $student->section_id,
                $student->shift_id,
                $termMeritMap,
                $classIdOverride !== null
            );
            $examMerits[] = [
                'exam_name'    => $t['exam']->name,
                'section_wise' => $pos['section_wise'],
                'shift_wise'   => $pos['shift_wise'],
                'class_wise'   => $pos['class_wise'],
                'working_days' => '',
                'present'      => '',
                'absent'       => '',
            ];
        }

        $photoSrc = $this->resolveStudentPhotoPath($student);

        return [
            'student'                => $student,
            'sessionYear'            => $sessionYear,
            'finalExamName'          => $exam3 ? $exam3->name : 'Annual Exam',
            'combinedSubjectResults' => $combinedSubjectResults,
            'grandTotalMarks'        => $grandTotalMarks,
            'term1TotalMarks'        => $term1TotalMarks,
            'term2TotalMarks'        => $term2TotalMarks,
            'term3TotalMarks'        => $term3TotalMarks,
            'term1HasMarks'          => $term1HasMarks,
            'term2HasMarks'          => $term2HasMarks,
            'term3HasMarks'          => $term3HasMarks,
            'term1Cgpa'              => $term1Cgpa,
            'term1FinalGrade'        => $term1FinalGrade,
            'term2Cgpa'              => $term2Cgpa,
            'term2FinalGrade'        => $term2FinalGrade,
            'term3Cgpa'              => $term3Cgpa,
            'term3FinalGrade'        => $term3FinalGrade,
            'cgpa'                   => $cgpa,
            'finalGrade'             => $finalGrade,
            'remark'                 => $remark,
            'examMerits'             => $examMerits,
            'totalClassStudents'     => $totalClassStudents,
            'logoSrc'                => $logoSrc,
            'photoSrc'               => $photoSrc,
            'signatureSrc'           => $signatureSrc,
        ];
    }

    /**
     * Render one or more Combined 3-Terms report packages using the exact ERP A4 Landscape template.
     *
     * @param  list<array<string, mixed>>  $reports
     */
    public function renderCombinedReportPdf(array $reports, ?string $publishDateFormatted = null): DomPdfInstance
    {
        $resolvedPublishDate = ($publishDateFormatted !== null && trim($publishDateFormatted) !== '')
            ? trim($publishDateFormatted)
            : Carbon::now('Asia/Dhaka')->format('d M, Y');

        $data = array_merge([
            'reports'              => $reports,
            'publishDateFormatted' => $resolvedPublishDate,
        ], self::getFontPaths());

        return Pdf::loadView('pages.results.marksheet_combined_pdf', $data)->setPaper('a4', 'landscape');
    }

    /**
     * Render a single-student Combined 3-Terms report package directly to raw PDF binary bytes.
     *
     * @param  array<string, mixed>  $report
     */
    public function renderCombinedReportPdfBinary(array $report, ?string $publishDateFormatted = null): string
    {
        return $this->renderCombinedReportPdf([$report], $publishDateFormatted)->output();
    }

    public function getClassSchedules(int $classId, ?int $branchId = null): Collection
    {
        $schedules = ExamSchedule::with('subject')
            ->where('class_id', $classId)
            ->when($branchId, static fn ($q) => $q->where('branch_id', $branchId))
            ->get()
            ->keyBy('subject_id');

        if ($schedules->isEmpty()) {
            $schedules = ExamSchedule::with('subject')
                ->where('class_id', $classId)
                ->get()
                ->keyBy('subject_id');
        }

        return $schedules;
    }

    public function getClassTopMarks(int $sessionYearId, int $classId, int $examId, ?int $branchId = null): Collection
    {
        return Mark::where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->where('exam_id', $examId)
            ->when($branchId !== null && $branchId > 0, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereHas('subject')
            ->groupBy('subject_id')
            ->selectRaw('subject_id, MAX(total_mark) as top_mark')
            ->pluck('top_mark', 'subject_id');
    }

    /**
     * Branch-scoped combined 3-term highest total marks per subject.
     *
     * @param  array<int, int|string|null>  $examIds
     * @return array<int, float>
     */
    public function getClassCombinedTopMarks(int $sessionYearId, int $classId, array $examIds, ?int $branchId = null): array
    {
        $validExamIds = array_values(array_filter(array_map('intval', $examIds)));
        if (empty($validExamIds)) {
            return [];
        }

        return Mark::where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->whereIn('exam_id', $validExamIds)
            ->when($branchId !== null && $branchId > 0, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereHas('subject')
            ->groupBy('student_id', 'subject_id')
            ->selectRaw('subject_id, SUM(total_mark) as sum_total')
            ->get()
            ->groupBy('subject_id')
            ->map(static fn (Collection $group): float => (float) $group->max('sum_total'))
            ->all();
    }

    public function getTotalClassStudents(int $classId, int $sessionYearId, ?int $examId = null, ?int $branchId = null): int
    {
        $cohortIds = app(StudentCohortResolver::class)->resolveCohortIds(
            $sessionYearId,
            ($branchId !== null && $branchId > 0) ? $branchId : null,
            $classId,
            null,
            null,
            false
        );

        if ($examId !== null) {
            $markedIds = Mark::where('session_year_id', $sessionYearId)
                ->where('class_id', $classId)
                ->where('exam_id', $examId)
                ->when($branchId !== null && $branchId > 0, static fn ($q) => $q->where('branch_id', $branchId))
                ->distinct()
                ->pluck('student_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $cohortIds = array_values(array_unique(array_merge($cohortIds, $markedIds)));
        }

        return count($cohortIds);
    }

    /**
     * @return array{grade: string, point: float, comment: string}
     */
    public function getGradeAndPoint(float $obtainedMarks, float $fullMarks): array
    {
        if ($fullMarks <= 0) {
            $fullMarks = 100.00;
        }
        $pct = ($obtainedMarks / $fullMarks) * 100;

        if ($pct >= 80) {
            return ['grade' => 'A+', 'point' => 5.0, 'comment' => 'Excellent'];
        }
        if ($pct >= 70) {
            return ['grade' => 'A',  'point' => 4.0, 'comment' => 'Very Good'];
        }
        if ($pct >= 60) {
            return ['grade' => 'A-', 'point' => 3.5, 'comment' => 'Good'];
        }
        if ($pct >= 50) {
            return ['grade' => 'B',  'point' => 3.0, 'comment' => 'Average'];
        }
        if ($pct >= 40) {
            return ['grade' => 'C',  'point' => 2.0, 'comment' => 'Poor'];
        }
        if ($pct >= 33) {
            return ['grade' => 'D',  'point' => 1.0, 'comment' => 'Very Poor'];
        }

        return ['grade' => 'F', 'point' => 0.0, 'comment' => 'Fail'];
    }

    public function getFinalGrade(float $cgpa): string
    {
        if ($cgpa >= 5.0) {
            return 'A+';
        }
        if ($cgpa >= 4.0) {
            return 'A';
        }
        if ($cgpa >= 3.5) {
            return 'A-';
        }
        if ($cgpa >= 3.0) {
            return 'B';
        }
        if ($cgpa >= 2.0) {
            return 'C';
        }
        if ($cgpa >= 1.0) {
            return 'D';
        }

        return 'F';
    }

    public function getRemark(float $gpa, bool $isFailed): string
    {
        if ($isFailed || $gpa == 0) {
            return 'Fail';
        }
        if ($gpa >= 5.0) {
            return 'Excellent';
        }
        if ($gpa >= 4.0) {
            return 'Very Good';
        }
        if ($gpa >= 3.5) {
            return 'Good';
        }
        if ($gpa >= 3.0) {
            return 'Average';
        }
        if ($gpa >= 2.0) {
            return 'Poor';
        }

        return 'Very Poor';
    }

    /**
     * Precompute Section-wise, Shift-wise, and Class-wise dense merit ranks for a class.
     *
     * @return array<int, array{class_wise: int, section_wise: int, shift_wise: int}>
     */
    public function getClassMeritMap(
        ?int $sessionYearId,
        ?int $classId,
        ?int $examId,
        bool $fallbackToMarkedCohort = false,
        ?int $branchId = null
    ): array {
        if (!$examId || !$classId || !$sessionYearId) {
            return [];
        }

        $allMarks = Mark::where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->where('exam_id', $examId)
            ->when($branchId !== null && $branchId > 0, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereHas('subject')
            ->get();

        if ($allMarks->isEmpty()) {
            return [];
        }

        $cohortResolver = app(StudentCohortResolver::class);
        $students = $cohortResolver->forCohort(
            $sessionYearId,
            ($branchId !== null && $branchId > 0) ? $branchId : null,
            $classId,
            null,
            null,
            false,
            ['section', 'shift']
        )->keyBy(static fn (Student $s): int => (int) $s->id);

        $fallbackStudentIds = [];
        if ($fallbackToMarkedCohort) {
            $missingMarkedIds = $allMarks->pluck('student_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->reject(static fn (int $id): bool => $students->has($id))
                ->values()
                ->all();

            if (!empty($missingMarkedIds)) {
                $fallbackStudentIds = array_fill_keys($missingMarkedIds, true);
                $extras = Student::whereIn('id', $missingMarkedIds)->get();
                foreach ($extras as $extra) {
                    $students->put((int) $extra->id, $cohortResolver->resolveForStudentSession($extra, $sessionYearId, $classId));
                }
            }
        }

        $students = $students->values();

        $marksByStudent = $allMarks->groupBy('student_id');
        $scores = [];

        foreach ($students as $st) {
            $stMarks = $marksByStudent->get($st->id);
            if (!$stMarks || $stMarks->isEmpty()) {
                continue;
            }

            $total = $stMarks->sum('total_mark');
            $points = $stMarks->sum('grade_point');
            $count = $stMarks->count();
            $failed = $stMarks->contains(static fn ($m): bool => $m->letter_grade === 'F' || $m->letter_grade === 'Fail');

            $gpa = (!$failed && $count > 0) ? ($points / $count) : 0.00;
            $firstMarkSectionId = $stMarks->first()?->section_id;

            $scores[] = [
                'student_id' => $st->id,
                'section_id' => isset($fallbackStudentIds[(int) $st->id]) ? ($firstMarkSectionId ?? $st->section_id) : $st->section_id,
                'shift_id'   => $st->shift_id,
                'failed'     => $failed,
                'gpa'        => $gpa,
                'total'      => $total,
            ];
        }

        usort($scores, static function (array $a, array $b): int {
            $aFail = ($a['failed'] ?? false);
            $bFail = ($b['failed'] ?? false);
            if ($aFail !== $bFail) {
                return $aFail ? 1 : -1;
            }
            if ($a['gpa'] == $b['gpa']) {
                return $b['total'] <=> $a['total'];
            }

            return $b['gpa'] <=> $a['gpa'];
        });

        $merits = [];
        $currentClassRank = 0;
        $prevClassScore = null;

        $secRanks = [];
        $prevSecScores = [];

        $shiftRanks = [];
        $prevShiftScores = [];

        foreach ($scores as $s) {
            $secId = $s['section_id'] ?? 0;
            $shId = $s['shift_id'] ?? 0;
            $scoreKey = ($s['failed'] ? 'FAIL_' : 'PASS_') . ((float) $s['gpa']) . '_' . ((float) $s['total']);

            if ($scoreKey !== $prevClassScore) {
                $currentClassRank++;
                $prevClassScore = $scoreKey;
            }

            if (!isset($secRanks[$secId])) {
                $secRanks[$secId] = 1;
                $prevSecScores[$secId] = $scoreKey;
            } elseif ($scoreKey !== $prevSecScores[$secId]) {
                $secRanks[$secId]++;
                $prevSecScores[$secId] = $scoreKey;
            }

            if (!isset($shiftRanks[$shId])) {
                $shiftRanks[$shId] = 1;
                $prevShiftScores[$shId] = $scoreKey;
            } elseif ($scoreKey !== $prevShiftScores[$shId]) {
                $shiftRanks[$shId]++;
                $prevShiftScores[$shId] = $scoreKey;
            }

            $merits[$s['student_id']] = [
                'class_wise'   => $currentClassRank,
                'section_wise' => $secRanks[$secId],
                'shift_wise'   => $shiftRanks[$shId],
            ];
        }

        return $merits;
    }

    /**
     * @param  mixed  $precomputedMap
     * @return array{class_wise: int|string, section_wise: int|string, shift_wise: int|string}
     */
    public function calculateMeritPositions(
        $sessionYearId,
        $branchId,
        $classId,
        $examId,
        $studentId,
        $sectionId,
        $shiftId,
        $precomputedMap = null,
        bool $fallbackToMarkedCohort = false
    ): array {
        if ($precomputedMap !== null) {
            return $precomputedMap[$studentId] ?? ['class_wise' => '-', 'section_wise' => '-', 'shift_wise' => '-'];
        }

        $map = $this->getClassMeritMap(
            $sessionYearId ? (int) $sessionYearId : null,
            $classId ? (int) $classId : null,
            $examId ? (int) $examId : null,
            $fallbackToMarkedCohort,
            $branchId !== null && (int) $branchId > 0 ? (int) $branchId : null
        );

        return $map[$studentId] ?? ['class_wise' => '-', 'section_wise' => '-', 'shift_wise' => '-'];
    }

    /**
     * @return array{working_days: string, present: string, absent: string}
     */
    public function getAttendanceForStudent(int $studentId, int $sessionYearId): array
    {
        return [
            'working_days' => '',
            'present'      => '',
            'absent'       => '',
        ];
    }

    public function resolveLogoPath(): string
    {
        $logoPath = public_path('img/macs_logo.jpeg');
        if (file_exists($logoPath)) {
            return str_replace('\\', '/', $logoPath);
        }
        $fallbackPng = public_path('img/logo.png');
        if (file_exists($fallbackPng)) {
            return str_replace('\\', '/', $fallbackPng);
        }

        return '';
    }

    public function resolveSignaturePath(): string
    {
        $path = public_path('img/signature.png');
        if (file_exists($path)) {
            return str_replace('\\', '/', $path);
        }

        return '';
    }

    /**
     * Safely resolve a student's local photo path for DomPDF rendering:
     * 1) Uploaded `student_photos/...` on `public` disk (strict traversal + MIME + magic-byte check)
     * 2) Safe static file under `public/` (e.g. `img/boy.png`)
     * 3) Gender-aware fallback to `public/img/{girl|boy}_thumb.png` -> `{girl|boy}.png` -> `boy.png`
     */
    public function resolveStudentPhotoPath(Student $student): string
    {
        $rawPhoto = $student->getRawOriginal('photo');
        if (is_string($rawPhoto)) {
            $trimmed = ltrim(str_replace('\\', '/', trim($rawPhoto)), '/');
            $isPlaceholder = $trimmed === '' || in_array(strtolower($trimmed), self::PLACEHOLDER_PHOTO_PATHS, true);

            if (!$isPlaceholder && $this->isSafeRelativePhotoPath($trimmed)) {
                // Case A: Uploaded student photo stored on `public` disk (`storage/app/public/student_photos/...`)
                if (str_starts_with($trimmed, 'student_photos/')) {
                    $disk = Storage::disk('public');
                    if ($disk->exists($trimmed)) {
                        $absolute = $disk->path($trimmed);
                        if ($this->isValidatedLocalImageInsideRoot($absolute, base_path())) {
                            return str_replace('\\', '/', $absolute);
                        }
                    }
                }

                // Case B: Direct non-placeholder public asset path
                $publicCandidate = public_path($trimmed);
                if ($this->isValidatedLocalImageInsideRoot($publicCandidate, public_path())) {
                    return str_replace('\\', '/', $publicCandidate);
                }
            }
        }

        $isFemale = isset($student->gender) && strtolower(trim((string) $student->gender)) === 'female';
        $thumbName = $isFemale ? 'img/girl_thumb.png' : 'img/boy_thumb.png';
        $fallbackName = $isFemale ? 'img/girl.png' : 'img/boy.png';

        foreach ([$thumbName, $fallbackName, 'img/boy_thumb.png', 'img/boy.png'] as $fallback) {
            $candidate = public_path($fallback);
            if (file_exists($candidate) && is_file($candidate)) {
                return str_replace('\\', '/', $candidate);
            }
        }

        return '';
    }

    /**
     * Helper to return absolute TrueType font paths formatted for DomPDF CSS.
     *
     * @return array<string, string>
     */
    public static function getFontPaths(): array
    {
        return [
            'fontInterRegular'   => str_replace('\\', '/', public_path('fonts/Inter-Regular.ttf')),
            'fontInterSemiBold'  => str_replace('\\', '/', public_path('fonts/Inter-SemiBold.ttf')),
            'fontInterBold'      => str_replace('\\', '/', public_path('fonts/Inter-Bold.ttf')),
            'fontInterExtraBold' => str_replace('\\', '/', public_path('fonts/Inter-ExtraBold.ttf')),
            'fontNotoRegular'    => str_replace('\\', '/', public_path('fonts/NotoSerifBengali-Regular.ttf')),
            'fontNotoBold'       => str_replace('\\', '/', public_path('fonts/NotoSerifBengali-Bold.ttf')),
        ];
    }

    /**
     * Map database Bengali subject names to clean English titles for marksheet and tabulation rendering.
     */
    public static function formatSubjectName(?string $name, bool $short = false): string
    {
        if (empty($name)) {
            return '';
        }

        $trimmed = trim((string) preg_replace('/\s+/u', ' ', str_replace("\xc2\xa0", ' ', $name)));
        $trimmed = strtr($trimmed, [
            "\xe0\xa6\xaf\xe0\xa6\xbc" => "\xe0\xa7\x9f",
            "\xe0\xa6\xa1\xe0\xa6\xbc" => "\xe0\xa7\x9c",
            "\xe0\xa6\xa2\xe0\xa6\xbc" => "\xe0\xa7\x9d",
            "\xe0\xa7\x87\xe0\xa6\xbe" => "\xe0\xa7\x8b",
            "\xe0\xa7\x87\xe0\xa7\x97" => "\xe0\xa7\x8c",
        ]);

        if ($short) {
            $shortMap = [
                'বাংলা' => 'Bangla',
                'বাংলা ১ম পত্র' => 'Bangla 1st Paper',
                'বাংলা ২য় পত্র' => 'Bangla 2nd Paper',
                'বাংলা ২য় পত্র' => 'Bangla 2nd Paper',
                'ইংরেজি' => 'English',
                'ইংরেজী' => 'English',
                'ইংরেজি ১ম পত্র' => 'English 1st Paper',
                'ইংরেজী ১ম পত্র' => 'English 1st Paper',
                'ইংরেজি ২য় পত্র' => 'English 2nd Paper',
                'ইংরেজী ২য় পত্র' => 'English 2nd Paper',
                'গণিত' => 'Mathematics',
                'সাধারণ গণিত' => 'Mathematics',
                'আরবী / ধর্মশিক্ষা' => 'Arabic / Islamic',
                'আরবি / ধর্মশিক্ষা' => 'Arabic / Islamic',
                'আরবী / ধর্ম শিক্ষা' => 'Arabic / Islamic',
                'আরবি / ধর্ম শিক্ষা' => 'Arabic / Islamic',
                'আরবী' => 'Arabic',
                'আরবি' => 'Arabic',
                'ধর্মশিক্ষা' => 'Religious Studies',
                'ধর্ম শিক্ষা' => 'Religious Studies',
                'ধর্ম ও নৈতিক শিক্ষা' => 'Religious Studies',
                'ইসলাম ও নৈতিক শিক্ষা' => 'Islamic Studies',
                'ইসলাম শিক্ষা' => 'Islamic Studies',
                'হিন্দু ধর্ম ও নৈতিক শিক্ষা' => 'Hindu Studies',
                'হিন্দু ধর্ম' => 'Hindu Studies',
                'হিন্দু শিক্ষা' => 'Hindu Studies',
                'ইসলাম / হিন্দু শিক্ষা' => 'Islamic / Hindu',
                'ড্রইং' => 'Drawing',
                'সাধারণ জ্ঞান' => 'General Knowledge',
                'সমাজ' => 'Social Studies',
                'সামাজিক বিজ্ঞান' => 'Social Science',
                'বিজ্ঞান' => 'General Science',
                'সাধারণ বিজ্ঞান' => 'General Science',
                'বাংলাদেশ ও বিশ্বপরিচয়' => 'BGS',
                'বাংলাদেশ ও বিশ্বপরিচয়' => 'BGS',
                'বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান' => 'BGS / Science',
                'বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান' => 'BGS / Science',
                'শারীরিক শিক্ষা ও স্বাস্থ্য' => 'Physical Ed.',
                'শারীরিক শিক্ষা' => 'Physical Ed.',
                'চারু ও কারুকলা' => 'Arts & Crafts',
                'কর্ম ও জীবনমুখী শিক্ষা' => 'Work & Life',
                'গার্হস্থ্য বিজ্ঞান' => 'Home Science',
                'তথ্য ও যোগাযোগ প্রযুক্তি' => 'ICT',
                'কৃষি শিক্ষা' => 'Agriculture',
                'জীববিজ্ঞান / ভূগোল' => 'Biology / Geography',
                'জীব বিজ্ঞান / ভূগোল' => 'Biology / Geography',
                'জীববিজ্ঞান' => 'Biology',
                'জীব বিজ্ঞান' => 'Biology',
                'ভূগোল' => 'Geography',
                'রসায়ন / অর্থনীতি' => 'Chemistry / Econ',
                'রসায়ন / অর্থনীতি' => 'Chemistry / Econ',
                'পদার্থ / ইতিহাস' => 'Physics / History',
                'উচ্চতর গণিত / কৃষি শিক্ষা' => 'Higher Math / Agri',
                'উচ্চতর গণিত' => 'Higher Math',
                'S.B.A' => 'S.B.A',
            ];

            if (isset($shortMap[$trimmed])) {
                return $shortMap[$trimmed];
            }

            uksort($shortMap, static fn (string $a, string $b): int => mb_strlen($b) - mb_strlen($a));

            foreach ($shortMap as $bn => $en) {
                if (mb_strpos($trimmed, $bn) !== false) {
                    return $en;
                }
            }

            return $trimmed;
        }

        $map = [
            'বাংলা' => 'Bangla',
            'বাংলা ১ম পত্র' => 'Bangla 1st Paper',
            'বাংলা ২য় পত্র' => 'Bangla 2nd Paper',
            'বাংলা ২য় পত্র' => 'Bangla 2nd Paper',
            'ইংরেজি' => 'English',
            'ইংরেজী' => 'English',
            'ইংরেজি ১ম পত্র' => 'English 1st Paper',
            'ইংরেজী ১ম পত্র' => 'English 1st Paper',
            'ইংরেজি ২য় পত্র' => 'English 2nd Paper',
            'ইংরেজী ২য় পত্র' => 'English 2nd Paper',
            'গণিত' => 'Mathematics',
            'সাধারণ গণিত' => 'Mathematics',
            'আরবী / ধর্মশিক্ষা' => 'Arabic & Islamic Studies',
            'আরবি / ধর্মশিক্ষা' => 'Arabic & Islamic Studies',
            'আরবী / ধর্ম শিক্ষা' => 'Arabic & Islamic Studies',
            'আরবি / ধর্ম শিক্ষা' => 'Arabic & Islamic Studies',
            'আরবী' => 'Arabic',
            'আরবি' => 'Arabic',
            'ধর্মশিক্ষা' => 'Religious Studies',
            'ধর্ম শিক্ষা' => 'Religious Studies',
            'ধর্ম ও নৈতিক শিক্ষা' => 'Religious & Moral Studies',
            'ইসলাম ও নৈতিক শিক্ষা' => 'Islamic & Moral Studies',
            'ইসলাম শিক্ষা' => 'Islamic Studies',
            'হিন্দু ধর্ম ও নৈতিক শিক্ষা' => 'Hindu & Moral Studies',
            'হিন্দু ধর্ম' => 'Hindu Studies',
            'হিন্দু শিক্ষা' => 'Hindu Studies',
            'ইসলাম / হিন্দু শিক্ষা' => 'Islamic / Hindu Studies',
            'ড্রইং' => 'Drawing',
            'সাধারণ জ্ঞান' => 'General Knowledge',
            'সমাজ' => 'Social Studies',
            'সামাজিক বিজ্ঞান' => 'Social Science',
            'বিজ্ঞান' => 'General Science',
            'সাধারণ বিজ্ঞান' => 'General Science',
            'বাংলাদেশ ও বিশ্বপরিচয়' => 'Bangladesh & Global Studies',
            'বাংলাদেশ ও বিশ্বপরিচয়' => 'Bangladesh & Global Studies',
            'বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান' => 'Bangladesh & Global Studies',
            'বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান' => 'Bangladesh & Global Studies',
            'শারীরিক শিক্ষা ও স্বাস্থ্য' => 'Physical Education & Health',
            'শারীরিক শিক্ষা' => 'Physical Education',
            'চারু ও কারুকলা' => 'Arts & Crafts',
            'কর্ম ও জীবনমুখী শিক্ষা' => 'Work & Life Studies',
            'গার্হস্থ্য বিজ্ঞান' => 'Home Science',
            'তথ্য ও যোগাযোগ প্রযুক্তি' => 'Information & Communication Tech (ICT)',
            'কৃষি শিক্ষা' => 'Agriculture Studies',
            'জীববিজ্ঞান / ভূগোল' => 'Biology / Geography',
            'জীব বিজ্ঞান / ভূগোল' => 'Biology / Geography',
            'জীববিজ্ঞান' => 'Biology',
            'জীব বিজ্ঞান' => 'Biology',
            'ভূগোল' => 'Geography',
            'রসায়ন / অর্থনীতি' => 'Chemistry / Economics',
            'রসায়ন / অর্থনীতি' => 'Chemistry / Economics',
            'পদার্থ / ইতিহাস' => 'Physics / History',
            'উচ্চতর গণিত / কৃষি শিক্ষা' => 'Higher Math / Agriculture',
            'উচ্চতর গণিত' => 'Higher Mathematics',
            'S.B.A' => 'S.B.A',
        ];

        if (isset($map[$trimmed])) {
            return $map[$trimmed];
        }

        uksort($map, static fn (string $a, string $b): int => mb_strlen($b) - mb_strlen($a));

        foreach ($map as $bn => $en) {
            if (mb_strpos($trimmed, $bn) !== false) {
                return $en;
            }
        }

        return $trimmed;
    }

    private function isSafeRelativePhotoPath(string $path): bool
    {
        if (
            $path === ''
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_contains($path, '..')
            || str_starts_with($path, '/')
            || preg_match('/^[A-Za-z0-9._\/-]+$/', $path) !== 1
        ) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    private function isValidatedLocalImageInsideRoot(string $absolutePath, string $allowedRoot): bool
    {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            return false;
        }

        $realFile = realpath($absolutePath);
        $realRoot = realpath($allowedRoot);
        if ($realFile === false || $realRoot === false) {
            return false;
        }

        $normFile = strtolower(str_replace('\\', '/', $realFile));
        $normRoot = rtrim(strtolower(str_replace('\\', '/', $realRoot)), '/') . '/';
        if (!str_starts_with($normFile, $normRoot)) {
            return false;
        }

        return $this->detectValidatedImageMime($realFile) !== null;
    }

    /**
     * Verify BOTH binary magic bytes AND finfo MIME type for JPEG/PNG/WebP (rejects SVG/HTML/XML).
     */
    private function detectValidatedImageMime(string $absolutePath): ?string
    {
        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return null;
        }

        $header = fread($handle, 16);
        fclose($handle);

        if (!is_string($header) || strlen($header) < 12) {
            return null;
        }

        $magicMime = null;
        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            $magicMime = 'image/jpeg';
        } elseif (str_starts_with($header, "\x89PNG\r\n\x1A\n")) {
            $magicMime = 'image/png';
        } elseif (str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP') {
            $magicMime = 'image/webp';
        }

        if ($magicMime === null) {
            return null;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($absolutePath);
        if (!is_string($detected) || !in_array($detected, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        return $detected === $magicMime ? $magicMime : null;
    }
}
