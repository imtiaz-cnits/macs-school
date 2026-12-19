<?php

namespace Tests\Feature;

use App\Http\Controllers\CertificateController;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\User;
use App\Services\AccessControlService;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CertificateHubTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private Branch $branchMain;
    private Branch $branchSecond;
    private SessionYear $session2025;
    private SessionYear $session2026;
    private SessionYear $session2027;
    private Shift $morningShift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::create([
            'name'     => 'MACS Super Admin',
            'email'    => 'super_cert@macsschool.edu.bd',
            'password' => Hash::make('Password123!'),
        ]);
        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin->assignRole($superRole);
        $this->actingAs($this->superAdmin);

        $this->branchMain = Branch::create([
            'branch_name' => 'Jalalpur Branch',
            'user_id'     => $this->superAdmin->id,
        ]);

        $this->branchSecond = Branch::create([
            'branch_name' => 'City Branch',
            'user_id'     => $this->superAdmin->id,
        ]);

        $this->session2025 = SessionYear::create([
            'session_name' => '2025',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->session2026 = SessionYear::create([
            'session_name' => '2026',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->session2027 = SessionYear::create([
            'session_name' => '2027',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->morningShift = Shift::create([
            'shift_name' => 'Morning Student',
            'type'       => 'student',
            'user_id'    => $this->superAdmin->id,
        ]);
    }

    private function createStudent(
        Classes $class,
        Section $section,
        string $roll,
        string $name,
        string $gender = 'Male',
        ?string $photo = 'img/boy.png',
        ?string $identity = null,
        string $status = 'Active',
        ?SessionYear $session = null,
        ?Branch $branch = null
    ): Student {
        static $seq = 100;
        $seq++;

        return Student::create([
            'student_identity'      => $identity ?? sprintf('26%03d%05d', $class->id, $seq),
            'student_name'          => $name,
            'roll_number'           => $roll,
            'dob'                   => '2014-05-01',
            'gender'                => $gender,
            'religion'              => 'Islam',
            'photo'                 => $photo,
            'father_name'           => 'Father ' . $roll,
            'father_mobile'         => '01710000001',
            'mother_name'           => 'Mother ' . $roll,
            'mother_mobile'         => '01720000001',
            'guardian_name'         => 'Father ' . $roll,
            'guardian_mobile'       => '01710000001',
            'branch_id'             => ($branch ?? $this->branchMain)->id,
            'session_year_id'       => ($session ?? $this->session2026)->id,
            'class_id'              => $class->id,
            'section_id'            => $section->id,
            'shift_id'              => $this->morningShift->id,
            'status'                => $status,
            'sms_status'            => 'Active',
            'present_village'       => 'Jalalpur',
            'present_post_office'   => 'Jalalpur',
            'present_district'      => 'Pabna',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district'    => 'Pabna',
            'permanent_division'    => 'Rajshahi',
            'user_id'               => $this->superAdmin->id,
        ]);
    }

    private function createMinimalValidJpegBytes(): string
    {
        $img = imagecreatetruecolor(24, 30);
        $bg = imagecolorallocate($img, 0, 142, 214);
        imagefill($img, 0, 0, $bg);
        ob_start();
        imagejpeg($img, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);

        return $bytes;
    }

    /**
     * Test 1: RBAC parity across all 5 canonical roles on GET /certificates, GET /ajax/certificates/students, and POST /certificates/generate.
     */
    public function test_rbac_parity_on_certificate_hub_endpoints(): void
    {
        (new RbacCatalogSeeder())->run();

        $classNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);
        $sectionA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $student = $this->createStudent($classNursery, $sectionA, '1', 'RBAC Nursery Student');

        $expectations = [
            'admin'            => 200,
            'principal'        => 200,
            'office-assistant' => 200,
            'teacher'          => 403,
            'account-manager'  => 403,
        ];

        foreach ($expectations as $slug => $expectedStatus) {
            $role = Role::where('slug', $slug)->firstOrFail();
            $actor = User::create([
                'name'     => ucfirst($slug) . ' Certificate Tester',
                'email'    => "{$slug}.cert@macsschool.edu.bd",
                'password' => Hash::make('Password123!'),
            ]);
            $actor->assignRole($role);
            app(AccessControlService::class)->forgetAllCache();

            $this->actingAs($actor)
                ->get(route('certificates.index'))
                ->assertStatus($expectedStatus);

            $this->actingAs($actor)
                ->get(route('certificates.students', [
                    'mode'            => 'class_roll',
                    'session_year_id' => $this->session2026->id,
                    'branch_id'       => $this->branchMain->id,
                    'class_id'        => $classNursery->id,
                ]))
                ->assertStatus($expectedStatus);

            $genResp = $this->actingAs($actor)->post(route('certificates.generate'), [
                'student_id' => $student->student_identity,
                'type'       => 'testimonial',
            ]);
            $genResp->assertStatus($expectedStatus);

            if ($expectedStatus === 200) {
                $this->assertSame('application/pdf', $genResp->headers->get('Content-Type'));
                $this->assertStringStartsWith('%PDF-', $genResp->getContent());
            }
        }
    }

    /**
     * Test 2: Index view passes smart Session/Branch defaults, deduplicated classSections, conditional Section (>1), and enlarged Quick View photo markup.
     */
    public function test_index_view_metadata_conditional_section_and_avatar_markup(): void
    {
        $classNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $secB = Section::create(['section_name' => 'Section B', 'user_id' => $this->superAdmin->id]);

        // Even when next year (2027) has a few early admissions, defaultSessionId prefers the running current academic year (2026) with active students
        $this->createStudent($classNursery, $secA, '1', 'Nursery One', 'Female', 'img/boy.png', null, 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classNursery, $secA, '2', 'Nursery Two', 'Male', 'img/boy.png', null, 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classEight, $secA, '1', 'Eight A One', 'Male', 'img/boy.png', null, 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classEight, $secB, '1', 'Eight B One', 'Female', 'img/boy.png', null, 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classNursery, $secA, '1', 'Early Admission 2027', 'Male', 'img/boy.png', null, 'Active', $this->session2027, $this->branchMain);

        $response = $this->actingAs($this->superAdmin)->get(route('certificates.index'));
        $response->assertOk();

        $response->assertViewHas('defaultSessionId', $this->session2026->id);
        $response->assertViewHas('defaultBranchId', $this->branchMain->id);

        $classSections = $response->viewData('classSections');
        $this->assertCount(1, $classSections[$classNursery->id]);
        $this->assertCount(2, $classSections[$classEight->id]);
        $this->assertSame(['Section A', 'Section B'], array_column($classSections[$classEight->id], 'section_name'));

        $html = $response->getContent();
        $this->assertStringContainsString('availableSections.length > 1', $html);
        $this->assertStringNotContainsString('availableSections.length > 0', $html);
        $this->assertStringNotContainsString('PIS-2026', $html);
        $this->assertStringContainsString('w-20 h-24', $html);
        $this->assertStringContainsString('object-cover object-top block', $html);
        $this->assertStringContainsString('x-on:error=', $html);
        $this->assertStringContainsString('name="last_exam_name"', $html);
        $this->assertSame(1, substr_count($html, 'alpinejs@3'), 'Certificate Hub must not load a duplicate Alpine.js script.');
    }

    /**
     * Test 3: Session/Branch filtering, Bangla numeral normalization, leading-zero matching, and SQLite-safe natural sorting.
     */
    public function test_class_roll_ajax_filters_by_session_branch_bangla_digits_and_sorts_naturally(): void
    {
        $classFive = Classes::create(['class_name' => 'Five', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        $this->createStudent($classFive, $secA, '10', 'Student Ten', 'Male', null, '2600500010', 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classFive, $secA, '2', 'Student Two', 'Female', null, '2600500002', 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classFive, $secA, '1', 'Student One', 'Male', null, '2600500001', 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classFive, $secA, '1', 'Other Session Student', 'Male', null, '2700500001', 'Active', $this->session2027, $this->branchMain);
        $this->createStudent($classFive, $secA, '1', 'Other Branch Student', 'Male', null, '2600599001', 'Active', $this->session2026, $this->branchSecond);

        // Full class roster for session2026 + branchMain must sort naturally: 1, 2, 10
        $rosterResp = $this->actingAs($this->superAdmin)->getJson(route('certificates.students', [
            'mode'            => 'class_roll',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branchMain->id,
            'class_id'        => $classFive->id,
        ]));
        $rosterResp->assertOk();
        $roster = $rosterResp->json();
        $this->assertCount(3, $roster);
        $this->assertSame(['1', '2', '10'], array_column($roster, 'roll_number'));

        // Bangla digit roll lookup ("০২" -> "2")
        $banglaResp = $this->actingAs($this->superAdmin)->getJson(route('certificates.students', [
            'mode'            => 'class_roll',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branchMain->id,
            'class_id'        => $classFive->id,
            'roll_number'     => '০২',
        ]));
        $banglaResp->assertOk();
        $this->assertCount(1, $banglaResp->json());
        $this->assertSame('Student Two', $banglaResp->json('0.student_name'));
        $this->assertSame('2026', $banglaResp->json('0.session_name'));
        $this->assertSame('Jalalpur Branch', $banglaResp->json('0.branch_name'));
    }

    /**
     * Test 4 (Option 2A): Inactive / alumni students are hidden from Class & Roll mode, but searchable via Direct Student ID and eligible for TC/Testimonial PDF.
     */
    public function test_inactive_alumni_student_policy_option_2a(): void
    {
        $classTen = Classes::create(['class_name' => 'Ten', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        $activeStudent = $this->createStudent($classTen, $secA, '1', 'Current Ten Active', 'Male', null, '2601000001', 'Active', $this->session2026, $this->branchMain);
        $inactiveAlumni = $this->createStudent($classTen, $secA, '1', 'Former Ten Alumni', 'Female', 'img/boy.png', '2501000099', 'Inactive', $this->session2025, $this->branchMain);

        // Class & Roll mode excludes Inactive students completely
        $filterResp = $this->actingAs($this->superAdmin)->getJson(route('certificates.students', [
            'mode'            => 'class_roll',
            'session_year_id' => $this->session2025->id,
            'branch_id'       => $this->branchMain->id,
            'class_id'        => $classTen->id,
        ]));
        $filterResp->assertOk();
        $this->assertCount(0, $filterResp->json());

        // Direct Student ID mode finds the Inactive alumni across sessions (even with Bangla digits!)
        $directResp = $this->actingAs($this->superAdmin)->getJson(route('certificates.students', [
            'mode'   => 'direct_id',
            'search' => '২৫০১০০০০৯৯',
        ]));
        $directResp->assertOk();
        $this->assertCount(1, $directResp->json());
        $this->assertSame($inactiveAlumni->student_identity, $directResp->json('0.student_identity'));
        $this->assertSame('Inactive', $directResp->json('0.status'));
        $this->assertSame('2025', $directResp->json('0.session_name'));
        $this->assertStringContainsString('img/girl_thumb.png', $directResp->json('0.photo_url'));

        // Generating TC & Testimonial for the Inactive alumni via Direct Student ID succeeds
        foreach (['tc', 'testimonial'] as $certType) {
            $pdfResp = $this->actingAs($this->superAdmin)->post(route('certificates.generate'), [
                'student_id'       => $inactiveAlumni->student_identity,
                'type'             => $certType,
                'leaving_reason'   => 'Completed Secondary Education',
                'last_exam_result' => 'GPA 5.00',
            ]);
            $pdfResp->assertOk();
            $this->assertSame('application/pdf', $pdfResp->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());
        }

        $this->assertNotSame($activeStudent->id, $inactiveAlumni->id);
    }

    /**
     * Test 5: Multi-section roll collision in Class Eight triggers disambiguation instead of silently picking the first student.
     */
    public function test_multi_section_roll_disambiguation_in_class_eight(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $secB = Section::create(['section_name' => 'Section B', 'user_id' => $this->superAdmin->id]);

        $this->createStudent($classEight, $secA, '1', 'Eight SecA Roll1', 'Male', null, '2600800101', 'Active', $this->session2026, $this->branchMain);
        $this->createStudent($classEight, $secB, '1', 'Eight SecB Roll1', 'Female', null, '2600800201', 'Active', $this->session2026, $this->branchMain);

        // AJAX roll lookup with section_id=all returns both matches so UI prompts user to choose
        $ajaxResp = $this->actingAs($this->superAdmin)->getJson(route('certificates.students', [
            'mode'            => 'class_roll',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branchMain->id,
            'class_id'        => $classEight->id,
            'section_id'      => 'all',
            'roll_number'     => '1',
        ]));
        $ajaxResp->assertOk();
        $this->assertCount(2, $ajaxResp->json());

        // POST /certificates/generate without specific section rejects ambiguity cleanly (no silent ->first()!)
        $ambiguousResp = $this->actingAs($this->superAdmin)->post(route('certificates.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branchMain->id,
            'class_id'        => $classEight->id,
            'section_id'      => 'all',
            'roll_number'     => '1',
            'type'            => 'testimonial',
        ]);
        $ambiguousResp->assertRedirect();
        $ambiguousResp->assertSessionHas('error');
        $this->assertStringContainsString('Multiple active students share Roll Number', (string) session('error'));

        // Providing explicit Section B succeeds cleanly
        $resolvedResp = $this->actingAs($this->superAdmin)->post(route('certificates.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branchMain->id,
            'class_id'        => $classEight->id,
            'section_id'      => $secB->id,
            'roll_number'     => '1',
            'type'            => 'testimonial',
        ]);
        $resolvedResp->assertOk();
        $this->assertSame('application/pdf', $resolvedResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $resolvedResp->getContent());
    }

    /**
     * Test 6 (Option 3A): Photo URL & gender-aware fallback resolution across stale img/boy.png, NULL/missing, real JPEG, spoofed SVG, and traversal paths.
     */
    public function test_photo_url_and_gender_fallback_resolution(): void
    {
        Storage::fake('public');

        $classFour = Classes::create(['class_name' => 'Four', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        Storage::disk('public')->put('student_photos/real_student.jpg', $this->createMinimalValidJpegBytes());
        Storage::disk('public')->put('student_photos/spoofed_svg.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $femaleStaleBoy = $this->createStudent($classFour, $secA, '1', 'Female Stale Boy', 'Female', 'img/boy.png');
        $maleNull = $this->createStudent($classFour, $secA, '2', 'Male Null Photo', 'Male', null);
        $maleMissing = $this->createStudent($classFour, $secA, '3', 'Male Missing Photo', 'Male', 'student_photos/does_not_exist.jpg');
        $femaleRealJpeg = $this->createStudent($classFour, $secA, '4', 'Female Real JPEG', 'Female', 'student_photos/real_student.jpg');
        $femaleSpoofed = $this->createStudent($classFour, $secA, '5', 'Female Spoofed SVG', 'Female', 'student_photos/spoofed_svg.jpg');
        $maleTraversal = $this->createStudent($classFour, $secA, '6', 'Male Traversal', 'Male', '../../.env');

        /** @var CertificateController $controller */
        $controller = app(CertificateController::class);

        // 1) Female with stale img/boy.png -> girl_thumb.png (NEVER boy.png!)
        $res1 = $controller->resolveStudentPhotoUrls($femaleStaleBoy);
        $this->assertStringEndsWith('/img/girl_thumb.png', $res1['photo_url']);
        $this->assertStringEndsWith('/img/girl_thumb.png', $res1['fallback_photo_url']);
        $this->assertStringNotContainsString('boy', $res1['photo_url']);

        // 2) Male with NULL or missing photo -> boy_thumb.png
        $res2 = $controller->resolveStudentPhotoUrls($maleNull);
        $this->assertStringEndsWith('/img/boy_thumb.png', $res2['photo_url']);
        $res3 = $controller->resolveStudentPhotoUrls($maleMissing);
        $this->assertStringEndsWith('/img/boy_thumb.png', $res3['photo_url']);

        // 3) Valid uploaded JPEG on public disk -> storage/student_photos/real_student.jpg + girl_thumb fallback
        $res4 = $controller->resolveStudentPhotoUrls($femaleRealJpeg);
        $this->assertStringEndsWith('/storage/student_photos/real_student.jpg', $res4['photo_url']);
        $this->assertStringEndsWith('/img/girl_thumb.png', $res4['fallback_photo_url']);

        // 4) Spoofed SVG & path traversal -> safely fall back to gender-matched thumbnails
        $res5 = $controller->resolveStudentPhotoUrls($femaleSpoofed);
        $this->assertStringEndsWith('/img/girl_thumb.png', $res5['photo_url']);
        $res6 = $controller->resolveStudentPhotoUrls($maleTraversal);
        $this->assertStringEndsWith('/img/boy_thumb.png', $res6['photo_url']);
    }

    /**
     * Test 7: Security whitelist on certificate type & valid PDF streaming with sanitized Content-Disposition across all 3 types.
     */
    public function test_type_whitelist_security_and_all_three_certificate_pdfs(): void
    {
        $classSix = Classes::create(['class_name' => 'Six', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $student = $this->createStudent($classSix, $secA, '5', 'Md. Rahim / "Test" Ali', 'Male', null, '2600600005');

        // Reject arbitrary / path-traversal certificate types
        foreach (['../../etc/passwd', 'unknown', 'index'] as $badType) {
            $badResp = $this->actingAs($this->superAdmin)->post(route('certificates.generate'), [
                'student_id' => $student->student_identity,
                'type'       => $badType,
            ]);
            $badResp->assertSessionHasErrors('type');
        }

        // All 3 valid types stream genuine %PDF- with clean sanitized filename
        foreach (['testimonial', 'tc', 'general'] as $validType) {
            $resp = $this->actingAs($this->superAdmin)->post(route('certificates.generate'), [
                'student_id' => $student->student_identity,
                'type'       => $validType,
                'issue_date' => '2026-12-18',
            ]);
            $resp->assertOk();
            $this->assertSame('application/pdf', $resp->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $resp->getContent());

            $disposition = (string) $resp->headers->get('Content-Disposition');
            $this->assertStringContainsString("{$validType}_Md_Rahim_Test_Ali.pdf", $disposition);
        }
    }

    /**
     * Test 8: Unified redesign enforces all 6 owner rules (no seal, no auto-signature, no Prepared By,
     * Option 1A footer, Option 2A local fonts, center-aligned body, Est. 2007, no Base64 bloat, strict 1 page).
     */
    public function test_redesigned_templates_enforce_branding_fonts_footer_center_align_and_single_page(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $branchEkdanto = Branch::create(['branch_name' => 'Ekdanto Branch', 'user_id' => $this->superAdmin->id]);

        $studentJalalpur = $this->createStudent(
            $classEight,
            $secA,
            '12',
            'Muhammad Abdullah Al Faruque Rahman',
            'Male',
            null,
            '2600800012',
            'Active',
            $this->session2026,
            $this->branchMain
        );
        $studentJalalpur->update([
            'father_name' => 'Md.Abdur Rahman Chowdhury Senior',
            'mother_name' => 'Most. Fatema Begum Khatun Chowdhury',
        ]);

        $studentEkdanto = $this->createStudent(
            $classEight,
            $secA,
            '1',
            'Ekdanto Transfer Student',
            'Female',
            null,
            '2600805001',
            'Active',
            $this->session2026,
            $branchEkdanto
        );

        /** @var CertificateController $controller */
        $controller = app(CertificateController::class);
        $fontPaths = $controller->resolveCertificateFontPaths();
        $logoSrc = str_replace('\\', '/', public_path('img/macs_logo.jpeg'));

        $this->assertNotNull($fontPaths['cinzel_bold']);
        $this->assertNotNull($fontPaths['great_vibes_regular']);
        $this->assertNotNull($fontPaths['eb_garamond_regular']);
        $this->assertNotNull($fontPaths['inter_bold']);

        foreach (['general', 'tc', 'testimonial'] as $type) {
            $html = view("pages.templates.certificates.{$type}", [
                'student'            => $studentJalalpur->fresh(['schoolClass', 'section', 'sessionYear', 'branch']),
                'date'               => '2026-12-20',
                'issueDateFormatted' => '20 Dec, 2026',
                'leaving_reason'     => 'Family relocated to Dhaka city permanently due to guardian official job transfer order',
                'last_exam_name'     => 'Annual Exam 2026',
                'tc_exam_phrase'     => 'the Annual Exam 2026',
                'last_exam_result'   => 'Passed with GPA 5.00',
                'logoSrc'            => $logoSrc,
                'certNo'             => "MACS/TEST/{$type}/0012",
                'branchLocationLine' => $controller->formatBranchLocationLine($studentJalalpur),
                'fontPaths'          => $fontPaths,
            ])->render();

            // Removed legacy elements & Base64 bloat
            $this->assertStringNotContainsString('OFFICIAL SEAL', $html);
            $this->assertStringNotContainsString('ESTD 2005', $html);
            $this->assertStringNotContainsString('Estd. 2005', $html);
            $this->assertStringNotContainsString('PREPARED BY', $html);
            $this->assertStringNotContainsString('OFFICE ASSISTANT', $html);
            $this->assertStringNotContainsString('Office Assistant', $html);
            $this->assertStringNotContainsString('signature.png', $html);
            $this->assertStringNotContainsString('data:image/', $html);
            $this->assertStringNotContainsString('text-align: justify', $html);
            $this->assertStringNotContainsString('ROLL:', $html);

            // Required redesign elements (Rules 1-6 + 1A + 2A + Est. 2007)
            $this->assertStringContainsString('STUDENT ID:', $html);
            $this->assertStringContainsString('Est. 2007', $html);
            $this->assertStringContainsString('Jalalpur, Pabna Sadar, Pabna', $html);
            $this->assertStringContainsString('Issue Date:', $html);
            $this->assertStringContainsString('Certificate No:', $html);
            $this->assertStringContainsString('Academic Session:', $html);
            $this->assertStringContainsString('Campus Branch:', $html);
            $this->assertStringContainsString('PRINCIPAL', $html);
            $this->assertStringContainsString('text-align: center', $html);
            $this->assertStringContainsString("font-family: 'Great Vibes'", $html);
            $this->assertStringContainsString("font-family: 'Cinzel'", $html);
            $this->assertStringContainsString("font-family: 'EB Garamond'", $html);

            // Render real PDF & verify strictly 1 A4 Landscape page even under long stress-test text
            $pdfResp = $this->actingAs($this->superAdmin)->post(route('certificates.generate'), [
                'student_id'       => $studentJalalpur->student_identity,
                'type'             => $type,
                'issue_date'       => '2026-12-20',
                'leaving_reason'   => 'Family relocated to Dhaka city permanently due to guardian official job transfer order',
                'last_exam_result' => 'Passed with GPA 5.00',
            ]);
            $pdfResp->assertOk();
            $pdfBytes = $pdfResp->getContent();
            $this->assertStringStartsWith('%PDF-', $pdfBytes);

            $pageCount = preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdfBytes);
            $this->assertSame(1, $pageCount, "Certificate '{$type}' must fit strictly on 1 A4 Landscape page.");
        }

        // Dynamic branch address: Ekdanto must NOT hardcode "Pabna Sadar"
        $ekdantoLine = $controller->formatBranchLocationLine($studentEkdanto);
        $this->assertSame('Ekdanto Branch • Pabna • Bangladesh • Est. 2007', $ekdantoLine);
        $this->assertStringNotContainsString('Pabna Sadar', $ekdantoLine);
    }

    /**
     * Test 9 (Option 3B): TC auto last-exam resolution is orphan-proof, marks.updated_at-proof,
     * prevents duplicate "Exam examination" / "the the", supports zero-marks fallback & manual override.
     */
    public function test_tc_last_exam_auto_detection_grammar_orphan_immunity_and_manual_override(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $subjectId = DB::table('subjects')->insertGetId([
            'subject_name' => 'Mathematics',
            'class_id'     => $classEight->id,
            'user_id'      => $this->superAdmin->id,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        $studentMarked = $this->createStudent($classEight, $secA, '1', 'Marked TC Student', 'Male', null, '2600800100');
        $studentNoMarks = $this->createStudent($classEight, $secA, '2', 'No Marks Student', 'Female', null, '2600800101');
        $studentNoKeyword = $this->createStudent($classEight, $secA, '3', 'Custom Exam Keyword Student', 'Male', null, '2600800102');

        $examFirst = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'upcoming',
        ]);
        DB::table('exams')->where('id', $examFirst->id)->update(['created_at' => '2026-06-30 10:00:00']);

        $examAnnual = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'upcoming',
        ]);
        DB::table('exams')->where('id', $examAnnual->id)->update(['created_at' => '2026-11-15 10:00:00']);

        $examPlain = Exam::create([
            'name'            => 'Annual 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'upcoming',
        ]);
        DB::table('exams')->where('id', $examPlain->id)->update(['created_at' => '2026-11-20 10:00:00']);

        // Late edit on 1st Term Exam mark (2026-12-19) must NOT override Annual Exam 2026 (created 2026-11-15)
        DB::table('marks')->insert([
            [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branchMain->id,
                'exam_id'         => $examFirst->id,
                'class_id'        => $classEight->id,
                'section_id'      => $secA->id,
                'subject_id'      => $subjectId,
                'student_id'      => $studentMarked->id,
                'total_mark'      => 80,
                'created_at'      => '2026-07-10 10:00:00',
                'updated_at'      => '2026-12-19 23:00:00',
            ],
            [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branchMain->id,
                'exam_id'         => $examAnnual->id,
                'class_id'        => $classEight->id,
                'section_id'      => $secA->id,
                'subject_id'      => $subjectId,
                'student_id'      => $studentMarked->id,
                'total_mark'      => 90,
                'created_at'      => '2026-12-06 10:00:00',
                'updated_at'      => '2026-12-10 10:00:00',
            ],
            // Orphan mark row pointing to deleted exam_id 99999 must be ignored
            [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branchMain->id,
                'exam_id'         => 99999,
                'class_id'        => $classEight->id,
                'section_id'      => $secA->id,
                'subject_id'      => $subjectId,
                'student_id'      => $studentNoMarks->id,
                'total_mark'      => 75,
                'created_at'      => '2026-12-18 10:00:00',
                'updated_at'      => '2026-12-18 10:00:00',
            ],
            [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branchMain->id,
                'exam_id'         => $examPlain->id,
                'class_id'        => $classEight->id,
                'section_id'      => $secA->id,
                'subject_id'      => $subjectId,
                'student_id'      => $studentNoKeyword->id,
                'total_mark'      => 85,
                'created_at'      => '2026-12-01 10:00:00',
                'updated_at'      => '2026-12-01 10:00:00',
            ],
        ]);

        /** @var CertificateController $controller */
        $controller = app(CertificateController::class);

        $this->assertSame('Annual Exam 2026', $controller->resolveStudentLastExamName($studentMarked));
        $this->assertNull($controller->resolveStudentLastExamName($studentNoMarks));
        $this->assertSame('Annual 2026', $controller->resolveStudentLastExamName($studentNoKeyword));

        // Smart English grammar checks
        $this->assertSame('the Annual Exam 2026', $controller->formatTcExamPhrase('Annual Exam 2026'));
        $this->assertSame('the 2nd Term Exam 2026', $controller->formatTcExamPhrase('2nd Term Exam 2026'));
        $this->assertSame('the Annual 2026 examination', $controller->formatTcExamPhrase('Annual 2026'));
        $this->assertSame('the Half Yearly Exam 2026', $controller->formatTcExamPhrase('the Half Yearly Exam 2026'));
        $this->assertSame('the examination', $controller->formatTcExamPhrase(null));

        // AJAX roster payload includes last_exam_name
        $ajaxResp = $this->actingAs($this->superAdmin)->getJson(route('certificates.students', [
            'mode'            => 'class_roll',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branchMain->id,
            'class_id'        => $classEight->id,
        ]));
        $ajaxResp->assertOk();
        $rows = collect($ajaxResp->json())->keyBy('student_identity');
        $this->assertSame('Annual Exam 2026', $rows->get('2600800100')['last_exam_name']);
        $this->assertNull($rows->get('2600800101')['last_exam_name']);
        $this->assertSame('Annual 2026', $rows->get('2600800102')['last_exam_name']);

        // Manual override with accidental leading "the " succeeds cleanly without "the the"
        $overrideResp = $this->actingAs($this->superAdmin)->post(route('certificates.generate'), [
            'student_id'       => $studentMarked->student_identity,
            'type'             => 'tc',
            'last_exam_name'   => 'the Half Yearly Exam 2026',
            'last_exam_result' => 'GPA 4.68',
        ]);
        $overrideResp->assertOk();
        $this->assertSame('application/pdf', $overrideResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $overrideResp->getContent());

        // Zero-marks TC view renders clean fallback phrase
        $tcNoMarksHtml = view('pages.templates.certificates.tc', [
            'student'            => $studentNoMarks->fresh(['schoolClass', 'section', 'sessionYear', 'branch']),
            'date'               => '2026-12-20',
            'issueDateFormatted' => '20 Dec, 2026',
            'leaving_reason'     => 'To study in another institution',
            'last_exam_name'     => null,
            'tc_exam_phrase'     => $controller->formatTcExamPhrase(null),
            'last_exam_result'   => 'Passed Successfully',
            'logoSrc'            => '',
            'certNo'             => 'MACS/TC/2026/0101',
            'branchLocationLine' => $controller->formatBranchLocationLine($studentNoMarks),
            'fontPaths'          => $controller->resolveCertificateFontPaths(),
        ])->render();
        $this->assertStringContainsString('passed <span class="field-highlight">the examination</span> of Class', $tcNoMarksHtml);

        $tcAutoHtml = view('pages.templates.certificates.tc', [
            'student'            => $studentMarked->fresh(['schoolClass', 'section', 'sessionYear', 'branch']),
            'date'               => '2026-12-20',
            'issueDateFormatted' => '20 Dec, 2026',
            'leaving_reason'     => 'To study in another institution',
            'last_exam_name'     => 'Annual Exam 2026',
            'tc_exam_phrase'     => $controller->formatTcExamPhrase('Annual Exam 2026'),
            'last_exam_result'   => 'GPA 4.68',
            'logoSrc'            => '',
            'certNo'             => 'MACS/TC/2026/0100',
            'branchLocationLine' => $controller->formatBranchLocationLine($studentMarked),
            'fontPaths'          => $controller->resolveCertificateFontPaths(),
        ])->render();
        $this->assertStringContainsString('passed <span class="field-highlight">the Annual Exam 2026</span> of Class', $tcAutoHtml);
        $this->assertStringNotContainsString('Exam 2026 examination', $tcAutoHtml);
    }
}
