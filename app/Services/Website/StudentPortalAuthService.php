<?php

namespace App\Services\Website;

use App\Models\Student;
use App\Models\Website\WebStudentAuthLog;
use App\Models\Website\WebStudentSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StudentPortalAuthService
{
    /** @var array<string, bool> */
    private const ALLOWED_PHOTO_MIMES = [
        'image/jpeg' => true,
        'image/png'  => true,
        'image/webp' => true,
    ];

    public function __construct(
        private readonly BangladeshiPhoneNormalizer $phoneNormalizer,
    ) {
    }

    public function hashValue(string $value): string
    {
        $key = trim((string) config('website.hmac_secret', ''));
        if ($key === '') {
            $key = (string) config('app.key', 'macs-student-portal-fallback');
        }

        return hash_hmac('sha256', $value, $key);
    }

    /**
     * Trust `X-Forwarded-Client-IP` ONLY after `website.api` HMAC has authenticated Next.js.
     */
    public function extractClientIp(Request $request): string
    {
        $forwarded = trim((string) $request->header('X-Forwarded-Client-IP', ''));
        if ($forwarded !== '' && filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
            return $forwarded;
        }

        return (string) ($request->ip() ?: 'unknown');
    }

    /**
     * Authenticate an Active student by `student_identity` + canonicalized `guardian_mobile` ONLY.
     *
     * @return array<string, mixed>
     */
    public function attemptLogin(string $rawStudentId, string $rawPassword, Request $request): array
    {
        $identity = strtoupper(trim($rawStudentId));
        $identityHash = $this->hashValue($identity);
        $ipHash = $this->hashValue($this->extractClientIp($request));
        $uaHash = $this->hashValue(substr((string) ($request->userAgent() ?? ''), 0, 512));

        $lockoutMaxAttempts = max(1, (int) config('website.student_portal.lockout_max_attempts', 5));
        $lockoutSeconds = max(60, (int) config('website.student_portal.lockout_seconds', 900));
        $sessionTtl = max(300, (int) config('website.student_portal.session_ttl_seconds', 86400));
        $maxSessions = max(1, (int) config('website.student_portal.max_concurrent_sessions', 5));

        $lockKey = "website_student_lock:{$identityHash}";
        $failKey = "website_student_fail:{$identityHash}";

        // 1. Check active per-identity lockout
        $unlockAt = Cache::get($lockKey);
        if (is_numeric($unlockAt) && (int) $unlockAt > time()) {
            $retryAfter = max(1, (int) $unlockAt - time());
            $this->recordAuthLog(null, $identityHash, WebStudentAuthLog::EVENT_LOGIN_LOCKED, $ipHash);

            return [
                'ok'                => false,
                'status'            => 429,
                'code'              => 'STUDENT_AUTH_LOCKED',
                'error'             => 'Too many login attempts. Please try again later.',
                'retryAfterSeconds' => $retryAfter,
            ];
        }

        // 2. Lookup by normalized student_identity (case-insensitive, trimmed)
        $student = Student::query()
            ->whereRaw('UPPER(TRIM(student_identity)) = ?', [$identity])
            ->first();

        // 3. Canonicalize BOTH submitted password and stored guardian_mobile ONLY (zero fallback)
        $submittedNormalized = $this->phoneNormalizer->normalize($rawPassword);
        $storedNormalized = $student !== null
            ? $this->phoneNormalizer->normalize($student->guardian_mobile)
            : null;

        // Constant-time comparison even on missing/inactive/invalid rows to avoid timing side-channels
        $candidateStored = $storedNormalized ?? '01700000000';
        $candidateSubmitted = $submittedNormalized ?? '00000000000';
        $phoneMatches = hash_equals($candidateStored, $candidateSubmitted);

        $isEligible = $student !== null
            && ($student->status === 'Active')
            && $storedNormalized !== null
            && $submittedNormalized !== null
            && $phoneMatches;

        if (!$isEligible) {
            $attempts = (int) Cache::get($failKey, 0) + 1;
            Cache::put($failKey, $attempts, $lockoutSeconds);

            if ($attempts >= $lockoutMaxAttempts) {
                Cache::put($lockKey, time() + $lockoutSeconds, $lockoutSeconds);
                $this->recordAuthLog(
                    $student?->id,
                    $identityHash,
                    WebStudentAuthLog::EVENT_LOGIN_LOCKED,
                    $ipHash
                );

                return [
                    'ok'                => false,
                    'status'            => 429,
                    'code'              => 'STUDENT_AUTH_LOCKED',
                    'error'             => 'Too many login attempts. Please try again later.',
                    'retryAfterSeconds' => $lockoutSeconds,
                ];
            }

            $this->recordAuthLog(
                $student?->id,
                $identityHash,
                WebStudentAuthLog::EVENT_LOGIN_FAILED,
                $ipHash
            );

            return [
                'ok'     => false,
                'status' => 401,
                'code'   => 'STUDENT_AUTH_INVALID_CREDENTIALS',
                'error'  => 'Invalid Student ID or password.',
            ];
        }

        // 4. Success — clear lockout/failure counters and issue hashed opaque session token
        Cache::forget($failKey);
        Cache::forget($lockKey);

        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);
        $now = now();
        $expiresAt = $now->copy()->addSeconds($sessionTtl);

        $session = DB::transaction(function () use (
            $student,
            $tokenHash,
            $ipHash,
            $uaHash,
            $now,
            $expiresAt,
            $maxSessions,
            $identityHash
        ): WebStudentSession {
            $session = WebStudentSession::create([
                'student_id'      => $student->id,
                'token_hash'      => $tokenHash,
                'ip_hash'         => $ipHash,
                'user_agent_hash' => $uaHash,
                'last_used_at'    => $now,
                'expires_at'      => $expiresAt,
            ]);

            // Cap concurrent active sessions per student by revoking oldest sessions beyond limit
            $keepIds = WebStudentSession::query()
                ->where('student_id', $student->id)
                ->active()
                ->orderByDesc('id')
                ->limit($maxSessions)
                ->pluck('id')
                ->all();

            if (!empty($keepIds)) {
                WebStudentSession::query()
                    ->where('student_id', $student->id)
                    ->active()
                    ->whereNotIn('id', $keepIds)
                    ->update(['revoked_at' => $now]);
            }

            $this->recordAuthLog(
                $student->id,
                $identityHash,
                WebStudentAuthLog::EVENT_LOGIN_SUCCESS,
                $ipHash
            );

            return $session;
        });

        $student->loadMissing(['schoolClass:id,class_name', 'section:id,section_name']);

        return [
            'ok'         => true,
            'token'      => $plainToken,
            'ttlSeconds' => $sessionTtl,
            'session'    => $session,
            'student'    => $student,
        ];
    }

    /**
     * Revoke an active student session by plaintext opaque token (idempotent).
     */
    public function revokeByPlainToken(?string $plainToken, Request $request): void
    {
        $token = trim((string) ($plainToken ?? ''));
        if ($token === '' || preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return;
        }

        $tokenHash = hash('sha256', $token);
        $session = WebStudentSession::query()
            ->with('student:id,student_identity')
            ->where('token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->first();

        if ($session === null) {
            return;
        }

        $session->forceFill(['revoked_at' => now()])->save();

        $identity = strtoupper(trim((string) ($session->student?->student_identity ?? '')));
        $identityHash = $this->hashValue($identity !== '' ? $identity : 'student:' . $session->student_id);
        $ipHash = $this->hashValue($this->extractClientIp($request));

        $this->recordAuthLog(
            $session->student_id,
            $identityHash,
            WebStudentAuthLog::EVENT_LOGOUT,
            $ipHash
        );
    }

    public function logSessionExpired(WebStudentSession $session, Request $request): void
    {
        $identity = strtoupper(trim((string) ($session->student?->student_identity ?? '')));
        $identityHash = $this->hashValue($identity !== '' ? $identity : 'student:' . $session->student_id);
        $ipHash = $this->hashValue($this->extractClientIp($request));

        $this->recordAuthLog(
            $session->student_id,
            $identityHash,
            WebStudentAuthLog::EVENT_SESSION_EXPIRED,
            $ipHash
        );
    }

    /**
     * Safely resolve an authenticated student's uploaded photo under `student_photos/` on `public` disk.
     * Bypasses `Student::getPhotoAttribute()` so default/missing paths never produce broken links.
     *
     * @return array{absolutePath: string, storagePath: string, mimeType: string}|null
     */
    public function resolveValidPhotoPath(Student $student): ?array
    {
        $rawPhoto = $student->getRawOriginal('photo');
        if (!is_string($rawPhoto)) {
            return null;
        }

        $trimmed = trim($rawPhoto);
        if (
            $trimmed === ''
            || str_contains($trimmed, "\0")
            || str_contains($trimmed, '\\')
            || str_contains($trimmed, '..')
            || str_starts_with($trimmed, '/')
            || !str_starts_with($trimmed, 'student_photos/')
            || preg_match('/^student_photos\/[A-Za-z0-9._\/-]+$/', $trimmed) !== 1
        ) {
            return null;
        }

        $segments = explode('/', $trimmed);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        $disk = Storage::disk('public');
        if (!$disk->exists($trimmed)) {
            return null;
        }

        $absolutePath = $disk->path($trimmed);
        if (!is_file($absolutePath)) {
            return null;
        }

        $mimeType = $this->detectValidatedImageMime($absolutePath);
        if ($mimeType === null) {
            return null;
        }

        return [
            'absolutePath' => $absolutePath,
            'storagePath'  => $trimmed,
            'mimeType'     => $mimeType,
        ];
    }

    private function recordAuthLog(?int $studentId, string $identityHash, string $eventType, string $ipHash): void
    {
        WebStudentAuthLog::create([
            'student_id'              => $studentId,
            'attempted_identity_hash' => $identityHash,
            'event_type'              => $eventType,
            'ip_hash'                 => $ipHash,
            'created_at'              => now(),
        ]);
    }

    /**
     * Verify BOTH binary magic bytes AND finfo MIME type for JPEG/PNG/WebP.
     * Explicitly rejects SVG, HTML, XML, and disguised uploads.
     */
    private function detectValidatedImageMime(string $absolutePath): ?string
    {
        $handle = @fopen($absolutePath, 'rb');
        if ($handle === false) {
            return null;
        }

        $header = (string) fread($handle, 64);
        fclose($handle);

        $headerLower = strtolower(ltrim($header));
        if (
            str_contains($headerLower, '<svg')
            || str_starts_with($headerLower, '<?xml')
            || str_starts_with($headerLower, '<html')
        ) {
            return null;
        }

        $magicMime = null;
        if (strlen($header) >= 3 && substr($header, 0, 3) === "\xFF\xD8\xFF") {
            $magicMime = 'image/jpeg';
        } elseif (strlen($header) >= 8 && substr($header, 0, 8) === "\x89PNG\r\n\x1A\n") {
            $magicMime = 'image/png';
        } elseif (strlen($header) >= 12 && substr($header, 0, 4) === 'RIFF' && substr($header, 8, 4) === 'WEBP') {
            $magicMime = 'image/webp';
        }

        if ($magicMime === null || !isset(self::ALLOWED_PHOTO_MIMES[$magicMime])) {
            return null;
        }

        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = (string) finfo_file($finfo, $absolutePath);
                finfo_close($finfo);

                if ($detected !== '' && $detected !== 'application/octet-stream' && $detected !== $magicMime) {
                    return null;
                }
            }
        }

        return $magicMime;
    }
}
