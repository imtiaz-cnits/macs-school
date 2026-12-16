<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamRoutine;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Services\Results\AcademicProgressReportService;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AdmitCardController extends Controller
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
     * Render the Admit Card Generator filter form aligned with /results and /tabulation.
     */
    public function index()
    {
        $sessions = SessionYear::orderBy('session_name', 'desc')->get();
        $branches = Branch::orderBy('id', 'asc')->get();
        $classes = Classes::all();
        $exams = Exam::orderBy('id', 'desc')->get(['id', 'name', 'session_year_id', 'branch_id', 'start_date']);

        $examsMeta = $exams->map(static fn (Exam $e): array => [
            'id'              => (int) $e->id,
            'name'            => (string) $e->name,
            'session_year_id' => (int) ($e->session_year_id ?? 0),
            'branch_id'       => $e->branch_id ? (int) $e->branch_id : null,
            'start_date'      => $e->start_date ? (string) $e->start_date : null,
        ])->values()->all();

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

        $classShifts = Student::where('status', 'Active')
            ->whereNotNull('shift_id')
            ->select('class_id', 'shift_id')
            ->distinct()
            ->with('shift:id,shift_name,type')
            ->get()
            ->groupBy('class_id')
            ->map(static function ($items): array {
                return $items->pluck('shift')
                    ->filter(static fn ($sh): bool => $sh instanceof Shift && ($sh->type === null || $sh->type === 'student'))
                    ->unique('id')
                    ->sortBy('id')
                    ->values()
                    ->map(static function (Shift $sh): array {
                        $label = trim((string) str_ireplace([' student', ' staff'], '', (string) $sh->shift_name));

                        return [
                            'id'         => (int) $sh->id,
                            'shift_name' => $label !== '' ? $label : (string) $sh->shift_name,
                        ];
                    })
                    ->all();
            })
            ->all();

        $sessionIdsWithExams = $exams->pluck('session_year_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->all();
        $defaultSession = $sessions->first(static fn (SessionYear $s): bool => in_array((int) $s->id, $sessionIdsWithExams, true))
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

        return view('pages.admit_cards.index', compact(
            'sessions',
            'branches',
            'classes',
            'exams',
            'examsMeta',
            'classSections',
            'classShifts',
            'defaultSessionId',
            'defaultBranchId'
        ));
    }

    /**
     * Generate Bulk Class or Single Student Admit Card PDF (A4 Portrait, 3 cards/page).
     */
    public function generate(Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $validated = $request->validate([
            'session_year_id'  => ['required', 'integer', 'exists:session_years,id'],
            'branch_id'        => ['required', 'integer', 'exists:branches,id'],
            'exam_id'          => ['required', 'integer', 'exists:exams,id'],
            'class_id'         => ['nullable', 'integer', 'exists:classes,id'],
            'section_id'       => ['nullable'],
            'shift_id'         => ['nullable'],
            'student_identity' => ['nullable', 'string', 'max:64'],
        ]);

        $session = SessionYear::findOrFail((int) $validated['session_year_id']);
        $branch = Branch::findOrFail((int) $validated['branch_id']);
        $exam = Exam::findOrFail((int) $validated['exam_id']);

        if ($exam->session_year_id !== null && (int) $exam->session_year_id !== (int) $session->id) {
            throw ValidationException::withMessages([
                'exam_id' => 'The selected exam does not belong to the chosen academic session.',
            ]);
        }

        $selectedSection = $this->resolveOptionalSection($request->input('section_id'));
        $selectedShift = $this->resolveOptionalShift($request->input('shift_id'));
        $normalizedIdentity = $this->normalizeIdentityInput($validated['student_identity'] ?? null);
        $isSingleMode = $normalizedIdentity !== '';

        if (!$isSingleMode && empty($validated['class_id'])) {
            throw ValidationException::withMessages([
                'class_id' => 'Please select a Class for bulk admit card generation, or enter a Student ID / Roll number.',
            ]);
        }

        $baseQuery = Student::with(['schoolClass', 'branch', 'section', 'shift'])
            ->where('status', 'Active')
            ->where('session_year_id', $session->id)
            ->where('branch_id', $branch->id);

        if ($isSingleMode) {
            if (empty($validated['class_id'])) {
                $student = (clone $baseQuery)
                    ->whereRaw('UPPER(TRIM(student_identity)) = ?', [strtoupper($normalizedIdentity)])
                    ->first();

                if (!$student) {
                    $message = ctype_digit($normalizedIdentity) && strlen($normalizedIdentity) <= 4
                        ? 'No active student found with that Student ID. To search by Roll Number, please also select the Class.'
                        : 'No active student found matching Student ID "' . $normalizedIdentity . '" for the selected session and branch.';

                    return back()->withErrors(['error' => $message])->withInput();
                }

                $schoolClass = $student->schoolClass ?? Classes::withoutGlobalScope('custom_order')->findOrFail((int) $student->class_id);
                $students = collect([$student]);
            } else {
                $schoolClass = Classes::withoutGlobalScope('custom_order')->findOrFail((int) $validated['class_id']);

                $classQuery = (clone $baseQuery)
                    ->where('class_id', $schoolClass->id)
                    ->when($selectedSection, static fn ($q) => $q->where('section_id', $selectedSection->id))
                    ->when($selectedShift, static fn ($q) => $q->where('shift_id', $selectedShift->id));

                // 1) Prefer exact Student ID match inside the selected class scope
                $student = (clone $classQuery)
                    ->whereRaw('UPPER(TRIM(student_identity)) = ?', [strtoupper($normalizedIdentity)])
                    ->first();

                if ($student) {
                    $students = collect([$student]);
                } else {
                    // 2) Fallback to Roll Number match inside the selected class scope
                    $candidates = $classQuery->get()->filter(static function (Student $candidate) use ($normalizedIdentity): bool {
                        $roll = trim((string) ($candidate->roll_number ?? ''));
                        if ($roll === '') {
                            return false;
                        }
                        if (strcasecmp($roll, $normalizedIdentity) === 0) {
                            return true;
                        }
                        if (ctype_digit($normalizedIdentity) && ctype_digit($roll)) {
                            return (int) $roll === (int) $normalizedIdentity;
                        }

                        return false;
                    })->values();

                    if ($candidates->count() > 1) {
                        return back()->withErrors([
                            'error' => 'Multiple students share Roll Number "' . $normalizedIdentity . '" across sections in Class ' . $schoolClass->class_name . '. Please select a specific Section or enter the full Student ID.',
                        ])->withInput();
                    }

                    if ($candidates->isEmpty()) {
                        return back()->withErrors([
                            'error' => 'No active student found for "' . $normalizedIdentity . '" in Class ' . $schoolClass->class_name . ' with the selected criteria.',
                        ])->withInput();
                    }

                    $students = collect([$candidates->first()]);
                }
            }
        } else {
            $schoolClass = Classes::withoutGlobalScope('custom_order')->findOrFail((int) $validated['class_id']);

            $students = $baseQuery
                ->where('class_id', $schoolClass->id)
                ->when($selectedSection, static fn ($q) => $q->where('section_id', $selectedSection->id))
                ->when($selectedShift, static fn ($q) => $q->where('shift_id', $selectedShift->id))
                ->get()
                ->sort(static function (Student $a, Student $b): int {
                    $cmp = strnatcmp(trim((string) ($a->roll_number ?? '')), trim((string) ($b->roll_number ?? '')));

                    return $cmp !== 0 ? $cmp : ($a->id <=> $b->id);
                })
                ->values();

            if ($students->isEmpty()) {
                return back()->withErrors(['error' => 'No active students found for the selected criteria!'])->withInput();
            }
        }

        $routines = ExamRoutine::with('subject')
            ->where('session_year_id', $session->id)
            ->where('exam_id', $exam->id)
            ->where('class_id', $schoolClass->id)
            ->orderBy('exam_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        [$uniformExamTime, $routineTimeOverrides] = $this->resolveRoutineTimeSummary($routines);

        $studentPhotos = [];
        foreach ($students as $student) {
            $studentPhotos[$student->id] = $this->resolveAdmitCardPhotoPath($student);
        }

        $data = array_merge([
            'exam'                 => $exam,
            'schoolClass'          => $schoolClass,
            'branch'               => $branch,
            'session'              => $session,
            'routines'             => $routines,
            'students'             => $students,
            'studentPhotos'        => $studentPhotos,
            'uniformExamTime'      => $uniformExamTime,
            'routineTimeOverrides' => $routineTimeOverrides,
            'logoSrc'              => $this->resolveLogoPath(),
            'signatureSrc'         => $this->resolveSignaturePath(),
        ], AcademicProgressReportService::getFontPaths());

        $pdf = PDF::loadView('pages.admit_cards.admit_card_pdf', $data)->setPaper('a4', 'portrait');

        $slug = static fn (string $value): string => trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $value), '_') ?: 'Report';

        if ($isSingleMode) {
            $singleStudent = $students->first();
            $idPart = (string) ($singleStudent->student_identity ?: $singleStudent->roll_number ?: $singleStudent->id);
            $filename = 'Admit_Card_' . $slug($idPart) . '_' . $slug((string) $exam->name) . '.pdf';
        } else {
            $sectionPart = $selectedSection ? '_' . $slug((string) $selectedSection->section_name) : '';
            $filename = 'Admit_Cards_' . $slug((string) $schoolClass->class_name) . $sectionPart . '_' . $slug((string) $exam->name) . '.pdf';
        }

        return $pdf->stream($filename);
    }

    /**
     * Safely resolve a student's local photo path for DomPDF rendering:
     * 1) Treat generic default placeholders (including stale `img/boy.png` on female rows) via gender fallback
     * 2) Validate uploaded `student_photos/...` on `public` disk (and safe `public/` assets) with traversal + MIME + magic-byte checks
     * 3) Fallback to lightweight gender-matched thumbnails (`public/img/girl_thumb.png` or `public/img/boy_thumb.png`)
     */
    public function resolveAdmitCardPhotoPath(Student $student): string
    {
        $rawPhoto = trim((string) ($student->getRawOriginal('photo') ?? ''));
        $normalized = ltrim(str_replace('\\', '/', $rawPhoto), '/');

        $isPlaceholder = $normalized === '' || in_array(strtolower($normalized), self::PLACEHOLDER_PHOTO_PATHS, true);

        if (!$isPlaceholder && $this->isSafeRelativePhotoPath($normalized)) {
            $disk = Storage::disk('public');
            if ($disk->exists($normalized)) {
                $absolute = $disk->path($normalized);
                if ($this->isValidatedLocalImageInsideRoot($absolute, base_path())) {
                    return str_replace('\\', '/', $absolute);
                }
            }

            $publicCandidate = public_path($normalized);
            if ($this->isValidatedLocalImageInsideRoot($publicCandidate, public_path())) {
                return str_replace('\\', '/', $publicCandidate);
            }
        }

        $isFemale = strtolower(trim((string) ($student->gender ?? ''))) === 'female';
        $fallbacks = $isFemale
            ? ['img/girl_thumb.png', 'img/girl.png', 'img/boy_thumb.png', 'img/boy.png']
            : ['img/boy_thumb.png', 'img/boy.png'];

        foreach ($fallbacks as $fallback) {
            $candidate = public_path($fallback);
            if (is_file($candidate) && is_readable($candidate)) {
                return str_replace('\\', '/', $candidate);
            }
        }

        return '';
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

    private function resolveOptionalShift(mixed $rawShift): ?Shift
    {
        if ($rawShift === null) {
            return null;
        }
        $trimmed = trim((string) $rawShift);
        if ($trimmed === '' || strtolower($trimmed) === 'all') {
            return null;
        }
        if (!ctype_digit($trimmed)) {
            throw ValidationException::withMessages(['shift_id' => 'The selected shift is invalid.']);
        }
        $shift = Shift::find((int) $trimmed);
        if (!$shift) {
            throw ValidationException::withMessages(['shift_id' => 'The selected shift does not exist.']);
        }

        return $shift;
    }

    private function normalizeIdentityInput(?string $raw): string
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

    /**
     * Compute the dominant exam time window across routine rows plus per-row overrides
     * for any subject whose time differs from the uniform class exam window.
     *
     * @param  \Illuminate\Support\Collection<int, ExamRoutine>  $routines
     * @return array{0: ?string, 1: array<int, string>}
     */
    private function resolveRoutineTimeSummary($routines): array
    {
        $rowLabels = [];
        $counts = [];

        foreach ($routines as $routine) {
            $label = $this->formatExamTimeRange($routine->start_time ?? null, $routine->end_time ?? null);
            if ($label === null) {
                continue;
            }
            $rowLabels[$routine->id] = $label;
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        if (empty($counts)) {
            return [null, []];
        }

        arsort($counts);
        $dominantTime = (string) array_key_first($counts);

        $overrides = [];
        foreach ($rowLabels as $routineId => $label) {
            if ($label !== $dominantTime) {
                $overrides[$routineId] = $label;
            }
        }

        return [$dominantTime, $overrides];
    }

    private function formatExamTimeRange(?string $startTime, ?string $endTime): ?string
    {
        $start = trim((string) ($startTime ?? ''));
        $end = trim((string) ($endTime ?? ''));

        if ($start === '' && $end === '') {
            return null;
        }

        try {
            $formattedStart = $start !== '' ? Carbon::parse($start)->format('h:i A') : '';
            $formattedEnd = $end !== '' ? Carbon::parse($end)->format('h:i A') : '';
        } catch (\Throwable) {
            return null;
        }

        if ($formattedStart !== '' && $formattedEnd !== '') {
            return $formattedStart . ' - ' . $formattedEnd;
        }

        return $formattedStart !== '' ? $formattedStart : $formattedEnd;
    }

    private function resolveLogoPath(): string
    {
        foreach (['img/macs_logo.jpeg', 'img/logo.png'] as $rel) {
            $path = public_path($rel);
            if (is_file($path) && is_readable($path)) {
                return str_replace('\\', '/', $path);
            }
        }

        return '';
    }

    private function resolveSignaturePath(): string
    {
        $path = public_path('img/signature.png');
        if (is_file($path) && is_readable($path)) {
            return str_replace('\\', '/', $path);
        }

        return '';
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
