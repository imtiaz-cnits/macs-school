<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\Student;
use App\Models\Mark;
use App\Models\Branch;
use App\Models\SessionYear;
use App\Models\Classes;
use App\Models\Section;
use App\Models\ExamSchedule;
use App\Models\Attendance;
use App\Services\Results\AcademicProgressReportService;
use App\Services\Results\CombinedTabulationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PDF; // DomPDF

class ResultController extends Controller
{
    private ?AcademicProgressReportService $academicReportService = null;

    private function reportService(): AcademicProgressReportService
    {
        return $this->academicReportService ??= app(AcademicProgressReportService::class);
    }
    // Search page for marksheets
    public function index()
    {
        $exams = Exam::orderBy('name', 'asc')->get();
        $sessions = SessionYear::orderBy('session_name', 'desc')->get();
        $classes = Classes::all();
        $branches = Branch::all();
        // Get sections mapped per class where students exist
        $classSections = Student::select('class_id', 'section_id')
            ->whereNotNull('section_id')
            ->distinct()
            ->with('section:id,section_name')
            ->get()
            ->groupBy('class_id')
            ->map(function ($items) {
                return $items->pluck('section')->filter()->unique('id')->values();
            });

        return view('pages.results.index', compact('exams', 'sessions', 'classes', 'branches', 'classSections'));
    }

    // PDF generation router method: delegates to Single or Combined marksheet
    public function generate(Request $request)
    {
        ini_set('memory_limit', '1024M');
        ini_set('max_execution_time', '300');

        $reportType = $request->input('report_type', 'single');

        if ($reportType === 'combined') {
            return $this->generateCombinedMarksheet($request);
        }

        return $this->generateSingleMarksheet($request);
    }

    /**
     * Format optional manual Publish Date in `Asia/Dhaka` (`d M, Y`), falling back to today.
     */
    protected function formatPublishDate(?string $rawDate): string
    {
        $trimmed = trim((string) ($rawDate ?? ''));
        if ($trimmed !== '') {
            return Carbon::parse($trimmed, 'Asia/Dhaka')->format('d M, Y');
        }

        return Carbon::now('Asia/Dhaka')->format('d M, Y');
    }

    /**
     * Generate Single Exam Marksheet PDF (Portrait A4) - Single Student or Class Bulk
     */
    protected function generateSingleMarksheet(Request $request)
    {
        $request->validate([
            'session_year_id' => 'required',
            'exam_id'         => 'required',
            'publish_date'    => ['nullable', 'date'],
        ]);

        if (!$request->filled('student_identity') && !$request->filled('class_id')) {
            return back()->withErrors(['error' => 'Please provide a Student ID/Roll OR select a Class for bulk marksheet generation!']);
        }

        $exam = Exam::findOrFail($request->exam_id);
        $sessionYear = SessionYear::findOrFail($request->session_year_id);
        $logoSrc = $this->getLogoBase64();
        $signatureSrc = $this->getSignatureBase64();
        $publishDateFormatted = $this->formatPublishDate($request->input('publish_date'));

        if ($request->filled('student_identity')) {
            // SINGLE STUDENT MODE
            $student = $this->findStudent($request);
            if (!$student) {
                return back()->withErrors(['error' => 'Student not found. Please verify the Student ID or Roll number!']);
            }

            $schedules = $this->getClassSchedules($student->class_id, $student->branch_id);
            $topMarks = $this->getClassTopMarks($request->session_year_id, $student->class_id, $exam->id);
            $totalClassStudents = $this->getTotalClassStudents($student->class_id, $request->session_year_id);
            $meritMap = $this->getClassMeritMap($request->session_year_id, $student->class_id, $exam->id);

            $report = $this->buildSingleReportData(
                $student,
                $exam,
                $sessionYear,
                $schedules,
                $topMarks,
                $totalClassStudents,
                $logoSrc,
                $signatureSrc,
                $meritMap
            );

            if (!$report) {
                return back()->withErrors(['error' => 'No marks entered for this student in the selected exam and session.']);
            }

            $pdf = $this->reportService()->renderSingleReportPdf([$report], $publishDateFormatted);
            return $pdf->stream('Progress_Report_' . $student->student_identity . '.pdf');
        } else {
            // BULK CLASS MODE
            $class = Classes::findOrFail($request->class_id);

            $selectedSection = null;
            if ($request->filled('section_id') && $request->section_id !== 'all') {
                $selectedSection = Section::find($request->section_id);
            }

            $students = Student::with(['schoolClass', 'branch', 'section', 'shift', 'sessionYear'])
                ->where('status', 'Active')
                ->where('class_id', $class->id)
                ->where('session_year_id', $request->session_year_id)
                ->when($request->filled('branch_id'), fn($q) => $q->where('branch_id', $request->branch_id))
                ->when($selectedSection, fn($q) => $q->where('section_id', $selectedSection->id))
                ->orderByRaw('CAST(roll_number AS UNSIGNED) ASC')
                ->orderBy('student_identity', 'asc')
                ->get();

            if ($students->isEmpty()) {
                $sectionName = $selectedSection ? " ({$selectedSection->section_name})" : "";
                return back()->withErrors(['error' => "No students found in {$class->class_name}{$sectionName} for this academic session."]);
            }

            $firstBranchId = $students->first()->branch_id ?? null;
            $schedules = $this->getClassSchedules($class->id, $firstBranchId);
            $topMarks = $this->getClassTopMarks($request->session_year_id, $class->id, $exam->id);
            $totalClassStudents = $students->count();
            $meritMap = $this->getClassMeritMap($request->session_year_id, $class->id, $exam->id);

            $studentIds = $students->pluck('id')->all();
            $marksByStudent = Mark::with('subject')
                ->whereIn('student_id', $studentIds)
                ->where('exam_id', $exam->id)
                ->where('session_year_id', $sessionYear->id)
                ->whereHas('subject')
                ->get()
                ->groupBy('student_id');

            $sbaSubject = \App\Models\Subject::where('class_id', $class->id)
                ->where('subject_name', 'like', '%S.B.A%')
                ->first();

            $reports = [];
            foreach ($students as $student) {
                $report = $this->buildSingleReportData(
                    $student,
                    $exam,
                    $sessionYear,
                    $schedules,
                    $topMarks,
                    $totalClassStudents,
                    $logoSrc,
                    $signatureSrc,
                    $meritMap,
                    $marksByStudent->get($student->id, collect()),
                    $sbaSubject,
                    true
                );
                if ($report) {
                    $reports[] = $report;
                }
            }

            if (empty($reports)) {
                return back()->withErrors(['error' => "No marks found for any students in {$class->class_name} for {$exam->name}."]);
            }

            $pdf = $this->reportService()->renderSingleReportPdf($reports, $publishDateFormatted);
            $sectionSuffix = !empty($selectedSection) ? '_' . str_replace(' ', '_', $selectedSection->section_name) : '';
            return $pdf->stream('Bulk_Progress_Reports_' . str_replace(' ', '_', $class->class_name) . $sectionSuffix . '_' . str_replace(' ', '_', $exam->name) . '.pdf');
        }
    }

    /**
     * Build single student report data package
     */
    protected function buildSingleReportData(
        $student,
        $exam,
        $sessionYear,
        $schedules,
        $topMarks,
        $totalClassStudents,
        $logoSrc,
        $signatureSrc,
        $precomputedMeritMap = null,
        ?\Illuminate\Support\Collection $preloadedMarks = null,
        ?\App\Models\Subject $preloadedSbaSubject = null,
        bool $sbaSubjectResolved = false
    ) {
        return $this->reportService()->buildSingleReportData(
            $student,
            $exam,
            $sessionYear,
            $schedules,
            $topMarks,
            (int) $totalClassStudents,
            (string) $logoSrc,
            (string) $signatureSrc,
            $precomputedMeritMap,
            null,
            $preloadedMarks,
            $preloadedSbaSubject,
            $sbaSubjectResolved
        );
    }

    /**
     * Generate Combined 3-Term Marksheet PDF (Landscape A4) - Single Student or Class Bulk
     */
    protected function generateCombinedMarksheet(Request $request)
    {
        $request->validate([
            'session_year_id' => 'required',
            'publish_date'    => ['nullable', 'date'],
        ]);

        if (!$request->filled('student_identity') && !$request->filled('class_id')) {
            return back()->withErrors(['error' => 'Please provide a Student ID/Roll OR select a Class for bulk marksheet generation!']);
        }

        $sessionYear = SessionYear::findOrFail($request->session_year_id);
        $publishDateFormatted = $this->formatPublishDate($request->input('publish_date'));

        // Find the 3 terminal exams
        $allExams = Exam::all();
        $exam1 = $allExams->first(fn($e) => stripos($e->name, '1st') !== false && stripos($e->name, 'term') !== false)
            ?? $allExams->first(fn($e) => stripos($e->name, '1st') !== false);
        $exam2 = $allExams->first(fn($e) => stripos($e->name, '2nd') !== false && stripos($e->name, 'term') !== false)
            ?? $allExams->first(fn($e) => stripos($e->name, '2nd') !== false);
        $exam3 = $allExams->first(fn($e) => stripos($e->name, 'annual') !== false || stripos($e->name, '3rd') !== false)
            ?? $allExams->first(fn($e) => stripos($e->name, 'final') !== false);

        if (!$exam1) $exam1 = $allExams->get(0);
        if (!$exam2) $exam2 = $allExams->get(1);
        if (!$exam3) $exam3 = $allExams->get(2);

        $exam1Id = $exam1 ? $exam1->id : 0;
        $exam2Id = $exam2 ? $exam2->id : 0;
        $exam3Id = $exam3 ? $exam3->id : 0;

        $logoSrc = $this->getLogoBase64();
        $signatureSrc = $this->getSignatureBase64();

        if ($request->filled('student_identity')) {
            // SINGLE STUDENT MODE
            $student = $this->findStudent($request);
            if (!$student) {
                return back()->withErrors(['error' => 'Student not found. Please check Student ID or Roll number!']);
            }

            $schedules = $this->getClassSchedules($student->class_id, $student->branch_id);
            $topMarksTerm3 = $this->getClassTopMarks($request->session_year_id, $student->class_id, $exam3Id);
            $combinedTopMarks = $this->getClassCombinedTopMarks($request->session_year_id, $student->class_id, array_filter([$exam1Id, $exam2Id, $exam3Id]));
            $totalClassStudents = $this->getTotalClassStudents($student->class_id, $request->session_year_id);

            $meritMaps = [
                $exam1Id => $this->getClassMeritMap($request->session_year_id, $student->class_id, $exam1Id),
                $exam2Id => $this->getClassMeritMap($request->session_year_id, $student->class_id, $exam2Id),
                $exam3Id => $this->getClassMeritMap($request->session_year_id, $student->class_id, $exam3Id),
            ];

            $report = $this->buildCombinedReportData(
                $student,
                $sessionYear,
                $exam1,
                $exam2,
                $exam3,
                $schedules,
                $topMarksTerm3,
                $combinedTopMarks,
                $totalClassStudents,
                $logoSrc,
                $signatureSrc,
                $meritMaps
            );

            if (!$report) {
                return back()->withErrors(['error' => 'No marks found for this student across terms in the selected session.']);
            }

            $data = array_merge([
                'reports'              => [$report],
                'publishDateFormatted' => $publishDateFormatted,
            ], self::getFontPaths());

            $pdf = PDF::loadView('pages.results.marksheet_combined_pdf', $data)->setPaper('a4', 'landscape');
            return $pdf->stream('Progress_Report_Combined_' . $student->student_identity . '.pdf');
        } else {
            // BULK CLASS MODE
            $class = Classes::findOrFail($request->class_id);

            $selectedSection = null;
            if ($request->filled('section_id') && $request->section_id !== 'all') {
                $selectedSection = Section::find($request->section_id);
            }

            $students = Student::with(['schoolClass', 'branch', 'section', 'shift', 'sessionYear'])
                ->where('status', 'Active')
                ->where('class_id', $class->id)
                ->where('session_year_id', $request->session_year_id)
                ->when($request->filled('branch_id'), fn($q) => $q->where('branch_id', $request->branch_id))
                ->when($selectedSection, fn($q) => $q->where('section_id', $selectedSection->id))
                ->orderByRaw('CAST(roll_number AS UNSIGNED) ASC')
                ->orderBy('student_identity', 'asc')
                ->get();

            if ($students->isEmpty()) {
                $sectionName = $selectedSection ? " ({$selectedSection->section_name})" : "";
                return back()->withErrors(['error' => "No students found in {$class->class_name}{$sectionName} for this academic session."]);
            }

            $firstBranchId = $students->first()->branch_id ?? null;
            $schedules = $this->getClassSchedules($class->id, $firstBranchId);
            $topMarksTerm3 = $this->getClassTopMarks($request->session_year_id, $class->id, $exam3Id);
            $combinedTopMarks = $this->getClassCombinedTopMarks($request->session_year_id, $class->id, array_filter([$exam1Id, $exam2Id, $exam3Id]));
            $totalClassStudents = $students->count();

            $meritMaps = [
                $exam1Id => $this->getClassMeritMap($request->session_year_id, $class->id, $exam1Id),
                $exam2Id => $this->getClassMeritMap($request->session_year_id, $class->id, $exam2Id),
                $exam3Id => $this->getClassMeritMap($request->session_year_id, $class->id, $exam3Id),
            ];

            $studentIds = $students->pluck('id')->all();
            $marksByStudent = Mark::with('subject')
                ->whereIn('student_id', $studentIds)
                ->where('session_year_id', $sessionYear->id)
                ->whereHas('subject')
                ->get()
                ->groupBy('student_id');

            $allSubjectIds = $marksByStudent->flatten(1)->pluck('subject_id')->unique();
            if (isset($schedules)) {
                foreach ($schedules as $sSubId => $sch) {
                    if ($sch->subject && stripos((string) $sch->subject->subject_name, 'S.B.A') !== false) {
                        $allSubjectIds->push($sSubId);
                    }
                }
            }

            $preloadedSubjects = \App\Models\Subject::whereIn('id', $allSubjectIds->unique()->values())
                ->orderBy('id', 'asc')
                ->get()
                ->toBase()
                ->keyBy('id');

            $preloadedSbaSubject = $preloadedSubjects->first(
                static fn ($sub): bool => stripos((string) $sub->subject_name, 'S.B.A') !== false
            );

            $reports = [];
            foreach ($students as $student) {
                $report = $this->buildCombinedReportData(
                    $student,
                    $sessionYear,
                    $exam1,
                    $exam2,
                    $exam3,
                    $schedules,
                    $topMarksTerm3,
                    $combinedTopMarks,
                    $totalClassStudents,
                    $logoSrc,
                    $signatureSrc,
                    $meritMaps,
                    $marksByStudent->get($student->id, collect()),
                    $preloadedSubjects,
                    $preloadedSbaSubject,
                    true
                );
                if ($report) {
                    $reports[] = $report;
                }
            }

            if (empty($reports)) {
                return back()->withErrors(['error' => "No marks found across terms for students in {$class->class_name}."]);
            }

            $data = array_merge([
                'reports'              => $reports,
                'publishDateFormatted' => $publishDateFormatted,
            ], self::getFontPaths());

            $pdf = PDF::loadView('pages.results.marksheet_combined_pdf', $data)->setPaper('a4', 'landscape');
            $sectionSuffix = !empty($selectedSection) ? '_' . str_replace(' ', '_', $selectedSection->section_name) : '';
            return $pdf->stream('Bulk_Combined_Reports_' . str_replace(' ', '_', $class->class_name) . $sectionSuffix . '_' . str_replace(' ', '_', $sessionYear->session_name) . '.pdf');
        }
    }

    /**
     * Build combined 3-term student report data package
     */
    protected function buildCombinedReportData(
        $student,
        $sessionYear,
        $exam1,
        $exam2,
        $exam3,
        $schedules,
        $topMarksTerm3,
        $combinedTopMarks,
        $totalClassStudents,
        $logoSrc,
        $signatureSrc,
        array $meritMaps = [],
        ?\Illuminate\Support\Collection $preloadedMarks = null,
        ?\Illuminate\Support\Collection $preloadedSubjects = null,
        ?\App\Models\Subject $preloadedSbaSubject = null,
        bool $sbaSubjectResolved = false
    ) {
        $exam1Id = $exam1 ? $exam1->id : 0;
        $exam2Id = $exam2 ? $exam2->id : 0;
        $exam3Id = $exam3 ? $exam3->id : 0;

        $allStudentMarks = $preloadedMarks ?? Mark::with('subject')
            ->where('student_id', $student->id)
            ->where('session_year_id', $sessionYear->id)
            ->whereHas('subject')
            ->get();

        if ($allStudentMarks->isEmpty()) {
            return null;
        }

        $marks1 = $allStudentMarks->where('exam_id', $exam1Id)->keyBy('subject_id');
        $marks2 = $allStudentMarks->where('exam_id', $exam2Id)->keyBy('subject_id');
        $marks3 = $allStudentMarks->where('exam_id', $exam3Id)->keyBy('subject_id');

        $subjectIds = $allStudentMarks->pluck('subject_id')->unique();
        // Also ensure S.B.A is present in subjects list if scheduled for class
        if (isset($schedules)) {
            foreach ($schedules as $sSubId => $sch) {
                $schSub = $sch->subject
                    ?? ($preloadedSubjects ? $preloadedSubjects->get($sSubId) : null)
                    ?? ($sbaSubjectResolved ? null : \App\Models\Subject::find($sSubId));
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
                $extra = \App\Models\Subject::whereIn('id', $missingIds->all())->get()->keyBy('id');
                $subjects = $subjects->union($extra);
            }
        } else {
            $subjects = \App\Models\Subject::whereIn('id', $subjectIds)->get()->keyBy('id');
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

            $fullMark = isset($schedules[$subId]) ? (float)$schedules[$subId]->full_marks : 100.00;
            if ($fullMark <= 0) $fullMark = 100.00;

            $t1_total = $m1 ? (float)$m1->total_mark : 0.00;
            $t2_total = $m2 ? (float)$m2->total_mark : 0.00;
            $t3_total = $m3 ? (float)$m3->total_mark : 0.00;

            $term1Grade = $this->getGradeAndPoint($t1_total, $fullMark);
            $term2Grade = $this->getGradeAndPoint($t2_total, $fullMark);
            $term3Grade = $this->getGradeAndPoint($t3_total, $fullMark);

            $finalTotal = $t1_total + $t2_total + $t3_total;
            $finalFullMarks = $fullMark * 3;
            $finalGradeInfo = $this->getGradeAndPoint($finalTotal, $finalFullMarks);

            $hasAnyMarks = ($m1 !== null || $m2 !== null || $m3 !== null);
            if ($hasAnyMarks && $finalGradeInfo['grade'] === 'F') {
                $hasFailed = true;
            }

            $term1TotalMarks += $t1_total;
            $term2TotalMarks += $t2_total;
            $term3TotalMarks += $t3_total;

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
                'full_marks'   => (int)$fullMark,
                'term1' => [
                    'ct'           => $m1 ? (float)$m1->ct_mark : 0.00,
                    'mt'           => $m1 ? (float)$m1->mcq_mark : 0.00,
                    'terminal'     => $m1 ? (float)$m1->written_mark : 0.00,
                    'total'        => $t1_total,
                    'letter_grade' => $term1Grade['grade'],
                    'grade_point'  => $term1Grade['point'],
                ],
                'term2' => [
                    'ct'           => $m2 ? (float)$m2->ct_mark : 0.00,
                    'mt'           => $m2 ? (float)$m2->mcq_mark : 0.00,
                    'terminal'     => $m2 ? (float)$m2->written_mark : 0.00,
                    'total'        => $t2_total,
                    'letter_grade' => $term2Grade['grade'],
                    'grade_point'  => $term2Grade['point'],
                ],
                'term3' => [
                    'ct'           => $m3 ? (float)$m3->ct_mark : 0.00,
                    'mt'           => $m3 ? (float)$m3->mcq_mark : 0.00,
                    'terminal'     => $m3 ? (float)$m3->written_mark : 0.00,
                    'total'        => $t3_total,
                    'letter_grade' => $term3Grade['grade'],
                    'grade_point'  => $term3Grade['point'],
                    'top_mark'     => (float)($topMarksTerm3[$subId] ?? $t3_total),
                ],
                'final' => [
                    'total'        => $finalTotal,
                    'letter_grade' => $finalGradeInfo['grade'],
                    'grade_point'  => $finalGradeInfo['point'],
                    'top_mark'     => (float)($combinedTopMarks[$subId] ?? $finalTotal),
                ],
            ];

            $grandTotalMarks += $finalTotal;
            $totalGradePoints += $finalGradeInfo['point'];
        }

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
            if (!$t['exam']) continue;
            $termMeritMap = $meritMaps[$t['id']] ?? null;
            $pos = $this->calculateMeritPositions(
                $sessionYear->id,
                $student->branch_id,
                $student->class_id,
                $t['id'],
                $student->id,
                $student->section_id,
                $student->shift_id,
                $termMeritMap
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

        $photoSrc = $this->getPhotoBase64($student);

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
     * Helpers for Class Schedules & Top Marks
     */
    protected function getClassSchedules($classId, $branchId = null)
    {
        return $this->reportService()->getClassSchedules(
            (int) $classId,
            $branchId !== null ? (int) $branchId : null
        );
    }

    protected function getClassTopMarks($sessionYearId, $classId, $examId)
    {
        return $this->reportService()->getClassTopMarks((int) $sessionYearId, (int) $classId, (int) $examId);
    }

    protected function getClassCombinedTopMarks($sessionYearId, $classId, array $examIds)
    {
        return Mark::where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->whereIn('exam_id', array_filter($examIds))
            ->whereHas('subject')
            ->groupBy('student_id', 'subject_id')
            ->selectRaw('subject_id, SUM(total_mark) as sum_total')
            ->get()
            ->groupBy('subject_id')
            ->map(fn($group) => $group->max('sum_total'));
    }

    protected function getTotalClassStudents($classId, $sessionYearId)
    {
        return $this->reportService()->getTotalClassStudents((int) $classId, (int) $sessionYearId);
    }

    /**
     * Locate student by ID, Identity, or Class + Roll
     */
    protected function findStudent(Request $request)
    {
        return Student::with(['schoolClass', 'branch', 'section', 'shift', 'sessionYear'])
            ->where(function ($q) use ($request) {
                $q->where('student_identity', $request->student_identity)
                    ->orWhere('id', $request->student_identity);
                if ($request->filled('class_id')) {
                    $q->orWhere(function ($sub) use ($request) {
                        $sub->where('class_id', $request->class_id)
                            ->when($request->filled('section_id') && $request->section_id !== 'all', fn($sq) => $sq->where('section_id', $request->section_id))
                            ->where('roll_number', (string)$request->student_identity);
                    });
                }
            })
            ->first();
    }

    /**
     * Convert obtained marks to standard Grade and Grade Point
     */
    protected function getGradeAndPoint($obtainedMarks, $fullMarks)
    {
        return $this->reportService()->getGradeAndPoint((float) $obtainedMarks, (float) $fullMarks);
    }

    /**
     * Convert GPA to Letter Grade
     */
    private function getFinalGrade($cgpa)
    {
        return $this->reportService()->getFinalGrade((float) $cgpa);
    }

    /**
     * Generate Comment / Remark based on GPA
     */
    protected function getRemark($gpa, $isFailed)
    {
        return $this->reportService()->getRemark((float) $gpa, (bool) $isFailed);
    }

    /**
     * Precompute Section-wise, Shift-wise, and Class-wise merit ranks map for all students in a class
     */
    protected function getClassMeritMap($sessionYearId, $classId, $examId)
    {
        return $this->reportService()->getClassMeritMap(
            $sessionYearId ? (int) $sessionYearId : null,
            $classId ? (int) $classId : null,
            $examId ? (int) $examId : null
        );
    }

    /**
     * Compute Section-wise, Shift-wise, and Class-wise merit ranks
     */
    protected function calculateMeritPositions($sessionYearId, $branchId, $classId, $examId, $studentId, $sectionId, $shiftId, $precomputedMap = null)
    {
        return $this->reportService()->calculateMeritPositions(
            $sessionYearId,
            $branchId,
            $classId,
            $examId,
            $studentId,
            $sectionId,
            $shiftId,
            $precomputedMap
        );
    }

    /**
     * Fetch Attendance counts for student (Temporarily kept blank as attendance is not fully maintained)
     */
    protected function getAttendanceForStudent($studentId, $sessionYearId)
    {
        return $this->reportService()->getAttendanceForStudent((int) $studentId, (int) $sessionYearId);
    }

    /**
     * Base64 helpers for Logo, Photo, Signature
     */
    protected function getLogoBase64()
    {
        return $this->reportService()->resolveLogoPath();
    }

    protected function getPhotoBase64($student)
    {
        return $this->reportService()->resolveStudentPhotoPath($student);
    }

    protected function getSignatureBase64()
    {
        return $this->reportService()->resolveSignaturePath();
    }

    // Tabulation sheet search page
    public function tabulationIndex()
    {
        $sessions = SessionYear::orderBy('session_name', 'desc')->get();
        $branches = Branch::all();
        $exams = Exam::orderBy('name', 'asc')->get();
        $classes = Classes::all();

        // Get sections mapped per class where students exist
        $classSections = Student::select('class_id', 'section_id')
            ->whereNotNull('section_id')
            ->distinct()
            ->with('section:id,section_name')
            ->get()
            ->groupBy('class_id')
            ->map(function ($items) {
                return $items->pluck('section')->filter()->unique('id')->values();
            });

        return view('pages.results.tabulation_index', compact('sessions', 'branches', 'exams', 'classes', 'classSections'));
    }

    // Tabulation sheet PDF generation logic
    public function tabulationGenerate(Request $request)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');

        $request->validate([
            'session_year_id'     => 'required',
            'branch_id'           => 'required',
            'exam_id'             => 'required',
            'class_id'            => 'required',
            'section_id'          => 'nullable',
            'sort_by'             => 'nullable|in:roll,merit',
            'exam_component_mode' => 'nullable|in:all,ct_only,mt_only,ct_mt,terminal_only',
        ]);

        $exam = Exam::find($request->exam_id);
        $schoolClass = Classes::find($request->class_id);
        $branch = Branch::find($request->branch_id);

        $className = strtolower(trim($schoolClass->class_name ?? ''));
        $isHighSchool = in_array($className, ['ten', 'class ten', '10', 'class 10']);
        $componentMode = $isHighSchool ? 'all' : ($request->input('exam_component_mode') ?: 'all');
        if (!in_array($componentMode, ['all', 'ct_only', 'mt_only', 'ct_mt', 'terminal_only'])) {
            $componentMode = 'all';
        }

        $branchId = $branch ? $branch->id : null;
        $schedules = ExamSchedule::with('subject')
            ->where('class_id', $schoolClass->id)
            ->when($branch, fn($q) => $q->where(function ($b) use ($branch) {
                $b->where('branch_id', $branch->id)->orWhereNull('branch_id');
            }))
            ->where(function ($q) use ($exam) {
                $q->where('exam_id', $exam->id)->orWhereNull('exam_id');
            })
            ->orderByRaw("CASE WHEN exam_id = {$exam->id} THEN 0 ELSE 1 END" . ($branchId ? ", CASE WHEN branch_id = {$branchId} THEN 0 ELSE 1 END" : ""))
            ->get()
            ->unique('subject_id')
            ->values();

        if ($schedules->isEmpty()) {
            $schedules = ExamSchedule::with('subject')
                ->where('class_id', $schoolClass->id)
                ->get()
                ->unique('subject_id')
                ->values();
        }

        $allMarks = Mark::where('session_year_id', $request->session_year_id)
            ->where('branch_id', $branch->id)
            ->where('exam_id', $exam->id)
            ->where('class_id', $schoolClass->id)
            ->whereHas('subject')
            ->get();

        // Check if any subjects with marks are missing from schedules
        $markSubjectIds = $allMarks->pluck('subject_id')->unique();
        $existingSubjectIds = $schedules->pluck('subject_id')->toArray();
        $missingSubjectIds = $markSubjectIds->diff($existingSubjectIds);

        if ($missingSubjectIds->isNotEmpty()) {
            $existingClassSchedules = ExamSchedule::with('subject')
                ->where('class_id', $schoolClass->id)
                ->whereIn('subject_id', $missingSubjectIds)
                ->get()
                ->unique('subject_id')
                ->keyBy('subject_id');

            $extraSubjects = \App\Models\Subject::whereIn('id', $missingSubjectIds)->get();
            foreach ($extraSubjects as $extraSub) {
                if ($existingClassSchedules->has($extraSub->id)) {
                    $schedules->push($existingClassSchedules->get($extraSub->id));
                } else {
                    $schedules->push((object)[
                        'subject_id'    => $extraSub->id,
                        'subject'       => $extraSub,
                        'full_marks'    => 100,
                        'ct_marks'      => 0,
                        'mcq_marks'     => 0,
                        'written_marks' => 100,
                    ]);
                }
            }
        }

        // Ensure S.B.A subject is always present for classes having S.B.A
        $sbaSubject = \App\Models\Subject::where('class_id', $schoolClass->id)
            ->where('subject_name', 'like', '%S.B.A%')
            ->first();
        if ($sbaSubject && !in_array($sbaSubject->id, $schedules->pluck('subject_id')->toArray())) {
            $sbaSched = ExamSchedule::with('subject')
                ->where('class_id', $schoolClass->id)
                ->where('subject_id', $sbaSubject->id)
                ->first();
            if ($sbaSched) {
                $schedules->push($sbaSched);
            } else {
                $schedules->push((object)[
                    'subject_id'    => $sbaSubject->id,
                    'subject'       => $sbaSubject,
                    'full_marks'    => 100,
                    'ct_marks'      => 0,
                    'mcq_marks'     => 0,
                    'written_marks' => 100,
                ]);
            }
        }

        $schedules = $schedules->sortBy('subject_id')->values();

        // In partial tabulation modes, omit entire subject column groups when none of the selected components applies
        if ($componentMode !== 'all' && !$isHighSchool) {
            $schedules = $schedules->filter(function ($sched) use ($componentMode) {
                $ctFull = (float)($sched->ct_marks ?? 0);
                $mtFull = (float)($sched->mcq_marks ?? 0);
                $termFull = (float)($sched->written_marks ?? 0);

                if ($componentMode === 'ct_only') {
                    return $ctFull > 0;
                } elseif ($componentMode === 'mt_only') {
                    return $mtFull > 0;
                } elseif ($componentMode === 'ct_mt') {
                    return ($ctFull > 0 || $mtFull > 0);
                } elseif ($componentMode === 'terminal_only') {
                    return $termFull > 0;
                }

                return true;
            })->values();
        }

        if ($schedules->isEmpty()) {
            return back()->withErrors(['error' => 'No applicable subjects found for this class in the selected exam component mode.']);
        }

        // Filter marks strictly to subjects present in schedules/sheet
        $validSubjectIds = $schedules->pluck('subject_id')->filter()->toArray();
        $allMarks = $allMarks->whereIn('subject_id', $validSubjectIds);

        $selectedSection = null;
        if ($request->filled('section_id') && $request->section_id !== 'all') {
            $selectedSection = Section::find($request->section_id);
        }

        $studentsQuery = Student::where('status', 'Active')
            ->where('session_year_id', $request->session_year_id)
            ->where('branch_id', $branch->id)
            ->where('class_id', $schoolClass->id);

        if ($selectedSection) {
            $studentsQuery->where('section_id', $selectedSection->id);
        }

        $students = $studentsQuery->get();

        if ($students->isEmpty()) {
            $msg = $selectedSection
                ? 'No students found for this class and ' . $selectedSection->section_name . '.'
                : 'No students found for this class in the selected session and branch.';
            return back()->withErrors(['error' => $msg]);
        }

        $studentData = [];

        if ($componentMode === 'all') {
            // Default composite calculation path (Play-9 All Components & Class 10 High School)
            foreach ($students as $student) {
                $studentMarks = $allMarks->where('student_id', $student->id);
                $grandTotal = $studentMarks->sum('total_mark');
                $totalGradePoints = $studentMarks->sum('grade_point');
                $subjectCount = $studentMarks->count();

                $is_failed = $studentMarks->contains(function ($m) {
                    return $m->letter_grade == 'F' || $m->letter_grade == 'Fail';
                });

                $cgpa = 0.00;
                if (!$is_failed && $subjectCount > 0) {
                    $cgpa = number_format($totalGradePoints / $subjectCount, 2);
                }
                $finalGrade = $is_failed ? 'F' : $this->getFinalGrade($cgpa);

                $studentData[] = (object)[
                    'student'       => $student,
                    'marks'         => $studentMarks->keyBy('subject_id'),
                    'partial_marks' => null,
                    'grand_total'   => $grandTotal,
                    'cgpa'          => $is_failed ? '0.00' : $cgpa,
                    'final_grade'   => $finalGrade
                ];
            }
        } else {
            // Non-mutating partial-component calculation path (CT Only, MT Only, CT + MT, Terminal Only)
            foreach ($students as $student) {
                $studentMarks = $allMarks->where('student_id', $student->id)->keyBy('subject_id');
                $partialSubjectMarks = [];
                $selectedGrandTotal = 0.0;
                $totalSelectedGradePoints = 0.0;
                $evaluatedSubjectCount = 0;
                $isPartialFailed = false;

                foreach ($schedules as $sched) {
                    $subId = $sched->subject_id;
                    $markRecord = $studentMarks->get($subId);

                    $ctFull = (float)($sched->ct_marks ?? 0);
                    $mtFull = (float)($sched->mcq_marks ?? 0);
                    $termFull = (float)($sched->written_marks ?? 0);

                    $ctObtained = $markRecord ? (float)$markRecord->ct_mark : 0.0;
                    $mtObtained = $markRecord ? (float)$markRecord->mcq_mark : 0.0;
                    $termObtained = $markRecord ? (float)$markRecord->written_mark : 0.0;

                    if ($componentMode === 'ct_only') {
                        $selectedObtained = $ctObtained;
                        $selectedFull = $ctFull;
                    } elseif ($componentMode === 'mt_only') {
                        $selectedObtained = $mtObtained;
                        $selectedFull = $mtFull;
                    } elseif ($componentMode === 'ct_mt') {
                        $selectedObtained = $ctObtained + $mtObtained;
                        $selectedFull = $ctFull + $mtFull;
                    } elseif ($componentMode === 'terminal_only') {
                        $selectedObtained = $termObtained;
                        $selectedFull = $termFull;
                    } else {
                        $selectedObtained = $ctObtained + $mtObtained + $termObtained;
                        $selectedFull = (float)($sched->full_marks > 0 ? $sched->full_marks : ($ctFull + $mtFull + $termFull));
                    }

                    $isExempt = ($selectedFull <= 0.0);
                    $hasMark = ($markRecord !== null);

                    if ($isExempt) {
                        $gradeInfo = ['grade' => '-', 'point' => 0.0, 'comment' => 'N/A'];
                    } elseif (!$hasMark) {
                        $gradeInfo = ['grade' => '-', 'point' => 0.0, 'comment' => 'Missing'];
                    } else {
                        $gradeInfo = $this->calculatePartialGradeAndPoint($selectedObtained, $selectedFull);
                    }

                    if (!$isExempt && $hasMark) {
                        if ($gradeInfo['grade'] === 'F') {
                            $isPartialFailed = true;
                        }
                        $selectedGrandTotal += $selectedObtained;
                        $totalSelectedGradePoints += $gradeInfo['point'];
                        $evaluatedSubjectCount++;
                    }

                    $partialSubjectMarks[$subId] = (object)[
                        'ct'                 => $ctObtained,
                        'mt'                 => $mtObtained,
                        'term'               => $termObtained,
                        'total'              => $isExempt ? 0.0 : $selectedObtained,
                        'letter_grade'       => $gradeInfo['grade'],
                        'grade_point'        => $gradeInfo['point'],
                        'selected_full'      => $selectedFull,
                        'has_mark'           => $hasMark,
                        'is_exempt'          => $isExempt,
                        'is_ct_applicable'   => ($ctFull > 0),
                        'is_mt_applicable'   => ($mtFull > 0),
                        'is_term_applicable' => ($termFull > 0),
                    ];
                }

                $cgpa = 0.00;
                if (!$isPartialFailed && $evaluatedSubjectCount > 0) {
                    $cgpa = number_format($totalSelectedGradePoints / $evaluatedSubjectCount, 2);
                }
                $finalGrade = $isPartialFailed ? 'F' : $this->getFinalGrade($cgpa);

                $studentData[] = (object)[
                    'student'       => $student,
                    'marks'         => $studentMarks,
                    'partial_marks' => collect($partialSubjectMarks),
                    'grand_total'   => $selectedGrandTotal,
                    'cgpa'          => $isPartialFailed ? '0.00' : $cgpa,
                    'final_grade'   => $finalGrade
                ];
            }
        }

        // Sort by merit first to establish accurate merit positions
        usort($studentData, function ($a, $b) {
            $aFail = ($a->final_grade === 'F' || $a->final_grade === 'Fail');
            $bFail = ($b->final_grade === 'F' || $b->final_grade === 'Fail');
            if ($aFail !== $bFail) {
                return $aFail ? 1 : -1;
            }
            if ((float)$a->cgpa == (float)$b->cgpa) {
                return (float)$b->grand_total <=> (float)$a->grand_total;
            }
            return (float)$b->cgpa <=> (float)$a->cgpa;
        });

        // Assign dense merit position/rank to each student (ties get same rank: 1, 1, 2, 3...)
        $currentRank = 0;
        $prevScoreKey = null;

        foreach ($studentData as $item) {
            $isFailed = ($item->final_grade === 'F' || $item->final_grade === 'Fail');
            $scoreKey = ($isFailed ? 'FAIL_' : 'PASS_') . ((float)$item->cgpa) . '_' . ((float)$item->grand_total);

            if ($scoreKey !== $prevScoreKey) {
                $currentRank++;
                $prevScoreKey = $scoreKey;
            }

            $item->merit_rank = $currentRank;
        }

        // Apply roll wise or merit wise sorting based on filter
        $sortBy = $request->input('sort_by', 'roll');
        if ($sortBy === 'roll') {
            usort($studentData, function ($a, $b) {
                $rollA = (string)($a->student->roll_number ?? $a->student->student_identity ?? '');
                $rollB = (string)($b->student->roll_number ?? $b->student->student_identity ?? '');
                $cmp = strnatcmp($rollA, $rollB);
                if ($cmp === 0) {
                    return ($a->merit_rank ?? 0) <=> ($b->merit_rank ?? 0);
                }
                return $cmp;
            });
        } else {
            // When sorting by merit, tied students are ordered by roll number ascending
            usort($studentData, function ($a, $b) {
                if ($a->merit_rank != $b->merit_rank) {
                    return $a->merit_rank <=> $b->merit_rank;
                }
                $rollA = (string)($a->student->roll_number ?? $a->student->student_identity ?? '');
                $rollB = (string)($b->student->roll_number ?? $b->student->student_identity ?? '');
                return strnatcmp($rollA, $rollB);
            });
        }

        $sessionYear = SessionYear::find($request->session_year_id);
        $logoSrc = $this->getLogoBase64();
        $signatureSrc = $this->getSignatureBase64();

        // Format subject names for each schedule (using short abbreviations for compact table headers)
        foreach ($schedules as $schedule) {
            $schedule->formatted_subject_name = self::formatSubjectName($schedule->subject->subject_name ?? '', true);
        }

        // Dynamically compute subject chunks for multi-page layout (optimized for column density)
        $totalSubjects = $schedules->count();
        $subCols = in_array($componentMode, ['ct_only', 'mt_only', 'terminal_only']) ? 2 : 4;
        if ($subCols === 2) {
            if ($totalSubjects <= 14) {
                $subjectChunks = collect([$schedules]);
            } else {
                $chunkSize = (int)ceil($totalSubjects / 2);
                $subjectChunks = $schedules->chunk($chunkSize)->values();
            }
        } else {
            if ($totalSubjects <= 8) {
                $subjectChunks = collect([$schedules]);
            } elseif ($totalSubjects <= 14) {
                $chunkSize = (int)ceil($totalSubjects / 2);
                $subjectChunks = $schedules->chunk($chunkSize)->values();
            } else {
                $chunkSize = (int)ceil($totalSubjects / 3);
                $subjectChunks = $schedules->chunk($chunkSize)->values();
            }
        }

        $data = array_merge([
            'exam'          => $exam,
            'schoolClass'   => $schoolClass,
            'section'       => $selectedSection,
            'branch'        => $branch,
            'sessionYear'   => $sessionYear,
            'schedules'     => $schedules,
            'subjectChunks' => $subjectChunks,
            'totalSubjects' => $totalSubjects,
            'studentData'   => $studentData,
            'sortBy'        => $sortBy,
            'componentMode' => $componentMode,
            'logoSrc'       => $logoSrc,
            'signatureSrc'  => $signatureSrc,
        ], self::getFontPaths());

        $pdf = PDF::loadView('pages.results.tabulation_pdf', $data)->setPaper('a4', 'landscape');
        $sectionSuffix = !empty($selectedSection) ? '_' . str_replace(' ', '_', $selectedSection->section_name) : '';
        return $pdf->stream('Tabulation_Sheet_' . str_replace(' ', '_', $schoolClass->class_name) . $sectionSuffix . '.pdf');
    }

    /**
     * Combined Multi-Term (N >= 2) Tabulation Sheet PDF generation logic (Strictly Additive).
     */
    public function tabulationCombinedGenerate(Request $request, CombinedTabulationService $combinedTabulationService)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', '300');

        $validated = $request->validate([
            'session_year_id' => ['required', 'integer', 'exists:session_years,id'],
            'branch_id'       => ['required', 'integer', 'exists:branches,id'],
            'class_id'        => ['required', 'integer', 'exists:classes,id'],
            'section_id'      => ['nullable'],
            'exam_ids'        => ['required', 'array', 'min:2'],
            'exam_ids.*'      => ['required', 'integer', 'distinct', 'exists:exams,id'],
            'sort_by'         => ['nullable', 'in:roll,merit'],
        ]);

        $sessionYear = SessionYear::findOrFail((int) $validated['session_year_id']);
        $branch = Branch::findOrFail((int) $validated['branch_id']);
        $schoolClass = Classes::findOrFail((int) $validated['class_id']);

        $requestedExamIds = array_values(array_map('intval', $validated['exam_ids']));
        $selectedExams = Exam::whereIn('id', $requestedExamIds)
            ->where('session_year_id', $sessionYear->id)
            ->get();

        if ($selectedExams->count() !== count($requestedExamIds)) {
            throw ValidationException::withMessages([
                'exam_ids' => ['All selected exams must belong to the chosen academic session.'],
            ]);
        }

        $selectedSection = null;
        if ($request->filled('section_id') && $request->input('section_id') !== 'all') {
            $rawSectionId = (string) $request->input('section_id');
            if (!ctype_digit($rawSectionId)) {
                throw ValidationException::withMessages([
                    'section_id' => ['Invalid section selected.'],
                ]);
            }

            $selectedSection = Section::find((int) $rawSectionId);
            if (!$selectedSection) {
                throw ValidationException::withMessages([
                    'section_id' => ['The selected section does not exist.'],
                ]);
            }
        }

        $sortBy = (string) ($validated['sort_by'] ?? 'roll');

        $payload = $combinedTabulationService->buildTabulationData(
            $sessionYear,
            $branch,
            $schoolClass,
            $selectedExams,
            $selectedSection,
            $sortBy
        );

        if (empty($payload['has_students'])) {
            $msg = $selectedSection
                ? 'No students found for this class and ' . $selectedSection->section_name . '.'
                : 'No students found for this class in the selected session and branch.';

            return back()->withErrors(['error' => $msg]);
        }

        if (empty($payload['has_subjects'])) {
            return back()->withErrors(['error' => 'No applicable subjects found for this class across the selected exams.']);
        }

        $data = array_merge($payload, [
            'logoSrc'      => $this->getLogoBase64(),
            'signatureSrc' => $this->getSignatureBase64(),
        ], self::getFontPaths());

        $pdf = PDF::loadView('pages.results.tabulation_combined_pdf', $data)->setPaper('a4', 'landscape');
        $sectionSuffix = !empty($selectedSection) ? '_' . str_replace(' ', '_', $selectedSection->section_name) : '';
        $filename = 'Combined_Tabulation_'
            . str_replace(' ', '_', $schoolClass->class_name)
            . $sectionSuffix
            . '_'
            . str_replace(' ', '_', (string) ($sessionYear->session_name ?? date('Y')))
            . '.pdf';

        return $pdf->stream($filename);
    }

    /**
     * Calculate Grade and Point for Partial Component Evaluation (Proportional 33% threshold)
     */
    protected function calculatePartialGradeAndPoint($obtained, $fullMarks)
    {
        $obtained = (float)$obtained;
        $fullMarks = (float)$fullMarks;
        if ($fullMarks <= 0) {
            return ['grade' => '-', 'point' => 0.0, 'comment' => 'N/A'];
        }

        // Proportional 33% passing threshold
        $effectivePassMarks = $fullMarks * 0.33;
        if ($obtained < $effectivePassMarks) {
            return ['grade' => 'F', 'point' => 0.0, 'comment' => 'Fail'];
        }

        $pct = ($obtained / $fullMarks) * 100.0;
        if ($pct >= 80) return ['grade' => 'A+', 'point' => 5.0, 'comment' => 'Excellent'];
        if ($pct >= 70) return ['grade' => 'A',  'point' => 4.0, 'comment' => 'Very Good'];
        if ($pct >= 60) return ['grade' => 'A-', 'point' => 3.5, 'comment' => 'Good'];
        if ($pct >= 50) return ['grade' => 'B',  'point' => 3.0, 'comment' => 'Average'];
        if ($pct >= 40) return ['grade' => 'C',  'point' => 2.0, 'comment' => 'Poor'];
        if ($pct >= 33) return ['grade' => 'D',  'point' => 1.0, 'comment' => 'Very Poor'];
        return ['grade' => 'F', 'point' => 0.0, 'comment' => 'Fail'];
    }

    /**
     * Helper to return absolute TrueType font paths formatted for DomPDF CSS
     */
    public static function getFontPaths(): array
    {
        return AcademicProgressReportService::getFontPaths();
    }

    /**
     * Map database Bengali subject names to clean English titles for marksheet and tabulation rendering
     */
    public static function formatSubjectName(?string $name, bool $short = false): string
    {
        return AcademicProgressReportService::formatSubjectName($name, $short);
    }
}
