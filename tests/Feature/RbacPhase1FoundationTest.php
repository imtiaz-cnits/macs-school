<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\UserPrivilegeOverride;
use App\Services\AccessControlService;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class RbacPhase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test 1: RbacCatalogSeeder upserts the 5 canonical roles (updating `teacher` display name to
     * `Teacher and Staffs`), preserves legacy roles, seeds all permissions & default presets,
     * and preserves manual edits on idempotent re-run.
     */
    public function test_rbac_catalog_seeder_creates_canonical_roles_permissions_and_is_idempotent(): void
    {
        // Simulate pre-existing production Tyro roles before seeding
        Role::create(['name' => 'Super Admin', 'slug' => 'super-admin']);
        Role::create(['name' => 'Admin', 'slug' => 'admin']);
        Role::create(['name' => 'Editor', 'slug' => 'editor']);
        Role::create(['name' => 'User', 'slug' => 'user']);
        $legacyTeacherRole = Role::create(['name' => 'Teacher', 'slug' => 'teacher']);

        (new RbacCatalogSeeder())->run();

        // Verify 6 canonical roles + hierarchy metadata
        $superRole = Role::where('slug', 'super-admin')->firstOrFail();
        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $principalRole = Role::where('slug', 'principal')->firstOrFail();
        $accountRole = Role::where('slug', 'account-manager')->firstOrFail();
        $officeRole = Role::where('slug', 'office-assistant')->firstOrFail();
        $teacherRole = Role::where('slug', 'teacher')->firstOrFail();

        $this->assertSame($legacyTeacherRole->id, $teacherRole->id, 'Existing teacher role ID must be reused.');
        $this->assertSame('Principal', $principalRole->name);
        $this->assertSame('Teacher and Staffs', $teacherRole->name);
        $this->assertSame(100, (int) $superRole->hierarchy_level);
        $this->assertSame(80, (int) $adminRole->hierarchy_level);
        $this->assertSame(70, (int) $principalRole->hierarchy_level);
        $this->assertSame(50, (int) $accountRole->hierarchy_level);
        $this->assertSame(40, (int) $officeRole->hierarchy_level);
        $this->assertSame(20, (int) $teacherRole->hierarchy_level);
        $this->assertTrue((bool) $principalRole->is_system);
        $this->assertTrue((bool) $teacherRole->is_system);

        // Legacy roles remain untouched
        $editorRole = Role::where('slug', 'editor')->firstOrFail();
        $userRole = Role::where('slug', 'user')->firstOrFail();
        $this->assertFalse((bool) $editorRole->is_system);
        $this->assertSame(10, (int) $editorRole->hierarchy_level);
        $this->assertFalse((bool) $userRole->is_system);

        // Verify full permission catalog seeded & activity logs strictly excluded
        $expectedCount = count(config('rbac.permissions', []));
        $this->assertSame($expectedCount, Privilege::count());
        $this->assertDatabaseMissing('privileges', ['slug' => 'activity_logs.view']);
        $this->assertDatabaseHas('privileges', [
            'slug'    => 'fees.collection.collect',
            'module'  => 'Accounts & Finance',
            'submenu' => 'Collect Fees',
            'action'  => 'Collect',
        ]);

        // Verify default presets populated (Principal starts with same full school preset as Admin)
        $this->assertSame(
            $adminRole->privileges()->pluck('privileges.id')->sort()->values()->all(),
            $principalRole->privileges()->pluck('privileges.id')->sort()->values()->all(),
            'Principal default preset must mirror Admin permissions.'
        );
        $this->assertFalse($principalRole->privileges()->where('slug', 'admin.users.delete')->exists());
        $this->assertTrue($accountRole->privileges()->where('slug', 'fees.collection.collect')->exists());
        $this->assertFalse($accountRole->privileges()->where('slug', 'fees.payments.reverse')->exists());
        $this->assertTrue($officeRole->privileges()->where('slug', 'students.create')->exists());
        $this->assertTrue($teacherRole->privileges()->where('slug', 'marks.entry')->exists());

        // Manually customize Account Manager (revoke `expenses.edit`), re-run seeder, confirm customization preserved
        $expensesEditPriv = Privilege::where('slug', 'expenses.edit')->firstOrFail();
        $this->assertTrue($accountRole->privileges()->where('privileges.id', $expensesEditPriv->id)->exists());
        $accountRole->privileges()->detach($expensesEditPriv->id);

        (new RbacCatalogSeeder())->run();

        $this->assertSame($expectedCount, Privilege::count());
        $this->assertFalse(
            $accountRole->privileges()->where('privileges.id', $expensesEditPriv->id)->exists(),
            'Re-running RbacCatalogSeeder must not overwrite manual role customizations.'
        );
    }

    /**
     * Test 2: Protected Super Admin (`imtiaz@macsschool.edu.bd`) 4-layer immunity against
     * deletion, suspension, email tampering, password change by another user, and role stripping.
     */
    public function test_protected_super_admin_cannot_be_deleted_suspended_demoted_or_tampered(): void
    {
        (new RbacCatalogSeeder())->run();

        $superRole = Role::where('slug', 'super-admin')->firstOrFail();
        $adminRole = Role::where('slug', 'admin')->firstOrFail();

        $protected = User::create([
            'name'     => 'Imtiaz Ahmed',
            'email'    => 'imtiaz@macsschool.edu.bd',
            'password' => Hash::make('OriginalPass123!'),
        ]);
        $protected->assignRole($superRole);

        $otherAdmin = User::create([
            'name'     => 'School Admin',
            'email'    => 'school_admin@macsschool.edu.bd',
            'password' => Hash::make('AdminPass123!'),
        ]);
        $otherAdmin->assignRole($adminRole);

        $this->assertTrue($protected->isProtectedSuperAdmin());
        $this->assertTrue($protected->isSuperAdmin());

        // 1. Delete blocked
        try {
            $protected->delete();
            $this->fail('Expected AuthorizationException when deleting protected Super Admin.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('cannot be deleted', $e->getMessage());
        }
        $this->assertDatabaseHas('users', ['id' => $protected->id]);

        // 2. Suspend blocked (both helper & direct attribute mutation)
        try {
            $protected->suspend('Attempted lockout');
            $this->fail('Expected AuthorizationException on suspend().');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('cannot be suspended', $e->getMessage());
        }

        try {
            $protected->suspended_at = now();
            $protected->save();
            $this->fail('Expected AuthorizationException on direct suspended_at update.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('cannot be suspended', $e->getMessage());
        }
        $protected->refresh();
        $this->assertNull($protected->suspended_at);

        // 3. Email change blocked
        try {
            $protected->email = 'hijacked@example.com';
            $protected->save();
            $this->fail('Expected AuthorizationException on email alteration.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('email address cannot be modified', $e->getMessage());
        }
        $protected->refresh();
        $this->assertSame('imtiaz@macsschool.edu.bd', $protected->email);

        // 4. Password change by another user blocked, while self-update succeeds
        $this->actingAs($otherAdmin);
        try {
            $protected->password = Hash::make('HackedPass123!');
            $protected->save();
            $this->fail('Expected AuthorizationException when another user changes protected Super Admin password.');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('password', strtolower($e->getMessage()));
        }

        $this->actingAs($protected);
        $protected->name = 'Imtiaz Ahmed (Dev)';
        $protected->password = Hash::make('SelfUpdatedPass123!');
        $protected->save();
        $protected->refresh();
        $this->assertSame('Imtiaz Ahmed (Dev)', $protected->name);
        $this->assertTrue(Hash::check('SelfUpdatedPass123!', $protected->password));

        // 5. Removing `super-admin` role blocked via removeRole, syncRoles, detach, and sync
        try {
            $protected->removeRole($superRole);
            $this->fail('Expected AuthorizationException on removeRole().');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('super-admin role cannot be removed', $e->getMessage());
        }

        try {
            $protected->syncRoles([$adminRole->id]);
            $this->fail('Expected AuthorizationException on syncRoles().');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('super-admin role cannot be removed', $e->getMessage());
        }

        try {
            $protected->roles()->detach($superRole->id);
            $this->fail('Expected AuthorizationException on roles()->detach().');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('super-admin role cannot be removed', $e->getMessage());
        }

        try {
            $protected->roles()->sync([$adminRole->id]);
            $this->fail('Expected AuthorizationException on roles()->sync().');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('super-admin role cannot be removed', $e->getMessage());
        }

        $this->assertTrue($protected->fresh()->hasRole('super-admin'));
    }

    /**
     * Test 3: AccessControlService resolution order (suspended -> super-admin -> per-user deny/allow
     * -> role privileges -> fail-closed) plus privilege-escalation hierarchy guards.
     */
    public function test_access_control_service_resolution_order_overrides_and_hierarchy_guards(): void
    {
        (new RbacCatalogSeeder())->run();

        $service = app(AccessControlService::class);

        $superRole     = Role::where('slug', 'super-admin')->firstOrFail();
        $adminRole     = Role::where('slug', 'admin')->firstOrFail();
        $principalRole = Role::where('slug', 'principal')->firstOrFail();
        $accountRole   = Role::where('slug', 'account-manager')->firstOrFail();
        $officeRole    = Role::where('slug', 'office-assistant')->firstOrFail();
        $teacherRole   = Role::where('slug', 'teacher')->firstOrFail();

        $protectedSuper = User::create(['name' => 'Dev Super', 'email' => 'imtiaz@macsschool.edu.bd', 'password' => Hash::make('pass')]);
        $protectedSuper->assignRole($superRole);

        $secondarySuper = User::create(['name' => 'Second Super', 'email' => 'second_super@macs.test', 'password' => Hash::make('pass')]);
        $secondarySuper->assignRole($superRole);

        $admin1 = User::create(['name' => 'Admin One', 'email' => 'admin1@macs.test', 'password' => Hash::make('pass')]);
        $admin1->assignRole($adminRole);

        $admin2 = User::create(['name' => 'Admin Two', 'email' => 'admin2@macs.test', 'password' => Hash::make('pass')]);
        $admin2->assignRole($adminRole);

        $principal1 = User::create(['name' => 'Principal One', 'email' => 'principal1@macs.test', 'password' => Hash::make('pass')]);
        $principal1->assignRole($principalRole);

        $principal2 = User::create(['name' => 'Principal Two', 'email' => 'principal2@macs.test', 'password' => Hash::make('pass')]);
        $principal2->assignRole($principalRole);

        $accountMgr = User::create(['name' => 'Accountant', 'email' => 'accounts@macs.test', 'password' => Hash::make('pass')]);
        $accountMgr->assignRole($accountRole);

        $teacher = User::create(['name' => 'Teacher User', 'email' => 'teacher@macs.test', 'password' => Hash::make('pass')]);
        $teacher->assignRole($teacherRole);

        // 1. Super Admin unrestricted bypass (including Super-Admin-only activity logs)
        $this->assertTrue($protectedSuper->hasAccess('fees.payments.reverse'));
        $this->assertTrue($protectedSuper->hasAccess('activity_logs.view'));
        $this->assertTrue($protectedSuper->hasAccess('non_existent_arbitrary_ability'));

        // 2. Role defaults
        $this->assertTrue($accountMgr->hasAccess('fees.collection.collect'));
        $this->assertTrue($accountMgr->hasAccess('reports.class_wise.view'));
        $this->assertFalse($accountMgr->hasAccess('fees.payments.reverse'));
        $this->assertFalse($accountMgr->hasAccess('students.delete'));
        $this->assertFalse($accountMgr->hasAccess('activity_logs.view'));

        $this->assertTrue($teacher->hasAccess('marks.entry'));
        $this->assertTrue($teacher->hasAccess('attendance.view'));
        $this->assertFalse($teacher->hasAccess('fees.collection.view'));

        // 3. Per-user ALLOW override grants missing privilege immediately
        $reversePriv = Privilege::where('slug', 'fees.payments.reverse')->firstOrFail();
        UserPrivilegeOverride::create([
            'user_id'      => $accountMgr->id,
            'privilege_id' => $reversePriv->id,
            'effect'       => UserPrivilegeOverride::EFFECT_ALLOW,
            'granted_by'   => $protectedSuper->id,
        ]);
        $this->assertTrue($accountMgr->hasAccess('fees.payments.reverse'));
        $this->assertContains('fees.payments.reverse', $service->effectivePermissions($accountMgr));

        // 4. Per-user DENY override revokes a role-inherited privilege immediately
        $collectPriv = Privilege::where('slug', 'fees.collection.collect')->firstOrFail();
        UserPrivilegeOverride::create([
            'user_id'      => $accountMgr->id,
            'privilege_id' => $collectPriv->id,
            'effect'       => UserPrivilegeOverride::EFFECT_DENY,
            'granted_by'   => $protectedSuper->id,
        ]);
        $this->assertFalse($accountMgr->hasAccess('fees.collection.collect'));
        $this->assertNotContains('fees.collection.collect', $service->effectivePermissions($accountMgr));

        // 5. Suspended user loses ALL access (including non-protected Super Admin & allowed overrides)
        $accountMgr->suspend('Temporary review');
        $this->assertFalse($accountMgr->fresh()->hasAccess('reports.class_wise.view'));
        $this->assertFalse($accountMgr->fresh()->hasAccess('fees.payments.reverse'));
        $this->assertSame([], $service->effectivePermissions($accountMgr->fresh()));

        $secondarySuper->suspend('Suspended secondary super');
        $this->assertFalse($secondarySuper->fresh()->isSuperAdmin());
        $this->assertFalse($secondarySuper->fresh()->hasAccess('dashboard.view'));

        // 6. Hierarchy & Privilege Escalation Guards
        $this->assertFalse($service->canManageUser($secondarySuper->fresh(), $protectedSuper));
        $this->assertFalse($service->canManageUser($admin1, $protectedSuper));
        $this->assertFalse($service->canManageUser($admin1, $admin2), 'Admin must not manage peer Admin.');
        $this->assertFalse($service->canManageUser($admin1, $admin1), 'User must not manage self via admin management.');
        $this->assertTrue($service->canManageUser($admin1, $principal1), 'Admin (80) must manage Principal (70).');
        $this->assertTrue($service->canManageUser($admin1, $accountMgr));
        $this->assertTrue($service->canManageUser($admin1, $teacher));
        $this->assertTrue($service->canManageUser($protectedSuper, $admin1));
        $this->assertTrue($service->canManageUser($protectedSuper, $principal1));

        $this->assertFalse($service->canManageUser($principal1, $protectedSuper));
        $this->assertFalse($service->canManageUser($principal1, $admin1), 'Principal (70) must not manage Admin (80).');
        $this->assertFalse($service->canManageUser($principal1, $principal2), 'Principal must not manage peer Principal.');
        $this->assertTrue($service->canManageUser($principal1, $accountMgr));
        $this->assertTrue($service->canManageUser($principal1, $teacher));

        $this->assertFalse($service->canAssignRole($admin1, $superRole));
        $this->assertFalse($service->canAssignRole($admin1, $adminRole));
        $this->assertTrue($service->canAssignRole($admin1, $principalRole));
        $this->assertTrue($service->canAssignRole($admin1, $accountRole));
        $this->assertTrue($service->canAssignRole($admin1, $officeRole));
        $this->assertTrue($service->canAssignRole($admin1, $teacherRole));
        $this->assertTrue($service->canAssignRole($protectedSuper, $superRole));

        $this->assertFalse($service->canAssignRole($principal1, $superRole));
        $this->assertFalse($service->canAssignRole($principal1, $adminRole));
        $this->assertFalse($service->canAssignRole($principal1, $principalRole));
        $this->assertTrue($service->canAssignRole($principal1, $accountRole));
        $this->assertTrue($service->canAssignRole($principal1, $officeRole));
        $this->assertTrue($service->canAssignRole($principal1, $teacherRole));

        $this->assertTrue($service->canGrantPrivilege($admin1, 'fees.collection.view'));
        $this->assertFalse($service->canGrantPrivilege($admin1, 'admin.users.delete'), 'Admin cannot grant a permission they do not hold.');
        $this->assertFalse($service->canGrantPrivilege($admin1, 'activity_logs.view'), 'Admin cannot grant Super-Admin-only activity logs.');
        $this->assertTrue($service->canGrantPrivilege($principal1, 'fees.collection.view'));
        $this->assertFalse($service->canGrantPrivilege($principal1, 'admin.users.delete'));
        $this->assertFalse($service->canGrantPrivilege($principal1, 'activity_logs.view'));
        $this->assertTrue($service->canGrantPrivilege($protectedSuper, 'admin.users.delete'));
    }

    /**
     * Test 4: UserActivityLog is strictly append-only (allows create, blocks update & delete).
     */
    public function test_user_activity_log_is_strictly_immutable(): void
    {
        $actor = User::create([
            'name'     => 'Audit Actor',
            'email'    => 'actor@macs.test',
            'password' => Hash::make('pass'),
        ]);

        $log = UserActivityLog::create([
            'actor_user_id'        => $actor->id,
            'actor_name_snapshot'  => $actor->name,
            'actor_email_snapshot' => $actor->email,
            'actor_role_snapshot'  => 'Admin',
            'event_type'           => 'model.updated',
            'module'               => 'Fees',
            'subject_type'         => 'App\\Models\\FeeSetup',
            'subject_id'           => 42,
            'subject_label'        => 'Class Five Monthly Fee',
            'description'          => 'Updated Class Five Monthly Fee from 800.00 to 900.00',
            'old_values'           => ['amount' => '800.00'],
            'new_values'           => ['amount' => '900.00'],
            'changed_fields'       => ['amount'],
            'ip_address'           => '127.0.0.1',
            'request_method'       => 'PUT',
            'request_url'          => '/fees/setup/42',
        ]);

        $this->assertDatabaseHas('user_activity_logs', ['id' => $log->id]);
        $this->assertSame(['amount' => '800.00'], $log->fresh()->old_values);
        $this->assertSame(['amount' => '900.00'], $log->fresh()->new_values);
        $this->assertSame(['amount'], $log->fresh()->changed_fields);

        // Attempt update -> must throw LogicException
        try {
            $log->description = 'Tampered log entry';
            $log->save();
            $this->fail('Expected LogicException when updating immutable UserActivityLog.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        // Attempt delete -> must throw LogicException
        try {
            $log->delete();
            $this->fail('Expected LogicException when deleting immutable UserActivityLog.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', strtolower($e->getMessage()));
        }

        $this->assertDatabaseHas('user_activity_logs', [
            'id'          => $log->id,
            'description' => 'Updated Class Five Monthly Fee from 800.00 to 900.00',
        ]);
    }

    /**
     * Test 5: `rbac:backfill-user-roles` dry-run makes 0 writes, `--apply` cleanly adjusts
     * protected Super Admin, downgrades `admin@macsschool.edu.bd` to `admin`, assigns teachers
     * & office staff, skips unlinked 0-role users, and second `--apply` is a 0-write no-op.
     */
    public function test_backfill_user_roles_command_dry_run_apply_and_idempotency(): void
    {
        (new RbacCatalogSeeder())->run();

        $superRole = Role::where('slug', 'super-admin')->firstOrFail();

        $protected = User::create(['name' => 'Imtiaz Ahmed', 'email' => 'imtiaz@macsschool.edu.bd', 'password' => Hash::make('pass')]);
        // Intentionally leave protected user unassigned to verify command attaches super-admin

        $legacyAdmin = User::create(['name' => 'MACS School', 'email' => 'admin@macsschool.edu.bd', 'password' => Hash::make('pass')]);
        $legacyAdmin->assignRole($superRole);

        $teacherUser = User::create(['name' => 'Assistant Teacher One', 'email' => 't1@macs.test', 'password' => Hash::make('pass')]);
        Teacher::create([
            'user_id'      => $teacherUser->id,
            'employee_id'  => 'TEA-001',
            'designation'  => 'Assistant Teacher',
            'department'   => 'Math',
            'phone'        => '01711000011',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
            'created_by'   => $protected->id,
        ]);

        $officeStaffUser = User::create(['name' => 'Office Staff One', 'email' => 'office1@macs.test', 'password' => Hash::make('pass')]);
        Teacher::create([
            'user_id'      => $officeStaffUser->id,
            'employee_id'  => 'OFF-001',
            'designation'  => 'Office Staff',
            'department'   => 'General',
            'phone'        => '01711000012',
            'address'      => 'Jalalpur',
            'gender'       => 'Female',
            'joining_date' => '2026-01-01',
            'created_by'   => $protected->id,
        ]);

        $unlinkedUser = User::create(['name' => 'Mystery Account', 'email' => 'mystery@macs.test', 'password' => Hash::make('pass')]);

        // 1. Dry-run makes 0 database writes
        $this->artisan('rbac:backfill-user-roles')
            ->expectsOutputToContain('DRY-RUN ONLY: 0 database writes performed.')
            ->assertExitCode(0);

        $this->assertFalse($protected->fresh()->hasRole('super-admin'));
        $this->assertTrue($legacyAdmin->fresh()->hasRole('super-admin'));
        $this->assertSame(0, $teacherUser->roles()->count());
        $this->assertSame(0, $officeStaffUser->roles()->count());
        $this->assertSame(0, $unlinkedUser->roles()->count());

        // 2. Apply persists exact 4 adjustments and skips unlinked user
        $this->artisan('rbac:backfill-user-roles', ['--apply' => true])
            ->expectsOutputToContain('APPLIED: Successfully synchronized 4 user role assignment(s).')
            ->assertExitCode(0);

        $this->assertTrue($protected->fresh()->hasRole('super-admin'));
        $this->assertFalse($legacyAdmin->fresh()->hasRole('super-admin'));
        $this->assertTrue($legacyAdmin->fresh()->hasRole('admin'));
        $this->assertTrue($teacherUser->fresh()->hasRole('teacher'));
        $this->assertTrue($officeStaffUser->fresh()->hasRole('office-assistant'));
        $this->assertSame(0, $unlinkedUser->roles()->count(), 'Unlinked 0-role users must be skipped for manual review.');

        // 3. Second `--apply` is a strict 0-write no-op
        $this->artisan('rbac:backfill-user-roles', ['--apply' => true])
            ->expectsOutputToContain('No pending role adjustments required (0 database writes — already synchronized).')
            ->assertExitCode(0);
    }
}
