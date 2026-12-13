<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Website\WebStudentProfileResource;
use App\Models\Student;
use App\Services\Website\StudentPortalAttendanceService;
use App\Services\Website\StudentPortalAuthService;
use App\Services\Website\StudentPortalFeeService;
use App\Services\Website\StudentPortalResultService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StudentPortalApiController extends Controller
{
    public function __construct(
        private readonly StudentPortalAuthService $authService,
        private readonly StudentPortalAttendanceService $attendanceService,
        private readonly StudentPortalResultService $resultService,
        private readonly StudentPortalFeeService $feeService,
    ) {
    }

    /**
     * POST /api/v1/website/student/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'studentId' => ['required', 'string', 'min:4', 'max:32', 'regex:/^[A-Za-z0-9-]+$/'],
            'password'  => ['required', 'string', 'min:6', 'max:30'],
        ]);

        $result = $this->authService->attemptLogin(
            (string) $validated['studentId'],
            (string) $validated['password'],
            $request
        );

        if (!$result['ok']) {
            $status = (int) ($result['status'] ?? 401);
            $payload = [
                'error' => (string) $result['error'],
                'code'  => (string) $result['code'],
            ];

            $headers = [];
            if ($status === 429 && isset($result['retryAfterSeconds'])) {
                $retry = (int) $result['retryAfterSeconds'];
                $payload['retryAfterSeconds'] = $retry;
                $headers['Retry-After'] = (string) $retry;
            }

            return $this->applyPrivateNoStoreHeaders(
                response()->json($payload, $status, $headers)
            );
        }

        /** @var Student $student */
        $student = $result['student'];
        $session = $result['session'];
        $hasPhoto = $this->authService->resolveValidPhotoPath($student) !== null;

        $response = response()->json([
            'session' => [
                'token'      => (string) $result['token'],
                'expiresAt'  => $session->expires_at?->toIso8601String(),
                'ttlSeconds' => (int) $result['ttlSeconds'],
            ],
            'student' => [
                'studentIdentity' => (string) $student->student_identity,
                'nameEn'          => (string) $student->student_name,
                'nameBn'          => is_string($student->name_in_bangla) && trim($student->name_in_bangla) !== ''
                    ? trim($student->name_in_bangla)
                    : null,
                'className'       => $student->schoolClass?->class_name,
                'section'         => $student->section?->section_name,
                'roll'            => (string) ($student->roll_number ?? ''),
                'status'          => (string) ($student->status ?? 'Active'),
                'hasPhoto'        => $hasPhoto,
            ],
        ], 200);

        return $this->applyPrivateNoStoreHeaders($response);
    }

    /**
     * POST /api/v1/website/student/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->revokeByPlainToken(
            $request->header('X-MACS-Student-Token'),
            $request
        );

        return $this->applyPrivateNoStoreHeaders(
            response()->json(['authenticated' => false], 200)
        );
    }

    /**
     * GET /api/v1/website/student/me
     * Strictly resolves student from server-verified `X-MACS-Student-Token` ONLY.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->attributes->get('website_student');
        if (!$student instanceof Student) {
            return $this->applyPrivateNoStoreHeaders(
                response()->json([
                    'error' => 'Unauthorized student session.',
                    'code'  => 'STUDENT_SESSION_INVALID',
                ], 401)
            );
        }

        $student->loadMissing([
            'branch:id,branch_name',
            'schoolClass:id,class_name',
            'section:id,section_name',
            'shift:id,name,shift_name',
            'sessionYear:id,session_name',
        ]);

        $attendanceSummary = $this->attendanceService->getCurrentAttendanceSummary($student);
        $avgGpa = $this->resultService->getOverallGpaSummary($student);
        $dueSummary = $this->feeService->getDueSummary($student);

        $kpis = [
            'attendanceRate' => $attendanceSummary['attendanceRate'],
            'avgGpa'         => $avgGpa,
            'dueFee'         => $dueSummary['totalDue'],
        ];

        return $this->applyPrivateNoStoreHeaders(
            response()->json([
                'data' => (new WebStudentProfileResource($student, $kpis))->resolve($request),
                'meta' => [
                    'phase'            => '2B',
                    'modulesAvailable' => [
                        'profile'    => true,
                        'attendance' => true,
                        'results'    => true,
                        'fees'       => true,
                    ],
                ],
            ], 200)
        );
    }

    /**
     * GET /api/v1/website/student/attendance
     * Optional query: ?month=YYYY-MM
     */
    public function attendance(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->attributes->get('website_student');
        if (!$student instanceof Student) {
            return $this->applyPrivateNoStoreHeaders(
                response()->json([
                    'error' => 'Unauthorized student session.',
                    'code'  => 'STUDENT_SESSION_INVALID',
                ], 401)
            );
        }

        $rawMonth = $request->query('month');
        $month = null;
        if ($rawMonth !== null && $rawMonth !== '') {
            if (!is_string($rawMonth) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', trim($rawMonth)) !== 1) {
                return $this->applyPrivateNoStoreHeaders(
                    response()->json([
                        'error' => 'Invalid month parameter. Expected YYYY-MM.',
                        'code'  => 'WEBSITE_API_VALIDATION_ERROR',
                    ], 422)
                );
            }
            $month = trim($rawMonth);
        }

        return $this->applyPrivateNoStoreHeaders(
            response()->json([
                'data' => $this->attendanceService->getAttendanceData($student, $month),
            ], 200)
        );
    }

    /**
     * GET /api/v1/website/student/results
     */
    public function results(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->attributes->get('website_student');
        if (!$student instanceof Student) {
            return $this->applyPrivateNoStoreHeaders(
                response()->json([
                    'error' => 'Unauthorized student session.',
                    'code'  => 'STUDENT_SESSION_INVALID',
                ], 401)
            );
        }

        return $this->applyPrivateNoStoreHeaders(
            response()->json([
                'data' => $this->resultService->getResultsData($student),
            ], 200)
        );
    }

    /**
     * GET /api/v1/website/student/fees
     */
    public function fees(Request $request): JsonResponse
    {
        /** @var Student|null $student */
        $student = $request->attributes->get('website_student');
        if (!$student instanceof Student) {
            return $this->applyPrivateNoStoreHeaders(
                response()->json([
                    'error' => 'Unauthorized student session.',
                    'code'  => 'STUDENT_SESSION_INVALID',
                ], 401)
            );
        }

        return $this->applyPrivateNoStoreHeaders(
            response()->json([
                'data' => $this->feeService->getFeesData($student),
            ], 200)
        );
    }

    /**
     * GET /api/v1/website/student/photo
     * Streams ONLY the authenticated student's verified own uploaded photo.
     */
    public function photo(Request $request): Response
    {
        /** @var Student|null $student */
        $student = $request->attributes->get('website_student');
        if (!$student instanceof Student) {
            return $this->applyPrivateNoStoreHeaders(
                response()->json([
                    'error' => 'Unauthorized student session.',
                    'code'  => 'STUDENT_SESSION_INVALID',
                ], 401)
            );
        }

        $resolved = $this->authService->resolveValidPhotoPath($student);
        if ($resolved === null) {
            return $this->applyPrivateNoStoreHeaders(
                response()->json([
                    'error' => 'Student photo not found.',
                    'code'  => 'STUDENT_PHOTO_NOT_FOUND',
                ], 404)
            );
        }

        $response = response()->file($resolved['absolutePath'], [
            'Content-Type'        => $resolved['mimeType'],
            'Content-Disposition' => 'inline',
        ]);

        return $this->applyPrivateNoStoreHeaders($response);
    }

    /**
     * @template T of Response
     * @param  T  $response
     * @return T
     */
    private function applyPrivateNoStoreHeaders(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
