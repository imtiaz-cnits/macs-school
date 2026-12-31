<?php

namespace App\Http\Controllers;

use App\Models\AdmissionInvoiceHeadAllocation;
use App\Models\AdmissionPaymentHeadAllocation;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\SessionYear;
use App\Models\Student;
use App\Services\AdmissionInvoiceService;
use App\Services\FeeGenerationService;
use App\Services\FinancialTransactionRunner;
use App\Services\StudentIdGeneratorService;
use App\Services\StudentPhotoOptimizationService;
use App\Services\Students\StudentCohortResolver;
use App\Services\Students\StudentPromotionService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\StudentAcademicHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;
use Throwable;

class StudentController extends Controller
{
    public const IDENTITY_LOCK_NAME = 'macs_school_student_identity_lock';
    public const IDENTITY_LOCK_TIMEOUT = 15;

    /**
     * Allows SQLite integration tests to exercise the exact MySQL GET_LOCK/RELEASE_LOCK flow.
     */
    public static bool $enableTestAdvisoryIdentityLock = false;
    /**
     * Strict server-side allowlist for configurable student export columns.
     */
    public const EXPORT_COLUMNS = [
        // 1. Core Defaults
        'student_name' => [
            'label' => 'Student Name',
            'group' => 'Basic Information',
        ],
        'student_id' => [
            'label' => 'Student ID',
            'group' => 'Basic Information',
        ],
        'mobile' => [
            'label' => 'Mobile Number',
            'group' => 'Parents & Guardian',
        ],
        'class' => [
            'label' => 'Class',
            'group' => 'Academic Information',
        ],
        'roll' => [
            'label' => 'Roll',
            'group' => 'Academic Information',
        ],
        'section' => [
            'label' => 'Section',
            'group' => 'Academic Information',
        ],

        // 2. Additional Basic Information
        'name_in_bangla' => [
            'label' => 'Name (Bengali)',
            'group' => 'Basic Information',
        ],
        'gender' => [
            'label' => 'Gender',
            'group' => 'Basic Information',
        ],
        'dob' => [
            'label' => 'Date of Birth',
            'group' => 'Basic Information',
        ],
        'blood_group' => [
            'label' => 'Blood Group',
            'group' => 'Basic Information',
        ],
        'religion' => [
            'label' => 'Religion',
            'group' => 'Basic Information',
        ],
        'birth_certificate' => [
            'label' => 'Birth Certificate No',
            'group' => 'Basic Information',
        ],
        'email' => [
            'label' => 'Email',
            'group' => 'Basic Information',
        ],

        // 3. Additional Academic Information
        'admission_number' => [
            'label' => 'Admission No',
            'group' => 'Academic Information',
        ],
        'admission_date' => [
            'label' => 'Admission Date',
            'group' => 'Academic Information',
        ],
        'branch' => [
            'label' => 'Branch',
            'group' => 'Academic Information',
        ],
        'session' => [
            'label' => 'Session',
            'group' => 'Academic Information',
        ],
        'shift' => [
            'label' => 'Shift',
            'group' => 'Academic Information',
        ],
        'card_number' => [
            'label' => 'RFID Card No',
            'group' => 'Academic Information',
        ],
        'status' => [
            'label' => 'Status',
            'group' => 'Academic Information',
        ],
        'sms_status' => [
            'label' => 'SMS Status',
            'group' => 'Academic Information',
        ],
        'device_id' => [
            'label' => 'Device ID',
            'group' => 'Academic Information',
        ],

        // 4. Parents & Guardian Information
        'father_name' => [
            'label' => 'Father Name',
            'group' => 'Parents & Guardian',
        ],
        'father_name_bn' => [
            'label' => 'Father Name (Bengali)',
            'group' => 'Parents & Guardian',
        ],
        'father_mobile' => [
            'label' => 'Father Mobile',
            'group' => 'Parents & Guardian',
        ],
        'father_nid' => [
            'label' => 'Father NID',
            'group' => 'Parents & Guardian',
        ],
        'father_occupation' => [
            'label' => 'Father Occupation',
            'group' => 'Parents & Guardian',
        ],
        'mother_name' => [
            'label' => 'Mother Name',
            'group' => 'Parents & Guardian',
        ],
        'mother_name_bn' => [
            'label' => 'Mother Name (Bengali)',
            'group' => 'Parents & Guardian',
        ],
        'mother_mobile' => [
            'label' => 'Mother Mobile',
            'group' => 'Parents & Guardian',
        ],
        'mother_nid' => [
            'label' => 'Mother NID',
            'group' => 'Parents & Guardian',
        ],
        'mother_occupation' => [
            'label' => 'Mother Occupation',
            'group' => 'Parents & Guardian',
        ],
        'guardian_name' => [
            'label' => 'Guardian Name',
            'group' => 'Parents & Guardian',
        ],
        'guardian_mobile' => [
            'label' => 'Guardian Mobile',
            'group' => 'Parents & Guardian',
        ],
        'guardian_occupation' => [
            'label' => 'Guardian Occupation',
            'group' => 'Parents & Guardian',
        ],

        // 5. Address Details
        'present_village' => [
            'label' => 'Present Village/Area',
            'group' => 'Address Details',
        ],
        'present_post_office' => [
            'label' => 'Present Post Office',
            'group' => 'Address Details',
        ],
        'present_post_code' => [
            'label' => 'Present Post Code',
            'group' => 'Address Details',
        ],
        'present_district' => [
            'label' => 'Present District',
            'group' => 'Address Details',
        ],
        'present_division' => [
            'label' => 'Present Division',
            'group' => 'Address Details',
        ],
        'permanent_village' => [
            'label' => 'Permanent Village/Area',
            'group' => 'Address Details',
        ],
        'permanent_post_office' => [
            'label' => 'Permanent Post Office',
            'group' => 'Address Details',
        ],
        'permanent_post_code' => [
            'label' => 'Permanent Post Code',
            'group' => 'Address Details',
        ],
        'permanent_district' => [
            'label' => 'Permanent District',
            'group' => 'Address Details',
        ],
        'permanent_division' => [
            'label' => 'Permanent Division',
            'group' => 'Address Details',
        ],
    ];

    /**
     * Default selected columns for export.
     */
    public const DEFAULT_EXPORT_COLUMNS = [
        'student_name',
        'student_id',
        'mobile',
        'class',
        'roll',
        'section',
    ];

    /**
     * Build the filtered Student query based on request parameters
     */
    public function buildFilteredStudentQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $query = Student::with(['branch', 'schoolClass', 'section', 'shift', 'sessionYear']);

        // 🔍 ১. টেক্সট সার্চ লজিক
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('student_name', 'LIKE', "%{$search}%")
                  ->orWhere('student_identity', 'LIKE', "%{$search}%")
                  ->orWhere('roll_number', 'LIKE', "%{$search}%")
                  ->orWhere('father_mobile', 'LIKE', "%{$search}%")
                  ->orWhere('guardian_mobile', 'LIKE', "%{$search}%")
                  ->orWhere('id', 'LIKE', "%{$search}%");
                if (is_numeric($search)) {
                    $q->orWhere('id', $search);
                }
            });
        }

        // 🔍 ২. ড্রপডাউন ফিল্টার (সবগুলো AND কন্ডিশন হিসেবে কাজ করবে)
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }
        if ($request->filled('class_id')) {
            $query->where('class_id', $request->class_id);
        }
        if ($request->filled('section_id')) {
            $query->where('section_id', $request->section_id);
        }
        if ($request->filled('session_year_id')) {
            $query->where('session_year_id', $request->session_year_id);
        }
        if ($request->filled('shift_id')) {
            $query->where('shift_id', $request->shift_id);
        }
        
        // 🚨 ৩. জেন্ডার ফিল্টার 🚨
        if ($request->filled('gender')) {
            $query->where('gender', $request->gender);
        }

        // 🔍 ৪. স্ট্যাটাস ফিল্টার (Active / Inactive)
        if ($request->filled('status') && $request->status !== 'All') {
            $query->where('status', $request->status);
        }

        // 🔍 ৫. RFID Card Status ফিল্টার (synced vs not_synced)
        if ($request->filled('rfid_status')) {
            if ($request->rfid_status === 'synced') {
                $query->whereNotNull('card_number')
                      ->where('card_number', '!=', '')
                      ->where('card_number', '!=', '0')
                      ->where('card_number', '!=', 'N/A');
            } elseif ($request->rfid_status === 'not_synced') {
                $query->where(function ($q) {
                    $q->whereNull('card_number')
                      ->orWhere('card_number', '')
                      ->orWhere('card_number', '0')
                      ->orWhere('card_number', 'N/A');
                });
            }
        }

        // 🔍 ৬. এরিয়া / ঠিকানা ফিল্টার
        if ($request->filled('area')) {
            $area = $request->area;
            $query->where(function ($q) use ($area) {
                $q->where('present_village', 'LIKE', "%{$area}%")
                  ->orWhere('permanent_village', 'LIKE', "%{$area}%")
                  ->orWhere('present_post_office', 'LIKE', "%{$area}%");
            });
        }

        return $query;
    }

    /**
     * Resolve, filter, and naturally sort students for a specific session (live + historical promoted/graduated).
     * Shared Single Source of Truth for index(), exportExcel(), and exportPDF().
     */
    private function resolveCohortStudentsForRequest(Request $request): \Illuminate\Support\Collection
    {
        $statusFilter = $request->filled('status') && $request->status !== 'All'
            ? (string) $request->status
            : null;

        $cohort = app(StudentCohortResolver::class)->forCohort(
            (int) $request->session_year_id,
            $request->filled('branch_id') ? (int) $request->branch_id : null,
            $request->filled('class_id') ? (int) $request->class_id : null,
            $request->filled('section_id') ? (int) $request->section_id : null,
            $request->filled('shift_id') ? (int) $request->shift_id : null,
            $statusFilter !== 'Active',
            ['branch', 'schoolClass', 'section', 'shift', 'sessionYear']
        );

        // Apply remaining filters strictly against the resolved cohort snapshot
        if ($request->filled('search')) {
            $needle = mb_strtolower(trim((string) $request->search), 'UTF-8');
            $cohort = $cohort->filter(static function (Student $s) use ($needle): bool {
                foreach (['student_name', 'student_identity', 'roll_number', 'father_mobile', 'guardian_mobile', 'id'] as $field) {
                    if (str_contains(mb_strtolower((string) ($s->{$field} ?? ''), 'UTF-8'), $needle)) {
                        return true;
                    }
                }

                return false;
            });
        }

        if ($request->filled('gender')) {
            $gender = (string) $request->gender;
            $cohort = $cohort->filter(static fn (Student $s): bool => (string) $s->gender === $gender);
        }

        if ($statusFilter !== null) {
            $cohort = $cohort->filter(static function (Student $s) use ($statusFilter): bool {
                if ($statusFilter === 'Active') {
                    return (string) $s->status === 'Active' || (bool) $s->getAttribute('is_historical');
                }
                if ($statusFilter === 'Inactive') {
                    return !(bool) $s->getAttribute('is_historical') && (string) $s->status === 'Inactive';
                }

                return (string) $s->status === $statusFilter;
            });
        }

        if ($request->filled('rfid_status')) {
            if ($request->rfid_status === 'synced') {
                $cohort = $cohort->filter(static function (Student $s): bool {
                    $card = trim((string) ($s->card_number ?? ''));

                    return $card !== '' && $card !== '0' && $card !== 'N/A';
                });
            } elseif ($request->rfid_status === 'not_synced') {
                $cohort = $cohort->filter(static function (Student $s): bool {
                    $card = trim((string) ($s->card_number ?? ''));

                    return $card === '' || $card === '0' || $card === 'N/A';
                });
            }
        }

        if ($request->filled('area')) {
            $area = mb_strtolower(trim((string) $request->area), 'UTF-8');
            $cohort = $cohort->filter(static function (Student $s) use ($area): bool {
                foreach (['present_village', 'permanent_village', 'present_post_office'] as $col) {
                    if (str_contains(mb_strtolower((string) ($s->{$col} ?? ''), 'UTF-8'), $area)) {
                        return true;
                    }
                }

                return false;
            });
        }

        return $cohort->values();
    }

    /**
     * Format historical promotion status using DomPDF/CSV-safe pure ASCII text (no Unicode arrows or dots).
     */
    public static function formatHistoricalStatusAscii(Student $student): string
    {
        $histStatus = (string) ($student->getAttribute('historical_status') ?: 'Promoted');
        if ($histStatus === 'Graduated') {
            return 'Graduated';
        }

        $currClass = trim((string) ($student->getAttribute('current_class_name') ?? ''));
        $currSession = trim((string) ($student->getAttribute('current_session_name') ?? ''));
        if ($currClass !== '' && $currSession !== '') {
            return "Promoted: {$currClass} ({$currSession})";
        }
        if ($currClass !== '') {
            return "Promoted: {$currClass}";
        }

        $rawLabel = trim((string) ($student->getAttribute('promoted_to_label') ?? ''));
        if ($rawLabel !== '') {
            $safeLabel = trim(str_replace([' · ', '·', '→'], [', ', ' ', 'to'], $rawLabel));

            return $safeLabel !== '' ? "Promoted: {$safeLabel}" : 'Promoted';
        }

        return 'Promoted';
    }

    /**
     * স্টুডেন্ট লিস্ট এবং সার্চ ফিল্টার
     */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            if ($request->filled('session_year_id')) {
                $sorted = $this->resolveCohortStudentsForRequest($request);
                $perPage = 15;
                $page = max(1, (int) $request->input('page', 1));
                $students = new \Illuminate\Pagination\LengthAwarePaginator(
                    $sorted->forPage($page, $perPage)->values(),
                    $sorted->count(),
                    $perPage,
                    $page,
                    ['path' => $request->url(), 'query' => $request->query()]
                );

                return response()->json(['status' => 'success', 'studentData' => $students], 200);
            }

            $query = $this->buildFilteredStudentQuery($request)->orderByRaw('CAST(roll_number AS UNSIGNED) ASC');

            // পেজিনেশন
            $students = $query->paginate(15);
            
            return response()->json(['status' => 'success', 'studentData' => $students], 200);
            
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
    /**
     * নতুন স্টুডেন্ট ভর্তি (Admission)
     */
    public function store(Request $request): JsonResponse
    {
        // আপনার ডাটাবেস কলাম অনুযায়ী ভ্যালিডেশন আপডেট করা হয়েছে
        $request->validate([
            'student_name'          => 'required|string|max:255',
            'roll_number'           => 'required|string|max:50',
            'branch_id'             => 'required|exists:branches,id',
            'class_id'              => 'required|exists:classes,id',
            'section_id'            => 'required|exists:sections,id',
            'session_year_id'       => 'required|exists:session_years,id',
            'father_mobile'         => 'required|string|max:20',
            'mother_mobile'         => 'required|string|max:20',
            'guardian_mobile'       => 'required|string|max:20',
            'dob'                   => 'required|date',
            'gender'                => 'required|string',
            
            // নতুন অ্যাড্রেস ফিল্ডগুলো (আপনার টেবিল অনুযায়ী)
            'present_village'       => 'required|string|max:255',
            'present_post_office'   => 'required|string|max:255',
            'present_district'      => 'required|string|max:255',
            'present_division'      => 'required|string|max:255',
            'present_post_code'     => 'nullable|string|max:255',
            
            'permanent_village'     => 'required|string|max:255',
            'permanent_post_office' => 'required|string|max:255',
            'permanent_district'    => 'required|string|max:255',
            'permanent_division'    => 'required|string|max:255',
            'permanent_post_code'   => 'nullable|string|max:255',
            
            'photo'                 => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120', 
            'document_file'         => 'nullable|mimes:pdf,jpeg,png,jpg|max:2048',   
            'card_number'           => 'nullable|string|unique:students,card_number',
            'father_name_bn'        => 'nullable|string|max:255',
            'mother_name_bn'        => 'nullable|string|max:255',
            'student_identity'      => 'nullable|string|max:255|unique:students,student_identity',
            'admission_discount_type'  => 'nullable|string|in:none,fixed,percentage',
            'admission_discount_value' => 'nullable|string|max:20',
            'idempotency_key'          => 'nullable|string|max:100',
            'confirm_duplicate'        => 'nullable|boolean',
        ]);

        // Pre-transaction & pre-upload Policy 1 check: Editor cannot supply Admission Discounts (403 / 422).
        try {
            AdmissionInvoiceService::assertDiscountPermission(
                $request->user() ?? Auth::user(),
                $request->input('admission_discount_type'),
                $request->input('admission_discount_value')
            );
        } catch (AuthorizationException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
                'errors'  => $e->errors(),
            ], 422);
        }

        $actorUserId = (int) (Auth::id() ?? 1);
        $rawIdempotencyKey = $request->filled('idempotency_key')
            ? trim((string) $request->input('idempotency_key'))
            : '';
        $idempotencyScopedKey = $rawIdempotencyKey !== ''
            ? $this->computeAdmissionIdempotencyScopedKey($actorUserId, $rawIdempotencyKey)
            : null;
        $inFlightLock = null;
        $inFlightAcquired = false;

        if ($idempotencyScopedKey !== null) {
            $inFlightLock = Cache::lock('student_admission_inflight:' . $idempotencyScopedKey, 30);
            try {
                $inFlightAcquired = (bool) $inFlightLock->get();
            } catch (Throwable) {
                // If cache lock store is unavailable, advisory DB lock still serializes mutations below.
                $inFlightAcquired = false;
                $inFlightLock = null;
            }

            if ($inFlightLock !== null && !$inFlightAcquired) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'This admission submission is already being processed. Please wait a moment.',
                ], 409);
            }
        }

        $uploadedFilesToCleanup = [];
        $hasIdentityLock = false;

        try {
            // Short-circuit committed idempotency replays BEFORE uploading files or running guards.
            if ($rawIdempotencyKey !== '') {
                $existingReplay = $this->findCommittedAdmissionIdempotencyPayload($actorUserId, $rawIdempotencyKey);
                if ($existingReplay !== null) {
                    return response()->json([
                        'status'            => 'success',
                        'identity'          => $existingReplay['identity'],
                        'student_id'        => $existingReplay['student_id'] ?? null,
                        'admission_invoice' => $existingReplay['admission_invoice'] ?? null,
                        'idempotent_replay' => true,
                        'message'           => 'Student admission was already processed.',
                    ], 200);
                }
            }

            // Handle media uploads outside the deadlock retry loop so retries stay pure & idempotent.
            $photoOptimizer = app(StudentPhotoOptimizationService::class);
            $photoPath = null;
            if ($request->hasFile('photo')) {
                $photoPath = $photoOptimizer->storeOptimizedUploadedPhoto($request->file('photo'), 'student_photos');
                $uploadedFilesToCleanup[] = $photoPath;
            } else {
                if ($request->gender === 'Male') {
                    $photoPath = 'img/boy.png';
                } elseif ($request->gender === 'Female') {
                    $photoPath = 'img/girl.png';
                } else {
                    $photoPath = 'img/default-student.png';
                }
            }

            $documentPath = null;
            if ($request->hasFile('document_file')) {
                $documentPath = $request->file('document_file')->store('student_documents', 'public');
                $uploadedFilesToCleanup[] = $documentPath;
            }

            $isManualIdentity = $this->hasExplicitManualIdentity($request);
            $shouldUseIdentityLock = !$isManualIdentity && $this->shouldAcquireIdentityAdvisoryLock();
            $targetStatus = (string) ($request->status ?? 'Active');
            $confirmDuplicate = $request->boolean('confirm_duplicate');

            try {
                if ($shouldUseIdentityLock) {
                    $hasIdentityLock = $this->acquireStudentIdentityLock();
                    if (!$hasIdentityLock) {
                        $this->cleanupUploadedFiles($uploadedFilesToCleanup);
                        return response()->json([
                            'status'  => 'error',
                            'message' => 'Could not acquire student identity allocation lock. Please try again.',
                        ], 503);
                    }
                }

                // Re-check idempotency replay inside advisory lock in case a sibling request committed while waiting.
                if ($rawIdempotencyKey !== '') {
                    $existingReplay = $this->findCommittedAdmissionIdempotencyPayload($actorUserId, $rawIdempotencyKey);
                    if ($existingReplay !== null) {
                        $this->cleanupUploadedFiles($uploadedFilesToCleanup);
                        return response()->json([
                            'status'            => 'success',
                            'identity'          => $existingReplay['identity'],
                            'student_id'        => $existingReplay['student_id'] ?? null,
                            'admission_invoice' => $existingReplay['admission_invoice'] ?? null,
                            'idempotent_replay' => true,
                            'message'           => 'Student admission was already processed.',
                        ], 200);
                    }
                }

                // D1: Hard block duplicate Active roll inside (branch, session, class, section).
                if ($targetStatus === 'Active' && trim((string) $request->roll_number) !== '') {
                    $rollCollision = $this->findActiveRollCollision(
                        (int) $request->branch_id,
                        (int) $request->session_year_id,
                        (int) $request->class_id,
                        (int) $request->section_id,
                        (string) $request->roll_number
                    );
                    if ($rollCollision !== null) {
                        $rollLabel = trim((string) $request->roll_number);
                        throw ValidationException::withMessages([
                            'roll_number' => [
                                "Roll {$rollLabel} is already assigned to an active student ({$rollCollision->student_identity}) in this branch, session, class, and section.",
                            ],
                        ]);
                    }
                }

                // D2: Warn & require explicit override on matching Active (branch, session, class, normalized name, normalized mobile).
                if ($targetStatus === 'Active' && !$confirmDuplicate) {
                    $duplicates = $this->findActiveDuplicateStudents(
                        (int) $request->branch_id,
                        (int) $request->session_year_id,
                        (int) $request->class_id,
                        (string) $request->student_name,
                        (string) $request->guardian_mobile
                    );
                    if (!empty($duplicates)) {
                        $this->cleanupUploadedFiles($uploadedFilesToCleanup);
                        return response()->json([
                            'status'            => 'error',
                            'success'           => false,
                            'duplicate_warning' => true,
                            'message'           => 'An active student with the same name and guardian mobile already exists in this branch, session, and class. Confirm below if this is a different student (e.g., twin).',
                            'duplicates'        => $duplicates,
                        ], 422);
                    }
                }

                $maxIdentityAttempts = $isManualIdentity ? 1 : 5;
                $collisionOffset = 0;
                $txResult = null;

                for ($identityAttempt = 1; $identityAttempt <= $maxIdentityAttempts; $identityAttempt++) {
                    try {
                        /** @var array{0: Student, 1: string, 2: array<string, mixed>} $txResult */
                        $txResult = app(FinancialTransactionRunner::class)->runWithDeadlockRetry(
                            function () use ($request, $photoPath, $documentPath, $isManualIdentity, $collisionOffset, $actorUserId, $rawIdempotencyKey): array {
                                $studentIdentity = $this->resolveStudentIdentityForStore(
                                    $request,
                                    $isManualIdentity,
                                    $collisionOffset
                                );

                                $student = Student::create([
                                    'student_identity'      => $studentIdentity,
                                    'card_number'           => $request->card_number,
                                    'roll_number'           => $request->roll_number,
                                    'student_name'          => $request->student_name,
                                    'name_in_bangla'        => $request->name_in_bangla,
                                    'birth_certificate'     => $request->birth_certificate,
                                    'blood_group'           => $request->blood_group,
                                    'religion'              => $request->religion,
                                    'dob'                   => $request->dob,
                                    'gender'                => $request->gender,
                                    'email'                 => $request->email,

                                    'father_name'           => $request->father_name,
                                    'father_name_bn'        => $request->father_name_bn,
                                    'father_nid'            => $request->father_nid,
                                    'father_mobile'         => $request->father_mobile,
                                    'father_occupation'     => $request->father_occupation,

                                    'mother_name'           => $request->mother_name,
                                    'mother_name_bn'        => $request->mother_name_bn,
                                    'mother_nid'            => $request->mother_nid,
                                    'mother_mobile'         => $request->mother_mobile,
                                    'mother_occupation'     => $request->mother_occupation,

                                    'guardian_name'         => $request->guardian_name,
                                    'guardian_mobile'       => $request->guardian_mobile,
                                    'guardian_occupation'   => $request->guardian_occupation,

                                    'present_village'       => $request->present_village,
                                    'present_post_office'   => $request->present_post_office,
                                    'present_district'      => $request->present_district,
                                    'present_division'      => $request->present_division,
                                    'present_post_code'     => $request->present_post_code,

                                    'permanent_village'     => $request->permanent_village,
                                    'permanent_post_office' => $request->permanent_post_office,
                                    'permanent_district'    => $request->permanent_district,
                                    'permanent_division'    => $request->permanent_division,
                                    'permanent_post_code'   => $request->permanent_post_code,

                                    'status'                => $request->status ?? 'Active',
                                    'sms_status'            => $request->sms_status ?? 'Active',
                                    'photo'                 => $photoPath,
                                    'document_file'         => $documentPath,
                                    'branch_id'             => $request->branch_id,
                                    'class_id'              => $request->class_id,
                                    'section_id'            => $request->section_id,
                                    'shift_id'              => $request->shift_id,
                                    'session_year_id'       => $request->session_year_id,
                                    'user_id'               => $actorUserId,
                                ]);

                                // Atomically create multi-head Admission Invoice (or legacy FeeSetup fallback) inside the same outer transaction.
                                $admFeeResult = app(AdmissionInvoiceService::class)->generateForStudentWithinTransaction(
                                    $student,
                                    [
                                        'discount_type' => $request->input('admission_discount_type', 'none'),
                                        'discount_value' => $request->input('admission_discount_value', '0.00'),
                                        'fallback_to_legacy' => true,
                                    ],
                                    $actorUserId
                                );

                                if (!$admFeeResult['success']) {
                                    throw new Exception("Student admission fee invoice generation failed: " . ($admFeeResult['message'] ?? 'Unknown error'));
                                }

                                // Commit idempotency mapping atomically with student + admission invoice creation only.
                                if ($rawIdempotencyKey !== '' && Schema::hasTable('fee_idempotency_keys')) {
                                    $this->recordCommittedAdmissionIdempotencyInDb($actorUserId, $rawIdempotencyKey, [
                                        'student_id'        => (int) $student->id,
                                        'identity'          => $studentIdentity,
                                        'admission_invoice' => $admFeeResult['invoice']?->invoice_no ?? null,
                                    ]);
                                }

                                return [$student, $studentIdentity, $admFeeResult];
                            }
                        );

                        break;
                    } catch (QueryException $qe) {
                        if ($this->isStudentIdentityUniqueConstraintViolation($qe)) {
                            if ($isManualIdentity) {
                                throw ValidationException::withMessages([
                                    'student_identity' => ['The student identity has already been taken.'],
                                ]);
                            }

                            if ($identityAttempt < $maxIdentityAttempts) {
                                $collisionOffset++;
                                continue;
                            }
                        }

                        throw $qe;
                    }
                }
            } finally {
                if ($hasIdentityLock) {
                    $this->releaseStudentIdentityLock();
                }
            }

            [$admittedStudent, $studentIdentity, $admFeeResult] = $txResult;

            // Cache fallback when fee_idempotency_keys table is unavailable.
            if ($rawIdempotencyKey !== '' && !Schema::hasTable('fee_idempotency_keys')) {
                Cache::put(
                    'student_admission_idemp:' . $idempotencyScopedKey,
                    [
                        'student_id'        => (int) $admittedStudent->id,
                        'identity'          => $studentIdentity,
                        'admission_invoice' => $admFeeResult['invoice']?->invoice_no ?? null,
                    ],
                    now()->addHours(24)
                );
            }

            // Strictly post-commit: generate remaining standalone invoices ONLY for this new student (avoids 30-42s full-session scan).
            $postCommitWarning = null;
            try {
                $standaloneResult = app(FeeGenerationService::class)->generateForStudentSession(
                    $admittedStudent,
                    (int) $request->session_year_id,
                    Auth::id()
                );
                if (!($standaloneResult['success'] ?? false)) {
                    Log::warning(
                        "Single-student fee generation after admission returned warning for student #{$admittedStudent->id}: "
                        . ($standaloneResult['error'] ?? 'Unknown error')
                    );
                    $postCommitWarning = 'Student was admitted successfully, but remaining monthly/exam invoices could not be generated automatically. You can generate them from Fee Setup.';
                }
            } catch (Throwable $e) {
                Log::warning("Single-student fee generation after student admission failed: " . $e->getMessage());
                $postCommitWarning = 'Student was admitted successfully, but remaining monthly/exam invoices could not be generated automatically. You can generate them from Fee Setup.';
            }

            $responsePayload = [
                'status'            => 'success',
                'student_id'        => (int) $admittedStudent->id,
                'identity'          => $studentIdentity,
                'admission_invoice' => $admFeeResult['invoice']?->invoice_no ?? null,
                'message'           => 'Student admitted successfully!',
            ];
            if ($postCommitWarning !== null) {
                $responsePayload['warning'] = $postCommitWarning;
            }

            return response()->json($responsePayload, 201);
        } catch (AuthorizationException $e) {
            $this->cleanupUploadedFiles($uploadedFilesToCleanup);
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            $this->cleanupUploadedFiles($uploadedFilesToCleanup);
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
                'errors'  => $e->errors(),
            ], 422);
        } catch (Throwable $e) {
            $this->cleanupUploadedFiles($uploadedFilesToCleanup);
            Log::error("Admission Error: " . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        } finally {
            if ($inFlightAcquired && $inFlightLock !== null) {
                try {
                    $inFlightLock->release();
                } catch (Throwable) {
                }
            }
        }
    }

    /**
     * Normalize mobile numbers consistently (Bangla digits -> ASCII, digits only, strip leading 88 for 13-digit BD numbers).
     */
    private function normalizeMobileNumber(?string $raw): string
    {
        if ($raw === null) {
            return '';
        }

        $banglaDigits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
        $asciiDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $converted = str_replace($banglaDigits, $asciiDigits, $raw);
        $digits = (string) preg_replace('/\D+/', '', $converted);

        if (strlen($digits) === 13 && str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        }

        return $digits;
    }

    /**
     * Normalize student names for duplicate comparison (trim, collapse whitespace, lowercase).
     */
    private function normalizeComparableName(?string $raw): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $raw)));
    }

    /**
     * D1: Locate any Active student holding the same roll inside (branch, session, class, section).
     */
    private function findActiveRollCollision(
        int $branchId,
        int $sessionYearId,
        int $classId,
        int $sectionId,
        string $rollNumber,
        ?int $excludeStudentId = null
    ): ?Student {
        $trimmedRoll = trim($rollNumber);
        if ($trimmedRoll === '') {
            return null;
        }

        $query = Student::query()
            ->where('status', 'Active')
            ->where('branch_id', $branchId)
            ->where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->whereRaw('TRIM(roll_number) = ?', [$trimmedRoll]);

        if ($excludeStudentId !== null) {
            $query->where('id', '!=', $excludeStudentId);
        }

        return $query->first(['id', 'student_identity', 'roll_number']);
    }

    /**
     * D2: Locate Active students in the same (branch, session, class) sharing normalized name and normalized guardian mobile.
     *
     * @return array<int, array{student_identity: string, section_name: string, roll_number: string}>
     */
    private function findActiveDuplicateStudents(
        int $branchId,
        int $sessionYearId,
        int $classId,
        string $studentName,
        string $guardianMobile
    ): array {
        $targetName = $this->normalizeComparableName($studentName);
        $targetMobile = $this->normalizeMobileNumber($guardianMobile);

        if ($targetName === '' || $targetMobile === '') {
            return [];
        }

        $candidates = Student::query()
            ->with('section:id,section_name')
            ->where('status', 'Active')
            ->where('branch_id', $branchId)
            ->where('session_year_id', $sessionYearId)
            ->where('class_id', $classId)
            ->get(['id', 'student_identity', 'student_name', 'section_id', 'roll_number', 'guardian_mobile']);

        $matches = [];
        foreach ($candidates as $candidate) {
            if (
                $this->normalizeComparableName($candidate->student_name) === $targetName
                && $this->normalizeMobileNumber($candidate->guardian_mobile) === $targetMobile
            ) {
                $matches[] = [
                    'student_identity' => (string) $candidate->student_identity,
                    'section_name'     => (string) ($candidate->section?->section_name ?? 'N/A'),
                    'roll_number'      => (string) ($candidate->roll_number ?? 'N/A'),
                ];
            }
        }

        return $matches;
    }

    private function computeAdmissionIdempotencyScopedKey(int $actorUserId, string $rawKey): string
    {
        return hash('sha256', 'student_admission|' . $actorUserId . '|admission_form|' . $rawKey);
    }

    /**
     * @return array{student_id: int|null, identity: string, admission_invoice: string|null}|null
     */
    private function findCommittedAdmissionIdempotencyPayload(int $actorUserId, string $rawKey): ?array
    {
        $scopedKey = $this->computeAdmissionIdempotencyScopedKey($actorUserId, $rawKey);

        if (Schema::hasTable('fee_idempotency_keys')) {
            $row = DB::table('fee_idempotency_keys')
                ->where('scoped_key', $scopedKey)
                ->where('operation', 'student_admission')
                ->first(['metadata_json', 'expires_at']);

            if ($row && Carbon::parse((string) $row->expires_at)->gt(now())) {
                $decoded = json_decode((string) ($row->metadata_json ?? ''), true);
                if (is_array($decoded) && !empty($decoded['identity'])) {
                    return [
                        'student_id'        => isset($decoded['student_id']) ? (int) $decoded['student_id'] : null,
                        'identity'          => (string) $decoded['identity'],
                        'admission_invoice' => $decoded['admission_invoice'] ?? null,
                    ];
                }
            }

            return null;
        }

        $cached = Cache::get('student_admission_idemp:' . $scopedKey);
        if (is_array($cached) && !empty($cached['identity'])) {
            return [
                'student_id'        => isset($cached['student_id']) ? (int) $cached['student_id'] : null,
                'identity'          => (string) $cached['identity'],
                'admission_invoice' => $cached['admission_invoice'] ?? null,
            ];
        }

        return null;
    }

    /**
     * @param  array{student_id: int, identity: string, admission_invoice: string|null}  $payload
     */
    private function recordCommittedAdmissionIdempotencyInDb(int $actorUserId, string $rawKey, array $payload): void
    {
        $scopedKey = $this->computeAdmissionIdempotencyScopedKey($actorUserId, $rawKey);
        $now = now();
        $nowStr = $now->toDateTimeString();
        $expiresAtStr = $now->copy()->addHours(24)->toDateTimeString();
        $targetScope = 'student:' . $payload['student_id'];
        $metadataJson = json_encode($payload);

        $existing = DB::table('fee_idempotency_keys')
            ->where('scoped_key', $scopedKey)
            ->lockForUpdate()
            ->first(['id']);

        if ($existing) {
            DB::table('fee_idempotency_keys')
                ->where('id', $existing->id)
                ->update([
                    'operation'       => 'student_admission',
                    'actor_user_id'   => $actorUserId,
                    'target_scope'    => $targetScope,
                    'idempotency_key' => $rawKey,
                    'metadata_json'   => $metadataJson,
                    'expires_at'      => $expiresAtStr,
                    'updated_at'      => $nowStr,
                ]);
            return;
        }

        DB::table('fee_idempotency_keys')->insert([
            'scoped_key'      => $scopedKey,
            'operation'       => 'student_admission',
            'actor_user_id'   => $actorUserId,
            'target_scope'    => $targetScope,
            'idempotency_key' => $rawKey,
            'metadata_json'   => $metadataJson,
            'expires_at'      => $expiresAtStr,
            'created_at'      => $nowStr,
            'updated_at'      => $nowStr,
        ]);
    }

    /**
     * Determine whether the request provides an explicit non-placeholder student_identity.
     */
    private function hasExplicitManualIdentity(Request $request): bool
    {
        if (!$request->filled('student_identity')) {
            return false;
        }

        $val = trim((string) $request->input('student_identity'));

        return $val !== ''
            && !str_contains($val, 'YYYY')
            && !str_contains($val, 'MM')
            && !str_contains($val, 'CLASS')
            && !str_contains($val, 'XXXX');
    }

    /**
     * Acquire advisory identity serialization in MySQL (or when explicitly enabled for SQLite UDF tests).
     */
    private function shouldAcquireIdentityAdvisoryLock(): bool
    {
        return DB::getDriverName() === 'mysql' || self::$enableTestAdvisoryIdentityLock;
    }

    private function acquireStudentIdentityLock(): bool
    {
        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare('SELECT GET_LOCK(?, ?)');
        $stmt->execute([self::IDENTITY_LOCK_NAME, self::IDENTITY_LOCK_TIMEOUT]);

        return (int) $stmt->fetchColumn() === 1;
    }

    private function releaseStudentIdentityLock(): void
    {
        try {
            $pdo = DB::connection()->getPdo();
            $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $stmt->execute([self::IDENTITY_LOCK_NAME]);
        } catch (Throwable $e) {
            Log::warning('Failed to release student identity advisory lock: ' . $e->getMessage());
        }
    }

    /**
     * Match strictly ONLY a unique constraint failure on `students.student_identity`
     * (never NOT NULL, FK, or other columns such as `card_number`).
     */
    private function isStudentIdentityUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        if (!in_array($sqlState, ['23000', '23505'], true)) {
            return false;
        }

        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        // MySQL ER_DUP_ENTRY (1062) on students_student_identity_unique
        if ($driverCode === 1062) {
            return str_contains($message, 'student_identity');
        }

        // SQLite SQLITE_CONSTRAINT (19) specifically on UNIQUE students.student_identity
        return str_contains($message, 'unique constraint failed')
            && str_contains($message, 'students.student_identity');
    }

    /**
     * Resolve deterministic student_identity inside the transaction retry loop.
     */
    private function resolveStudentIdentityForStore(
        Request $request,
        bool $isManualIdentity = false,
        int $collisionOffset = 0
    ): string {
        if ($isManualIdentity) {
            return trim((string) $request->input('student_identity'));
        }

        return app(StudentIdGeneratorService::class)->allocateNextIdentity(
            (int) $request->branch_id,
            (int) $request->class_id,
            null,
            null,
            $collisionOffset
        );
    }

    /**
     * Delete uploaded files from public storage cleanly when transaction fails permanently.
     *
     * @param  array<int, string>  $paths
     */
    private function cleanupUploadedFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (!empty($path)) {
                Storage::disk('public')->delete($path);
            }
        }
    }

    /**
     * স্টুডেন্টের বিস্তারিত ডাটা (Profile View)
     */
    public function show($id): JsonResponse
    {
        try {
            $student = Student::with([
                'branch',
                'schoolClass',
                'section',
                'shift',
                'sessionYear',
                'academicHistories' => static fn ($q) => $q->with([
                    'sessionYear:id,session_name',
                    'schoolClass:id,class_name',
                    'section:id,section_name',
                    'branch:id,branch_name',
                    'shift:id,name,shift_name',
                ])->orderBy('session_year_id')->orderBy('id'),
            ])->findOrFail($id);
            
            // Attendance Summary Statistics (overall + per-session breakdown)
            $attendanceRows = \App\Models\Attendance::where('student_id', $id)
                ->select('session_year_id', 'status')
                ->get();

            $attendanceCount = $attendanceRows->count();
            $presentCount = $attendanceRows->where('status', 'Present')->count();
            $absentCount = $attendanceRows->where('status', 'Absent')->count();
            $lateCount = $attendanceRows->where('status', 'Late')->count();
            $attendancePercentage = $attendanceCount > 0 ? round(($presentCount / $attendanceCount) * 100, 1) : 100;

            $attendanceBySession = [
                'all' => [
                    'total' => $attendanceCount,
                    'present' => $presentCount,
                    'absent' => $absentCount,
                    'late' => $lateCount,
                    'percentage' => $attendancePercentage,
                ],
            ];
            foreach ($attendanceRows->groupBy('session_year_id') as $attSid => $attGroup) {
                $sidKey = (string) ((int) $attSid);
                if ($sidKey === '0') {
                    continue;
                }
                $tot = $attGroup->count();
                $pre = $attGroup->where('status', 'Present')->count();
                $abs = $attGroup->where('status', 'Absent')->count();
                $lat = $attGroup->where('status', 'Late')->count();
                $attendanceBySession[$sidKey] = [
                    'total' => $tot,
                    'present' => $pre,
                    'absent' => $abs,
                    'late' => $lat,
                    'percentage' => $tot > 0 ? round(($pre / $tot) * 100, 1) : 100,
                ];
            }
            
            // Exam Marks History
            $marks = \App\Models\Mark::with(['exam', 'subject'])
                ->where('student_id', $id)
                ->orderBy('created_at', 'desc')
                ->get();
            $marks->each(static function ($m): void {
                $m->setAttribute('resolved_session_year_id', (int) ($m->session_year_id ?? $m->exam?->session_year_id ?? 0));
            });

            // Fee Invoices History (guarded cleanly for both pre-migration and post-migration schemas)
            $hasAdmissionSchema = Schema::hasTable('admission_fee_structures')
                && Schema::hasTable('admission_fee_structure_items')
                && Schema::hasTable('admission_invoice_head_allocations')
                && Schema::hasTable('admission_payment_head_allocations')
                && Schema::hasColumn('fee_invoices', 'admission_fee_structure_id')
                && Schema::hasColumn('fee_payments', 'status');
            $hasActivePaymentStatus = Schema::hasColumn('fee_payments', 'status');

            $invoiceRelations = ['feeSetup.category', 'feeSetup.sessionYear', 'sessionYear'];
            if ($hasAdmissionSchema) {
                $invoiceRelations[] = 'admissionFeeStructure';
                $invoiceRelations[] = 'admissionHeadAllocations';
            }
            $invoiceRelations[] = $hasActivePaymentStatus ? 'activePayments.collector:id,name' : 'payments.collector:id,name';

            $invoices = \App\Models\FeeInvoice::with($invoiceRelations)
                ->where('student_id', $id)
                ->orderBy('created_at', 'desc')
                ->get();

            $hasActiveAdmissionInvoice = false;
            $invoices->each(function ($inv) use ($hasAdmissionSchema, &$hasActiveAdmissionInvoice): void {
                $isAdm = $hasAdmissionSchema && method_exists($inv, 'isAdmissionInvoice') && $inv->isAdmissionInvoice();
                if ($isAdm && $inv->status !== 'Cancelled') {
                    $hasActiveAdmissionInvoice = true;
                }
                $resolvedSid = (int) ($inv->session_year_id ?? $inv->feeSetup?->session_year_id ?? 0);
                $resolvedSName = (string) ($inv->sessionYear?->session_name ?? $inv->feeSetup?->sessionYear?->session_name ?? ($inv->due_date ? substr((string) $inv->due_date, 0, 4) : ''));
                $amountDec = bcadd((string) ($inv->amount ?? '0'), '0.00', 2);
                $discountDec = bcadd((string) ($inv->discount ?? '0'), '0.00', 2);
                $netDec = bcadd((string) ($inv->net_amount ?? '0'), '0.00', 2);
                $paidDec = bcadd((string) ($inv->paid_amount ?? '0'), '0.00', 2);
                $dueDec = bcadd((string) ($inv->due_amount ?? '0'), '0.00', 2);
                $isWaived = $inv->status !== 'Cancelled'
                    && bccomp($amountDec, '0.00', 2) > 0
                    && bccomp($discountDec, $amountDec, 2) >= 0
                    && bccomp($netDec, '0.00', 2) === 0
                    && bccomp($paidDec, '0.00', 2) === 0
                    && bccomp($dueDec, '0.00', 2) === 0;

                $inv->setAttribute('is_admission_invoice', $isAdm);
                $inv->setAttribute('resolved_session_year_id', $resolvedSid);
                $inv->setAttribute('resolved_session_name', $resolvedSName);
                $inv->setAttribute('display_status', $isWaived ? 'Waived' : (string) $inv->status);
                $activeRelPayments = $inv->relationLoaded('activePayments')
                    ? $inv->activePayments
                    : ($inv->relationLoaded('payments') ? $inv->payments->filter(fn ($p) => ($p->status ?? 'Active') === 'Active') : collect());
                $sortedActivePayments = $activeRelPayments
                    ->sort(function ($a, $b): int {
                        $dateA = substr((string) ($a->payment_date ?? ''), 0, 10);
                        $dateB = substr((string) ($b->payment_date ?? ''), 0, 10);
                        $cmp = strcmp($dateB, $dateA);
                        return $cmp !== 0 ? $cmp : ((int) $b->id <=> (int) $a->id);
                    })
                    ->values();
                $collectorNamesList = [];
                foreach ($sortedActivePayments as $ap) {
                    $cName = trim((string) ($ap->collector?->name ?? ''));
                    if ($cName !== '' && !in_array($cName, $collectorNamesList, true)) {
                        $collectorNamesList[] = $cName;
                    }
                }
                $collectorNames = !empty($collectorNamesList) ? implode(', ', $collectorNamesList) : '—';
                $printUrl = $sortedActivePayments->count() === 1
                    ? route('fees.receipt.pos_print', $sortedActivePayments->first()->receipt_no)
                    : route('fees.invoice.pos_print', $inv->id);
                $inv->setAttribute('gross_amount', $amountDec);
                $inv->setAttribute('collector_names_list', $collectorNamesList);
                $inv->setAttribute('collector_names', $collectorNames);
                $inv->setAttribute('pos_print_url', $printUrl);
                if ($isAdm) {
                    $admStruct = $inv->admissionFeeStructure;
                    $pkgLabel = $admStruct?->displayPackageLabel() ?? 'Admission Fee Package';
                    $structureName = (string) ($admStruct?->structure_name ?? 'Admission Fee');
                    $inv->setAttribute('structure_type', (string) ($admStruct?->structure_type ?? \App\Models\AdmissionFeeStructure::TYPE_NEW_ADMISSION));
                    $inv->setAttribute('package_label', $pkgLabel);
                    $inv->setAttribute('structure_name', $structureName);
                    $inv->setAttribute('display_title', $pkgLabel . ' — ' . $structureName);
                    $preparedHeads = $inv->admissionHeadAllocations
                        ->sort(fn ($a, $b): int => [$a->sort_order, $a->id] <=> [$b->sort_order, $b->id])
                        ->map(static fn ($h): array => [
                            'id' => (int) $h->id,
                            'head_name' => (string) $h->head_name_snapshot,
                            'category_name' => (string) $h->fee_category_name_snapshot,
                            'amount' => bcadd((string) $h->amount, '0.00', 2),
                            'discount' => bcadd((string) $h->discount, '0.00', 2),
                            'net_amount' => bcadd((string) $h->net_amount, '0.00', 2),
                            'allocated_paid_amount' => bcadd((string) $h->allocated_paid_amount, '0.00', 2),
                            'due_amount' => bcadd((string) $h->due_amount, '0.00', 2),
                            'is_tuition_head' => (bool) $h->is_tuition_head,
                        ])
                        ->values()
                        ->all();
                    $inv->setAttribute('prepared_heads', $preparedHeads);
                } else {
                    $inv->setAttribute('structure_name', null);
                    $inv->setAttribute('display_title', (string) ($inv->feeSetup?->category?->name ?? 'Fee Payment'));
                    $inv->setAttribute('prepared_heads', []);
                }
            });

            $actor = Auth::user();
            $canManageAdmissionInvoices = $actor
                && method_exists($actor, 'hasAccess')
                && $actor->hasAccess('fees.invoices.generate');

            // Custom Fees History
            $customFees = \App\Models\StudentCustomFee::with(['category', 'sessionYear'])
                ->where('student_id', $id)
                ->orderByDesc('session_year_id')
                ->orderBy('created_at', 'desc')
                ->get();

            // All Active Fee Categories (for the dropdown)
            $feeCategories = \App\Models\FeeCategory::where('status', 'Active')->get();

            // Dynamic Session Tabs metadata (ordered ascending from session_years table)
            $relevantSessionIds = collect([$student->session_year_id])
                ->merge($student->academicHistories->pluck('session_year_id'))
                ->merge($marks->pluck('resolved_session_year_id'))
                ->merge($invoices->pluck('resolved_session_year_id'))
                ->merge(array_keys(array_diff_key($attendanceBySession, ['all' => true])))
                ->map(static fn ($v): int => (int) $v)
                ->filter(static fn (int $v): bool => $v > 0)
                ->unique()
                ->values()
                ->all();

            $orderedSessions = SessionYear::whereIn('id', empty($relevantSessionIds) ? [-1] : $relevantSessionIds)
                ->orderBy('session_name', 'asc')
                ->get();

            $promotedSessionIds = $student->academicHistories
                ->pluck('session_year_id')
                ->map(static fn ($v): int => (int) $v)
                ->all();

            $sessionTabs = [];
            foreach ($orderedSessions as $sess) {
                $sid = (int) $sess->id;
                $sidKey = (string) $sid;
                if (!isset($attendanceBySession[$sidKey])) {
                    $attendanceBySession[$sidKey] = [
                        'total' => 0,
                        'present' => 0,
                        'absent' => 0,
                        'late' => 0,
                        'percentage' => 100,
                    ];
                }
                $sInvCount = $invoices->filter(static fn ($i): bool => $i->status !== 'Cancelled' && (int) $i->getAttribute('resolved_session_year_id') === $sid)->count();
                $sMarkCount = $marks->filter(static fn ($m): bool => (int) $m->getAttribute('resolved_session_year_id') === $sid)->count();
                $badge = null;
                if ($sid === (int) $student->session_year_id && !empty($promotedSessionIds)) {
                    $badge = 'Current';
                } elseif (in_array($sid, $promotedSessionIds, true) && $sid !== (int) $student->session_year_id) {
                    $badge = 'Promoted';
                }
                $sessionTabs[] = [
                    'key' => $sidKey,
                    'label' => (string) $sess->session_name,
                    'meta' => "{$sInvCount} Inv · {$sMarkCount} Marks",
                    'badge' => $badge,
                ];
            }

            $allNonCancelledCount = $invoices->where('status', '!=', 'Cancelled')->count();
            $sessionTabs[] = [
                'key' => 'all',
                'label' => 'All Sessions',
                'meta' => "{$allNonCancelledCount} Inv · {$marks->count()} Marks",
                'badge' => null,
            ];

            $tabKeys = collect($sessionTabs)->pluck('key')->all();
            $defaultSessionTab = ($student->session_year_id && in_array((string) $student->session_year_id, $tabKeys, true))
                ? (string) $student->session_year_id
                : ($orderedSessions->isNotEmpty() ? (string) $orderedSessions->last()->id : 'all');

            return response()->json([
                'status' => 'success', 
                'data' => $student,
                'attendance' => [
                    'total' => $attendanceCount,
                    'present' => $presentCount,
                    'absent' => $absentCount,
                    'late' => $lateCount,
                    'percentage' => $attendancePercentage
                ],
                'attendanceBySession' => $attendanceBySession,
                'sessionTabs' => $sessionTabs,
                'defaultSessionTab' => $defaultSessionTab,
                'marks' => $marks,
                'invoices' => $invoices,
                'customFees' => $customFees,
                'academicHistories' => $student->academicHistories->map(static fn (StudentAcademicHistory $h): array => [
                    'id'              => (int) $h->id,
                    'session_year_id' => (int) $h->session_year_id,
                    'session_name'    => (string) ($h->sessionYear?->session_name ?? 'N/A'),
                    'class_id'        => (int) $h->class_id,
                    'class_name'      => (string) ($h->schoolClass?->class_name ?? 'N/A'),
                    'section_id'      => $h->section_id ? (int) $h->section_id : null,
                    'section_name'    => (string) ($h->section?->section_name ?? 'N/A'),
                    'branch_name'     => (string) ($h->branch?->branch_name ?? $student->branch?->branch_name ?? 'N/A'),
                    'roll_number'     => (string) ($h->roll_number ?? 'N/A'),
                    'total_marks'     => $h->total_marks,
                    'cgpa_or_grade'   => $h->cgpa_or_grade,
                    'status'          => (string) ($h->status ?? 'Promoted'),
                    'recorded_at'     => $h->created_at?->timezone('Asia/Dhaka')->format('d M, Y'),
                ])->values()->all(),
                'feeCategories' => $feeCategories,
                'admission_schema_ready' => $hasAdmissionSchema,
                'admission_schema_warning' => $hasAdmissionSchema ? null : 'Admission schema migrations are pending. Please contact the system administrator.',
                'can_manage_admission_invoices' => $canManageAdmissionInvoices,
                'has_active_admission_invoice' => $hasActiveAdmissionInvoice,
            ], 200);
        } catch (Exception $e) {
            Log::error("Profile View Error: " . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Student not found'], 404);
        }
    }

    /**
     * Get customized fees for a specific student
     */
    public function getCustomFees($studentId): JsonResponse
    {
        try {
            $fees = \App\Models\StudentCustomFee::with(['category', 'sessionYear'])
                ->where('student_id', $studentId)
                ->orderByDesc('session_year_id')
                ->orderBy('created_at', 'desc')
                ->get();
            return response()->json(['status' => 'success', 'data' => $fees], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Create or update customized fee for a student strictly within a single academic session.
     */
    public function saveCustomFee(Request $request, $studentId): JsonResponse
    {
        $request->validate([
            'fee_category_id' => 'required|exists:fee_categories,id',
            'session_year_id' => 'nullable|integer|exists:session_years,id',
            'amount' => 'required|numeric|min:0'
        ]);

        try {
            $student = Student::findOrFail($studentId);
            $hasSessionCol = \Illuminate\Support\Facades\Schema::hasColumn('student_custom_fees', 'session_year_id');
            $targetSessionId = (int) ($request->input('session_year_id') ?: $student->session_year_id);

            $lookup = [
                'student_id' => $studentId,
                'fee_category_id' => $request->fee_category_id,
            ];
            if ($hasSessionCol && $targetSessionId > 0) {
                $lookup['session_year_id'] = $targetSessionId;
            }

            $customFee = \App\Models\StudentCustomFee::updateOrCreate(
                $lookup,
                [
                    'amount' => $request->amount
                ]
            );

            // Strictly recalculate legacy Unpaid/Partial invoices in the target session (never historical sessions or Admission packages)
            $unpaidInvoices = \App\Models\FeeInvoice::with('feeSetup')
                ->where('student_id', $studentId)
                ->whereNull('admission_fee_structure_id')
                ->whereIn('status', ['Unpaid', 'Partial'])
                ->whereHas('feeSetup', function ($q) use ($request, $targetSessionId) {
                    $q->where('fee_category_id', $request->fee_category_id);
                    if ($targetSessionId > 0) {
                        $q->where('session_year_id', $targetSessionId);
                    }
                })
                ->get();

            foreach ($unpaidInvoices as $invoice) {
                $feeSetupAmount = floatval($invoice->feeSetup->amount);
                $customAmount = floatval($request->amount);
                $fineAmt = floatval($invoice->fineAmountDecimal());

                $invoice->discount = max(0, $feeSetupAmount - $customAmount);
                $invoice->net_amount = $customAmount;
                $invoice->due_amount = max(0, ($customAmount + $fineAmt) - $invoice->paid_amount);
                $invoice->status = $invoice->due_amount <= 0 ? 'Paid' : ($invoice->paid_amount > 0 ? 'Partial' : 'Unpaid');
                $invoice->save();
            }

            $customFee->load(['category', 'sessionYear']);

            return response()->json(['status' => 'success', 'data' => $customFee, 'message' => 'Customized fee saved successfully.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Delete a customized fee mapping and revert strictly that session's Unpaid/Partial legacy invoices.
     */
    public function deleteCustomFee($customFeeId): JsonResponse
    {
        try {
            $customFee = \App\Models\StudentCustomFee::findOrFail($customFeeId);
            $student = Student::find($customFee->student_id);
            $studentId = (int) $customFee->student_id;
            $feeCategoryId = (int) $customFee->fee_category_id;
            $targetSessionId = $customFee->session_year_id ? (int) $customFee->session_year_id : null;

            $customFee->delete();

            $unpaidInvoices = \App\Models\FeeInvoice::with('feeSetup')
                ->where('student_id', $studentId)
                ->whereNull('admission_fee_structure_id')
                ->whereIn('status', ['Unpaid', 'Partial'])
                ->whereHas('feeSetup', function ($q) use ($feeCategoryId, $targetSessionId) {
                    $q->where('fee_category_id', $feeCategoryId);
                    if ($targetSessionId !== null && $targetSessionId > 0) {
                        $q->where('session_year_id', $targetSessionId);
                    }
                })
                ->get();

            $actorId = Auth::id();
            foreach ($unpaidInvoices as $invoice) {
                $prevAmount = bcadd((string) $invoice->amount, '0.00', 2);
                $prevDiscount = bcadd((string) $invoice->discount, '0.00', 2);
                $prevNet = bcadd((string) $invoice->net_amount, '0.00', 2);
                $prevDue = bcadd((string) $invoice->due_amount, '0.00', 2);

                $feeSetupAmount = bcadd((string) $invoice->feeSetup->amount, '0.00', 2);
                $fineAmt = $invoice->fineAmountDecimal();
                $paidAmt = bcadd((string) ($invoice->paid_amount ?? '0'), '0.00', 2);
                $calcDue = bcsub(bcadd($feeSetupAmount, $fineAmt, 2), $paidAmt, 2);
                $newDue = bccomp($calcDue, '0.00', 2) > 0 ? $calcDue : '0.00';

                $invoice->amount = $feeSetupAmount;
                $invoice->discount = '0.00';
                $invoice->net_amount = $feeSetupAmount;
                $invoice->due_amount = $newDue;
                $invoice->status = bccomp($newDue, '0.00', 2) <= 0
                    ? 'Paid'
                    : (bccomp($paidAmt, '0.00', 2) > 0 ? 'Partial' : 'Unpaid');
                $invoice->save();

                if (bccomp($prevNet, $feeSetupAmount, 2) !== 0 || bccomp($prevDiscount, '0.00', 2) !== 0 || bccomp($prevDue, $newDue, 2) !== 0) {
                    $deltaRaw = bcsub($feeSetupAmount, $prevNet, 2);
                    $absDelta = bccomp($deltaRaw, '0.00', 2) < 0 ? bcmul($deltaRaw, '-1', 2) : $deltaRaw;

                    \App\Models\FeeAdjustmentLog::create([
                        'fee_invoice_id' => $invoice->id,
                        'student_id' => $studentId,
                        'user_id' => $actorId,
                        'invoice_no' => $invoice->invoice_no,
                        'student_identity' => $student?->student_identity,
                        'mode' => 'set_amount',
                        'scope' => 'single',
                        'adjustment_amount' => $absDelta,
                        'previous_amount' => $prevAmount,
                        'previous_discount' => $prevDiscount,
                        'previous_net_amount' => $prevNet,
                        'previous_due_amount' => $prevDue,
                        'new_amount' => $feeSetupAmount,
                        'new_discount' => '0.00',
                        'new_net_amount' => $feeSetupAmount,
                        'new_due_amount' => $newDue,
                        'paid_amount' => $paidAmt,
                        'reason' => 'Custom fee deleted; reverted to session standard FeeSetup rate.',
                    ]);
                }
            }

            return response()->json(['status' => 'success', 'message' => 'Customized fee deleted successfully.'], 200);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * স্টুডেন্ট ডাটা আপডেট
     */
    public function update(Request $request, $id): JsonResponse
    {
        // Validate BEFORE touching or deleting any existing uploaded media files.
        $request->validate([
            'student_identity' => 'nullable|string|max:255|unique:students,student_identity,' . $id,
            'card_number'      => 'nullable|string|unique:students,card_number,' . $id,
            'photo'            => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'document_file'    => 'nullable|mimes:pdf,jpeg,png,jpg|max:2048',
        ]);

        $photoOptimizer = app(StudentPhotoOptimizationService::class);
        $newPhotoPath = null;
        $newDocumentPath = null;

        try {
            $student = Student::findOrFail($id);

            // D1: Hard block duplicate Active roll inside (branch, session, class, section) BEFORE writing media files.
            $targetStatus = (string) ($student->status ?? 'Active');
            $targetBranchId = $request->filled('branch_id') ? (int) $request->branch_id : (int) $student->branch_id;
            $targetSessionId = $request->filled('session_year_id') ? (int) $request->session_year_id : (int) $student->session_year_id;
            $targetClassId = $request->filled('class_id') ? (int) $request->class_id : (int) $student->class_id;
            $targetSectionId = $request->filled('section_id') ? (int) $request->section_id : (int) $student->section_id;
            $targetRoll = $request->has('roll_number') ? (string) $request->roll_number : (string) $student->roll_number;

            if ($targetStatus === 'Active' && trim($targetRoll) !== '') {
                $rollCollision = $this->findActiveRollCollision(
                    $targetBranchId,
                    $targetSessionId,
                    $targetClassId,
                    $targetSectionId,
                    $targetRoll,
                    (int) $student->id
                );
                if ($rollCollision !== null) {
                    $rollLabel = trim($targetRoll);
                    throw ValidationException::withMessages([
                        'roll_number' => [
                            "Roll {$rollLabel} is already assigned to an active student ({$rollCollision->student_identity}) in this branch, session, class, and section.",
                        ],
                    ]);
                }
            }

            $defaultPhotos = ['img/boy.png', 'img/girl.png', 'img/default-student.png'];
            $oldPhotoPath = $student->getRawOriginal('photo');
            $photoPath = $oldPhotoPath;

            if ($request->hasFile('photo')) {
                $newPhotoPath = $photoOptimizer->storeOptimizedUploadedPhoto($request->file('photo'), 'student_photos');
                $photoPath = $newPhotoPath;
            } else {
                if (in_array($photoPath, $defaultPhotos)) {
                    if ($request->gender === 'Male') {
                        $photoPath = 'img/boy.png';
                    } elseif ($request->gender === 'Female') {
                        $photoPath = 'img/girl.png';
                    } else {
                        $photoPath = 'img/default-student.png';
                    }
                }
            }

            $oldDocumentPath = $student->getRawOriginal('document_file');
            $documentPath = $oldDocumentPath;
            if ($request->hasFile('document_file')) {
                $newDocumentPath = $request->file('document_file')->store('student_documents', 'public');
                $documentPath = $newDocumentPath;
            }

            // Security: Status & discontinuation cannot be modified via ordinary edit form
            // Student status changes must strictly use Discontinuation, Reactivation or Toggle workflows
            $excepts = [
                'photo',
                'document_file',
                'admission_number',
                'admission_date',
                'status',
                'discontinued_month',
                'inactive_at',
                'inactive_reason'
            ];
            if (!$request->filled('student_identity') ||
                str_contains($request->student_identity, 'YYYY') ||
                str_contains($request->student_identity, 'MM') ||
                str_contains($request->student_identity, 'CLASS') ||
                str_contains($request->student_identity, 'XXXX')) {
                $excepts[] = 'student_identity';
            }

            $data = $request->except($excepts);
            $data['photo'] = $photoPath;
            $data['document_file'] = $documentPath;

            $student->update($data);

            // Delete old replaced files strictly AFTER DB persistence succeeds
            if ($newPhotoPath !== null && $oldPhotoPath !== $newPhotoPath) {
                $photoOptimizer->deleteReplacedPhoto($oldPhotoPath);
            }
            if ($newDocumentPath !== null && $oldDocumentPath && $oldDocumentPath !== $newDocumentPath && Storage::disk('public')->exists($oldDocumentPath)) {
                Storage::disk('public')->delete($oldDocumentPath);
            }

            return response()->json(['status' => 'success', 'message' => 'Student updated successfully!'], 200);
        } catch (ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'Student not found.'], 404);
        } catch (ValidationException $e) {
            if ($newPhotoPath !== null) {
                $photoOptimizer->deleteReplacedPhoto($newPhotoPath);
            }
            if ($newDocumentPath !== null && Storage::disk('public')->exists($newDocumentPath)) {
                Storage::disk('public')->delete($newDocumentPath);
            }

            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
                'errors'  => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            if ($newPhotoPath !== null) {
                $photoOptimizer->deleteReplacedPhoto($newPhotoPath);
            }
            if ($newDocumentPath !== null && Storage::disk('public')->exists($newDocumentPath)) {
                Storage::disk('public')->delete($newDocumentPath);
            }

            Log::error("Update Error: " . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Update Failed!'], 500);
        }
    }

    /**
     * স্টুডেন্ট ডিলিট
     */
    public function destroy($id): JsonResponse
    {
        try {
            $blockedMessage = null;
            $rawPhoto = null;
            $rawDoc = null;

            DB::transaction(function () use ($id, &$blockedMessage, &$rawPhoto, &$rawDoc): void {
                $student = Student::where('id', $id)->lockForUpdate()->firstOrFail();

                $invoices = FeeInvoice::where('student_id', $student->id)
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get(['id', 'paid_amount']);
                $invoiceIds = $invoices->pluck('id')->all();

                $hasFeePayments = FeePayment::where('student_id', $student->id)->exists()
                    || (!empty($invoiceIds) && FeePayment::whereIn('fee_invoice_id', $invoiceIds)->exists());
                $hasPaymentHeadAllocations = Schema::hasTable('admission_payment_head_allocations')
                    && AdmissionPaymentHeadAllocation::where('student_id', $student->id)->exists();
                $hasPaidInvoice = $invoices->contains(
                    static fn (FeeInvoice $inv): bool => bccomp(number_format((float) $inv->paid_amount, 2, '.', ''), '0.00', 2) > 0
                );

                if ($hasFeePayments || $hasPaymentHeadAllocations || $hasPaidInvoice) {
                    $blockedMessage = 'Cannot delete this student because payment records exist. Use Discontinuation instead to preserve financial audit integrity.';
                    return;
                }

                $rawPhoto = $student->getRawOriginal('photo');
                $rawDoc = $student->getRawOriginal('document_file');

                // Remove unpaid multi-head allocations BEFORE deleting fee_invoices (satisfies fk_aiha_invoice_composite ON DELETE RESTRICT).
                if (Schema::hasTable('admission_invoice_head_allocations')) {
                    AdmissionInvoiceHeadAllocation::where('student_id', $student->id)->delete();
                    if (!empty($invoiceIds)) {
                        AdmissionInvoiceHeadAllocation::whereIn('fee_invoice_id', $invoiceIds)->delete();
                    }
                }

                FeeInvoice::where('student_id', $student->id)->delete();
                $student->delete();
            });

            if ($blockedMessage !== null) {
                return response()->json(['status' => 'error', 'message' => $blockedMessage], 422);
            }

            // Delete uploaded media files strictly AFTER DB transaction commits (img/* placeholders stay protected).
            app(StudentPhotoOptimizationService::class)->deleteReplacedPhoto($rawPhoto);
            if ($rawDoc && Storage::disk('public')->exists($rawDoc)) {
                Storage::disk('public')->delete($rawDoc);
            }

            return response()->json(['status' => 'success', 'message' => 'Student deleted successfully!'], 200);
        } catch (ModelNotFoundException $e) {
            return response()->json(['status' => 'error', 'message' => 'Student not found.'], 404);
        } catch (Throwable $e) {
            Log::error('Student Delete Error: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Delete Failed!'], 500);
        }
    }

    /**
     * Preview historical discontinuation and invoice reconciliation (Read-Only)
     */
    public function previewDiscontinuation(Request $request, $id): JsonResponse
    {
        if (!$request->filled('last_active_month') && $request->filled('month') && $request->filled('year')) {
            $monthPad = str_pad((string) $request->month, 2, '0', STR_PAD_LEFT);
            $request->merge([
                'last_active_month' => sprintf('%04d-%02d', (int) $request->year, (int) $monthPad)
            ]);
        }

        $request->validate([
            'last_active_month' => [
                'required',
                'regex:/^\d{4}-(0[1-9]|1[0-2])$/'
            ],
            'month' => 'nullable|integer|between:1,12',
            'year' => 'nullable|integer|between:2000,2099',
        ]);

        try {
            $student = Student::with(['branch', 'schoolClass', 'section'])->findOrFail($id);
            $lastActiveMonth = $request->last_active_month; // e.g. '2026-03'
            $effectiveDate = \Carbon\Carbon::parse($lastActiveMonth . '-01')->addMonth()->toDateString(); // e.g. '2026-04-01'
            $effectiveMonthName = \Carbon\Carbon::parse($effectiveDate)->format('F Y'); // e.g. 'April 2026'

            // Load all invoices with fee setup category and payment history
            $invoices = \App\Models\FeeInvoice::with(['feeSetup.category', 'payments.collector'])
                ->where('student_id', $student->id)
                ->orderBy('due_date', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $historicalInvoices = [];
            $historicalTotalGross = 0;
            $historicalTotalNet = 0;
            $historicalTotalPaid = 0;
            $historicalTotalDue = 0;

            $eligibleCancellationInvoices = [];
            $eligibleCancellationTotalNet = 0;
            $eligibleCancellationTotalDue = 0;

            $requiresReviewInvoices = [];
            $requiresReviewTotalGross = 0;
            $requiresReviewTotalPaid = 0;
            $requiresReviewTotalDue = 0;

            $alreadyCancelledCount = 0;

            foreach ($invoices as $inv) {
                $billingPeriod = $inv->billing_period;
                $hasPayments = $inv->payments->isNotEmpty() || ((float)$inv->paid_amount > 0);

                if ($billingPeriod <= $lastActiveMonth) {
                    // Category 1: Valid historical invoices through discontinuation month
                    $historicalInvoices[] = [
                        'id' => $inv->id,
                        'invoice_no' => $inv->invoice_no,
                        'billing_period' => $billingPeriod,
                        'month_name' => $inv->month_name,
                        'category_name' => $inv->feeSetup->category->name ?? 'Fee',
                        'amount' => (float) $inv->amount,
                        'discount' => (float) $inv->discount,
                        'net_amount' => (float) $inv->net_amount,
                        'fine_amount' => (float) $inv->fineAmountDecimal(),
                        'paid_amount' => (float) $inv->paid_amount,
                        'due_amount' => (float) $inv->due_amount,
                        'status' => $inv->status,
                        'has_payments' => $hasPayments,
                    ];
                    $historicalTotalGross += (float) $inv->amount;
                    $historicalTotalNet += (float) $inv->net_amount;
                    $historicalTotalPaid += (float) $inv->paid_amount;
                    $historicalTotalDue += (float) $inv->due_amount;
                } else {
                    // Invoices for period after discontinuation
                    if ($inv->status === 'Cancelled') {
                        $alreadyCancelledCount++;
                        continue;
                    }

                    if ($inv->status === 'Unpaid' && !$hasPayments) {
                        // Category 2: Post-discontinuation strictly unpaid invoices (safe to cancel)
                        $eligibleCancellationInvoices[] = [
                            'id' => $inv->id,
                            'invoice_no' => $inv->invoice_no,
                            'billing_period' => $billingPeriod,
                            'month_name' => $inv->month_name,
                            'category_name' => $inv->feeSetup->category->name ?? 'Fee',
                            'amount' => (float) $inv->amount,
                            'discount' => (float) $inv->discount,
                            'net_amount' => (float) $inv->net_amount,
                            'fine_amount' => (float) $inv->fineAmountDecimal(),
                            'due_amount' => (float) $inv->due_amount,
                            'status' => $inv->status,
                        ];
                        $eligibleCancellationTotalNet += (float) $inv->net_amount;
                        $eligibleCancellationTotalDue += (float) $inv->due_amount;
                    } else {
                        // Category 3: Post-discontinuation partial/paid invoices (requires manual review)
                        $receipts = $inv->payments->map(function ($p) {
                            return [
                                'receipt_no' => $p->receipt_no,
                                'paid_amount' => (float) $p->paid_amount,
                                'payment_date' => $p->payment_date,
                                'payment_method' => $p->payment_method,
                                'collector_name' => $p->collector->name ?? 'N/A',
                            ];
                        })->all();

                        $requiresReviewInvoices[] = [
                            'id' => $inv->id,
                            'invoice_no' => $inv->invoice_no,
                            'billing_period' => $billingPeriod,
                            'month_name' => $inv->month_name,
                            'category_name' => $inv->feeSetup->category->name ?? 'Fee',
                            'amount' => (float) $inv->amount,
                            'discount' => (float) $inv->discount,
                            'net_amount' => (float) $inv->net_amount,
                            'paid_amount' => (float) $inv->paid_amount,
                            'due_amount' => (float) $inv->due_amount,
                            'status' => $inv->status,
                            'receipts' => $receipts,
                        ];
                        $requiresReviewTotalGross += (float) $inv->amount;
                        $requiresReviewTotalPaid += (float) $inv->paid_amount;
                        $requiresReviewTotalDue += (float) $inv->due_amount;
                    }
                }
            }

            return response()->json([
                'status' => 'success',
                'student' => [
                    'id' => $student->id,
                    'name' => $student->student_name,
                    'student_identity' => $student->student_identity,
                    'class_name' => $student->schoolClass->class_name ?? 'N/A',
                    'section_name' => $student->section->section_name ?? 'N/A',
                    'roll_number' => $student->roll_number,
                    'current_status' => $student->status,
                    'discontinued_month' => $student->discontinued_month,
                ],
                'discontinuation' => [
                    'last_active_month' => $lastActiveMonth,
                    'last_active_month_name' => \Carbon\Carbon::parse($lastActiveMonth . '-01')->format('F Y'),
                    'effective_date' => $effectiveDate,
                    'effective_month_name' => $effectiveMonthName,
                ],
                'historical_category' => [
                    'count' => count($historicalInvoices),
                    'total_gross' => round($historicalTotalGross, 2),
                    'total_net' => round($historicalTotalNet, 2),
                    'total_paid' => round($historicalTotalPaid, 2),
                    'total_due' => round($historicalTotalDue, 2),
                    'invoices' => $historicalInvoices,
                ],
                'cancellation_category' => [
                    'count' => count($eligibleCancellationInvoices),
                    'total_net' => round($eligibleCancellationTotalNet, 2),
                    'total_due' => round($eligibleCancellationTotalDue, 2),
                    'invoices' => $eligibleCancellationInvoices,
                ],
                'review_category' => [
                    'count' => count($requiresReviewInvoices),
                    'total_gross' => round($requiresReviewTotalGross, 2),
                    'total_paid' => round($requiresReviewTotalPaid, 2),
                    'total_due' => round($requiresReviewTotalDue, 2),
                    'invoices' => $requiresReviewInvoices,
                ],
                'already_cancelled_count' => $alreadyCancelledCount,
            ], 200);
        } catch (Exception $e) {
            Log::error("Preview Discontinuation Error: " . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Failed to generate discontinuation preview: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Execute safe historical student discontinuation and transactional fee reconciliation
     */
    public function discontinueAndReconcile(Request $request, $id): JsonResponse
    {
        if (!$request->filled('last_active_month') && $request->filled('month') && $request->filled('year')) {
            $monthPad = str_pad((string) $request->month, 2, '0', STR_PAD_LEFT);
            $request->merge([
                'last_active_month' => sprintf('%04d-%02d', (int) $request->year, (int) $monthPad)
            ]);
        }

        $request->validate([
            'last_active_month' => [
                'required',
                'regex:/^\d{4}-(0[1-9]|1[0-2])$/'
            ],
            'month' => 'nullable|integer|between:1,12',
            'year' => 'nullable|integer|between:2000,2099',
            'reason' => 'nullable|string|max:255',
            'confirm' => 'required',
        ]);

        $operatorId = Auth::id() ?? 1;
        $lastActiveMonth = $request->last_active_month; // e.g. '2026-03'
        $effectiveDate = \Carbon\Carbon::parse($lastActiveMonth . '-01')->addMonth()->toDateString(); // e.g. '2026-04-01'
        $reason = $request->filled('reason') ? trim($request->reason) : null;

        $hasAdmissionSchema = Schema::hasTable('admission_fee_structures')
            && Schema::hasTable('admission_invoice_head_allocations')
            && Schema::hasColumn('fee_invoices', 'admission_fee_structure_id');
        $hasActivePaymentStatus = Schema::hasColumn('fee_payments', 'status');

        try {
            $summary = app(FinancialTransactionRunner::class)->runWithDeadlockRetry(
                function () use ($id, $operatorId, $lastActiveMonth, $effectiveDate, $reason, $hasAdmissionSchema, $hasActivePaymentStatus): array {
                    // Tier 1: Lock Student row FIRST
                    $student = Student::where('id', $id)->lockForUpdate()->firstOrFail();
                    $previousStatus = $student->status;

                    $student->status = 'Inactive';
                    $student->discontinued_month = $lastActiveMonth;
                    $student->inactive_at = now();
                    $student->inactive_reason = $reason;
                    $student->save();

                    // Tier 2: Lock Student invoices in deterministic ID ASC order
                    $invoiceRelations = ['feeSetup.category', $hasActivePaymentStatus ? 'activePayments' : 'payments'];
                    if ($hasAdmissionSchema) {
                        $invoiceRelations[] = 'admissionFeeStructure';
                        $invoiceRelations[] = 'admissionHeadAllocations';
                    }

                    $invoices = \App\Models\FeeInvoice::with($invoiceRelations)
                        ->where('student_id', $student->id)
                        ->orderBy('id', 'asc')
                        ->lockForUpdate()
                        ->get();

                    $cancelledInvoiceIds = [];
                    $cancelledTotalDue = '0.00';
                    $skippedPaidInvoices = [];

                    foreach ($invoices as $inv) {
                        $billingPeriod = $inv->billing_period;

                        if ($billingPeriod > $lastActiveMonth) {
                            if ($inv->status === 'Cancelled') {
                                continue;
                            }

                            $activePayments = $hasActivePaymentStatus ? $inv->activePayments : $inv->payments;
                            $hasPayments = $activePayments->isNotEmpty()
                                || bccomp(bcadd((string) ($inv->paid_amount ?? '0'), '0.00', 2), '0.00', 2) > 0;

                            if ($inv->status === 'Unpaid' && !$hasPayments) {
                                $prevDue = bcadd((string) ($inv->due_amount ?? '0'), '0.00', 2);

                                // Note: for Admission Invoices, preserving `admission_invoice_head_allocations` untouched
                                // keeps `chk_aiha_math` intact while `status = 'Cancelled'` zeroes active due & frees `admission_active_scope`.
                                $inv->status = 'Cancelled';
                                $inv->due_amount = 0.00;
                                $inv->save();

                                \App\Models\FeeAdjustmentLog::create([
                                    'fee_invoice_id' => $inv->id,
                                    'student_id' => $student->id,
                                    'user_id' => $operatorId,
                                    'invoice_no' => $inv->invoice_no,
                                    'student_identity' => $student->student_identity,
                                    'mode' => 'set_amount',
                                    'scope' => 'single',
                                    'adjustment_amount' => $prevDue,
                                    'previous_amount' => $inv->amount,
                                    'previous_discount' => $inv->discount,
                                    'previous_net_amount' => $inv->net_amount,
                                    'previous_due_amount' => $prevDue,
                                    'new_amount' => $inv->amount,
                                    'new_discount' => $inv->discount,
                                    'new_net_amount' => $inv->net_amount,
                                    'new_due_amount' => 0.00,
                                    'paid_amount' => 0.00,
                                    'reason' => 'Discontinued effective ' . $effectiveDate . ($reason ? ' - ' . $reason : ''),
                                ]);

                                $cancelledInvoiceIds[] = $inv->id;
                                $cancelledTotalDue = bcadd($cancelledTotalDue, $prevDue, 2);
                            } else {
                                $isAdm = method_exists($inv, 'isAdmissionInvoice') && $inv->isAdmissionInvoice();
                                $admPkgLabel = $isAdm ? ($inv->admissionFeeStructure?->displayPackageLabel() ?? 'Admission Fee Package') : '';
                                $categoryLabel = $isAdm
                                    ? ($admPkgLabel . ($inv->admissionFeeStructure?->structure_name ? ' (' . $inv->admissionFeeStructure->structure_name . ')' : ''))
                                    : ($inv->feeSetup->category->name ?? 'Fee');

                                $skippedPaidInvoices[] = [
                                    'id' => $inv->id,
                                    'invoice_no' => $inv->invoice_no,
                                    'month_name' => $inv->month_name,
                                    'category_name' => $categoryLabel,
                                    'net_amount' => (float) $inv->net_amount,
                                    'paid_amount' => (float) $inv->paid_amount,
                                    'due_amount' => (float) $inv->due_amount,
                                    'status' => $inv->status,
                                    'receipts' => $activePayments->pluck('receipt_no')->all(),
                                ];
                            }
                        }
                    }

                    \App\Models\StudentStatusLog::create([
                        'student_id' => $student->id,
                        'user_id' => $operatorId,
                        'previous_status' => $previousStatus,
                        'new_status' => 'Inactive',
                        'action_type' => 'discontinuation',
                        'last_active_month' => $lastActiveMonth,
                        'effective_date' => $effectiveDate,
                        'reason' => $reason,
                        'reconciled_invoice_ids' => $cancelledInvoiceIds,
                        'reconciled_amount' => $cancelledTotalDue,
                        'skipped_invoice_ids' => collect($skippedPaidInvoices)->pluck('id')->all(),
                    ]);

                    return [$student->id, $cancelledInvoiceIds, $cancelledTotalDue, $skippedPaidInvoices];
                }
            );

            [$studentId, $cancelledInvoiceIds, $cancelledTotalDue, $skippedPaidInvoices] = $summary;
            $cancelledAmountFloat = (float) $cancelledTotalDue;

            $msg = "Student successfully discontinued effective from {$lastActiveMonth}. " . count($cancelledInvoiceIds) . " post-discontinuation invoice(s) were cancelled (৳" . number_format($cancelledAmountFloat, 2) . " dues cleared).";
            if (!empty($skippedPaidInvoices)) {
                $msg .= " Notice: " . count($skippedPaidInvoices) . " invoice(s) have recorded payments and were preserved for manual review.";
            }

            return response()->json([
                'status' => 'success',
                'message' => $msg,
                'student_id' => $studentId,
                'new_status' => 'Inactive',
                'cancelled_count' => count($cancelledInvoiceIds),
                'cancelled_amount' => round($cancelledAmountFloat, 2),
                'skipped_paid_invoices' => $skippedPaidInvoices,
            ], 200);
        } catch (Throwable $e) {
            Log::error("Discontinuation Error: " . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Discontinuation failed: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Reactivate a previously discontinued student (Preserving historical logs)
     */
    public function reactivateStudent(Request $request, $id): JsonResponse
    {
        $request->validate([
            'reason' => 'nullable|string|max:255',
        ]);

        $operatorId = Auth::id() ?? 1;
        $reason = $request->filled('reason') ? trim($request->reason) : 'Student reactivated by admin';

        DB::beginTransaction();
        try {
            $student = Student::lockForUpdate()->findOrFail($id);

            // Log reactivation in audit table preserving history
            \App\Models\StudentStatusLog::create([
                'student_id' => $student->id,
                'user_id' => $operatorId,
                'previous_status' => $student->status,
                'new_status' => 'Active',
                'action_type' => 'reactivation',
                'last_active_month' => $student->discontinued_month, // Preserved history
                'effective_date' => now()->toDateString(),
                'reason' => $reason,
            ]);

            $student->status = 'Active';
            $student->inactive_at = null;
            $student->save();

            DB::commit();

            return response()->json([
                'status' => 'success',
                'new_status' => 'Active',
                'message' => "Student {$student->student_name} has been reactivated successfully.",
            ], 200);

        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Reactivate Student Error: " . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => 'Reactivation failed: ' . $e->getMessage()], 500);
        }
    }

    /**
     * স্টুডেন্ট স্ট্যাটাস টগল (Active <-> Inactive)
     * Security Safeguard: Direct deactivation is prohibited to prevent bypassing invoice reconciliation.
     */
    public function toggleStatus($id): JsonResponse
    {
        try {
            $student = Student::findOrFail($id);

            if ($student->status === 'Active') {
                return response()->json([
                    'status' => 'error',
                    'requires_reconciliation' => true,
                    'message' => 'Direct deactivation is disabled. Please use the Discontinuation & Fee Reconciliation workflow to safely discontinue a student.'
                ], 422);
            }

            // Delegate to safe reactivation workflow preserving history
            return $this->reactivateStudent(request(), $id);

        } catch (Exception $e) {
            Log::error("Toggle Status Error: " . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update student status: ' . $e->getMessage()
            ], 500);
        }
    }


    public function promotionPage(StudentPromotionService $promotionService)
    {
        return view('pages.students.promotion', $promotionService->getInitialContext());
    }

    public function getPromotionTargetInfo(Request $request, StudentPromotionService $promotionService): JsonResponse
    {
        $request->merge([
            'section_id' => in_array($request->input('section_id'), ['', 'all', null], true) ? null : $request->input('section_id'),
        ]);

        $validated = $request->validate([
            'branch_id'       => 'required|integer|exists:branches,id',
            'session_year_id' => 'required|integer|exists:session_years,id',
            'class_id'        => 'required|integer|exists:classes,id',
            'section_id'      => 'nullable|integer|exists:sections,id',
        ]);

        $occupancy = $promotionService->getTargetOccupancy(
            (int) $validated['branch_id'],
            (int) $validated['session_year_id'],
            (int) $validated['class_id'],
            isset($validated['section_id']) ? (int) $validated['section_id'] : null
        );

        return response()->json([
            'status' => 'success',
            ...$occupancy,
        ]);
    }

    public function promoteStudents(Request $request, StudentPromotionService $promotionService): JsonResponse
    {
        $request->merge([
            'action'       => $request->input('action') ?: 'promote',
            'result_basis' => $request->input('result_basis') ?: 'auto',
            'to_shift'     => in_array($request->input('to_shift'), ['', 'keep', 'all', null], true) ? null : $request->input('to_shift'),
            'to_branch'    => $request->input('to_branch') === '' ? null : $request->input('to_branch'),
            'to_session'   => $request->input('to_session') === '' ? null : $request->input('to_session'),
            'to_class'     => $request->input('to_class') === '' ? null : $request->input('to_class'),
            'to_section'   => $request->input('to_section') === '' ? null : $request->input('to_section'),
        ]);

        $validated = $request->validate([
            'action'             => 'required|in:promote,graduate',
            'from_branch'        => 'required|integer|exists:branches,id',
            'from_session'       => 'required|integer|exists:session_years,id',
            'from_class'         => 'required|integer|exists:classes,id',
            'result_basis'       => 'nullable|string|max:64',
            'to_branch'          => 'required_if:action,promote|nullable|integer|exists:branches,id',
            'to_session'         => 'required_if:action,promote|nullable|integer|exists:session_years,id',
            'to_class'           => 'required_if:action,promote|nullable|integer|exists:classes,id',
            'to_section'         => 'required_if:action,promote|nullable|integer|exists:sections,id',
            'to_shift'           => 'nullable|integer|exists:shifts,id',
            'items'              => 'required|array|min:1',
            'items.*.student_id' => 'required|integer|distinct|exists:students,id',
            'items.*.new_roll'   => ['nullable', 'required_if:action,promote', 'string', 'max:20', 'regex:/^(?!0+$)[A-Za-z0-9][A-Za-z0-9-]*$/'],
        ]);

        try {
            $result = $promotionService->executePromotion($validated, (int) Auth::id());

            return response()->json($result, 200);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Student promotion error: ' . $e->getMessage());

            return response()->json([
                'status'  => 'error',
                'message' => 'Promotion failed due to an unexpected error. No records were changed.',
            ], 500);
        }
    }

public function detectStudentInfo(Request $request)
    {
        $identity = $request->query('identity');
        
        // with('class') মুছে দিয়ে শুধু নিচের টুকু রাখুন
        $student = Student::where('student_identity', $identity)->first();

        if ($student) {
            return response()->json([
                'status' => 'success', 
                'student' => $student
            ], 200);
        }

        return response()->json([
            'status' => 'error', 
            'message' => 'Student not found'
        ], 404);
    }

    // Smart result-ranked student promotion preview
    public function getStudentsForPromotion(Request $request, StudentPromotionService $promotionService): JsonResponse
    {
        $request->merge([
            'shift_id'   => in_array($request->input('shift_id'), ['', 'all', null], true) ? null : $request->input('shift_id'),
            'section_id' => in_array($request->input('section_id'), ['', 'all', null], true) ? null : $request->input('section_id'),
            'to_branch'  => $request->input('to_branch') === '' ? null : $request->input('to_branch'),
            'to_session' => $request->input('to_session') === '' ? null : $request->input('to_session'),
            'to_class'   => $request->input('to_class') === '' ? null : $request->input('to_class'),
            'to_section' => in_array($request->input('to_section'), ['', 'all', null], true) ? null : $request->input('to_section'),
        ]);

        $validated = $request->validate([
            'branch_id'       => 'required|integer|exists:branches,id',
            'session_year_id' => 'required|integer|exists:session_years,id',
            'class_id'        => 'required|integer|exists:classes,id',
            'shift_id'        => 'nullable|integer|exists:shifts,id',
            'section_id'      => 'nullable|integer|exists:sections,id',
            'result_basis'    => 'nullable|string|max:64',
            'to_branch'       => 'nullable|integer|exists:branches,id',
            'to_session'      => 'nullable|integer|exists:session_years,id',
            'to_class'        => 'nullable|integer|exists:classes,id',
            'to_section'      => 'nullable|integer|exists:sections,id',
        ]);

        return response()->json($promotionService->buildPromotionPreview($validated));
    }

    /**
     * স্টুডেন্টদের স্বতন্ত্র এরিয়া / গ্রামের তালিকা
     */
    public function getAreas(): JsonResponse
    {
        try {
            $villages = Student::whereNotNull('present_village')
                ->where('present_village', '!=', '')
                ->pluck('present_village')
                ->unique();

            $areas = $villages->map(function ($v) {
                $v = trim($v);
                $v = preg_replace('/^গ্রাম\s*[:ঃ]?\s*/u', '', $v);
                $parts = preg_split('/[,;\n।]|(?:\s*(?:ডাক|ডাকঘর|উপজেলা|থানা|জেলা)\s*[:ঃ])/u', $v);
                return trim($parts[0] ?? '');
            })->filter(function ($v) {
                return !empty($v) && mb_strlen($v) > 1;
            })->unique()->sort()->values();

            return response()->json([
                'status' => 'success',
                'areas'  => $areas
            ], 200);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Configurable Student List CSV Export (Excel Compatible)
     */
    public function exportExcel(Request $request)
    {
        try {
            // 1. Column Selection & Validation
            $requestedColumns = $request->input('columns');

            if (is_string($requestedColumns)) {
                $requestedColumns = array_filter(array_map('trim', explode(',', $requestedColumns)));
            }

            // If parameter 'columns' was passed explicitly but is empty
            if ($request->has('columns') && empty($requestedColumns)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Please select at least one column to export.'
                ], 422);
            }

            // Fallback to default columns if omitted
            if (empty($requestedColumns)) {
                $requestedColumns = self::DEFAULT_EXPORT_COLUMNS;
            }

            // Validate requested columns against allowlist
            $invalidColumns = array_diff($requestedColumns, array_keys(self::EXPORT_COLUMNS));
            if (!empty($invalidColumns)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid export column(s) requested: ' . implode(', ', $invalidColumns)
                ], 422);
            }

            // 2. Headings
            $headings = array_map(function ($colKey) {
                return self::EXPORT_COLUMNS[$colKey]['label'];
            }, $requestedColumns);

            // 3. Resolve dataset: historical-aware cohort when session selected, low-memory cursor() for All Sessions
            $useHistoricalCohort = $request->filled('session_year_id');
            $cohortStudents = $useHistoricalCohort ? $this->resolveCohortStudentsForRequest($request) : null;
            $query = $useHistoricalCohort
                ? null
                : $this->buildFilteredStudentQuery($request)->orderByRaw('CAST(roll_number AS UNSIGNED) ASC');

            $format = strtolower((string) $request->input('format', 'xlsx'));

            // 4. CSV Export Format (backward-compatible)
            if ($format === 'csv') {
                $filename = "student_list_" . date('Ymd_His') . ".csv";

                $headers = [
                    "Content-Type"        => "text/csv; charset=UTF-8",
                    "Content-Disposition" => "attachment; filename=\"{$filename}\"",
                    "Pragma"              => "no-cache",
                    "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
                    "Expires"             => "0"
                ];

                $callback = function () use ($cohortStudents, $query, $requestedColumns, $headings) {
                    $file = fopen('php://output', 'w');
                    // UTF-8 BOM for Excel to recognize Bangla characters
                    fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));
                    fputcsv($file, $headings);

                    $iterable = $cohortStudents ?? $query->cursor();
                    foreach ($iterable as $student) {
                        $row = [];
                        foreach ($requestedColumns as $colKey) {
                            $val = $this->resolveStudentColumnValue($student, $colKey);
                            $row[] = $this->sanitizeCsvValue($val);
                        }
                        fputcsv($file, $row);
                    }

                    fclose($file);
                };

                return response()->stream($callback, 200, $headers);
            }

            // 5. Genuine XLSX Excel Export Format (stores mobile, IDs, and rolls as Text cells)
            $rows = [$headings];

            $iterable = $cohortStudents ?? $query->cursor();
            foreach ($iterable as $student) {
                $row = [];
                foreach ($requestedColumns as $colKey) {
                    $val = $this->resolveStudentColumnValue($student, $colKey);
                    $row[] = $this->sanitizeCsvValue($val);
                }
                $rows[] = $row;
            }

            $xlsx = \Shuchkin\SimpleXLSXGen::fromArray($rows, 'Students');
            $xlsxContent = (string) $xlsx;

            $filename = "student_list_" . date('Ymd_His') . ".xlsx";

            return response($xlsxContent, 200, [
                "Content-Type"        => "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
                "Content-Disposition" => "attachment; filename=\"{$filename}\"",
                "Pragma"              => "no-cache",
                "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
                "Expires"             => "0"
            ]);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Resolve a column value from a Student model instance.
     */
    public function resolveStudentColumnValue(Student $student, string $columnKey): string
    {
        return match ($columnKey) {
            'student_name' => (string) ($student->student_name ?? ''),
            'student_id' => (string) ($student->student_identity ?? ''),
            'mobile' => (string) ($student->guardian_mobile ?: ($student->father_mobile ?: '')),
            'class' => (string) ($student->schoolClass->class_name ?? 'N/A'),
            'roll' => (string) ($student->roll_number ?? 'N/A'),
            'section' => (string) ($student->section->section_name ?? 'N/A'),

            'name_in_bangla' => (string) ($student->name_in_bangla ?? ''),
            'gender' => (string) ($student->gender ?? ''),
            'dob' => $student->dob ? date('d-m-Y', strtotime($student->dob)) : '',
            'blood_group' => (string) ($student->blood_group ?? ''),
            'religion' => (string) ($student->religion ?? ''),
            'birth_certificate' => (string) ($student->birth_certificate ?? ''),
            'email' => (string) ($student->email ?? ''),

            'admission_number' => (string) ($student->admission_number ?? ''),
            'admission_date' => $student->admission_date ? date('d-m-Y', strtotime($student->admission_date)) : '',
            'branch' => (string) ($student->branch->branch_name ?? 'N/A'),
            'session' => (string) ($student->sessionYear->session_name ?? 'N/A'),
            'shift' => (string) ($student->shift->shift_name ?? 'N/A'),
            'card_number' => (string) ($student->card_number ?? ''),
            'status' => !empty($student->is_historical)
                ? self::formatHistoricalStatusAscii($student)
                : (string) ($student->status ?? ''),
            'sms_status' => (string) ($student->sms_status ?? ''),
            'device_id' => (string) ($student->id ?? ''),

            'father_name' => (string) ($student->father_name ?? ''),
            'father_name_bn' => (string) ($student->father_name_bn ?? ''),
            'father_mobile' => (string) ($student->father_mobile ?? ''),
            'father_nid' => (string) ($student->father_nid ?? ''),
            'father_occupation' => (string) ($student->father_occupation ?? ''),
            'mother_name' => (string) ($student->mother_name ?? ''),
            'mother_name_bn' => (string) ($student->mother_name_bn ?? ''),
            'mother_mobile' => (string) ($student->mother_mobile ?? ''),
            'mother_nid' => (string) ($student->mother_nid ?? ''),
            'mother_occupation' => (string) ($student->mother_occupation ?? ''),
            'guardian_name' => (string) ($student->guardian_name ?? ''),
            'guardian_mobile' => (string) ($student->guardian_mobile ?? ''),
            'guardian_occupation' => (string) ($student->guardian_occupation ?? ''),

            'present_village' => (string) ($student->present_village ?? ''),
            'present_post_office' => (string) ($student->present_post_office ?? ''),
            'present_post_code' => (string) ($student->present_post_code ?? ''),
            'present_district' => (string) ($student->present_district ?? ''),
            'present_division' => (string) ($student->present_division ?? ''),
            'permanent_village' => (string) ($student->permanent_village ?? ''),
            'permanent_post_office' => (string) ($student->permanent_post_office ?? ''),
            'permanent_post_code' => (string) ($student->permanent_post_code ?? ''),
            'permanent_district' => (string) ($student->permanent_district ?? ''),
            'permanent_division' => (string) ($student->permanent_division ?? ''),

            default => '',
        };
    }

    /**
     * Protect CSV fields against formula injection.
     */
    public function sanitizeCsvValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $str = (string) $value;

        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * স্টুডেন্ট লিস্ট পিডিএফ ডাউনলোড
     */
    public function exportPDF(Request $request)
    {
        try {
            // Increase memory and execution time limits to prevent exhaustion errors on large datasets
            ini_set('memory_limit', '512M');
            ini_set('max_execution_time', '300');

            $students = $request->filled('session_year_id')
                ? $this->resolveCohortStudentsForRequest($request)
                : app(StudentCohortResolver::class)->sortByRoll($this->buildFilteredStudentQuery($request)->get());

            // Dynamic Branch Name
            $branchName = 'Pabna International School';
            if ($request->filled('branch_id')) {
                $branch = \App\Models\Branch::find($request->branch_id);
                if ($branch) {
                    $branchName = $branch->branch_name;
                }
            } elseif ($students->isNotEmpty() && $students->first()->branch) {
                $branchName = $students->first()->branch->branch_name;
            }

            // Load filters name for display in PDF
            $filters = [
                'branch'  => $request->filled('branch_id') ? (\App\Models\Branch::find($request->branch_id)->branch_name ?? 'N/A') : 'All Branches',
                'class'   => $request->filled('class_id') ? (\App\Models\Classes::find($request->class_id)->class_name ?? 'N/A') : 'All Classes',
                'section' => $request->filled('section_id') ? (\App\Models\Section::find($request->section_id)->section_name ?? 'N/A') : 'All Sections',
                'session' => $request->filled('session_year_id') ? (\App\Models\SessionYear::find($request->session_year_id)->session_name ?? 'N/A') : 'All Sessions',
                'shift'   => $request->filled('shift_id') ? (\App\Models\Shift::find($request->shift_id)->shift_name ?? 'N/A') : 'All Shifts',
                'gender'  => $request->filled('gender') ? $request->gender : 'All Genders',
            ];

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pages.students.pdf', compact('students', 'filters', 'branchName'))
                      ->setPaper('a4', 'portrait');

            return $pdf->stream('Student_List_Report.pdf');

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Detect raw RFID card number from the biometric device logs
     */
    public function scanRfidCard(Request $request): JsonResponse
    {
        try {
            $zkService = app(\App\Services\ZktecoService::class);
            
            if ($zkService->getMode() === 'simulation') {
                // Generate a mockup simulated card number
                $simulatedCard = '0010' . rand(100000, 999999);
                return response()->json([
                    'status' => 'success',
                    'card_number' => $simulatedCard,
                    'message' => 'Simulated card detected successfully: ' . $simulatedCard
                ], 200);
            }
            
            $zk = new \Jmrashed\Zkteco\Lib\ZKTeco($zkService->getIp(), $zkService->getPort());
            if (!$zk->connect()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unable to establish connection with ZKTeco biometric device.'
                ], 500);
            }
            
            $zk->disableDevice();
            $allLogs = $zk->getAttendance();
            $users = $zk->getUser();
            $zk->enableDevice();
            $zk->disconnect();
            
            if (empty($allLogs) || empty($users)) {
                $logCount = is_array($allLogs) ? count($allLogs) : 0;
                $userCount = is_array($users) ? count($users) : 0;
                return response()->json([
                    'status' => 'error',
                    'message' => "Scan failed. Device returned {$logCount} swipe logs and {$userCount} users. Make sure cards are successfully enrolled/verified on the physical machine first."
                ], 400);
            }
            
            // Map userid -> cardno
            $userCardMap = [];
            foreach ($users as $user) {
                if (isset($user['userid']) && !empty($user['cardno'])) {
                    $userCardMap[$user['userid']] = trim($user['cardno']);
                }
            }
            
            // Sort logs by timestamp descending to find the absolute newest entry
            usort($allLogs, function($a, $b) {
                return strcmp($b['timestamp'], $a['timestamp']);
            });
            
            $newestLog = $allLogs[0];
            $uid = $newestLog['id'];
            
            if (empty($userCardMap[$uid])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'The most recent swipe record on the device has no RFID card number mapped in the device memory.'
                ], 400);
            }
            
            return response()->json([
                'status' => 'success',
                'card_number' => $userCardMap[$uid],
                'message' => 'Card swipe detected: ' . $userCardMap[$uid]
            ], 200);
            
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Biometric scan failed: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Sync RFID Card for a specific student from the biometric device
     */
    public function syncRfidCard(Request $request, $id): JsonResponse
    {
        try {
            if ((int)$id === 569) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Device ID 569 is reserved for staff biometric identity and cannot be synced to a student.'
                ], 422);
            }

            $student = Student::find($id);
            if (!$student) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Student not found.'
                ], 404);
            }

            $zkService = app(\App\Services\ZktecoService::class);
            
            if ($zkService->getMode() === 'simulation') {
                $simulatedCard = '0010' . rand(100000, 999999);
                $student->card_number = $simulatedCard;
                $student->save();
                
                return response()->json([
                    'status' => 'success',
                    'card_number' => $simulatedCard,
                    'message' => "Simulated RFID Card {$simulatedCard} synced successfully for {$student->student_name}."
                ], 200);
            }
            
            $zk = new \Jmrashed\Zkteco\Lib\ZKTeco($zkService->getIp(), $zkService->getPort());
            if (!$zk->connect()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unable to establish connection with ZKTeco biometric device.'
                ], 500);
            }
            
            $zk->disableDevice();
            $users = $zk->getUser();
            $zk->enableDevice();
            $zk->disconnect();
            
            if (empty($users)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No users found on the biometric device.'
                ], 400);
            }
            
            $matchedUser = null;
            foreach ($users as $user) {
                if (isset($user['userid']) && (int)$user['userid'] === (int)$student->id) {
                    $matchedUser = $user;
                    break;
                }
            }
            
            $cardNo = trim($matchedUser['cardno']);
            if ($cardNo === '' || $cardNo === '0' || $cardNo === '0000000000') {
                return response()->json([
                    'status' => 'error',
                    'message' => "No valid RFID card mapped for Student ID/Device ID {$student->id} on the biometric machine."
                ], 400);
            }
            
            $existing = Student::where('card_number', $cardNo)->where('id', '!=', $student->id)->first();
            if ($existing) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Card number {$cardNo} is already assigned to another student: {$existing->student_name}."
                ], 400);
            }

            $student->card_number = $cardNo;
            $student->save();
            
            return response()->json([
                'status' => 'success',
                'card_number' => $cardNo,
                'message' => "RFID Card {$cardNo} synced successfully for {$student->student_name}."
            ], 200);
            
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to sync RFID card: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Sync RFID Cards in bulk for all students from the biometric device
     */
    public function bulkSyncRfidCards(Request $request): JsonResponse
    {
        try {
            $students = Student::all();
            if ($students->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No students found to sync.'
                ], 400);
            }

            $zkService = app(\App\Services\ZktecoService::class);
            $syncedCount = 0;
            
            if ($zkService->getMode() === 'simulation') {
                foreach ($students as $student) {
                    if (empty($student->card_number)) {
                        $simulatedCard = '0010' . rand(100000, 999999);
                        $student->card_number = $simulatedCard;
                        $student->save();
                        $syncedCount++;
                    }
                }
                
                return response()->json([
                    'status' => 'success',
                    'message' => "Simulated bulk sync complete. Synced {$syncedCount} student RFID cards."
                ], 200);
            }
            
            $zk = new \Jmrashed\Zkteco\Lib\ZKTeco($zkService->getIp(), $zkService->getPort());
            if (!$zk->connect()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unable to establish connection with ZKTeco biometric device.'
                ], 500);
            }
            
            $zk->disableDevice();
            $users = $zk->getUser();
            $zk->enableDevice();
            $zk->disconnect();
            
            if (empty($users)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No users found on the biometric device.'
                ], 400);
            }
            
            $userCardMap = [];
            foreach ($users as $user) {
                if (isset($user['userid']) && !empty($user['cardno'])) {
                    $cardNo = trim($user['cardno']);
                    if ($cardNo !== '' && $cardNo !== '0' && $cardNo !== '0000000000') {
                        $userCardMap[(int)$user['userid']] = $cardNo;
                    }
                }
            }
            
            foreach ($students as $student) {
                $studentId = (int)$student->id;
                if ($studentId === 569) {
                    continue; // Skip reserved staff ID
                }
                if (isset($userCardMap[$studentId])) {
                    $cardNo = $userCardMap[$studentId];
                    if ($student->card_number !== $cardNo) {
                        $existing = Student::where('card_number', $cardNo)->where('id', '!=', $student->id)->exists();
                        if (!$existing) {
                            $student->card_number = $cardNo;
                            $student->save();
                            $syncedCount++;
                        }
                    }
                }
            }
            
            return response()->json([
                'status' => 'success',
                'message' => "Bulk card sync completed successfully! Synced/Updated {$syncedCount} student RFID cards."
            ], 200);
            
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to sync RFID cards in bulk: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Push a specific student to the biometric device
     */
    public function pushToDevice($id): JsonResponse
    {
        try {
            // Task 1: Protected ID Guard - Never send a CMD_SET_USER packet for Student ID 569
            if ((int)$id === 569) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Device ID 569 is reserved for staff biometric identity and cannot be overwritten by a student.'
                ], 422);
            }

            $student = Student::find($id);
            if (!$student) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Student not found.'
                ], 404);
            }

            $zkService = app(\App\Services\ZktecoService::class);
            if ($zkService->getMode() === 'simulation') {
                return response()->json([
                    'status'    => 'success',
                    'verified'  => true,
                    'device_id' => $student->id,
                    'message'   => "[Simulation] Student {$student->student_name} (Device ID: {$student->id}) pushed to device successfully!"
                ], 200);
            }

            $zk = app()->bound(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                ? app(\Jmrashed\Zkteco\Lib\ZKTeco::class)
                : new \Jmrashed\Zkteco\Lib\ZKTeco($zkService->getIp(), $zkService->getPort());

            if (!$zk->connect()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unable to establish connection with ZKTeco biometric device.'
                ], 500);
            }

            $zk->disableDevice();

            // Clean name for ZKTeco compatibility (ASCII alphanumeric, dots, spaces, hyphens, max 24 chars)
            $cleanName = trim(preg_replace('/[^A-Za-z0-9\s\.\-]/', '', (string)$student->student_name));
            $cleanName = substr(preg_replace('/\s+/', ' ', $cleanName), 0, 24);

            $isFallbackName = false;
            if (empty($cleanName)) {
                $isFallbackName = true;
                // Safe ASCII fallback when name is entirely in Bengali or non-ASCII script
                $cleanName = "Student " . ($student->roll_number ? "R" . $student->roll_number : $student->id);
                $cleanName = substr($cleanName, 0, 24);
            }

            $cardno = 0;
            if (!empty($student->card_number)) {
                $cardno = (int) preg_replace('/[^0-9]/', '', (string)$student->card_number);
            }

            // 1. Execute setUser and validate response
            $pushSuccess = $zk->setUser($student->id, $student->id, $cleanName, '', 0, $cardno);

            if (!$pushSuccess) {
                $zk->enableDevice();
                $zk->disconnect();

                Log::error("ZKTeco pushToDevice failed: Device rejected setUser payload for student ID {$student->id}", [
                    'student_id' => $student->id,
                    'clean_name' => $cleanName,
                    'card_no'    => $cardno,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => "Biometric device rejected user payload for Student {$student->student_name} (Device ID: {$student->id})."
                ], 422);
            }

            // 2. Read-Back Verification Step
            $verified = false;
            try {
                $users = $zk->getUser();
                if (is_array($users)) {
                    foreach ($users as $u) {
                        if (
                            (isset($u['uid']) && (int)$u['uid'] === (int)$student->id) ||
                            (isset($u['userid']) && (int)$u['userid'] === (int)$student->id)
                        ) {
                            $verified = true;
                            break;
                        }
                    }
                }
            } catch (\Throwable $readEx) {
                Log::warning("ZKTeco pushToDevice read-back warning for student ID {$student->id}: " . $readEx->getMessage());
            }

            $zk->enableDevice();
            $zk->disconnect();

            $statusMessage = $verified
                ? "Student {$student->student_name} (Device ID: {$student->id}) successfully pushed and verified on biometric device."
                : "Student {$student->student_name} (Device ID: {$student->id}) pushed to device, but read-back verification was unconfirmed.";

            if ($isFallbackName) {
                $statusMessage .= " (Note: Bengali name used fallback '{$cleanName}' for device screen compatibility).";
            }

            return response()->json([
                'status'         => 'success',
                'verified'       => $verified,
                'device_id'      => $student->id,
                'name_on_device' => $cleanName,
                'card_on_device' => $cardno,
                'message'        => $statusMessage
            ], 200);

        } catch (\Throwable $e) {
            Log::error("ZKTeco pushToDevice exception: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to push student to device: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get the next serial number for student identity (branch-scoped when branch_id is provided).
     */
    public function getNextSerial(Request $request): JsonResponse
    {
        $branchId = $request->filled('branch_id') && is_numeric($request->query('branch_id'))
            ? (int) $request->query('branch_id')
            : null;

        $preview = app(StudentIdGeneratorService::class)->previewNextSerial($branchId);

        return response()->json(array_merge([
            'status' => 'success',
        ], $preview), 200);
    }
}