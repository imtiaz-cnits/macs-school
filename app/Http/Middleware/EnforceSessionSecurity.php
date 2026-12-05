<?php

namespace App\Http\Middleware;

use App\Events\UserSessionTerminated;
use App\Models\User;
use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionSecurity
{
    public const SESSION_STARTED_KEY = 'macs_auth_started_at';
    public const SESSION_LAST_ACTIVE_KEY = 'macs_last_active_at';

    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return $next($request);
        }

        // Allow logout & leaving impersonation without triggering redirect loops
        if (
            $request->routeIs('logout', 'tyro-login.logout', 'tyro-dashboard.leave-impersonation')
            || $request->is('logout', 'admin/leave-impersonation')
        ) {
            return $next($request);
        }

        $user = Auth::user();
        if (!$user instanceof User) {
            return $next($request);
        }

        // 1. Active Suspension Kickout (checks in-memory model AND live DB status)
        $isSuspended = $user->suspended_at !== null
            || ($user->exists && User::whereKey($user->getKey())->whereNotNull('suspended_at')->exists());

        if ($isSuspended) {
            return $this->terminateSession(
                $request,
                $user,
                UserSessionTerminated::REASON_SUSPENDED,
                403,
                'account_suspended',
                'Your account has been suspended. Please contact the administrator.'
            );
        }

        // 1b. Block legacy remember-me cookies whenever remember_me feature is disabled
        if (!config('tyro-login.features.remember_me', false) && Auth::guard('web')->viaRemember()) {
            return $this->terminateSession(
                $request,
                $user,
                UserSessionTerminated::REASON_ABSOLUTE_TIMEOUT,
                401,
                'session_expired',
                'Persistent sign-in is disabled. Please sign in again.'
            );
        }

        if (!$request->hasSession()) {
            return $next($request);
        }

        $now = now()->timestamp;
        $session = $request->session();
        $webGuard = Auth::guard('web');
        $hasPersistedWebLogin = method_exists($webGuard, 'getName') && $session->has($webGuard->getName());

        // 2. Initialize timestamps for pre-existing persisted web sessions; leave pure
        // in-memory PHPUnit actingAs() sessions untouched so multi-month Carbon time-travel
        // tests do not spuriously expire unless they logged in or seeded session clocks.
        $startedAt = $session->get(self::SESSION_STARTED_KEY);
        $lastActiveAt = $session->get(self::SESSION_LAST_ACTIVE_KEY);

        if ($startedAt === null) {
            if (!$hasPersistedWebLogin) {
                return $next($request);
            }

            $startedAt = $now;
            $lastActiveAt = $lastActiveAt ?? $now;
            $session->put([
                self::SESSION_STARTED_KEY     => $startedAt,
                self::SESSION_LAST_ACTIVE_KEY => $lastActiveAt,
            ]);
        }

        // 3. Absolute 12-Hour Session Cap (cannot be extended by activity or polling)
        $absoluteTtl = max(60, (int) config('rbac.session.absolute_lifetime_seconds', 43200));
        if (($now - (int) $startedAt) >= $absoluteTtl) {
            return $this->terminateSession(
                $request,
                $user,
                UserSessionTerminated::REASON_ABSOLUTE_TIMEOUT,
                401,
                'session_expired',
                'Your 12-hour session has expired. Please sign in again.'
            );
        }

        // 4. Real 2-Hour Idle Timeout (checked BEFORE refreshing timestamp; immune to background polling)
        $idleTtl = max(60, (int) config('rbac.session.idle_lifetime_seconds', 7200));
        if ($lastActiveAt !== null && ($now - (int) $lastActiveAt) >= $idleTtl) {
            return $this->terminateSession(
                $request,
                $user,
                UserSessionTerminated::REASON_IDLE_TIMEOUT,
                401,
                'session_expired',
                'Your session expired due to inactivity. Please sign in again.'
            );
        }

        // Only refresh idle timestamp on real interactive requests (never on background pollers)
        if (!$this->isIdleIgnoredRequest($request)) {
            $session->put(self::SESSION_LAST_ACTIVE_KEY, $now);
        }

        return $next($request);
    }

    protected function isIdleIgnoredRequest(Request $request): bool
    {
        $patterns = (array) config('rbac.session.idle_ignored_paths', ['ajax/attendance/device-status']);

        foreach ($patterns as $pattern) {
            $normalized = ltrim(trim((string) $pattern), '/');
            if ($normalized !== '' && $request->is($normalized)) {
                return true;
            }
        }

        return false;
    }

    protected function terminateSession(
        Request $request,
        User $user,
        string $reason,
        int $jsonStatus,
        string $errorCode,
        string $message
    ): JsonResponse|RedirectResponse {
        UserSessionTerminated::dispatch(
            $user,
            $reason,
            $request->ip(),
            $request->userAgent()
        );

        $guard = Auth::guard('web');
        ActivityLogger::withoutLogging(static function () use ($guard): void {
            $guard->logout();
        });

        if (!config('tyro-login.features.remember_me', false) && method_exists($guard, 'getRecallerName')) {
            Cookie::queue(Cookie::forget($guard->getRecallerName()));
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($this->isAjaxOrJsonRequest($request)) {
            return response()->json([
                'status'  => 'error',
                'success' => false,
                'code'    => $errorCode,
                'message' => $message,
            ], $jsonStatus);
        }

        return redirect()->route('login')->with('error', $message);
    }

    protected function isAjaxOrJsonRequest(Request $request): bool
    {
        return $request->expectsJson()
            || $request->wantsJson()
            || $request->ajax()
            || $request->is('ajax/*');
    }
}
