<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateWebsiteApi
{
    /**
     * Stateless Server-to-Server authentication for `/api/v1/website/*`:
     *   1. Configured Bearer token (`hash_equals`)
     *   2. Unix timestamp within ±tolerance seconds
     *   3. HMAC-SHA256 canonical request signature (`hash_equals`)
     *   4. Cache-backed anti-replay nonce check
     */
    public function handle(Request $request, Closure $next): Response
    {
        $configuredToken = trim((string) config('website.api_token', ''));
        $hmacSecret = trim((string) config('website.hmac_secret', ''));

        if ($configuredToken === '' || $hmacSecret === '') {
            return $this->errorResponse(
                'Website API credentials are not configured.',
                'WEBSITE_API_UNCONFIGURED',
                503
            );
        }

        // 1. Validate Bearer Token
        $providedToken = (string) ($request->bearerToken() ?? '');
        if ($providedToken === '' || !hash_equals($configuredToken, $providedToken)) {
            return $this->errorResponse(
                'Unauthorized request.',
                'WEBSITE_API_UNAUTHORIZED',
                401
            );
        }

        // 2. Validate Unix Timestamp
        $timestampRaw = trim((string) $request->header('X-MACS-Timestamp', ''));
        if ($timestampRaw === '' || !ctype_digit($timestampRaw)) {
            return $this->errorResponse(
                'Invalid or missing request timestamp.',
                'WEBSITE_API_INVALID_TIMESTAMP',
                401
            );
        }

        $timestamp = (int) $timestampRaw;
        $tolerance = max(30, (int) config('website.timestamp_tolerance_seconds', 300));
        if (abs(time() - $timestamp) > $tolerance) {
            return $this->errorResponse(
                'Request timestamp expired.',
                'WEBSITE_API_EXPIRED_TIMESTAMP',
                401
            );
        }

        // 3. Validate Nonce format (16..128 visible characters)
        $nonce = trim((string) $request->header('X-MACS-Nonce', ''));
        $nonceLen = strlen($nonce);
        if ($nonceLen < 16 || $nonceLen > 128 || !preg_match('/^[A-Za-z0-9._-]+$/', $nonce)) {
            return $this->errorResponse(
                'Invalid or missing request nonce.',
                'WEBSITE_API_INVALID_NONCE',
                401
            );
        }

        // 4. Verify HMAC-SHA256 Canonical Signature BEFORE reserving nonce
        $providedSignature = strtolower(trim((string) $request->header('X-MACS-Signature', '')));
        if ($providedSignature === '' || !preg_match('/^[a-f0-9]{64}$/', $providedSignature)) {
            return $this->errorResponse(
                'Invalid or missing request signature.',
                'WEBSITE_API_INVALID_SIGNATURE',
                401
            );
        }

        $canonicalPath = '/' . ltrim($request->path(), '/');
        $bodyHash = hash('sha256', (string) $request->getContent());
        $canonical = strtoupper($request->method())
            . "\n" . $canonicalPath
            . "\n" . $timestampRaw
            . "\n" . $nonce
            . "\n" . $bodyHash;

        $expectedSignature = hash_hmac('sha256', $canonical, $hmacSecret);
        if (!hash_equals($expectedSignature, $providedSignature)) {
            return $this->errorResponse(
                'Request signature verification failed.',
                'WEBSITE_API_INVALID_SIGNATURE',
                401
            );
        }

        // 5. Anti-Replay Nonce Reservation
        $nonceCacheKey = 'website_api_nonce:' . hash('sha256', $nonce);
        $ttlSeconds = $tolerance + 60;
        if (!Cache::add($nonceCacheKey, 1, $ttlSeconds)) {
            return $this->errorResponse(
                'Replayed request detected.',
                'WEBSITE_API_REPLAY_DETECTED',
                401
            );
        }

        return $next($request);
    }

    private function errorResponse(string $message, string $code, int $status): JsonResponse
    {
        return response()->json([
            'error' => $message,
            'code'  => $code,
        ], $status);
    }
}
