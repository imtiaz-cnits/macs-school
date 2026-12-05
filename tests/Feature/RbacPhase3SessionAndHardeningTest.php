<?php

namespace Tests\Feature;

use App\Events\UserSessionTerminated;
use App\Http\Middleware\EnforceSessionSecurity;
use App\Models\User;
use App\Services\AccessControlService;
use Carbon\Carbon;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\AuditLog;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RbacPhase3SessionAndHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $secondarySuperAdmin;
    protected User $admin;
    protected User $officeAssistant;

    protected Role $superAdminRole;
    protected Role $adminRole;
    protected Role $officeAssistantRole;

    protected function setUp(): void
    {
        parent::setUp();

        (new RbacCatalogSeeder())->run();

        $this->superAdminRole      = Role::where('slug', 'super-admin')->firstOrFail();
        $this->adminRole           = Role::where('slug', 'admin')->firstOrFail();
        $this->officeAssistantRole = Role::where('slug', 'office-assistant')->firstOrFail();

        $this->superAdmin = $this->createUserWithRole(
            'Imtiaz Ahmed',
            'imtiaz@macsschool.edu.bd',
            $this->superAdminRole
        );

        $this->secondarySuperAdmin = $this->createUserWithRole(
            'Secondary Developer',
            'dev2@macsschool.edu.bd',
            $this->superAdminRole
        );

        $this->admin = $this->createUserWithRole(
            'School Admin',
            'admin.phase3@macsschool.edu.bd',
            $this->adminRole
        );

        $this->officeAssistant = $this->createUserWithRole(
            'Front Desk Officer',
            'office.phase3@macsschool.edu.bd',
            $this->officeAssistantRole
        );

        app(AccessControlService::class)->forgetAllCache();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function createUserWithRole(string $name, string $email, Role $role): User
    {
        $user = User::create([
            'name'     => $name,
            'email'    => $email,
            'password' => Hash::make('Password123!'),
        ]);
        $user->assignRole($role);

        return $user->fresh('roles');
    }

    /**
     * Test 1: Absolute 12-hour session cap terminates both Web (redirect to /login)
     * and AJAX (401 JSON) sessions even when user stays continuously active.
     */
    public function test_absolute_12_hour_session_expiry_even_with_active_requests(): void
    {
        $baseTime = Carbon::create(2026, 12, 5, 8, 0, 0);
        Carbon::setTestNow($baseTime);

        // Login through POST /login to stamp macs_auth_started_at & macs_last_active_at
        $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($this->officeAssistant);
        $this->assertSame($baseTime->timestamp, session(EnforceSessionSecurity::SESSION_STARTED_KEY));

        // Keep session actively refreshed every 90 minutes up to 11h50m (all requests succeed)
        foreach ([90, 180, 270, 360, 450, 540, 630, 710] as $minutesOffset) {
            Carbon::setTestNow($baseTime->copy()->addMinutes($minutesOffset));
            $this->get('/dashboard')->assertOk();
            $this->assertSame($baseTime->timestamp, session(EnforceSessionSecurity::SESSION_STARTED_KEY));
            $this->assertSame($baseTime->copy()->addMinutes($minutesOffset)->timestamp, session(EnforceSessionSecurity::SESSION_LAST_ACTIVE_KEY));
        }

        // Cross 12-hour absolute cap (+721 minutes total, only 11 minutes idle!)
        Event::fake([UserSessionTerminated::class]);
        Carbon::setTestNow($baseTime->copy()->addMinutes(721));

        $webResponse = $this->get('/dashboard');
        $webResponse->assertRedirect(route('login'));
        $webResponse->assertSessionHas('error');
        $this->assertGuest();

        Event::assertDispatched(UserSessionTerminated::class, function (UserSessionTerminated $event): bool {
            return $event->user->id === $this->officeAssistant->id
                && $event->reason === UserSessionTerminated::REASON_ABSOLUTE_TIMEOUT;
        });

        // Verify AJAX endpoint receives clean 401 JSON on absolute 12h expiry
        $secondBase = Carbon::create(2026, 12, 6, 8, 0, 0);
        Carbon::setTestNow($secondBase);

        $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ])->assertRedirect();

        foreach ([90, 180, 270, 360, 450, 540, 630, 710] as $minutesOffset) {
            Carbon::setTestNow($secondBase->copy()->addMinutes($minutesOffset));
            $this->get('/dashboard')->assertOk();
        }

        Event::fake([UserSessionTerminated::class]);
        Carbon::setTestNow($secondBase->copy()->addMinutes(721));

        $this->getJson('/ajax/students')
            ->assertStatus(401)
            ->assertJson([
                'status'  => 'error',
                'success' => false,
                'code'    => 'session_expired',
            ]);
        $this->assertGuest();

        Event::assertDispatched(UserSessionTerminated::class, function (UserSessionTerminated $event): bool {
            return $event->user->id === $this->officeAssistant->id
                && $event->reason === UserSessionTerminated::REASON_ABSOLUTE_TIMEOUT;
        });
    }

    /**
     * Test 2: Real 2-hour idle timeout is immune to 30s background biometric device-status
     * polling, while genuine interactive requests DO refresh the idle clock.
     */
    public function test_two_hour_idle_timeout_immune_to_device_polling_and_refreshed_by_real_activity(): void
    {
        $start = Carbon::create(2026, 12, 5, 9, 0, 0);
        Carbon::setTestNow($start);

        // Login as Office Assistant (holds `dashboard.device_status`)
        $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ])->assertRedirect();

        $initialLastActive = (int) session(EnforceSessionSecurity::SESSION_LAST_ACTIVE_KEY);
        $this->assertSame($start->timestamp, $initialLastActive);

        // Repeatedly poll /ajax/attendance/device-status up to +115 minutes -> MUST NOT reset idle timer
        foreach ([30, 60, 90, 115] as $minutes) {
            Carbon::setTestNow($start->copy()->addMinutes($minutes));
            $this->getJson('/ajax/attendance/device-status')->assertOk();
            $this->assertSame(
                $initialLastActive,
                (int) session(EnforceSessionSecurity::SESSION_LAST_ACTIVE_KEY),
                'Background device-status polling must never refresh macs_last_active_at.'
            );
        }

        // Cross 2-hour real idle threshold (+121 minutes) -> even the poller receives 401 and terminates session
        Event::fake([UserSessionTerminated::class]);
        Carbon::setTestNow($start->copy()->addMinutes(121));

        $this->getJson('/ajax/attendance/device-status')
            ->assertStatus(401)
            ->assertJson([
                'status'  => 'error',
                'success' => false,
                'code'    => 'session_expired',
            ]);
        $this->assertGuest();

        Event::assertDispatched(UserSessionTerminated::class, function (UserSessionTerminated $event): bool {
            return $event->user->id === $this->officeAssistant->id
                && $event->reason === UserSessionTerminated::REASON_IDLE_TIMEOUT;
        });

        // Part B: Genuine interactive request at +90m DOES refresh idle window, keeping session alive at +150m
        $secondStart = Carbon::create(2026, 12, 5, 12, 0, 0);
        Carbon::setTestNow($secondStart);

        $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ])->assertRedirect();

        Carbon::setTestNow($secondStart->copy()->addMinutes(90));
        $this->get('/dashboard')->assertOk();
        $this->assertSame(
            $secondStart->copy()->addMinutes(90)->timestamp,
            (int) session(EnforceSessionSecurity::SESSION_LAST_ACTIVE_KEY)
        );

        // At +150m from login (only 60m since interactive request), session remains valid
        Carbon::setTestNow($secondStart->copy()->addMinutes(150));
        $this->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($this->officeAssistant);
    }

    /**
     * Test 3: Remember Me is disabled in UI and server-side (even against forged POST remember=1),
     * and public /register endpoints are cleanly blocked.
     */
    public function test_remember_me_disabled_server_side_and_ui_and_register_blocked(): void
    {
        $this->assertFalse((bool) config('tyro-login.features.remember_me'));
        $this->assertFalse((bool) config('tyro-login.registration.enabled'));

        // Login page omits Remember Me checkbox and registration links
        $loginHtml = $this->get('/login')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('name="remember"', $loginHtml);
        $this->assertStringNotContainsString('Keep me signed in', $loginHtml);
        $this->assertStringNotContainsString('/register', $loginHtml);

        // Forged POST /login with remember=1 MUST NOT set remember_web_* cookie or remember_token
        $loginResponse = $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
            'remember' => '1',
        ]);

        $loginResponse->assertRedirect();
        $this->assertAuthenticatedAs($this->officeAssistant);

        foreach ($loginResponse->headers->getCookies() as $cookie) {
            $this->assertFalse(
                str_starts_with($cookie->getName(), 'remember_web_'),
                'Forged remember=1 must never issue a long-lived remember_web_* cookie.'
            );
        }

        $this->assertNull($this->officeAssistant->fresh()->remember_token);

        // Logout so guest routes can be tested cleanly
        $this->post('/logout')->assertRedirect();
        $this->assertGuest();

        // Public registration GET and POST are blocked cleanly (403 or 404)
        $getRegisterStatus = $this->get('/register')->getStatusCode();
        $this->assertContains($getRegisterStatus, [403, 404]);

        $postRegisterStatus = $this->post('/register', [
            'name'                  => 'Rogue User',
            'email'                 => 'rogue.signup@macsschool.edu.bd',
            'password'              => 'RoguePass123!',
            'password_confirmation' => 'RoguePass123!',
        ])->getStatusCode();
        $this->assertContains($postRegisterStatus, [403, 404]);

        $this->assertDatabaseMissing('users', [
            'email' => 'rogue.signup@macsschool.edu.bd',
        ]);
    }

    /**
     * Test 4: Suspended users are blocked at POST /login AND kicked out immediately
     * from any already-authenticated Web or AJAX session.
     */
    public function test_suspended_user_blocked_on_login_and_kicked_out_from_active_session(): void
    {
        // Part A: Suspended user cannot establish a session via POST /login
        $suspendedUser = $this->createUserWithRole(
            'Suspended Staff',
            'suspended.login@macsschool.edu.bd',
            $this->officeAssistantRole
        );
        $suspendedUser->suspend('Policy violation');

        $this->from('/login')
            ->post('/login', [
                'email'    => $suspendedUser->email,
                'password' => 'Password123!',
            ])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        // Part B: Active session Web kickout when user is suspended mid-session
        $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ])->assertRedirect();
        $this->get('/dashboard')->assertOk();

        // Suspend directly in DB while session is active
        DB::table('users')
            ->where('id', $this->officeAssistant->id)
            ->update(['suspended_at' => now()]);

        Event::fake([UserSessionTerminated::class]);

        $kickWeb = $this->get('/dashboard');
        $kickWeb->assertRedirect(route('login'));
        $kickWeb->assertSessionHas('error');
        $this->assertGuest();

        Event::assertDispatched(UserSessionTerminated::class, function (UserSessionTerminated $event): bool {
            return $event->user->id === $this->officeAssistant->id
                && $event->reason === UserSessionTerminated::REASON_SUSPENDED;
        });

        // Part C: Active session AJAX kickout returns 403 JSON and logs user out
        $activeAjaxUser = $this->createUserWithRole(
            'Ajax Staff',
            'ajax.suspended@macsschool.edu.bd',
            $this->officeAssistantRole
        );

        $this->post('/login', [
            'email'    => $activeAjaxUser->email,
            'password' => 'Password123!',
        ])->assertRedirect();
        $this->getJson('/ajax/students')->assertOk();

        DB::table('users')
            ->where('id', $activeAjaxUser->id)
            ->update(['suspended_at' => now()]);

        Event::fake([UserSessionTerminated::class]);

        $this->getJson('/ajax/students')
            ->assertStatus(403)
            ->assertJson([
                'status'  => 'error',
                'success' => false,
                'code'    => 'account_suspended',
            ]);
        $this->assertGuest();

        Event::assertDispatched(UserSessionTerminated::class, function (UserSessionTerminated $event) use ($activeAjaxUser): bool {
            return $event->user->id === $activeAjaxUser->id
                && $event->reason === UserSessionTerminated::REASON_SUSPENDED;
        });
    }

    /**
     * Test 5: Impersonation is strictly Super Admin only, forbids impersonating Super Admins /
     * protected accounts / suspended accounts / self, and cleanly supports leave-impersonation.
     */
    public function test_impersonation_lockdown_and_safe_super_admin_flow(): void
    {
        // Admin is blocked from impersonating Super Admin or lower-tier staff
        $this->actingAs($this->admin)
            ->post(route('tyro-dashboard.users.login-as', $this->superAdmin->id))
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->post(route('tyro-dashboard.users.login-as', $this->officeAssistant->id))
            ->assertStatus(403);

        // Leave-impersonation without an active impersonator_id is blocked (403)
        $this->actingAs($this->admin)
            ->post(route('tyro-dashboard.leave-impersonation'))
            ->assertStatus(403);

        // Super Admin cannot impersonate self, another Super Admin, or a suspended user
        $this->actingAs($this->superAdmin)
            ->post(route('tyro-dashboard.users.login-as', $this->superAdmin->id))
            ->assertStatus(403);

        $this->actingAs($this->superAdmin)
            ->post(route('tyro-dashboard.users.login-as', $this->secondarySuperAdmin->id))
            ->assertStatus(403);

        $this->actingAs($this->secondarySuperAdmin)
            ->post(route('tyro-dashboard.users.login-as', $this->superAdmin->id))
            ->assertStatus(403);

        $suspendedTarget = $this->createUserWithRole(
            'Suspended Target',
            'suspended.target@macsschool.edu.bd',
            $this->officeAssistantRole
        );
        $suspendedTarget->suspend('Suspended');

        $this->actingAs($this->superAdmin)
            ->post(route('tyro-dashboard.users.login-as', $suspendedTarget->id))
            ->assertStatus(403);

        // Super Admin CAN impersonate an active lower-tier user and cleanly return via leave-impersonation
        $this->actingAs($this->superAdmin)
            ->post(route('tyro-dashboard.users.login-as', $this->officeAssistant->id))
            ->assertRedirect(route('tyro-dashboard.index'));

        $this->assertAuthenticatedAs($this->officeAssistant);
        $this->assertSame($this->superAdmin->id, (int) session('impersonator_id'));
        $this->assertNotNull(session(EnforceSessionSecurity::SESSION_STARTED_KEY));

        // While impersonating Office Assistant, Super Admin can leave impersonation cleanly
        $this->post(route('tyro-dashboard.leave-impersonation'))
            ->assertRedirect(route('tyro-dashboard.users.index'));

        $this->assertAuthenticatedAs($this->superAdmin);
        $this->assertNull(session('impersonator_id'));
    }

    /**
     * Test 6: Legacy Tyro Audit Logs are Super Admin read-only, and ALL deletion/flush endpoints
     * are permanently immutable (403) for both Admin and Super Admin.
     */
    public function test_legacy_audit_logs_are_immutable_and_super_admin_only(): void
    {
        $auditLog = AuditLog::create([
            'user_id'        => $this->superAdmin->id,
            'event'          => 'security.baseline',
            'auditable_type' => User::class,
            'auditable_id'   => $this->officeAssistant->id,
            'old_values'     => ['status' => 'active'],
            'new_values'     => ['status' => 'verified'],
            'metadata'       => ['ip' => '127.0.0.1'],
        ]);

        // Regular Admin is blocked from viewing legacy /admin/audits
        $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.audits.index'))
            ->assertStatus(403);

        // Super Admin CAN view read-only /admin/audits without destructive delete/flush buttons
        $auditHtml = $this->actingAs($this->superAdmin)
            ->get(route('tyro-dashboard.audits.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Flush All Logs', $auditHtml);
        $this->assertStringNotContainsString('Delete Selected', $auditHtml);

        // BOTH Admin and Super Admin receive 403 on flush, bulk-delete, and destroy
        foreach ([$this->admin, $this->superAdmin] as $actor) {
            $this->actingAs($actor)
                ->delete(route('tyro-dashboard.audits.flush'))
                ->assertStatus(403);

            $this->actingAs($actor)
                ->post(route('tyro-dashboard.audits.bulk-destroy'), [
                    'selected_ids' => [$auditLog->id],
                ])
                ->assertStatus(403);

            $this->actingAs($actor)
                ->delete(route('tyro-dashboard.audits.destroy', $auditLog->id))
                ->assertStatus(403);
        }

        // Confirm audit entry remains 100% intact in DB
        $this->assertDatabaseHas(config('tyro.tables.audit_logs', 'tyro_audit_logs'), [
            'id'    => $auditLog->id,
            'event' => 'security.baseline',
        ]);
    }

    /**
     * Test 7: /admin/users renders Login As strictly for Super Admin on eligible active
     * non-Super-Admin rows, hides it from Admin, and displays the Return to Super Admin
     * impersonation banner across pages when impersonating a Teacher and Staffs account.
     */
    public function test_users_page_renders_login_as_only_for_super_admin_and_displays_impersonation_banner(): void
    {
        $teacherRole = Role::where('slug', 'teacher')->firstOrFail();
        $teacherUser = $this->createUserWithRole('Class Teacher', 'teacher.ui@macsschool.edu.bd', $teacherRole);

        $suspendedStaff = $this->createUserWithRole('Suspended Staff', 'suspended.ui@macsschool.edu.bd', $this->officeAssistantRole);
        $suspendedStaff->suspend('Inactive account');

        // 1. Super Admin sees Login As for active Admin, Office Assistant, and Teacher rows,
        //    and NEVER for protected Super Admin, secondary Super Admin, or suspended users.
        $superHtml = $this->actingAs($this->superAdmin)
            ->get(route('tyro-dashboard.users.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(route('tyro-dashboard.users.login-as', $this->admin->id), $superHtml);
        $this->assertStringContainsString(route('tyro-dashboard.users.login-as', $this->officeAssistant->id), $superHtml);
        $this->assertStringContainsString(route('tyro-dashboard.users.login-as', $teacherUser->id), $superHtml);
        $this->assertStringContainsString('Login As', $superHtml);

        $this->assertStringNotContainsString(route('tyro-dashboard.users.login-as', $this->superAdmin->id), $superHtml);
        $this->assertStringNotContainsString(route('tyro-dashboard.users.login-as', $this->secondarySuperAdmin->id), $superHtml);
        $this->assertStringNotContainsString(route('tyro-dashboard.users.login-as', $suspendedStaff->id), $superHtml);

        // 2. Regular Admin NEVER sees Login As for any row
        $adminHtml = $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.users.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('/login-as', $adminHtml);
        $this->assertStringNotContainsString('Login As', $adminHtml);

        // 3. Super Admin impersonates Teacher and Staffs -> /dashboard renders visible Return to Super Admin banner
        $this->actingAs($this->superAdmin)
            ->post(route('tyro-dashboard.users.login-as', $teacherUser->id))
            ->assertRedirect(route('tyro-dashboard.index'));

        $this->assertAuthenticatedAs($teacherUser);

        $impersonatedDashHtml = $this->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="impersonation-banner"', $impersonatedDashHtml);
        $this->assertStringContainsString('Impersonation Mode', $impersonatedDashHtml);
        $this->assertStringContainsString('Return to Super Admin', $impersonatedDashHtml);
        $this->assertStringContainsString(route('tyro-dashboard.leave-impersonation'), $impersonatedDashHtml);
        $this->assertStringContainsString($teacherUser->name, $impersonatedDashHtml);
    }
}
