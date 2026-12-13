<?php

namespace App\Http\Resources\Website;

use App\Models\Student;
use App\Services\Website\BangladeshiPhoneNormalizer;
use App\Services\Website\StudentPortalAuthService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/** @mixin Student */
class WebStudentProfileResource extends JsonResource
{
    /**
     * @param  array{attendanceRate?: ?float, avgGpa?: ?float, dueFee?: float}  $kpis
     */
    public function __construct(
        mixed $resource,
        private readonly array $kpis = [],
    ) {
        parent::__construct($resource);
    }
    /**
     * Strictly whitelisted read-only projection for the authenticated student's OWN profile.
     *
     * Permanently blocked: `students.id` (biometric Device ID), `user_id`, `father_nid`,
     * `mother_nid`, `document_file`, raw `photo` disk path, unmasked mobile numbers,
     * `sms_status`, `discontinued_month`, `inactive_reason`, and any ERP URL.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Student $student */
        $student = $this->resource;
        /** @var BangladeshiPhoneNormalizer $normalizer */
        $normalizer = app(BangladeshiPhoneNormalizer::class);
        /** @var StudentPortalAuthService $authService */
        $authService = app(StudentPortalAuthService::class);

        $hasPhoto = $authService->resolveValidPhotoPath($student) !== null;

        $dobFormatted = null;
        if (!empty($student->dob)) {
            try {
                $dobFormatted = Carbon::parse($student->dob)->format('Y-m-d');
            } catch (\Throwable) {
                $dobFormatted = null;
            }
        }

        $presentSummary = $this->joinAddressParts([
            $student->present_village ?? null,
            $student->present_post_office ?? null,
            $student->present_district ?? null,
            $student->present_post_code ?? null,
            $student->present_division ?? null,
        ]);

        $permanentSummary = $this->joinAddressParts([
            $student->permanent_village ?? null,
            $student->permanent_post_office ?? null,
            $student->permanent_district ?? null,
            $student->permanent_post_code ?? null,
            $student->permanent_division ?? null,
        ]);

        $academicHistory = $this->resolveAcademicHistory($student);

        return [
            'studentIdentity' => (string) $student->student_identity,
            'nameEn'          => (string) $student->student_name,
            'nameBn'          => $this->nullableTrimmed($student->name_in_bangla ?? null),
            'status'          => (string) ($student->status ?? 'Active'),
            'roll'            => (string) ($student->roll_number ?? ''),
            'className'       => $this->nullableTrimmed($student->schoolClass?->class_name),
            'section'         => $this->nullableTrimmed($student->section?->section_name),
            'branch'          => $this->nullableTrimmed($student->branch?->branch_name),
            'shift'           => $this->nullableTrimmed($student->shift?->shift_name),
            'sessionYear'     => $this->nullableTrimmed($student->sessionYear?->session_name),
            'dob'             => $dobFormatted,
            'gender'          => $this->nullableTrimmed($student->gender ?? null),
            'bloodGroup'      => $this->nullableTrimmed($student->blood_group ?? null),
            'religion'        => $this->nullableTrimmed($student->religion ?? null),
            'hasPhoto'        => $hasPhoto,
            'photoUrl'        => $hasPhoto ? '/api/student/photo' : null,
            'family'          => [
                'fatherNameEn'           => $this->nullableTrimmed($student->father_name ?? null),
                'fatherNameBn'           => $this->nullableTrimmed($student->father_name_bn ?? null),
                'motherNameEn'           => $this->nullableTrimmed($student->mother_name ?? null),
                'motherNameBn'           => $this->nullableTrimmed($student->mother_name_bn ?? null),
                'guardianName'           => $this->nullableTrimmed($student->guardian_name ?? null),
                'emergencyContactMasked' => $normalizer->maskPhone($student->guardian_mobile ?? null),
            ],
            'address' => [
                'presentSummary'   => $presentSummary,
                'permanentSummary' => $permanentSummary,
            ],
            'identitySummary' => [
                'birthCertificateMasked' => $normalizer->maskTrailing($student->birth_certificate ?? null, 4),
                'rfidCardMasked'         => $normalizer->maskTrailing($student->card_number ?? null, 4),
            ],
            'academicHistory' => $academicHistory,
            'kpis'            => [
                'attendanceRate' => $this->kpis['attendanceRate'] ?? null,
                'avgGpa'         => $this->kpis['avgGpa'] ?? null,
                'dueFee'         => array_key_exists('dueFee', $this->kpis) ? (float) $this->kpis['dueFee'] : 0.0,
            ],
        ];
    }

    /**
     * Read-only join over `student_academic_histories` (avoids modifying ERP models).
     *
     * @return list<array<string, string|null>>
     */
    private function resolveAcademicHistory(Student $student): array
    {
        $rows = DB::table('student_academic_histories as h')
            ->leftJoin('session_years as sy', 'sy.id', '=', 'h.session_year_id')
            ->leftJoin('classes as c', 'c.id', '=', 'h.class_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'h.section_id')
            ->where('h.student_id', $student->id)
            ->orderByDesc('h.id')
            ->get([
                'sy.session_name',
                'c.class_name',
                'sec.section_name',
                'h.roll_number',
                'h.status',
            ]);

        if ($rows->isEmpty()) {
            return [[
                'sessionYear' => $this->nullableTrimmed($student->sessionYear?->session_name),
                'className'   => $this->nullableTrimmed($student->schoolClass?->class_name),
                'section'     => $this->nullableTrimmed($student->section?->section_name),
                'roll'        => $this->nullableTrimmed($student->roll_number ?? null),
                'status'      => (string) ($student->status ?? 'Active'),
            ]];
        }

        return $rows->map(fn ($row): array => [
            'sessionYear' => $this->nullableTrimmed($row->session_name ?? null),
            'className'   => $this->nullableTrimmed($row->class_name ?? null),
            'section'     => $this->nullableTrimmed($row->section_name ?? null),
            'roll'        => $this->nullableTrimmed($row->roll_number ?? null),
            'status'      => $this->nullableTrimmed($row->status ?? null),
        ])->values()->all();
    }

    /**
     * @param  list<mixed>  $parts
     */
    private function joinAddressParts(array $parts): ?string
    {
        $clean = [];
        foreach ($parts as $part) {
            if (!is_string($part)) {
                continue;
            }
            $trimmed = trim($part);
            if ($trimmed !== '' && strtolower($trimmed) !== 'n/a') {
                $clean[] = $trimmed;
            }
        }

        return empty($clean) ? null : implode(', ', $clean);
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
