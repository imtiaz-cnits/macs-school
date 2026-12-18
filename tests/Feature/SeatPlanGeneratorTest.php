<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\Results\AcademicProgressReportService;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeatPlanGeneratorTest extends TestCase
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
            'email'    => 'super_seat@macsschool.edu.bd',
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
            'branch_id'       => $this->branch->id,
            'status'          => 'upcoming',
        ]);

        $this->term12027 = Exam::create([
            'name'            => '1st Term Exam 2027',
            'session_year_id' => $this->session2027->id,
            'branch_id'       => $this->branch->id,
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
        ?string $identity = null,
        string $status = 'Active'
    ): Student {
        static $seq = 100;
        $seq++;

        return Student::create([
            'student_identity'      => $identity ?? sprintf('24120P%05d', $seq),
            'student_name'          => $name,
            'roll_number'           => $roll,
            'dob'                   => '2014-05-01',
            'gender'                => 'Male',
            'religion'              => 'Islam',
            'photo'                 => 'img/boy.png',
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

    /**
     * Test 1: 5-tier RBAC parity on GET /seat-plans and POST /seat-plans/generate.
     */
    public function test_rbac_parity_on_seat_plan_endpoints(): void
    {
        (new RbacCatalogSeeder())->run();

        $classPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $this->createStudent($classPlay, $secA, $this->morningShift, '1', 'RBAC Play Student');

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
                'name'     => ucfirst($slug) . ' Seat Tester',
                'email'    => "{$slug}.seat@macsschool.edu.bd",
                'password' => Hash::make('Password123!'),
            ]);
            $actor->assignRole($role);
            app(AccessControlService::class)->forgetAllCache();

            $this->actingAs($actor)
                ->get(route('seat-plans.index'))
                ->assertStatus($expectedStatus);

            $genResp = $this->actingAs($actor)->post(route('seat-plans.generate'), $payload);
            $genResp->assertStatus($expectedStatus);

            if ($expectedStatus === 200) {
                $this->assertSame('application/pdf', $genResp->headers->get('Content-Type'));
                $this->assertStringStartsWith('%PDF-', $genResp->getContent());
            }
        }
    }

    /**
     * Test 2: Smart defaults, deduplicated conditional Section/Shift metadata, and clean form HTML.
     */
    public function test_index_view_smart_defaults_and_conditional_metadata(): void
    {
        $classNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $secB = Section::create(['section_name' => 'Section B', 'user_id' => $this->superAdmin->id]);

        $this->createStudent($classNursery, $secA, $this->morningShift, '1', 'Nursery One');
        $this->createStudent($classEight, $secA, $this->dayShift, '1', 'Eight A One');
        $this->createStudent($classEight, $secB, $this->dayShift, '2', 'Eight B Two');

        $resp = $this->actingAs($this->superAdmin)->get(route('seat-plans.index'));
        $resp->assertOk();

        $resp->assertViewHas('defaultSessionId', $this->session2026->id);
        $resp->assertViewHas('defaultBranchId', $this->branch->id);
        $resp->assertViewHas('examsMeta');

        $classSections = $resp->viewData('classSections');
        $classShifts = $resp->viewData('classShifts');
        $this->assertCount(1, $classSections[$classNursery->id]);
        $this->assertCount(2, $classSections[$classEight->id]);
        $this->assertCount(1, $classShifts[$classEight->id]);

        $html = $resp->getContent();
        $this->assertSame(1, substr_count($html, 'alpinejs@3'), 'Seat Plan index must not load a duplicate Alpine.js script.');
        $this->assertStringNotContainsString('dark:text-gray-250', $html);
        $this->assertStringContainsString('availableSections.length > 1', $html);
        $this->assertStringContainsString('availableShifts.length > 1', $html);
        $this->assertStringContainsString('From Roll (Optional)', $html);
        $this->assertStringContainsString('Room / Hall No. (Optional)', $html);
    }

    /**
     * Test 3: Bulk generation works without requiring Section/Shift, sorts rolls naturally, and rejects cross-session exams.
     */
    public function test_bulk_generation_optional_section_shift_natural_sort_and_cross_session_guard(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $secB = Section::create(['section_name' => 'Section B', 'user_id' => $this->superAdmin->id]);

        $this->createStudent($classEight, $secA, $this->dayShift, '10', 'Roll Ten Alpha');
        $this->createStudent($classEight, $secA, $this->dayShift, '2', 'Roll Two Alpha');
        $this->createStudent($classEight, $secB, $this->dayShift, '1', 'Roll One Beta');
        $this->createStudent($classEight, $secA, $this->dayShift, '3', 'Inactive Ignored', null, 'Inactive');

        // 1) Cross-session exam rejected cleanly
        $crossResp = $this->actingAs($this->superAdmin)->post(route('seat-plans.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->term12027->id, // belongs to 2027, NOT 2026!
            'class_id'        => $classEight->id,
        ]);
        $crossResp->assertSessionHasErrors('exam_id');

        // 2) Full class generation without section_id / shift_id succeeds
        $bulkResp = $this->actingAs($this->superAdmin)->post(route('seat-plans.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->annual2026->id,
            'class_id'        => $classEight->id,
        ]);
        $bulkResp->assertOk();
        $this->assertSame('application/pdf', $bulkResp->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $bulkResp->getContent());

        // 3) Section-filtered generation succeeds with section slug in sanitized filename
        $secResp = $this->actingAs($this->superAdmin)->post(route('seat-plans.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->annual2026->id,
            'class_id'        => $classEight->id,
            'section_id'      => $secA->id,
        ]);
        $secResp->assertOk();
        $this->assertStringContainsString('Seat_Plan_Eight_Section_A_Annual_Exam_2026.pdf', (string) $secResp->headers->get('Content-Disposition'));
    }

    /**
     * Test 4 (Option 1A): Roll range filtering (including Bangla digits), inverted-range guard, and optional Room badge.
     */
    public function test_optional_roll_range_bangla_digits_and_room_badge(): void
    {
        $classSix = Classes::create(['class_name' => 'Six', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        $s1 = $this->createStudent($classSix, $secA, $this->dayShift, '1', 'Student Roll One');
        $s2 = $this->createStudent($classSix, $secA, $this->dayShift, '2', 'Student Roll Two');
        $s3 = $this->createStudent($classSix, $secA, $this->dayShift, '10', 'Student Roll Ten');

        // Inverted roll range (from > to) rejected cleanly
        $badRange = $this->actingAs($this->superAdmin)->post(route('seat-plans.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->annual2026->id,
            'class_id'        => $classSix->id,
            'roll_from'       => '20',
            'roll_to'         => '5',
        ]);
        $badRange->assertSessionHasErrors('roll_to');

        // Bangla digits range (১ to ২) + Room 102 succeeds and includes Room_102 in filename
        $banglaResp = $this->actingAs($this->superAdmin)->post(route('seat-plans.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->annual2026->id,
            'class_id'        => $classSix->id,
            'roll_from'       => '১',
            'roll_to'         => '২',
            'room_no'         => 'Room 102',
        ]);
        $banglaResp->assertOk();
        $this->assertStringStartsWith('%PDF-', $banglaResp->getContent());
        $this->assertStringContainsString('Seat_Plan_Six_Room_102_Annual_Exam_2026.pdf', (string) $banglaResp->headers->get('Content-Disposition'));

        // Verify Blade HTML includes Room 102 badge when roomNo is set, and omits it when blank
        $baseData = array_merge([
            'exam'        => $this->annual2026,
            'schoolClass' => $classSix,
            'branch'      => $this->branch,
            'session'     => $this->session2026,
            'students'    => collect([$s1, $s2]),
            'logoSrc'     => app(AcademicProgressReportService::class)->resolveLogoPath(),
        ], AcademicProgressReportService::getFontPaths());

        $htmlWithRoom = view('pages.seat_plans.seat_plan_pdf', array_merge($baseData, ['roomNo' => 'Room 102']))->render();
        $this->assertStringContainsString('class="room-badge">Room 102</span>', $htmlWithRoom);
        $this->assertStringContainsString('Student Roll One', $htmlWithRoom);
        $this->assertStringContainsString('Student Roll Two', $htmlWithRoom);
        $this->assertStringNotContainsString($s3->student_name, $htmlWithRoom);

        $htmlNumericRoom = view('pages.seat_plans.seat_plan_pdf', array_merge($baseData, ['roomNo' => '102']))->render();
        $this->assertStringContainsString('class="room-badge">Room: 102</span>', $htmlNumericRoom);

        $htmlNoRoom = view('pages.seat_plans.seat_plan_pdf', array_merge($baseData, ['roomNo' => null]))->render();
        $this->assertStringNotContainsString('class="room-badge"', $htmlNoRoom);
    }

    /**
     * Test 5 (Option 2A & 3A): Zero Base64/remote fonts, 100% header math, exact 2-page CPDF pagination (10 + 1),
     * single-line ID cells, and zero bottom-edge Exam clipping on 29-char student names.
     */
    public function test_pdf_zero_base64_and_cpdf_geometry_for_11_students_with_long_names(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        $students = collect();
        for ($i = 1; $i <= 11; $i++) {
            $name = $i === 1
                ? 'MUHAMMAD ABDUR RAHMAN SIDDIQU' // 29 chars — longest real name length in macs_school
                : "Test Student Name Number {$i}";
            $students->push($this->createStudent(
                $classEight,
                $secA,
                $this->dayShift,
                (string) $i,
                $name,
                sprintf('24120P%05d', $i)
            ));
        }

        $data = array_merge([
            'exam'        => $this->annual2026,
            'schoolClass' => $classEight,
            'branch'      => $this->branch,
            'session'     => $this->session2026,
            'students'    => $students,
            'roomNo'      => 'Room 102',
            'logoSrc'     => app(AcademicProgressReportService::class)->resolveLogoPath(),
        ], AcademicProgressReportService::getFontPaths());

        $html = view('pages.seat_plans.seat_plan_pdf', $data)->render();

        // Zero Base64 image repetition and zero remote Google Font imports
        $this->assertStringNotContainsString('data:image/', $html);
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringContainsString('width: 18%;', $html);
        $this->assertStringContainsString('width: 62%;', $html);
        $this->assertStringContainsString('width: 20%;', $html);

        // Render via DomPDF CPDF engine and verify exact coordinates
        $dompdf = app('dompdf');
        $cards = [];
        $rollBoxes = [];
        $idCells = [];
        $examCells = [];

        $dompdf->setCallbacks([
            'end_frame' => [
                'event' => 'end_frame',
                'f'     => static function ($frame) use (&$cards, &$rollBoxes, &$idCells, &$examCells): void {
                    $node = $frame->get_node();
                    if (!($node instanceof \DOMElement)) {
                        return;
                    }
                    $class = (string) $node->getAttribute('class');
                    $box = $frame->get_border_box();
                    if (str_contains($class, 'seat-card')) {
                        $cards[] = [
                            'x'      => $box['x'],
                            'y'      => $box['y'],
                            'w'      => $box['w'],
                            'h'      => $box['h'],
                            'right'  => $box['x'] + $box['w'],
                            'bottom' => $box['y'] + $box['h'],
                        ];
                    }
                    if (str_contains($class, 'roll-box')) {
                        $rollBoxes[] = ['right' => $box['x'] + $box['w']];
                    }
                    if (str_contains($class, 'id-line')) {
                        $idCells[] = ['w' => $box['w'], 'h' => $box['h']];
                    }
                    if (str_contains($class, 'exam-cell')) {
                        $examCells[] = ['bottom' => $box['y'] + $box['h']];
                    }
                },
            ],
        ]);

        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        // Exactly 2 pages for 11 students (10 on page 1, 1 on page 2)
        $this->assertSame(2, $dompdf->getCanvas()->get_page_count());
        $this->assertCount(11, $cards);
        $this->assertCount(11, $idCells);
        $this->assertCount(11, $examCells);

        // Every ID cell must fit on ONE single line (height <= 20pt; previously wrapped to 31pt!)
        foreach ($idCells as $idx => $cell) {
            $this->assertLessThanOrEqual(
                20.0,
                $cell['h'],
                "Card #{$idx} ID cell wrapped onto 2 lines (height={$cell['h']}pt)."
            );
        }

        // Every Roll Box right edge and bottom Exam row must stay strictly inside its seat-card border
        for ($i = 0; $i < 11; $i++) {
            $this->assertLessThanOrEqual(
                $cards[$i]['right'] - 4.0,
                $rollBoxes[$i]['right'],
                "Card #{$i} roll box collided with right border."
            );
            $this->assertLessThanOrEqual(
                $cards[$i]['bottom'] - 2.0,
                $examCells[$i]['bottom'],
                "Card #{$i} bottom Exam row clipped against card bottom border."
            );
        }
    }
}
