<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website\WebContactMessage;
use App\Services\Website\BangladeshiPhoneNormalizer;
use App\Services\Website\StudentPortalAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PublicContactApiController extends Controller
{
    private const REF_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private readonly BangladeshiPhoneNormalizer $phoneNormalizer,
        private readonly StudentPortalAuthService $authService,
    ) {
    }

    /**
     * Accept an HMAC-authenticated public contact inquiry from Next.js BFF
     * and store it strictly inside isolated `web_contact_messages`.
     */
    public function submit(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'fullName'           => ['required', 'string', 'min:2', 'max:150'],
            'mobile'             => ['required', 'string', 'max:25'],
            'email'              => ['nullable', 'email', 'max:150'],
            'department'         => ['required', 'string', Rule::in(array_keys(WebContactMessage::DEPARTMENT_OPTIONS))],
            'preferredVisitDate' => ['nullable', 'date', 'after_or_equal:2025-01-01', 'before_or_equal:2030-12-31'],
            'message'            => ['required', 'string', 'min:5', 'max:2500'],
            'locale'             => ['nullable', 'string', Rule::in(['bn', 'en'])],
        ]);

        if ($validator->fails()) {
            return $this->jsonPrivate([
                'error'  => $validator->errors()->first() ?: 'Please fill out all required fields properly.',
                'code'   => 'CONTACT_VALIDATION_ERROR',
                'fields' => $validator->errors()->toArray(),
            ], 422);
        }

        $data = $validator->validated();

        $normalizedMobile = $this->phoneNormalizer->normalize((string) $data['mobile']);
        if ($normalizedMobile === null) {
            return $this->jsonPrivate([
                'error'  => 'Please provide a valid 11-digit Bangladeshi mobile number (e.g. 017XXXXXXXX).',
                'code'   => 'CONTACT_INVALID_MOBILE',
                'fields' => ['mobile' => ['Invalid Bangladeshi mobile number.']],
            ], 422);
        }

        $department = (string) $data['department'];
        $deptLabel = WebContactMessage::DEPARTMENT_OPTIONS[$department]['en'];
        $referenceId = $this->generateUniqueReferenceId();
        $ipHash = $this->authService->hashValue($this->authService->extractClientIp($request));

        $email = isset($data['email']) && trim((string) $data['email']) !== ''
            ? trim((string) $data['email'])
            : null;

        $visitDate = isset($data['preferredVisitDate']) && trim((string) $data['preferredVisitDate']) !== ''
            ? trim((string) $data['preferredVisitDate'])
            : null;

        $record = WebContactMessage::create([
            'reference_id'         => $referenceId,
            'full_name'            => trim((string) $data['fullName']),
            'mobile'               => $normalizedMobile,
            'email'                => $email,
            'department'           => $department,
            'department_label'     => $deptLabel,
            'preferred_visit_date' => $visitDate,
            'message'              => trim((string) $data['message']),
            'status'               => WebContactMessage::STATUS_NEW,
            'submitted_ip_hash'    => $ipHash,
            'submitted_locale'     => (string) ($data['locale'] ?? 'bn'),
        ]);

        return $this->jsonPrivate([
            'referenceId'        => $record->reference_id,
            'fullName'           => $record->full_name,
            'department'         => $record->department,
            'departmentLabel'    => $record->department_label,
            'mobileMasked'       => $record->maskedMobile(),
            'preferredVisitDate' => $record->preferred_visit_date?->format('Y-m-d'),
            'submittedAt'        => $record->created_at?->toIso8601String(),
        ], 201);
    }

    private function generateUniqueReferenceId(): string
    {
        $year = now()->format('Y');
        $alphabet = self::REF_ALPHABET;
        $maxIdx = strlen($alphabet) - 1;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $alphabet[random_int(0, $maxIdx)];
            }
            $candidate = "MACS-MSG-{$year}-{$code}";
            if (!WebContactMessage::where('reference_id', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'MACS-MSG-' . $year . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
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
