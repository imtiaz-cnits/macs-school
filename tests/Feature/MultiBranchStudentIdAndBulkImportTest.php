<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\FeeInvoice;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\SmsLog;
use App\Models\Student;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\Imports\BijoyToUnicodeConverter;
use App\Services\Imports\SimpleXlsxReader;
use App\Services\StudentIdGeneratorService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Shuchkin\SimpleXLSXGen;
use Tests\TestCase;

class MultiBranchStudentIdAndBulkImportTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $superAdminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin = User::create([
            'name'     => 'Test Super Admin',
            'email'    => 'mb_super@macsschool.test',
            'password' => bcrypt('secret'),
        ]);
        $this->superAdmin->assignRole($superAdminRole);
    }

    public function test_multi_branch_student_id_generator_isolation_typo_immunity_and_exhaustion(): void
    {
        $service = app(StudentIdGeneratorService::class);

        $jalalpur = Branch::create([
            'branch_name'      => 'Jalalpur Branch',
            'student_id_start' => 1,
            'student_id_end'   => 4999,
            'user_id'          => $this->superAdmin->id,
        ]);

        $ekdanto = Branch::create([
            'branch_name'      => 'Ekdanto Branch',
            'student_id_start' => 5001,
            'student_id_end'   => 9999,
            'user_id'          => $this->superAdmin->id,
        ]);

        // Next suggested block after 5001..9999 must be 10001..14999
        $this->assertSame(['start' => 10001, 'end' => 14999], $service->suggestNextBranchRange());

        $session = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $play = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        // Seed Jalalpur max valid serial 00551 PLUS the 4 out-of-range legacy typo IDs
        $this->createRawStudent($jalalpur, $session, $play, $secA, '25010P00551', '1');
        $this->createRawStudent($jalalpur, $session, $play, $secA, '242319727', '2');   // 9-char typo
        $this->createRawStudent($jalalpur, $session, $play, $secA, '25211020139', '3'); // >4999 typo
        $this->createRawStudent($jalalpur, $session, $play, $secA, '25211020140', '4'); // >4999 typo
        $this->createRawStudent($jalalpur, $session, $play, $secA, '24221030139', '5'); // >4999 typo

        // Seed Ekdanto imported range 05001..05130
        $this->createRawStudent($ekdanto, $session, $play, $secA, '25010P05001', '1');
        $this->createRawStudent($ekdanto, $session, $play, $secA, '23120605130', '2');

        // 1. Preview serials must stay strictly isolated per branch & ignore Jalalpur typos
        $jPreview = $service->previewNextSerial($jalalpur->id);
        $this->assertSame(552, $jPreview['nextSerial']);
        $this->assertSame('00552', $jPreview['paddedSerial']);
        $this->assertFalse($jPreview['exhausted']);

        $ePreview = $service->previewNextSerial($ekdanto->id);
        $this->assertSame(5131, $ePreview['nextSerial']);
        $this->assertSame('05131', $ePreview['paddedSerial']);
        $this->assertFalse($ePreview['exhausted']);

        // 2. Allocating an Ekdanto student on the SAME YYMMCC prefix must NOT bump Jalalpur's serial
        $yy = date('y');
        $mm = date('m');
        $ekdantoNewId = DB::transaction(fn () => $service->allocateNextIdentity($ekdanto->id, $play->id, $yy, $mm));
        $this->assertSame("{$yy}{$mm}0P05131", $ekdantoNewId);
        $this->createRawStudent($ekdanto, $session, $play, $secA, $ekdantoNewId, '3');

        $jalalpurNewId = DB::transaction(fn () => $service->allocateNextIdentity($jalalpur->id, $play->id, $yy, $mm));
        $this->assertSame("{$yy}{$mm}0P00552", $jalalpurNewId);
        $this->createRawStudent($jalalpur, $session, $play, $secA, $jalalpurNewId, '6');

        $jalalpurNextId = DB::transaction(fn () => $service->allocateNextIdentity($jalalpur->id, $play->id, $yy, $mm));
        $this->assertSame("{$yy}{$mm}0P00553", $jalalpurNextId);

        // 3. Exhaustion guard prevents colliding into another branch's serial range
        $smallBranch = Branch::create([
            'branch_name'      => 'Pilot Branch',
            'student_id_start' => 10001,
            'student_id_end'   => 10002,
            'user_id'          => $this->superAdmin->id,
        ]);
        $this->createRawStudent($smallBranch, $session, $play, $secA, "{$yy}{$mm}0P10001", '1');
        $this->createRawStudent($smallBranch, $session, $play, $secA, "{$yy}{$mm}0P10002", '2');

        $exhaustedPreview = $service->previewNextSerial($smallBranch->id);
        $this->assertTrue($exhaustedPreview['exhausted']);
        $this->assertSame(0, $exhaustedPreview['remaining']);

        $this->expectException(ValidationException::class);
        DB::transaction(fn () => $service->allocateNextIdentity($smallBranch->id, $play->id, $yy, $mm));
    }

    public function test_branch_controller_range_overlap_guard_and_next_serial_endpoint(): void
    {
        $this->actingAs($this->superAdmin);

        $jalalpur = Branch::create([
            'branch_name'      => 'Jalalpur Branch',
            'student_id_start' => 1,
            'student_id_end'   => 4999,
            'user_id'          => $this->superAdmin->id,
        ]);
        $ekdanto = Branch::create([
            'branch_name'      => 'Ekdanto Branch',
            'student_id_start' => 5001,
            'student_id_end'   => 9999,
            'user_id'          => $this->superAdmin->id,
        ]);

        // Index returns suggestedNextRange = 10001..14999
        $this->getJson('/ajax/branches')
            ->assertOk()
            ->assertJsonPath('suggestedNextRange.start', 10001)
            ->assertJsonPath('suggestedNextRange.end', 14999);

        // Overlapping range -> 422
        $this->postJson('/ajax/branches', [
            'branch_name'      => 'Overlap Branch',
            'student_id_start' => 4500,
            'student_id_end'   => 5500,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['student_id_start']);

        // Half-supplied range -> 422
        $this->postJson('/ajax/branches', [
            'branch_name'      => 'Half Branch',
            'student_id_start' => 10001,
            'student_id_end'   => null,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['student_id_end']);

        // Inverted range -> 422
        $this->postJson('/ajax/branches', [
            'branch_name'      => 'Inverted Branch',
            'student_id_start' => 14999,
            'student_id_end'   => 10001,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['student_id_end']);

        // Valid non-overlapping Branch 3 -> 201, and next suggestion advances to 15001..19999
        $this->postJson('/ajax/branches', [
            'branch_name'      => 'Branch Three',
            'student_id_start' => 10001,
            'student_id_end'   => 14999,
        ])->assertStatus(201)
          ->assertJsonPath('data.student_id_start', 10001)
          ->assertJsonPath('data.student_id_end', 14999);

        $this->getJson('/ajax/branches')
            ->assertOk()
            ->assertJsonPath('suggestedNextRange.start', 15001)
            ->assertJsonPath('suggestedNextRange.end', 19999);

        // Next-serial AJAX endpoint respects branch_id
        $this->getJson('/ajax/students/next-serial?branch_id=' . $ekdanto->id)
            ->assertOk()
            ->assertJsonPath('nextSerial', 5001)
            ->assertJsonPath('paddedSerial', '05001')
            ->assertJsonPath('exhausted', false);

        $this->getJson('/ajax/students/next-serial?branch_id=' . $jalalpur->id)
            ->assertOk()
            ->assertJsonPath('nextSerial', 1)
            ->assertJsonPath('paddedSerial', '00001');
    }

    public function test_bijoy_to_unicode_converter_accuracy_and_idempotency(): void
    {
        $converter = app(BijoyToUnicodeConverter::class);

        $cases = [
            '‡gv: Ryev‡qi Avj Rvwid'     => 'মো: জুবায়ের আল জারিফ',
            'Zvmwdqv Rvnvb'              => 'তাসফিয়া জাহান',
            '†gv: mvnvb kvwgb wek^vm'    => 'মো: সাহান শামিন বিশ্বাস',
            '†gv: gwbiæj Bmjvg'          => 'মো: মনিরুল ইসলাম',
            '†gvQv: Avd‡ivRv †eMg'       => 'মোছা: আফরোজা বেগম',
            '‡gŠmywg LvZzb'              => 'মৌসুমি খাতুন',
            'gywk`v LvZzb'               => 'মুশিদা খাতুন',
            '†gvQv: Rywjqv LvZzb'        => 'মোছা: জুলিয়া খাতুন',
            'gywk©`v'                    => 'মুর্শিদা',
            'Kg©'                        => 'কর্ম',
            '‡kÖYx'                      => 'শ্রেণী',
            '‡evW©'                      => 'বোর্ড',
            '¶gv'                        => 'ক্ষমা',
            'ÿgv'                        => 'ক্ষমা',
            'Ávb'                        => 'জ্ঞান',
        ];

        foreach ($cases as $bijoy => $expected) {
            $actual = $converter->convert($bijoy);
            $this->assertSame($expected, $actual, "Failed converting Bijoy string '{$bijoy}'.");
            $this->assertFalse($converter->hasLeftoverBijoyArtifacts($actual), "Leftover artifact in '{$actual}'.");
        }

        // Idempotency: already-Unicode Bengali passes through untouched
        $unicodeInput = 'মো: জুবায়ের আল জারিফ';
        $this->assertSame($unicodeInput, $converter->convert($unicodeInput));
    }

    public function test_xlsx_reader_and_bulk_import_command_dry_run_commit_and_idempotency(): void
    {
        $ekdanto = Branch::create([
            'branch_name'      => 'Ekdanto Branch',
            'student_id_start' => 5001,
            'student_id_end'   => 9999,
            'user_id'          => $this->superAdmin->id,
        ]);
        $session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $play = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $nursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);
        $one = Classes::create(['class_name' => 'One', 'user_id' => $this->superAdmin->id]);
        $three = Classes::create(['class_name' => 'Three', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);

        // Seed BOTH Morning Student and Morning Staff to prove staff shift is never matched
        $morningStaff = Shift::create(['shift_name' => 'Morning Staff', 'type' => 'staff', 'user_id' => $this->superAdmin->id]);
        $morningStudent = Shift::create(['shift_name' => 'Morning Student', 'type' => 'student', 'user_id' => $this->superAdmin->id]);

        $tmpFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'macs_ekdanto_test_' . uniqid() . '.xlsx';

        $rows = [
            [
                'Class', 'Student ID', 'Roll', 'Student Name', 'Section',
                'Name (Bengali)', 'Gender', 'Date of Birth', 'Admission Date', 'Birth Certificate No',
                'Father Name', 'Father Name (Bengali)', 'Mother Name', 'Mother Name (Bengali)',
                'Guardian Mobile', 'Branch', 'Session', 'Shift', 'Present Village/Area',
            ],
            // Row 2: Standard Male Play student, lowercase 0p, Bijoy Bengali, valid mobile, 17-digit BCN
            [
                'Play', '25010p05001', '1', 'Md. Jubayer Al Jarif', 'Section A',
                '‡gv: Ryev‡qi Avj Rvwid', 'Male', '2020-12-15 00:00:00', '2025-01-05 00:00:00', '20217617225106900',
                'Md. Sabuj', '†gv: meyR', 'Most. Julia Khatun', '†gvQv: Rywjqv LvZzb',
                '01772295333', 'Ekdanta', '2026', 'Morning',
                'Village: Satgacha, Post Office: Ekdanta, Upazila: Atgharia, District: Pabna',
            ],
            // Row 3: Female Nursery student, lowercase 0n + invalid ID month (23) + invalid admission date (23/22/25) + dual mobile
            [
                'Nursery', '25230n05035', '16', 'Tasfia Jahan', 'Section A',
                'Zvmwdqv Rvnvb', 'Female', '2021-11-26 00:00:00', '23/22/25', '',
                'Md. Sahan Shamin Biswas', '†gv: mvnvb kvwgb wek^vm', 'Murshida Khatun', 'gywk`v LvZzb',
                '01938573237 / 01953549239', 'Ekdanta', '2026', 'Morning',
                'Village: Par Gopalpur, Post Office: Naria Gadai, Upazila: Santhia, District: Pabna',
            ],
            // Row 4: Blank separator row
            array_fill(0, 19, ''),
            // Row 5: Partial row with empty Student ID (mimicking Row 88 Three Roll 6)
            ['Three', '', '6', '', '', '', '', '', '', '', '', '', '', '', '', '', '', '', ''],
            // Row 6: Male One student, missing DOB, '?' invalid mobile
            [
                'One', '24010105040', '1', 'Md. Takbir Hossain', 'Section A',
                '‡gv: ZvKwei †nv‡mb', 'Male', '', '2024-01-10 00:00:00', '',
                'Md. Tarikul Islam', '†gv: ZwiKzj Bmjvg', 'Mousumi Khatun', '‡gŠmywg LvZzb',
                '0172233072?', 'Ekdanta', '2026', 'Morning',
                'Village: Nagar Chachkia, Post Office: Ekdanta, Upazila: Atgharia, District: Pabna',
            ],
            // Row 7: Female Three student, outlier DOB (2000) & admission date (2012), mobile '0'
            [
                'Three', '12120305078', '1', 'Saimun Nahar Saba', 'Section A',
                'mvBgyb bvnvi mvev', 'Female', '2000-04-18 00:00:00', '2012-12-22 00:00:00', '',
                'Md. Monirul Islam', '†gv: gwbiæj Bmjvg', 'Most. Afroza Begum', '†gvQv: Avd‡ivRv †eMg',
                '0', 'Ekdanta', '2026', 'Morning',
                'Village: Dengar Gram, Post Office: Jumaikhiri, Upazila: Atgharia, District: Pabna',
            ],
        ];

        SimpleXLSXGen::fromArray($rows, 'Students')->saveAs($tmpFile);

        try {
            // Verify zero-dependency reader parses the file cleanly
            $parsed = app(SimpleXlsxReader::class)->readSheet($tmpFile, 'Students');
            $this->assertSame('Students', $parsed['sheet_name']);
            $this->assertCount(19, $parsed['headers']);
            $this->assertCount(6, $parsed['rows']);

            // Clear any activity logs from fixture setup before testing importer
            UserActivityLog::query()->delete();

            // 1. DRY-RUN: zero DB writes
            $this->artisan('macs:import-students-xlsx', [
                'file'      => $tmpFile,
                '--branch'  => 'Ekdanto Branch',
                '--dry-run' => true,
            ])->assertExitCode(0);

            $this->assertSame(0, Student::count());
            $this->assertSame(0, UserActivityLog::count());
            $this->assertSame(0, SmsLog::count());
            $this->assertSame(0, FeeInvoice::count());

            // 2. COMMIT: atomic insert of 4 valid students + 1 summary audit log + 0 SMS + 0 invoices
            $this->artisan('macs:import-students-xlsx', [
                'file'     => $tmpFile,
                '--branch' => 'Ekdanto Branch',
                '--commit' => true,
            ])->assertExitCode(0);

            $this->assertSame(4, Student::count());
            $this->assertSame(0, SmsLog::count());
            $this->assertSame(0, FeeInvoice::count());

            // Strictly ONE summary audit log (no 4x per-row model.created logs!)
            $this->assertSame(1, UserActivityLog::count());
            $this->assertDatabaseHas('user_activity_logs', [
                'event_type' => 'students.bulk_imported',
                'module'     => 'Students',
            ]);

            // Verify Row 2 (Play Male, uppercased 0P, Unicode Bengali, boy_thumb, Morning Student, structured address)
            $s1 = Student::where('student_identity', '25010P05001')->firstOrFail();
            $this->assertSame($ekdanto->id, (int) $s1->branch_id);
            $this->assertSame($session2026->id, (int) $s1->session_year_id);
            $this->assertSame($play->id, (int) $s1->class_id);
            $this->assertSame($secA->id, (int) $s1->section_id);
            $this->assertSame($morningStudent->id, (int) $s1->shift_id);
            $this->assertNotSame($morningStaff->id, (int) $s1->shift_id);
            $this->assertSame('img/boy_thumb.png', $s1->getRawOriginal('photo'));
            $this->assertSame('মো: জুবায়ের আল জারিফ', $s1->name_in_bangla);
            $this->assertSame('মো: সবুজ', $s1->father_name_bn);
            $this->assertSame('মোছা: জুলিয়া খাতুন', $s1->mother_name_bn);
            $this->assertSame('20217617225106900', $s1->birth_certificate);
            $this->assertSame('01772295333', $s1->guardian_mobile);
            $this->assertSame('Active', $s1->sms_status);
            $this->assertSame('Satgacha, Atgharia', $s1->present_village);
            $this->assertSame('Ekdanta', $s1->present_post_office);
            $this->assertSame('Pabna', $s1->present_district);
            $this->assertSame('Rajshahi', $s1->present_division);
            $this->assertSame('Satgacha, Atgharia', $s1->permanent_village);

            // Verify Row 3 (Female Nursery, uppercased 0N, girl_thumb, dual mobile split, NULL invalid admission_date)
            $s2 = Student::where('student_identity', '25230N05035')->firstOrFail();
            $this->assertSame($nursery->id, (int) $s2->class_id);
            $this->assertSame('img/girl_thumb.png', $s2->getRawOriginal('photo'));
            $this->assertNull($s2->admission_date);
            $this->assertSame('01938573237', $s2->guardian_mobile);
            $this->assertSame('01938573237', $s2->father_mobile);
            $this->assertSame('01953549239', $s2->mother_mobile);
            $this->assertSame('Active', $s2->sms_status);
            $this->assertSame('মো: সাহান শামিন বিশ্বাস', $s2->father_name_bn);

            // Verify Row 6 (missing DOB -> 2020-01-01 fallback, invalid '?' mobile -> N/A + Inactive SMS)
            $s3 = Student::where('student_identity', '24010105040')->firstOrFail();
            $this->assertSame($one->id, (int) $s3->class_id);
            $this->assertSame('2020-01-01', $s3->dob);
            $this->assertSame('N/A', $s3->guardian_mobile);
            $this->assertSame('N/A', $s3->father_mobile);
            $this->assertSame('N/A', $s3->mother_mobile);
            $this->assertSame('Inactive', $s3->sms_status);
            $this->assertSame('মৌসুমি খাতুন', $s3->mother_name_bn);

            // Verify Row 7 (Three Female, outlier dates kept verbatim, mobile '0' -> N/A + Inactive SMS)
            $s4 = Student::where('student_identity', '12120305078')->firstOrFail();
            $this->assertSame($three->id, (int) $s4->class_id);
            $this->assertSame('img/girl_thumb.png', $s4->getRawOriginal('photo'));
            $this->assertSame('2000-04-18', $s4->dob);
            $this->assertSame('2012-12-22', $s4->admission_date);
            $this->assertSame('N/A', $s4->guardian_mobile);
            $this->assertSame('Inactive', $s4->sms_status);
            $this->assertSame('মো: মনিরুল ইসলাম', $s4->father_name_bn);

            // 3. IDEMPOTENCY: Re-running --commit inserts 0 duplicates and writes 0 extra audit logs
            $this->artisan('macs:import-students-xlsx', [
                'file'     => $tmpFile,
                '--branch' => 'Ekdanto Branch',
                '--commit' => true,
            ])->assertExitCode(0);

            $this->assertSame(4, Student::count());
            $this->assertSame(1, UserActivityLog::count());
        } finally {
            @unlink($tmpFile);
        }
    }

    private function createRawStudent(
        Branch $branch,
        SessionYear $session,
        Classes $class,
        Section $section,
        string $identity,
        string $roll
    ): Student {
        return Student::create([
            'user_id'               => $this->superAdmin->id,
            'student_identity'      => $identity,
            'student_name'          => 'Test Student ' . $identity,
            'roll_number'           => $roll,
            'dob'                   => '2019-01-01',
            'gender'                => 'Male',
            'photo'                 => 'img/boy_thumb.png',
            'father_name'           => 'Test Father',
            'father_mobile'         => '01711111111',
            'mother_name'           => 'Test Mother',
            'mother_mobile'         => '01722222222',
            'guardian_name'         => 'Test Father',
            'guardian_mobile'       => '01711111111',
            'present_village'       => 'Test Village',
            'present_post_office'   => 'Test PO',
            'present_district'      => 'Pabna',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Test Village',
            'permanent_post_office' => 'Test PO',
            'permanent_district'    => 'Pabna',
            'permanent_division'    => 'Rajshahi',
            'status'                => 'Active',
            'sms_status'            => 'Active',
            'branch_id'             => $branch->id,
            'session_year_id'       => $session->id,
            'class_id'              => $class->id,
            'section_id'            => $section->id,
        ]);
    }
}
