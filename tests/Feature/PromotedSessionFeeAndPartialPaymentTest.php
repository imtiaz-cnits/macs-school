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
use App\Services\AdmissionCollectionService;
use App\Services\AdmissionFeeReportService;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use App\Services\AdmissionPaymentReversalService;
use App\Services\FeeGenerationService;
use App\Services\Students\StudentPromotionService;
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
}
