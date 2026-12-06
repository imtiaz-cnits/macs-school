<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use App\Models\UserPrivilegeOverride;
use App\Services\AccessControlService;
use App\Services\AdmissionCollectionService;
use App\Services\AdmissionInvoiceService;
use App\Services\FeeGenerationService;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RbacPhase2EnforcementTest extends TestCase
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

        $this->superAdmin = $this->createUserWithRole(
            'Imtiaz Ahmed',
            'imtiaz@macsschool.edu.bd',
            $this->superAdminRole
        );

        $this->admin = $this->createUserWithRole(
            'School Admin',
            'admin.phase2@macsschool.edu.bd',
            $this->adminRole
        );

        $this->accountManager = $this->createUserWithRole(
            'Chief Accountant',
            'accounts.phase2@macsschool.edu.bd',
            $this->accountManagerRole
        );

        $this->officeAssistant = $this->createUserWithRole(
            'Front Office',
            'office.phase2@macsschool.edu.bd',
            $this->officeAssistantRole
        );

        $this->teacher = $this->createUserWithRole(
            'Senior Teacher',
            'teacher.phase2@macsschool.edu.bd',
            $this->teacherRole
        );

        app(AccessControlService::class)->forgetAllCache();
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
     * Test 1: 5-tier role route enforcement across both Web routes (MACS 403 view)
     * and AJAX routes (403 JSON), plus suspended-account lockout.
     */
    public function test_five_tier_role_route_enforcement_for_web_and_ajax(): void
    {
        // All 5 canonical tiers can access /dashboard
        foreach ([$this->superAdmin, $this->admin, $this->accountManager, $this->officeAssistant, $this->teacher] as $actor) {
            $this->actingAs($actor)
                ->get('/dashboard')
                ->assertOk();
        }

        // Teacher & Staffs: permitted academic routes vs blocked finance/admin/device routes
        $this->actingAs($this->teacher)->get('/attendance')->assertOk();
        $this->actingAs($this->teacher)->get('/marks')->assertOk();
        $this->actingAs($this->teacher)->getJson('/ajax/students')->assertOk();

        $this->actingAs($this->teacher)
            ->get('/fees/collection')
            ->assertStatus(403)
            ->assertSee('Access Restricted');

        $this->actingAs($this->teacher)->get('/admin/users')->assertStatus(403);
        $this->actingAs($this->teacher)->get('/admin/roles')->assertStatus(403);

        $this->actingAs($this->teacher)
            ->postJson('/ajax/students', ['student_name' => 'Unauthorized Student'])
            ->assertStatus(403)
            ->assertJson(['success' => false, 'status' => 'error']);

        $this->actingAs($this->teacher)
            ->getJson('/ajax/inventory/items')
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->actingAs($this->teacher)
            ->getJson('/ajax/attendance/device-status')
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Office Assistant: permitted student/attendance/device routes vs blocked finance/admin routes
        $this->actingAs($this->officeAssistant)->get('/students')->assertOk();
        $this->actingAs($this->officeAssistant)->get('/student/admission')->assertOk();
        $this->actingAs($this->officeAssistant)->get('/attendance')->assertOk();
        $this->actingAs($this->officeAssistant)->getJson('/ajax/attendance/device-status')->assertOk();

        $this->actingAs($this->officeAssistant)->get('/fees/collection')->assertStatus(403);
        $this->actingAs($this->officeAssistant)->get('/accounts/reports/class-wise')->assertStatus(403);
        $this->actingAs($this->officeAssistant)->get('/admin/users')->assertStatus(403);
        $this->actingAs($this->officeAssistant)
            ->postJson('/fees/payments/99999/reverse', ['reason' => 'Not permitted'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Account Manager: permitted finance/reports routes vs blocked promotion/reversal/admin/device routes
        $this->actingAs($this->accountManager)->get('/fees/collection')->assertOk();
        $this->actingAs($this->accountManager)->get('/fees/setup')->assertOk();
        $this->actingAs($this->accountManager)->get('/accounts/reports/class-wise')->assertOk();
        $this->actingAs($this->accountManager)->get('/fees/admission-reports')->assertOk();

        $this->actingAs($this->accountManager)->get('/student/promotion')->assertStatus(403);
        $this->actingAs($this->accountManager)->get('/admin/roles')->assertStatus(403);
        $this->actingAs($this->accountManager)->get('/admin/users')->assertStatus(403);
        $this->actingAs($this->accountManager)
            ->postJson('/fees/payments/99999/reverse', ['reason' => 'Account manager reversal blocked'])
            ->assertStatus(403)
            ->assertJson(['success' => false]);
        $this->actingAs($this->accountManager)
            ->getJson('/ajax/attendance/device-status')
            ->assertStatus(403);

        // Admin & Super Admin: can open Administration screens
        $this->actingAs($this->admin)->get('/admin/users')->assertOk();
        $this->actingAs($this->admin)->get('/admin/roles')->assertOk();
        $this->actingAs($this->superAdmin)->get('/admin/users')->assertOk();
        $this->actingAs($this->superAdmin)->get('/admin/roles')->assertOk();

        // Suspended account is blocked immediately even if holding Admin role
        $suspendedAdmin = $this->createUserWithRole('Suspended Admin', 'suspended@macsschool.edu.bd', $this->adminRole);
        $suspendedAdmin->forceFill(['suspended_at' => now()])->save();

        $this->actingAs($suspendedAdmin)->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs($suspendedAdmin)->getJson('/ajax/students')->assertStatus(403);
    }

    /**
     * Test 2: Sidebar and Topbar permission gating hides unauthorized menus and
     * prevents unauthorized roles from polling `/ajax/attendance/device-status`.
     */
    public function test_sidebar_and_topbar_permission_gating_across_roles(): void
    {
        // Account Manager dashboard HTML
        $accountHtml = $this->actingAs($this->accountManager)
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Accounts & Finance', $accountHtml);
        $this->assertStringContainsString('Collect Fees', $accountHtml);
        $this->assertStringContainsString('Class-wise Financial Report', $accountHtml);
        $this->assertStringNotContainsString('Student Promotion', $accountHtml);
        $this->assertStringNotContainsString('Roles & Access', $accountHtml);
        $this->assertStringNotContainsString('Stock Inventory', $accountHtml);
        $this->assertStringNotContainsString('/ajax/attendance/device-status', $accountHtml);
        $this->assertStringNotContainsString('Checking Machine...', $accountHtml);

        // Office Assistant dashboard HTML
        $officeHtml = $this->actingAs($this->officeAssistant)
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Student Management', $officeHtml);
        $this->assertStringContainsString('Add New Students', $officeHtml);
        $this->assertStringContainsString('SMS Management', $officeHtml);
        $this->assertStringContainsString('Stock Inventory', $officeHtml);
        $this->assertStringContainsString('/ajax/attendance/device-status', $officeHtml);
        $this->assertStringContainsString('Checking Machine...', $officeHtml);
        $this->assertStringNotContainsString('Accounts & Finance', $officeHtml);
        $this->assertStringNotContainsString('Roles & Access', $officeHtml);

        // Teacher & Staffs dashboard HTML
        $teacherHtml = $this->actingAs($this->teacher)
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Marks Entry', $teacherHtml);
        $this->assertStringContainsString('<span>Attendance</span>', $teacherHtml);
        $this->assertStringContainsString('Class Routine', $teacherHtml);
        $this->assertStringNotContainsString('Accounts & Finance', $teacherHtml);
        $this->assertStringNotContainsString('Roles & Access', $teacherHtml);
        $this->assertStringNotContainsString('Stock Inventory', $teacherHtml);
        $this->assertStringNotContainsString('Add New Students', $teacherHtml);
        $this->assertStringNotContainsString('/ajax/attendance/device-status', $teacherHtml);
        $this->assertStringNotContainsString('Checking Machine...', $teacherHtml);

        // Admin sees Administration links and biometric status widget
        $adminHtml = $this->actingAs($this->admin)
            ->get('/dashboard')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Roles & Access', $adminHtml);
        $this->assertStringContainsString('Checking Machine...', $adminHtml);
    }

    /**
     * Test 3: Manual Role Permission Matrix toggles persist atomically and take immediate live effect.
     */
    public function test_manual_role_permission_matrix_persistence_and_immediate_live_effect(): void
    {
        $promotionPriv = Privilege::where('slug', 'students.promotion')->firstOrFail();

        // Baseline: Office Assistant cannot access Student Promotion
        $this->actingAs($this->officeAssistant)
            ->get('/student/promotion')
            ->assertStatus(403);

        // Super Admin adds `students.promotion` to Office Assistant via Roles Matrix endpoint
        $existingIds = $this->officeAssistantRole->privileges()->pluck('privileges.id')->map(fn ($id) => (int) $id)->all();
        $updatedIds = array_values(array_unique(array_merge($existingIds, [(int) $promotionPriv->id])));

        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.roles.permissions.update', $this->officeAssistantRole->id), [
                'privilege_ids' => $updatedIds,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Live effect immediately: Office Assistant can now access /student/promotion
        $this->actingAs($this->officeAssistant->fresh('roles'))
            ->get('/student/promotion')
            ->assertOk();

        // Super Admin revokes `students.promotion`
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.roles.permissions.update', $this->officeAssistantRole->id), [
                'privilege_ids' => $existingIds,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Live revocation immediately blocks Office Assistant again
        $this->actingAs($this->officeAssistant->fresh('roles'))
            ->get('/student/promotion')
            ->assertStatus(403);

        // Super Admin role itself cannot be modified or restricted
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.roles.permissions.update', $this->superAdminRole->id), [
                'privilege_ids' => [],
            ])
            ->assertStatus(403);
    }

    /**
     * Test 4: Per-user Allow and Deny manual overrides take strict precedence over role defaults.
     */
    public function test_per_user_allow_and_deny_manual_overrides_take_precedence(): void
    {
        $resultsPriv = Privilege::where('slug', 'results.view')->firstOrFail();
        $marksPriv   = Privilege::where('slug', 'marks.entry')->firstOrFail();

        // Baseline for Teacher: results.view denied (403), marks.entry allowed (200)
        $this->actingAs($this->teacher)->get('/results')->assertStatus(403);
        $this->actingAs($this->teacher)->get('/marks')->assertOk();

        // Super Admin inspects current overrides JSON
        $this->actingAs($this->superAdmin)
            ->getJson(route('admin.users.overrides.show', $this->teacher->id))
            ->assertOk()
            ->assertJson(['success' => true]);

        // Super Admin sets `results.view` => allow and `marks.entry` => deny
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.users.overrides.update', $this->teacher->id), [
                'overrides' => [
                    (string) $resultsPriv->id => 'allow',
                    (string) $marksPriv->id   => 'deny',
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'overrides_count' => 2]);

        $this->assertDatabaseHas('user_privilege_overrides', [
            'user_id'      => $this->teacher->id,
            'privilege_id' => $resultsPriv->id,
            'effect'       => UserPrivilegeOverride::EFFECT_ALLOW,
        ]);
        $this->assertDatabaseHas('user_privilege_overrides', [
            'user_id'      => $this->teacher->id,
            'privilege_id' => $marksPriv->id,
            'effect'       => UserPrivilegeOverride::EFFECT_DENY,
        ]);

        // Overrides take immediate live precedence
        $this->actingAs($this->teacher->fresh())->get('/results')->assertOk();
        $this->actingAs($this->teacher->fresh())->get('/marks')->assertStatus(403);

        // Resetting back to inherit deletes overrides and restores role baseline
        $this->actingAs($this->superAdmin)
            ->putJson(route('admin.users.overrides.update', $this->teacher->id), [
                'overrides' => [
                    (string) $resultsPriv->id => 'inherit',
                    (string) $marksPriv->id   => 'inherit',
                ],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'overrides_count' => 0]);

        $this->assertDatabaseMissing('user_privilege_overrides', [
            'user_id' => $this->teacher->id,
        ]);

        $this->actingAs($this->teacher->fresh())->get('/results')->assertStatus(403);
        $this->actingAs($this->teacher->fresh())->get('/marks')->assertOk();
    }

    /**
     * Test 5: Strict hierarchy and privilege-escalation guards block Admin from tampering
     * with Super Admin, assigning higher/equal roles, or granting unheld permissions.
     */
    public function test_hierarchy_and_privilege_escalation_prevention(): void
    {
        $deleteUsersPriv = Privilege::where('slug', 'admin.users.delete')->firstOrFail();
        $resultsViewPriv = Privilege::where('slug', 'results.view')->firstOrFail();

        // Confirm baseline: Admin does NOT hold `admin.users.delete`, but DOES hold `results.view`
        $this->assertFalse($this->admin->hasAccess('admin.users.delete'));
        $this->assertTrue($this->admin->hasAccess('results.view'));

        // Admin cannot edit, suspend, delete, or override protected Super Admin
        $this->actingAs($this->admin)
            ->putJson(route('tyro-dashboard.users.update', $this->superAdmin->id), [
                'name'  => 'Hijacked Super',
                'email' => 'imtiaz@macsschool.edu.bd',
            ])
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->postJson(route('tyro-dashboard.users.suspend', $this->superAdmin->id), [
                'reason' => 'Unauthorized suspend attempt',
            ])
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->deleteJson(route('tyro-dashboard.users.destroy', $this->superAdmin->id))
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->getJson(route('admin.users.overrides.show', $this->superAdmin->id))
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->putJson(route('admin.users.overrides.update', $this->superAdmin->id), [
                'overrides' => [(string) $resultsViewPriv->id => 'deny'],
            ])
            ->assertStatus(403);

        // Admin cannot create a Super Admin or Admin user
        $this->actingAs($this->admin)
            ->postJson(route('tyro-dashboard.users.store'), [
                'name'                  => 'Rogue Super',
                'email'                 => 'rogue.super@macsschool.edu.bd',
                'password'              => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'role_id'               => $this->superAdminRole->id,
            ])
            ->assertStatus(403);

        $this->actingAs($this->admin)
            ->postJson(route('tyro-dashboard.users.store'), [
                'name'                  => 'Peer Admin',
                'email'                 => 'peer.admin@macsschool.edu.bd',
                'password'              => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'role_id'               => $this->adminRole->id,
            ])
            ->assertStatus(403);

        // Admin cannot promote a lower-tier user to Super Admin
        $this->actingAs($this->admin)
            ->putJson(route('tyro-dashboard.users.update', $this->teacher->id), [
                'name'    => $this->teacher->name,
                'email'   => $this->teacher->email,
                'role_id' => $this->superAdminRole->id,
            ])
            ->assertStatus(403);

        // Admin cannot grant an unheld permission (`admin.users.delete`) via Role Matrix
        $officePrivIds = $this->officeAssistantRole->privileges()->pluck('privileges.id')->map(fn ($id) => (int) $id)->all();
        $this->actingAs($this->admin)
            ->putJson(route('admin.roles.permissions.update', $this->officeAssistantRole->id), [
                'privilege_ids' => array_merge($officePrivIds, [(int) $deleteUsersPriv->id]),
            ])
            ->assertStatus(403);

        // Admin cannot grant an unheld permission (`admin.users.delete`) via per-user override
        $this->actingAs($this->admin)
            ->putJson(route('admin.users.overrides.update', $this->teacher->id), [
                'overrides' => [(string) $deleteUsersPriv->id => 'allow'],
            ])
            ->assertStatus(403);

        // Admin cannot edit own equal-level Admin role permissions
        $this->actingAs($this->admin)
            ->putJson(route('admin.roles.permissions.update', $this->adminRole->id), [
                'privilege_ids' => [],
            ])
            ->assertStatus(403);

        // Admin CAN create a lower-tier user and grant a permission that Admin holds
        $this->actingAs($this->admin)
            ->postJson(route('tyro-dashboard.users.store'), [
                'name'                  => 'New Front Desk',
                'email'                 => 'frontdesk.new@macsschool.edu.bd',
                'password'              => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'role_id'               => $this->officeAssistantRole->id,
            ])
            ->assertStatus(201)
            ->assertJson(['success' => true]);

        $this->actingAs($this->admin)
            ->putJson(route('admin.users.overrides.update', $this->teacher->id), [
                'overrides' => [(string) $resultsViewPriv->id => 'allow'],
            ])
            ->assertOk()
            ->assertJson(['success' => true]);
    }

    /**
     * Test 6: Synced controller/service actor checks empower Account Manager properly
     * (collection, discounts, financial reports, invoice generation) while guarding
     * reversals, and TeacherController::store auto-assigns the `teacher` role.
     */
    public function test_synced_actor_checks_for_account_manager_and_teacher_auto_role_assignment(): void
    {
        // 1. AdmissionInvoiceService::userCanGrantDiscount synced to `fees.discount.grant`
        $this->assertTrue(AdmissionInvoiceService::userCanGrantDiscount($this->accountManager));
        $this->assertTrue(AdmissionInvoiceService::userCanGrantDiscount($this->admin));
        $this->assertFalse(AdmissionInvoiceService::userCanGrantDiscount($this->officeAssistant));
        $this->assertFalse(AdmissionInvoiceService::userCanGrantDiscount($this->teacher));

        // 2. AdmissionCollectionService actor check: Account Manager allowed to collect, blocked from reversing
        $collectionService = app(AdmissionCollectionService::class);
        $resolvedCollector = $collectionService->resolveAndAuthorizeAdminActor($this->accountManager->id);
        $this->assertSame($this->accountManager->id, $resolvedCollector->id);

        try {
            $collectionService->resolveAndAuthorizeAdminActor($this->accountManager->id, 'fees.payments.reverse');
            $this->fail('Account Manager without fees.payments.reverse should not pass reversal authorization.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('Unauthorized', $e->getMessage());
        }

        // Admin passes payment reversal service authorization
        $resolvedReverser = $collectionService->resolveAndAuthorizeAdminActor($this->admin->id, 'fees.payments.reverse');
        $this->assertSame($this->admin->id, $resolvedReverser->id);

        // 3. FeeGenerationService::resolveActorUserId accepts Account Manager, falls through for Teacher
        $feeGenService = app(FeeGenerationService::class);
        $this->assertSame($this->accountManager->id, $feeGenService->resolveActorUserId($this->accountManager->id));
        $this->assertNotSame($this->teacher->id, $feeGenService->resolveActorUserId($this->teacher->id));

        // 4. Financial report controllers & payment history view permissions
        $this->actingAs($this->accountManager)
            ->get('/accounts/reports/class-wise')
            ->assertOk();

        $this->actingAs($this->accountManager)
            ->get('/fees/admission-reports')
            ->assertOk();

        $paymentsResponse = $this->actingAs($this->accountManager)
            ->get('/fees/payments')
            ->assertOk();
        $paymentsResponse->assertViewHas('canReversePayments', false);

        $adminPaymentsResponse = $this->actingAs($this->admin)
            ->get('/fees/payments')
            ->assertOk();
        $adminPaymentsResponse->assertViewHas('canReversePayments', true);

        // 5. TeacherController::store automatically assigns the `teacher` role to the new user
        $this->actingAs($this->admin)
            ->postJson('/ajax/teachers', [
                'name'         => 'Auto Role Teacher',
                'email'        => 'autorole.teacher@macsschool.edu.bd',
                'password'     => 'TeacherPass123!',
                'employee_id'  => 'EMP-RBAC-901',
                'designation'  => 'Assistant Teacher',
                'department'   => 'Mathematics',
                'phone'        => '01700009999',
                'address'      => 'Dhaka, Bangladesh',
                'gender'       => 'Male',
                'joining_date' => '2026-01-15',
            ])
            ->assertStatus(201)
            ->assertJson(['status' => 'success']);

        $newUser = User::with('roles')->where('email', 'autorole.teacher@macsschool.edu.bd')->firstOrFail();
        $this->assertTrue($newUser->hasRole('teacher'), 'Newly created teacher user must automatically receive the `teacher` role.');
        $this->assertTrue($newUser->hasAccess('dashboard.view'));
        $this->assertTrue($newUser->hasAccess('marks.entry'));
        $this->assertFalse($newUser->hasAccess('fees.collection.collect'));
        $this->assertDatabaseHas('teachers', [
            'user_id'     => $newUser->id,
            'employee_id' => 'EMP-RBAC-901',
        ]);
    }

    /**
     * Test 7: Strict Super Admin visibility isolation across `/admin/users` (table, search,
     * role filter dropdown, KPI cards), `/admin/roles` (role cards & counts), and direct
     * target-ID inspection endpoints for both Admin and lower-tier Allowed Users.
     */
    public function test_super_admin_account_visibility_isolation_for_non_super_admins(): void
    {
        // Attach secondary `admin` role to protected Super Admin (mirrors real production DB)
        $this->superAdmin->roles()->syncWithoutDetaching([$this->adminRole->id]);

        // Add a second Super Admin account to confirm ALL super-admin accounts are isolated
        $secondarySuper = $this->createUserWithRole(
            'Backup Super Dev',
            'backup.super@macsschool.edu.bd',
            $this->superAdminRole
        );

        // Grant `admin.users.view` to Teacher via per-user override (Allowed lower-tier user)
        $usersViewPriv = Privilege::where('slug', 'admin.users.view')->firstOrFail();
        UserPrivilegeOverride::create([
            'user_id'      => $this->teacher->id,
            'privilege_id' => $usersViewPriv->id,
            'effect'       => UserPrivilegeOverride::EFFECT_ALLOW,
            'granted_by'   => $this->superAdmin->id,
        ]);
        app(AccessControlService::class)->forgetAllCache();

        // Total users in DB: 6 (2 Super Admins + 4 non-Super-Admins: admin, accountManager, officeAssistant, teacher)
        $expectedAllTotal = 6;
        $expectedNonSuperTotal = 4;

        // 1. Super Admin sees ALL accounts (including protected developer & secondary Super Admin),
        //    sees `Super Admin` in the role dropdown, and sees full KPI counts.
        $superResponse = $this->actingAs($this->superAdmin)
            ->get(route('tyro-dashboard.users.index'))
            ->assertOk();

        $superHtml = $superResponse->getContent();
        $this->assertStringContainsString('imtiaz@macsschool.edu.bd', $superHtml);
        $this->assertStringContainsString('backup.super@macsschool.edu.bd', $superHtml);
        $this->assertStringContainsString('Protected Developer', $superHtml);

        $superResponse->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === $expectedAllTotal && $stats['active'] === $expectedAllTotal && $stats['overrides'] === 1);
        $superResponse->assertViewHas('allRoles', fn ($roles): bool => $roles->contains('slug', 'super-admin'));

        $superRolesResp = $this->actingAs($this->superAdmin)
            ->get(route('tyro-dashboard.roles.index'))
            ->assertOk();
        $superRolesResp->assertViewHas('rolesPayload', fn (array $payload): bool => collect($payload)->contains('slug', 'super-admin'));

        // 2. Regular Admin NEVER sees any Super Admin in `/admin/users`, search, `?role=super-admin`,
        //    role dropdown, JSON response, KPI counts, or `/admin/roles`.
        $adminResponse = $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.users.index'))
            ->assertOk();

        $adminHtml = $adminResponse->getContent();
        $this->assertStringNotContainsString('imtiaz@macsschool.edu.bd', $adminHtml);
        $this->assertStringNotContainsString('Imtiaz Ahmed', $adminHtml);
        $this->assertStringNotContainsString('backup.super@macsschool.edu.bd', $adminHtml);
        $this->assertStringNotContainsString('Protected Developer', $adminHtml);
        $this->assertStringNotContainsString('<span>Super Admin</span>', $adminHtml);
        $this->assertStringContainsString('admin.phase2@macsschool.edu.bd', $adminHtml);

        $adminResponse->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === $expectedNonSuperTotal && $stats['active'] === $expectedNonSuperTotal && $stats['overrides'] === 1);
        $adminResponse->assertViewHas('allRoles', fn ($roles): bool => !$roles->contains('slug', 'super-admin'));

        // Searching by protected Super Admin name/email or forcing `?role=super-admin` returns 0 rows
        $adminSearchName = $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.users.index', ['search' => 'imtiaz']))
            ->assertOk();
        $this->assertStringNotContainsString('imtiaz@macsschool.edu.bd', $adminSearchName->getContent());
        $adminSearchName->assertViewHas('users', fn ($paginator): bool => $paginator->total() === 0);

        $adminSearchEmail = $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.users.index', ['search' => 'imtiaz@macsschool.edu.bd']))
            ->assertOk();
        $adminSearchEmail->assertViewHas('users', fn ($paginator): bool => $paginator->total() === 0);

        $adminRoleProbe = $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.users.index', ['role' => 'super-admin']))
            ->assertOk();
        $this->assertStringNotContainsString('imtiaz@macsschool.edu.bd', $adminRoleProbe->getContent());
        $adminRoleProbe->assertViewHas('users', fn ($paginator): bool => $paginator->total() === 0);

        // JSON API probe also enforces identical scoped counts & excludes Super Admin
        $this->actingAs($this->admin)
            ->getJson(route('tyro-dashboard.users.index'))
            ->assertOk()
            ->assertJsonPath('stats.total', $expectedNonSuperTotal)
            ->assertJsonPath('users.total', $expectedNonSuperTotal);

        // `/admin/roles` for Admin hides `super-admin` role card, excludes Super Admin from Admin count,
        // and does not leak the protected developer email in HTML source.
        $adminRolesResp = $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.roles.index'))
            ->assertOk();
        $this->assertStringNotContainsString('imtiaz@macsschool.edu.bd', $adminRolesResp->getContent());
        $adminRolesResp->assertViewHas('rolesPayload', function (array $payload): bool {
            $collection = collect($payload);
            $adminCard = $collection->firstWhere('slug', 'admin');

            return !$collection->contains('slug', 'super-admin')
                && $adminCard !== null
                && (int) $adminCard['users_count'] === 1;
        });

        // 3. Allowed lower-tier user (`Teacher and Staffs` with `admin.users.view`) gets identical strict isolation
        $teacherAllowedResp = $this->actingAs($this->teacher->fresh())
            ->get(route('tyro-dashboard.users.index'))
            ->assertOk();
        $teacherHtml = $teacherAllowedResp->getContent();
        $this->assertStringNotContainsString('imtiaz@macsschool.edu.bd', $teacherHtml);
        $this->assertStringNotContainsString('Imtiaz Ahmed', $teacherHtml);
        $this->assertStringNotContainsString('backup.super@macsschool.edu.bd', $teacherHtml);
        $this->assertStringNotContainsString('Protected Developer', $teacherHtml);
        $this->assertStringNotContainsString('<span>Super Admin</span>', $teacherHtml);
        $teacherAllowedResp->assertViewHas('stats', fn (array $stats): bool => $stats['total'] === $expectedNonSuperTotal && $stats['active'] === $expectedNonSuperTotal);
        $teacherAllowedResp->assertViewHas('allRoles', fn ($roles): bool => !$roles->contains('slug', 'super-admin'));

        $this->actingAs($this->teacher->fresh())
            ->get(route('tyro-dashboard.users.index', ['search' => 'imtiaz']))
            ->assertOk()
            ->assertViewHas('users', fn ($paginator): bool => $paginator->total() === 0);

        $this->actingAs($this->teacher->fresh())
            ->get(route('tyro-dashboard.users.index', ['role' => 'super-admin']))
            ->assertOk()
            ->assertViewHas('users', fn ($paginator): bool => $paginator->total() === 0);

        // 4. Direct target-ID inspection endpoints targeting Super Admin return 403 without leaking data
        foreach ([$this->admin, $this->teacher->fresh()] as $actor) {
            foreach ([$this->superAdmin, $secondarySuper] as $hiddenTarget) {
                $showResp = $this->actingAs($actor)->get(route('tyro-dashboard.users.show', $hiddenTarget->id));
                $showResp->assertStatus(403);
                $this->assertStringNotContainsString($hiddenTarget->email, $showResp->getContent());

                $editResp = $this->actingAs($actor)->get(route('tyro-dashboard.users.edit', $hiddenTarget->id));
                $editResp->assertStatus(403);
                $this->assertStringNotContainsString($hiddenTarget->email, $editResp->getContent());

                $overrideJsonResp = $this->actingAs($actor)->getJson(route('admin.users.overrides.show', $hiddenTarget->id));
                $overrideJsonResp->assertStatus(403);
                $this->assertStringNotContainsString($hiddenTarget->email, $overrideJsonResp->getContent());
                $this->assertStringNotContainsString($hiddenTarget->name, $overrideJsonResp->getContent());

                $overrideWebResp = $this->actingAs($actor)->get(route('admin.users.overrides.show', $hiddenTarget->id));
                $overrideWebResp->assertStatus(403);
                $this->assertStringNotContainsString($hiddenTarget->email, $overrideWebResp->getContent());
            }
        }

        // Direct role URL probe for `super-admin` role ID also returns 403 for Admin
        $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.roles.show', $this->superAdminRole->id))
            ->assertStatus(403);
        $this->actingAs($this->admin)
            ->get(route('tyro-dashboard.roles.edit', $this->superAdminRole->id))
            ->assertStatus(403);
    }

    /**
     * Test 8: Principal role (Tier 70) receives full Admin-equivalent school permissions,
     * stays subordinate to Admin (Tier 80), manages Tier 50 and below, remains isolated
     * from Super Admin accounts & Activity Logs, and resolves cleanly as institutional fee actor.
     */
    public function test_principal_role_permissions_hierarchy_and_super_admin_isolation(): void
    {
        $principalRole = Role::where('slug', 'principal')->firstOrFail();
        $principal = $this->createUserWithRole('MACS School', 'admin@macsschool.edu.bd', $principalRole);
        app(AccessControlService::class)->forgetAllCache();

        // 1. Principal accesses full school modules + administration pages + financial actor checks
        $this->actingAs($principal)->get('/dashboard')->assertOk();
        $this->actingAs($principal)->get('/students')->assertOk();
        $this->actingAs($principal)->get('/fees/collection')->assertOk();
        $this->actingAs($principal)->get('/accounts/reports/class-wise')->assertOk();
        $this->actingAs($principal)->get('/student/promotion')->assertOk();
        $this->actingAs($principal)->get('/admin/users')->assertOk();
        $this->actingAs($principal)->get('/admin/roles')->assertOk();
        $this->actingAs($principal)->getJson('/ajax/attendance/device-status')->assertOk();

        $paymentsResponse = $this->actingAs($principal)->get('/fees/payments')->assertOk();
        $paymentsResponse->assertViewHas('canReversePayments', true);

        $this->assertTrue(AdmissionInvoiceService::userCanGrantDiscount($principal));
        $collectionService = app(AdmissionCollectionService::class);
        $this->assertSame($principal->id, $collectionService->resolveAndAuthorizeAdminActor($principal->id, 'fees.payments.reverse')->id);

        // Unattended FeeGenerationService resolution accepts admin@macsschool.edu.bd holding Principal role
        $feeGenService = app(FeeGenerationService::class);
        $this->assertSame($principal->id, $feeGenService->resolveActorUserId($principal->id));
        auth()->logout();
        $this->assertSame($principal->id, $feeGenService->resolveActorUserId(null));

        // 2. Super Admin isolation & Activity Logs restriction apply strictly to Principal
        $this->actingAs($principal)->get(route('admin.activity_logs.index'))->assertStatus(403);
        $this->actingAs($principal)->get(route('tyro-dashboard.audits.index'))->assertStatus(403);

        $usersResp = $this->actingAs($principal)->get(route('tyro-dashboard.users.index'))->assertOk();
        $usersHtml = $usersResp->getContent();
        $this->assertStringNotContainsString('imtiaz@macsschool.edu.bd', $usersHtml);
        $this->assertStringNotContainsString('Protected Developer', $usersHtml);
        $this->assertStringContainsString('Principal', $usersHtml);
        $usersResp->assertViewHas('allRoles', fn ($roles): bool => !$roles->contains('slug', 'super-admin') && $roles->contains('slug', 'principal'));

        $this->actingAs($principal)
            ->get(route('tyro-dashboard.users.show', $this->superAdmin->id))
            ->assertStatus(403);

        // 3. Hierarchy: Admin (80) can manage Principal (70) & edit Principal role matrix
        $this->actingAs($this->admin)
            ->putJson(route('tyro-dashboard.users.update', $principal->id), [
                'name'    => 'MACS School Principal',
                'email'   => 'admin@macsschool.edu.bd',
                'role_id' => $principalRole->id,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $principalPrivIds = $principalRole->privileges()->pluck('privileges.id')->map(fn ($id) => (int) $id)->all();
        $this->actingAs($this->admin)
            ->putJson(route('admin.roles.permissions.update', $principalRole->id), [
                'privilege_ids' => $principalPrivIds,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // 4. Hierarchy: Principal (70) CANNOT modify Admin (80), peer Principal (70), or assign Admin/Principal
        $this->actingAs($principal)
            ->putJson(route('tyro-dashboard.users.update', $this->admin->id), [
                'name'  => 'Hijacked Admin',
                'email' => $this->admin->email,
            ])
            ->assertStatus(403);

        $this->actingAs($principal)
            ->postJson(route('tyro-dashboard.users.store'), [
                'name'                  => 'Rogue Admin',
                'email'                 => 'rogue.admin@macsschool.edu.bd',
                'password'              => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'role_id'               => $this->adminRole->id,
            ])
            ->assertStatus(403);

        $this->actingAs($principal)
            ->postJson(route('tyro-dashboard.users.store'), [
                'name'                  => 'Peer Principal',
                'email'                 => 'peer.principal@macsschool.edu.bd',
                'password'              => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'role_id'               => $principalRole->id,
            ])
            ->assertStatus(403);

        $this->actingAs($principal)
            ->putJson(route('admin.roles.permissions.update', $this->adminRole->id), [
                'privilege_ids' => [],
            ])
            ->assertStatus(403);

        $this->actingAs($principal)
            ->putJson(route('admin.roles.permissions.update', $principalRole->id), [
                'privilege_ids' => [],
            ])
            ->assertStatus(403);

        // 5. Principal CAN manage lower-tier staff (Tier 50 and below)
        $this->actingAs($principal)
            ->postJson(route('tyro-dashboard.users.store'), [
                'name'                  => 'New Account Officer',
                'email'                 => 'accounts.new@macsschool.edu.bd',
                'password'              => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
                'role_id'               => $this->accountManagerRole->id,
            ])
            ->assertStatus(201)
            ->assertJson(['success' => true]);
    }
}
