<?php

namespace Tests\Feature;

use App\Models\AdmissionFeeStructure;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\FeeAdjustmentLog;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use App\Models\StudentCustomFee;
use App\Models\User;
use App\Models\UserPrivilegeOverride;
use App\Services\AccessControlService;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use App\Services\FeeGenerationService;
use App\Services\Students\StudentPromotionService;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PromotedMonthlyFeeResetAnd503Test extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $adminUser;
    protected User $teacherUser;
    protected Branch $branchJalalpur;
    protected SessionYear $session2026;
    protected SessionYear $session2027;
    protected Classes $clsPlay;
    protected Classes $clsNursery;
    protected Classes $clsTen;
    protected Section $secPlay2026;
    protected Section $secNursery2027;
    protected Section $secPlay2027;
    protected Section $secTen2027;
    protected FeeCategory $monthlyCat;
    protected FeeCategory $monthlyExamCat;
    protected FeeCategory $termExamCat;
    protected FeeCategory $sessionCat;
    protected FeeCategory $admissionCat;

    protected function setUp(): void
    {
        parent::setUp();

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $teacherRole = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher']);

        $this->superAdmin = User::create(['name' => 'Super Admin', 'email' => 'pmfr_super@macs.test', 'password' => bcrypt('secret')]);
        $this->superAdmin->assignRole($superRole);

        $this->adminUser = User::create(['name' => 'School Admin', 'email' => 'pmfr_admin@macs.test', 'password' => bcrypt('secret')]);
        $this->adminUser->assignRole($adminRole);

        $this->teacherUser = User::create(['name' => 'Teacher User', 'email' => 'pmfr_teacher@macs.test', 'password' => bcrypt('secret')]);
        $this->teacherUser->assignRole($teacherRole);

        $this->branchJalalpur = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->superAdmin->id]);

        $this->clsPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $this->clsNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);
        $this->clsTen = Classes::create(['class_name' => 'Ten', 'user_id' => $this->superAdmin->id]);

        $this->secPlay2026 = Section::create(['section_name' => 'A', 'class_id' => $this->clsPlay->id, 'session_year_id' => $this->session2026->id, 'user_id' => $this->superAdmin->id]);
        $this->secPlay2027 = Section::create(['section_name' => 'A', 'class_id' => $this->clsPlay->id, 'session_year_id' => $this->session2027->id, 'user_id' => $this->superAdmin->id]);
        $this->secNursery2027 = Section::create(['section_name' => 'A', 'class_id' => $this->clsNursery->id, 'session_year_id' => $this->session2027->id, 'user_id' => $this->superAdmin->id]);
        $this->secTen2027 = Section::create(['section_name' => 'A', 'class_id' => $this->clsTen->id, 'session_year_id' => $this->session2027->id, 'user_id' => $this->superAdmin->id]);

        $this->monthlyCat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->monthlyExamCat = FeeCategory::create(['name' => 'Monthly Exam Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->termExamCat = FeeCategory::create(['name' => 'Term Exam Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->sessionCat = FeeCategory::create(['name' => 'Session Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->admissionCat = FeeCategory::create(['name' => 'Admission Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
    }

    protected function makeStudent(string $identity, SessionYear $session, Classes $class, Section $section, string $roll, bool $promotedFrom2026 = false): Student
    {
        $student = Student::create([
            'user_id' => $this->superAdmin->id,
            'student_identity' => $identity,
            'student_name' => 'Student ' . $identity,
            'roll_number' => $roll,
            'dob' => '2018-05-10',
            'gender' => 'Male',
            'father_name' => 'Father ' . $identity,
            'father_mobile' => '01700000001',
            'mother_name' => 'Mother ' . $identity,
            'mother_mobile' => '01700000002',
            'guardian_name' => 'Guardian ' . $identity,
            'guardian_mobile' => '01700000003',
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $session->id,
            'class_id' => $class->id,
            'section_id' => $section->id,
            'status' => 'Active',
            'sms_status' => 'active',
            'present_village' => 'Jalalpur',
            'present_post_office' => 'Jalalpur',
            'present_district' => 'Pabna',
            'present_division' => 'Rajshahi',
            'permanent_village' => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district' => 'Pabna',
            'permanent_division' => 'Rajshahi',
        ]);

        if ($promotedFrom2026) {
            StudentAcademicHistory::create([
                'student_id' => $student->id,
                'session_year_id' => $this->session2026->id,
                'class_id' => $this->clsPlay->id,
                'section_id' => $this->secPlay2026->id,
                'branch_id' => $this->branchJalalpur->id,
                'roll_number' => $roll,
                'status' => 'Promoted',
            ]);
        }

        return $student;
    }

    public function test_a1_2_migration_up_down_backfill_preserves_2026_history_and_2027_exam_waivers(): void
    {
        $migrationPath = database_path('migrations/2026_12_22_000002_add_session_year_id_to_student_custom_fees_table.php');
        $migration = require $migrationPath;

        $promoted = $this->makeStudent('MIG-PROMO', $this->session2027, $this->clsNursery, $this->secNursery2027, '1', true);
        $cont2026 = $this->makeStudent('MIG-CONT26', $this->session2026, $this->clsPlay, $this->secPlay2026, '2', false);
        $new2027 = $this->makeStudent('MIG-NEW27', $this->session2027, $this->clsPlay, $this->secPlay2027, '3', false);

        // Roll back to pre-migration schema and seed legacy session-agnostic custom fees
        $migration->down();
        $this->assertFalse(Schema::hasColumn('student_custom_fees', 'session_year_id'));

        DB::table('student_custom_fees')->insert([
            ['student_id' => $promoted->id, 'fee_category_id' => $this->monthlyCat->id, 'amount' => '450.00', 'created_at' => now(), 'updated_at' => now()],
            ['student_id' => $promoted->id, 'fee_category_id' => $this->monthlyExamCat->id, 'amount' => '0.00', 'created_at' => now(), 'updated_at' => now()],
            ['student_id' => $promoted->id, 'fee_category_id' => $this->termExamCat->id, 'amount' => '0.00', 'created_at' => now(), 'updated_at' => now()],
            ['student_id' => $cont2026->id, 'fee_category_id' => $this->monthlyCat->id, 'amount' => '500.00', 'created_at' => now(), 'updated_at' => now()],
            ['student_id' => $new2027->id, 'fee_category_id' => $this->monthlyCat->id, 'amount' => '550.00', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Run up()
        $migration->up();
        $this->assertTrue(Schema::hasColumn('student_custom_fees', 'session_year_id'));

        // Promoted student's Monthly Fee moved to 2026 (does NOT carry over into 2027!)
        $this->assertSame(
            [$this->session2026->id],
            StudentCustomFee::where('student_id', $promoted->id)->where('fee_category_id', $this->monthlyCat->id)->pluck('session_year_id')->all()
        );

        // Promoted student's Exam & Term Fee 0.00 waivers stay active in 2027 AND keep a 2026 history copy
        $this->assertEqualsCanonicalizing(
            [$this->session2026->id, $this->session2027->id],
            StudentCustomFee::where('student_id', $promoted->id)->where('fee_category_id', $this->monthlyExamCat->id)->pluck('session_year_id')->all()
        );
        $this->assertEqualsCanonicalizing(
            [$this->session2026->id, $this->session2027->id],
            StudentCustomFee::where('student_id', $promoted->id)->where('fee_category_id', $this->termExamCat->id)->pluck('session_year_id')->all()
        );

        // Non-promoted 2026 stays 2026; brand-new 2027 stays 2027
        $this->assertSame(
            [$this->session2026->id],
            StudentCustomFee::where('student_id', $cont2026->id)->where('fee_category_id', $this->monthlyCat->id)->pluck('session_year_id')->all()
        );
        $this->assertSame(
            [$this->session2027->id],
            StudentCustomFee::where('student_id', $new2027->id)->where('fee_category_id', $this->monthlyCat->id)->pluck('session_year_id')->all()
        );

        // down() deduplicates cleanly keeping latest session row per (student_id, fee_category_id)
        $migration->down();
        $this->assertFalse(Schema::hasColumn('student_custom_fees', 'session_year_id'));
        $this->assertSame(5, DB::table('student_custom_fees')->count());

        // Restore migrated schema for RefreshDatabase parity
        $migration->up();
        $this->assertTrue(Schema::hasColumn('student_custom_fees', 'session_year_id'));
    }

    public function test_promotion_and_controller_custom_fee_edits_strictly_isolated_by_session(): void
    {
        $setup2026 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id, 'fee_category_id' => $this->monthlyCat->id,
            'amount' => '650.00', 'fee_month' => 'Monthly', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);
        $setup2027 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id, 'fee_category_id' => $this->monthlyCat->id,
            'amount' => '670.00', 'fee_month' => 'Monthly', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);

        $student = $this->makeStudent('ISO-26-27', $this->session2026, $this->clsPlay, $this->secPlay2026, '1', false);

        StudentCustomFee::create([
            'student_id' => $student->id,
            'fee_category_id' => $this->monthlyCat->id,
            'session_year_id' => $this->session2026->id,
            'amount' => '450.00',
        ]);

        $inv2026 = FeeInvoice::create([
            'invoice_no' => 'INV-202601-5001',
            'student_id' => $student->id,
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2026->id,
            'branch_name_snapshot' => $this->branchJalalpur->branch_name,
            'fee_setup_id' => $setup2026->id,
            'amount' => '650.00', 'discount' => '200.00', 'net_amount' => '450.00',
            'paid_amount' => '0.00', 'due_amount' => '450.00', 'status' => 'Unpaid',
            'due_date' => '2026-01-10', 'user_id' => $this->superAdmin->id,
        ]);

        // Promote 2026 -> 2027 (keeps 2026 custom fee untouched!)
        app(StudentPromotionService::class)->executePromotion([
            'action' => 'promote',
            'from_branch' => $this->branchJalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class' => $this->clsPlay->id,
            'to_branch' => $this->branchJalalpur->id,
            'to_session' => $this->session2027->id,
            'to_class' => $this->clsNursery->id,
            'to_section' => $this->secNursery2027->id,
            'result_basis' => 'current_roll',
            'items' => [['student_id' => $student->id, 'new_roll' => '1']],
        ], $this->superAdmin->id);

        // Confirm FeeGenerationService's session-scoped custom fee lookup ignores 2026 Monthly Fee in 2027
        $this->assertNull(
            StudentCustomFee::where('student_id', $student->id)
                ->where('fee_category_id', $this->monthlyCat->id)
                ->forSession($this->session2027->id)
                ->first()
        );
        $this->assertNotNull(
            StudentCustomFee::where('student_id', $student->id)
                ->where('fee_category_id', $this->monthlyCat->id)
                ->forSession($this->session2026->id)
                ->first()
        );

        // Simulate 2027 January invoice generated with the exact FeeGenerationService session-scoped lookup
        // (note: FeeGenerationService::generate uses MySQL GET_LOCK which SQLite :memory: does not support)
        $customFee2027 = StudentCustomFee::where('student_id', $student->id)
            ->where('fee_category_id', $setup2027->fee_category_id)
            ->where('session_year_id', (int) $setup2027->session_year_id)
            ->first();
        $net2027 = $customFee2027 ? bcadd((string) $customFee2027->amount, '0.00', 2) : bcadd((string) $setup2027->amount, '0.00', 2);
        $disc2027 = bcsub(bcadd((string) $setup2027->amount, '0.00', 2), $net2027, 2);

        $inv2027 = FeeInvoice::create([
            'invoice_no' => 'INV-202701-5002',
            'student_id' => $student->id,
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2027->id,
            'branch_name_snapshot' => $this->branchJalalpur->branch_name,
            'fee_setup_id' => $setup2027->id,
            'amount' => $setup2027->amount,
            'discount' => bccomp($disc2027, '0.00', 2) > 0 ? $disc2027 : '0.00',
            'net_amount' => $net2027,
            'paid_amount' => '0.00',
            'due_amount' => $net2027,
            'status' => 'Unpaid',
            'due_date' => '2027-01-10',
            'user_id' => $this->superAdmin->id,
        ]);
        $this->assertEquals('670.00', bcadd((string) $inv2027->amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $inv2027->discount, '0.00', 2));
        $this->assertEquals('670.00', bcadd((string) $inv2027->net_amount, '0.00', 2));

        // 2026 custom fee row stays intact
        $this->assertDatabaseHas('student_custom_fees', [
            'student_id' => $student->id,
            'fee_category_id' => $this->monthlyCat->id,
            'session_year_id' => $this->session2026->id,
            'amount' => '450.00',
        ]);

        // Save 2027 custom fee (500.00) via StudentController -> MUST NOT alter 2026 Unpaid invoice!
        $saveRes = $this->actingAs($this->superAdmin)
            ->postJson("/ajax/students/{$student->id}/custom-fees", [
                'fee_category_id' => $this->monthlyCat->id,
                'session_year_id' => $this->session2027->id,
                'amount' => '500.00',
            ])
            ->assertOk();
        $cf2027Id = (int) $saveRes->json('data.id');

        $this->assertEquals('450.00', bcadd((string) $inv2026->fresh()->net_amount, '0.00', 2));
        $this->assertEquals('500.00', bcadd((string) $inv2027->fresh()->net_amount, '0.00', 2));

        // Delete 2027 custom fee via controller method (note: pre-existing routes/web.php:251–254 omits DELETE route)
        // -> reverts 2027 to 670.00 with FeeAdjustmentLog; 2026 stays 450.00!
        $this->actingAs($this->superAdmin);
        $delRes = app(\App\Http\Controllers\StudentController::class)->deleteCustomFee($cf2027Id);
        $this->assertSame(200, $delRes->getStatusCode());

        $this->assertEquals('450.00', bcadd((string) $inv2026->fresh()->net_amount, '0.00', 2));
        $this->assertEquals('670.00', bcadd((string) $inv2027->fresh()->net_amount, '0.00', 2));
        $this->assertDatabaseHas('fee_adjustment_logs', [
            'fee_invoice_id' => $inv2027->id,
            'new_net_amount' => '670.00',
        ]);

        // Continuous adjustment via FeeCollectionController on 2027 invoice MUST NOT alter 2026 invoice!
        $this->actingAs($this->superAdmin)
            ->postJson(route('fees.invoice.adjust'), [
                'invoice_id' => $inv2027->id,
                'mode' => 'set_amount',
                'scope' => 'continuous',
                'amount' => '550.00',
                'reason' => '2027 session concession test',
            ])
            ->assertOk();

        $this->assertEquals('450.00', bcadd((string) $inv2026->fresh()->net_amount, '0.00', 2));
        $this->assertEquals('550.00', bcadd((string) $inv2027->fresh()->net_amount, '0.00', 2));
        $this->assertDatabaseHas('student_custom_fees', [
            'student_id' => $student->id,
            'session_year_id' => $this->session2026->id,
            'amount' => '450.00',
        ]);
        $this->assertDatabaseHas('student_custom_fees', [
            'student_id' => $student->id,
            'session_year_id' => $this->session2027->id,
            'amount' => '550.00',
        ]);
    }

    protected function seedReconciliationFixture(): array
    {
        $sNursery2027 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id, 'fee_category_id' => $this->monthlyCat->id,
            'amount' => '670.00', 'fee_month' => 'Monthly', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);
        $sPlay2027 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2027->id, 'fee_category_id' => $this->monthlyCat->id,
            'amount' => '670.00', 'fee_month' => 'Monthly', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);
        $sTen2027 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsTen->id,
            'session_year_id' => $this->session2027->id, 'fee_category_id' => $this->monthlyCat->id,
            'amount' => '1120.00', 'fee_month' => 'Monthly', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);
        $sPlay2026 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id, 'fee_category_id' => $this->monthlyCat->id,
            'amount' => '650.00', 'fee_month' => 'Monthly', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);
        $sMonthlyExam2027 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id, 'fee_category_id' => $this->monthlyExamCat->id,
            'amount' => '150.00', 'fee_month' => 'March', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);
        $sTermExam2027 = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id, 'fee_category_id' => $this->termExamCat->id,
            'amount' => '300.00', 'fee_month' => 'March', 'status' => 'Active', 'user_id' => $this->superAdmin->id,
        ]);

        $stuPromUnp = $this->makeStudent('REC-PU', $this->session2027, $this->clsNursery, $this->secNursery2027, '1', true);
        $stuPromTen = $this->makeStudent('REC-TEN', $this->session2027, $this->clsTen, $this->secTen2027, '1', true);
        $stuPromZero = $this->makeStudent('REC-PZ', $this->session2027, $this->clsNursery, $this->secNursery2027, '2', true);
        $stuNewPlay = $this->makeStudent('REC-NP', $this->session2027, $this->clsPlay, $this->secPlay2027, '1', false);
        $stuCash = $this->makeStudent('REC-CASH', $this->session2027, $this->clsNursery, $this->secNursery2027, '3', true);
        $stu2026 = $this->makeStudent('REC-2026', $this->session2026, $this->clsPlay, $this->secPlay2026, '9', false);

        // Preserve 2 Exam/Term waivers for promoted student in 2027
        StudentCustomFee::create(['student_id' => $stuPromZero->id, 'fee_category_id' => $this->monthlyExamCat->id, 'session_year_id' => $this->session2027->id, 'amount' => '0.00']);
        StudentCustomFee::create(['student_id' => $stuPromZero->id, 'fee_category_id' => $this->termExamCat->id, 'session_year_id' => $this->session2027->id, 'amount' => '0.00']);

        $mkInv = fn (string $no, Student $s, FeeSetup $fs, SessionYear $sy, string $amt, string $disc, string $net, string $paid, string $due, string $status): FeeInvoice => FeeInvoice::create([
            'invoice_no' => $no, 'student_id' => $s->id, 'branch_id' => $this->branchJalalpur->id, 'session_year_id' => $sy->id,
            'branch_name_snapshot' => $this->branchJalalpur->branch_name, 'fee_setup_id' => $fs->id,
            'amount' => $amt, 'discount' => $disc, 'net_amount' => $net, 'paid_amount' => $paid, 'due_amount' => $due,
            'status' => $status, 'due_date' => $sy->session_name . '-02-10', 'user_id' => $this->superAdmin->id,
        ]);

        // Eligible #1: Promoted Nursery Unpaid (650 - 200 = 450 -> 670, delta +220)
        $invPromUnp = $mkInv('INV-202702-1001', $stuPromUnp, $sNursery2027, $this->session2027, '650.00', '200.00', '450.00', '0.00', '450.00', 'Unpaid');
        // Eligible #2: Promoted Ten Unpaid (1600 - 300 = 1300 -> 1120, delta -180)
        $invPromTen = $mkInv('INV-202702-1002', $stuPromTen, $sTen2027, $this->session2027, '1600.00', '300.00', '1300.00', '0.00', '1300.00', 'Unpaid');
        // Eligible #3: Promoted Zero-Cash Paid waiver (650 - 650 = 0, paid=0 -> reopen Unpaid 670, delta +670)
        $invPromZero = $mkInv('INV-202702-1003', $stuPromZero, $sNursery2027, $this->session2027, '650.00', '650.00', '0.00', '0.00', '0.00', 'Paid');
        // Eligible #4: Brand-new 2027 Play Unpaid (650 -> 670, delta +20)
        $invNewPlay = $mkInv('INV-202702-1004', $stuNewPlay, $sPlay2027, $this->session2027, '650.00', '0.00', '650.00', '0.00', '650.00', 'Unpaid');

        // Excluded #1: Cancelled Jan invoice
        $invCancelled = $mkInv('INV-202701-1005', $stuPromUnp, $sNursery2027, $this->session2027, '650.00', '0.00', '650.00', '0.00', '0.00', 'Cancelled');
        // Excluded #2: Real cash-paid invoice with active FeePayment
        $invCashPaid = $mkInv('INV-202702-1006', $stuCash, $sNursery2027, $this->session2027, '650.00', '0.00', '650.00', '650.00', '0.00', 'Paid');
        FeePayment::create([
            'receipt_no' => 'RCP-REC-1006', 'fee_invoice_id' => $invCashPaid->id, 'student_id' => $stuCash->id,
            'paid_amount' => '650.00', 'payment_method' => 'Cash', 'payment_date' => '2027-02-02',
            'status' => 'Active', 'collected_by' => $this->superAdmin->id,
        ]);
        // Excluded #3: 2026 Unpaid invoice
        $inv2026 = $mkInv('INV-202602-1007', $stu2026, $sPlay2026, $this->session2026, '650.00', '200.00', '450.00', '0.00', '450.00', 'Unpaid');
        // Excluded #4: Exam/Term 0.00 waivers
        $invMExam = $mkInv('INV-202703-1008', $stuPromZero, $sMonthlyExam2027, $this->session2027, '150.00', '150.00', '0.00', '0.00', '0.00', 'Paid');
        $invTExam = $mkInv('INV-202703-1009', $stuPromZero, $sTermExam2027, $this->session2027, '300.00', '300.00', '0.00', '0.00', '0.00', 'Paid');

        // Excluded #5: INV-SES-* promoted package invoice
        $admStruct = app(AdmissionFeeStructureService::class)->createStructure([
            'branch_id' => $this->branchJalalpur->id, 'class_id' => $this->clsNursery->id, 'session_year_id' => null,
            'structure_type' => AdmissionFeeStructure::TYPE_PROMOTED, 'structure_name' => 'Nursery Session Fee',
            'status' => 'Active', 'total_amount' => '2070.00', 'includes_monthly_tuition' => true, 'tuition_month_number' => 1,
            'items' => [
                ['fee_category_id' => $this->monthlyCat->id, 'head_name' => 'Monthly Tuition Fee (January)', 'amount' => '670.00', 'is_discountable' => false, 'is_tuition_head' => true, 'sort_order' => 10],
                ['fee_category_id' => $this->sessionCat->id, 'head_name' => 'Session Fee', 'amount' => '1400.00', 'is_discountable' => true, 'is_tuition_head' => false, 'sort_order' => 20],
            ],
        ], $this->superAdmin->id);
        $pkgInv = app(AdmissionInvoiceService::class)->generateForStudent($stuPromUnp, ['structure_type' => AdmissionFeeStructure::TYPE_PROMOTED], $this->adminUser->id)['invoice'];

        return compact('invPromUnp', 'invPromTen', 'invPromZero', 'invNewPlay', 'invCancelled', 'invCashPaid', 'inv2026', 'invMExam', 'invTExam', 'pkgInv', 'admStruct');
    }

    public function test_a2_3_reconciliation_preview_commit_idempotency_and_strict_exclusions(): void
    {
        $fx = $this->seedReconciliationFixture();
        $logCountBefore = FeeAdjustmentLog::count();

        // 1. CLI Dry-Run writes 0 DB changes
        $this->assertSame(0, Artisan::call('fees:reset-promoted-monthly-discounts', ['session' => '2027']));
        $cliDry = Artisan::output();
        $this->assertStringContainsString('[DRY-RUN MODE]', $cliDry);
        $this->assertStringContainsString('730.00', $cliDry);
        $this->assertSame($logCountBefore, FeeAdjustmentLog::count());
        $this->assertEquals('450.00', bcadd((string) $fx['invPromUnp']->fresh()->net_amount, '0.00', 2));

        // 2. UI Preview matches exact counts & BCMath delta (+220 - 180 + 670 + 20 = +730.00) with 0 DB writes
        $this->actingAs($this->adminUser)
            ->getJson(route('fees.monthly_reconciliation.preview', ['session_year_id' => $this->session2027->id]))
            ->assertOk()
            ->assertJsonPath('totals.eligible_count', 4)
            ->assertJsonPath('totals.promoted_unpaid_count', 2)
            ->assertJsonPath('totals.promoted_zero_paid_count', 1)
            ->assertJsonPath('totals.new_admission_unpaid_count', 1)
            ->assertJsonPath('totals.skipped_cancelled', 1)
            ->assertJsonPath('totals.skipped_cash_paid', 1)
            ->assertJsonPath('totals.preserved_exam_waivers_count', 2)
            ->assertJsonPath('totals.net_delta', '730.00');

        // 3. Commit via CLI --commit updates strictly the 4 eligible invoices
        $this->assertSame(0, Artisan::call('fees:reset-promoted-monthly-discounts', ['session' => '2027', '--commit' => true]));
        $this->assertSame($logCountBefore + 4, FeeAdjustmentLog::count());

        $this->assertEquals('670.00', bcadd((string) $fx['invPromUnp']->fresh()->net_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $fx['invPromUnp']->fresh()->discount, '0.00', 2));
        $this->assertEquals('1120.00', bcadd((string) $fx['invPromTen']->fresh()->amount, '0.00', 2));
        $this->assertEquals('1120.00', bcadd((string) $fx['invPromTen']->fresh()->net_amount, '0.00', 2));
        $this->assertSame('Unpaid', $fx['invPromZero']->fresh()->status);
        $this->assertEquals('670.00', bcadd((string) $fx['invPromZero']->fresh()->due_amount, '0.00', 2));
        $this->assertEquals('670.00', bcadd((string) $fx['invNewPlay']->fresh()->net_amount, '0.00', 2));

        // Strict Exclusions remain 100% untouched
        $this->assertSame('Cancelled', $fx['invCancelled']->fresh()->status);
        $this->assertSame('Paid', $fx['invCashPaid']->fresh()->status);
        $this->assertEquals('650.00', bcadd((string) $fx['invCashPaid']->fresh()->amount, '0.00', 2));
        $this->assertEquals('450.00', bcadd((string) $fx['inv2026']->fresh()->net_amount, '0.00', 2));
        $this->assertSame('Paid', $fx['invMExam']->fresh()->status);
        $this->assertEquals('0.00', bcadd((string) $fx['invMExam']->fresh()->net_amount, '0.00', 2));
        $this->assertSame('Paid', $fx['invTExam']->fresh()->status);
        $this->assertEquals('0.00', bcadd((string) $fx['invTExam']->fresh()->net_amount, '0.00', 2));
        $this->assertEquals('2070.00', bcadd((string) $fx['pkgInv']->fresh()->amount, '0.00', 2));

        // 4. Re-run is 100% idempotent
        $this->actingAs($this->superAdmin)
            ->postJson(route('fees.monthly_reconciliation.execute'), ['session_year_id' => $this->session2027->id])
            ->assertOk()
            ->assertJsonPath('updated_count', 0)
            ->assertJsonPath('logged_count', 0);
    }

    public function test_a3_2_reconciliation_ui_rbac_strictly_super_admin_and_admin_only(): void
    {
        $this->seedReconciliationFixture();

        $managePriv = Privilege::firstOrCreate(['slug' => 'fees.setup.manage'], ['name' => 'Manage Fee Setups']);
        $viewPriv = Privilege::firstOrCreate(['slug' => 'fees.setup.view'], ['name' => 'View Fee Setups']);
        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $adminRole->privileges()->syncWithoutDetaching([$managePriv->id, $viewPriv->id]);
        app(AccessControlService::class)->forgetUserCache($this->adminUser->id);

        $acctRole = Role::firstOrCreate(['slug' => 'account-manager'], ['name' => 'Account Manager']);
        $accountant = User::create(['name' => 'Account Manager', 'email' => 'pmfr_acct@macs.test', 'password' => bcrypt('secret')]);
        $accountant->assignRole($acctRole);
        UserPrivilegeOverride::create([
            'user_id' => $accountant->id, 'privilege_id' => $managePriv->id,
            'effect' => UserPrivilegeOverride::EFFECT_ALLOW, 'granted_by' => $this->superAdmin->id,
        ]);

        // Accountant (even with fees.setup.manage override) and Teacher get 403
        foreach ([$accountant->fresh(), $this->teacherUser] as $blocked) {
            $this->actingAs($blocked)
                ->getJson(route('fees.monthly_reconciliation.preview'))
                ->assertStatus(403);
            $this->actingAs($blocked)
                ->postJson(route('fees.monthly_reconciliation.execute'))
                ->assertStatus(403);
        }

        // Accountant opens /fees/setup but trigger button is hidden
        $acctHtml = $this->actingAs($accountant->fresh())
            ->get(route('fees.setup.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('Reconcile Monthly Fees', $acctHtml);

        // Super Admin and Admin see trigger & get 200
        foreach ([$this->superAdmin, $this->adminUser] as $allowed) {
            $html = $this->actingAs($allowed)
                ->get(route('fees.setup.index'))
                ->assertOk()
                ->getContent();
            $this->assertStringContainsString('Reconcile Monthly Fees', $html);
            $this->assertStringContainsString('Confirm &amp; Recalculate', $html);
            $this->assertStringContainsString('isReconcileCompleted()', $html);
            $this->assertStringContainsString('<span>Reconciled</span>', $html);
            $this->assertStringContainsString('Preview snapshot before run', $html);
            $this->assertStringNotContainsString("await showSuccess(data.message || 'Monthly fee reconciliation completed.')", $html);

            $this->actingAs($allowed)
                ->getJson(route('fees.monthly_reconciliation.preview', ['session_year_id' => $this->session2027->id]))
                ->assertOk()
                ->assertJsonPath('success', true);
        }
    }

    public function test_b1_1_503_maintenance_page_self_contained_zero_queries_and_api_json(): void
    {
        $raw = (string) file_get_contents(resource_path('views/errors/503.blade.php'));
        $this->assertStringNotContainsString('@vite', $raw);
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $raw);
        $this->assertStringNotContainsString('fonts.googleapis.com', $raw);
        $this->assertStringNotContainsString('auth()->user()', $raw);
        $this->assertStringNotContainsString('img/logo.png', $raw);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $rendered = view('errors.503')->render();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries);
        $this->assertStringContainsString('Scheduled Maintenance', $rendered);
        $this->assertStringContainsString('Refresh Page', $rendered);
        $this->assertStringContainsString('HTTP 503', $rendered);
        $this->assertStringContainsString('tyro-dashboard-theme', $rendered);
        $this->assertStringContainsString('<svg', $rendered);

        // Verify HTTP 503 renders HTML for browsers and JSON for API requests
        Route::get('/_test/force-503', fn () => abort(503, 'Maintenance'));
        Route::get('/api/_test/force-503', fn () => abort(503, 'Maintenance'));

        $this->get('/_test/force-503')
            ->assertStatus(503)
            ->assertSee('Scheduled Maintenance');

        $this->getJson('/api/_test/force-503')
            ->assertStatus(503)
            ->assertJsonStructure(['message']);
    }
}
