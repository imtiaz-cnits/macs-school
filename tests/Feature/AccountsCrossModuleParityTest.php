<?php

namespace Tests\Feature;

use App\Models\AdmissionFeeStructure;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\User;
use App\Services\AdmissionCollectionService;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use Carbon\CarbonImmutable;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AccountsCrossModuleParityTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $collectorOne;
    protected User $collectorTwo;

    protected Branch $branchA;
    protected SessionYear $session2026;
    protected Classes $clsPlay;
    protected Section $secPlay;

    protected FeeCategory $admissionCat;
    protected FeeCategory $tuitionCat;
    protected ExpenseCategory $expenseCat;
    protected FeeSetup $tuitionSetup;
    protected AdmissionFeeStructure $structureA;

    protected AdmissionFeeStructureService $structureService;
    protected AdmissionInvoiceService $invoiceService;
    protected AdmissionCollectionService $collectionService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->structureService = app(AdmissionFeeStructureService::class);
        $this->invoiceService = app(AdmissionInvoiceService::class);
        $this->collectionService = app(AdmissionCollectionService::class);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        if (Schema::hasTable('privileges') && Schema::hasTable('privilege_role')) {
            $collectPriv = Privilege::firstOrCreate(
                ['slug' => 'fees.collection.collect'],
                ['name' => 'fees.collection.collect', 'description' => 'Collect fees']
            );
            $adminRole->privileges()->syncWithoutDetaching([$collectPriv->id]);
        }

        $this->superAdmin = User::create([
            'name' => 'Parity Super',
            'email' => 'parity_super@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->superAdmin->assignRole($superRole);

        $this->collectorOne = User::create([
            'name' => 'Fahim Sir',
            'email' => 'parity_fahim@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->collectorOne->assignRole($adminRole);

        $this->collectorTwo = User::create([
            'name' => 'Mahmudul Hasan',
            'email' => 'parity_mahmudul@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->collectorTwo->assignRole($adminRole);

        $this->branchA = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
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

        $this->tuitionSetup = FeeSetup::create([
            'branch_id' => $this->branchA->id,
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'fee_category_id' => $this->tuitionCat->id,
            'amount' => '1000.00',
            'fee_month' => 'March',
            'user_id' => $this->superAdmin->id,
        ]);

        $this->structureA = $this->structureService->createStructure([
            'branch_id' => $this->branchA->id,
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'structure_name' => 'Play Admission 2026',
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

    protected function createStudent(string $identity, string $name = 'Parity Student'): Student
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
            'branch_id' => $this->branchA->id,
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

    public function test_student_profile_exposes_total_discount_sl_collectors_and_zero_n_plus_one(): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $earlier = CarbonImmutable::now('Asia/Dhaka')->subDays(2)->toDateString();

        $student = $this->createStudent('STD-P2-01', 'Profile Parity Student');

        // 1. Discounted Legacy Invoice (Partial)
        $legacyInv = FeeInvoice::create([
            'user_id' => $this->superAdmin->id,
            'invoice_no' => 'INV-LEG-P2-1',
            'student_id' => $student->id,
            'branch_id' => $this->branchA->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id' => $this->tuitionSetup->id,
            'amount' => '1000.00',
            'discount' => '200.00',
            'net_amount' => '800.00',
            'paid_amount' => '500.00',
            'due_amount' => '300.00',
            'due_date' => $today,
            'status' => 'Partial',
        ]);
        FeePayment::create([
            'receipt_no' => 'RCP-LEG-P2-1',
            'fee_invoice_id' => $legacyInv->id,
            'student_id' => $student->id,
            'branch_id' => $this->branchA->id,
            'paid_amount' => '500.00',
            'payment_date' => $today,
            'payment_method' => 'Cash',
            'collected_by' => $this->collectorOne->id,
        ]);

        // 2. Admission Invoice with multi-collector payments (earlier=Fahim Sir, latest=Mahmudul Hasan)
        $admInv = $this->invoiceService->generateForStudent($student, [
            'discount_type' => 'fixed',
            'discount_value' => '300.00',
        ], $this->superAdmin->id)['invoice'];
        $admInv->update(['due_date' => $earlier]);
        $firstHead = $admInv->admissionHeadAllocations()->orderBy('sort_order')->firstOrFail();

        $this->collectionService->collectSinglePayment($admInv->id, [
            'pay_amount' => '500.00',
            'payment_method' => 'Cash',
            'payment_date' => $earlier,
            'head_allocations' => [$firstHead->id => '500.00'],
        ], $this->collectorOne->id);
        $this->collectionService->collectSinglePayment($admInv->id, [
            'pay_amount' => '400.00',
            'payment_method' => 'bKash',
            'payment_date' => $today,
            'head_allocations' => [$firstHead->id => '400.00'],
        ], $this->collectorTwo->id);

        // Verify Student Profile HTML page has 4-card KPI grid & new table headers
        $viewRes = $this->actingAs($this->superAdmin)->get(route('student.view', $student->id));
        $viewRes->assertOk();
        $viewRes->assertSee('Total Billed (Net)');
        $viewRes->assertSee('Total Discount');
        $viewRes->assertSee('id="summary_total_discount"', false);
        $viewRes->assertSee('id="summary_total_gross_hint"', false);
        $viewRes->assertSee('>SL<', false);
        $viewRes->assertSee('>Discount<', false);

        // Verify StudentController::show() JSON payload + zero N+1 collector queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $apiRes = $this->actingAs($this->superAdmin)
            ->getJson(route('students.show', $student->id))
            ->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $byInvNo = collect($apiRes->json('invoices'))->keyBy('invoice_no');
        $this->assertSame('1000.00', $byInvNo['INV-LEG-P2-1']['gross_amount']);
        $this->assertEquals('200.00', $byInvNo['INV-LEG-P2-1']['discount']);
        $this->assertSame('Fahim Sir', $byInvNo['INV-LEG-P2-1']['collector_names']);

        $this->assertSame('2500.00', $byInvNo[$admInv->invoice_no]['gross_amount']);
        $this->assertEquals('300.00', $byInvNo[$admInv->invoice_no]['discount']);
        $this->assertSame('Mahmudul Hasan, Fahim Sir', $byInvNo[$admInv->invoice_no]['collector_names']);
        $this->assertSame(['Mahmudul Hasan', 'Fahim Sir'], $byInvNo[$admInv->invoice_no]['collector_names_list']);
        $this->assertTrue($byInvNo[$admInv->invoice_no]['is_admission_invoice']);

        $userQueries = collect($queries)->filter(
            fn (array $q): bool => str_contains(strtolower($q['query']), 'from "users"') || str_contains(strtolower($q['query']), 'from `users`')
        )->count();
        $this->assertLessThanOrEqual(2, $userQueries, 'Expected eager-loaded collector query (<=2 queries to users table), got ' . $userQueries);
    }

    public function test_fee_reports_summary_receipts_collection_and_financial_statement_parity(): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->toDateString();
        $student = $this->createStudent('STD-P2-02', '=SUM(1,1) Cross Module');

        $invPaid = FeeInvoice::create([
            'user_id' => $this->superAdmin->id,
            'invoice_no' => 'INV-LEG-P2-PAID',
            'student_id' => $student->id,
            'branch_id' => $this->branchA->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id' => $this->tuitionSetup->id,
            'amount' => '1000.00',
            'discount' => '150.00',
            'net_amount' => '850.00',
            'paid_amount' => '550.00',
            'due_amount' => '300.00',
            'due_date' => $today,
            'status' => 'Partial',
        ]);
        // Two partial payments on the SAME invoice under the SAME master receipt (`-1` / `-2` suffixes) -> discount must NOT double count
        FeePayment::create([
            'receipt_no' => 'REC-BULK-20261231-0001-1',
            'fee_invoice_id' => $invPaid->id,
            'student_id' => $student->id,
            'branch_id' => $this->branchA->id,
            'paid_amount' => '350.00',
            'payment_date' => $today,
            'payment_method' => 'Cash',
            'collected_by' => $this->collectorOne->id,
        ]);
        FeePayment::create([
            'receipt_no' => 'REC-BULK-20261231-0001-2',
            'fee_invoice_id' => $invPaid->id,
            'student_id' => $student->id,
            'branch_id' => $this->branchA->id,
            'paid_amount' => '200.00',
            'payment_date' => $today,
            'payment_method' => 'Cash',
            'collected_by' => $this->collectorTwo->id,
        ]);

        Expense::create([
            'voucher_no' => 'EXP-P2-01',
            'expense_category_id' => $this->expenseCat->id,
            'branch_id' => $this->branchA->id,
            'expense_date' => $today,
            'amount' => '100.00',
            'paid_to' => 'Stationery',
            'payment_method' => 'Cash',
            'user_id' => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin);

        // 1. Fee Reports (Collections + CSV export + Dues discount sub-label)
        $repRes = $this->get(route('fees.reports.index', [
            'start_date' => $today,
            'end_date' => $today,
            'due_type' => 'period',
        ]));
        $repRes->assertOk();
        $repRes->assertSee('Discount');
        $repRes->assertSee('Collected By');
        $repRes->assertSee('Mahmudul Hasan, Fahim Sir');
        $repRes->assertSee('- ৳ 150.00');
        $repRes->assertSee('- ৳150.00 disc.');
        $repRes->assertSee("'Discount (BDT)'", false);
        $repRes->assertSee("'Collected By'", false);

        $collections = $repRes->viewData('collections');
        $this->assertCount(1, $collections);
        $this->assertSame('150.00', $collections[0]->discount_amount); // Deduplicated per invoice inside receipt!
        $this->assertSame('Mahmudul Hasan, Fahim Sir', $collections[0]->collector_name);

        $exportRow = $repRes->viewData('collectionExportData')->first();
        $this->assertSame('150.00', $exportRow['discount']);
        $this->assertSame('Mahmudul Hasan, Fahim Sir', $exportRow['collector_name']);
        $this->assertSame("'=SUM(1,1) Cross Module", $exportRow['student_name']);

        // 2. Category-Wise Summary (SL + Discount + Grand Total footer)
        $sumRes = $this->get(route('fees.reports.summary', [
            'branch_id' => $this->branchA->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id,
        ]));
        $sumRes->assertOk();
        $sumRes->assertSee('>SL<', false);
        $sumRes->assertSee('>Discount<', false);
        $sumRes->assertSee('- ৳ 150.00');
        $sumRes->assertSee('Grand Total');
        $this->assertSame('150.00', $sumRes->viewData('overallDiscount'));

        // 3. Receipts List (/fees/payments: paginated SL, Discount, Collected By, intact bulk checkboxes)
        $payRes = $this->get(route('fees.payments.index'));
        $payRes->assertOk();
        $payRes->assertSee('>SL<', false);
        $payRes->assertSee('>Discount<', false);
        $payRes->assertSee('>Collected By<', false);
        $payRes->assertSee('name="payment_ids[]"', false);
        $payRes->assertSee('- ৳150.00');
        $payRes->assertSee('Mahmudul Hasan');

        // 4. Fee Collection (/fees/collection: Pending Dues inline disc sub-label & Payment History By {collector})
        $colRes = $this->get(route('fees.collection.index', ['student_identity' => $student->student_identity]));
        $colRes->assertOk();
        $colRes->assertSee('id="net-disc-' . $invPaid->id . '"', false);
        $colRes->assertSee('- ৳150.00 disc.');
        $colRes->assertSee('By Mahmudul Hasan, Fahim Sir');
        $colRes->assertSee('receipt-amount-display', false);

        // 5. Financial Statement (Screen Collections SL/Discount/Collected By + Expenses SL + Print summary & corrected footnote)
        $finRes = $this->get(route('accounts.reports.index', [
            'start_date' => $today,
            'end_date' => $today,
        ]));
        $finRes->assertOk();
        $finRes->assertSee('>SL<', false);
        $finRes->assertSee('>Discount<', false);
        $finRes->assertSee('>Collected By<', false);
        $finRes->assertSee('- ৳ 150.00');
        $finRes->assertSee('Fahim Sir');
        $finRes->assertSee('Mahmudul Hasan');
        $finRes->assertSee('Reversed/voided fee payments are audited separately and excluded from Net Collected totals.');
        $finRes->assertDontSee('does not record cash refunds or payment reversals');

        $printRes = $this->get(route('accounts.reports.print', [
            'start_date' => $today,
            'end_date' => $today,
        ]));
        $printRes->assertOk();
        $printRes->assertSee('Total Discounts Granted');
        $printRes->assertSee('৳ 150.00');
        $printRes->assertSee('Reversed/voided fee payments are audited separately and excluded from Net Collected totals.');
        $printRes->assertDontSee('does not record cash refunds or payment reversals');
    }

    public function test_fee_collection_student_header_renders_photo_with_initials_fallback(): void
    {
        $this->actingAs($this->superAdmin);

        $stuWithPhoto = $this->createStudent('STD-PH-01', 'Hassan Ahmed');
        $stuWithPhoto->forceFill(['photo' => 'student_photos/hassan_ahmed.jpg'])->save();

        $resPhoto = $this->get(route('fees.collection.index', [
            'mode' => 'single',
            'student_identity' => $stuWithPhoto->student_identity,
        ]));
        $resPhoto->assertOk();
        $resPhoto->assertSee(asset('storage/student_photos/hassan_ahmed.jpg'), false);
        $resPhoto->assertSee('object-cover object-top', false);
        $resPhoto->assertSee('x-on:error="imgFailed = true"', false);
        $resPhoto->assertSee('HA');
        $resPhoto->assertDontSee('ui-avatars.com');

        $stuNoPhoto = $this->createStudent('STD-PH-02', 'Nadia Islam');
        $stuNoPhoto->forceFill(['photo' => null])->save();

        $resFallback = $this->get(route('fees.collection.index', [
            'mode' => 'single',
            'student_identity' => $stuNoPhoto->student_identity,
        ]));
        $resFallback->assertOk();
        $resFallback->assertDontSee('ui-avatars.com');
        $resFallback->assertDontSee('student_photos/boy.png');
        $resFallback->assertDontSee('student_photos/girl.png');
        $resFallback->assertSee('NI');
    }
}
