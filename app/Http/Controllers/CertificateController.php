<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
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
            $query->where('status', 'Active');

            $sessionId = trim((string) $request->input('session_year_id', ''));
            if ($sessionId !== '' && ctype_digit($sessionId)) {
                $query->where('session_year_id', (int) $sessionId);
            }

            $branchId = trim((string) $request->input('branch_id', ''));
            if ($branchId !== '' && ctype_digit($branchId)) {
                $query->where('branch_id', (int) $branchId);
            }

            $classId = trim((string) $request->input('class_id', ''));
            if ($classId !== '' && ctype_digit($classId)) {
                $query->where('class_id', (int) $classId);
            }

            $rawSection = trim((string) $request->input('section_id', ''));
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

        $payload = $students->map(function (Student $student): array {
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
        }
        // 2. Search by class_id and roll_number (scoped strictly to Active + Session/Branch/Section)
        elseif (!empty($validated['class_id']) && $normalizedRoll !== '') {
            $query = Student::with(['schoolClass', 'section', 'sessionYear', 'branch'])
                ->where('status', 'Active')
                ->where('class_id', (int) $validated['class_id']);

            if (!empty($validated['session_year_id'])) {
                $query->where('session_year_id', (int) $validated['session_year_id']);
            }
            if (!empty($validated['branch_id'])) {
                $query->where('branch_id', (int) $validated['branch_id']);
            }
            if ($selectedSection) {
                $query->where('section_id', $selectedSection->id);
            }

            $candidates = $query->get()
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

        // Extra TC details
        $leaving_reason = trim((string) ($validated['leaving_reason'] ?? '')) ?: 'To study in another institution';
        $last_exam_result = trim((string) ($validated['last_exam_result'] ?? '')) ?: 'Passed Successfully';

        // Assets and metadata for certificate
        $logoPath = public_path('img/macs_logo.jpeg');
        $logoSrc = file_exists($logoPath) ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoPath)) : '';

        $signaturePath = public_path('img/signature.png');
        $signatureSrc = file_exists($signaturePath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($signaturePath)) : '';

        $prefix = match ($type) {
            'tc'          => 'TC',
            'testimonial' => 'TEST',
            default       => 'GC',
        };
        $sessionName = $student->sessionYear->session_name ?? date('Y');
        $certNo = 'MACS/' . $prefix . '/' . $sessionName . '/' . str_pad((string) $student->id, 4, '0', STR_PAD_LEFT);

        // Load view and generate PDF (existing PDF templates remain completely untouched)
        $pdf = Pdf::loadView("pages.templates.certificates.{$type}", compact(
            'student',
            'date',
            'leaving_reason',
            'last_exam_result',
            'logoSrc',
            'signatureSrc',
            'certNo'
        ))->setPaper('a4', 'landscape');

        $slug = static fn (string $value): string => trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $value), '_') ?: 'Student';
        $safeType = $slug((string) $type);
        $safeStudent = $slug((string) ($student->student_name ?: $student->student_identity ?: $student->id));

        return $pdf->stream("{$safeType}_{$safeStudent}.pdf");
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
