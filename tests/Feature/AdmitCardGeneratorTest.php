<?php

namespace Tests\Feature;

use App\Http\Controllers\AdmitCardController;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamRoutine;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\Results\AcademicProgressReportService;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdmitCardGeneratorTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private Branch $branch;
    private SessionYear $session2026;
    private SessionYear $session2027;
    private Exam $annual2026;
    private Exam $term12027;
    private Shift $morningShift;
    private Shift $dayShift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::create([
            'name'     => 'MACS Super Admin',
            'email'    => 'super_admit@macsschool.edu.bd',
            'password' => Hash::make('Password123!'),
        ]);
        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin->assignRole($superRole);
        $this->actingAs($this->superAdmin);

        $this->branch = Branch::create([
            'branch_name' => 'Jalalpur Branch',
            'user_id'     => $this->superAdmin->id,
        ]);

        $this->session2026 = SessionYear::create([
            'session_name' => '2026',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->session2027 = SessionYear::create([
            'session_name' => '2027',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->annual2026 = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'upcoming',
        ]);

        $this->term12027 = Exam::create([
            'name'            => '1st Term Exam 2027',
            'session_year_id' => $this->session2027->id,
            'status'          => 'upcoming',
        ]);

        $this->morningShift = Shift::create([
            'shift_name' => 'Morning Student',
            'type'       => 'student',
            'user_id'    => $this->superAdmin->id,
        ]);

        $this->dayShift = Shift::create([
            'shift_name' => 'Day Student',
            'type'       => 'student',
            'user_id'    => $this->superAdmin->id,
        ]);
    }

    private function createStudent(
        Classes $class,
        Section $section,
        Shift $shift,
        string $roll,
        string $name,
        string $gender = 'Male',
        ?string $photo = 'img/boy.png',
        ?string $identity = null,
        string $status = 'Active'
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
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $this->session2026->id,
            'class_id'              => $class->id,
            'section_id'            => $section->id,
            'shift_id'              => $shift->id,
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

    private function seedRoutines(Classes $class, Exam $exam, int $count, bool $withOneTimeOverride = false): void
    {
        $subjects = [
            'বাংলা ১ম পত্র',
            'বাংলা ২য় পত্র',
            'ইংরেজী ১ম পত্র',
            'ইংরেজী ২য় পত্র',
            'সাধারণ গণিত',
            'ধর্ম শিক্ষা',
            'জীব বিজ্ঞান / ভূগোল',
            'রসায়ন / অর্থনীতি',
            'পদার্থ / ইতিহাস',
            'বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান',
            'উচ্চতর গণিত / কৃষি শিক্ষা',
            'তথ্য ও যোগাযোগ প্রযুক্তি',
            'ড্রইং',
        ];

        for ($i = 0; $i < $count; $i++) {
            $sub = Subject::create([
                'class_id'     => $class->id,
                'subject_name' => $subjects[$i % count($subjects)],
                'subject_type' => 'Theory',
                'status'       => 'Active',
                'user_id'      => $this->superAdmin->id,
            ]);

            ExamRoutine::create([
                'session_year_id' => $this->session2026->id,
                'exam_id'         => $exam->id,
                'class_id'        => $class->id,
                'subject_id'      => $sub->id,
                'exam_date'       => sprintf('2026-11-%02d', 15 + $i),
                'start_time'      => '09:00:00',
                'end_time'        => ($withOneTimeOverride && $i === 0) ? '12:00:00' : '11:00:00',
            ]);
        }
    }

    /**
     * Test 1: RBAC parity across all 5 canonical roles on GET /admit-cards and POST /admit-cards/generate.
     */
    public function test_rbac_parity_on_admit_card_endpoints(): void
    {
        (new RbacCatalogSeeder())->run();

        $classPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $sectionA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $this->createStudent($classPlay, $sectionA, $this->morningShift, '1', 'RBAC Play Student');
        $this->seedRoutines($classPlay, $this->annual2026, 3);

        $payload = [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->annual2026->id,
            'class_id'        => $classPlay->id,
        ];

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
                'name'     => ucfirst($slug) . ' Admit Tester',
                'email'    => "{$slug}.admit@macsschool.edu.bd",
                'password' => Hash::make('Password123!'),
            ]);
            $actor->assignRole($role);
            app(AccessControlService::class)->forgetAllCache();

            $this->actingAs($actor)
                ->get(route('admit-cards.index'))
                ->assertStatus($expectedStatus);

            $genResp = $this->actingAs($actor)->post(route('admit-cards.generate'), $payload);
            $genResp->assertStatus($expectedStatus);

            if ($expectedStatus === 200) {
                $this->assertSame('application/pdf', $genResp->headers->get('Content-Type'));
                $this->assertStringStartsWith('%PDF-', $genResp->getContent());
            }
        }
    }

    /**
     * Test 2: Form UI parity (no duplicate Alpine script) + Bulk generation without requiring Section or Shift + N+1 guard.
     */
    public function test_bulk_generation_works_with_optional_section_and_shift_and_clean_form_ui(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $secB = Section::create(['section_name' => 'Section B', 'user_id' => $this->superAdmin->id]);

        $this->createStudent($classEight, $secA, $this->dayShift, '10', 'Alpha Ten');
        $this->createStudent($classEight, $secA, $this->dayShift, '2', 'Alpha Two');
        $this->createStudent($classEight, $secB, $this->dayShift, '1', 'Beta One');
        $this->createStudent($classEight, $secB, $this->dayShift, '3', 'Beta Three');
        $this->seedRoutines($classEight, $this->annual2026, 4);

        // Verify GET /admit-cards form renders upgraded fields & no duplicate Alpine script
        $indexResp = $this->actingAs($this->superAdmin)->get(route('admit-cards.index'));
        $indexResp->assertOk();
        $indexHtml = $indexResp->getContent();
        $this->assertSame(1, substr_count($indexHtml, 'alpinejs@3'), 'Admin layout loads Alpine once; admit_cards/index must not load a duplicate copy.');
        $this->assertStringContainsString('Student ID or Roll (Optional)', $indexHtml);
        $this->assertStringContainsString('Generate Bulk Class Admit Cards PDF', $indexHtml);
        $this->assertStringContainsString('Generate Single Admit Card PDF', $indexHtml);

        // Bulk POST without section_id or shift_id succeeds with O(1) SQL queries (shift eager-loaded)
        DB::flushQueryLog();
        DB::enableQueryLog();
        $bulkResp = $this->actingAs($this->superAdmin)->post(route('admit-cards.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->annual2026->id,
            'class_id'        => $classEight->id,
        ]);
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $bulkResp->assertOk();
        $this->assertSame('application/pdf', $bulkResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $bulkResp->getContent());
        $this->assertLessThanOrEqual(20, $queryCount, 'Bulk admit card generation must eager-load shift without N+1 queries.');

        // Filtering strictly by Section B returns 1 page (2 students <= 3/page)
        $secBResp = $this->actingAs($this->superAdmin)->post(route('admit-cards.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->annual2026->id,
            'class_id'        => $classEight->id,
            'section_id'      => $secB->id,
        ]);
        $secBResp->assertOk();
        $this->assertSame('application/pdf', $secBResp->headers->get('Content-Type'));
        $this->assertStringContainsString('Section_B', (string) $secBResp->headers->get('Content-Disposition'));
    }

    /**
     * Test 3: Single-student reprint by Student ID (with or without Class), by Class + Roll (including Bangla digits),
     * and ambiguity rejection when the same roll exists across multiple sections.
     */
    public function test_single_student_reprint_and_ambiguous_roll_guard(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $secB = Section::create(['section_name' => 'Section B', 'user_id' => $this->superAdmin->id]);

        $stA1 = $this->createStudent($classEight, $secA, $this->dayShift, '1', 'Section A Roll One', 'Male', 'img/boy.png', '260080001');
        $stB1 = $this->createStudent($classEight, $secB, $this->dayShift, '1', 'Section B Roll One', 'Female', 'img/girl.png', '260080002');
        $stA2 = $this->createStudent($classEight, $secA, $this->dayShift, '2', 'Section A Roll Two', 'Female', 'img/boy.png', '260080003');
        $this->seedRoutines($classEight, $this->annual2026, 3);

        // 1) Direct Student ID without class_id
        $idOnlyResp = $this->actingAs($this->superAdmin)->post(route('admit-cards.generate'), [
            'session_year_id'  => $this->session2026->id,
            'branch_id'        => $this->branch->id,
            'exam_id'          => $this->annual2026->id,
            'student_identity' => $stA1->student_identity,
        ]);
        $idOnlyResp->assertOk();
        $this->assertSame('application/pdf', $idOnlyResp->headers->get('Content-Type'));
        $this->assertStringContainsString('Admit_Card_260080001_', (string) $idOnlyResp->headers->get('Content-Disposition'));

        // 2) Bangla digit roll '২' (2) with class_id
        $banglaRollResp = $this->actingAs($this->superAdmin)->post(route('admit-cards.generate'), [
            'session_year_id'  => $this->session2026->id,
            'branch_id'        => $this->branch->id,
            'exam_id'          => $this->annual2026->id,
            'class_id'         => $classEight->id,
            'student_identity' => '২',
        ]);
        $banglaRollResp->assertOk();
        $this->assertSame('application/pdf', $banglaRollResp->headers->get('Content-Type'));
        $this->assertStringContainsString('Admit_Card_260080003_', (string) $banglaRollResp->headers->get('Content-Disposition'));

        // 3) Ambiguous roll '1' across Section A & Section B with section_id = 'all' -> rejected cleanly
        $ambiguousResp = $this->actingAs($this->superAdmin)->post(route('admit-cards.generate'), [
            'session_year_id'  => $this->session2026->id,
            'branch_id'        => $this->branch->id,
            'exam_id'          => $this->annual2026->id,
            'class_id'         => $classEight->id,
            'section_id'       => 'all',
            'student_identity' => '1',
        ]);
        $ambiguousResp->assertSessionHasErrors('error');

        // 4) Same roll '1' scoped to Section B succeeds cleanly
        $disambiguatedResp = $this->actingAs($this->superAdmin)->post(route('admit-cards.generate'), [
            'session_year_id'  => $this->session2026->id,
            'branch_id'        => $this->branch->id,
            'exam_id'          => $this->annual2026->id,
            'class_id'         => $classEight->id,
            'section_id'       => $secB->id,
            'student_identity' => '1',
        ]);
        $disambiguatedResp->assertOk();
        $this->assertStringContainsString('Admit_Card_' . $stB1->student_identity, (string) $disambiguatedResp->headers->get('Content-Disposition'));
    }

    /**
     * Test 4: Validation rejects cross-session exams and rejects missing class_id when student_identity is empty.
     */
    public function test_validation_guards_cross_session_exam_and_missing_class(): void
    {
        $classPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);

        // Cross-session exam (2027 exam with 2026 session) -> 422 on exam_id
        $this->actingAs($this->superAdmin)
            ->postJson(route('admit-cards.generate'), [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'exam_id'         => $this->term12027->id,
                'class_id'        => $classPlay->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('exam_id');

        // Missing class_id and empty student_identity -> 422 on class_id
        $this->actingAs($this->superAdmin)
            ->postJson(route('admit-cards.generate'), [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'exam_id'         => $this->annual2026->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('class_id');
    }

    /**
     * Test 5: Photo resolver validates real Storage::disk('public') uploads, overrides stale `img/boy.png`
     * on female students with `girl_thumb.png`, rejects unsafe files, and emits ZERO Base64 data URIs.
     */
    public function test_photo_resolver_handles_real_uploads_gender_fallback_and_zero_base64(): void
    {
        Storage::fake('public');

        $sampleJpegBytes = file_get_contents(public_path('img/macs_logo.jpeg'));
        $this->assertNotFalse($sampleJpegBytes);
        Storage::disk('public')->put('student_photos/test_student.jpg', $sampleJpegBytes);
        Storage::disk('public')->put('student_photos/fake_svg.jpg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $classPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        $realUploadStudent = $this->createStudent($classPlay, $secA, $this->morningShift, '1', 'Real Photo Student', 'Male', 'student_photos/test_student.jpg');
        $femaleStaleBoy = $this->createStudent($classPlay, $secA, $this->morningShift, '2', 'Female Stale Boy', 'Female', 'img/boy.png');
        $maleNullPhoto = $this->createStudent($classPlay, $secA, $this->morningShift, '3', 'Male Null Photo', 'Male', null);
        $maleMissingUpload = $this->createStudent($classPlay, $secA, $this->morningShift, '4', 'Male Missing Upload', 'Male', 'student_photos/does_not_exist.jpg');
        $femaleMaliciousFile = $this->createStudent($classPlay, $secA, $this->morningShift, '5', 'Female Fake Svg', 'Female', 'student_photos/fake_svg.jpg');

        $controller = app(AdmitCardController::class);

        $resolvedReal = $controller->resolveAdmitCardPhotoPath($realUploadStudent);
        $this->assertStringEndsWith('/student_photos/test_student.jpg', $resolvedReal);
        $this->assertFileExists($resolvedReal);

        $resolvedFemale = $controller->resolveAdmitCardPhotoPath($femaleStaleBoy);
        $this->assertStringEndsWith('/img/girl_thumb.png', $resolvedFemale, 'Female student with stale img/boy.png must resolve to girl_thumb.png.');
        $this->assertStringNotContainsString('boy', basename($resolvedFemale));

        $this->assertStringEndsWith('/img/boy_thumb.png', $controller->resolveAdmitCardPhotoPath($maleNullPhoto));
        $this->assertStringEndsWith('/img/boy_thumb.png', $controller->resolveAdmitCardPhotoPath($maleMissingUpload));
        $this->assertStringEndsWith('/img/girl_thumb.png', $controller->resolveAdmitCardPhotoPath($femaleMaliciousFile));

        // Verify rendered Blade PDF HTML contains ZERO `data:image/` Base64 strings
        $students = collect([$realUploadStudent, $femaleStaleBoy, $maleNullPhoto]);
        $studentPhotos = [];
        foreach ($students as $st) {
            $studentPhotos[$st->id] = $controller->resolveAdmitCardPhotoPath($st);
        }

        $html = view('pages.admit_cards.admit_card_pdf', array_merge([
            'exam'                 => $this->annual2026,
            'schoolClass'          => $classPlay,
            'branch'               => $this->branch,
            'session'              => $this->session2026,
            'routines'             => collect(),
            'students'             => $students,
            'studentPhotos'        => $studentPhotos,
            'uniformExamTime'      => '09:00 AM - 11:00 AM',
            'routineTimeOverrides' => [],
            'logoSrc'              => str_replace('\\', '/', public_path('img/macs_logo.jpeg')),
            'signatureSrc'         => str_replace('\\', '/', public_path('img/signature.png')),
        ], AcademicProgressReportService::getFontPaths()))->render();

        $this->assertStringNotContainsString('data:image/', $html, 'Admit Card PDF must use local filesystem paths rather than in-loop Base64 data URIs.');
        $this->assertStringNotContainsString('permitted to sit', $html, 'Removed allowance statement must not appear in Admit Card PDF.');
        $this->assertMatchesRegularExpression('/\.photo-frame-cell\s*\{[^}]*padding:\s*0;/s', $html, 'Photo frame cell must have zero inner padding.');
        $this->assertMatchesRegularExpression('/\.student-photo-img\s*\{[^}]*width:\s*100%;/s', $html, 'Student photo image must fill 100% width edge-to-edge.');
        $this->assertStringContainsString('student_photos/test_student.jpg', $html);
        $this->assertStringContainsString('img/girl_thumb.png', $html);
        $this->assertStringContainsString('img/boy_thumb.png', $html);
    }

    /**
     * Test 6: DomPDF CPDF geometry verification for 7-subject (Play) and 13-subject (Class Nine) cohorts:
     * exact 3-cards/page pagination (4 students = 2 pages), routine headers, Exam Time + per-row override,
     * 1-line instruction note, and strict non-overlap between last routine row, instruction line, and signatures.
     */
    public function test_dompdf_cpdf_geometry_for_7_and_13_subject_classes_with_zero_overlap(): void
    {
        $scenarios = [
            ['label' => 'Play 7-sub',  'class' => 'Play', 'subjects' => 7,  'override' => false],
            ['label' => 'Nine 13-sub', 'class' => 'Nine', 'subjects' => 13, 'override' => true],
        ];

        $controller = app(AdmitCardController::class);

        foreach ($scenarios as $scenario) {
            $classObj = Classes::create(['class_name' => $scenario['class'], 'user_id' => $this->superAdmin->id]);
            $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
            $shift = $scenario['class'] === 'Play' ? $this->morningShift : $this->dayShift;
            $this->seedRoutines($classObj, $this->annual2026, $scenario['subjects'], $scenario['override']);

            $students = collect();
            for ($i = 1; $i <= 4; $i++) {
                $students->push($this->createStudent(
                    $classObj,
                    $secA,
                    $shift,
                    (string) $i,
                    "Test Student {$scenario['class']} {$i}",
                    $i === 2 ? 'Female' : 'Male',
                    'img/boy.png'
                ));
            }

            $routines = ExamRoutine::with('subject')
                ->where('session_year_id', $this->session2026->id)
                ->where('exam_id', $this->annual2026->id)
                ->where('class_id', $classObj->id)
                ->orderBy('exam_date', 'asc')
                ->orderBy('start_time', 'asc')
                ->get();

            $studentPhotos = [];
            foreach ($students as $st) {
                $studentPhotos[$st->id] = $controller->resolveAdmitCardPhotoPath($st);
            }

            $overrides = [];
            if ($scenario['override'] && $routines->isNotEmpty()) {
                $overrides[$routines->first()->id] = '09:00 AM - 12:00 PM';
            }

            $viewData = array_merge([
                'exam'                 => $this->annual2026,
                'schoolClass'          => $classObj,
                'branch'               => $this->branch,
                'session'              => $this->session2026,
                'routines'             => $routines,
                'students'             => $students,
                'studentPhotos'        => $studentPhotos,
                'uniformExamTime'      => '09:00 AM - 11:00 AM',
                'routineTimeOverrides' => $overrides,
                'logoSrc'              => str_replace('\\', '/', public_path('img/macs_logo.jpeg')),
                'signatureSrc'         => str_replace('\\', '/', public_path('img/signature.png')),
            ], AcademicProgressReportService::getFontPaths());

            $pdf = PDF::loadView('pages.admit_cards.admit_card_pdf', $viewData)->setPaper('a4', 'portrait');
            $binary = $pdf->output();
            $this->assertStringStartsWith('%PDF-', $binary);

            $pages = $this->extractDecodedCpdfPages($pdf);
            $this->assertCount(2, $pages, "{$scenario['label']} (4 students) must paginate strictly to 2 pages (3 cards on page 1, 1 on page 2).");

            $page1Text = $pages[1]['text'];
            $this->assertStringNotContainsString('permitted to sit', $page1Text);
            $this->assertStringContainsString('DATE', $page1Text);
            $this->assertStringContainsString('SUBJECT', $page1Text);
            $this->assertStringContainsString('Exam Time: 09:00 AM - 11:00 AM', $page1Text);
            $this->assertStringContainsString('Instructions: Bring this Admit Card', $page1Text);
            $this->assertStringContainsString('Class Teacher', $page1Text);
            $this->assertStringContainsString('Principal', $page1Text);

            if ($scenario['override']) {
                $this->assertStringContainsString('09:00 AM - 12:00 PM', $page1Text);
            }

            // Card 1 geometry (top card on Page 1, y > 560): verify header Exam Time + strict vertical separation
            $card1 = $pages[1]['card1'];
            $this->assertNotNull($card1['exam_time_y'], "{$scenario['label']} Card 1 Exam Time pill not found in CPDF.");
            $this->assertNotNull($card1['student_name_y'], "{$scenario['label']} Card 1 Student Name row not found in CPDF.");
            $this->assertGreaterThan(
                $card1['student_name_y'] + 15.0,
                $card1['exam_time_y'],
                "{$scenario['label']} Exam Time pill (y={$card1['exam_time_y']}) must sit in the top-right header above the Student Info card (y={$card1['student_name_y']})."
            );
            $this->assertNotNull($card1['lowest_routine_y'], "{$scenario['label']} Card 1 routine dates not found in CPDF.");
            $this->assertNotNull($card1['instruction_y'], "{$scenario['label']} Card 1 instruction line not found in CPDF.");
            $this->assertNotNull($card1['signature_y'], "{$scenario['label']} Card 1 signature label not found in CPDF.");

            $this->assertGreaterThan(
                $card1['instruction_y'] + 4.0,
                $card1['lowest_routine_y'],
                "{$scenario['label']} last routine row (y={$card1['lowest_routine_y']}) collided with instruction line (y={$card1['instruction_y']})."
            );
            $this->assertGreaterThan(
                $card1['signature_y'] + 20.0,
                $card1['instruction_y'],
                "{$scenario['label']} instruction line (y={$card1['instruction_y']}) collided with Principal signature (y={$card1['signature_y']})."
            );
        }
    }

    /**
     * Decode UTF-16BE CPDF page text streams and extract Card 1 vertical coordinates.
     *
     * @return array<int, array{text: string, card1: array{lowest_routine_y: ?float, instruction_y: ?float, signature_y: ?float}}>
     */
    private function extractDecodedCpdfPages($pdf): array
    {
        $cpdf = $pdf->getDomPDF()->getCanvas()->get_cpdf();
        $result = [];
        $pageNum = 0;

        foreach ($cpdf->objects as $obj) {
            if (($obj['t'] ?? '') !== 'page') {
                continue;
            }
            $pageNum++;
            $raw = '';
            foreach ($obj['info']['contents'] ?? [] as $cid) {
                $raw .= ($cpdf->objects[$cid]['c'] ?? '') . "\n";
            }

            $decoded = preg_replace_callback('/\((?:\\\\.|[^\\\\()])*\)/s', static function (array $m): string {
                $inner = substr($m[0], 1, -1);
                $unescaped = str_replace(['\\(', '\\)', '\\\\', '\\r', '\\n'], ['(', ')', '\\', "\r", "\n"], $inner);
                if (strlen($unescaped) >= 2 && strlen($unescaped) % 2 === 0 && str_contains($unescaped, "\x00")) {
                    $utf8 = @mb_convert_encoding($unescaped, 'UTF-8', 'UTF-16BE');

                    return '(' . str_replace(['(', ')'], ['[', ']'], $utf8) . ')';
                }

                return $m[0];
            }, $raw);

            $tokens = [];
            $card1 = [
                'exam_time_y'      => null,
                'student_name_y'   => null,
                'lowest_routine_y' => null,
                'instruction_y'    => null,
                'signature_y'      => null,
            ];

            if (preg_match_all('/BT\s+([0-9.-]+)\s+([0-9.-]+)\s+Td.*?\[(.*?)\]\s*TJ\s*ET/s', (string) $decoded, $blocks, PREG_SET_ORDER)) {
                foreach ($blocks as $b) {
                    $y = (float) $b[2];
                    preg_match_all('/\(([^)]*)\)/', $b[3], $parts);
                    $line = trim(implode('', $parts[1] ?? []));
                    $tokens[] = $line;

                    if ($y >= 560.0) {
                        if (str_contains($line, 'Exam Time:')) {
                            $card1['exam_time_y'] = $y;
                        }
                        if (str_contains($line, 'STUDENT NAME:')) {
                            $card1['student_name_y'] = $y;
                        }
                        if (str_contains($line, 'Instructions:')) {
                            $card1['instruction_y'] = $y;
                        }
                        if ($line === 'Principal' || $line === 'Class Teacher') {
                            $card1['signature_y'] = $y;
                        }
                        if (preg_match('/^\d{2}\s+[A-Za-z]{3}\s+\d{4}$/', $line)) {
                            if ($card1['lowest_routine_y'] === null || $y < $card1['lowest_routine_y']) {
                                $card1['lowest_routine_y'] = $y;
                            }
                        }
                    }
                }
            }

            $result[$pageNum] = [
                'text'  => implode("\n", $tokens),
                'card1' => $card1,
            ];
        }

        return $result;
    }
}
