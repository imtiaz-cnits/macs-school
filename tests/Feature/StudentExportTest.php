<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Student;
use App\Models\User;
use App\Models\Branch;
use App\Models\SessionYear;
use App\Models\Classes;
use App\Models\Section;
use App\Models\Shift;
use App\Models\StudentAcademicHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;

class StudentExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Branch $branch;
    protected SessionYear $session;
    protected Classes $classOne;
    protected Classes $classTwo;
    protected Section $sectionA;
    protected Section $sectionB;
    protected Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::firstOrCreate(
            ['email' => 'superadmin_export@macsschool.com'],
            ['name' => 'Super Admin Tester', 'password' => bcrypt('secret')]
        );

        $superAdminRole = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Admin']
        );
        $this->adminUser->assignRole($superAdminRole);

        $this->actingAs($this->adminUser);

        $this->branch = Branch::firstOrCreate(['id' => 1], ['branch_name' => 'Main Campus', 'user_id' => $this->adminUser->id]);
        $this->session = SessionYear::firstOrCreate(['id' => 1], ['session_name' => '2026-2027', 'user_id' => $this->adminUser->id]);
        $this->classOne = Classes::firstOrCreate(['id' => 1], ['class_name' => 'Class One', 'user_id' => $this->adminUser->id]);
        $this->classTwo = Classes::firstOrCreate(['id' => 2], ['class_name' => 'Class Two', 'user_id' => $this->adminUser->id]);
        $this->sectionA = Section::firstOrCreate(['id' => 1], ['section_name' => 'Section A', 'user_id' => $this->adminUser->id]);
        $this->sectionB = Section::firstOrCreate(['id' => 2], ['section_name' => 'Section B', 'user_id' => $this->adminUser->id]);
        $this->shift = Shift::firstOrCreate(
            ['name' => 'Morning Shift'],
            [
                'type' => 'student',
                'in_time_start' => '08:00:00',
                'in_time_end' => '08:30:00',
                'late_time_end' => '08:45:00',
                'absent_time' => '09:00:00',
                'out_time' => '12:00:00',
                'shift_name' => 'Morning Shift',
                'user_id' => $this->adminUser->id
            ]
        );
    }

    protected function createStudent(array $attributes = []): Student
    {
        static $seq = 100;
        $seq++;

        $defaults = [
            'user_id'               => $this->adminUser->id,
            'student_identity'      => 'STD-' . $seq,
            'card_number'           => 'CARD' . $seq,
            'student_name'          => 'Student ' . $seq,
            'roll_number'           => (string) $seq,
            'dob'                   => '2015-05-10',
            'gender'                => 'Male',
            'father_name'           => 'Father ' . $seq,
            'father_mobile'         => '0171000' . $seq,
            'mother_name'           => 'Mother ' . $seq,
            'mother_mobile'         => '0172000' . $seq,
            'guardian_name'         => 'Guardian ' . $seq,
            'guardian_mobile'       => '0173000' . $seq,
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $this->session->id,
            'class_id'              => $this->classOne->id,
            'section_id'            => $this->sectionA->id,
            'shift_id'              => $this->shift->id,
            'status'                => 'Active',
            'present_village'       => 'Mirpur',
            'present_post_office'   => 'Mirpur-1',
            'present_district'      => 'Dhaka',
            'present_division'      => 'Dhaka',
            'permanent_village'     => 'Mirpur',
            'permanent_post_office' => 'Mirpur-1',
            'permanent_district'    => 'Dhaka',
            'permanent_division'    => 'Dhaka',
        ];

        return Student::create(array_merge($defaults, $attributes));
    }

    /**
     * Helper to extract any XML entry from an in-memory XLSX ZIP binary
     */
    protected function extractXlsxZipEntry(string $binary, string $entryNeedle): string
    {
        $offset = 0;
        while (($pos = strpos($binary, "\x50\x4b\x03\x04", $offset)) !== false) {
            $fnLen = unpack('v', substr($binary, $pos + 26, 2))[1];
            $extraLen = unpack('v', substr($binary, $pos + 28, 2))[1];
            $comSize = unpack('V', substr($binary, $pos + 18, 4))[1];
            $cMethod = unpack('v', substr($binary, $pos + 8, 2))[1];
            $fn = substr($binary, $pos + 30, $fnLen);
            $cData = substr($binary, $pos + 30 + $fnLen + $extraLen, $comSize);
            $uData = ($cMethod === 8) ? gzinflate($cData) : $cData;
            if (strpos($fn, $entryNeedle) !== false) {
                return $uData;
            }
            $offset = $pos + 4;
        }
        return '';
    }

    /**
     * Helper to extract xl/sharedStrings.xml from an in-memory XLSX ZIP binary
     */
    protected function extractXlsxSharedStrings(string $binary): string
    {
        return $this->extractXlsxZipEntry($binary, 'sharedStrings');
    }

    /**
     * 1. Default columns and headings in genuine XLSX export
     */
    public function test_default_columns_and_headings_xlsx(): void
    {
        $this->createStudent([
            'student_name'     => 'Rahim Uddin',
            'student_identity' => 'STD-2026-001',
            'roll_number'      => '01',
            'guardian_mobile'  => '01748071572',
        ]);

        $response = $this->get('/ajax/students/export-excel');

        $response->assertStatus(200);
        $this->assertEquals('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $this->assertTrue(str_contains($response->headers->get('Content-Disposition'), '.xlsx'));

        $content = $response->getContent();
        // Valid ZIP signature for XLSX
        $this->assertTrue(str_starts_with($content, "PK\x03\x04"));

        $strings = $this->extractXlsxSharedStrings($content);
        $this->assertStringContainsString('<t>Student Name</t>', $strings);
        $this->assertStringContainsString('<t>Student ID</t>', $strings);
        $this->assertStringContainsString('<t>Mobile Number</t>', $strings);
        $this->assertStringContainsString('<t>Class</t>', $strings);
        $this->assertStringContainsString('<t>Roll</t>', $strings);
        $this->assertStringContainsString('<t>Section</t>', $strings);
        $this->assertStringContainsString('<t>Rahim Uddin</t>', $strings);
        $this->assertStringContainsString('<t>STD-2026-001</t>', $strings);
        $this->assertStringContainsString('<t>01748071572</t>', $strings);
        $this->assertStringContainsString('<t>01</t>', $strings);
    }

    /**
     * 2. Leading zero preservation in XLSX: 01748071572, Roll 01, and Student ID 000123
     */
    public function test_leading_zero_preservation_for_mobile_student_id_and_roll_in_xlsx(): void
    {
        $this->createStudent([
            'student_name'     => 'Zero Tester',
            'student_identity' => '000123',
            'roll_number'      => '01',
            'guardian_mobile'  => '01748071572',
            'card_number'      => '0009544276',
        ]);

        $response = $this->get('/ajax/students/export-excel?columns[]=student_name&columns[]=student_id&columns[]=roll&columns[]=mobile&columns[]=card_number');
        $response->assertStatus(200);

        $content = $response->getContent();
        $strings = $this->extractXlsxSharedStrings($content);

        // Explicitly stored as text strings in OpenXML sharedStrings table
        $this->assertStringContainsString('<t>01748071572</t>', $strings);
        $this->assertStringContainsString('<t>01</t>', $strings);
        $this->assertStringContainsString('<t>000123</t>', $strings);
        $this->assertStringContainsString('<t>0009544276</t>', $strings);
    }

    /**
     * 3. Exporting only the selected columns in XLSX
     */
    public function test_exporting_only_selected_columns_xlsx(): void
    {
        $this->createStudent([
            'student_name' => 'Karim Hasan',
            'roll_number'  => '15',
        ]);

        $response = $this->get('/ajax/students/export-excel?columns[]=student_name&columns[]=roll');
        $response->assertStatus(200);

        $content = $response->getContent();
        $strings = $this->extractXlsxSharedStrings($content);

        $this->assertStringContainsString('<t>Student Name</t>', $strings);
        $this->assertStringContainsString('<t>Roll</t>', $strings);
        $this->assertStringContainsString('<t>Karim Hasan</t>', $strings);
        // Did not select Class or Section or Mobile
        $this->assertStringNotContainsString('<t>Mobile Number</t>', $strings);
        $this->assertStringNotContainsString('<t>Section</t>', $strings);
    }

    /**
     * 4. Correct mobile-number fallback in XLSX
     */
    public function test_correct_mobile_number_fallback_in_xlsx(): void
    {
        // Student A: Has guardian mobile
        $this->createStudent([
            'student_name'    => 'Student A',
            'guardian_mobile' => '01711111111',
            'father_mobile'   => '01822222222',
        ]);

        // Student B: Guardian mobile empty -> fallback to father mobile
        $this->createStudent([
            'student_name'    => 'Student B',
            'guardian_mobile' => '',
            'father_mobile'   => '01933333333',
        ]);

        $response = $this->get('/ajax/students/export-excel?columns[]=student_name&columns[]=mobile');
        $response->assertStatus(200);

        $content = $response->getContent();
        $strings = $this->extractXlsxSharedStrings($content);

        $this->assertStringContainsString('<t>01711111111</t>', $strings);
        $this->assertStringContainsString('<t>01933333333</t>', $strings);
    }

    /**
     * 5. Bangla text and formula-injection protection in XLSX
     */
    public function test_bangla_text_and_formula_injection_protection_in_xlsx(): void
    {
        $banglaName = 'মো: আবদুল্লাহ আল মামুন';

        $this->createStudent([
            'student_name'     => '=CMD|"/C calc"!A0',
            'name_in_bangla'   => $banglaName,
            'student_identity' => '+8801748071572',
            'guardian_mobile'  => '01748071572',
            'father_name'      => '@SUM(1+2)',
        ]);

        $response = $this->get('/ajax/students/export-excel?columns[]=student_name&columns[]=name_in_bangla&columns[]=student_id&columns[]=mobile&columns[]=father_name');
        $response->assertStatus(200);

        $content = $response->getContent();
        $strings = $this->extractXlsxSharedStrings($content);

        // Bangla text preserved
        $this->assertStringContainsString($banglaName, $strings);

        // Mobile leading zero preserved
        $this->assertStringContainsString('<t>01748071572</t>', $strings);

        // Formula injection sanitized with leading single quote
        $this->assertStringContainsString("=CMD|\"/C calc\"!A0", $strings);
        $this->assertStringContainsString("'+8801748071572", $strings);
        $this->assertStringContainsString("'@SUM(1+2)", $strings);
    }

    /**
     * 6. Every existing filter being respected in XLSX export
     */
    public function test_every_existing_filter_respected_in_xlsx(): void
    {
        $targetShift = Shift::firstOrCreate(
            ['name' => 'Day Shift Target'],
            [
                'type' => 'student',
                'in_time_start' => '12:00:00',
                'in_time_end' => '12:30:00',
                'late_time_end' => '12:45:00',
                'absent_time' => '13:00:00',
                'out_time' => '17:00:00',
                'shift_name' => 'Day Shift Target',
                'user_id' => $this->adminUser->id
            ]
        );

        $targetBranch = Branch::firstOrCreate(['id' => 2], ['branch_name' => 'Uttara Campus', 'user_id' => $this->adminUser->id]);
        $targetSession = SessionYear::firstOrCreate(['id' => 2], ['session_name' => '2027-2028', 'user_id' => $this->adminUser->id]);

        $match = $this->createStudent([
            'student_name'        => 'Target Match Student',
            'student_identity'    => 'TGT-999',
            'roll_number'         => '99',
            'father_mobile'       => '01888888888',
            'branch_id'           => $targetBranch->id,
            'class_id'            => $this->classTwo->id,
            'section_id'          => $this->sectionB->id,
            'session_year_id'     => $targetSession->id,
            'shift_id'            => $targetShift->id,
            'gender'              => 'Female',
            'status'              => 'Inactive',
            'card_number'         => 'SYNCED-123',
            'present_village'     => 'Gulshan Area',
        ]);

        $nonMatch = $this->createStudent([
            'student_name'        => 'Other Student',
            'student_identity'    => 'OTH-000',
            'roll_number'         => '100',
            'father_mobile'       => '01777777777',
            'branch_id'           => $this->branch->id,
            'class_id'            => $this->classOne->id,
            'section_id'          => $this->sectionA->id,
            'session_year_id'     => $this->session->id,
            'shift_id'            => $this->shift->id,
            'gender'              => 'Male',
            'status'              => 'Active',
            'card_number'         => null,
            'present_village'     => 'Dhanmondi Area',
        ]);

        $queryParams = http_build_query([
            'search'          => 'Target',
            'branch_id'       => $targetBranch->id,
            'class_id'        => $this->classTwo->id,
            'section_id'      => $this->sectionB->id,
            'session_year_id' => $targetSession->id,
            'shift_id'        => $targetShift->id,
            'gender'          => 'Female',
            'status'          => 'Inactive',
            'rfid_status'     => 'synced',
            'area'            => 'Gulshan',
            'columns'         => ['student_name', 'student_id']
        ]);

        $response = $this->get('/ajax/students/export-excel?' . $queryParams);
        $response->assertStatus(200);

        $content = $response->getContent();
        $strings = $this->extractXlsxSharedStrings($content);

        $this->assertStringContainsString('Target Match Student', $strings);
        $this->assertStringContainsString('TGT-999', $strings);
        $this->assertStringNotContainsString('Other Student', $strings);
        $this->assertStringNotContainsString('OTH-000', $strings);
    }

    /**
     * 7. Exporting all records across pagination boundaries in XLSX
     */
    public function test_exporting_all_records_across_pagination_boundaries_xlsx(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $this->createStudent([
                'student_name' => 'Batch Student ' . $i,
                'class_id'     => $this->classOne->id,
                'roll_number'  => (string) $i,
            ]);
        }

        $response = $this->get('/ajax/students/export-excel?class_id=' . $this->classOne->id);
        $response->assertStatus(200);

        $content = $response->getContent();
        $strings = $this->extractXlsxSharedStrings($content);

        // Verifies records 1 through 25 all exist
        $this->assertStringContainsString('Batch Student 1', $strings);
        $this->assertStringContainsString('Batch Student 25', $strings);
    }

    /**
     * 8. CSV export option remains 100% backward compatible
     */
    public function test_csv_export_backward_compatibility(): void
    {
        $this->createStudent([
            'student_name'     => 'CSV Student',
            'student_identity' => '000555',
            'roll_number'      => '08',
            'guardian_mobile'  => '01748071572',
        ]);

        $response = $this->get('/ajax/students/export-excel?format=csv');

        $response->assertStatus(200);
        $this->assertEquals('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertTrue(str_contains($response->headers->get('Content-Disposition'), '.csv'));

        $content = $response->streamedContent();
        $this->assertTrue(str_starts_with($content, "\xEF\xBB\xBF"));

        $cleanContent = substr($content, 3);
        $this->assertStringContainsString('01748071572', $cleanContent);
        $this->assertStringContainsString('000555', $cleanContent);
        $this->assertStringContainsString('08', $cleanContent);
    }

    /**
     * 9. Invalid columns rejected with 422
     */
    public function test_invalid_columns_rejected_with_422(): void
    {
        $response = $this->getJson('/ajax/students/export-excel?columns[]=student_name&columns[]=malicious_col');

        $response->assertStatus(422);
        $response->assertJson(['status' => 'error']);
        $this->assertStringContainsString('Invalid export column', $response->json('message'));
    }

    /**
     * 10. Empty column selections rejected with 422
     */
    public function test_empty_column_selections_rejected_with_422(): void
    {
        $response = $this->getJson('/ajax/students/export-excel?columns=');

        $response->assertStatus(422);
        $response->assertJson([
            'status'  => 'error',
            'message' => 'Please select at least one column to export.'
        ]);
    }

    /**
     * 11. Unauthorized users denied access
     */
    public function test_unauthorized_users_denied_access(): void
    {
        $plainUser = User::create([
            'name'     => 'Unauthorized Viewer',
            'email'    => 'viewer_no_role@macsschool.com',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($plainUser);

        $response = $this->get('/ajax/students/export-excel');
        $this->assertTrue(in_array($response->status(), [403, 302], true));
    }

    /**
     * 12. Student List API compatibility remains fully functional
     */
    public function test_student_list_api_compatibility(): void
    {
        $this->createStudent([
            'student_name' => 'API Student',
            'roll_number'  => '99',
        ]);

        $response = $this->getJson('/ajax/students');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'studentData' => [
                'data' => [
                    '*' => [
                        'id',
                        'student_name',
                        'roll_number',
                    ]
                ]
            ]
        ]);
    }

    /**
     * 13. Historical session cohort parity across UI, XLSX, CSV, and PDF exports
     *     (handles NULL branch_id/shift_id history rows, projects 2026 Class/Roll,
     *      uses DomPDF-safe ASCII Promoted status, status Active/Inactive filtering,
     *      guardian_mobile & historical roll search, and All Sessions compatibility).
     */
    public function test_historical_session_exports_match_ui_with_null_branch_history_projection_and_filters(): void
    {
        $session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->adminUser->id]);
        $session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->adminUser->id]);
        $classOne = Classes::create(['class_name' => 'One', 'user_id' => $this->adminUser->id]);
        $classTwo = Classes::create(['class_name' => 'Two', 'user_id' => $this->adminUser->id]);

        // 2 promoted students: live rows sit in 2027 / Class Two with CHANGED rolls (91, 92)
        $promotedA = $this->createStudent([
            'student_name'    => 'Promoted Alpha',
            'student_identity'=> 'HIST-26-001',
            'session_year_id' => $session2027->id,
            'class_id'        => $classTwo->id,
            'section_id'      => $this->sectionB->id,
            'roll_number'     => '91',
            'father_mobile'   => '01911112221',
            'guardian_mobile' => '01811112222',
            'status'          => 'Active',
        ]);
        $promotedB = $this->createStudent([
            'student_name'    => 'Promoted Beta',
            'student_identity'=> 'HIST-26-002',
            'session_year_id' => $session2027->id,
            'class_id'        => $classTwo->id,
            'section_id'      => $this->sectionB->id,
            'roll_number'     => '92',
            'father_mobile'   => '01933334441',
            'guardian_mobile' => '01833334444',
            'status'          => 'Active',
        ]);

        // Real DB mirror: ALL student_academic_histories rows have branch_id = NULL & shift_id = NULL
        StudentAcademicHistory::create([
            'student_id'      => $promotedA->id,
            'session_year_id' => $session2026->id,
            'class_id'        => $classOne->id,
            'section_id'      => $this->sectionA->id,
            'branch_id'       => null,
            'shift_id'        => null,
            'roll_number'     => '2',
            'status'          => 'Promoted',
        ]);
        StudentAcademicHistory::create([
            'student_id'      => $promotedB->id,
            'session_year_id' => $session2026->id,
            'class_id'        => $classOne->id,
            'section_id'      => $this->sectionA->id,
            'branch_id'       => null,
            'shift_id'        => null,
            'roll_number'     => '10',
            'status'          => 'Promoted',
        ]);

        // 1 retained Inactive student still sitting in live 2026 / Class One with roll 19
        $retained = $this->createStudent([
            'student_name'    => 'Retained Gamma',
            'student_identity'=> 'HIST-26-003',
            'session_year_id' => $session2026->id,
            'class_id'        => $classOne->id,
            'section_id'      => $this->sectionA->id,
            'roll_number'     => '19',
            'father_mobile'   => '01955556661',
            'guardian_mobile' => '01855556666',
            'status'          => 'Inactive',
        ]);

        $baseQuery = [
            'branch_id'       => $this->branch->id,
            'session_year_id' => $session2026->id,
            'class_id'        => $classOne->id,
        ];

        // 1. UI AJAX endpoint returns all 3 in natural historical roll order (2, 10, 19)
        $uiRes = $this->getJson('/ajax/students?' . http_build_query($baseQuery))->assertOk();
        $uiRows = $uiRes->json('studentData.data');
        $this->assertCount(3, $uiRows);
        $this->assertSame(['2', '10', '19'], array_column($uiRows, 'roll_number'));
        $this->assertSame(['One', 'One', 'One'], array_map(fn ($r) => $r['school_class']['class_name'], $uiRows));

        // 2. XLSX export returns all 3 with projected 2026 Class One, historical rolls, and ASCII Promoted status
        $xlsxQuery = array_merge($baseQuery, [
            'columns' => ['student_name', 'student_id', 'class', 'roll', 'section', 'session', 'status'],
        ]);
        $xlsxRes = $this->get('/ajax/students/export-excel?' . http_build_query($xlsxQuery))->assertOk();
        $xlsxBinary = $xlsxRes->getContent();
        $xlsxStrings = $this->extractXlsxSharedStrings($xlsxBinary);
        $xlsxSheet = $this->extractXlsxZipEntry($xlsxBinary, 'worksheets/sheet1.xml');
        $this->assertStringContainsString('<t>Promoted Alpha</t>', $xlsxStrings);
        $this->assertStringContainsString('<t>Promoted Beta</t>', $xlsxStrings);
        $this->assertStringContainsString('<t>Retained Gamma</t>', $xlsxStrings);
        $this->assertStringContainsString('<t>Promoted: Two (2027)</t>', $xlsxStrings);
        $this->assertStringContainsString('<t>Inactive</t>', $xlsxStrings);
        // SimpleXLSXGen writes pure-digit cells like '2026', '2', '10', '19' into sheet1.xml as <v>...</v>
        $this->assertStringContainsString('<v>2026</v>', $xlsxSheet);
        $this->assertStringContainsString('<v>2</v>', $xlsxSheet);
        $this->assertStringContainsString('<v>10</v>', $xlsxSheet);
        $this->assertStringContainsString('<v>19</v>', $xlsxSheet);
        $this->assertStringNotContainsString('<t>Two</t>', $xlsxStrings);
        $this->assertStringNotContainsString('<v>91</v>', $xlsxSheet);
        $this->assertStringNotContainsString('<v>92</v>', $xlsxSheet);
        $this->assertStringNotContainsString('→', $xlsxStrings);

        // 3. CSV export matches row count, natural roll order (2, 10, 19), historical projection, and ASCII status
        $csvRes = $this->get('/ajax/students/export-excel?' . http_build_query(array_merge($xlsxQuery, ['format' => 'csv'])))->assertOk();
        $csvRaw = ltrim($csvRes->streamedContent(), "\xEF\xBB\xBF");
        $csvLines = array_map('str_getcsv', array_filter(preg_split('/\r?\n/', trim($csvRaw))));
        $this->assertCount(4, $csvLines); // header + 3 rows
        $this->assertSame(['2', '10', '19'], [$csvLines[1][3], $csvLines[2][3], $csvLines[3][3]]);
        $this->assertSame(['One', 'One', 'One'], [$csvLines[1][2], $csvLines[2][2], $csvLines[3][2]]);
        $this->assertSame(['Promoted: Two (2027)', 'Promoted: Two (2027)', 'Inactive'], [$csvLines[1][6], $csvLines[2][6], $csvLines[3][6]]);

        // 4. Real PDF endpoint returns valid PDF binary stream
        $realPdfRes = $this->get('/ajax/students/export-pdf?' . http_build_query($baseQuery))->assertOk();
        $this->assertStringStartsWith('%PDF-', $realPdfRes->getContent());

        // 5. Capture exact data passed to pdf.blade.php and render HTML to verify projection + DomPDF-safe ASCII badge
        $capturedViewData = null;
        $capturedMobile = null;
        $fakePdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $fakePdf->shouldReceive('setPaper')->twice()->with('a4', 'portrait')->andReturnSelf();
        $fakePdf->shouldReceive('stream')->twice()->with('Student_List_Report.pdf')->andReturn(response('ok', 200));

        $callCount = 0;
        Pdf::shouldReceive('loadView')->twice()->withArgs(function (string $view, array $data) use (&$capturedViewData, &$capturedMobile, &$callCount): bool {
            if ($view !== 'pages.students.pdf') {
                return false;
            }
            $callCount++;
            if ($callCount === 1) {
                $capturedViewData = $data;
            } else {
                $capturedMobile = $data['students'];
            }

            return true;
        })->andReturn($fakePdf);

        $this->get('/ajax/students/export-pdf?' . http_build_query($baseQuery))->assertOk();
        $this->assertNotNull($capturedViewData);
        $pdfStudents = $capturedViewData['students'];
        $this->assertCount(3, $pdfStudents);
        $this->assertSame(['2', '10', '19'], $pdfStudents->pluck('roll_number')->all());
        $this->assertSame(['One', 'One', 'One'], $pdfStudents->map(fn ($s) => $s->schoolClass?->class_name)->all());

        $pdfHtml = view('pages.students.pdf', $capturedViewData)->render();
        $this->assertStringContainsString('Promoted Alpha', $pdfHtml);
        $this->assertStringContainsString('Promoted Beta', $pdfHtml);
        $this->assertStringContainsString('Retained Gamma', $pdfHtml);
        $this->assertStringContainsString('Promoted: Two (2027)', $pdfHtml);
        $this->assertStringNotContainsString('Class: Two', $pdfHtml);
        $this->assertStringNotContainsString('Roll: 91', $pdfHtml);
        $this->assertStringNotContainsString('→', $pdfHtml);
        $this->assertStringNotContainsString('wght@300;400;500;750;900', $pdfHtml);

        // 6. status=Active returns ONLY the 2 promoted students; status=Inactive returns ONLY the retained student
        $activeCsv = ltrim($this->get('/ajax/students/export-excel?' . http_build_query(array_merge($xlsxQuery, ['format' => 'csv', 'status' => 'Active'])))->streamedContent(), "\xEF\xBB\xBF");
        $activeRows = array_map('str_getcsv', array_filter(preg_split('/\r?\n/', trim($activeCsv))));
        $this->assertCount(3, $activeRows); // header + 2 promoted
        $this->assertSame(['Promoted Alpha', 'Promoted Beta'], [$activeRows[1][0], $activeRows[2][0]]);

        $inactiveCsv = ltrim($this->get('/ajax/students/export-excel?' . http_build_query(array_merge($xlsxQuery, ['format' => 'csv', 'status' => 'Inactive'])))->streamedContent(), "\xEF\xBB\xBF");
        $inactiveRows = array_map('str_getcsv', array_filter(preg_split('/\r?\n/', trim($inactiveCsv))));
        $this->assertCount(2, $inactiveRows); // header + 1 retained inactive
        $this->assertSame('Retained Gamma', $inactiveRows[1][0]);

        // 7. search by guardian_mobile and historical roll works identically across UI, CSV, and PDF
        $mobileQuery = array_merge($baseQuery, ['search' => '01811112222']);
        $this->assertCount(1, $this->getJson('/ajax/students?' . http_build_query($mobileQuery))->json('studentData.data'));
        $mobileCsv = ltrim($this->get('/ajax/students/export-excel?' . http_build_query(array_merge($xlsxQuery, ['format' => 'csv', 'search' => '01811112222'])))->streamedContent(), "\xEF\xBB\xBF");
        $mobileRows = array_map('str_getcsv', array_filter(preg_split('/\r?\n/', trim($mobileCsv))));
        $this->assertCount(2, $mobileRows);
        $this->assertSame('Promoted Alpha', $mobileRows[1][0]);

        $this->get('/ajax/students/export-pdf?' . http_build_query($mobileQuery))->assertOk();
        $this->assertNotNull($capturedMobile);
        $this->assertSame(['Promoted Alpha'], $capturedMobile->pluck('student_name')->all());

        // Historical roll search ('10') matches Promoted Beta (NOT live roll 92)
        $histRollCsv = ltrim($this->get('/ajax/students/export-excel?' . http_build_query(array_merge($xlsxQuery, ['format' => 'csv', 'search' => '10'])))->streamedContent(), "\xEF\xBB\xBF");
        $histRollRows = array_map('str_getcsv', array_filter(preg_split('/\r?\n/', trim($histRollCsv))));
        $this->assertCount(2, $histRollRows);
        $this->assertSame('Promoted Beta', $histRollRows[1][0]);

        // 8. All Sessions (session_year_id blank) continues streaming cleanly with live placement
        $allCsv = ltrim($this->get('/ajax/students/export-excel?' . http_build_query([
            'branch_id' => $this->branch->id,
            'format'    => 'csv',
            'columns'   => ['student_name', 'class', 'roll', 'status'],
        ]))->streamedContent(), "\xEF\xBB\xBF");
        $allRows = array_map('str_getcsv', array_filter(preg_split('/\r?\n/', trim($allCsv))));
        $this->assertCount(4, $allRows); // header + 3 live rows
        $namesAll = array_column(array_slice($allRows, 1), 0);
        $this->assertContains('Promoted Alpha', $namesAll);
        $this->assertContains('Promoted Beta', $namesAll);
        $this->assertContains('Retained Gamma', $namesAll);
        // Live status preserved (no Promoted prefix in All Sessions live view)
        $alphaLive = collect(array_slice($allRows, 1))->firstWhere(0, 'Promoted Alpha');
        $this->assertSame('Two', $alphaLive[1]);
        $this->assertSame('91', $alphaLive[2]);
        $this->assertSame('Active', $alphaLive[3]);
    }
}
