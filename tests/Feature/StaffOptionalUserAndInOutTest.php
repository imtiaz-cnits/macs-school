<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\StaffAttendance;
use App\Models\Teacher;
use App\Models\User;
use App\Services\StaffTimingResolver;
use App\Services\ZktecoService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class StaffOptionalUserAndInOutTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected Role $teacherRole;
    protected Shift $morningShift;
    protected Shift $dayShift;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.zkteco.mode' => 'simulation']);

        $saRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->teacherRole = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher and Staffs']);

        $this->superAdmin = User::create([
            'name'     => 'System Owner',
            'email'    => 'owner.super@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$saRole->id]);

        // Global default staff shift (lowest id, type = 'staff') -> 08:30 AM – 12:00 PM
        $this->morningShift = Shift::create([
            'shift_name'    => 'Morning Staff',
            'type'          => 'staff',
            'in_time_start' => '07:30:00',
            'in_time_end'   => '08:30:00',
            'late_time_end' => '09:00:00',
            'absent_time'   => '09:01:00',
            'out_time'      => '12:00:00',
            'user_id'       => $this->superAdmin->id,
        ]);

        // Secondary staff shift -> 12:00 PM – 04:00 PM
        $this->dayShift = Shift::create([
            'shift_name'    => 'Day Staff',
            'type'          => 'staff',
            'in_time_start' => '11:30:00',
            'in_time_end'   => '12:00:00',
            'late_time_end' => '12:30:00',
            'absent_time'   => '12:31:00',
            'out_time'      => '16:00:00',
            'user_id'       => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin);
    }

    public function test_create_staff_without_login_account_and_verify_directory_attendance_and_device_push(): void
    {
        $userCountBefore = User::count();

        $res = $this->postJson('/ajax/teachers', [
            'name'                 => 'Abdul Karim',
            'create_login_account' => false,
            'email'                => '',
            'password'             => '',
            'employee_id'          => 'STF-NOLOGIN-01',
            'biometric_id'         => '8801',
            'designation'          => 'Office Peon',
            'department'           => 'Support',
            'phone'                => '01755000111',
            'address'              => 'Jalalpur, Pabna',
            'gender'               => 'Male',
            'joining_date'         => '2026-05-01',
        ])->assertCreated()
            ->assertJson([
                'status'    => 'success',
                'has_login' => false,
            ]);

        $this->assertSame($userCountBefore, User::count());

        $staffId = (int) $res->json('data.id');
        $staff = Teacher::findOrFail($staffId);
        $this->assertNull($staff->user_id);
        $this->assertSame('Abdul Karim', $staff->name);
        $this->assertSame('Abdul Karim', $staff->display_name);
        $this->assertFalse($staff->hasLoginAccount());

        // Searchable in directory JSON by name, emits login_status = 'none' and default timing
        $listRes = $this->getJson('/ajax/teachers?search=Abdul')->assertOk();
        $this->assertCount(1, $listRes->json('teacherData'));
        $row = $listRes->json('teacherData.0');
        $this->assertSame($staffId, $row['id']);
        $this->assertSame('Abdul Karim', $row['name']);
        $this->assertFalse($row['has_login']);
        $this->assertFalse($row['login_suspended']);
        $this->assertSame('none', $row['login_status']);
        $this->assertSame('default', $row['timing']['source']);
        $this->assertSame('Default', $row['timing']['source_label']);
        $this->assertSame('08:30 AM – 12:00 PM', $row['timing']['display_range']);

        // View & Edit pages render cleanly
        $this->get("/teachers-staffs/{$staffId}")->assertOk();
        $this->get("/teachers-staffs/{$staffId}/edit")->assertOk();

        // Show JSON exposes display_name & login_status = 'none'
        $this->getJson("/ajax/teachers/{$staffId}")
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Abdul Karim')
            ->assertJsonPath('data.login_status', 'none')
            ->assertJsonPath('data.has_login', false);

        // Staff attendance listing & search work safely when user_id is NULL
        StaffAttendance::create([
            'teacher_id' => $staffId,
            'date'       => '2026-12-26',
            'check_in'   => '08:20:00',
            'check_out'  => '12:05:00',
            'status'     => 'Present',
            'remarks'    => 'Biometric Swipe (Live)',
        ]);

        $this->get('/staff-attendance?date=2026-12-26&search=Abdul')
            ->assertOk()
            ->assertSee('Abdul Karim')
            ->assertSee('STF-NOLOGIN-01');

        // Push to biometric device uses display_name cleanly in simulation mode
        $this->postJson("/ajax/teachers/{$staffId}/push-to-device")
            ->assertOk()
            ->assertJson(['status' => 'success'])
            ->assertJsonPath('message', fn (string $msg): bool => str_contains($msg, 'Abdul Karim'));
    }

    public function test_login_lifecycle_enable_suspend_reactivate_and_self_suspend_guard(): void
    {
        // Start with profile-only staff (no login)
        $staff = Teacher::create([
            'user_id'      => null,
            'name'         => 'Mizanur Rahman',
            'email'        => null,
            'employee_id'  => 'STF-LIFE-01',
            'designation'  => 'Caretaker',
            'department'   => 'Support',
            'phone'        => '01755000222',
            'address'      => 'Jalalpur, Pabna',
            'gender'       => 'Male',
            'joining_date' => '2026-06-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        $basePayload = [
            'name'         => 'Mizanur Rahman',
            'employee_id'  => 'STF-LIFE-01',
            'designation'  => 'Caretaker',
            'department'   => 'Support',
            'phone'        => '01755000222',
            'address'      => 'Jalalpur, Pabna',
            'gender'       => 'Male',
            'joining_date' => '2026-06-01',
        ];

        // 1) none -> enable (missing password fails with 422)
        $this->putJson("/ajax/teachers/{$staff->id}", $basePayload + [
            'login_action' => 'enable',
            'email'        => 'mizan@macsschool.test',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // 1b) none -> enable succeeds, creates user with teacher role and links user_id
        $this->putJson("/ajax/teachers/{$staff->id}", $basePayload + [
            'login_action' => 'enable',
            'email'        => 'mizan@macsschool.test',
            'password'     => 'SecurePass99',
        ])->assertOk();

        $staff->refresh();
        $this->assertNotNull($staff->user_id);
        $linkedUserId = (int) $staff->user_id;
        $linkedUser = User::findOrFail($linkedUserId);
        $this->assertSame('mizan@macsschool.test', $linkedUser->email);
        $this->assertTrue($linkedUser->roles()->where('slug', 'teacher')->exists());
        $this->assertNull($linkedUser->suspended_at);

        // 2) active -> suspend (keeps user_id intact, sets suspended_at & reason)
        $this->putJson("/ajax/teachers/{$staff->id}", $basePayload + [
            'login_action'      => 'suspend',
            'email'             => 'mizan@macsschool.test',
            'suspension_reason' => 'Moved to night guard duty only',
        ])->assertOk();

        $staff->refresh();
        $linkedUser->refresh();
        $this->assertSame($linkedUserId, (int) $staff->user_id);
        $this->assertNotNull($linkedUser->suspended_at);
        $this->assertSame('Moved to night guard duty only', $linkedUser->suspension_reason);

        $this->getJson("/ajax/teachers/{$staff->id}")
            ->assertOk()
            ->assertJsonPath('data.login_status', 'suspended')
            ->assertJsonPath('data.login_suspended', true)
            ->assertJsonPath('data.suspension_reason', 'Moved to night guard duty only');

        // 3) suspended -> reactivate (clears suspended_at & reason)
        $this->putJson("/ajax/teachers/{$staff->id}", $basePayload + [
            'login_action' => 'reactivate',
            'email'        => 'mizan@macsschool.test',
        ])->assertOk();

        $linkedUser->refresh();
        $this->assertNull($linkedUser->suspended_at);
        $this->assertNull($linkedUser->suspension_reason);

        // 4) Self-suspend guard returns 422
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $adminUser = User::create([
            'name'     => 'Campus Admin',
            'email'    => 'admin.self@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $adminUser->roles()->syncWithoutDetaching([$adminRole->id]);

        $adminTeacher = Teacher::create([
            'user_id'      => $adminUser->id,
            'name'         => 'Campus Admin',
            'email'        => 'admin.self@macsschool.test',
            'employee_id'  => 'ADM-SELF-01',
            'designation'  => 'Admin Officer',
            'phone'        => '01755000333',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-06-02',
            'created_by'   => $this->superAdmin->id,
        ]);

        $this->actingAs($adminUser)
            ->putJson("/ajax/teachers/{$adminTeacher->id}", [
                'name'         => 'Campus Admin',
                'email'        => 'admin.self@macsschool.test',
                'login_action' => 'suspend',
                'employee_id'  => 'ADM-SELF-01',
                'designation'  => 'Admin Officer',
                'phone'        => '01755000333',
                'address'      => 'Jalalpur',
                'gender'       => 'Male',
                'joining_date' => '2026-06-02',
            ])->assertStatus(422);

        $this->assertNull($adminUser->fresh()->suspended_at);
    }

    public function test_destroy_allows_loginless_staff_and_blocks_user_with_audit_records(): void
    {
        $loginless = Teacher::create([
            'user_id'      => null,
            'name'         => 'Temp Helper',
            'employee_id'  => 'STF-DEL-01',
            'designation'  => 'Cleaner',
            'phone'        => '01755000444',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-06-03',
            'created_by'   => $this->superAdmin->id,
        ]);

        $this->deleteJson("/ajax/teachers/{$loginless->id}")
            ->assertOk()
            ->assertJson(['status' => 'success']);
        $this->assertDatabaseMissing('teachers', ['id' => $loginless->id]);

        // Linked user who created another teacher record (audit trail FK) must be blocked from deletion with 422
        $auditorUser = User::create([
            'name'     => 'Senior Clerk',
            'email'    => 'clerk.audit@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $auditorUser->roles()->syncWithoutDetaching([$this->teacherRole->id]);

        $auditorTeacher = Teacher::create([
            'user_id'      => $auditorUser->id,
            'name'         => 'Senior Clerk',
            'email'        => 'clerk.audit@macsschool.test',
            'employee_id'  => 'STF-AUD-01',
            'designation'  => 'Clerk',
            'phone'        => '01755000555',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-06-04',
            'created_by'   => $this->superAdmin->id,
        ]);

        Teacher::create([
            'user_id'      => null,
            'name'         => 'Subordinate Staff',
            'employee_id'  => 'STF-SUB-01',
            'designation'  => 'Guard',
            'phone'        => '01755000666',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-06-05',
            'created_by'   => $auditorUser->id,
        ]);

        $this->deleteJson("/ajax/teachers/{$auditorTeacher->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseHas('teachers', ['id' => $auditorTeacher->id]);
        $this->assertDatabaseHas('users', ['id' => $auditorUser->id]);
    }

    public function test_staff_timing_precedence_default_grace_explicit_grace_and_zkteco_evaluation(): void
    {
        $resolver = app(StaffTimingResolver::class);
        $zk = app(ZktecoService::class);
        $date = '2026-12-26';

        // Case 1: No custom timing, no shift -> global default Morning Staff (08:30 – 12:00, late 09:00)
        $defaultStaff = Teacher::create([
            'user_id'      => null,
            'name'         => 'Default Staff',
            'employee_id'  => 'STF-TIM-01',
            'designation'  => 'Staff',
            'phone'        => '01755000701',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-07-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        $summary1 = $resolver->resolveSummary($defaultStaff);
        $this->assertSame('default', $summary1['source']);
        $this->assertSame('Default', $summary1['source_label']);
        $this->assertSame('08:30 AM – 12:00 PM', $summary1['display_range']);

        $shift1 = $resolver->resolveEffectiveShift($defaultStaff);
        $this->assertSame('Present', $zk->evaluateStaffPunches(['08:25:00', '12:05:00'], $shift1, $date)['status']);
        $this->assertSame('Present', $zk->evaluateStaffPunches(['08:30:59', '12:05:00'], $shift1, $date)['status']);
        $this->assertSame('Late', $zk->evaluateStaffPunches(['08:31:00', '12:05:00'], $shift1, $date)['status']);
        $this->assertSame('Late', $zk->evaluateStaffPunches(['08:45:00', '12:05:00'], $shift1, $date)['status']);
        // D2=A: strict 1-minute late rule — punched staff are NEVER auto-marked Absent for arriving late
        $this->assertSame('Late', $zk->evaluateStaffPunches(['09:05:00', '12:05:00'], $shift1, $date)['status']);

        // Case 2: Assigned Day Staff shift (12:00 – 16:00, late 12:30, absent 12:31)
        $shiftStaff = Teacher::create([
            'user_id'      => null,
            'name'         => 'Day Shift Staff',
            'employee_id'  => 'STF-TIM-02',
            'shift_id'     => $this->dayShift->id,
            'designation'  => 'Staff',
            'phone'        => '01755000702',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-07-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        $summary2 = $resolver->resolveSummary($shiftStaff);
        $this->assertSame('shift', $summary2['source']);
        $this->assertSame('Day Staff', $summary2['source_label']);

        $shift2 = $resolver->resolveEffectiveShift($shiftStaff);
        $this->assertSame('Present', $zk->evaluateStaffPunches(['11:55:00', '16:10:00'], $shift2, $date)['status']);
        $this->assertSame('Late', $zk->evaluateStaffPunches(['12:15:00', '16:10:00'], $shift2, $date)['status']);
        // D2=A: punched staff stay Late rather than Absent past legacy grace cutoff
        $this->assertSame('Late', $zk->evaluateStaffPunches(['12:35:00', '16:10:00'], $shift2, $date)['status']);

        // Case 3: Custom timing overrides shift_id, blank custom_late_time_end defaults to +30 min
        $customAutoGrace = Teacher::create([
            'user_id'              => null,
            'name'                 => 'Custom Auto Grace',
            'employee_id'          => 'STF-TIM-03',
            'shift_id'             => $this->dayShift->id,
            'custom_in_time'       => '09:00:00',
            'custom_out_time'      => '17:00:00',
            'custom_late_time_end' => null,
            'designation'          => 'Guard',
            'phone'                => '01755000703',
            'address'              => 'Jalalpur',
            'gender'               => 'Male',
            'joining_date'         => '2026-07-01',
            'created_by'           => $this->superAdmin->id,
        ]);

        $summary3 = $resolver->resolveSummary($customAutoGrace);
        $this->assertSame('custom', $summary3['source']);
        $this->assertSame('Custom', $summary3['source_label']);
        $this->assertSame('09:00 AM – 05:00 PM', $summary3['display_range']);
        $this->assertSame('09:30 AM', $summary3['late_display']);

        $shift3 = $resolver->resolveEffectiveShift($customAutoGrace);
        $this->assertSame('09:30:00', $shift3->late_time_end);
        $this->assertSame('09:31:00', $shift3->absent_time);
        $this->assertSame('Present', $zk->evaluateStaffPunches(['08:55:00', '17:05:00'], $shift3, $date)['status']);
        $this->assertSame('Late', $zk->evaluateStaffPunches(['09:20:00', '17:05:00'], $shift3, $date)['status']);
        // D2=A: punched staff stay Late rather than Absent past +30m
        $this->assertSame('Late', $zk->evaluateStaffPunches(['09:35:00', '17:05:00'], $shift3, $date)['status']);

        // Case 4: Custom timing with explicit late_time_end
        $customExplicit = Teacher::create([
            'user_id'              => null,
            'name'                 => 'Custom Explicit Grace',
            'employee_id'          => 'STF-TIM-04',
            'custom_in_time'       => '06:30:00',
            'custom_out_time'      => '14:00:00',
            'custom_late_time_end' => '06:45:00',
            'designation'          => 'Gatekeeper',
            'phone'                => '01755000704',
            'address'              => 'Jalalpur',
            'gender'               => 'Male',
            'joining_date'         => '2026-07-01',
            'created_by'           => $this->superAdmin->id,
        ]);

        $shift4 = $resolver->resolveEffectiveShift($customExplicit);
        $this->assertSame('06:45:00', $shift4->late_time_end);
        $this->assertSame('06:46:00', $shift4->absent_time);
        $this->assertSame('Present', $zk->evaluateStaffPunches(['06:25:00', '14:05:00'], $shift4, $date)['status']);
        $this->assertSame('Late', $zk->evaluateStaffPunches(['06:40:00', '14:05:00'], $shift4, $date)['status']);
        // D2=A: strict 1-minute rule applies uniformly across explicit custom schedules
        $this->assertSame('Late', $zk->evaluateStaffPunches(['06:50:00', '14:05:00'], $shift4, $date)['status']);
        // Early checkout before custom_out_time is held back (null check_out)
        $this->assertNull($zk->evaluateStaffPunches(['06:40:00', '13:30:00'], $shift4, $date)['check_out']);
    }

    public function test_custom_timing_validation_and_clearing_via_api(): void
    {
        $base = [
            'name'                 => 'Validation Guard',
            'create_login_account' => false,
            'employee_id'          => 'STF-VAL-01',
            'designation'          => 'Guard',
            'phone'                => '01755000801',
            'address'              => 'Jalalpur',
            'gender'               => 'Male',
            'joining_date'         => '2026-07-10',
        ];

        // Only custom_in_time without custom_out_time -> 422
        $this->postJson('/ajax/teachers', $base + ['custom_in_time' => '08:00'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['custom_out_time']);

        // out <= in -> 422
        $this->postJson('/ajax/teachers', $base + [
            'custom_in_time'  => '14:00',
            'custom_out_time' => '13:00',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['custom_out_time']);

        // late < in -> 422
        $this->postJson('/ajax/teachers', $base + [
            'custom_in_time'       => '09:00',
            'custom_out_time'      => '16:00',
            'custom_late_time_end' => '08:50',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['custom_late_time_end']);

        // late >= out -> 422
        $this->postJson('/ajax/teachers', $base + [
            'custom_in_time'       => '09:00',
            'custom_out_time'      => '16:00',
            'custom_late_time_end' => '16:00',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['custom_late_time_end']);

        // Valid custom timing saves cleanly
        $createdRes = $this->postJson('/ajax/teachers', $base + [
            'custom_in_time'       => '07:00',
            'custom_out_time'      => '15:00',
            'custom_late_time_end' => '07:20',
        ])->assertCreated();

        $id = (int) $createdRes->json('data.id');
        $teacher = Teacher::findOrFail($id);
        $this->assertStringStartsWith('07:00', (string) $teacher->custom_in_time);
        $this->assertStringStartsWith('15:00', (string) $teacher->custom_out_time);
        $this->assertStringStartsWith('07:20', (string) $teacher->custom_late_time_end);

        // Sending blank custom timing clears back to NULL (default fallback)
        $this->putJson("/ajax/teachers/{$id}", [
            'name'                 => 'Validation Guard',
            'employee_id'          => 'STF-VAL-01',
            'designation'          => 'Guard',
            'phone'                => '01755000801',
            'address'              => 'Jalalpur',
            'gender'               => 'Male',
            'joining_date'         => '2026-07-10',
            'custom_in_time'       => '',
            'custom_out_time'      => '',
            'custom_late_time_end' => '',
        ])->assertOk();

        $teacher->refresh();
        $this->assertNull($teacher->custom_in_time);
        $this->assertNull($teacher->custom_out_time);
        $this->assertNull($teacher->custom_late_time_end);
    }

    public function test_migration_schema_and_down_guard_refuses_rollback_when_null_user_id_exists(): void
    {
        $this->assertTrue(Schema::hasColumns('teachers', [
            'name',
            'email',
            'custom_in_time',
            'custom_out_time',
            'custom_late_time_end',
        ]));

        // Confirm legacy Teacher::create with user_id auto-fills name/email cleanly via booted hook
        $legacyUser = User::create([
            'name'     => 'Legacy Teacher',
            'email'    => 'legacy.t@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $legacyTeacher = Teacher::create([
            'user_id'      => $legacyUser->id,
            'employee_id'  => 'STF-LEG-01',
            'designation'  => 'Teacher',
            'phone'        => '01755000901',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-07-15',
            'created_by'   => $this->superAdmin->id,
        ]);
        $this->assertSame('Legacy Teacher', $legacyTeacher->name);
        $this->assertSame('legacy.t@macsschool.test', $legacyTeacher->email);

        // Insert a loginless staff row and assert migration down() refuses destructive rollback
        Teacher::create([
            'user_id'      => null,
            'name'         => 'Guard Row',
            'employee_id'  => 'STF-GRD-01',
            'designation'  => 'Guard',
            'phone'        => '01755000902',
            'address'      => 'Jalalpur',
            'gender'       => 'Male',
            'joining_date' => '2026-07-15',
            'created_by'   => $this->superAdmin->id,
        ]);

        $migration = require database_path('migrations/2026_12_26_000002_add_optional_user_and_custom_timing_to_teachers_table.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('user_id = NULL');
        $migration->down();
    }

    public function test_teacher_views_expose_optional_login_and_custom_timing_with_blade_hygiene(): void
    {
        $views = [
            'index'  => resource_path('views/pages/teachers/index.blade.php'),
            'create' => resource_path('views/pages/teachers/create.blade.php'),
            'edit'   => resource_path('views/pages/teachers/edit.blade.php'),
            'view'   => resource_path('views/pages/teachers/view.blade.php'),
        ];

        foreach ($views as $name => $path) {
            $content = (string) file_get_contents($path);
            $noComments = preg_replace('/<!--.*?-->/s', '', $content) ?? $content;

            $this->assertStringNotContainsString('x-html', $content, "{$name} must not use x-html");
            $this->assertSame(0, preg_match('/<select\b/i', $noComments), "{$name} must not contain native <select>");
            $this->assertSame(0, preg_match('/\b(alert|confirm)\s*\(/', $noComments), "{$name} must not call native alert()/confirm()");
            $this->assertSame(0, preg_match('/[\x{0980}-\x{09FF}]/u', str_replace('৳', '', $content)), "{$name} must not contain Bengali text");
            $this->assertSame(0, preg_match('/\bgray-(450|455|550|555|650|850)\b/', $content), "{$name} must not use invalid gray-* shades");
            $this->assertStringNotContainsString('translate-x-4.5', $content, "{$name} must use Tailwind v3 compatible spacing");
        }

        $createContent = (string) file_get_contents($views['create']);
        $this->assertSame(0, preg_match('/<input\b[^>]*type=["\']time["\']/i', $createContent), 'create must not use native <input type="time">');
        $this->assertStringContainsString('openTimePicker', $createContent);
        $this->assertStringContainsString('create_login_account', $createContent);
        $this->assertStringContainsString('custom_in_time', $createContent);
        $this->assertStringContainsString('custom_out_time', $createContent);
        $this->assertStringContainsString('custom_late_time_end', $createContent);
        $this->assertStringContainsString('defaultTiming', $createContent);

        $editContent = (string) file_get_contents($views['edit']);
        $this->assertSame(0, preg_match('/<input\b[^>]*type=["\']time["\']/i', $editContent), 'edit must not use native <input type="time">');
        $this->assertStringContainsString('openTimePicker', $editContent);
        $this->assertStringContainsString('login_action', $editContent);
        $this->assertStringContainsString('suspension_reason', $editContent);
        $this->assertStringContainsString('custom_in_time', $editContent);
        $this->assertStringContainsString('custom_out_time', $editContent);
        $this->assertStringContainsString('custom_late_time_end', $editContent);
        $this->assertStringContainsString('defaultTiming', $editContent);

        $indexContent = (string) file_get_contents($views['index']);
        $this->assertStringContainsString('In–Out Timing', $indexContent);
        $this->assertStringContainsString('No Login', $indexContent);
        $this->assertStringContainsString('Login Suspended', $indexContent);

        $viewContent = (string) file_get_contents($views['view']);
        $this->assertStringContainsString('In–Out Timing', $viewContent);
        $this->assertStringContainsString('Dashboard Login', $viewContent);
    }
}
