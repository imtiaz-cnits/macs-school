<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeachersStaffsModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected Teacher $superAdminTeacher;
    protected User $regularTeacherUser;
    protected Teacher $regularTeacher;

    protected function setUp(): void
    {
        parent::setUp();

        $saRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $teacherRole = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher and Staffs']);

        $this->superAdmin = User::create([
            'name'     => 'System Owner',
            'email'    => 'owner.super@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$saRole->id]);

        $this->superAdminTeacher = Teacher::create([
            'user_id'      => $this->superAdmin->id,
            'employee_id'  => 'TEA-SA-001',
            'biometric_id' => '10001',
            'designation'  => 'Super Admin',
            'department'   => 'Administration',
            'phone'        => '01700000001',
            'address'      => 'Campus HQ',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        $this->regularTeacherUser = User::create([
            'name'     => 'Rafiqul Islam',
            'email'    => 'rafiq.teacher@macsschool.test',
            'password' => Hash::make('secret123'),
        ]);
        $this->regularTeacherUser->roles()->syncWithoutDetaching([$teacherRole->id]);

        $this->regularTeacher = Teacher::create([
            'user_id'      => $this->regularTeacherUser->id,
            'employee_id'  => 'TEA-REG-001',
            'biometric_id' => '10002',
            'designation'  => 'Assistant Teacher',
            'department'   => 'Mathematics',
            'phone'        => '01700000002',
            'address'      => 'Pabna Sadar',
            'gender'       => 'Male',
            'blood_group'  => 'O+',
            'joining_date' => '2026-02-01',
            'created_by'   => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin);
    }

    public function test_super_admin_is_unconditionally_excluded_from_listings_probes_options_and_dashboard_kpi(): void
    {
        // Even logged in AS Super Admin, directory JSON excludes the Super Admin teacher row
        $listRes = $this->getJson(route('ajax.teachers.index'))->assertOk();
        $ids = collect($listRes->json('teacherData'))->pluck('id')->all();

        $this->assertContains($this->regularTeacher->id, $ids);
        $this->assertNotContains($this->superAdminTeacher->id, $ids);

        // Direct page and AJAX probes targeting Super Admin teacher row fail closed with 404
        $this->get('/teachers-staffs/' . $this->superAdminTeacher->id)->assertNotFound();
        $this->get('/teachers-staffs/' . $this->superAdminTeacher->id . '/edit')->assertNotFound();
        $this->getJson('/ajax/teachers/' . $this->superAdminTeacher->id)->assertNotFound();
        $this->putJson('/ajax/teachers/' . $this->superAdminTeacher->id, [
            'name'         => 'Tamper Attempt',
            'email'        => 'tamper@macsschool.test',
            'employee_id'  => 'TEA-SA-001',
            'designation'  => 'Hacked',
            'phone'        => '01700000001',
            'address'      => 'Nowhere',
            'gender'       => 'Male',
            'joining_date' => '2026-01-01',
        ])->assertNotFound();
        $this->deleteJson('/ajax/teachers/' . $this->superAdminTeacher->id)->assertNotFound();
        $this->postJson('/ajax/teachers/' . $this->superAdminTeacher->id . '/push-to-device')->assertNotFound();

        // Underlying DB row stays strictly untouched
        $this->assertDatabaseHas('teachers', ['id' => $this->superAdminTeacher->id]);

        // Dashboard KPI count excludes Super Admin row (1, not 2)
        $this->get(route('dashboard.dashboard'))
            ->assertOk()
            ->assertViewHas('totalTeachers', 1);

        // Searchable dropdown options exclude Super Admin's designation & department
        $createPage = $this->get('/teachers-staffs/add')->assertOk();
        $createPage->assertViewHas('designationOptions', function (array $opts): bool {
            return in_array('Assistant Teacher', $opts, true)
                && !in_array('Super Admin', $opts, true);
        });
        $createPage->assertViewHas('departmentOptions', function (array $opts): bool {
            return in_array('Mathematics', $opts, true)
                && !in_array('Administration', $opts, true);
        });
    }

    public function test_new_urls_legacy_redirects_and_sidebar_menu_match_option_1b(): void
    {
        $id = $this->regularTeacher->id;

        $indexRes = $this->get('/teachers-staffs')->assertOk();
        $indexRes->assertSee('Teachers &amp; Staffs', false);

        // Verify sidebar omits separate Add Teacher submenu item
        $html = $indexRes->getContent();
        $this->assertStringNotContainsString('<span>Add Teacher</span>', $html);
        $this->assertStringNotContainsString('<span class="sidebar-text">Add Teacher</span>', $html);
        $this->assertStringNotContainsString('<span>Teachers List</span>', $html);
        $this->assertStringNotContainsString('Staff Management', $html);

        $this->get('/teachers-staffs/add')->assertOk();
        $this->get("/teachers-staffs/{$id}")->assertOk();
        $this->get("/teachers-staffs/{$id}/edit")->assertOk();

        // Legacy URLs cleanly redirect to new /teachers-staffs* URLs
        $this->get('/teachers')->assertStatus(301)->assertRedirect('/teachers-staffs');
        $this->get('/teacher/add')->assertStatus(301)->assertRedirect('/teachers-staffs/add');
        $this->get("/teacher/view/{$id}")->assertStatus(301)->assertRedirect("/teachers-staffs/{$id}");
        $this->get("/teacher/edit/{$id}")->assertStatus(301)->assertRedirect("/teachers-staffs/{$id}/edit");
    }

    public function test_store_update_filters_and_distinct_dropdown_persistence_work_with_option_3a(): void
    {
        // Create member with new inline Designation & Department (with messy whitespace)
        $this->postJson('/ajax/teachers', [
            'name'         => 'Nusrat Jahan',
            'email'        => 'nusrat@macsschool.test',
            'password'     => 'StrongPass123',
            'employee_id'  => 'TEA-NEW-777',
            'designation'  => '  Senior   Lecturer  ',
            'department'   => '  Robotics  ',
            'phone'        => '01811223344',
            'address'      => 'Jalalpur, Pabna',
            'gender'       => 'Female',
            'blood_group'  => 'AB+',
            'joining_date' => '2026-03-10',
        ])->assertCreated()
            ->assertJson(['status' => 'success']);

        $created = Teacher::where('employee_id', 'TEA-NEW-777')->firstOrFail();
        $this->assertSame('Senior Lecturer', $created->designation);
        $this->assertSame('Robotics', $created->department);
        $this->assertSame('Female', $created->gender);
        $this->assertSame('AB+', $created->blood_group);

        // Next /teachers-staffs/add load automatically includes the new values in dropdown options
        $this->get('/teachers-staffs/add')
            ->assertOk()
            ->assertViewHas('designationOptions', fn (array $opts): bool => in_array('Senior Lecturer', $opts, true))
            ->assertViewHas('departmentOptions', fn (array $opts): bool => in_array('Robotics', $opts, true));

        // Directory JSON supports designation & department filtering
        $filtered = $this->getJson('/ajax/teachers?designation=senior%20lecturer&department=robotics')->assertOk();
        $this->assertCount(1, $filtered->json('teacherData'));
        $this->assertSame($created->id, $filtered->json('teacherData.0.id'));

        // Update persists department, gender, blood_group properly
        $this->putJson("/ajax/teachers/{$created->id}", [
            'name'         => 'Nusrat Jahan',
            'email'        => 'nusrat@macsschool.test',
            'employee_id'  => 'TEA-NEW-777',
            'designation'  => 'Lab Coordinator',
            'department'   => 'Applied Science',
            'phone'        => '01811223344',
            'address'      => 'Jalalpur, Pabna',
            'gender'       => 'Female',
            'blood_group'  => 'A+',
            'joining_date' => '2026-03-10',
        ])->assertOk();

        $created->refresh();
        $this->assertSame('Lab Coordinator', $created->designation);
        $this->assertSame('Applied Science', $created->department);
        $this->assertSame('A+', $created->blood_group);

        // Invalid update returns 422 JSON instead of 500
        $this->putJson("/ajax/teachers/{$created->id}", [
            'name'         => '',
            'email'        => 'not-an-email',
            'employee_id'  => 'TEA-NEW-777',
            'designation'  => '',
            'phone'        => '01811223344',
            'address'      => 'Jalalpur',
            'gender'       => 'Female',
            'joining_date' => '2026-03-10',
        ])->assertStatus(422);
    }

    public function test_all_four_teacher_views_pass_design_guide_guardrails(): void
    {
        $files = [
            'index'  => resource_path('views/pages/teachers/index.blade.php'),
            'create' => resource_path('views/pages/teachers/create.blade.php'),
            'edit'   => resource_path('views/pages/teachers/edit.blade.php'),
            'view'   => resource_path('views/pages/teachers/view.blade.php'),
        ];

        foreach ($files as $name => $path) {
            $contents = file_get_contents($path);
            $this->assertNotFalse($contents, "Could not read {$name} view");

            $contentsWithoutComments = preg_replace('/<!--.*?-->/s', '', $contents) ?? $contents;

            $this->assertSame(0, preg_match('/<select\b/i', $contentsWithoutComments), "{$name} must not contain native <select>");
            $this->assertStringNotContainsString('cdn.tailwindcss.com', $contents, "{$name} must not duplicate Tailwind CDN");
            $this->assertStringNotContainsString('PIS-T-', $contents, "{$name} must not contain legacy PIS-T- branding");
            $this->assertStringNotContainsString('103.190.229.86', $contents, "{$name} must not hardcode raw biometric IP");
            $this->assertSame(0, preg_match('/\bgray-(450|455|550|555|650|850)\b/', $contents), "{$name} must not use invalid gray-* shades");

            if (in_array($name, ['create', 'edit'], true)) {
                $this->assertStringContainsString('showPassword', $contents, "{$name} must contain password eye toggle");
                $this->assertStringContainsString('Add New Designation', $contents, "{$name} must contain inline + Designation button");
                $this->assertStringContainsString('Add New Department', $contents, "{$name} must contain inline + Department button");
            }
        }
    }
}
