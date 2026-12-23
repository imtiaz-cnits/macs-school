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
use App\Models\User;
use App\Models\UserPrivilegeOverride;
use App\Services\AdmissionCollectionService;
use App\Services\AdmissionFeeReportService;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use App\Services\AdmissionPaymentReversalService;
use App\Services\FeeGenerationService;
use App\Services\Students\StudentPromotionService;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PromotedSessionFeeAndPartialPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $adminUser;
    protected User $teacherUser;
    protected Branch $branchJalalpur;
    protected Branch $branchEkdanto;
    protected SessionYear $session2026;
    protected SessionYear $session2027;
    protected Classes $clsPlay;
    protected Classes $clsNursery;
    protected Section $secPlay2026;
    protected Section $secNursery2027;

    protected FeeCategory $monthlyCat;
    protected FeeCategory $sessionCat;
    protected FeeCategory $culturalCat;
    protected FeeCategory $admissionCat;

    protected AdmissionFeeStructureService $structureService;
    protected AdmissionInvoiceService $invoiceService;
    protected AdmissionCollectionService $collectionService;
    protected AdmissionPaymentReversalService $reversalService;
    protected FeeGenerationService $feeGenerationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->structureService = app(AdmissionFeeStructureService::class);
        $this->invoiceService = app(AdmissionInvoiceService::class);
        $this->collectionService = app(AdmissionCollectionService::class);
        $this->reversalService = app(AdmissionPaymentReversalService::class);
        $this->feeGenerationService = app(FeeGenerationService::class);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $teacherRole = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher']);

        $this->superAdmin = User::create(['name' => 'Super Admin', 'email' => 'psf_super@macs.test', 'password' => bcrypt('secret')]);
        $this->superAdmin->assignRole($superRole);

        $this->adminUser = User::create(['name' => 'School Admin', 'email' => 'psf_admin@macs.test', 'password' => bcrypt('secret')]);
        $this->adminUser->assignRole($adminRole);

        $this->teacherUser = User::create(['name' => 'Teacher User', 'email' => 'psf_teacher@macs.test', 'password' => bcrypt('secret')]);
        $this->teacherUser->assignRole($teacherRole);

        $this->branchJalalpur = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
        $this->branchEkdanto = Branch::create(['branch_name' => 'Ekdanto Branch', 'user_id' => $this->superAdmin->id]);

        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->superAdmin->id]);

        $this->clsPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $this->clsNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);

        $this->secPlay2026 = Section::create([
            'section_name' => 'A',
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'user_id' => $this->superAdmin->id,
        ]);
        $this->secNursery2027 = Section::create([
            'section_name' => 'A',
            'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id,
            'user_id' => $this->superAdmin->id,
        ]);

        $this->monthlyCat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->sessionCat = FeeCategory::create(['name' => 'Session Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->culturalCat = FeeCategory::create(['name' => 'Cultural Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->admissionCat = FeeCategory::create(['name' => 'Admission Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
    }

    protected function createNewAdmissionStructure(Branch $branch, Classes $class): AdmissionFeeStructure
    {
        return $this->structureService->createStructure([
            'branch_id' => $branch->id,
            'class_id' => $class->id,
            'session_year_id' => null,
            'structure_type' => AdmissionFeeStructure::TYPE_NEW_ADMISSION,
            'structure_name' => "{$class->class_name} Admission Fee",
            'status' => 'Active',
            'total_amount' => '4450.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                [
                    'fee_category_id' => $this->monthlyCat->id,
                    'head_name' => 'Monthly Tuition Fee (January)',
                    'amount' => '670.00',
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order' => 10,
                ],
                [
                    'fee_category_id' => $this->sessionCat->id,
                    'head_name' => 'Session Fee',
                    'amount' => '1400.00',
                    'is_discountable' => false,
                    'is_tuition_head' => false,
                    'sort_order' => 20,
                ],
                [
                    'fee_category_id' => $this->culturalCat->id,
                    'head_name' => 'Cultural & Annual Fee',
                    'amount' => '1180.00',
                    'is_discountable' => false,
                    'is_tuition_head' => false,
                    'sort_order' => 30,
                ],
                [
                    'fee_category_id' => $this->admissionCat->id,
                    'head_name' => 'Admission Fee',
                    'amount' => '1200.00',
                    'is_discountable' => true,
                    'is_tuition_head' => false,
                    'sort_order' => 40,
                ],
            ],
        ], $this->superAdmin->id);
    }

    protected function createStudentRecord(
        string $identity,
        Branch $branch,
        SessionYear $session,
        Classes $class,
        Section $section,
        string $roll = '1'
    ): Student {
        return Student::create([
            'user_id' => $this->superAdmin->id,
            'student_identity' => $identity,
            'student_name' => 'Student ' . $identity,
            'roll_number' => $roll,
            'dob' => '2019-01-15',
            'gender' => 'Male',
            'father_name' => 'Father ' . $identity,
            'father_mobile' => '01711111111',
            'mother_name' => 'Mother ' . $identity,
            'mother_mobile' => '01722222222',
            'guardian_name' => 'Guardian ' . $identity,
            'guardian_mobile' => '01733333333',
            'branch_id' => $branch->id,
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
    }

    public function test_option_1a_clone_to_promoted_excludes_admission_fee_and_allows_simultaneous_active_scopes(): void
    {
        $admStruct = $this->createNewAdmissionStructure($this->branchJalalpur, $this->clsNursery);

        // Unauthorized role rejected
        $this->actingAs($this->teacherUser)
            ->postJson(route('fees.admission.structures.clone_promoted', $admStruct->id))
            ->assertStatus(403);

        // Admin clones via 1-click HTTP endpoint
        $res = $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.clone_promoted', $admStruct->id));

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('structure.structure_type', 'promoted')
            ->assertJsonPath('structure.status', 'Active')
            ->assertJsonPath('structure.total_amount', '3250.00')
            ->assertJsonPath('structure.structure_name', 'Nursery Session Fee')
            ->assertJsonPath('structure.items_count', 3);

        $clonedId = (int) $res->json('structure.id');
        $itemNames = collect($res->json('structure.items'))->pluck('head_name')->all();
        $this->assertNotContains('Admission Fee', $itemNames);
        $this->assertContains('Monthly Tuition Fee (January)', $itemNames);
        $this->assertContains('Session Fee', $itemNames);

        // BOTH new_admission and promoted stay Active simultaneously in the exact same All-Time scope
        $this->assertSame('Active', $admStruct->fresh()->status);
        $this->assertSame('Active', AdmissionFeeStructure::findOrFail($clonedId)->status);

        // Tab filter endpoint isolates types cleanly
        $this->actingAs($this->adminUser)
            ->getJson(route('fees.admission.structures.index', ['structure_type' => 'promoted']))
            ->assertOk()
            ->assertJsonCount(1, 'structures')
            ->assertJsonPath('structures.0.id', $clonedId);

        $this->actingAs($this->adminUser)
            ->getJson(route('fees.admission.structures.index', ['structure_type' => 'new_admission']))
            ->assertOk()
            ->assertJsonCount(1, 'structures')
            ->assertJsonPath('structures.0.id', $admStruct->id);

        // Versioned edit rejects mutating structure_type
        $this->expectException(ValidationException::class);
        $this->structureService->updateStructureWithVersioning($clonedId, [
            'structure_type' => AdmissionFeeStructure::TYPE_NEW_ADMISSION,
            'structure_name' => 'Illegal Type Switch',
            'status' => 'Active',
            'total_amount' => '3250.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                [
                    'fee_category_id' => $this->monthlyCat->id,
                    'head_name' => 'Monthly Tuition Fee (January)',
                    'amount' => '670.00',
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order' => 10,
                ],
                [
                    'fee_category_id' => $this->sessionCat->id,
                    'head_name' => 'Session Fee',
                    'amount' => '2580.00',
                    'is_discountable' => false,
                    'is_tuition_head' => false,
                    'sort_order' => 20,
                ],
            ],
        ], $this->adminUser->id);
    }

    public function test_option_1a_and_4a_promotion_auto_issues_promoted_session_package_and_suppresses_jan_monthly(): void
    {
        $nurseryAdm = $this->createNewAdmissionStructure($this->branchJalalpur, $this->clsNursery);
        $nurseryProm = $this->structureService->cloneToPromoted($nurseryAdm->id, $this->adminUser->id);

        // Setup 2027 Monthly Fee so post-promotion FeeGenerationService would otherwise generate Jan 2027
        FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month' => 'January',
            'amount' => '650.00',
            'status' => 'Active',
            'user_id' => $this->superAdmin->id,
        ]);

        $student = $this->createStudentRecord('STD-PROM-AUTO', $this->branchJalalpur, $this->session2026, $this->clsPlay, $this->secPlay2026, '1');

        $promotionService = app(StudentPromotionService::class);
        $result = $promotionService->executePromotion([
            'from_branch' => $this->branchJalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class' => $this->clsPlay->id,
            'to_branch' => $this->branchJalalpur->id,
            'to_session' => $this->session2027->id,
            'to_class' => $this->clsNursery->id,
            'to_section' => $this->secNursery2027->id,
            'items' => [
                ['student_id' => $student->id, 'new_roll' => '1'],
            ],
            'result_basis' => 'roll',
            'action' => 'promote',
        ], $this->adminUser->id);

        $this->assertSame('success', $result['status']);

        $sessionInv = FeeInvoice::where('student_id', $student->id)
            ->where('session_year_id', $this->session2027->id)
            ->whereNotNull('admission_fee_structure_id')
            ->firstOrFail();

        $this->assertSame($nurseryProm->id, $sessionInv->admission_fee_structure_id);
        $this->assertStringStartsWith('INV-SES-S' . $this->session2027->id . '-202701-', $sessionInv->invoice_no);
        $this->assertEquals('3250.00', bcadd((string) $sessionInv->net_amount, '0.00', 2));
        $this->assertSame('Unpaid', $sessionInv->status);

        // No duplicate standalone Jan 2027 Monthly Fee invoice was issued!
        $standaloneMonthlyCount = FeeInvoice::where('student_id', $student->id)
            ->where('session_year_id', $this->session2027->id)
            ->whereNotNull('fee_setup_id')
            ->where('status', '!=', 'Cancelled')
            ->count();
        $this->assertSame(0, $standaloneMonthlyCount);
    }

    public function test_option_4a_backfill_command_dry_run_commit_reconciliation_and_idempotency(): void
    {
        $nurseryAdm = $this->createNewAdmissionStructure($this->branchJalalpur, $this->clsNursery);
        $this->structureService->cloneToPromoted($nurseryAdm->id, $this->adminUser->id);

        $janSetup = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month' => 'January',
            'amount' => '650.00',
            'status' => 'Active',
            'user_id' => $this->superAdmin->id,
        ]);

        // Student A: Promoted, Unpaid Jan Monthly (650.00, 0 payments) -> cancel Jan + issue full 3250.00
        $stuUnpaid = $this->createStudentRecord('STD-BF-UNP', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '1');
        StudentAcademicHistory::create([
            'student_id' => $stuUnpaid->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id,
            'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'roll_number' => '1',
            'status' => 'Promoted',
        ]);
        $unpaidJan = FeeInvoice::create([
            'invoice_no' => 'INV-202701-9001',
            'student_id' => $stuUnpaid->id,
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2027->id,
            'fee_setup_id' => $janSetup->id,
            'amount' => '650.00',
            'discount' => '0.00',
            'net_amount' => '650.00',
            'paid_amount' => '0.00',
            'due_amount' => '650.00',
            'status' => 'Unpaid',
            'due_date' => '2027-01-10',
            'user_id' => $this->superAdmin->id,
        ]);

        // Student B: Promoted, Paid Jan Monthly (650.00) -> keep Jan Paid + exclude tuition head (2580.00)
        $stuPaid = $this->createStudentRecord('STD-BF-PAID', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '2');
        StudentAcademicHistory::create([
            'student_id' => $stuPaid->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id,
            'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'roll_number' => '2',
            'status' => 'Promoted',
        ]);
        $paidJan = FeeInvoice::create([
            'invoice_no' => 'INV-202701-9002',
            'student_id' => $stuPaid->id,
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2027->id,
            'fee_setup_id' => $janSetup->id,
            'amount' => '650.00',
            'discount' => '0.00',
            'net_amount' => '650.00',
            'paid_amount' => '650.00',
            'due_amount' => '0.00',
            'status' => 'Paid',
            'due_date' => '2027-01-10',
            'user_id' => $this->superAdmin->id,
        ]);
        FeePayment::create([
            'receipt_no' => 'RCP-202701-9002',
            'fee_invoice_id' => $paidJan->id,
            'student_id' => $stuPaid->id,
            'paid_amount' => '650.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-01-05',
            'status' => 'Active',
            'collected_by' => $this->superAdmin->id,
        ]);

        // 1. DRY-RUN writes ZERO rows
        $exitDry = Artisan::call('fees:generate-promoted-session-invoices', ['session' => '2027']);
        $dryOut = Artisan::output();
        $this->assertSame(0, $exitDry);
        $this->assertStringContainsString('[DRY-RUN MODE]', $dryOut);
        $this->assertStringContainsString('5830.00', $dryOut); // 3250.00 + 2580.00
        $this->assertSame(0, FeeInvoice::whereNotNull('admission_fee_structure_id')->count());
        $this->assertSame('Unpaid', $unpaidJan->fresh()->status);

        // 2. COMMIT executes cleanly
        $exitCommit = Artisan::call('fees:generate-promoted-session-invoices', [
            'session' => '2027',
            '--commit' => true,
        ]);
        $this->assertSame(0, $exitCommit);

        // Student A check
        $this->assertSame('Cancelled', $unpaidJan->fresh()->status);
        $this->assertEquals('0.00', bcadd((string) $unpaidJan->fresh()->due_amount, '0.00', 2));
        $this->assertDatabaseHas('fee_adjustment_logs', [
            'fee_invoice_id' => $unpaidJan->id,
            'new_due_amount' => '0.00',
        ]);
        $pkgA = FeeInvoice::with('admissionHeadAllocations')
            ->where('student_id', $stuUnpaid->id)
            ->whereNotNull('admission_fee_structure_id')
            ->firstOrFail();
        $this->assertEquals('3250.00', bcadd((string) $pkgA->net_amount, '0.00', 2));
        $this->assertCount(3, $pkgA->admissionHeadAllocations);
        $this->assertTrue($pkgA->admissionHeadAllocations->contains('is_tuition_head', true));

        // Student B check (Paid Jan untouched, tuition head excluded)
        $this->assertSame('Paid', $paidJan->fresh()->status);
        $this->assertEquals('650.00', bcadd((string) $paidJan->fresh()->paid_amount, '0.00', 2));
        $pkgB = FeeInvoice::with('admissionHeadAllocations')
            ->where('student_id', $stuPaid->id)
            ->whereNotNull('admission_fee_structure_id')
            ->firstOrFail();
        $this->assertEquals('2580.00', bcadd((string) $pkgB->net_amount, '0.00', 2));
        $this->assertCount(2, $pkgB->admissionHeadAllocations);
        $this->assertFalse($pkgB->admissionHeadAllocations->contains('is_tuition_head', true));

        // 3. Idempotent re-run creates ZERO duplicate invoices
        $exitRerun = Artisan::call('fees:generate-promoted-session-invoices', [
            'session' => '2027',
            '--commit' => true,
        ]);
        $rerunOut = Artisan::output();
        $this->assertSame(0, $exitRerun);
        $this->assertStringContainsString('Skipped (already has package)     : 2', $rerunOut);
        $this->assertSame(2, FeeInvoice::whereNotNull('admission_fee_structure_id')->count());
    }

    public function test_option_2a_and_3a_waterfall_partial_payment_reversal_and_discount_plus_partial(): void
    {
        $this->createNewAdmissionStructure($this->branchJalalpur, $this->clsPlay);

        $stu1 = $this->createStudentRecord('STD-WF-01', $this->branchJalalpur, $this->session2027, $this->clsPlay, $this->secPlay2026, '1');
        $inv1 = $this->invoiceService->generateForStudent($stu1, [], $this->adminUser->id)['invoice'];

        // 1. First partial installment 2000.00 across 4450.00 waterfall:
        // sort 10 Tuition 670 -> Settled (670/0)
        // sort 20 Session 1400 -> Partial (1330/70)
        // sort 30 Cultural 1180 -> Unpaid (0/1180)
        // sort 40 Admission 1200 -> Unpaid (0/1200)
        $pay1Res = $this->collectionService->collectSinglePayment($inv1->id, [
            'pay_amount' => '2000.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-01-05',
            'idempotency_key' => 'wf-inst-1',
        ], $this->adminUser->id);

        $inv1->refresh()->load('admissionHeadAllocations');
        $heads1 = $inv1->admissionHeadAllocations->keyBy('head_name_snapshot');
        $this->assertSame('Partial', $inv1->status);
        $this->assertEquals('2000.00', bcadd((string) $inv1->paid_amount, '0.00', 2));
        $this->assertEquals('2450.00', bcadd((string) $inv1->due_amount, '0.00', 2));
        $this->assertEquals('670.00', bcadd((string) $heads1['Monthly Tuition Fee (January)']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $heads1['Monthly Tuition Fee (January)']->due_amount, '0.00', 2));
        $this->assertEquals('1330.00', bcadd((string) $heads1['Session Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('70.00', bcadd((string) $heads1['Session Fee']->due_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $heads1['Cultural & Annual Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $heads1['Admission Fee']->allocated_paid_amount, '0.00', 2));

        // 2. Second installment 2450.00 settles remaining 70 + 1180 + 1200 -> Paid
        $pay2Res = $this->collectionService->collectSinglePayment($inv1->id, [
            'pay_amount' => '2450.00',
            'payment_method' => 'bKash',
            'payment_date' => '2027-01-12',
            'idempotency_key' => 'wf-inst-2',
        ], $this->adminUser->id);

        $inv1->refresh();
        $this->assertSame('Paid', $inv1->status);
        $this->assertEquals('0.00', bcadd((string) $inv1->due_amount, '0.00', 2));

        // 3. Reversing second installment restores Partial (2000 paid, 2450 due) with exact head balances
        $this->reversalService->reversePayment($pay2Res['payment']->id, 'Entered wrong installment', $this->adminUser->id);
        $inv1->refresh()->load('admissionHeadAllocations');
        $headsRev = $inv1->admissionHeadAllocations->keyBy('head_name_snapshot');
        $this->assertSame('Partial', $inv1->status);
        $this->assertEquals('2000.00', bcadd((string) $inv1->paid_amount, '0.00', 2));
        $this->assertEquals('2450.00', bcadd((string) $inv1->due_amount, '0.00', 2));
        $this->assertEquals('670.00', bcadd((string) $headsRev['Monthly Tuition Fee (January)']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('1330.00', bcadd((string) $headsRev['Session Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('70.00', bcadd((string) $headsRev['Session Fee']->due_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $headsRev['Cultural & Annual Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $headsRev['Admission Fee']->allocated_paid_amount, '0.00', 2));

        // 4. Direct discount (300.00 on Admission 1200 -> 900) + partial waterfall (1000.00)
        $stu2 = $this->createStudentRecord('STD-WF-02', $this->branchJalalpur, $this->session2027, $this->clsPlay, $this->secPlay2026, '2');
        $inv2 = $this->invoiceService->generateForStudent($stu2, [], $this->adminUser->id)['invoice'];

        $this->actingAs($this->adminUser)->postJson(route('fees.collection.store'), [
            'invoice_id' => $inv2->id,
            'direct_discount_amount' => '300.00',
            'discount_reason' => 'Approved waiver',
            'pay_amount' => '1000.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-01-08',
            'idempotency_key' => 'wf-disc-partial',
        ])->assertOk()->assertJsonPath('success', true);

        $inv2->refresh()->load('admissionHeadAllocations');
        $heads2 = $inv2->admissionHeadAllocations->keyBy('head_name_snapshot');
        $this->assertSame('Partial', $inv2->status);
        $this->assertEquals('4150.00', bcadd((string) $inv2->net_amount, '0.00', 2));
        $this->assertEquals('1000.00', bcadd((string) $inv2->paid_amount, '0.00', 2));
        $this->assertEquals('3150.00', bcadd((string) $inv2->due_amount, '0.00', 2));
        $this->assertEquals('670.00', bcadd((string) $heads2['Monthly Tuition Fee (January)']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('330.00', bcadd((string) $heads2['Session Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('900.00', bcadd((string) $heads2['Admission Fee']->due_amount, '0.00', 2));

        // 5. Option 3A: Regular monthly invoice rejects multi-head / direct discount collection rules (422)
        $monthlySetup = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2027->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month' => 'February',
            'amount' => '650.00',
            'status' => 'Active',
            'user_id' => $this->superAdmin->id,
        ]);
        $regularInv = FeeInvoice::create([
            'invoice_no' => 'INV-202702-9999',
            'student_id' => $stu1->id,
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2027->id,
            'fee_setup_id' => $monthlySetup->id,
            'amount' => '650.00',
            'discount' => '0.00',
            'net_amount' => '650.00',
            'paid_amount' => '0.00',
            'due_amount' => '650.00',
            'status' => 'Unpaid',
            'due_date' => '2027-02-10',
            'user_id' => $this->superAdmin->id,
        ]);
        $this->actingAs($this->adminUser)->postJson(route('fees.collection.store'), [
            'invoice_id' => $regularInv->id,
            'direct_discount_amount' => '100.00',
            'pay_amount' => '550.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-02-05',
        ])->assertStatus(422);
        $this->actingAs($this->adminUser)->postJson(route('fees.collection.store'), [
            'invoice_id' => $regularInv->id,
            'head_allocations' => [1 => '300.00'],
            'pay_amount' => '300.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-02-05',
        ])->assertStatus(422);

        // 6. Reports stay reconciled
        $report = app(AdmissionFeeReportService::class)->generateReport(['mode' => 'class']);
        $this->assertTrue($report['reconciliation']['is_reconciled']);
        $this->assertTrue($report['class_matrix']['is_reconciled']);
    }

    public function test_receipt_label_dynamic_branch_line_and_collection_waterfall_ui(): void
    {
        // Ekdanto branch promoted package check (no hardcoded Jalalpur address!)
        $ekdAdm = $this->createNewAdmissionStructure($this->branchEkdanto, $this->clsNursery);
        $this->structureService->cloneToPromoted($ekdAdm->id, $this->adminUser->id);

        $stuEkd = $this->createStudentRecord('STD-EKD-01', $this->branchEkdanto, $this->session2027, $this->clsNursery, $this->secNursery2027, '1');
        StudentAcademicHistory::create([
            'student_id' => $stuEkd->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id,
            'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchEkdanto->id,
            'roll_number' => '1',
            'status' => 'Promoted',
        ]);

        $ekdInv = $this->invoiceService->generateForStudent($stuEkd, [], $this->adminUser->id)['invoice'];

        // Collection UI renders dynamic waterfall preview + Partial Installment badge + Session Fee label
        $colRes = $this->actingAs($this->adminUser)->get(route('fees.collection.index', [
            'mode' => 'single',
            'student_identity' => $stuEkd->student_identity,
        ]));
        $colRes->assertOk()
            ->assertSee('Live Waterfall Allocation Preview (sort_order)')
            ->assertSee('Partial Installment')
            ->assertSee('Session &amp; Annual Fee Package', false);

        // Collect partial payment on promoted package
        $this->collectionService->collectSinglePayment($ekdInv->id, [
            'pay_amount' => '1000.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-01-06',
        ], $this->adminUser->id);

        // POS receipt shows Session & Annual Fee Package & Ekdanto Branch WITHOUT Jalalpur address
        $posRes = $this->actingAs($this->adminUser)->get(route('fees.invoice.pos_print', $ekdInv->id));
        $posRes->assertOk()
            ->assertSee('Session &amp; Annual Fee Package — Nursery Session Fee', false)
            ->assertSee('Ekdanto Branch')
            ->assertDontSee('Jalalpur, Pabna Sadar, Pabna');

        // Structure Console renders segmented tabs + Clone to Promoted
        $this->actingAs($this->adminUser)
            ->get(route('fees.admission.structures.index'))
            ->assertOk()
            ->assertSee('Promoted / Session Fee')
            ->assertSee('Clone to Promoted');
    }

    /**
     * Build a realistic Nursery v2 New Admission structure (৳4,450) matching live sort_order sequence.
     */
    private function createNurseryV2AdmissionStructure(): AdmissionFeeStructure
    {
        $othersCat = FeeCategory::firstOrCreate(
            ['name' => 'Others'],
            ['status' => 'Active', 'user_id' => $this->superAdmin->id]
        );

        return $this->structureService->createStructure([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsNursery->id,
            'session_year_id' => null,
            'structure_type' => AdmissionFeeStructure::TYPE_NEW_ADMISSION,
            'structure_name' => 'Nursery Admission Fee',
            'status' => 'Active',
            'total_amount' => '4450.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                ['fee_category_id' => $this->monthlyCat->id, 'head_name' => 'Monthly Tuition Fee (January)', 'amount' => '670.00', 'is_discountable' => false, 'is_tuition_head' => true, 'sort_order' => 10],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'ICT Fee', 'amount' => '60.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 20],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Syllabus Fee', 'amount' => '100.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 30],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Sports Fee', 'amount' => '200.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 40],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Welfare Fee', 'amount' => '100.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 50],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Electricity Fee', 'amount' => '20.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 60],
                ['fee_category_id' => $this->sessionCat->id, 'head_name' => 'Session Fee', 'amount' => '1400.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 70],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Development Fee', 'amount' => '100.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 80],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'ID Card Fee', 'amount' => '100.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 90],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Milad Fee', 'amount' => '100.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 100],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Cultural Fee', 'amount' => '200.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 110],
                ['fee_category_id' => $this->admissionCat->id, 'head_name' => 'Admission Fee', 'amount' => '1200.00', 'is_discountable' => true, 'is_tuition_head' => false, 'sort_order' => 120],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Scout Fee', 'amount' => '100.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 130],
                ['fee_category_id' => $othersCat->id, 'head_name' => 'Science Fee', 'amount' => '100.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 140],
            ],
        ], $this->superAdmin->id);
    }

    public function test_option_1c_clone_checkboxes_default_session_fee_and_lock_tuition(): void
    {
        $source = $this->createNurseryV2AdmissionStructure()->load('items');
        $itemsByName = $source->items->keyBy('head_name');

        // 1. Omitted discountable_item_ids -> defaults strictly to Session Fee only
        $defaultRes = $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.clone_promoted', $source->id), [
                'structure_name' => 'Nursery Session Default',
                'status' => 'Active',
            ]);
        $defaultRes->assertStatus(201);
        $defaultDiscNames = collect($defaultRes->json('structure.items'))
            ->where('is_discountable', true)
            ->pluck('head_name')
            ->values()
            ->all();
        $this->assertSame(['Session Fee'], $defaultDiscNames);

        // 2. Explicit selection incl. forged Monthly Tuition ID -> tuition MUST remain false
        $customRes = $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.clone_promoted', $source->id), [
                'structure_name' => 'Nursery Session Custom',
                'status' => 'Inactive',
                'discountable_item_ids_present' => true,
                'discountable_item_ids' => [
                    $itemsByName['Monthly Tuition Fee (January)']->id, // forged!
                    $itemsByName['Session Fee']->id,
                    $itemsByName['Development Fee']->id,
                    $itemsByName['Cultural Fee']->id,
                ],
            ]);
        $customRes->assertStatus(201);
        $customDiscNames = collect($customRes->json('structure.items'))
            ->where('is_discountable', true)
            ->pluck('head_name')
            ->values()
            ->all();
        $this->assertSame(['Session Fee', 'Development Fee', 'Cultural Fee'], $customDiscNames);
        $tuitionRow = collect($customRes->json('structure.items'))
            ->firstWhere('head_name', 'Monthly Tuition Fee (January)');
        $this->assertFalse((bool) $tuitionRow['is_discountable']);

        // 3. Explicit empty selection (all unchecked) -> all 13 heads non-discountable
        $noneRes = $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.clone_promoted', $source->id), [
                'structure_name' => 'Nursery Session None',
                'status' => 'Inactive',
                'discountable_item_ids_present' => true,
                'discountable_item_ids' => [],
            ]);
        $noneRes->assertStatus(201);
        $noneDiscCount = collect($noneRes->json('structure.items'))->where('is_discountable', true)->count();
        $this->assertSame(0, $noneDiscCount);

        // 4. Option 2A: Source new_admission remains strictly untouched (Admission Fee only)
        $sourceDiscNames = $source->fresh()->items->where('is_discountable', true)->pluck('head_name')->values()->all();
        $this->assertSame(['Admission Fee'], $sourceDiscNames);
    }

    public function test_option_3b_single_head_discount_with_waterfall_on_1st_and_2nd_installments(): void
    {
        $source = $this->createNurseryV2AdmissionStructure();
        $this->structureService->cloneToPromoted($source->id, $this->adminUser->id);

        // Student 1: 1st installment -> 400.00 discount + 1500.00 cash on 3250.00
        $stu1 = $this->createStudentRecord('STD-PROM-D1', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '1');
        StudentAcademicHistory::create([
            'student_id' => $stu1->id, 'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id, 'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id, 'roll_number' => '1', 'status' => 'Promoted',
        ]);
        $inv1 = $this->invoiceService->generateForStudent($stu1, [], $this->adminUser->id)['invoice'];

        $this->actingAs($this->adminUser)->postJson(route('fees.collection.store'), [
            'invoice_id' => $inv1->id,
            'direct_discount_amount' => '400.00',
            'pay_amount' => '1500.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-01-05',
            'idempotency_key' => 'prom-d1-inst1',
        ])->assertOk();

        $inv1->refresh()->load('admissionHeadAllocations');
        $h1 = $inv1->admissionHeadAllocations->keyBy('head_name_snapshot');
        $this->assertSame('Partial', $inv1->status);
        $this->assertEquals('3250.00', bcadd((string) $inv1->amount, '0.00', 2));
        $this->assertEquals('400.00', bcadd((string) $inv1->discount, '0.00', 2));
        $this->assertEquals('2850.00', bcadd((string) $inv1->net_amount, '0.00', 2));
        $this->assertEquals('1500.00', bcadd((string) $inv1->paid_amount, '0.00', 2));
        $this->assertEquals('1350.00', bcadd((string) $inv1->due_amount, '0.00', 2));
        $this->assertEquals('670.00', bcadd((string) $h1['Monthly Tuition Fee (January)']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $h1['Electricity Fee']->due_amount, '0.00', 2));
        $this->assertEquals('400.00', bcadd((string) $h1['Session Fee']->discount, '0.00', 2));
        $this->assertEquals('1000.00', bcadd((string) $h1['Session Fee']->net_amount, '0.00', 2));
        $this->assertEquals('350.00', bcadd((string) $h1['Session Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('650.00', bcadd((string) $h1['Session Fee']->due_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $h1['Development Fee']->allocated_paid_amount, '0.00', 2));

        $log1 = FeeAdjustmentLog::where('fee_invoice_id', $inv1->id)->firstOrFail();
        $this->assertStringContainsString('session fee discount', strtolower((string) $log1->reason));

        // Student 2: Pay 1500.00 cash first, then 300.00 discount on 2nd installment
        $stu2 = $this->createStudentRecord('STD-PROM-D2', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '2');
        StudentAcademicHistory::create([
            'student_id' => $stu2->id, 'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id, 'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id, 'roll_number' => '2', 'status' => 'Promoted',
        ]);
        $inv2 = $this->invoiceService->generateForStudent($stu2, [], $this->adminUser->id)['invoice'];

        $this->collectionService->collectSinglePayment($inv2->id, [
            'pay_amount' => '1500.00', 'payment_method' => 'Cash', 'payment_date' => '2027-01-05', 'idempotency_key' => 'prom-d2-inst1',
        ], $this->adminUser->id);

        // Over-discounting remaining Session Fee due (1050.00) must fail 422
        $this->actingAs($this->adminUser)->postJson(route('fees.collection.store'), [
            'invoice_id' => $inv2->id,
            'direct_discount_amount' => '1100.00',
            'pay_amount' => '0.00',
            'payment_method' => 'Cash',
        ])->assertStatus(422);

        $this->actingAs($this->adminUser)->postJson(route('fees.collection.store'), [
            'invoice_id' => $inv2->id,
            'direct_discount_amount' => '300.00',
            'pay_amount' => '0.00',
            'payment_method' => 'Cash',
            'idempotency_key' => 'prom-d2-inst2',
        ])->assertOk();

        $inv2->refresh()->load('admissionHeadAllocations');
        $h2 = $inv2->admissionHeadAllocations->keyBy('head_name_snapshot');
        $this->assertSame('Partial', $inv2->status);
        $this->assertEquals('300.00', bcadd((string) $h2['Session Fee']->discount, '0.00', 2));
        $this->assertEquals('1100.00', bcadd((string) $h2['Session Fee']->net_amount, '0.00', 2));
        $this->assertEquals('350.00', bcadd((string) $h2['Session Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('750.00', bcadd((string) $h2['Session Fee']->due_amount, '0.00', 2));
    }

    public function test_option_3b_multi_head_priority_first_discount_reversal_and_reports(): void
    {
        $source = $this->createNurseryV2AdmissionStructure()->load('items');
        $itemsByName = $source->items->keyBy('head_name');

        // Enable Session Fee (1400), Development Fee (100), Cultural Fee (200) -> max eligible 1700.00
        $this->structureService->cloneToPromoted($source->id, $this->adminUser->id, [], [
            $itemsByName['Session Fee']->id,
            $itemsByName['Development Fee']->id,
            $itemsByName['Cultural Fee']->id,
        ]);

        $stu = $this->createStudentRecord('STD-PROM-PRIO', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '3');
        StudentAcademicHistory::create([
            'student_id' => $stu->id, 'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id, 'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id, 'roll_number' => '3', 'status' => 'Promoted',
        ]);
        $inv = $this->invoiceService->generateForStudent($stu, [], $this->adminUser->id)['invoice'];

        // Apply 1600.00 discount + 1000.00 cash:
        // Discount priority-first: Session Fee = 1400 (due 0), Development = 100 (due 0), Cultural = 100 (due 100)
        // Cash waterfall (1000): Tuition 670, ICT 60, Syllabus 100, Sports 170 (due 30)
        $payRes = $this->collectionService->collectSinglePayment($inv->id, [
            'direct_discount_amount' => '1600.00',
            'pay_amount' => '1000.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-01-08',
            'idempotency_key' => 'prom-prio-1',
        ], $this->adminUser->id);

        $inv->refresh()->load('admissionHeadAllocations');
        $h = $inv->admissionHeadAllocations->keyBy('head_name_snapshot');

        $this->assertSame('Partial', $inv->status);
        $this->assertEquals('3250.00', bcadd((string) $inv->amount, '0.00', 2));
        $this->assertEquals('1600.00', bcadd((string) $inv->discount, '0.00', 2));
        $this->assertEquals('1650.00', bcadd((string) $inv->net_amount, '0.00', 2));
        $this->assertEquals('1000.00', bcadd((string) $inv->paid_amount, '0.00', 2));
        $this->assertEquals('650.00', bcadd((string) $inv->due_amount, '0.00', 2));

        // Priority-first discount checks
        $this->assertEquals('1400.00', bcadd((string) $h['Session Fee']->discount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $h['Session Fee']->due_amount, '0.00', 2));
        $this->assertEquals('100.00', bcadd((string) $h['Development Fee']->discount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $h['Development Fee']->due_amount, '0.00', 2));
        $this->assertEquals('100.00', bcadd((string) $h['Cultural Fee']->discount, '0.00', 2));
        $this->assertEquals('100.00', bcadd((string) $h['Cultural Fee']->due_amount, '0.00', 2));

        // Cash waterfall checks
        $this->assertEquals('670.00', bcadd((string) $h['Monthly Tuition Fee (January)']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('60.00', bcadd((string) $h['ICT Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('100.00', bcadd((string) $h['Syllabus Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('170.00', bcadd((string) $h['Sports Fee']->allocated_paid_amount, '0.00', 2));
        $this->assertEquals('30.00', bcadd((string) $h['Sports Fee']->due_amount, '0.00', 2));

        // Reversal preserves discount & net_amount, restores due_amount = net - remainingActivePaid (1650.00)
        $this->reversalService->reversePayment($payRes['payment']->id, 'Wrong cash entry', $this->adminUser->id);
        $inv->refresh();
        $this->assertSame('Unpaid', $inv->status);
        $this->assertEquals('1600.00', bcadd((string) $inv->discount, '0.00', 2));
        $this->assertEquals('1650.00', bcadd((string) $inv->net_amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $inv->paid_amount, '0.00', 2));
        $this->assertEquals('1650.00', bcadd((string) $inv->due_amount, '0.00', 2));

        // Reports reconcile 100%
        $admReport = app(AdmissionFeeReportService::class)->generateReport(['mode' => 'class']);
        $this->assertTrue($admReport['reconciliation']['is_reconciled']);
        $this->assertTrue($admReport['class_matrix']['is_reconciled']);

        $cwReport = app(\App\Services\ClassWiseFinancialReportService::class)->generateReport([
            'session_year_id' => $this->session2027->id,
            'branch_id' => $this->branchJalalpur->id,
        ]);
        $this->assertIsArray($cwReport);
    }

    public function test_option_4a_sync_promoted_discountable_heads_dry_run_commit_and_idempotency(): void
    {
        $source = $this->createNurseryV2AdmissionStructure();
        // Simulate legacy clone created before Option 1C (all 13 heads is_discountable = 0)
        $promoted = $this->structureService->cloneToPromoted($source->id, $this->adminUser->id, [], []);

        // Create 1 unpaid INV-SES-* invoice and 1 settled INV-SES-* invoice
        $stuUnpaid = $this->createStudentRecord('STD-SYNC-UNP', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '10');
        StudentAcademicHistory::create([
            'student_id' => $stuUnpaid->id, 'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id, 'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id, 'roll_number' => '10', 'status' => 'Promoted',
        ]);
        $invUnpaid = $this->invoiceService->generateForStudent($stuUnpaid, [], $this->adminUser->id)['invoice'];

        $stuPaid = $this->createStudentRecord('STD-SYNC-PAID', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '11');
        StudentAcademicHistory::create([
            'student_id' => $stuPaid->id, 'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id, 'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id, 'roll_number' => '11', 'status' => 'Promoted',
        ]);
        $invPaid = $this->invoiceService->generateForStudent($stuPaid, [], $this->adminUser->id)['invoice'];
        $this->collectionService->collectSinglePayment($invPaid->id, [
            'pay_amount' => '3250.00', 'payment_method' => 'Cash', 'payment_date' => '2027-01-05', 'idempotency_key' => 'sync-paid-full',
        ], $this->adminUser->id);

        // 1. DRY-RUN modifies 0 rows
        $exitDry = Artisan::call('fees:sync-promoted-discountable-heads');
        $this->assertSame(0, $exitDry);
        $this->assertStringContainsString('[DRY-RUN MODE]', Artisan::output());
        $this->assertSame(0, $promoted->fresh()->items->where('is_discountable', true)->count());
        $this->assertSame(0, $invUnpaid->fresh()->admissionHeadAllocations->where('is_discountable', true)->count());

        // 2. COMMIT updates strictly is_discountable=1 on Session Fee (structure item + unpaid INV-SES-* only)
        $exitCommit = Artisan::call('fees:sync-promoted-discountable-heads', ['--commit' => true]);
        $this->assertSame(0, $exitCommit);

        $this->assertSame(['Session Fee'], $promoted->fresh()->items->where('is_discountable', true)->pluck('head_name')->values()->all());
        $this->assertSame(['Session Fee'], $invUnpaid->fresh()->admissionHeadAllocations->where('is_discountable', true)->pluck('head_name_snapshot')->values()->all());
        // Settled due=0 invoice head must stay untouched
        $this->assertSame(0, $invPaid->fresh()->admissionHeadAllocations->where('is_discountable', true)->count());
        // Monetary totals untouched
        $this->assertEquals('3250.00', bcadd((string) $invUnpaid->fresh()->amount, '0.00', 2));
        $this->assertEquals('0.00', bcadd((string) $invUnpaid->fresh()->discount, '0.00', 2));
        $this->assertEquals('3250.00', bcadd((string) $invUnpaid->fresh()->due_amount, '0.00', 2));

        // 3. Re-run is 100% idempotent
        $exitRerun = Artisan::call('fees:sync-promoted-discountable-heads', ['--commit' => true]);
        $this->assertSame(0, $exitRerun);
        $this->assertStringContainsString('0 rows require updating', Artisan::output());
    }

    public function test_option_5a_ui_guardrails_clone_checklist_and_dynamic_discount_copy(): void
    {
        $source = $this->createNurseryV2AdmissionStructure();
        $this->structureService->cloneToPromoted($source->id, $this->adminUser->id);

        $stu = $this->createStudentRecord('STD-UI-5A', $this->branchJalalpur, $this->session2027, $this->clsNursery, $this->secNursery2027, '12');
        StudentAcademicHistory::create([
            'student_id' => $stu->id, 'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id, 'section_id' => $this->secPlay2026->id,
            'branch_id' => $this->branchJalalpur->id, 'roll_number' => '12', 'status' => 'Promoted',
        ]);
        $this->invoiceService->generateForStudent($stu, [], $this->adminUser->id);

        $structHtml = $this->actingAs($this->adminUser)
            ->get(route('fees.admission.structures.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('discountable_item_ids_present', $structHtml);
        $this->assertStringContainsString('Discountable Heads on Promoted Package', $structHtml);
        $this->assertStringContainsString('Tuition locked', $structHtml);
        $this->assertStringNotContainsString('<select', strtolower($structHtml));
        $this->assertStringNotContainsString('x-html', strtolower($structHtml));

        $colHtml = $this->actingAs($this->adminUser)
            ->get(route('fees.collection.index', [
                'mode' => 'single',
                'student_identity' => $stu->student_identity,
            ]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Principal approved session fee discount', $colHtml);
        $this->assertStringContainsString('eligibleDiscountableHeads', $colHtml);
        $this->assertStringContainsString('Priority: Admission/Session Fee first', $colHtml);
        $this->assertStringNotContainsString('<select', strtolower($colHtml));
        $this->assertStringNotContainsString('x-html', strtolower($colHtml));
    }

    /**
     * Helper to seed Active, Inactive, and Archived structures for BOTH new_admission and promoted types.
     *
     * @return array<string, int>
     */
    protected function seedMixedLifecycleStructures(): array
    {
        $newArch = $this->createNewAdmissionStructure($this->branchJalalpur, $this->clsPlay);
        $this->structureService->deactivateStructure($newArch->id, $this->adminUser->id, true);

        $newActive = $this->structureService->createStructure([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsPlay->id,
            'session_year_id' => null,
            'structure_type' => AdmissionFeeStructure::TYPE_NEW_ADMISSION,
            'structure_name' => 'Play Admission Fee Active',
            'status' => 'Active',
            'replace_active' => true,
            'total_amount' => '4450.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                ['fee_category_id' => $this->monthlyCat->id, 'head_name' => 'Monthly Tuition Fee (January)', 'amount' => '670.00', 'is_discountable' => false, 'is_tuition_head' => true, 'sort_order' => 10],
                ['fee_category_id' => $this->sessionCat->id, 'head_name' => 'Session Fee', 'amount' => '2580.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 20],
                ['fee_category_id' => $this->admissionCat->id, 'head_name' => 'Admission Fee', 'amount' => '1200.00', 'is_discountable' => true, 'is_tuition_head' => false, 'sort_order' => 30],
            ],
        ], $this->superAdmin->id);

        $newInactive = $this->structureService->createStructure([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsNursery->id,
            'session_year_id' => null,
            'structure_type' => AdmissionFeeStructure::TYPE_NEW_ADMISSION,
            'structure_name' => 'Nursery Admission Draft',
            'status' => 'Inactive',
            'replace_active' => false,
            'total_amount' => '4450.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                ['fee_category_id' => $this->monthlyCat->id, 'head_name' => 'Monthly Tuition Fee (January)', 'amount' => '670.00', 'is_discountable' => false, 'is_tuition_head' => true, 'sort_order' => 10],
                ['fee_category_id' => $this->sessionCat->id, 'head_name' => 'Session Fee', 'amount' => '2580.00', 'is_discountable' => false, 'is_tuition_head' => false, 'sort_order' => 20],
                ['fee_category_id' => $this->admissionCat->id, 'head_name' => 'Admission Fee', 'amount' => '1200.00', 'is_discountable' => true, 'is_tuition_head' => false, 'sort_order' => 30],
            ],
        ], $this->superAdmin->id);

        $promArch = $this->structureService->cloneToPromoted($newActive->id, $this->adminUser->id, [
            'structure_name' => 'Play Session Fee v1 Archived',
            'status' => 'Active',
        ]);
        $this->structureService->deactivateStructure($promArch->id, $this->adminUser->id, true);

        $promActive = $this->structureService->cloneToPromoted($newActive->id, $this->adminUser->id, [
            'structure_name' => 'Play Session Fee v2 Active',
            'status' => 'Active',
            'replace_active' => true,
        ]);

        $promInactive = $this->structureService->cloneToPromoted($newActive->id, $this->adminUser->id, [
            'structure_name' => 'Play Session Fee Draft',
            'status' => 'Inactive',
            'replace_active' => false,
        ]);

        return [
            'new_archived' => $newArch->id,
            'new_active' => $newActive->id,
            'new_inactive' => $newInactive->id,
            'prom_archived' => $promArch->id,
            'prom_active' => $promActive->id,
            'prom_inactive' => $promInactive->id,
        ];
    }

    public function test_archived_tab_default_isolation_and_both_types_in_archived_tab(): void
    {
        $ids = $this->seedMixedLifecycleStructures();

        // Default (no params) excludes Archived and omits tab count payloads (Options 1A, 4B)
        $defaultRes = $this->actingAs($this->adminUser)
            ->getJson(route('fees.admission.structures.index'))
            ->assertOk()
            ->assertJsonMissingPath('counts')
            ->assertJsonMissingPath('tabCounts');
        $defaultIds = collect($defaultRes->json('structures'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing(
            [$ids['new_active'], $ids['new_inactive'], $ids['prom_active'], $ids['prom_inactive']],
            $defaultIds
        );
        $this->assertNotContains($ids['new_archived'], $defaultIds);
        $this->assertNotContains($ids['prom_archived'], $defaultIds);

        // tab=all matches default
        $allIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'all']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing(
            [$ids['new_active'], $ids['new_inactive'], $ids['prom_active'], $ids['prom_inactive']],
            $allIds
        );

        // tab=new_admission shows only non-archived new_admission rows
        $newIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'new_admission']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['new_active'], $ids['new_inactive']], $newIds);

        // tab=promoted shows only non-archived promoted rows
        $promIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'promoted']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['prom_active'], $ids['prom_inactive']], $promIds);

        // tab=archived shows ALL archived rows across both types and zero Active/Inactive rows
        $archIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'archived']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['new_archived'], $ids['prom_archived']], $archIds);
    }

    public function test_archived_tab_status_sync_and_backward_compatibility(): void
    {
        $ids = $this->seedMixedLifecycleStructures();

        $activeIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'all', 'status' => 'Active']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['new_active'], $ids['prom_active']], $activeIds);

        $inactiveIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'all', 'status' => 'Inactive']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['new_inactive'], $ids['prom_inactive']], $inactiveIds);

        // Conflicting status=Active on tab=archived still returns strictly Archived rows
        $archLockedIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'archived', 'status' => 'Active']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['new_archived'], $ids['prom_archived']], $archLockedIds);

        // Legacy ?status=Archived without tab param still works cleanly
        $legacyArchIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['status' => 'Archived']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['new_archived'], $ids['prom_archived']], $legacyArchIds);

        // Stale status=Archived combined with explicit tab=new_admission clears Archived safely
        $nonArchNewIds = collect(
            $this->actingAs($this->adminUser)
                ->getJson(route('fees.admission.structures.index', ['tab' => 'new_admission', 'status' => 'Archived']))
                ->assertOk()
                ->json('structures')
        )->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ids['new_active'], $ids['new_inactive']], $nonArchNewIds);
    }

    public function test_clone_to_promoted_blocks_archived_source_with_422_and_preserves_inactive_draft_clone(): void
    {
        $ids = $this->seedMixedLifecycleStructures();
        $beforeCount = AdmissionFeeStructure::count();

        // Option 3A: Archived source rejected with HTTP 422 JSON and errors.status
        $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.clone_promoted', $ids['new_archived']))
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['status']);

        $this->assertSame($beforeCount, AdmissionFeeStructure::count());

        // Inactive draft cloning remains untouched (201)
        $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.clone_promoted', $ids['new_inactive']), [
                'structure_name' => 'Nursery Session Fee From Draft',
                'status' => 'Inactive',
                'replace_active' => false,
            ])
            ->assertStatus(201)
            ->assertJsonPath('structure.structure_type', 'promoted')
            ->assertJsonPath('structure.status', 'Inactive');

        $this->assertSame($beforeCount + 1, AdmissionFeeStructure::count());
    }

    public function test_archived_tab_ui_plain_labels_guards_and_static_hygiene(): void
    {
        $this->seedMixedLifecycleStructures();

        $html = $this->actingAs($this->adminUser)
            ->get(route('fees.admission.structures.index'))
            ->assertOk()
            ->getContent();

        $blade = (string) file_get_contents(resource_path('views/pages/fees/admission_structures_index.blade.php'));

        // 4 plain-label tabs (Option 4B) and no count badge keys
        foreach (['All Packages', 'New Admission', 'Promoted / Session Fee', 'Archived'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertStringNotContainsString('tabCounts', $blade);
        $this->assertStringNotContainsString('res.data.counts', $blade);

        // Option 2A + 3A copy and guards
        $this->assertStringContainsString('Active &amp; Inactive (Default)', $html);
        $this->assertStringContainsString('Archived Fee Packages', $html);
        $this->assertStringContainsString("st.structure_type !== 'promoted' && st.status !== 'Archived'", $blade);
        $this->assertStringContainsString("st.status === 'Archived' || st.structure_type === 'promoted'", $blade);

        // Static hygiene checks matching AdmissionFeeUiAndRbacTest
        $this->assertStringNotContainsString('<style', strtolower($blade));
        $this->assertDoesNotMatchRegularExpression('/[\x{0980}-\x{09FF}]/u', str_replace('৳', '', $blade));
        $this->assertDoesNotMatchRegularExpression('/\b(?:window\.)?(?:alert|confirm)\s*\(/', $blade);
        $this->assertStringNotContainsString('<select', strtolower($blade));
        $this->assertStringNotContainsString('x-html', strtolower($blade));
    }

    /**
     * Seed promoted cohort covering full issue, unpaid Jan monthly, paid Jan monthly,
     * existing INV-SES-* package, inactive student, plus a second class in Ekdanto.
     *
     * @return array<string, mixed>
     */
    protected function seedPromotedUiInvoiceFixture(): array
    {
        $nurseryAdm = $this->createNewAdmissionStructure($this->branchJalalpur, $this->clsNursery);
        $nurseryProm = $this->structureService->cloneToPromoted($nurseryAdm->id, $this->adminUser->id, [
            'structure_name' => 'Nursery Session Fee All-Time',
            'status' => 'Active',
        ]);

        $playEkdAdm = $this->createNewAdmissionStructure($this->branchEkdanto, $this->clsPlay);
        $playEkdProm = $this->structureService->cloneToPromoted($playEkdAdm->id, $this->adminUser->id, [
            'structure_name' => 'Play Ekdanto Session Fee',
            'status' => 'Active',
        ]);

        $janSetup = FeeSetup::create([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month' => 'January',
            'amount' => '670.00',
            'due_date' => '2027-01-10',
            'status' => 'Active',
            'user_id' => $this->superAdmin->id,
        ]);

        $makePromoted = function (string $idCode, Branch $branch, Classes $cls, Section $sec, string $roll, string $status = 'Active'): Student {
            $stu = $this->createStudentRecord($idCode, $branch, $this->session2027, $cls, $sec, $roll);
            if ($status !== 'Active') {
                $stu->status = $status;
                $stu->save();
            }
            StudentAcademicHistory::create([
                'student_id' => $stu->id,
                'session_year_id' => $this->session2026->id,
                'class_id' => $this->clsPlay->id,
                'section_id' => $this->secPlay2026->id,
                'branch_id' => $branch->id,
                'roll_number' => $roll,
                'status' => 'Promoted',
            ]);

            return $stu;
        };

        $stuFull = $makePromoted('STD-UIG-FULL', $this->branchJalalpur, $this->clsNursery, $this->secNursery2027, '1');
        $stuUnpaid = $makePromoted('STD-UIG-UNP', $this->branchJalalpur, $this->clsNursery, $this->secNursery2027, '2');
        $stuPaid = $makePromoted('STD-UIG-PAID', $this->branchJalalpur, $this->clsNursery, $this->secNursery2027, '3');
        $stuExisting = $makePromoted('STD-UIG-EXS', $this->branchJalalpur, $this->clsNursery, $this->secNursery2027, '4');
        $stuInactive = $makePromoted('STD-UIG-INA', $this->branchJalalpur, $this->clsNursery, $this->secNursery2027, '5', 'Inactive');

        $secPlayEkd2027 = Section::create([
            'section_name' => 'A',
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2027->id,
            'user_id' => $this->superAdmin->id,
        ]);
        $stuEkd = $makePromoted('STD-UIG-EKD', $this->branchEkdanto, $this->clsPlay, $secPlayEkd2027, '1');

        $unpaidJan = FeeInvoice::create([
            'invoice_no' => 'INV-202701-9001',
            'student_id' => $stuUnpaid->id,
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2027->id,
            'branch_name_snapshot' => $this->branchJalalpur->branch_name,
            'fee_setup_id' => $janSetup->id,
            'amount' => '670.00',
            'discount' => '0.00',
            'net_amount' => '670.00',
            'paid_amount' => '0.00',
            'due_amount' => '670.00',
            'status' => 'Unpaid',
            'due_date' => '2027-01-10',
            'user_id' => $this->superAdmin->id,
        ]);

        $paidJan = FeeInvoice::create([
            'invoice_no' => 'INV-202701-9002',
            'student_id' => $stuPaid->id,
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2027->id,
            'branch_name_snapshot' => $this->branchJalalpur->branch_name,
            'fee_setup_id' => $janSetup->id,
            'amount' => '670.00',
            'discount' => '0.00',
            'net_amount' => '670.00',
            'paid_amount' => '670.00',
            'due_amount' => '0.00',
            'status' => 'Paid',
            'due_date' => '2027-01-10',
            'user_id' => $this->superAdmin->id,
        ]);
        FeePayment::create([
            'receipt_no' => 'RCPT-UIG-9002',
            'fee_invoice_id' => $paidJan->id,
            'student_id' => $stuPaid->id,
            'paid_amount' => '670.00',
            'payment_method' => 'Cash',
            'payment_date' => '2027-01-03',
            'status' => 'Active',
            'collected_by' => $this->superAdmin->id,
        ]);

        $this->invoiceService->generateForStudent($stuExisting, [
            'structure_type' => AdmissionFeeStructure::TYPE_PROMOTED,
        ], $this->adminUser->id);

        return compact(
            'nurseryAdm',
            'nurseryProm',
            'playEkdAdm',
            'playEkdProm',
            'stuFull',
            'stuUnpaid',
            'stuPaid',
            'stuExisting',
            'stuInactive',
            'stuEkd',
            'unpaidJan',
            'paidJan'
        );
    }

    public function test_promoted_invoice_ui_preview_parity_zero_writes_single_and_all_modes(): void
    {
        $fx = $this->seedPromotedUiInvoiceFixture();
        $invCountBefore = FeeInvoice::count();

        // Single-structure preview (Option 1B): All-Time structure defaults cleanly to latest session (2027)
        $single = $this->actingAs($this->adminUser)
            ->getJson(route('fees.admission.structures.promoted_invoices.preview', $fx['nurseryProm']->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('mode', 'single')
            ->assertJsonPath('session.session_name', '2027')
            ->assertJsonPath('has_override_mismatch', false)
            ->assertJsonPath('totals.eligible', 4)
            ->assertJsonPath('totals.skipped_existing_package', 1)
            ->assertJsonPath('totals.will_issue_full', 2)
            ->assertJsonPath('totals.will_cancel_unpaid_monthly', 1)
            ->assertJsonPath('totals.cancelled_monthly_total', '670.00')
            ->assertJsonPath('totals.will_exclude_paid_tuition', 1)
            ->assertJsonPath('totals.pending_count', 3)
            ->assertJsonPath('totals.expected_gross_total', '9080.00'); // 3250 + 3250 + (3250 - 670)

        $this->assertSame($invCountBefore, FeeInvoice::count());
        $this->assertSame('Unpaid', $fx['unpaidJan']->fresh()->status);

        // All-pending preview (Option 2B): covers both Jalalpur Nursery + Ekdanto Play
        $this->actingAs($this->superAdmin)
            ->getJson(route('fees.admission.structures.promoted_invoices.preview_all', ['session_year_id' => $this->session2027->id]))
            ->assertOk()
            ->assertJsonPath('mode', 'all')
            ->assertJsonPath('totals.eligible', 5)
            ->assertJsonPath('totals.pending_count', 4)
            ->assertJsonPath('totals.expected_gross_total', '12330.00') // 9080 + 3250
            ->assertJsonCount(2, 'rows');

        // Filtered all-pending preview isolates Ekdanto branch cleanly
        $this->actingAs($this->superAdmin)
            ->getJson(route('fees.admission.structures.promoted_invoices.preview_all', [
                'session_year_id' => $this->session2027->id,
                'branch_id' => $this->branchEkdanto->id,
            ]))
            ->assertOk()
            ->assertJsonPath('totals.eligible', 1)
            ->assertJsonPath('totals.pending_count', 1)
            ->assertJsonPath('totals.expected_gross_total', '3250.00');

        $this->assertSame($invCountBefore, FeeInvoice::count());
        $this->assertNotEmpty($single->json('effective_structure.id'));
    }

    public function test_promoted_invoice_ui_generate_reconciles_idempotent_and_blocks_override_mismatch(): void
    {
        $fx = $this->seedPromotedUiInvoiceFixture();

        // Single-structure generate creates 3 invoices, auto-cancels unpaid Jan, skips paid Jan tuition head
        $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.promoted_invoices.generate', $fx['nurseryProm']->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('committed', 3)
            ->assertJsonPath('failed', 0);

        $this->assertSame('Cancelled', $fx['unpaidJan']->fresh()->status);
        $this->assertSame('Paid', $fx['paidJan']->fresh()->status);

        $paidStuPkg = FeeInvoice::where('student_id', $fx['stuPaid']->id)
            ->whereNotNull('admission_fee_structure_id')
            ->firstOrFail();
        $this->assertEquals('2580.00', bcadd((string) $paidStuPkg->amount, '0.00', 2));

        $this->assertSame(0, FeeInvoice::where('student_id', $fx['stuInactive']->id)->count());

        // Re-running is strictly idempotent (0 new invoices)
        $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.promoted_invoices.generate', $fx['nurseryProm']->id))
            ->assertOk()
            ->assertJsonPath('committed', 0)
            ->assertJsonPath('totals.pending_count', 0);

        // Non-promoted New Admission structure rejected (422)
        $this->actingAs($this->adminUser)
            ->postJson(route('fees.admission.structures.promoted_invoices.generate', $fx['nurseryAdm']->id))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['structure_type']);

        // Creating a Session 2027 override causes override mismatch warning & 422 guard on All-Time row
        $override = $this->structureService->createStructure([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id,
            'structure_type' => AdmissionFeeStructure::TYPE_PROMOTED,
            'structure_name' => 'Nursery Session Fee 2027 Override',
            'status' => 'Active',
            'total_amount' => '3350.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                ['fee_category_id' => $this->monthlyCat->id, 'head_name' => 'Monthly Tuition Fee (January)', 'amount' => '670.00', 'is_discountable' => false, 'is_tuition_head' => true, 'sort_order' => 10],
                ['fee_category_id' => $this->sessionCat->id, 'head_name' => 'Session Fee', 'amount' => '2680.00', 'is_discountable' => true, 'is_tuition_head' => false, 'sort_order' => 20],
            ],
        ], $this->superAdmin->id);

        $this->actingAs($this->superAdmin)
            ->getJson(route('fees.admission.structures.promoted_invoices.preview', [
                'id' => $fx['nurseryProm']->id,
                'session_year_id' => $this->session2027->id,
            ]))
            ->assertOk()
            ->assertJsonPath('has_override_mismatch', true)
            ->assertJsonPath('effective_structure.id', $override->id);

        $this->actingAs($this->superAdmin)
            ->postJson(route('fees.admission.structures.promoted_invoices.generate', $fx['nurseryProm']->id), [
                'session_year_id' => $this->session2027->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['structure_id']);

        // All-pending (2B) generates the remaining Ekdanto Play promoted invoice
        $this->actingAs($this->superAdmin)
            ->postJson(route('fees.admission.structures.promoted_invoices.generate_all'), [
                'session_year_id' => $this->session2027->id,
            ])
            ->assertOk()
            ->assertJsonPath('committed', 1)
            ->assertJsonPath('failed', 0);
    }

    public function test_promoted_invoice_ui_rbac_strictly_super_admin_and_admin_only(): void
    {
        $fx = $this->seedPromotedUiInvoiceFixture();
        $managePriv = Privilege::firstOrCreate(
            ['slug' => 'fees.admission_structures.manage'],
            ['name' => 'Manage Admission Fee Structures']
        );
        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $adminRole->privileges()->syncWithoutDetaching([$managePriv->id]);
        app(\App\Services\AccessControlService::class)->forgetUserCache($this->adminUser->id);

        $acctRole = Role::firstOrCreate(['slug' => 'account-manager'], ['name' => 'Account Manager']);
        $accountant = User::create([
            'name' => 'Account Manager',
            'email' => 'psf_acct@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $accountant->assignRole($acctRole);
        UserPrivilegeOverride::create([
            'user_id' => $accountant->id,
            'privilege_id' => $managePriv->id,
            'effect' => UserPrivilegeOverride::EFFECT_ALLOW,
            'granted_by' => $this->superAdmin->id,
        ]);

        // Even with fees.admission_structures.manage override, non-admin roles get 403 on all 4 endpoints
        foreach ([$accountant->fresh(), $this->teacherUser] as $blocked) {
            $this->actingAs($blocked)
                ->getJson(route('fees.admission.structures.promoted_invoices.preview_all'))
                ->assertStatus(403);
            $this->actingAs($blocked)
                ->postJson(route('fees.admission.structures.promoted_invoices.generate_all'))
                ->assertStatus(403);
            $this->actingAs($blocked)
                ->getJson(route('fees.admission.structures.promoted_invoices.preview', $fx['nurseryProm']->id))
                ->assertStatus(403);
            $this->actingAs($blocked)
                ->postJson(route('fees.admission.structures.promoted_invoices.generate', $fx['nurseryProm']->id))
                ->assertStatus(403);
        }

        // Accountant can open page via manage override, but promoted invoice UI triggers stay hidden
        $acctHtml = $this->actingAs($accountant->fresh())
            ->get(route('fees.admission.structures.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringNotContainsString('Generate All Pending', $acctHtml);
        $this->assertStringNotContainsString('Open invoice preview right after Clone', $acctHtml);
        $this->assertStringNotContainsString('Confirm &amp; Generate Invoices', $acctHtml);

        // Super Admin and Admin see all triggers
        foreach ([$this->superAdmin, $this->adminUser] as $allowed) {
            $adminHtml = $this->actingAs($allowed)
                ->get(route('fees.admission.structures.index'))
                ->assertOk()
                ->getContent();
            $this->assertStringContainsString('Generate All Pending', $adminHtml);
            $this->assertStringContainsString('Generate Invoices', $adminHtml);
            $this->assertStringContainsString('Open invoice preview right after Clone', $adminHtml);
            $this->assertStringContainsString('Confirm &amp; Generate Invoices', $adminHtml);
        }
    }

    public function test_promoted_invoice_ui_modal_markup_and_static_hygiene(): void
    {
        $this->seedPromotedUiInvoiceFixture();

        $blade = (string) file_get_contents(resource_path('views/pages/fees/admission_structures_index.blade.php'));
        $this->assertStringContainsString('promoGenModalOpen', $blade);
        $this->assertStringContainsString('<template x-teleport="body">', $blade);
        $this->assertStringContainsString('Generate All Pending', $blade);
        $this->assertStringContainsString('Open invoice preview right after Clone', $blade);
        $this->assertStringContainsString('isPromoGenCompleted()', $blade);
        $this->assertStringContainsString('<span>Generated</span>', $blade);
        $this->assertStringContainsString('Preview snapshot before run', $blade);
        $this->assertStringNotContainsString("await showSuccess(res.data.message || 'Promoted / Session Fee invoices generated.')", $blade);
        $this->assertStringNotContainsString('<style', strtolower($blade));
        $this->assertDoesNotMatchRegularExpression('/[\x{0980}-\x{09FF}]/u', str_replace('৳', '', $blade));
        $this->assertDoesNotMatchRegularExpression('/\b(?:window\.)?(?:alert|confirm)\s*\(/', $blade);
        $this->assertStringNotContainsString('<select', strtolower($blade));
        $this->assertStringNotContainsString('x-html', strtolower($blade));
    }
}
