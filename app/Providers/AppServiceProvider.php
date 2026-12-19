<?php

namespace App\Providers;

use App\Http\Middleware\EnforceSessionSecurity;
use App\Listeners\AuthActivitySubscriber;
use App\Models\FeePayment;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\ActivityLogger;
use App\Services\FeeReceiptService;
use App\Services\Website\StudentPortalAuthService;
use HasinHayder\Tyro\Models\Role;
use HasinHayder\Tyro\Models\RolePrivilege;
use HasinHayder\Tyro\Models\UserRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View as IlluminateView;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Named rate limiter for isolated public Website API read endpoints
        RateLimiter::for('website-api-read', static function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) ($request->ip() ?: 'unknown'));
        });

        // Dedicated rate limiters for isolated Student Portal endpoints (runs AFTER `website.api` HMAC verification)
        RateLimiter::for('website-student-auth', static function (Request $request): array {
            /** @var StudentPortalAuthService $authService */
            $authService = app(StudentPortalAuthService::class);
            $ipHash = $authService->hashValue($authService->extractClientIp($request));

            $responder = static function (Request $req, array $headers) {
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);

                return response()->json([
                    'error'             => 'Too many login attempts. Please try again later.',
                    'code'              => 'STUDENT_AUTH_RATE_LIMITED',
                    'retryAfterSeconds' => max(1, $retryAfter),
                ], 429, array_merge($headers, [
                    'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
                    'Pragma'                 => 'no-cache',
                    'X-Content-Type-Options' => 'nosniff',
                ]));
            };

            return [
                Limit::perMinute(5)->by("wsa:min:{$ipHash}")->response($responder),
                Limit::perHour(20)->by("wsa:hr:{$ipHash}")->response($responder),
            ];
        });

        RateLimiter::for('website-student-portal-read', static function (Request $request): Limit {
            /** @var StudentPortalAuthService $authService */
            $authService = app(StudentPortalAuthService::class);
            $token = trim((string) $request->header('X-MACS-Student-Token', ''));
            $key = preg_match('/^[a-f0-9]{64}$/', $token) === 1
                ? 'wspr:tok:' . hash('sha256', $token)
                : 'wspr:ip:' . $authService->hashValue($authService->extractClientIp($request));

            return Limit::perMinute(60)->by($key)->response(static function (Request $req, array $headers) {
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);

                return response()->json([
                    'error'             => 'Too many requests. Please slow down.',
                    'code'              => 'STUDENT_PORTAL_RATE_LIMITED',
                    'retryAfterSeconds' => max(1, $retryAfter),
                ], 429, array_merge($headers, [
                    'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
                    'Pragma'                 => 'no-cache',
                    'X-Content-Type-Options' => 'nosniff',
                ]));
            });
        });

        // Dedicated per-client-IP anti-scraping rate limiter for Public Result PDF generation
        // Runs AFTER `website.api` HMAC verification so X-Forwarded-Client-IP is trusted from Next.js BFF only.
        RateLimiter::for('website-public-result-pdf', static function (Request $request): array {
            /** @var StudentPortalAuthService $authService */
            $authService = app(StudentPortalAuthService::class);
            $ipHash = $authService->hashValue($authService->extractClientIp($request));

            $perMinute = max(1, (int) config('website.public_results.rate_limit_per_minute', 10));
            $perHour = max($perMinute, (int) config('website.public_results.rate_limit_per_hour', 40));

            $responder = static function (Request $req, array $headers) {
                $retryAfter = (int) ($headers['Retry-After'] ?? 60);

                return response()->json([
                    'error'             => 'Too many result lookups. Please try again shortly.',
                    'code'              => 'PUBLIC_RESULT_RATE_LIMITED',
                    'retryAfterSeconds' => max(1, $retryAfter),
                ], 429, array_merge($headers, [
                    'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
                    'Pragma'                 => 'no-cache',
                    'X-Content-Type-Options' => 'nosniff',
                ]));
            };

            return [
                Limit::perMinute($perMinute)->by("wprp:min:{$ipHash}")->response($responder),
                Limit::perHour($perHour)->by("wprp:hr:{$ipHash}")->response($responder),
            ];
        });

        // Dedicated per-client-IP anti-spam rate limiter for Public Online Admission submissions
        // Runs AFTER `website.api` HMAC verification so X-Forwarded-Client-IP is trusted from Next.js BFF only.
        RateLimiter::for('website-public-admission-submit', static function (Request $request): array {
            /** @var StudentPortalAuthService $authService */
            $authService = app(StudentPortalAuthService::class);
            $ipHash = $authService->hashValue($authService->extractClientIp($request));

            $per10Min = max(1, (int) config('website.admissions.rate_limit_per_10_min', 5));
            $perDay = max($per10Min, (int) config('website.admissions.rate_limit_per_day', 15));

            $responder = static function (Request $req, array $headers) {
                $retryAfter = (int) ($headers['Retry-After'] ?? 600);

                return response()->json([
                    'error'             => 'Too many admission applications submitted. Please try again later.',
                    'code'              => 'ADMISSION_RATE_LIMITED',
                    'retryAfterSeconds' => max(1, $retryAfter),
                ], 429, array_merge($headers, [
                    'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
                    'Pragma'                 => 'no-cache',
                    'X-Content-Type-Options' => 'nosniff',
                ]));
            };

            return [
                Limit::perMinutes(10, $per10Min)->by("wpa:10m:{$ipHash}")->response($responder),
                Limit::perDay($perDay)->by("wpa:day:{$ipHash}")->response($responder),
            ];
        });

        // Dedicated per-client-IP anti-spam rate limiter for Public Contact Inquiry submissions
        RateLimiter::for('website-public-contact-submit', static function (Request $request): array {
            /** @var StudentPortalAuthService $authService */
            $authService = app(StudentPortalAuthService::class);
            $ipHash = $authService->hashValue($authService->extractClientIp($request));

            $per10Min = max(1, (int) config('website.contact.rate_limit_per_10_min', 5));
            $perDay = max($per10Min, (int) config('website.contact.rate_limit_per_day', 20));

            $responder = static function (Request $req, array $headers) {
                $retryAfter = (int) ($headers['Retry-After'] ?? 600);

                return response()->json([
                    'error'             => 'Too many contact messages submitted. Please try again later.',
                    'code'              => 'CONTACT_RATE_LIMITED',
                    'retryAfterSeconds' => max(1, $retryAfter),
                ], 429, array_merge($headers, [
                    'Cache-Control'          => 'private, no-store, no-cache, must-revalidate',
                    'Pragma'                 => 'no-cache',
                    'X-Content-Type-Options' => 'nosniff',
                ]));
            };

            return [
                Limit::perMinutes(10, $per10Min)->by("wpc:10m:{$ipHash}")->response($responder),
                Limit::perDay($perDay)->by("wpc:day:{$ipHash}")->response($responder),
            ];
        });

        // Super Admin unrestricted Gate bypass (always blocked if suspended)
        Gate::before(static function ($user, string $ability): ?bool {
            if ($user instanceof User && $user->isSuperAdmin() && $user->suspended_at === null) {
                return true;
            }

            return null;
        });

        // Session hardening on login: block suspended accounts, strip Remember Me cookies, and stamp dual-timeout clocks
        Event::listen(Login::class, static function (Login $event): void {
            $user = $event->user;
            if (!$user instanceof User) {
                return;
            }

            $guardName = $event->guard ?: 'web';
            $guard = Auth::guard($guardName);

            if ($user->suspended_at !== null) {
                app(ActivityLogger::class)->logAuth(
                    'auth.login_blocked_suspended',
                    $user,
                    "Blocked sign-in attempt for suspended account ({$user->email})",
                    ['reason' => 'suspended']
                );

                ActivityLogger::withoutLogging(static function () use ($guard): void {
                    $guard->logout();
                });

                if (method_exists($guard, 'getRecallerName')) {
                    Cookie::unqueue($guard->getRecallerName());
                }

                if (app()->bound('request') && request()->hasSession()) {
                    request()->session()->invalidate();
                    request()->session()->regenerateToken();
                }

                throw ValidationException::withMessages([
                    'email' => 'Your account has been suspended. Please contact the administrator.',
                ]);
            }

            if (!config('tyro-login.features.remember_me', false)) {
                if (method_exists($guard, 'getRecallerName')) {
                    Cookie::unqueue($guard->getRecallerName());
                }

                if (!empty($user->remember_token)) {
                    $user->forceFill(['remember_token' => null])->saveQuietly();
                }
            }

            if (app()->bound('request') && request()->hasSession()) {
                $nowTs = now()->timestamp;
                request()->session()->put([
                    EnforceSessionSecurity::SESSION_STARTED_KEY     => $nowTs,
                    EnforceSessionSecurity::SESSION_LAST_ACTIVE_KEY => $nowTs,
                ]);
            }
        });

        // Register auth & session activity subscriber (after Phase 3 login guards)
        Event::subscribe(AuthActivitySubscriber::class);

        // Pivot-level guard: block detaching/syncing away `super-admin` from the protected Super Admin
        UserRole::deleting(static function (UserRole $pivot): void {
            $user = $pivot->user_id ? User::find($pivot->user_id) : null;
            if (!$user || !$user->isProtectedSuperAdmin()) {
                return;
            }

            $role = $pivot->role_id ? Role::find($pivot->role_id) : null;
            if ($role && (string) $role->slug === 'super-admin') {
                throw new AuthorizationException('The super-admin role cannot be removed from the protected Super Admin account.');
            }
        });

        // Keep AccessControlService cache in sync whenever Tyro role pivots change
        UserRole::saved(static function (UserRole $pivot): void {
            if ($pivot->user_id) {
                app(AccessControlService::class)->forgetUserCache((int) $pivot->user_id);
            }
        });

        UserRole::deleted(static function (UserRole $pivot): void {
            if ($pivot->user_id) {
                app(AccessControlService::class)->forgetUserCache((int) $pivot->user_id);
            }
        });

        RolePrivilege::saved(static function (): void {
            app(AccessControlService::class)->forgetAllCache();
        });

        RolePrivilege::deleted(static function (): void {
            app(AccessControlService::class)->forgetAllCache();
        });

        View::composer('pages.fees.collection', function (IlluminateView $view): void {
            $data = $view->getData();
            $paymentHistory = $data['paymentHistory'] ?? null;
            if (!$paymentHistory || (method_exists($paymentHistory, 'isEmpty') && $paymentHistory->isEmpty())) {
                return;
            }

            /** @var FeeReceiptService $receiptService */
            $receiptService = app(FeeReceiptService::class);
            $hasAdmSchema = $receiptService->admissionTablesAvailable()
                && Schema::hasColumn('fee_invoices', 'admission_fee_structure_id')
                && Schema::hasColumn('fee_payments', 'status');

            if (!$hasAdmSchema) {
                return;
            }

            foreach ($paymentHistory as $group) {
                foreach ($group as $pay) {
                    if (
                        $pay instanceof FeePayment
                        && !array_key_exists('prepared_alloc_selection', $pay->getAttributes())
                        && $pay->invoice
                        && method_exists($pay->invoice, 'isAdmissionInvoice')
                        && $pay->invoice->isAdmissionInvoice()
                    ) {
                        $pay->setAttribute(
                            'prepared_alloc_selection',
                            $receiptService->selectOrderedPaymentHeadAllocations($pay)
                        );
                    }
                }
            }
        });
    }
}
