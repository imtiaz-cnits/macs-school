<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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

    private function makeGdUploadedPhoto(int $width, int $height, string $format): UploadedFile
    {
        $ext = $format === 'jpeg' ? 'jpg' : $format;
        $tmpPath = tempnam(sys_get_temp_dir(), 'teacher_gd_') . '.' . $ext;

        $img = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($img);

        $bg = imagecolorallocate($img, 0, 142, 214);
        $accent = imagecolorallocate($img, 0, 154, 73);
        imagefilledrectangle($img, 0, 0, $width, $height, $bg);
        imagefilledellipse($img, (int) ($width / 2), (int) ($height / 2), (int) ($width / 2), (int) ($height / 2), $accent);

        $ok = match ($format) {
            'png'  => imagepng($img, $tmpPath, 1),
            'webp' => imagewebp($img, $tmpPath, 90),
            default => imagejpeg($img, $tmpPath, 95),
        };
        imagedestroy($img);
        $this->assertTrue($ok, "Failed generating {$format} GD test image");

        $mime = match ($format) {
            'png'  => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return new UploadedFile($tmpPath, "portrait.{$ext}", $mime, null, true);
    }

    public function test_create_teacher_auto_optimizes_oversized_png_and_webp_photos(): void
    {
        Storage::fake('public');

        $pngFile = $this->makeGdUploadedPhoto(1600, 1200, 'png');
        $webpFile = function_exists('imagewebp') ? $this->makeGdUploadedPhoto(1400, 1400, 'webp') : null;

        try {
            $this->postJson('/ajax/teachers', [
                'name'         => 'Kamrul Hasan',
                'email'        => 'kamrul.photo@macsschool.test',
                'password'     => 'StrongPass123',
                'employee_id'  => 'TEA-IMG-001',
                'designation'  => 'Senior Teacher',
                'department'   => 'Science',
                'phone'        => '01711223344',
                'address'      => 'Jalalpur, Pabna',
                'gender'       => 'Male',
                'joining_date' => '2026-04-01',
                'photo'        => $pngFile,
            ])->assertCreated();

            $created = Teacher::where('employee_id', 'TEA-IMG-001')->firstOrFail();
            $this->assertNotNull($created->photo);
            $this->assertStringStartsWith('teacher_photos/', $created->photo);
            $this->assertStringEndsWith('.jpg', $created->photo);
            Storage::disk('public')->assertExists($created->photo);

            $dims = getimagesize(Storage::disk('public')->path($created->photo));
            $this->assertIsArray($dims);
            $this->assertSame(600, $dims[0]);
            $this->assertSame(450, $dims[1]);

            if ($webpFile !== null) {
                $this->postJson('/ajax/teachers', [
                    'name'         => 'Farhana Yasmin',
                    'email'        => 'farhana.webp@macsschool.test',
                    'password'     => 'StrongPass123',
                    'employee_id'  => 'TEA-IMG-002',
                    'designation'  => 'Assistant Teacher',
                    'department'   => 'English',
                    'phone'        => '01722334455',
                    'address'      => 'Jalalpur, Pabna',
                    'gender'       => 'Female',
                    'joining_date' => '2026-04-02',
                    'photo'        => $webpFile,
                ])->assertCreated();

                $webpTeacher = Teacher::where('employee_id', 'TEA-IMG-002')->firstOrFail();
                $this->assertStringStartsWith('teacher_photos/', (string) $webpTeacher->photo);
                $this->assertStringEndsWith('.jpg', (string) $webpTeacher->photo);
                Storage::disk('public')->assertExists($webpTeacher->photo);

                $webpDims = getimagesize(Storage::disk('public')->path($webpTeacher->photo));
                $this->assertIsArray($webpDims);
                $this->assertLessThanOrEqual(600, $webpDims[0]);
                $this->assertLessThanOrEqual(600, $webpDims[1]);
            }
        } finally {
            @unlink($pngFile->getRealPath());
            if ($webpFile !== null) {
                @unlink($webpFile->getRealPath());
            }
        }
    }

    public function test_update_teacher_photo_optimizes_replacement_and_deletes_old_photo(): void
    {
        Storage::fake('public');

        $oldPath = 'teacher_photos/old_legacy_portrait.jpg';
        Storage::disk('public')->put($oldPath, 'old-photo-bytes');
        $this->regularTeacher->update(['photo' => $oldPath]);

        $newJpeg = $this->makeGdUploadedPhoto(1500, 1000, 'jpeg');

        try {
            $this->putJson("/ajax/teachers/{$this->regularTeacher->id}", [
                'name'         => 'Rafiqul Islam',
                'email'        => 'rafiq.teacher@macsschool.test',
                'employee_id'  => 'TEA-REG-001',
                'designation'  => 'Assistant Teacher',
                'department'   => 'Mathematics',
                'phone'        => '01700000002',
                'address'      => 'Pabna Sadar',
                'gender'       => 'Male',
                'blood_group'  => 'O+',
                'joining_date' => '2026-02-01',
                'photo'        => $newJpeg,
            ])->assertOk();

            $this->regularTeacher->refresh();
            $this->assertNotSame($oldPath, $this->regularTeacher->photo);
            $this->assertStringStartsWith('teacher_photos/', (string) $this->regularTeacher->photo);
            $this->assertStringEndsWith('.jpg', (string) $this->regularTeacher->photo);
            Storage::disk('public')->assertExists($this->regularTeacher->photo);
            Storage::disk('public')->assertMissing($oldPath);

            $dims = getimagesize(Storage::disk('public')->path($this->regularTeacher->photo));
            $this->assertIsArray($dims);
            $this->assertSame(600, $dims[0]);
            $this->assertSame(400, $dims[1]);
        } finally {
            @unlink($newJpeg->getRealPath());
        }
    }

    public function test_teacher_photo_over_5mb_is_rejected_with_422(): void
    {
        Storage::fake('public');

        $existingPath = 'teacher_photos/existing_keep.jpg';
        Storage::disk('public')->put($existingPath, 'keep-me');
        $this->regularTeacher->update(['photo' => $existingPath]);

        $oversized = UploadedFile::fake()->image('huge_camera.jpg')->size(5200);

        $this->postJson('/ajax/teachers', [
            'name'         => 'Too Big',
            'email'        => 'toobig@macsschool.test',
            'password'     => 'StrongPass123',
            'employee_id'  => 'TEA-BIG-001',
            'designation'  => 'Teacher',
            'phone'        => '01799999999',
            'address'      => 'Pabna',
            'gender'       => 'Male',
            'joining_date' => '2026-04-03',
            'photo'        => $oversized,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        $this->putJson("/ajax/teachers/{$this->regularTeacher->id}", [
            'name'         => 'Rafiqul Islam',
            'email'        => 'rafiq.teacher@macsschool.test',
            'employee_id'  => 'TEA-REG-001',
            'designation'  => 'Assistant Teacher',
            'phone'        => '01700000002',
            'address'      => 'Pabna Sadar',
            'gender'       => 'Male',
            'joining_date' => '2026-02-01',
            'photo'        => $oversized,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['photo']);

        Storage::disk('public')->assertExists($existingPath);
        $this->assertCount(1, Storage::disk('public')->files('teacher_photos'));
    }
}
