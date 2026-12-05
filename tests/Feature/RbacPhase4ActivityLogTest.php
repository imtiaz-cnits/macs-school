<?php

namespace Tests\Feature;

use App\Events\UserSessionTerminated;
use App\Models\Branch;
use App\Models\FeeCategory;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\AccessControlService;
use Carbon\Carbon;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class RbacPhase4ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $admin;
    protected User $accountManager;
    protected User $officeAssistant;
    protected User $teacher;

    protected Role $superAdminRole;
    protected Role $adminRole;
    protected Role $accountManagerRole;
    protected Role $officeAssistantRole;
    protected Role $teacherRole;

    protected function setUp(): void
    {
        parent::setUp();

        (new RbacCatalogSeeder())->run();

        $this->superAdminRole      = Role::where('slug', 'super-admin')->firstOrFail();
        $this->adminRole           = Role::where('slug', 'admin')->firstOrFail();
        $this->accountManagerRole  = Role::where('slug', 'account-manager')->firstOrFail();
        $this->officeAssistantRole = Role::where('slug', 'office-assistant')->firstOrFail();
        $this->teacherRole         = Role::where('slug', 'teacher')->firstOrFail();

        $this->superAdmin = $this->createUserWithRole('Imtiaz Ahmed', 'imtiaz@macsschool.edu.bd', $this->superAdminRole);
        $this->admin = $this->createUserWithRole('School Admin', 'admin.p4@macsschool.edu.bd', $this->adminRole);
        $this->accountManager = $this->createUserWithRole('Account Manager', 'accounts.p4@macsschool.edu.bd', $this->accountManagerRole);
        $this->officeAssistant = $this->createUserWithRole('Office Assistant', 'office.p4@macsschool.edu.bd', $this->officeAssistantRole);
        $this->teacher = $this->createUserWithRole('Classroom Teacher', 'teacher.p4@macsschool.edu.bd', $this->teacherRole);

        app(AccessControlService::class)->forgetAllCache();
        DB::table('user_activity_logs')->delete();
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
     * Test 1: Auth lifecycle logging captures login, failed login (never leaking password),
     * logout, and session termination events cleanly without duplicate logout noise.
     */
    public function test_auth_lifecycle_logging_captures_login_failed_logout_and_session_termination(): void
    {
        // 1. Failed login attempt — must log attempted_email and NEVER submitted password
        $wrongPassword = 'SuperSecretWrongPassword!987';
        $this->from('/login')
            ->post('/login', [
                'email'    => $this->officeAssistant->email,
                'password' => $wrongPassword,
            ])
            ->assertRedirect('/login');

        $failedLog = UserActivityLog::where('event_type', 'auth.login_failed')->latest('id')->first();
        $this->assertNotNull($failedLog);
        $this->assertSame('Auth', $failedLog->module);
        $this->assertSame($this->officeAssistant->email, $failedLog->new_values['attempted_email'] ?? null);

        $serializedAll = UserActivityLog::all()->toJson();
        $this->assertStringNotContainsString($wrongPassword, $serializedAll);

        // 2. Successful sign-in and sign-out
        $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ])->assertRedirect();

        $loginLog = UserActivityLog::where('event_type', 'auth.login')->latest('id')->first();
        $this->assertNotNull($loginLog);
        $this->assertSame($this->officeAssistant->id, $loginLog->actor_user_id);
        $this->assertSame($this->officeAssistant->email, $loginLog->actor_email_snapshot);
        $this->assertNotEmpty($loginLog->ip_address);

        $this->post('/logout')->assertRedirect();

        $logoutLog = UserActivityLog::where('event_type', 'auth.logout')->latest('id')->first();
        $this->assertNotNull($logoutLog);
        $this->assertSame($this->officeAssistant->id, $logoutLog->actor_user_id);

        // 3. Forced idle timeout termination records auth.session_expired WITHOUT duplicate auth.logout
        $logoutCountBefore = UserActivityLog::where('event_type', 'auth.logout')->count();
        $start = Carbon::create(2026, 12, 5, 10, 0, 0);
        Carbon::setTestNow($start);

        $this->post('/login', [
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ])->assertRedirect();

        Carbon::setTestNow($start->copy()->addMinutes(125));
        $this->get('/dashboard')->assertRedirect(route('login'));

        $expiredLog = UserActivityLog::where('event_type', 'auth.session_expired')->latest('id')->first();
        $this->assertNotNull($expiredLog);
        $this->assertSame('idle_timeout', $expiredLog->new_values['reason'] ?? null);
        $this->assertSame($logoutCountBefore, UserActivityLog::where('event_type', 'auth.logout')->count());

        // 4. Direct UserSessionTerminated events for absolute_timeout & suspended
        UserSessionTerminated::dispatch(
            $this->admin,
            UserSessionTerminated::REASON_ABSOLUTE_TIMEOUT,
            '10.20.30.40',
            'MACS-Test-Agent/1.0'
        );
        UserSessionTerminated::dispatch(
            $this->teacher,
            UserSessionTerminated::REASON_SUSPENDED,
            '10.20.30.41',
            'MACS-Test-Agent/2.0'
        );

        $absLog = UserActivityLog::where('event_type', 'auth.session_expired')
            ->where('actor_user_id', $this->admin->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($absLog);
        $this->assertSame('absolute_timeout', $absLog->new_values['reason'] ?? null);
        $this->assertSame('10.20.30.40', $absLog->ip_address);
        $this->assertSame('MACS-Test-Agent/1.0', $absLog->user_agent);

        $suspLog = UserActivityLog::where('event_type', 'auth.session_suspended')
            ->where('actor_user_id', $this->teacher->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($suspLog);
        $this->assertSame('suspended', $suspLog->new_values['reason'] ?? null);
        $this->assertSame('10.20.30.41', $suspLog->ip_address);
    }

    /**
     * Test 2: Model CRUD diffs, secret redaction, noise suppression on timestamp/secret-only saves,
     * and DB::afterCommit() rollback safety (zero phantom rows).
     */
    public function test_model_crud_diffs_secret_redaction_noise_suppression_and_rollback_safety(): void
    {
        $this->actingAs($this->admin);

        // Create -> Update -> Delete tracked model (`Branch`)
        $branch = Branch::create([
            'branch_name' => 'Jalalpur Primary',
            'user_id'     => $this->admin->id,
        ]);

        $createdLog = UserActivityLog::where('event_type', 'model.created')
            ->where('subject_type', Branch::class)
            ->where('subject_id', $branch->id)
            ->first();
        $this->assertNotNull($createdLog);
        $this->assertSame('Academic', $createdLog->module);
        $this->assertSame($this->admin->id, $createdLog->actor_user_id);
        $this->assertNull($createdLog->old_values);
        $this->assertSame('Jalalpur Primary', $createdLog->new_values['branch_name'] ?? null);

        $branch->update(['branch_name' => 'Jalalpur Senior Campus']);

        $updatedLog = UserActivityLog::where('event_type', 'model.updated')
            ->where('subject_type', Branch::class)
            ->where('subject_id', $branch->id)
            ->first();
        $this->assertNotNull($updatedLog);
        $this->assertSame(['branch_name' => 'Jalalpur Primary'], $updatedLog->old_values);
        $this->assertSame(['branch_name' => 'Jalalpur Senior Campus'], $updatedLog->new_values);
        $this->assertSame(['branch_name'], $updatedLog->changed_fields);

        $branchId = $branch->id;
        $branch->delete();

        $deletedLog = UserActivityLog::where('event_type', 'model.deleted')
            ->where('subject_type', Branch::class)
            ->where('subject_id', $branchId)
            ->first();
        $this->assertNotNull($deletedLog);
        $this->assertSame('Jalalpur Senior Campus', $deletedLog->old_values['branch_name'] ?? null);
        $this->assertNull($deletedLog->new_values);

        // Secret redaction & noise suppression on User model
        $countBeforeSecrets = UserActivityLog::count();

        $this->officeAssistant->forceFill([
            'password'       => Hash::make('TopSecretPassword!555'),
            'remember_token' => 'secret_token_xyz',
        ])->save();

        // Purely updating password / remember_token MUST write 0 noisy rows
        $this->assertSame($countBeforeSecrets, UserActivityLog::count());

        // Touching updated_at alone MUST write 0 noisy rows
        $this->officeAssistant->touch();
        $this->assertSame($countBeforeSecrets, UserActivityLog::count());

        // Mixed update (name + password) logs ONLY `name` and redacts `password`
        $this->officeAssistant->forceFill([
            'name'     => 'Updated Front Office',
            'password' => Hash::make('AnotherSecret!777'),
        ])->save();

        $userUpdateLog = UserActivityLog::where('event_type', 'model.updated')
            ->where('subject_type', User::class)
            ->where('subject_id', $this->officeAssistant->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($userUpdateLog);
        $this->assertSame(['name'], $userUpdateLog->changed_fields);
        $this->assertArrayNotHasKey('password', $userUpdateLog->old_values ?? []);
        $this->assertArrayNotHasKey('password', $userUpdateLog->new_values ?? []);
        $this->assertSame('Office Assistant', $userUpdateLog->old_values['name'] ?? null);
        $this->assertSame('Updated Front Office', $userUpdateLog->new_values['name'] ?? null);

        // Rollback safety: rolled-back DB::transaction() writes ZERO phantom activity rows
        $countBeforeRollback = UserActivityLog::count();

        try {
            DB::transaction(function (): void {
                Branch::create([
                    'branch_name' => 'Phantom Rolled Back Branch',
                    'user_id'     => $this->admin->id,
                ]);

                throw new RuntimeException('Intentional rollback to test afterCommit safety');
            });
        } catch (RuntimeException) {
            // Expected rollback
        }

        $this->assertDatabaseMissing('branches', ['branch_name' => 'Phantom Rolled Back Branch']);
        $this->assertSame(
            $countBeforeRollback,
            UserActivityLog::count(),
            'Rolled-back transactions must never create phantom user_activity_logs entries.'
        );
    }

    /**
     * Test 3: Operational RBAC actions (role matrix, per-user overrides) and Super Admin
     * impersonation preserve full actor + impersonator audit trails.
     */
    public function test_operational_rbac_and_impersonation_audit_logging(): void
    {
        $promotionPriv = Privilege::where('slug', 'students.promotion')->firstOrFail();
        $resultsPriv   = Privilege::where('slug', 'results.view')->firstOrFail();

        // 1. Role permission matrix update
        $officePrivIds = $this->officeAssistantRole->privileges()->pluck('privileges.id')->map(fn ($id) => (int) $id)->all();
        $updatedPrivIds = array_values(array_unique(array_merge($officePrivIds, [(int) $promotionPriv->id])));

        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.roles.permissions.update', $this->officeAssistantRole->id), [
                'privilege_ids' => $updatedPrivIds,
            ])
            ->assertOk();

        $roleLog = UserActivityLog::where('event_type', 'action.role_permissions_updated')->latest('id')->first();
        $this->assertNotNull($roleLog);
        $this->assertSame('RBAC', $roleLog->module);
        $this->assertContains('students.promotion', $roleLog->new_values['added'] ?? []);

        // 2. Per-user override update
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.users.overrides.update', $this->teacher->id), [
                'overrides' => [(string) $resultsPriv->id => 'allow'],
            ])
            ->assertOk();

        $overrideLog = UserActivityLog::where('event_type', 'action.user_overrides_updated')->latest('id')->first();
        $this->assertNotNull($overrideLog);
        $this->assertSame('RBAC', $overrideLog->module);
        $this->assertSame('allow', $overrideLog->new_values['results.view'] ?? null);

        // 3. Impersonation start -> action performed while impersonating -> impersonation stop
        $this->actingAs($this->superAdmin)
            ->post(route('tyro-dashboard.users.login-as', $this->officeAssistant->id))
            ->assertRedirect(route('tyro-dashboard.index'));

        $impStartLog = UserActivityLog::where('event_type', 'auth.impersonation_started')->latest('id')->first();
        $this->assertNotNull($impStartLog);
        $this->assertSame($this->superAdmin->id, $impStartLog->actor_user_id);
        $this->assertSame($this->officeAssistant->id, $impStartLog->subject_id);

        // While impersonating Office Assistant, create a FeeCategory directly in-session
        $category = FeeCategory::create([
            'name'        => 'Impersonated Activity Fee',
            'description' => 'Audit test',
            'status'      => 'Active',
            'user_id'     => $this->officeAssistant->id,
        ]);

        $impersonatedActionLog = UserActivityLog::where('event_type', 'model.created')
            ->where('subject_type', FeeCategory::class)
            ->where('subject_id', $category->id)
            ->first();
        $this->assertNotNull($impersonatedActionLog);
        $this->assertSame($this->officeAssistant->id, $impersonatedActionLog->actor_user_id);
        $this->assertSame($this->superAdmin->id, $impersonatedActionLog->impersonator_user_id);

        // Leave impersonation
        $this->post(route('tyro-dashboard.leave-impersonation'))
            ->assertRedirect(route('tyro-dashboard.users.index'));

        $impStopLog = UserActivityLog::where('event_type', 'auth.impersonation_stopped')->latest('id')->first();
        $this->assertNotNull($impStopLog);
        $this->assertSame($this->superAdmin->id, $impStopLog->actor_user_id);
        $this->assertSame($this->officeAssistant->id, $impStopLog->subject_id);
    }

    /**
     * Test 4: Strict Super-Admin-only access on UI/Diff/CSV endpoints, sidebar visibility gating,
     * CSV formula-injection neutralization, and strict UserActivityLog model immutability.
     */
    public function test_super_admin_only_access_sidebar_visibility_csv_neutralization_and_immutability(): void
    {
        $seededLog = UserActivityLog::create([
            'actor_user_id'        => $this->admin->id,
            'actor_name_snapshot'  => '+EvilActor',
            'actor_email_snapshot' => $this->admin->email,
            'actor_role_snapshot'  => 'Admin',
            'event_type'           => 'model.updated',
            'module'               => 'Students',
            'subject_type'         => Branch::class,
            'subject_id'           => 99,
            'subject_label'        => 'Branch #99',
            'description'          => '=CMD|" /C calc"!A0',
            'old_values'           => ['branch_name' => 'Old Name'],
            'new_values'           => ['branch_name' => 'New Name'],
            'changed_fields'       => ['branch_name'],
            'ip_address'           => '127.0.0.1',
            'request_method'       => 'PUT',
            'request_url'          => 'http://localhost/ajax/branches/99',
        ]);

        // Super Admin: 200 on index, JSON diff show, and CSV export + sees sidebar link
        $superIndexHtml = $this->actingAs($this->superAdmin)
            ->get(route('admin.activity_logs.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('User Activity Logs', $superIndexHtml);
        $this->assertStringContainsString('Immutable Audit Trail', $superIndexHtml);

        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.activity_logs.show', $seededLog->id))
            ->assertOk()
            ->assertJson([
                'status'  => 'success',
                'success' => true,
                'log'     => [
                    'id'         => $seededLog->id,
                    'event_type' => 'model.updated',
                    'module'     => 'Students',
                ],
            ])
            ->assertJsonPath('log.diff_rows.0.field', 'branch_name')
            ->assertJsonPath('log.diff_rows.0.old', 'Old Name')
            ->assertJsonPath('log.diff_rows.0.new', 'New Name');

        $csvResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.activity_logs.export'))
            ->assertOk();
        $csvContent = $csvResponse->streamedContent();

        $this->assertStringContainsString("'+EvilActor", $csvContent);
        $this->assertStringContainsString("'=CMD", $csvContent);

        // All non-Super-Admin roles receive 403 on all 3 endpoints AND do NOT see sidebar link
        foreach ([$this->admin, $this->accountManager, $this->officeAssistant, $this->teacher] as $actor) {
            $this->actingAs($actor)->get(route('admin.activity_logs.index'))->assertStatus(403);
            $this->actingAs($actor)->getJson(route('admin.activity_logs.show', $seededLog->id))->assertStatus(403);
            $this->actingAs($actor)->get(route('admin.activity_logs.export'))->assertStatus(403);

            $dashHtml = $this->actingAs($actor)->get('/dashboard')->assertOk()->getContent();
            $this->assertStringNotContainsString('User Activity Logs', $dashHtml);
        }

        // Immutability check: UserActivityLog still throws LogicException on update() & delete()
        try {
            $seededLog->update(['description' => 'Tampered']);
            $this->fail('UserActivityLog::update() must throw LogicException.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        try {
            $seededLog->delete();
            $this->fail('UserActivityLog::delete() must throw LogicException.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }
    }
}
