<?php

namespace App\Http\Middleware;

use App\Models\Website\WebStudentSession;
use App\Services\Website\StudentPortalAuthService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateWebsiteStudent
{
    public function __construct(
        private readonly StudentPortalAuthService $authService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = trim((string) $request->header('X-MACS-Student-Token', ''));
        if ($plainToken === '' || preg_match('/^[a-f0-9]{64}$/', $plainToken) !== 1) {
            return $this->unauthorized('Student session is missing or invalid.', 'STUDENT_SESSION_INVALID');
        }

        $tokenHash = hash('sha256', $plainToken);
        $session = WebStudentSession::query()
            ->with('student')
            ->where('token_hash', $tokenHash)
            ->first();

        if ($session === null || $session->revoked_at !== null) {
            return $this->unauthorized('Student session is invalid.', 'STUDENT_SESSION_INVALID');
        }

        if ($session->expires_at === null || $session->expires_at->isPast()) {
            $session->forceFill(['revoked_at' => now()])->save();
            $this->authService->logSessionExpired($session, $request);

            return $this->unauthorized('Student session has expired.', 'STUDENT_SESSION_EXPIRED');
        }

        $student = $session->student;
        if ($student === null || $student->status !== 'Active') {
            $session->forceFill(['revoked_at' => now()])->save();

            return $this->unauthorized('Student session is no longer active.', 'STUDENT_SESSION_INVALID');
        }

        // Throttled touch: update last_used_at at most once per 60 seconds
        if ($session->last_used_at === null || $session->last_used_at->lt(now()->subSeconds(60))) {
            $session->forceFill(['last_used_at' => now()])->save();
        }

        $request->attributes->set('website_student', $student);
        $request->attributes->set('website_student_session', $session);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private function unauthorized(string $message, string $code): JsonResponse
    {
        return response()->json([
            'error' => $message,
            'code'  => $code,
        ], 401, [
            'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
            'Pragma'                 => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
