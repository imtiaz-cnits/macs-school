<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website\WebAdmissionApplication;
use App\Services\Website\StudentPortalAuthService;
use App\Services\Website\WebsiteAdmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Throwable;

class PublicAdmissionApiController extends Controller
{
    public function __construct(
        private readonly WebsiteAdmissionService $admissionService,
        private readonly StudentPortalAuthService $authService,
    ) {
    }

    /**
     * Accept an HMAC-authenticated public online admission application from Next.js BFF
     * and persist it strictly inside isolated `web_admission_applications` + private disk.
     */
    public function submit(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'sessionYear'        => ['required', 'string', 'max:20', 'regex:/^[0-9]{4}(?:-[0-9]{2,4})?$/'],
            'targetClass'        => ['required', 'string', Rule::in(array_keys(WebAdmissionApplication::CLASS_OPTIONS))],
            'preferredShift'     => ['nullable', 'string', Rule::in(array_keys(WebAdmissionApplication::SHIFT_OPTIONS))],
            'studentNameEn'      => ['required', 'string', 'min:2', 'max:150'],
            'studentNameBn'      => ['nullable', 'string', 'max:150'],
            'dateOfBirth'        => ['required', 'date', 'after_or_equal:2002-01-01', 'before_or_equal:today'],
            'gender'             => ['required', 'string', Rule::in(WebAdmissionApplication::GENDERS)],
            'religion'           => ['nullable', 'string', Rule::in(WebAdmissionApplication::RELIGIONS)],
            'bloodGroup'         => ['nullable', 'string', Rule::in(WebAdmissionApplication::BLOOD_GROUPS)],
            'birthCertificateNo' => ['nullable', 'string', 'max:40'],
            'previousSchool'     => ['nullable', 'string', 'max:180'],
            'previousClass'      => ['nullable', 'string', 'max:60'],
            'fatherName'         => ['required', 'string', 'min:2', 'max:150'],
            'fatherOccupation'   => ['nullable', 'string', 'max:120'],
            'fatherMobile'       => ['nullable', 'string', 'max:25'],
            'motherName'         => ['required', 'string', 'min:2', 'max:150'],
            'motherOccupation'   => ['nullable', 'string', 'max:120'],
            'motherMobile'       => ['nullable', 'string', 'max:25'],
            'guardianMobile'     => ['required', 'string', 'max:25'],
            'guardianEmail'      => ['nullable', 'email', 'max:150'],
            'presentAddress'     => ['required', 'string', 'min:4', 'max:400'],
            'permanentAddress'   => ['nullable', 'string', 'max:400'],
            'applicantNote'      => ['nullable', 'string', 'max:1000'],
            'locale'             => ['nullable', 'string', Rule::in(['bn', 'en'])],
            'photo'              => ['nullable', 'array'],
            'photo.filename'     => ['nullable', 'string', 'max:200'],
            'photo.contentBase64'    => ['nullable', 'string'],
            'document'           => ['nullable', 'array'],
            'document.filename'  => ['nullable', 'string', 'max:200'],
            'document.contentBase64' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->jsonPrivate([
                'error'  => $validator->errors()->first() ?: 'Please check the admission form fields and try again.',
                'code'   => 'ADMISSION_VALIDATION_ERROR',
                'fields' => $validator->errors()->toArray(),
            ], 422);
        }

        $data = $validator->validated();

        $normalizedGuardian = $this->admissionService->normalizePhone((string) $data['guardianMobile']);
        if ($normalizedGuardian === null) {
            return $this->jsonPrivate([
                'error'  => 'Please provide a valid 11-digit Bangladeshi guardian mobile number (e.g. 017XXXXXXXX).',
                'code'   => 'ADMISSION_INVALID_MOBILE',
                'fields' => ['guardianMobile' => ['Invalid Bangladeshi mobile number.']],
            ], 422);
        }

        $normalizedFatherMobile = null;
        if (isset($data['fatherMobile']) && trim((string) $data['fatherMobile']) !== '') {
            $normalizedFatherMobile = $this->admissionService->normalizePhone((string) $data['fatherMobile']);
            if ($normalizedFatherMobile === null) {
                return $this->jsonPrivate([
                    'error'  => 'Please provide a valid Bangladeshi mobile number for Father or leave it blank.',
                    'code'   => 'ADMISSION_INVALID_MOBILE',
                    'fields' => ['fatherMobile' => ['Invalid Bangladeshi mobile number.']],
                ], 422);
            }
        }

        $normalizedMotherMobile = null;
        if (isset($data['motherMobile']) && trim((string) $data['motherMobile']) !== '') {
            $normalizedMotherMobile = $this->admissionService->normalizePhone((string) $data['motherMobile']);
            if ($normalizedMotherMobile === null) {
                return $this->jsonPrivate([
                    'error'  => 'Please provide a valid Bangladeshi mobile number for Mother or leave it blank.',
                    'code'   => 'ADMISSION_INVALID_MOBILE',
                    'fields' => ['motherMobile' => ['Invalid Bangladeshi mobile number.']],
                ], 422);
            }
        }

        $storedPhoto = null;
        $storedDocument = null;

        try {
            if (is_array($data['photo'] ?? null)) {
                $storedPhoto = $this->admissionService->storeBase64Attachment(
                    $data['photo'],
                    WebsiteAdmissionService::KIND_PHOTO
                );
            }

            if (is_array($data['document'] ?? null)) {
                $storedDocument = $this->admissionService->storeBase64Attachment(
                    $data['document'],
                    WebsiteAdmissionService::KIND_DOCUMENT
                );
            }
        } catch (InvalidArgumentException $e) {
            if ($storedPhoto !== null) {
                $this->admissionService->deleteFileIfUnreferenced($storedPhoto['path'], WebsiteAdmissionService::KIND_PHOTO);
            }

            return $this->jsonPrivate([
                'error' => $e->getMessage(),
                'code'  => 'ADMISSION_INVALID_ATTACHMENT',
            ], 422);
        }

        $targetClass = (string) $data['targetClass'];
        $classMeta = WebAdmissionApplication::CLASS_OPTIONS[$targetClass];
        $targetClassLabel = $classMeta['en'];
        $preferredShift = (string) ($data['preferredShift'] ?? 'any');
        $sessionYear = trim((string) $data['sessionYear']);
        $presentAddress = trim((string) $data['presentAddress']);
        $permanentAddress = isset($data['permanentAddress']) && trim((string) $data['permanentAddress']) !== ''
            ? trim((string) $data['permanentAddress'])
            : $presentAddress;

        $ipHash = $this->authService->hashValue($this->authService->extractClientIp($request));

        try {
            $application = DB::transaction(function () use (
                $data,
                $sessionYear,
                $targetClass,
                $targetClassLabel,
                $preferredShift,
                $normalizedGuardian,
                $normalizedFatherMobile,
                $normalizedMotherMobile,
                $presentAddress,
                $permanentAddress,
                $storedPhoto,
                $storedDocument,
                $ipHash
            ): WebAdmissionApplication {
                $trackingId = $this->admissionService->generateUniqueTrackingId($sessionYear);

                return WebAdmissionApplication::create([
                    'tracking_id'          => $trackingId,
                    'session_year'         => $sessionYear,
                    'target_class'         => $targetClass,
                    'target_class_label'   => $targetClassLabel,
                    'preferred_shift'      => $preferredShift,
                    'student_name_en'      => trim((string) $data['studentNameEn']),
                    'student_name_bn'      => $this->nullableTrim($data['studentNameBn'] ?? null),
                    'date_of_birth'        => $data['dateOfBirth'],
                    'gender'               => (string) $data['gender'],
                    'religion'             => $this->nullableTrim($data['religion'] ?? null),
                    'blood_group'          => $this->nullableTrim($data['bloodGroup'] ?? null),
                    'birth_certificate_no' => $this->nullableTrim($data['birthCertificateNo'] ?? null),
                    'previous_school'      => $this->nullableTrim($data['previousSchool'] ?? null),
                    'previous_class'       => $this->nullableTrim($data['previousClass'] ?? null),
                    'father_name'          => trim((string) $data['fatherName']),
                    'father_occupation'    => $this->nullableTrim($data['fatherOccupation'] ?? null),
                    'father_mobile'        => $normalizedFatherMobile,
                    'mother_name'          => trim((string) $data['motherName']),
                    'mother_occupation'    => $this->nullableTrim($data['motherOccupation'] ?? null),
                    'mother_mobile'        => $normalizedMotherMobile,
                    'guardian_mobile'      => $normalizedGuardian,
                    'guardian_email'       => $this->nullableTrim($data['guardianEmail'] ?? null),
                    'present_address'      => $presentAddress,
                    'permanent_address'    => $permanentAddress,
                    'photo_path'           => $storedPhoto['path'] ?? null,
                    'photo_name'           => $storedPhoto['original_name'] ?? null,
                    'photo_size_bytes'     => $storedPhoto['size_bytes'] ?? null,
                    'document_path'        => $storedDocument['path'] ?? null,
                    'document_name'        => $storedDocument['original_name'] ?? null,
                    'document_size_bytes'  => $storedDocument['size_bytes'] ?? null,
                    'applicant_note'       => $this->nullableTrim($data['applicantNote'] ?? null),
                    'status'               => WebAdmissionApplication::STATUS_PENDING,
                    'submitted_ip_hash'    => $ipHash,
                    'submitted_locale'     => (string) ($data['locale'] ?? 'bn'),
                ]);
            });
        } catch (Throwable $e) {
            if ($storedPhoto !== null) {
                $this->admissionService->deleteFileIfUnreferenced($storedPhoto['path'], WebsiteAdmissionService::KIND_PHOTO);
            }
            if ($storedDocument !== null) {
                $this->admissionService->deleteFileIfUnreferenced($storedDocument['path'], WebsiteAdmissionService::KIND_DOCUMENT);
            }

            throw $e;
        }

        return $this->jsonPrivate([
            'trackingId'           => $application->tracking_id,
            'sessionYear'          => $application->session_year,
            'targetClass'          => $application->target_class,
            'targetClassLabel'     => $application->target_class_label,
            'preferredShift'       => $application->preferred_shift,
            'studentNameEn'        => $application->student_name_en,
            'studentNameBn'        => $application->student_name_bn,
            'guardianMobileMasked' => $application->maskedGuardianMobile(),
            'hasPhoto'             => $application->photo_path !== null,
            'hasDocument'          => $application->document_path !== null,
            'submittedAt'          => $application->created_at?->toIso8601String(),
        ], 201);
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function jsonPrivate(array $payload, int $status): JsonResponse
    {
        return response()->json($payload, $status, [
            'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
            'Pragma'                 => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
