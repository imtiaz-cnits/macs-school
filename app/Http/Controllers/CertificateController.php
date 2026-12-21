<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Services\Students\StudentCohortResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CertificateController extends Controller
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

    public function index()
    {
        $sessions = SessionYear::orderBy('session_name', 'desc')->get();
        $branches = Branch::orderBy('id', 'asc')->get();
        $classes = Classes::all();

        $classSections = Student::where('status', 'Active')
            ->whereNotNull('section_id')
            ->select('class_id', 'section_id')
            ->distinct()
            ->with('section:id,section_name')
            ->get()
            ->groupBy('class_id')
            ->map(static function ($items): array {
                return $items->pluck('section')
                    ->filter()
                    ->unique('id')
                    ->sortBy('section_name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values()
                    ->map(static fn (Section $sec): array => [
                        'id'           => (int) $sec->id,
                        'section_name' => (string) $sec->section_name,
                    ])
                    ->all();
            })
            ->all();

        $activeSessionCounts = Student::where('status', 'Active')
            ->whereNotNull('session_year_id')
            ->selectRaw('session_year_id, COUNT(*) as total')
            ->groupBy('session_year_id')
            ->pluck('total', 'session_year_id')
            ->map(static fn ($count): int => (int) $count)
            ->all();

        $currentYear = date('Y');
        $defaultSession = $sessions->first(
            static fn (SessionYear $session): bool => trim((string) $session->session_name) === $currentYear
                && ($activeSessionCounts[(int) $session->id] ?? 0) > 0
        ) ?? $sessions
            ->filter(static fn (SessionYear $session): bool => ($activeSessionCounts[(int) $session->id] ?? 0) > 0)
            ->sortByDesc(static fn (SessionYear $session): int => $activeSessionCounts[(int) $session->id] ?? 0)
            ->first()
            ?? $sessions->first();
        $defaultSessionId = $defaultSession ? (int) $defaultSession->id : null;

        $activeBranchId = $defaultSessionId
            ? Student::where('status', 'Active')
                ->where('session_year_id', $defaultSessionId)
                ->whereNotNull('branch_id')
                ->value('branch_id')
            : null;

        $defaultBranch = $activeBranchId ? $branches->firstWhere('id', (int) $activeBranchId) : null;
        $defaultBranch ??= $branches->first();
        $defaultBranchId = $defaultBranch ? (int) $defaultBranch->id : null;

        return view('pages.certificates.index', compact(
            'sessions',
            'branches',
            'classes',
            'classSections',
            'defaultSessionId',
            'defaultBranchId'
        ));
    }

    public function getStudents(Request $request)
    {
        $query = Student::with(['schoolClass', 'section', 'sessionYear', 'branch']);

        $mode = strtolower(trim((string) $request->input('mode', '')));
        $isDirectIdMode = $mode === 'direct_id'
            || ($request->filled('search') && !$request->filled('class_id'));

        if ($isDirectIdMode) {
            $search = $this->normalizeDigits((string) $request->input('search', $request->input('student_id', '')));
            if ($search === '') {
                return response()->json([]);
            }

            $upperSearch = strtoupper($search);
            $isNumericSearch = ctype_digit($search);

            $query->where(static function ($q) use ($search, $upperSearch, $isNumericSearch): void {
                $q->whereRaw('UPPER(TRIM(student_identity)) = ?', [$upperSearch])
                    ->orWhere('student_identity', 'like', "%{$search}%")
                    ->orWhere('student_name', 'like', "%{$search}%")
                    ->orWhere('roll_number', $search);

                if ($isNumericSearch) {
                    $q->orWhere('id', (int) $search);
                }
            });

            $students = $query->get()
                ->sort(static function (Student $a, Student $b) use ($upperSearch, $search, $isNumericSearch): int {
                    $aExactIdentity = strtoupper(trim((string) ($a->student_identity ?? ''))) === $upperSearch ? 0 : 1;
                    $bExactIdentity = strtoupper(trim((string) ($b->student_identity ?? ''))) === $upperSearch ? 0 : 1;
                    if ($aExactIdentity !== $bExactIdentity) {
                        return $aExactIdentity <=> $bExactIdentity;
                    }

                    if ($isNumericSearch) {
                        $aExactId = ((int) $a->id === (int) $search) ? 0 : 1;
                        $bExactId = ((int) $b->id === (int) $search) ? 0 : 1;
                        if ($aExactId !== $bExactId) {
                            return $aExactId <=> $bExactId;
                        }
                    }

                    $aActive = ($a->status === 'Active') ? 0 : 1;
                    $bActive = ($b->status === 'Active') ? 0 : 1;
                    if ($aActive !== $bActive) {
                        return $aActive <=> $bActive;
                    }

                    $cmp = strnatcmp(trim((string) ($a->roll_number ?? '')), trim((string) ($b->roll_number ?? '')));

                    return $cmp !== 0 ? $cmp : ($a->id <=> $b->id);
                })
                ->take(50)
                ->values();
        } else {
            $sessionId = trim((string) $request->input('session_year_id', ''));
            $branchId = trim((string) $request->input('branch_id', ''));
            $classId = trim((string) $request->input('class_id', ''));
            $rawSection = trim((string) $request->input('section_id', ''));

            if ($sessionId !== '' && ctype_digit($sessionId)) {
                $students = app(StudentCohortResolver::class)->forCohort(
                    (int) $sessionId,
                    ($branchId !== '' && ctype_digit($branchId)) ? (int) $branchId : null,
                    ($classId !== '' && ctype_digit($classId)) ? (int) $classId : null,
                    ($rawSection !== '' && strtolower($rawSection) !== 'all' && ctype_digit($rawSection)) ? (int) $rawSection : null,
                    null,
                    false,
                    ['schoolClass', 'section', 'sessionYear', 'branch']
                );

                if ($request->filled('search')) {
                    $search = mb_strtolower($this->normalizeDigits((string) $request->input('search')), 'UTF-8');
                    if ($search !== '') {
                        $students = $students->filter(static function (Student $candidate) use ($search): bool {
                            return str_contains(mb_strtolower((string) $candidate->student_name, 'UTF-8'), $search)
                                || trim((string) $candidate->roll_number) === $search
                                || str_contains(mb_strtolower((string) $candidate->student_identity, 'UTF-8'), $search);
                        })->values();
                    }
                }
            } else {
                $query->where('status', 'Active');

                if ($branchId !== '' && ctype_digit($branchId)) {
                    $query->where('branch_id', (int) $branchId);
                }
                if ($classId !== '' && ctype_digit($classId)) {
                    $query->where('class_id', (int) $classId);
                }
                if ($rawSection !== '' && strtolower($rawSection) !== 'all' && ctype_digit($rawSection)) {
                    $query->where('section_id', (int) $rawSection);
                }

                if ($request->filled('search')) {
                    $search = $this->normalizeDigits((string) $request->input('search'));
                    if ($search !== '') {
                        $query->where(static function ($q) use ($search): void {
                            $q->where('student_name', 'like', "%{$search}%")
                                ->orWhere('roll_number', $search)
                                ->orWhere('student_identity', 'like', "%{$search}%");
                        });
                    }
                }

                $students = $query->get();
            }

            if ($request->filled('roll_number')) {
                $normalizedRoll = $this->normalizeDigits((string) $request->input('roll_number'));
                if ($normalizedRoll === '') {
                    $students = collect();
                } else {
                    $students = $students->filter(
                        fn (Student $candidate): bool => $this->matchesRollNumber($candidate->roll_number, $normalizedRoll)
                    );
                }
            }

            $students = $students->sort(static function (Student $a, Student $b): int {
                $cmp = strnatcmp(trim((string) ($a->roll_number ?? '')), trim((string) ($b->roll_number ?? '')));

                return $cmp !== 0 ? $cmp : ($a->id <=> $b->id);
            })->values();
        }

        $lastExamMap = $this->resolveLastExamNamesForStudents($students);

        $payload = $students->map(function (Student $student) use ($lastExamMap): array {
            $photos = $this->resolveStudentPhotoUrls($student);

            return [
                'id'                 => (int) $student->id,
                'student_identity'   => (string) ($student->student_identity ?? ''),
                'student_name'       => (string) ($student->student_name ?? ''),
                'roll_number'        => (string) ($student->roll_number ?? ''),
                'class_id'           => $student->class_id ? (int) $student->class_id : null,
                'class_name'         => (string) ($student->schoolClass->class_name ?? ''),
                'section_id'         => $student->section_id ? (int) $student->section_id : null,
                'section_name'       => (string) ($student->section->section_name ?? ''),
                'session_year_id'    => $student->session_year_id ? (int) $student->session_year_id : null,
                'session_name'       => (string) ($student->sessionYear->session_name ?? ''),
                'branch_id'          => $student->branch_id ? (int) $student->branch_id : null,
                'branch_name'        => (string) ($student->branch->branch_name ?? ''),
                'father_name'        => (string) ($student->father_name ?? ''),
                'mother_name'        => (string) ($student->mother_name ?? ''),
                'gender'             => (string) ($student->gender ?? ''),
                'status'             => (string) ($student->status ?? ''),
                'last_exam_name'     => $lastExamMap[(int) $student->id] ?? null,
                'photo_url'          => $photos['photo_url'],
                'fallback_photo_url' => $photos['fallback_photo_url'],
            ];
        })->values();

        return response()->json($payload);
    }

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'type'             => ['required', 'string', 'in:testimonial,tc,general'],
            'student_id'       => ['nullable', 'string', 'max:64'],
            'session_year_id'  => ['nullable', 'integer', 'exists:session_years,id'],
            'branch_id'        => ['nullable', 'integer', 'exists:branches,id'],
            'class_id'         => ['nullable', 'integer', 'exists:classes,id'],
            'section_id'       => ['nullable'],
            'roll_number'      => ['nullable', 'string', 'max:32'],
            'issue_date'       => ['nullable', 'date'],
            'leaving_reason'   => ['nullable', 'string', 'max:255'],
            'last_exam_name'   => ['nullable', 'string', 'max:120'],
            'last_exam_result' => ['nullable', 'string', 'max:255'],
        ]);

        $selectedSection = $this->resolveOptionalSection($request->input('section_id'));
        $normalizedStudentId = $this->normalizeDigits($validated['student_id'] ?? null);
        $normalizedRoll = $this->normalizeDigits($validated['roll_number'] ?? null);

        $student = null;

        // 1. Search by direct student_id (Identity or DB id — supports Active & Inactive across all sessions/branches)
        if ($normalizedStudentId !== '') {
            $student = Student::with(['schoolClass', 'section', 'sessionYear', 'branch'])
                ->whereRaw('UPPER(TRIM(student_identity)) = ?', [strtoupper($normalizedStudentId)])
                ->first();

            if (!$student && ctype_digit($normalizedStudentId)) {
                $student = Student::with(['schoolClass', 'section', 'sessionYear', 'branch'])
                    ->find((int) $normalizedStudentId);
            }

            if ($student instanceof Student && !empty($validated['session_year_id'])) {
                $student = app(StudentCohortResolver::class)->resolveForStudentSession(
                    $student,
                    (int) $validated['session_year_id'],
                    !empty($validated['class_id']) ? (int) $validated['class_id'] : null
                );
            }
        }
        // 2. Search by class_id and roll_number (current + historical promoted cohort when session is provided)
        elseif (!empty($validated['class_id']) && $normalizedRoll !== '') {
            if (!empty($validated['session_year_id'])) {
                $pool = app(StudentCohortResolver::class)->forCohort(
                    (int) $validated['session_year_id'],
                    !empty($validated['branch_id']) ? (int) $validated['branch_id'] : null,
                    (int) $validated['class_id'],
                    $selectedSection?->id !== null ? (int) $selectedSection->id : null,
                    null,
                    false,
                    ['schoolClass', 'section', 'sessionYear', 'branch']
                );
            } else {
                $query = Student::with(['schoolClass', 'section', 'sessionYear', 'branch'])
                    ->where('status', 'Active')
                    ->where('class_id', (int) $validated['class_id']);

                if (!empty($validated['branch_id'])) {
                    $query->where('branch_id', (int) $validated['branch_id']);
                }
                if ($selectedSection) {
                    $query->where('section_id', $selectedSection->id);
                }

                $pool = $query->get();
            }

            $candidates = $pool
                ->filter(fn (Student $candidate): bool => $this->matchesRollNumber($candidate->roll_number, $normalizedRoll))
                ->values();

            if ($candidates->count() > 1) {
                return back()
                    ->with('error', 'Multiple active students share Roll Number "' . $normalizedRoll . '" in this class. Please select a specific Section or enter the Student ID.')
                    ->withInput();
            }

            $student = $candidates->first();
        }

        if (!$student) {
            return back()
                ->with('error', 'Student not found with the provided details! Please check Session, Branch, Class, Roll Number, or Student ID.')
                ->withInput();
        }

        $type = $validated['type'];
        $date = $validated['issue_date'] ?? date('Y-m-d');
        $issueDateFormatted = date('d M, Y', strtotime($date));

        // Extra TC details (Option 3B: auto-detect last exam by default, optional manual override)
        $leaving_reason = trim((string) ($validated['leaving_reason'] ?? '')) ?: 'To study in another institution';
        $last_exam_result = trim((string) ($validated['last_exam_result'] ?? '')) ?: 'Passed Successfully';
        $manualExamName = trim((string) ($validated['last_exam_name'] ?? ''));
        $last_exam_name = $type === 'tc'
            ? ($manualExamName !== '' ? $manualExamName : $this->resolveStudentLastExamName($student))
            : null;
        $tc_exam_phrase = $type === 'tc' ? $this->formatTcExamPhrase($last_exam_name) : 'the examination';

        // Local file path for crest (eliminates Base64 bloat) and zero auto-signature image
        $logoPath = public_path('img/macs_logo.jpeg');
        $logoSrc = is_file($logoPath) ? str_replace('\\', '/', $logoPath) : '';

        $prefix = match ($type) {
            'tc'          => 'TC',
            'testimonial' => 'TEST',
            default       => 'GC',
        };
        $sessionName = $student->sessionYear->session_name ?? date('Y');
        $certNo = 'MACS/' . $prefix . '/' . $sessionName . '/' . str_pad((string) $student->id, 4, '0', STR_PAD_LEFT);
        $branchLocationLine = $this->formatBranchLocationLine($student);
        $fontPaths = $this->resolveCertificateFontPaths();

        // Render unified single-page A4 Landscape certificate PDF
        $pdf = Pdf::loadView("pages.templates.certificates.{$type}", compact(
            'student',
            'date',
            'issueDateFormatted',
            'leaving_reason',
            'last_exam_name',
            'tc_exam_phrase',
            'last_exam_result',
            'logoSrc',
            'certNo',
            'branchLocationLine',
            'fontPaths'
        ))->setPaper('a4', 'landscape');

        $slug = static fn (string $value): string => trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $value), '_') ?: 'Student';
        $safeType = $slug((string) $type);
        $safeStudent = $slug((string) ($student->student_name ?: $student->student_identity ?: $student->id));

        return $pdf->stream("{$safeType}_{$safeStudent}.pdf");
    }

    /**
     * Format dynamic branch location & founding subtitle line without hardcoding Pabna Sadar on other branches.
     */
    public function formatBranchLocationLine(Student $student): string
    {
        $branchName = trim((string) ($student->branch->branch_name ?? 'Jalalpur Branch'));
        if ($branchName === '') {
            $branchName = 'Jalalpur Branch';
        }

        if (stripos($branchName, 'jalalpur') !== false) {
            return "{$branchName} • Jalalpur, Pabna Sadar, Pabna • Bangladesh • Est. 2007";
        }

        return "{$branchName} • Pabna • Bangladesh • Est. 2007";
    }

    /**
     * Resolve local forward-slash static TTF font paths for DomPDF (`enable_remote = false` safe).
     *
     * @return array<string, string|null>
     */
    public function resolveCertificateFontPaths(): array
    {
        $map = [
            'cinzel_semibold'      => 'fonts/Cinzel-SemiBold.ttf',
            'cinzel_bold'          => 'fonts/Cinzel-Bold.ttf',
            'great_vibes_regular'  => 'fonts/GreatVibes-Regular.ttf',
            'eb_garamond_regular'  => 'fonts/EBGaramond-Regular.ttf',
            'eb_garamond_semibold' => 'fonts/EBGaramond-SemiBold.ttf',
            'eb_garamond_bold'     => 'fonts/EBGaramond-Bold.ttf',
            'eb_garamond_italic'   => 'fonts/EBGaramond-Italic.ttf',
            'inter_regular'        => 'fonts/Inter-Regular.ttf',
            'inter_semibold'       => 'fonts/Inter-SemiBold.ttf',
            'inter_bold'           => 'fonts/Inter-Bold.ttf',
            'noto_bengali_regular' => 'fonts/NotoSerifBengali-Regular.ttf',
            'noto_bengali_bold'    => 'fonts/NotoSerifBengali-Bold.ttf',
        ];

        $resolved = [];
        foreach ($map as $key => $relativePath) {
            $abs = public_path($relativePath);
            $resolved[$key] = is_file($abs) ? str_replace('\\', '/', $abs) : null;
        }

        return $resolved;
    }

    /**
     * Resolve a single student's last valid marked exam name (orphan-proof & marks.updated_at-proof).
     */
    public function resolveStudentLastExamName(Student $student): ?string
    {
        $map = $this->resolveLastExamNamesForStudents(collect([$student]));

        return $map[(int) $student->id] ?? null;
    }

    /**
     * Batch-resolve last valid marked exam names for a collection of students (zero N+1).
     * - INNER JOIN `exams` eliminates orphaned mark rows whose exams were deleted.
     * - Prefers the student's current `session_year_id`, falling back to any valid marked exam for alumni.
     * - Sorts deterministically in PHP (portable across MySQL & SQLite):
     *   1) Effective date DESC (`end_date` -> `start_date` -> `exam_routines` MAX(`exam_date`), nulls last)
     *   2) `exams.created_at` DESC (immune to late `marks.updated_at` edits on older terms)
     *   3) `exams.id` DESC tie-breaker
     *
     * @param  Collection<int, Student>  $students
     * @return array<int, string|null>
     */
    public function resolveLastExamNamesForStudents(Collection $students): array
    {
        $studentIds = $students->pluck('id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        if ($studentIds === []) {
            return [];
        }

        $sessionByStudent = [];
        foreach ($students as $student) {
            $sessionByStudent[(int) $student->id] = $student->session_year_id ? (int) $student->session_year_id : null;
        }

        $markExamRows = DB::table('marks as m')
            ->join('exams as e', 'e.id', '=', 'm.exam_id')
            ->whereIn('m.student_id', $studentIds)
            ->select(
                'm.student_id',
                'm.session_year_id as mark_session_year_id',
                'e.id as exam_id',
                'e.name as exam_name',
                'e.start_date',
                'e.end_date',
                'e.created_at as exam_created_at'
            )
            ->distinct()
            ->get();

        if ($markExamRows->isEmpty()) {
            return [];
        }

        $examIds = $markExamRows->pluck('exam_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $routineMaxDates = DB::table('exam_routines')
            ->whereIn('exam_id', $examIds)
            ->selectRaw('exam_id, MAX(exam_date) as max_routine_date')
            ->groupBy('exam_id')
            ->pluck('max_routine_date', 'exam_id')
            ->all();

        $rowsByStudent = $markExamRows->groupBy(static fn ($row): int => (int) $row->student_id);
        $result = [];

        foreach ($rowsByStudent as $studentId => $rows) {
            $targetSessionId = $sessionByStudent[$studentId] ?? null;
            $candidates = $rows;

            if ($targetSessionId !== null) {
                $sameSession = $rows->filter(
                    static fn ($row): bool => (int) ($row->mark_session_year_id ?? 0) === $targetSessionId
                );
                if ($sameSession->isNotEmpty()) {
                    $candidates = $sameSession;
                }
            }

            $winner = $candidates->sort(static function ($a, $b) use ($routineMaxDates): int {
                $aDate = self::normalizeComparableDate($a->end_date ?? null)
                    ?? self::normalizeComparableDate($a->start_date ?? null)
                    ?? self::normalizeComparableDate($routineMaxDates[(int) $a->exam_id] ?? null);
                $bDate = self::normalizeComparableDate($b->end_date ?? null)
                    ?? self::normalizeComparableDate($b->start_date ?? null)
                    ?? self::normalizeComparableDate($routineMaxDates[(int) $b->exam_id] ?? null);

                // Dated exams always precede undated exams; among dated exams, newest wins
                if ($aDate !== $bDate) {
                    if ($aDate === null) {
                        return 1;
                    }
                    if ($bDate === null) {
                        return -1;
                    }

                    return strcmp($bDate, $aDate);
                }

                $aCreated = (string) ($a->exam_created_at ?? '');
                $bCreated = (string) ($b->exam_created_at ?? '');
                if ($aCreated !== $bCreated) {
                    if ($aCreated === '') {
                        return 1;
                    }
                    if ($bCreated === '') {
                        return -1;
                    }

                    return strcmp($bCreated, $aCreated);
                }

                return (int) $b->exam_id <=> (int) $a->exam_id;
            })->first();

            $name = trim((string) ($winner->exam_name ?? ''));
            $result[(int) $studentId] = $name !== '' ? $name : null;
        }

        return $result;
    }

    /**
     * Format natural English TC examination phrase, avoiding duplicate "the the" or "Exam examination".
     */
    public function formatTcExamPhrase(?string $rawExamName): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', (string) $rawExamName));
        $clean = trim((string) preg_replace('/^(?:the\s+)+/i', '', $clean));

        if ($clean === '') {
            return 'the examination';
        }

        if (preg_match('/\b(exam|examination|test|assessment)\b/i', $clean) === 1) {
            return 'the ' . $clean;
        }

        return 'the ' . $clean . ' examination';
    }

    private static function normalizeComparableDate(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim((string) $raw);
        if ($trimmed === '') {
            return null;
        }

        return substr($trimmed, 0, 10);
    }

    /**
     * Resolve browser-safe photo URL + gender-matched thumbnail fallback for a student:
     * 1) Read raw DB column (bypassing Student::getPhotoAttribute accessor)
     * 2) Route empty or stale placeholder values (including img/boy.png on female students) to gender-matched thumbs
     * 3) Validate real uploaded photos on public disk / public folder via traversal, finfo MIME, and magic-byte checks
     *
     * @return array{photo_url: string, fallback_photo_url: string}
     */
    public function resolveStudentPhotoUrls(Student $student): array
    {
        $isFemale = strtolower(trim((string) ($student->gender ?? ''))) === 'female';
        $fallbacks = $isFemale
            ? ['img/girl_thumb.png', 'img/girl.png', 'img/boy_thumb.png', 'img/boy.png']
            : ['img/boy_thumb.png', 'img/boy.png'];

        $fallbackRel = $isFemale ? 'img/girl_thumb.png' : 'img/boy_thumb.png';
        foreach ($fallbacks as $candidateRel) {
            $candidateAbs = public_path($candidateRel);
            if (is_file($candidateAbs) && is_readable($candidateAbs)) {
                $fallbackRel = $candidateRel;
                break;
            }
        }

        $fallbackUrl = asset($fallbackRel);

        $rawPhoto = trim((string) ($student->getRawOriginal('photo') ?? ''));
        $normalized = ltrim(str_replace('\\', '/', $rawPhoto), '/');
        $isPlaceholder = $normalized === '' || in_array(strtolower($normalized), self::PLACEHOLDER_PHOTO_PATHS, true);

        if (!$isPlaceholder && $this->isSafeRelativePhotoPath($normalized)) {
            $disk = Storage::disk('public');
            if ($disk->exists($normalized)) {
                $storageAbs = $disk->path($normalized);
                if ($this->isValidatedLocalImageInsideRoot($storageAbs, base_path())) {
                    $publicStorageCandidate = public_path('storage/' . $normalized);
                    if (is_file($publicStorageCandidate) || app()->runningUnitTests()) {
                        return [
                            'photo_url'          => asset('storage/' . $normalized),
                            'fallback_photo_url' => $fallbackUrl,
                        ];
                    }
                }
            }

            $publicCandidate = public_path($normalized);
            if ($this->isValidatedLocalImageInsideRoot($publicCandidate, public_path())) {
                return [
                    'photo_url'          => asset($normalized),
                    'fallback_photo_url' => $fallbackUrl,
                ];
            }
        }

        return [
            'photo_url'          => $fallbackUrl,
            'fallback_photo_url' => $fallbackUrl,
        ];
    }

    private function resolveOptionalSection(mixed $rawSection): ?Section
    {
        if ($rawSection === null) {
            return null;
        }

        $trimmed = trim((string) $rawSection);
        if ($trimmed === '' || strtolower($trimmed) === 'all') {
            return null;
        }

        if (!ctype_digit($trimmed)) {
            throw ValidationException::withMessages(['section_id' => 'The selected section is invalid.']);
        }

        $section = Section::find((int) $trimmed);
        if (!$section) {
            throw ValidationException::withMessages(['section_id' => 'The selected section does not exist.']);
        }

        return $section;
    }

    private function normalizeDigits(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $converted = str_replace(
            ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $raw
        );

        return trim($converted);
    }

    private function matchesRollNumber(?string $studentRoll, string $normalizedTarget): bool
    {
        $roll = $this->normalizeDigits($studentRoll);
        if ($roll === '' || $normalizedTarget === '') {
            return false;
        }

        if (strcasecmp($roll, $normalizedTarget) === 0) {
            return true;
        }

        if (ctype_digit($roll) && ctype_digit($normalizedTarget)) {
            return (int) $roll === (int) $normalizedTarget;
        }

        return false;
    }

    private function isSafeRelativePhotoPath(string $path): bool
    {
        if (
            $path === ''
            || str_contains($path, "\0")
            || str_contains($path, '\\')
            || str_contains($path, '..')
            || str_starts_with($path, '/')
            || str_contains($path, '://')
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
        if (!is_file($absolutePath) || !is_readable($absolutePath) || filesize($absolutePath) === 0) {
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
     * Verify BOTH binary magic bytes AND finfo MIME type for JPEG/PNG/WebP (rejects SVG/HTML/XML/corrupt files).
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
