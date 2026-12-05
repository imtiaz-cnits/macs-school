<?php

namespace App\Providers;

use App\Http\Middleware\EnforceSessionSecurity;
use App\Listeners\AuthActivitySubscriber;
use App\Models\FeePayment;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\ActivityLogger;
use App\Services\FeeReceiptService;
use HasinHayder\Tyro\Models\Role;
use HasinHayder\Tyro\Models\RolePrivilege;
use HasinHayder\Tyro\Models\UserRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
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
