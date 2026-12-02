<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\User;
use App\Services\ClassWiseFinancialReportService;
use App\Services\FeeGenerationService;
use App\Services\FeeSetupCarryForwardService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DynamicSessionFeeSetupTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected Branch $branch;
    protected SessionYear $session2026;
    protected SessionYear $session2027;
    protected FeeCategory $catMonthly;
    protected FeeCategory $catMonthlyExam;
    protected FeeCategory $catTermExam;
    protected FeeCategory $catAdmission;
    protected FeeCategory $catFine;

    /** @var array<string, Classes> */
    protected array $classesByName = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::firstOrCreate(
            ['email' => 'admin_dynamic_fee_test@macsschool.com'],
            ['name' => 'Fee Setup Admin', 'password' => bcrypt('password')]
        );
        $adminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->adminUser->assignRole($adminRole);

        $this->branch = Branch::create([
            'branch_name' => 'Jalalpur Branch',
            'user_id'     => $this->adminUser->id,
        ]);

        $this->session2026 = SessionYear::create([
            'session_name' => '2026',
            'user_id'      => $this->adminUser->id,
        ]);

        $this->session2027 = SessionYear::create([
            'session_name' => '2027',
            'user_id'      => $this->adminUser->id,
        ]);

        // Insert classes intentionally out of order to verify Play -> Ten academic global scope
        $scrambledClasses = ['Five', 'Ten', 'Play', 'Eight', 'One', 'Nursery', 'Nine', 'Three', 'Six', 'Two', 'Seven', 'Four'];
        foreach ($scrambledClasses as $name) {
            $cls = Classes::create([
                'class_name' => $name,
                'user_id'    => $this->adminUser->id,
            ]);
            $this->classesByName[$name] = $cls;
        }

        $this->catMonthly     = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $this->catMonthlyExam = FeeCategory::create(['name' => 'Monthly Exam Fee', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $this->catTermExam    = FeeCategory::create(['name' => 'Term Exam Fee', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $this->catAdmission   = FeeCategory::create(['name' => 'Admission Fee', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $this->catFine        = FeeCategory::create(['name' => 'Fine', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
    }

    protected function makeStudent(SessionYear $session, Classes $class, string $identity, string $roll = '1'): Student
    {
        $section = Section::firstOrCreate(
            [
                'section_name'    => 'A',
                'class_id'        => $class->id,
                'session_year_id' => $session->id,
            ],
            [
                'user_id' => $this->adminUser->id,
            ]
        );

        return Student::create([
            'user_id'               => $this->adminUser->id,
            'student_identity'      => $identity,
            'student_name'          => "Student {$identity}",
            'roll_number'           => $roll,
            'dob'                   => '2016-01-01',
            'gender'                => 'Male',
            'blood_group'           => 'A+',
            'religion'              => 'Islam',
            'father_name'           => 'Father Name',
            'father_mobile'         => '01711000001',
            'mother_name'           => 'Mother Name',
            'mother_mobile'         => '01711000002',
            'guardian_name'         => 'Guardian Name',
            'guardian_mobile'       => '01711000001',
            'present_village'       => 'Village',
            'present_post_office'   => 'PO',
            'present_district'      => 'Pabna',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Village',
            'permanent_post_office' => 'PO',
            'permanent_district'    => 'Pabna',
            'permanent_division'    => 'Rajshahi',
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $session->id,
            'class_id'              => $class->id,
            'section_id'            => $section->id,
            'status'                => 'active',
        ]);
    }

    /**
     * Test 1: Clone core excludes legacy Admission Fee & Fine by default, never generates invoices,
     * is strictly idempotent on repeated execution, and supports explicit Admission Fee opt-in.
     */
    public function test_clone_core_excludes_admission_by_default_and_is_idempotent(): void
    {
        $clsPlay = $this->classesByName['Play'];

        // Seed 7 active scheduled items + 1 legacy Admission Fee + 1 Fine + 1 Inactive item in 2026
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '650.00', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);
        foreach (['March', 'July', 'October'] as $m) {
            FeeSetup::create([
                'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
                'fee_category_id' => $this->catMonthlyExam->id, 'amount' => '150.00', 'fee_month' => $m,
                'status' => 'Active', 'user_id' => $this->adminUser->id,
            ]);
        }
        foreach (['April', 'August', 'November'] as $m) {
            FeeSetup::create([
                'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
                'fee_category_id' => $this->catTermExam->id, 'amount' => '250.00', 'fee_month' => $m,
                'status' => 'Active', 'user_id' => $this->adminUser->id,
            ]);
        }
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catAdmission->id, 'amount' => '1000.00', 'fee_month' => null,
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catFine->id, 'amount' => '50.00', 'fee_month' => null,
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '500.00', 'fee_month' => 'January',
            'status' => 'Inactive', 'user_id' => $this->adminUser->id,
        ]);

        // Enroll an active student in 2027 to prove review-first safety (0 invoices auto-generated)
        $this->makeStudent($this->session2027, $clsPlay, 'STU-2027-PLAY-1', '1');

        $service = app(FeeSetupCarryForwardService::class);

        // 1. Read-only preview writes zero rows
        $preview = $service->previewClone($this->session2026->id, $this->session2027->id);
        $this->assertSame(7, $preview['will_create']);
        $this->assertSame(0, $preview['will_skip_existing']);
        $this->assertSame(1, $preview['excluded_admission']);
        $this->assertSame(0, FeeSetup::where('session_year_id', $this->session2027->id)->count());

        // 2. First clone copies 7 scheduled items, excludes Admission Fee & Fine & Inactive, writes 0 invoices
        $firstRun = $service->cloneSessionSetups($this->session2026->id, $this->session2027->id, [], $this->adminUser->id);
        $this->assertSame(7, $firstRun['created_count']);
        $this->assertSame(0, $firstRun['skipped_count']);
        $this->assertSame(1, $firstRun['excluded_admission']);
        $this->assertSame(7, FeeSetup::where('session_year_id', $this->session2027->id)->count());
        $this->assertSame(0, FeeSetup::where('session_year_id', $this->session2027->id)->where('fee_category_id', $this->catAdmission->id)->count());
        $this->assertSame(0, FeeSetup::where('session_year_id', $this->session2027->id)->where('fee_category_id', $this->catFine->id)->count());
        $this->assertSame(0, FeeInvoice::count(), 'Review-first safety violated: invoices must never be auto-generated during clone.');

        // 3. Second clone run is 100% idempotent (0 created, 7 skipped, 0 duplicates)
        $secondRun = $service->cloneSessionSetups($this->session2026->id, $this->session2027->id, [], $this->adminUser->id);
        $this->assertSame(0, $secondRun['created_count']);
        $this->assertSame(7, $secondRun['skipped_count']);
        $this->assertSame(7, FeeSetup::where('session_year_id', $this->session2027->id)->count());

        // 4. Optional opt-in includes legacy Admission Fee without duplicating the 7 existing slots
        $optInRun = $service->cloneSessionSetups(
            $this->session2026->id,
            $this->session2027->id,
            ['include_admission_fee' => true],
            $this->adminUser->id
        );
        $this->assertSame(1, $optInRun['created_count']);
        $this->assertSame(7, $optInRun['skipped_count']);
        $this->assertSame(8, FeeSetup::where('session_year_id', $this->session2027->id)->count());
        $this->assertSame(1, FeeSetup::where('session_year_id', $this->session2027->id)->where('fee_category_id', $this->catAdmission->id)->count());
    }

    /**
     * Test 2: BCMath flat & percentage adjustments calculate exact half-up 2dp amounts,
     * and any adjustment producing a negative fee is rejected with HTTP 422 and zero rows written.
     */
    public function test_bcmath_flat_and_percent_adjustments_and_negative_rejection(): void
    {
        $clsOne = $this->classesByName['One'];
        $clsTwo = $this->classesByName['Two'];

        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsOne->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '700.00', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsTwo->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '333.35', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);

        // 1. Flat adjustment (+50.00) into 2027 via HTTP endpoint
        $flatResp = $this->actingAs($this->adminUser)->postJson(route('fees.setup.copy_from_session'), [
            'source_session_id' => $this->session2026->id,
            'target_session_id' => $this->session2027->id,
            'adjustment_type'   => 'flat',
            'adjustment_value'  => '50',
        ]);
        $flatResp->assertStatus(200)->assertJsonPath('success', true)->assertJsonPath('summary.created_count', 2);

        $clsOne2027 = FeeSetup::where('session_year_id', $this->session2027->id)->where('class_id', $clsOne->id)->firstOrFail();
        $clsTwo2027 = FeeSetup::where('session_year_id', $this->session2027->id)->where('class_id', $clsTwo->id)->firstOrFail();
        $this->assertSame('750.00', number_format((float) $clsOne2027->amount, 2, '.', ''));
        $this->assertSame('383.35', number_format((float) $clsTwo2027->amount, 2, '.', ''));

        // 2. Percent adjustment (+10%) into 2028 (333.35 * 1.10 = 366.685 -> half-up 366.69)
        $session2028 = SessionYear::create(['session_name' => '2028', 'user_id' => $this->adminUser->id]);
        $pctResp = $this->actingAs($this->adminUser)->postJson(route('fees.setup.copy_from_session'), [
            'source_session_id' => $this->session2026->id,
            'target_session_id' => $session2028->id,
            'adjustment_type'   => 'percent',
            'adjustment_value'  => '10',
        ]);
        $pctResp->assertStatus(200)->assertJsonPath('success', true)->assertJsonPath('summary.created_count', 2);

        $clsOne2028 = FeeSetup::where('session_year_id', $session2028->id)->where('class_id', $clsOne->id)->firstOrFail();
        $clsTwo2028 = FeeSetup::where('session_year_id', $session2028->id)->where('class_id', $clsTwo->id)->firstOrFail();
        $this->assertSame('770.00', number_format((float) $clsOne2028->amount, 2, '.', ''));
        $this->assertSame('366.69', number_format((float) $clsTwo2028->amount, 2, '.', ''));

        // 3. Negative resulting amount (-500 flat makes 333.35 -> -166.65) must return 422 and rollback atomically
        $session2029 = SessionYear::create(['session_name' => '2029', 'user_id' => $this->adminUser->id]);
        $negFlatResp = $this->actingAs($this->adminUser)->postJson(route('fees.setup.copy_from_session'), [
            'source_session_id' => $this->session2026->id,
            'target_session_id' => $session2029->id,
            'adjustment_type'   => 'flat',
            'adjustment_value'  => '-500',
        ]);
        $negFlatResp->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(0, FeeSetup::where('session_year_id', $session2029->id)->count(), 'Transaction must roll back all rows when any adjusted amount is negative.');

        // 4. Negative percent (-110%) also rejected with 422
        $negPctResp = $this->actingAs($this->adminUser)->postJson(route('fees.setup.copy_from_session'), [
            'source_session_id' => $this->session2026->id,
            'target_session_id' => $session2029->id,
            'adjustment_type'   => 'percent',
            'adjustment_value'  => '-110',
        ]);
        $negPctResp->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(0, FeeSetup::where('session_year_id', $session2029->id)->count());
    }

    /**
     * Test 3: Historical isolation — cloning 2026 -> 2027 and raising 2027 Class Five Monthly Fee (800 -> 950)
     * via Bulk Matrix leaves 2026 FeeSetup and 2026 ClassWiseFinancialReportService totals untouched (0.00 delta).
     */
    public function test_historical_isolation_between_sessions_and_financial_report(): void
    {
        $clsFive = $this->classesByName['Five'];
        $stu2026 = $this->makeStudent($this->session2026, $clsFive, 'STU-2026-FIVE-1', '1');

        $setup2026 = FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsFive->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '800.00', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);

        $invoice2026 = FeeInvoice::create([
            'invoice_no'   => 'INV-202603-FIVE-001',
            'student_id'   => $stu2026->id,
            'fee_setup_id' => $setup2026->id,
            'amount'       => 800.00,
            'discount'     => 0.00,
            'net_amount'   => 800.00,
            'paid_amount'  => 800.00,
            'due_amount'   => 0.00,
            'status'       => 'Paid',
            'due_date'     => '2026-03-10',
            'user_id'      => $this->adminUser->id,
        ]);

        FeePayment::create([
            'fee_invoice_id' => $invoice2026->id,
            'student_id'     => $stu2026->id,
            'paid_amount'    => 800.00,
            'payment_date'   => '2026-03-10',
            'payment_method' => 'Cash',
            'receipt_no'     => 'REC-HIST-001',
            'collected_by'   => $this->adminUser->id,
        ]);

        $reportService = app(ClassWiseFinancialReportService::class);
        $beforeReport = $reportService->generateReport(['session_year_id' => $this->session2026->id]);
        $beforeFive = collect($beforeReport['rows'])->firstWhere('class_id', $clsFive->id);

        // Clone 2026 -> 2027
        $this->actingAs($this->adminUser)->postJson(route('fees.setup.copy_from_session'), [
            'source_session_id' => $this->session2026->id,
            'target_session_id' => $this->session2027->id,
        ])->assertStatus(200);

        // Raise 2027 Class Five Monthly Fee 800 -> 950 via Bulk Class Matrix
        $this->actingAs($this->adminUser)->postJson(route('fees.setup.bulk_matrix'), [
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2027->id,
            'fee_category_id' => $this->catMonthly->id,
            'fee_month'       => 'Monthly',
            'amounts'         => [
                $clsFive->id => '950.00',
            ],
        ])->assertStatus(200)->assertJsonPath('result.updated_count', 1);

        // Verify 2027 updated, 2026 completely untouched, and 2026 financial report has 0.00 delta
        $setup2027 = FeeSetup::where('session_year_id', $this->session2027->id)->where('class_id', $clsFive->id)->firstOrFail();
        $setup2026->refresh();

        $this->assertSame('950.00', number_format((float) $setup2027->amount, 2, '.', ''));
        $this->assertSame('800.00', number_format((float) $setup2026->amount, 2, '.', ''));
        $this->assertSame(1, FeeInvoice::count(), 'No 2027 invoices should be created automatically.');

        $afterReport = $reportService->generateReport(['session_year_id' => $this->session2026->id]);
        $afterFive = collect($afterReport['rows'])->firstWhere('class_id', $clsFive->id);

        $this->assertEquals($beforeFive, $afterFive);
        $this->assertEquals($beforeReport['total_due'], $afterReport['total_due']);
        $this->assertEquals($beforeReport['total_collected'], $afterReport['total_collected']);
        $this->assertEquals($beforeReport['total_outstanding'], $afterReport['total_outstanding']);
        $this->assertEquals($beforeReport['rows'], $afterReport['rows']);
    }

    /**
     * Test 4: Session creation with auto-inherit (`POST /ajax/sessions`) and 1-click Copy endpoint
     * (`POST /ajax/sessions/{id}/copy-fees`) populate setups atomically, clear pending_fee_setup,
     * and never auto-generate invoices.
     */
    public function test_session_create_with_auto_inherit_and_one_click_copy_fees_endpoint(): void
    {
        $clsPlay = $this->classesByName['Play'];
        $clsNursery = $this->classesByName['Nursery'];

        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '650.00', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsNursery->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '700.00', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);

        // 0. GET /sessions page renders cleanly
        $this->actingAs($this->adminUser)->get('/sessions')
            ->assertStatus(200)
            ->assertSee('Inherit Fee Setups from Previous Session');

        // 1. GET /ajax/sessions includes cloneable_sources with 2026
        $indexResp = $this->actingAs($this->adminUser)->getJson('/ajax/sessions');
        $indexResp->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('cloneable_sources.0.id', $this->session2026->id)
            ->assertJsonPath('cloneable_sources.0.active_setups_count', 2);

        // 2. POST /ajax/sessions creating 2028 with auto-inherit + flat +50
        $createResp = $this->actingAs($this->adminUser)->postJson('/ajax/sessions', [
            'session_name'         => '2028',
            'copy_from_session_id' => $this->session2026->id,
            'adjustment_type'      => 'flat',
            'adjustment_value'     => '50',
        ]);
        $createResp->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('clone_summary.created_count', 2);

        $session2028Id = (int) $createResp->json('id');
        $this->assertSame(2, FeeSetup::where('session_year_id', $session2028Id)->count());
        $play2028 = FeeSetup::where('session_year_id', $session2028Id)->where('class_id', $clsPlay->id)->firstOrFail();
        $this->assertSame('700.00', number_format((float) $play2028->amount, 2, '.', ''));
        $this->assertSame(0, FeeInvoice::count());

        // 3. Existing empty Session 2027 with an active student starts as pending_fee_setup,
        // and 1-click POST /ajax/sessions/{id}/copy-fees clears pending_fee_setup with 0 invoices generated
        $stu2027 = $this->makeStudent($this->session2027, $clsPlay, 'STU-2027-COPY-1', '1');
        $statusBefore = app(FeeGenerationService::class)->getSessionGenerationStatus($this->session2027->id);
        $this->assertSame('pending_fee_setup', $statusBefore['status']);

        $copyResp = $this->actingAs($this->adminUser)->postJson(route('sessions.copy_fees', ['id' => $this->session2027->id]), [
            'source_session_id' => $this->session2026->id,
        ]);
        $copyResp->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('summary.created_count', 2);

        $this->assertNotSame('pending_fee_setup', $copyResp->json('generation_status'));
        $this->assertSame(2, FeeSetup::where('session_year_id', $this->session2027->id)->count());
        $this->assertSame(0, FeeInvoice::where('student_id', $stu2027->id)->count(), '1-click copy must strictly follow review-first (no auto invoices).');
    }

    /**
     * Test 5: Fee Setup session filter, copy preview endpoint, Play -> Ten academic ordering in Bulk Matrix,
     * and atomic Bulk Matrix save that updates/creates unlocked classes while protecting invoiced classes.
     */
    public function test_fee_setup_session_filter_preview_and_bulk_class_matrix_with_invoice_lock(): void
    {
        $clsPlay = $this->classesByName['Play'];
        $clsNursery = $this->classesByName['Nursery'];

        $playSetup2026 = FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '650.00', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsNursery->id, 'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id, 'amount' => '700.00', 'fee_month' => 'Monthly',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);
        FeeSetup::create([
            'branch_id' => $this->branch->id, 'class_id' => $clsPlay->id, 'session_year_id' => $this->session2027->id,
            'fee_category_id' => $this->catTermExam->id, 'amount' => '333.00', 'fee_month' => 'April',
            'status' => 'Active', 'user_id' => $this->adminUser->id,
        ]);

        // Attach 1 invoice to 2026 Play setup to verify lock protection
        $stuPlay2026 = $this->makeStudent($this->session2026, $clsPlay, 'STU-2026-LOCK-1', '1');
        FeeInvoice::create([
            'invoice_no'   => 'INV-202601-LOCK-001',
            'student_id'   => $stuPlay2026->id,
            'fee_setup_id' => $playSetup2026->id,
            'amount'       => 650.00,
            'discount'     => 0.00,
            'net_amount'   => 650.00,
            'paid_amount'  => 0.00,
            'due_amount'   => 650.00,
            'status'       => 'Unpaid',
            'due_date'     => '2026-01-15',
            'user_id'      => $this->adminUser->id,
        ]);

        // 1. Session filter on GET /fees/setup
        $page2026 = $this->actingAs($this->adminUser)->get(route('fees.setup.index', ['session_year_id' => $this->session2026->id]));
        $page2026->assertStatus(200)
            ->assertSee('650.00')
            ->assertDontSee('333.00');

        $page2027 = $this->actingAs($this->adminUser)->get(route('fees.setup.index', ['session_year_id' => $this->session2027->id]));
        $page2027->assertStatus(200)
            ->assertSee('333.00')
            ->assertDontSee('650.00');

        // 2. Copy preview endpoint
        $previewResp = $this->actingAs($this->adminUser)->getJson(route('fees.setup.copy_preview', [
            'source_session_id' => $this->session2026->id,
            'target_session_id' => $this->session2027->id,
        ]));
        $previewResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('preview.will_create', 2)
            ->assertJsonPath('preview.will_skip_existing', 0);

        // 3. Matrix data endpoint returns strict Play -> Ten academic order with invoice lock flag
        $matrixResp = $this->actingAs($this->adminUser)->getJson(route('fees.setup.matrix_data', [
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id,
            'fee_month'       => 'Monthly',
        ]));
        $matrixResp->assertStatus(200)->assertJsonPath('success', true);

        $rows = $matrixResp->json('matrix.rows');
        $expectedOrder = ['Play', 'Nursery', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten'];
        $this->assertSame($expectedOrder, array_column($rows, 'class_name'));
        $this->assertTrue($rows[0]['is_locked']);
        $this->assertSame(1, $rows[0]['invoices_count']);
        $this->assertFalse($rows[1]['is_locked']);

        // 4. Bulk Matrix save attempts to modify locked Play (650 -> 999), update unlocked Nursery (700 -> 750), and create One..Ten
        $amountsPayload = [];
        $amountsPayload[$clsPlay->id] = '999.00';
        $amountsPayload[$clsNursery->id] = '750.00';
        $amt = 800;
        foreach (['One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten'] as $cName) {
            $amountsPayload[$this->classesByName[$cName]->id] = (string) $amt;
            $amt += 100;
        }

        $bulkResp = $this->actingAs($this->adminUser)->postJson(route('fees.setup.bulk_matrix'), [
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->catMonthly->id,
            'fee_month'       => 'Monthly',
            'amounts'         => $amountsPayload,
        ]);
        $bulkResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('result.locked_count', 1)
            ->assertJsonPath('result.updated_count', 1)
            ->assertJsonPath('result.created_count', 10);

        // Verify Play remained locked at 650.00, Nursery updated to 750.00, Ten created at 1700.00, and 0 new invoices generated
        $playSetup2026->refresh();
        $nurserySetup2026 = FeeSetup::where('session_year_id', $this->session2026->id)
            ->where('class_id', $clsNursery->id)
            ->where('fee_category_id', $this->catMonthly->id)
            ->firstOrFail();
        $tenSetup2026 = FeeSetup::where('session_year_id', $this->session2026->id)
            ->where('class_id', $this->classesByName['Ten']->id)
            ->where('fee_category_id', $this->catMonthly->id)
            ->firstOrFail();

        $this->assertSame('650.00', number_format((float) $playSetup2026->amount, 2, '.', ''));
        $this->assertSame('750.00', number_format((float) $nurserySetup2026->amount, 2, '.', ''));
        $this->assertSame('1700.00', number_format((float) $tenSetup2026->amount, 2, '.', ''));
        $this->assertSame(1, FeeInvoice::count());
    }
}
