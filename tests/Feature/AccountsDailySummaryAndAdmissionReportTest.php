<?php

namespace Tests\Feature;

use App\Models\AdmissionFeeStructure;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeAdjustmentLog;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\User;
use App\Services\AdmissionCollectionService;
use App\Services\AdmissionFeeReportService;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use App\Services\AdmissionPaymentReversalService;
use App\Services\DailyFinancialSummaryService;
use App\Services\FeeReceiptService;
use Carbon\CarbonImmutable;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountsDailySummaryAndAdmissionReportTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $collectorOne;
    protected User $collectorTwo;
    protected User $cashierUser;
    protected User $expenseOnlyUser;

    protected Branch $branchA;
    protected Branch $branchB;
    protected SessionYear $session2026;
    protected Classes $clsPlay;
    protected Section $secPlay;

    protected FeeCategory $admissionCat;
    protected FeeCategory $tuitionCat;
    protected ExpenseCategory $expenseCat;
    protected AdmissionFeeStructure $structureA;
    protected AdmissionFeeStructure $structureB;

    protected AdmissionFeeStructureService $structureService;
    protected AdmissionInvoiceService $invoiceService;
    protected AdmissionCollectionService $collectionService;
    protected AdmissionPaymentReversalService $reversalService;
    protected AdmissionFeeReportService $reportService;
    protected DailyFinancialSummaryService $dailySummaryService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->structureService = app(AdmissionFeeStructureService::class);
        $this->invoiceService = app(AdmissionInvoiceService::class);
        $this->collectionService = app(AdmissionCollectionService::class);
        $this->reversalService = app(AdmissionPaymentReversalService::class);
        $this->reportService = app(AdmissionFeeReportService::class);
        $this->dailySummaryService = app(DailyFinancialSummaryService::class);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'step1_super@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->superAdmin->assignRole($superRole);

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $this->grantPrivileges($adminRole, ['fees.collection.collect']);
        $this->collectorOne = User::create([
            'name' => 'Fahim Sir',
            'email' => 'fahim@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->collectorOne->assignRole($adminRole);
        $this->collectorTwo = User::create([
            'name' => 'Mahmudul Hasan',
            'email' => 'mahmudul@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->collectorTwo->assignRole($adminRole);

        // Restricted Cashier: can view payments/receipts & collect, NO expenses or admission report access
        $cashierRole = Role::firstOrCreate(['slug' => 'test-cashier'], ['name' => 'Test Cashier']);
        $this->cashierUser = User::create([
            'name' => 'Cashier Only',
            'email' => 'cashier_only@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->cashierUser->assignRole($cashierRole);
        $this->grantPrivileges($cashierRole, ['fees.payments.view', 'fees.collection.collect']);

        // Restricted Expense Clerk: expenses only, NO fee collection or admission access
        $expenseRole = Role::firstOrCreate(['slug' => 'test-expense-clerk'], ['name' => 'Test Expense Clerk']);
        $this->expenseOnlyUser = User::create([
            'name' => 'Expense Clerk',
            'email' => 'expense_only@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->expenseOnlyUser->assignRole($expenseRole);
        $this->grantPrivileges($expenseRole, ['expenses.view']);

        $this->branchA = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
        $this->branchB = Branch::create(['branch_name' => 'Ekdanto Branch', 'user_id' => $this->superAdmin->id]);
        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->clsPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $this->secPlay = Section::create([
            'section_name' => 'A',
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'user_id' => $this->superAdmin->id,
        ]);

        $this->admissionCat = FeeCategory::create(['name' => 'Admission Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->tuitionCat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->expenseCat = ExpenseCategory::create(['name' => 'Utilities', 'status' => 'Active']);

        $this->structureA = $this->createStructure($this->branchA, 'Play Admission A');
        $this->structureB = $this->createStructure($this->branchB, 'Play Admission B');
    }

    protected function grantPrivileges(Role $role, array $slugs): void
    {
        if (!Schema::hasTable('privileges') || !Schema::hasTable('privilege_role')) {
            return;
        }
        $ids = [];
        foreach ($slugs as $slug) {
            $priv = Privilege::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'description' => $slug]
            );
            $ids[] = $priv->id;
        }
        $role->privileges()->syncWithoutDetaching($ids);
    }

    protected function createStructure(Branch $branch, string $name): AdmissionFeeStructure
    {
        return $this->structureService->createStructure([
            'branch_id' => $branch->id,
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'structure_name' => $name,
            'status' => 'Active',
            'total_amount' => '2500.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                [
                    'fee_category_id' => $this->admissionCat->id,
                    'head_name' => 'Admission Registration',
                    'amount' => '1500.00',
                    'is_discountable' => true,
                    'is_tuition_head' => false,
                    'sort_order' => 10,
                ],
                [
                    'fee_category_id' => $this->tuitionCat->id,
                    'head_name' => 'January Tuition Fee',
                    'amount' => '1000.00',
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order' => 20,
                ],
            ],
        ], $this->superAdmin->id);
    }

    protected function createStudent(Branch $branch, string $identity, string $name = 'Test Student'): Student
    {
        return Student::create([
            'user_id' => $this->superAdmin->id,
            'student_identity' => $identity,
            'student_name' => $name,
            'roll_number' => (string) random_int(1, 999),
            'dob' => '2018-01-01',
            'gender' => 'Male',
            'father_name' => 'Father ' . $identity,
            'father_mobile' => '01711111111',
            'mother_name' => 'Mother ' . $identity,
            'mother_mobile' => '01722222222',
            'guardian_name' => 'Guardian ' . $identity,
            'guardian_mobile' => '01733333333',
            'branch_id' => $branch->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id,
            'section_id' => $this->secPlay->id,
            'status' => 'Active',
            'sms_status' => 'Active',
            'present_village' => 'V',
            'present_post_office' => 'P',
            'present_district' => 'D',
            'present_division' => 'Div',
            'permanent_village' => 'V',
            'permanent_post_office' => 'P',
            'permanent_district' => 'D',
            'permanent_division' => 'Div',
        ]);
    }

    public function test_daily_financial_summary_scopes_by_dhaka_date_branch_active_status_and_rbac(): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $yesterday = CarbonImmutable::now('Asia/Dhaka')->subDay()->toDateString();

        $stuA = $this->createStudent($this->branchA, 'STD-DA-01', 'Alpha Student');
        $stuB = $this->createStudent($this->branchB, 'STD-DB-01', 'Beta Student');

        // Legacy fee setups
        $setupA = FeeSetup::create([
            'branch_id' => $this->branchA->id,
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->tuitionCat->id,
            'amount' => '1000.00',
            'fee_month' => 'February',
            'user_id' => $this->superAdmin->id,
        ]);
        $legInvA = FeeInvoice::create([
            'user_id' => $this->superAdmin->id,
            'invoice_no' => 'INV-LEG-DA-1',
            'student_id' => $stuA->id,
            'branch_id' => $this->branchA->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id' => $setupA->id,
            'amount' => '1000.00',
            'discount' => '0.00',
            'net_amount' => '1000.00',
            'paid_amount' => '600.00',
            'due_amount' => '400.00',
            'due_date' => $yesterday,
            'status' => 'Partial',
        ]);
        // Today active legacy payment on Branch A (receipt 1 = 400.00)
        FeePayment::create([
            'receipt_no' => 'RCP-DA-TODAY-1',
            'fee_invoice_id' => $legInvA->id,
            'student_id' => $stuA->id,
            'branch_id' => $this->branchA->id,
            'paid_amount' => '400.00',
            'payment_date' => $today,
            'payment_method' => 'Cash',
            'status' => 'Active',
            'collected_by' => $this->collectorOne->id,
        ]);
        // Yesterday payment (MUST be excluded from Today)
        FeePayment::create([
            'receipt_no' => 'RCP-DA-YEST-1',
            'fee_invoice_id' => $legInvA->id,
            'student_id' => $stuA->id,
            'branch_id' => $this->branchA->id,
            'paid_amount' => '200.00',
            'payment_date' => $yesterday,
            'payment_method' => 'Cash',
            'status' => 'Active',
            'collected_by' => $this->collectorOne->id,
        ]);
        // Today reversed payment (MUST be excluded from Today; `status` is intentionally unfillable on FeePayment)
        $revLegacyPayment = FeePayment::create([
            'receipt_no' => 'RCP-DA-REV-1',
            'fee_invoice_id' => $legInvA->id,
            'student_id' => $stuA->id,
            'branch_id' => $this->branchA->id,
            'paid_amount' => '999.00',
            'payment_date' => $today,
            'payment_method' => 'Cash',
            'collected_by' => $this->collectorOne->id,
        ]);
        $revLegacyPayment->forceFill(['status' => 'Reversed'])->save();
        // Cancelled invoice payment today (MUST be excluded)
        $cancInv = FeeInvoice::create([
            'user_id' => $this->superAdmin->id,
            'invoice_no' => 'INV-LEG-CANC-1',
            'student_id' => $stuA->id,
            'branch_id' => $this->branchA->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id' => $setupA->id,
            'amount' => '500.00',
            'discount' => '0.00',
            'net_amount' => '500.00',
            'paid_amount' => '0.00',
            'due_amount' => '500.00',
            'due_date' => $today,
            'status' => 'Cancelled',
        ]);
        FeePayment::create([
            'receipt_no' => 'RCP-CANC-1',
            'fee_invoice_id' => $cancInv->id,
            'student_id' => $stuA->id,
            'branch_id' => $this->branchA->id,
            'paid_amount' => '500.00',
            'payment_date' => $today,
            'payment_method' => 'Cash',
            'status' => 'Active',
            'collected_by' => $this->collectorOne->id,
        ]);

        // Admission payment today on Branch A (1000.00) and Branch B (750.00)
        $admInvA = $this->invoiceService->generateForStudent($stuA, [
            'discount_type' => 'fixed',
            'discount_value' => '100.00',
        ], $this->superAdmin->id)['invoice'];
        $admInvA->update(['due_date' => $today]);
        $this->collectionService->collectSinglePayment($admInvA->id, [
            'pay_amount' => '1000.00',
            'payment_method' => 'Cash',
            'payment_date' => $today,
            'head_allocations' => $this->firstHeadAmountPayload($admInvA, '1000.00'),
        ], $this->collectorTwo->id);

        $admInvB = $this->invoiceService->generateForStudent($stuB, [], $this->superAdmin->id)['invoice'];
        $admInvB->update(['due_date' => $today]);
        $this->collectionService->collectSinglePayment($admInvB->id, [
            'pay_amount' => '750.00',
            'payment_method' => 'bKash',
            'payment_date' => $today,
            'head_allocations' => $this->firstHeadAmountPayload($admInvB, '750.00'),
        ], $this->collectorOne->id);

        // Today's fee_adjustment_logs discount on Branch A (+150.00) and Branch B (+50.00)
        $logA = FeeAdjustmentLog::create([
            'fee_invoice_id' => $legInvA->id,
            'student_id' => $stuA->id,
            'user_id' => $this->superAdmin->id,
            'invoice_no' => $legInvA->invoice_no,
            'student_identity' => $stuA->student_identity,
            'mode' => 'decrease',
            'scope' => 'single',
            'adjustment_amount' => '150.00',
            'previous_amount' => '1000.00',
            'previous_discount' => '50.00',
            'previous_net_amount' => '950.00',
            'previous_due_amount' => '950.00',
            'new_amount' => '1000.00',
            'new_discount' => '200.00',
            'new_net_amount' => '800.00',
            'new_due_amount' => '800.00',
            'paid_amount' => '0.00',
            'reason' => 'Sibling discount',
        ]);
        $logB = FeeAdjustmentLog::create([
            'fee_invoice_id' => $admInvB->id,
            'student_id' => $stuB->id,
            'user_id' => $this->superAdmin->id,
            'invoice_no' => $admInvB->invoice_no,
            'student_identity' => $stuB->student_identity,
            'mode' => 'decrease',
            'scope' => 'single',
            'adjustment_amount' => '50.00',
            'previous_amount' => '2500.00',
            'previous_discount' => '0.00',
            'previous_net_amount' => '2500.00',
            'previous_due_amount' => '2500.00',
            'new_amount' => '2500.00',
            'new_discount' => '50.00',
            'new_net_amount' => '2450.00',
            'new_due_amount' => '2450.00',
            'paid_amount' => '0.00',
            'reason' => 'Staff courtesy',
        ]);
        // Force an early-morning Asia/Dhaka timestamp under UTC storage TZ to prove TZ window accuracy
        config(['app.timezone' => 'UTC']);
        $earlyDhakaInUtc = CarbonImmutable::parse($today . ' 01:30:00', 'Asia/Dhaka')->utc()->format('Y-m-d H:i:s');
        DB::table('fee_adjustment_logs')->where('id', $logA->id)->update(['created_at' => $earlyDhakaInUtc]);
        DB::table('fee_adjustment_logs')->where('id', $logB->id)->update(['created_at' => $earlyDhakaInUtc]);

        // Expenses today: Branch A = 300.00, Branch B = 120.00, Yesterday Branch A = 900.00
        Expense::create([
            'voucher_no' => 'EXP-A-TODAY',
            'expense_category_id' => $this->expenseCat->id,
            'branch_id' => $this->branchA->id,
            'expense_date' => $today,
            'amount' => '300.00',
            'paid_to' => 'DESCO',
            'payment_method' => 'Cash',
            'user_id' => $this->superAdmin->id,
        ]);
        Expense::create([
            'voucher_no' => 'EXP-B-TODAY',
            'expense_category_id' => $this->expenseCat->id,
            'branch_id' => $this->branchB->id,
            'expense_date' => $today,
            'amount' => '120.00',
            'paid_to' => 'Internet',
            'payment_method' => 'Cash',
            'user_id' => $this->superAdmin->id,
        ]);
        Expense::create([
            'voucher_no' => 'EXP-A-YEST',
            'expense_category_id' => $this->expenseCat->id,
            'branch_id' => $this->branchA->id,
            'expense_date' => $yesterday,
            'amount' => '900.00',
            'paid_to' => 'Old Bill',
            'payment_method' => 'Cash',
            'user_id' => $this->superAdmin->id,
        ]);

        // All Branches (Super Admin)
        $all = $this->dailySummaryService->forToday(null, $this->superAdmin, $today);
        $this->assertSame('All Branches', $all['branch_label']);
        $this->assertSame('2150.00', $all['fee_collection_total']); // 400 + 1000 + 750
        $this->assertSame(3, $all['receipt_count']);
        $this->assertSame('1750.00', $all['admission_collection_total']); // 1000 + 750
        $this->assertSame(2, $all['admission_payment_count']);
        $this->assertSame('200.00', $all['discounts_granted_total']); // 150 + 50
        $this->assertSame(2, $all['discount_adjustment_count']);
        $this->assertSame('420.00', $all['expenses_total']); // 300 + 120
        $this->assertSame(2, $all['expense_count']);
        $this->assertSame('1730.00', $all['net_cashflow']); // 2150 - 420

        // Branch A only (Super Admin)
        $branchASum = $this->dailySummaryService->forToday($this->branchA->id, $this->superAdmin, $today);
        $this->assertSame('Jalalpur Branch', $branchASum['branch_label']);
        $this->assertSame('1400.00', $branchASum['fee_collection_total']); // 400 + 1000
        $this->assertSame(2, $branchASum['receipt_count']);
        $this->assertSame('1000.00', $branchASum['admission_collection_total']);
        $this->assertSame('150.00', $branchASum['discounts_granted_total']);
        $this->assertSame('300.00', $branchASum['expenses_total']);
        $this->assertSame('1100.00', $branchASum['net_cashflow']);

        // RBAC gating: Cashier sees collections & discounts ONLY, restricted totals return null
        $cashierSum = $this->dailySummaryService->forToday(null, $this->cashierUser, $today);
        $this->assertTrue($cashierSum['permissions']['can_view_collections']);
        $this->assertTrue($cashierSum['permissions']['can_view_discounts']);
        $this->assertFalse($cashierSum['permissions']['can_view_admission']);
        $this->assertFalse($cashierSum['permissions']['can_view_expenses']);
        $this->assertFalse($cashierSum['permissions']['can_view_net_cashflow']);
        $this->assertSame('2150.00', $cashierSum['fee_collection_total']);
        $this->assertNull($cashierSum['admission_collection_total']);
        $this->assertNull($cashierSum['expenses_total']);
        $this->assertNull($cashierSum['net_cashflow']);

        // RBAC gating: Expense-only clerk sees expenses ONLY
        $expSum = $this->dailySummaryService->forToday($this->branchA->id, $this->expenseOnlyUser, $today);
        $this->assertTrue($expSum['permissions']['can_view_expenses']);
        $this->assertFalse($expSum['permissions']['can_view_collections']);
        $this->assertSame('300.00', $expSum['expenses_total']);
        $this->assertNull($expSum['fee_collection_total']);
        $this->assertNull($expSum['net_cashflow']);

        // ExpenseController Today's Expense honors active branch_id
        $expPage = $this->actingAs($this->superAdmin)->get(route('accounts.expenses.index', [
            'branch_id' => $this->branchA->id,
        ]));
        $expPage->assertOk();
        $expPage->assertSee('300.00');
        $expPage->assertDontSee('420.00');
    }

    public function test_daily_summary_renders_on_all_six_report_pages_and_outside_summary_print_area(): void
    {
        $this->actingAs($this->superAdmin);

        $pages = [
            route('accounts.reports.index', ['start_date' => '2020-01-01', 'end_date' => '2020-01-31']),
            route('accounts.reports.class_wise'),
            route('fees.reports.index', ['start_date' => '2020-01-01', 'end_date' => '2020-01-31']),
            route('fees.reports.summary'),
            route('fees.admission.reports.index'),
            route('fees.payments.index'),
        ];

        foreach ($pages as $url) {
            $res = $this->get($url);
            $res->assertOk();
            $res->assertSee("Today's Live Summary", false);
            $res->assertSee('no-print print:hidden', false);
        }

        // Verify Category Summary keeps the Daily Summary strictly OUTSIDE `#printableSummaryArea`
        $summaryHtml = $this->get(route('fees.reports.summary'))->getContent();
        $summaryPos = strpos($summaryHtml, "Today's Live Summary");
        $printablePos = strpos($summaryHtml, 'id="printableSummaryArea"');
        $this->assertNotFalse($summaryPos);
        $this->assertNotFalse($printablePos);
        $this->assertLessThan($printablePos, $summaryPos);
    }

    public function test_canonical_receipt_renders_collected_by_and_falls_back_cleanly(): void
    {
        $stu = $this->createStudent($this->branchA, 'STD-RCP-01', 'Receipt Student');
        $admInv = $this->invoiceService->generateForStudent($stu, [
            'discount_type' => 'fixed',
            'discount_value' => '200.00',
        ], $this->superAdmin->id)['invoice'];
        $admInv->update(['due_date' => '2026-12-31']);

        $payRes = $this->collectionService->collectSinglePayment($admInv->id, [
            'pay_amount' => '1000.00',
            'payment_method' => 'Cash',
            'payment_date' => '2026-12-31',
            'head_allocations' => $this->firstHeadAmountPayload($admInv, '1000.00'),
        ], $this->collectorTwo->id);

        $receiptNo = $payRes['receipt_no'];
        $receiptHtml = $this->actingAs($this->superAdmin)
            ->get(route('fees.receipt.pos_print', $receiptNo))
            ->assertOk();
        $receiptHtml->assertSee('Collected By: Mahmudul Hasan');
        $receiptHtml->assertSee('Authorized Cashier');

        // Waived invoice with no payment -> collector_name is null -> fallback to Authorized Cashier only
        $stuWaived = $this->createStudent($this->branchA, 'STD-RCP-02', 'Waived Student');
        $waivedInv = $this->invoiceService->generateForStudent($stuWaived, [
            'discount_type' => 'percentage',
            'discount_value' => '100',
        ], $this->superAdmin->id)['invoice'];
        $waivedInv->update(['due_date' => '2026-12-31']);
        $waivedHtml = $this->actingAs($this->superAdmin)
            ->get(route('fees.invoice.pos_print', $waivedInv->id))
            ->assertOk();
        $waivedHtml->assertDontSee('Collected By:');
        $waivedHtml->assertSee('Authorized Cashier');
    }

    public function test_admission_report_includes_sl_collectors_heads_gross_disc_excel_and_zero_n_plus_one(): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $earlier = CarbonImmutable::now('Asia/Dhaka')->subDays(2)->toDateString();

        // Multi-collector invoice (older = Fahim Sir, newer = Mahmudul Hasan)
        $stu1 = $this->createStudent($this->branchA, 'STD-AR-01', 'Multi Collector Student');
        $inv1 = $this->invoiceService->generateForStudent($stu1, [
            'discount_type' => 'fixed',
            'discount_value' => '250.00',
        ], $this->superAdmin->id)['invoice'];
        $inv1->update(['due_date' => $earlier]);
        $this->collectionService->collectSinglePayment($inv1->id, [
            'pay_amount' => '500.00',
            'payment_method' => 'Cash',
            'payment_date' => $earlier,
            'head_allocations' => $this->firstHeadAmountPayload($inv1, '500.00'),
        ], $this->collectorOne->id);
        $this->collectionService->collectSinglePayment($inv1->id, [
            'pay_amount' => '400.00',
            'payment_method' => 'bKash',
            'payment_date' => $today,
            'head_allocations' => $this->firstHeadAmountPayload($inv1, '400.00'),
        ], $this->collectorTwo->id);

        // Unpaid invoice (no active collector -> "—")
        $stu2 = $this->createStudent($this->branchB, 'STD-AR-02', '=SUM(1,2) Safe Name');
        $inv2 = $this->invoiceService->generateForStudent($stu2, [], $this->superAdmin->id)['invoice'];
        $inv2->update(['due_date' => $today]);

        // Reversed-only payment collector MUST NOT appear
        $stu3 = $this->createStudent($this->branchA, 'STD-AR-03', 'Reversed Only Student');
        $inv3 = $this->invoiceService->generateForStudent($stu3, [], $this->superAdmin->id)['invoice'];
        $inv3->update(['due_date' => $today]);
        $revPay = $this->collectionService->collectSinglePayment($inv3->id, [
            'pay_amount' => '300.00',
            'payment_method' => 'Cash',
            'payment_date' => $today,
            'head_allocations' => $this->firstHeadAmountPayload($inv3, '300.00'),
        ], $this->collectorOne->id);
        $this->reversalService->reversePayment(
            $revPay['payment']->id,
            'Entered wrong student receipt',
            $this->superAdmin->id
        );

        // 1. JSON /data endpoint (Student mode + dynamic daily_summary branch filter)
        $jsonAll = $this->actingAs($this->superAdmin)
            ->getJson(route('fees.admission.reports.data', ['mode' => 'student']))
            ->assertOk()
            ->json();

        $this->assertArrayHasKey('daily_summary', $jsonAll);
        $this->assertSame('All Branches', $jsonAll['daily_summary']['branch_label']);
        $this->assertSame('400.00', $jsonAll['daily_summary']['fee_collection_total']);

        $byInv = collect($jsonAll['rows'])->keyBy('invoice_id');
        $this->assertSame('Mahmudul Hasan, Fahim Sir', $byInv[$inv1->id]['collector_names']);
        $this->assertSame(['Mahmudul Hasan', 'Fahim Sir'], $byInv[$inv1->id]['collector_names_list']);
        $this->assertSame('—', $byInv[$inv2->id]['collector_names']);
        $this->assertSame([], $byInv[$inv2->id]['collector_names_list']);
        $this->assertSame('—', $byInv[$inv3->id]['collector_names']);

        // Head breakdown includes amount (gross), discount, net_amount, paid_amount, due_amount
        $firstHead = $byInv[$inv1->id]['heads'][0];
        $this->assertSame('1500.00', $firstHead['amount']);
        $this->assertSame('250.00', $firstHead['discount']);
        $this->assertSame('1250.00', $firstHead['net_amount']);
        $this->assertSame('900.00', $firstHead['paid_amount']);
        $this->assertSame('350.00', $firstHead['due_amount']);

        // Dynamic branch filter updates daily_summary
        $jsonBranchB = $this->actingAs($this->superAdmin)
            ->getJson(route('fees.admission.reports.data', ['mode' => 'branch', 'branch_id' => $this->branchB->id]))
            ->assertOk()
            ->json();
        $this->assertSame('Ekdanto Branch', $jsonBranchB['daily_summary']['branch_label']);
        $this->assertSame('0.00', $jsonBranchB['daily_summary']['fee_collection_total']);

        // 2. Screen HTML contains SL No., Collected By, Gross/Disc drawer markup
        $screen = $this->actingAs($this->superAdmin)->get(route('fees.admission.reports.index', ['mode' => 'student']));
        $screen->assertOk();
        $screen->assertSee('SL No.');
        $screen->assertSee('Collected By');
        $screen->assertSee('Gross: ৳', false);
        $screen->assertSee('Disc: ৳', false);

        // 3. Print view includes SL, Collected By, non-repeating Grand Total (no <tfoot>), compact table & @bottom-right page numbering
        $printStudent = $this->actingAs($this->superAdmin)->get(route('fees.admission.reports.print', ['mode' => 'student']));
        $printStudent->assertOk();
        $printStudent->assertSee('>SL<', false);
        $printStudent->assertSee('Collected By');
        $printStudent->assertSee('Mahmudul Hasan, Fahim Sir');
        $printStudent->assertSee('—');
        $printStudent->assertSee('student-report-table', false);
        $printStudent->assertSee('grand-total-row', false);
        $printStudent->assertSee('@bottom-right', false);
        $printStudent->assertDontSee('<tfoot', false);

        $printBranch = $this->actingAs($this->superAdmin)->get(route('fees.admission.reports.print', ['mode' => 'branch']));
        $printBranch->assertOk();
        $printBranch->assertSee('>SL<', false);
        $printBranch->assertSee('Date Basis:');
        $printBranch->assertDontSee('Option A');
        $printBranch->assertDontSee('Cancelled Admission Invoices Audit');
        $printBranch->assertDontSee('CANCELLED ADMISSION INVOICES AUDIT');
        $printBranch->assertDontSee('<tfoot', false);
        $printBranch->assertSee('thead {');
        $printBranch->assertSee('sig-footer');

        $printClassMatrix = $this->actingAs($this->superAdmin)->get(route('fees.admission.reports.print', ['mode' => 'class', 'class_view' => 'matrix']));
        $printClassMatrix->assertOk();
        $printClassMatrix->assertSee('class="w-full matrix-table', false);
        $printClassMatrix->assertSee('summary-divider', false);
        $printClassMatrix->assertSee('matrix-scroll-wrap', false);
        $printClassMatrix->assertSee('matrix-tuition-col', false);
        $printClassMatrix->assertDontSee('<tfoot', false);
        $printClassMatrix->assertDontSee('min-w-[70px]', false);
        $printClassMatrix->assertDontSee('Option A');
        $printClassMatrix->assertDontSee('Cancelled Admission Invoices Audit');

        // 4. Excel row builders include SL No. as column 1 in ALL modes + Collected By & formula sanitization in student mode
        foreach (['branch', 'head'] as $m) {
            $data = $this->reportService->generateReport(['mode' => $m]);
            $rows = $this->reportService->buildExcelRows($data);
            $this->assertSame('SL No.', $rows[5][0]);
            $this->assertSame(1, $rows[6][0]);
        }
        $matrixData = $this->reportService->generateReport(['mode' => 'class', 'class_view' => 'matrix']);
        $matrixRows = $this->reportService->buildExcelRows($matrixData);
        $this->assertSame('SL No.', $matrixRows[6][0]);
        $summaryData = $this->reportService->generateReport(['mode' => 'class', 'class_view' => 'summary']);
        $summaryRows = $this->reportService->buildExcelRows($summaryData);
        $this->assertSame('SL No.', $summaryRows[5][0]);

        $studentData = $this->reportService->generateReport(['mode' => 'student']);
        $studentRows = $this->reportService->buildExcelRows($studentData);
        $header = $studentRows[5];
        $this->assertSame('SL No.', $header[0]);
        $this->assertSame('Collected By', $header[count($header) - 1]);
        $sanitizedRow = collect($studentRows)->first(fn ($r) => is_array($r) && ($r[2] ?? '') === 'STD-AR-02');
        $this->assertNotNull($sanitizedRow);
        $this->assertSame("'=SUM(1,2) Safe Name", $sanitizedRow[3]);
        $this->assertSame('—', $sanitizedRow[count($sanitizedRow) - 1]);

        $multiRow = collect($studentRows)->first(fn ($r) => is_array($r) && ($r[2] ?? '') === 'STD-AR-01');
        $this->assertNotNull($multiRow);
        $this->assertSame('Mahmudul Hasan, Fahim Sir', $multiRow[count($multiRow) - 1]);

        // 5. Zero N+1 collector queries in student mode
        DB::enableQueryLog();
        $this->reportService->generateReport(['mode' => 'student']);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $userLookupQueries = collect($queries)->filter(
            fn (array $q): bool => str_contains(strtolower($q['query']), 'from "users"') || str_contains(strtolower($q['query']), 'from `users`')
        )->count();
        $this->assertLessThanOrEqual(2, $userLookupQueries, 'Expected eager-loaded collector query (<=2 queries to users table), got ' . $userLookupQueries);
    }

    /**
     * @return array<int, string>
     */
    protected function firstHeadAmountPayload(FeeInvoice $invoice, string $amount): array
    {
        $firstHead = $invoice->admissionHeadAllocations()->orderBy('sort_order')->orderBy('id')->firstOrFail();

        return [$firstHead->id => $amount];
    }
}
