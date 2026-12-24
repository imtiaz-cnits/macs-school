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
use App\Services\Students\StudentCohortResolver;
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
        $exams = Exam::orderBy('name', 'asc')->get(['id', 'name', 'session_year_id', 'branch_id']);
        $sessions = SessionYear::orderBy('session_name', 'desc')->get();
        $classes = Classes::all();
        $branches = Branch::query()->orderBy('id')->get(['id', 'branch_name']);

        // Default Branch: prefer Jalalpur Branch, fallback to first branch (Option 1A)
        $defaultBranch = $branches->first(
            static fn (Branch $b): bool => stripos((string) $b->branch_name, 'jalalpur') !== false
        ) ?? $branches->first();
        $defaultBranchId = $defaultBranch ? (int) $defaultBranch->id : null;

        // Default Session: latest session that actually has exams configured (Option 2A)
        $sessionIdsWithExams = $exams->pluck('session_year_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->all();
        $defaultSession = $sessions->first(
            static fn (SessionYear $s): bool => in_array((int) $s->id, $sessionIdsWithExams, true)
        ) ?? $sessions->first();
        $defaultSessionId = $defaultSession ? (int) $defaultSession->id : null;

        $examsPayload = $exams->map(static fn (Exam $e): array => [
            'id'              => (int) $e->id,
            'name'            => (string) $e->name,
            'session_year_id' => $e->session_year_id !== null ? (int) $e->session_year_id : null,
            'branch_id'       => $e->branch_id !== null ? (int) $e->branch_id : null,
        ])->values()->all();

        // Scope sections by (branch_id, session_year_id, class_id) across live students & promoted history
        $sectionNames = Section::pluck('section_name', 'id');
        $scopedSectionBuckets = [];

        $liveRows = Student::select('branch_id', 'session_year_id', 'class_id', 'section_id')
            ->whereNotNull('branch_id')
            ->whereNotNull('session_year_id')
            ->whereNotNull('class_id')
            ->whereNotNull('section_id')
            ->distinct()
            ->get();

        foreach ($liveRows as $row) {
            $key = "{$row->branch_id}:{$row->session_year_id}:{$row->class_id}";
            $secId = (int) $row->section_id;
            if (isset($sectionNames[$secId])) {
                $scopedSectionBuckets[$key][$secId] = [
                    'id'           => $secId,
                    'section_name' => (string) $sectionNames[$secId],
                ];
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('student_academic_histories')) {
            $hasHistBranch = \Illuminate\Support\Facades\Schema::hasColumn('student_academic_histories', 'branch_id');
            $histQuery = \Illuminate\Support\Facades\DB::table('student_academic_histories as sah')
                ->join('students as st', 'st.id', '=', 'sah.student_id')
                ->whereNotNull('sah.session_year_id')
                ->whereNotNull('sah.class_id')
                ->whereNotNull('sah.section_id')
                ->selectRaw(
                    ($hasHistBranch ? 'COALESCE(sah.branch_id, st.branch_id)' : 'st.branch_id')
                    . ' as branch_id, sah.session_year_id, sah.class_id, sah.section_id'
                )
                ->distinct()
                ->get();

            foreach ($histQuery as $hRow) {
                if (empty($hRow->branch_id)) {
                    continue;
                }
                $key = "{$hRow->branch_id}:{$hRow->session_year_id}:{$hRow->class_id}";
                $secId = (int) $hRow->section_id;
                if (isset($sectionNames[$secId])) {
                    $scopedSectionBuckets[$key][$secId] = [
                        'id'           => $secId,
                        'section_name' => (string) $sectionNames[$secId],
                    ];
                }
            }
        }

        $classSections = [];
        foreach ($scopedSectionBuckets as $key => $bucket) {
            ksort($bucket);
            $classSections[$key] = array_values($bucket);
        }

        return view('pages.results.index', compact(
            'exams',
            'examsPayload',
            'sessions',
            'classes',
            'branches',
            'classSections',
            'defaultSessionId',
            'defaultBranchId'
        ));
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
            'session_year_id' => 'required|integer|exists:session_years,id',
            'branch_id'       => 'required|integer|exists:branches,id',
            'exam_id'         => 'required|integer|exists:exams,id',
            'publish_date'    => ['nullable', 'date'],
        ]);

        if (!$request->filled('student_identity') && !$request->filled('class_id')) {
            return back()->withErrors(['error' => 'Please provide a Student ID/Roll OR select a Class for bulk marksheet generation!']);
        }

        $exam = Exam::findOrFail($request->exam_id);
        $sessionYear = SessionYear::findOrFail($request->session_year_id);
        $branch = Branch::findOrFail($request->branch_id);
        $branchId = (int) $branch->id;

        if ((int) $exam->session_year_id !== (int) $sessionYear->id) {
            return back()
                ->withInput()
                ->withErrors(['exam_id' => 'Selected exam does not belong to the chosen academic session.']);
        }

        $logoSrc = $this->getLogoBase64();
        $signatureSrc = $this->getSignatureBase64();
        $publishDateFormatted = $this->formatPublishDate($request->input('publish_date'));

        if ($request->filled('student_identity')) {
            // SINGLE STUDENT MODE (strictly branch/session/class-scoped; never matches DB PK `students.id`)
            $lookup = $this->resolveStudentForMarksheet($request);
            $student = $lookup['student'];
            if (!$student) {
                return back()
                    ->withInput()
                    ->withErrors(['error' => $lookup['error'] ?? 'Student not found in the selected branch. Please verify the Branch, Student ID, or Roll number!']);
            }

            if (!$student->relationLoaded('branch') || !$student->branch) {
                $student->setRelation('branch', $branch);
            }

            $schedules = $this->getClassSchedules($student->class_id, $branchId);
            $topMarks = $this->getClassTopMarks($sessionYear->id, $student->class_id, $exam->id, $branchId);
            $totalClassStudents = $this->getTotalClassStudents($student->class_id, $sessionYear->id, $branchId, (int) $exam->id);
            $meritMap = $this->getClassMeritMap($sessionYear->id, $student->class_id, $exam->id, $branchId);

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
            // BULK CLASS MODE (strictly branch-scoped per Option 1A)
            $class = Classes::findOrFail($request->class_id);

            $selectedSection = null;
            if ($request->filled('section_id') && $request->section_id !== 'all') {
                $selectedSection = Section::find($request->section_id);
            }

            $students = app(StudentCohortResolver::class)->forCohort(
                (int) $sessionYear->id,
                $branchId,
                (int) $class->id,
                $selectedSection?->id !== null ? (int) $selectedSection->id : null,
                null,
                false,
                ['schoolClass', 'branch', 'section', 'shift', 'sessionYear']
            );

            if ($students->isEmpty()) {
                $sectionName = $selectedSection ? " ({$selectedSection->section_name})" : "";
                return back()->withErrors(['error' => "No students found in {$class->class_name}{$sectionName} for {$branch->branch_name} in this academic session."]);
            }

            $schedules = $this->getClassSchedules($class->id, $branchId);
            $topMarks = $this->getClassTopMarks($sessionYear->id, $class->id, $exam->id, $branchId);
            $totalClassStudents = $this->getTotalClassStudents($class->id, $sessionYear->id, $branchId, (int) $exam->id);
            $meritMap = $this->getClassMeritMap($sessionYear->id, $class->id, $exam->id, $branchId);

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
            'session_year_id' => 'required|integer|exists:session_years,id',
            'branch_id'       => 'required|integer|exists:branches,id',
            'publish_date'    => ['nullable', 'date'],
        ]);

        if (!$request->filled('student_identity') && !$request->filled('class_id')) {
            return back()->withErrors(['error' => 'Please provide a Student ID/Roll OR select a Class for bulk marksheet generation!']);
        }

        $sessionYear = SessionYear::findOrFail($request->session_year_id);
        $branch = Branch::findOrFail($request->branch_id);
        $branchId = (int) $branch->id;
        $publishDateFormatted = $this->formatPublishDate($request->input('publish_date'));

        // Find the 3 terminal exams strictly inside the selected session year
        $terms = $this->reportService()->resolveSessionTermExams((int) $sessionYear->id);
        $exam1 = $terms['exam1'];
        $exam2 = $terms['exam2'];
        $exam3 = $terms['exam3'];

        $exam1Id = $exam1 ? (int) $exam1->id : 0;
        $exam2Id = $exam2 ? (int) $exam2->id : 0;
        $exam3Id = $exam3 ? (int) $exam3->id : 0;
        $validTermExamIds = array_values(array_filter([$exam1Id, $exam2Id, $exam3Id]));

        if (empty($validTermExamIds)) {
            return back()
                ->withInput()
                ->withErrors(['session_year_id' => 'No exams are configured for the selected academic session.']);
        }

        $cohortFallbackExamId = $exam3Id > 0 ? $exam3Id : ($exam2Id > 0 ? $exam2Id : $exam1Id);
        $logoSrc = $this->getLogoBase64();
        $signatureSrc = $this->getSignatureBase64();

        if ($request->filled('student_identity')) {
            // SINGLE STUDENT MODE (strictly branch/session/class-scoped; never matches DB PK `students.id`)
            $lookup = $this->resolveStudentForMarksheet($request);
            $student = $lookup['student'];
            if (!$student) {
                return back()
                    ->withInput()
                    ->withErrors(['error' => $lookup['error'] ?? 'Student not found in the selected branch. Please verify the Branch, Student ID, or Roll number!']);
            }

            if (!$student->relationLoaded('branch') || !$student->branch) {
                $student->setRelation('branch', $branch);
            }

            $schedules = $this->getClassSchedules($student->class_id, $branchId);
            $topMarksTerm3 = $exam3Id > 0
                ? $this->getClassTopMarks($sessionYear->id, $student->class_id, $exam3Id, $branchId)
                : collect();
            $combinedTopMarks = $this->getClassCombinedTopMarks($sessionYear->id, $student->class_id, $validTermExamIds, $branchId);
            $totalClassStudents = $this->getTotalClassStudents($student->class_id, $sessionYear->id, $branchId, $cohortFallbackExamId);

            $meritMaps = [
                $exam1Id => $this->getClassMeritMap($sessionYear->id, $student->class_id, $exam1Id, $branchId),
                $exam2Id => $this->getClassMeritMap($sessionYear->id, $student->class_id, $exam2Id, $branchId),
                $exam3Id => $this->getClassMeritMap($sessionYear->id, $student->class_id, $exam3Id, $branchId),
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

            $pdf = $this->reportService()->renderCombinedReportPdf([$report], $publishDateFormatted);
            return $pdf->stream('Progress_Report_Combined_' . $student->student_identity . '.pdf');
        } else {
            // BULK CLASS MODE (strictly branch-scoped per Option 1A)
            $class = Classes::findOrFail($request->class_id);

            $selectedSection = null;
            if ($request->filled('section_id') && $request->section_id !== 'all') {
                $selectedSection = Section::find($request->section_id);
            }

            $students = app(StudentCohortResolver::class)->forCohort(
                (int) $sessionYear->id,
                $branchId,
                (int) $class->id,
                $selectedSection?->id !== null ? (int) $selectedSection->id : null,
                null,
                false,
                ['schoolClass', 'branch', 'section', 'shift', 'sessionYear']
            );

            if ($students->isEmpty()) {
                $sectionName = $selectedSection ? " ({$selectedSection->section_name})" : "";
                return back()->withErrors(['error' => "No students found in {$class->class_name}{$sectionName} for {$branch->branch_name} in this academic session."]);
            }

            $schedules = $this->getClassSchedules($class->id, $branchId);
            $topMarksTerm3 = $exam3Id > 0
                ? $this->getClassTopMarks($sessionYear->id, $class->id, $exam3Id, $branchId)
                : collect();
            $combinedTopMarks = $this->getClassCombinedTopMarks($sessionYear->id, $class->id, $validTermExamIds, $branchId);
            $totalClassStudents = $this->getTotalClassStudents($class->id, $sessionYear->id, $branchId, $cohortFallbackExamId);

            $meritMaps = [
                $exam1Id => $this->getClassMeritMap($sessionYear->id, $class->id, $exam1Id, $branchId),
                $exam2Id => $this->getClassMeritMap($sessionYear->id, $class->id, $exam2Id, $branchId),
                $exam3Id => $this->getClassMeritMap($sessionYear->id, $class->id, $exam3Id, $branchId),
            ];

            $studentIds = $students->pluck('id')->all();
            $marksByStudent = empty($validTermExamIds)
                ? collect()
                : Mark::with('subject')
                    ->whereIn('student_id', $studentIds)
                    ->where('session_year_id', $sessionYear->id)
                    ->whereIn('exam_id', $validTermExamIds)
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

            $pdf = $this->reportService()->renderCombinedReportPdf($reports, $publishDateFormatted);
            $sectionSuffix = !empty($selectedSection) ? '_' . str_replace(' ', '_', $selectedSection->section_name) : '';
            return $pdf->stream('Bulk_Combined_Reports_' . str_replace(' ', '_', $class->class_name) . $sectionSuffix . '_' . str_replace(' ', '_', $sessionYear->session_name) . '.pdf');
        }
    }

    /**
     * Build combined 3-term student report data package (thin delegator preserving ReflectionMethod signature)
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
        return $this->reportService()->buildCombinedReportData(
            $student,
            $sessionYear,
            $exam1,
            $exam2,
            $exam3,
            $schedules,
            $topMarksTerm3,
            $combinedTopMarks,
            (int) $totalClassStudents,
            (string) $logoSrc,
            (string) $signatureSrc,
            $meritMaps,
            $preloadedMarks,
            $preloadedSubjects,
            $preloadedSbaSubject,
            $sbaSubjectResolved,
            null,
            $student->branch_id ? (int) $student->branch_id : null
        );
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

    protected function getClassTopMarks($sessionYearId, $classId, $examId, $branchId = null)
    {
        return $this->reportService()->getClassTopMarks(
            (int) $sessionYearId,
            (int) $classId,
            (int) $examId,
            $branchId !== null && (int) $branchId > 0 ? (int) $branchId : null
        );
    }

    protected function getClassCombinedTopMarks($sessionYearId, $classId, array $examIds, $branchId = null)
    {
        return collect($this->reportService()->getClassCombinedTopMarks(
            (int) $sessionYearId,
            (int) $classId,
            $examIds,
            $branchId !== null && (int) $branchId > 0 ? (int) $branchId : null
        ));
    }

    protected function getTotalClassStudents($classId, $sessionYearId, $branchId = null, $examId = null)
    {
        return $this->reportService()->getTotalClassStudents(
            (int) $classId,
            (int) $sessionYearId,
            $examId !== null && (int) $examId > 0 ? (int) $examId : null,
            $branchId !== null && (int) $branchId > 0 ? (int) $branchId : null
        );
    }

    /**
     * Locate student by exact `student_identity` or cohort `Class + Roll` (never by DB PK `students.id`).
     */
    protected function findStudent(Request $request): ?Student
    {
        return $this->resolveStudentForMarksheet($request)['student'];
    }

    /**
     * Resolve a single student for Marksheet Hub (`Single Exam` and `Combined 3-Terms`),
     * returning explicit error messaging on mismatch, missing Class for Roll search, or multi-section ambiguity.
     *
     * @return array{student: ?Student, error: ?string}
     */
    protected function resolveStudentForMarksheet(Request $request): array
    {
        $resolver = app(StudentCohortResolver::class);
        $rawIdentifier = trim((string) $request->student_identity);
        if ($rawIdentifier === '') {
            return [
                'student' => null,
                'error'   => 'Please provide a Student ID or Roll number.',
            ];
        }

        $normalizedUpper = strtoupper($rawIdentifier);
        $sessionYearId = $request->filled('session_year_id') ? (int) $request->input('session_year_id') : null;
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;
        $classId = $request->filled('class_id') ? (int) $request->input('class_id') : null;
        $sectionId = ($request->filled('section_id') && $request->section_id !== 'all') ? (int) $request->input('section_id') : null;

        // Pass 1: Exact `student_identity` match (branch-scoped, case-insensitive, trimmed; never matches DB PK `students.id`)
        $direct = Student::with(['schoolClass', 'branch', 'section', 'shift', 'sessionYear'])
            ->when($branchId !== null && $branchId > 0, static fn ($q) => $q->where('branch_id', $branchId))
            ->whereRaw('UPPER(TRIM(student_identity)) = ?', [$normalizedUpper])
            ->first();

        if ($direct instanceof Student) {
            if ($sessionYearId !== null) {
                $resolved = $resolver->resolveForStudentSession($direct, $sessionYearId, $classId, true);
                if (!$resolved instanceof Student) {
                    return [
                        'student' => null,
                        'error'   => "Student ID '{$rawIdentifier}' does not belong to the selected Academic Session and Class. Please verify the filters or select the matching Class.",
                    ];
                }
            } else {
                if ($classId !== null && $classId > 0 && (int) $direct->class_id !== $classId) {
                    return [
                        'student' => null,
                        'error'   => "Student ID '{$rawIdentifier}' does not belong to the selected Class.",
                    ];
                }
                $resolved = $direct;
            }

            if ($branchId !== null && $branchId > 0 && (int) $resolved->branch_id !== $branchId) {
                return [
                    'student' => null,
                    'error'   => "Student ID '{$rawIdentifier}' does not belong to the selected Branch for this session.",
                ];
            }

            if ($sectionId !== null && $sectionId > 0 && (int) $resolved->section_id !== $sectionId) {
                return [
                    'student' => null,
                    'error'   => "Student ID '{$rawIdentifier}' does not belong to the selected Section in this session and class.",
                ];
            }

            return ['student' => $resolved, 'error' => null];
        }

        // Pass 2: Cohort Roll match (runs only when Pass 1 found no exact `student_identity`)
        if ($classId === null || $classId <= 0) {
            return [
                'student' => null,
                'error'   => 'Please select a Class when searching by Roll number (or enter the full Student ID).',
            ];
        }

        if ($sessionYearId !== null && $branchId !== null && $branchId > 0) {
            $cohort = $resolver->forCohort(
                $sessionYearId,
                $branchId,
                $classId,
                $sectionId,
                null,
                true,
                ['schoolClass', 'branch', 'section', 'shift', 'sessionYear']
            );

            // Edge case: exact `student_identity` matched via historical branch override
            $byIdentity = $cohort->first(
                static fn (Student $s): bool => strtoupper(trim((string) $s->student_identity)) === $normalizedUpper
            );
            if ($byIdentity instanceof Student) {
                return ['student' => $byIdentity, 'error' => null];
            }

            $rollMatches = $cohort->filter(static function (Student $s) use ($rawIdentifier): bool {
                $roll = trim((string) ($s->roll_number ?? ''));
                if ($roll === '') {
                    return false;
                }
                if ($roll === $rawIdentifier) {
                    return true;
                }
                if (ctype_digit($roll) && ctype_digit($rawIdentifier)) {
                    $normRoll = ltrim($roll, '0') ?: '0';
                    $normInput = ltrim($rawIdentifier, '0') ?: '0';

                    return $normRoll === $normInput;
                }

                return false;
            })->values();

            if ($rollMatches->count() > 1) {
                $sectionsList = $rollMatches
                    ->map(static fn (Student $s): string => trim((string) ($s->section?->section_name ?? 'Unknown Section')))
                    ->unique()
                    ->values()
                    ->implode(', ');

                return [
                    'student' => null,
                    'error'   => "Multiple students share Roll {$rawIdentifier} in this class ({$sectionsList}). Please select a Section or enter the full Student ID.",
                ];
            }

            if ($rollMatches->count() === 1) {
                return ['student' => $rollMatches->first(), 'error' => null];
            }
        }

        return [
            'student' => null,
            'error'   => 'Student not found in the selected branch, session, and class. Please verify the Branch, Academic Session, Class, Student ID, or Roll number!',
        ];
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
    protected function getClassMeritMap($sessionYearId, $classId, $examId, $branchId = null)
    {
        return $this->reportService()->getClassMeritMap(
            $sessionYearId ? (int) $sessionYearId : null,
            $classId ? (int) $classId : null,
            $examId ? (int) $examId : null,
            false,
            $branchId !== null && (int) $branchId > 0 ? (int) $branchId : null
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

        $students = app(StudentCohortResolver::class)->forCohort(
            (int) $request->session_year_id,
            (int) $branch->id,
            (int) $schoolClass->id,
            $selectedSection?->id !== null ? (int) $selectedSection->id : null,
            null,
            false,
            ['section']
        );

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
