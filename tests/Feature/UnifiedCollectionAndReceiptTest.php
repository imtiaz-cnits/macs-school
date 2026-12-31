<?php

namespace Tests\Feature;

use App\Models\AdmissionFeeStructure;
use App\Models\AdmissionPaymentHeadAllocation;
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
use App\Models\User;
use App\Models\UserPrivilegeOverride;
use App\Services\AdmissionCollectionService;
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use App\Services\AdmissionPaymentReversalService;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class UnifiedCollectionAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $adminUser;
    protected Branch $jalalpurBranch;
    protected Branch $ekdantoBranch;
    protected SessionYear $session2026;
    protected SessionYear $session2027;
    protected Classes $classOne;
    protected Section $sectionA;
    protected FeeCategory $sessionCat;
    protected FeeCategory $tuitionCat;
    protected FeeCategory $examCat;
    protected AdmissionFeeStructure $promotedStructure;
    protected AdmissionFeeStructureService $structureService;
    protected AdmissionInvoiceService $invoiceService;
    protected AdmissionCollectionService $collectionService;
    protected AdmissionPaymentReversalService $reversalService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->structureService = app(AdmissionFeeStructureService::class);
        $this->invoiceService = app(AdmissionInvoiceService::class);
        $this->collectionService = app(AdmissionCollectionService::class);
        $this->reversalService = app(AdmissionPaymentReversalService::class);

        $superAdminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);

        $this->superAdmin = User::create([
            'name' => 'Unified Super Admin',
            'email' => 'uni_super@macsschool.test',
            'password' => bcrypt('secret'),
        ]);
        $this->superAdmin->assignRole($superAdminRole);

        $this->adminUser = User::create([
            'name' => 'Unified Cashier',
            'email' => 'uni_admin@macsschool.test',
            'password' => bcrypt('secret'),
        ]);
        $this->adminUser->assignRole($adminRole);

        $this->jalalpurBranch = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
        $this->ekdantoBranch = Branch::create(['branch_name' => 'Ekdanto Branch', 'user_id' => $this->superAdmin->id]);
        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->superAdmin->id]);
        $this->classOne = Classes::create(['class_name' => 'One', 'user_id' => $this->superAdmin->id]);
        $this->sectionA = Section::create([
            'section_name' => 'A',
            'class_id' => $this->classOne->id,
            'session_year_id' => $this->session2026->id,
            'user_id' => $this->superAdmin->id,
        ]);

        $this->sessionCat = FeeCategory::create(['name' => 'Session Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->tuitionCat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->examCat = FeeCategory::create(['name' => 'Monthly Exam Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);

        $this->promotedStructure = $this->structureService->createStructure([
            'branch_id' => $this->jalalpurBranch->id,
            'class_id' => $this->classOne->id,
            'session_year_id' => $this->session2026->id,
            'structure_type' => AdmissionFeeStructure::TYPE_PROMOTED,
            'structure_name' => 'Class One 2026 Session Pack',
            'status' => 'Active',
            'total_amount' => '3300.00',
            'includes_monthly_tuition' => true,
            'tuition_month_number' => 1,
            'items' => [
                [
                    'fee_category_id' => $this->sessionCat->id,
                    'head_name' => 'Annual Session Fee',
                    'amount' => '2000.00',
                    'is_discountable' => true,
                    'is_tuition_head' => false,
                    'sort_order' => 10,
                ],
                [
                    'fee_category_id' => $this->examCat->id,
                    'head_name' => 'Diary & ID Card',
                    'amount' => '500.00',
                    'is_discountable' => false,
                    'is_tuition_head' => false,
                    'sort_order' => 20,
                ],
                [
                    'fee_category_id' => $this->tuitionCat->id,
                    'head_name' => 'January Monthly Tuition',
                    'amount' => '800.00',
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order' => 30,
                ],
            ],
        ], $this->superAdmin->id);
    }

    protected function createStudent(string $identity, string $roll, ?Branch $branch = null): Student
    {
        $targetBranch = $branch ?? $this->jalalpurBranch;

        return Student::create([
            'user_id' => $this->superAdmin->id,
            'student_identity' => $identity,
            'student_name' => 'Student ' . $identity,
            'roll_number' => $roll,
            'dob' => '2016-01-01',
            'gender' => 'Male',
            'father_name' => 'Father ' . $identity,
            'father_mobile' => '01711111111',
            'mother_name' => 'Mother ' . $identity,
            'mother_mobile' => '01722222222',
            'guardian_name' => 'Guardian ' . $identity,
            'guardian_mobile' => '01733333333',
            'branch_id' => $targetBranch->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->classOne->id,
            'section_id' => $this->sectionA->id,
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

    protected function createSessionInvoice(Student $student): FeeInvoice
    {
        $res = $this->invoiceService->generateForStudent($student, [
            'structure_type' => AdmissionFeeStructure::TYPE_PROMOTED,
        ], $this->superAdmin->id);

        return $res['invoice'];
    }

    protected function createLegacyInvoice(
        Student $student,
        FeeCategory $category,
        string $amount,
        string $month,
        string $invoiceNo
    ): FeeInvoice {
        $setup = FeeSetup::firstOrCreate(
            [
                'branch_id' => $student->branch_id,
                'class_id' => $student->class_id,
                'session_year_id' => $student->session_year_id,
                'fee_category_id' => $category->id,
                'fee_month' => $month,
            ],
            [
                'amount' => $amount,
                'status' => 'Active',
                'user_id' => $this->superAdmin->id,
            ]
        );

        return FeeInvoice::create([
            'invoice_no' => $invoiceNo,
            'student_id' => $student->id,
            'branch_id' => $student->branch_id,
            'session_year_id' => $student->session_year_id,
            'branch_name_snapshot' => $student->branch->branch_name ?? 'Jalalpur Branch',
            'fee_setup_id' => $setup->id,
            'amount' => $amount,
            'discount' => '0.00',
            'net_amount' => $amount,
            'paid_amount' => '0.00',
            'due_amount' => $amount,
            'status' => 'Unpaid',
            'due_date' => '2026-02-15',
            'user_id' => $this->superAdmin->id,
        ]);
    }

    public function test_mixed_bulk_store_supports_per_row_discount_partial_tuition_toggle_rocket_and_idempotency(): void
    {
        $student = $this->createStudent('UNI-MIX-01', '01');
        $sesInv = $this->createSessionInvoice($student); // 2000 disc + 500 nondisc + 800 tuition nondisc = 3300
        $febInv = $this->createLegacyInvoice($student, $this->tuitionCat, '1200.00', 'February', 'INV-202602-9001');

        $this->actingAs($this->adminUser);

        // 1. Reject admission discount exceeding eligible discountable due (2000.00)
        $badRes = $this->postJson(route('fees.collection.bulk_store'), [
            'invoice_ids' => [$sesInv->id, $febInv->id],
            'direct_discount_amounts' => [$sesInv->id => '2100.00'],
            'paying_amounts' => [$sesInv->id => '500.00', $febInv->id => '500.00'],
            'payment_method' => 'rocket',
            'payment_date' => '2026-12-20',
        ]);
        $badRes->assertStatus(422);

        // 2. Reject paying above non-tuition due when Jan tuition toggle is false (2000 - 200 disc + 500 = 2300 max)
        $badTuitionRes = $this->postJson(route('fees.collection.bulk_store'), [
            'invoice_ids' => [$sesInv->id],
            'direct_discount_amounts' => [$sesInv->id => '200.00'],
            'include_tuition_in_auto_split' => [$sesInv->id => false],
            'paying_amounts' => [$sesInv->id => '2500.00'],
            'payment_method' => 'rocket',
            'payment_date' => '2026-12-20',
        ]);
        $badTuitionRes->assertStatus(422);

        // 3. Valid mixed checkout: Session (200 disc, exclude Jan tuition, pay 1800) + Monthly (100 disc, pay 700)
        $idempKey = (string) Str::uuid();
        $okRes = $this->postJson(route('fees.collection.bulk_store'), [
            'invoice_ids' => [$sesInv->id, $febInv->id],
            'direct_discount_amounts' => [$sesInv->id => '200.00'],
            'discount_amounts' => [$febInv->id => '100.00'],
            'discount_reasons' => [
                $sesInv->id => 'Approved session discount',
                $febInv->id => 'Sibling tuition discount',
            ],
            'include_tuition_in_auto_split' => [$sesInv->id => false],
            'paying_amounts' => [
                $sesInv->id => '1800.00',
                $febInv->id => '700.00',
            ],
            'payment_method' => 'rocket', // normalized to canonical 'Rocket'
            'payment_date' => '2026-12-20',
            'transaction_id' => 'RCK-UNI-7788',
            'note' => 'Counter mixed installment',
            'idempotency_key' => $idempKey,
        ]);

        $okRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_collected', '2500.00')
            ->assertJsonPath('discount_applied_total', '300.00')
            ->assertJsonPath('collected_count', 2);

        $masterReceiptNo = $okRes->json('master_receipt_no');

        // Verify payment method normalization, snapshots, backdated payment_date, trx_id, note
        $sesPay = FeePayment::where('fee_invoice_id', $sesInv->id)->firstOrFail();
        $this->assertSame('Rocket', $sesPay->payment_method);
        $this->assertSame('2026-12-20', substr((string) $sesPay->payment_date, 0, 10));
        $this->assertSame('RCK-UNI-7788', $sesPay->transaction_id);
        $this->assertSame('Counter mixed installment', $sesPay->note);
        $this->assertSame('3300.00', (string) $sesPay->invoice_gross_snapshot);
        $this->assertSame('200.00', (string) $sesPay->invoice_discount_snapshot);
        $this->assertSame('0.00', (string) $sesPay->invoice_fine_snapshot);
        $this->assertSame('3100.00', (string) $sesPay->invoice_net_snapshot);
        $this->assertSame('0.00', (string) $sesPay->prev_paid_snapshot);
        $this->assertSame('1300.00', (string) $sesPay->remaining_due_snapshot);

        // Verify January tuition head stayed untouched (0 paid!)
        $tuitionHead = $sesInv->fresh('admissionHeadAllocations')->admissionHeadAllocations->firstWhere('is_tuition_head', true);
        $this->assertSame('0.00', (string) $tuitionHead->allocated_paid_amount);
        $this->assertSame('0.00', (string) $tuitionHead->discount);
        $this->assertSame('800.00', (string) $tuitionHead->due_amount);

        // Verify legacy payment snapshot + FeeAdjustmentLog created
        $febPay = FeePayment::where('fee_invoice_id', $febInv->id)->firstOrFail();
        $this->assertSame('1200.00', (string) $febPay->invoice_gross_snapshot);
        $this->assertSame('100.00', (string) $febPay->invoice_discount_snapshot);
        $this->assertSame('1100.00', (string) $febPay->invoice_net_snapshot);
        $this->assertSame('0.00', (string) $febPay->prev_paid_snapshot);
        $this->assertSame('400.00', (string) $febPay->remaining_due_snapshot);
        $this->assertSame(2, FeeAdjustmentLog::count());

        // Verify idempotency double-submit replay is blocked
        $dupRes = $this->postJson(route('fees.collection.bulk_store'), [
            'invoice_ids' => [$sesInv->id, $febInv->id],
            'paying_amounts' => [$sesInv->id => '100.00', $febInv->id => '100.00'],
            'payment_method' => 'Rocket',
            'idempotency_key' => $idempKey,
        ]);
        $dupRes->assertStatus(422);

        // Verify canonical receipt shows full math, backdated date, note, Trx ID, and Rocket
        $recRes = $this->get(route('fees.receipt.pos_print', $masterReceiptNo));
        $recRes->assertOk()
            ->assertSee('Fee Receipt')
            ->assertSee('20-Dec-2026')
            ->assertSee('Method: ROCKET')
            ->assertSee('RCK-UNI-7788')
            ->assertSee('Counter mixed installment')
            ->assertSee('৳4,500.00') // Gross 3300 + 1200
            ->assertSee('-৳300.00')  // Discount 200 + 100
            ->assertSee('৳4,200.00') // Net Payable
            ->assertSee('৳2,500.00') // Paid Now
            ->assertSee('৳1,700.00'); // Due After Payment (1300 + 400)
    }

    public function test_multi_installment_snapshot_math_and_post_payment_adjustment_isolation(): void
    {
        $student = $this->createStudent('UNI-INST-01', '02');
        $sesInv = $this->createSessionInvoice($student); // Net 3300.00
        $this->actingAs($this->adminUser);

        // Installment #1: Pay 2000.00 -> Due After Payment = 1300.00
        $r1 = $this->postJson(route('fees.collection.store'), [
            'invoice_id' => $sesInv->id,
            'pay_amount' => '2000.00',
            'payment_method' => 'Cash',
            'payment_date' => '2026-12-10',
        ])->assertOk();
        $rec1 = $r1->json('receipt_no');

        // Installment #2: Pay remaining 1300.00 -> Prev Paid = 2000.00, Due After Payment = 0.00
        $r2 = $this->postJson(route('fees.collection.store'), [
            'invoice_id' => $sesInv->id,
            'pay_amount' => '1300.00',
            'payment_method' => 'bKash',
            'payment_date' => '2026-12-20',
            'transaction_id' => 'BK-INST-2',
        ])->assertOk();
        $rec2 = $r2->json('receipt_no');

        // Reprint Receipt #1: MUST retain Due After Payment = 1,300.00 AND show secondary Current Inv. Due = 0.00
        $rec1Res = $this->get(route('fees.receipt.pos_print', $rec1));
        $rec1Res->assertOk()
            ->assertSee('10-Dec-2026')
            ->assertSee('Due After Payment:')
            ->assertSee('৳1,300.00')
            ->assertSee('Current Inv. Due:')
            ->assertSee('৳0.00');

        // Reprint Receipt #2: Prev. Paid = 2,000.00, Paid Now = 1,300.00, Due After Payment = 0.00
        $rec2Res = $this->get(route('fees.receipt.pos_print', $rec2));
        $rec2Res->assertOk()
            ->assertSee('20-Dec-2026')
            ->assertSee('Prev. Paid:')
            ->assertSee('৳2,000.00')
            ->assertSee('Paid Now:')
            ->assertSee('৳1,300.00')
            ->assertSee('Due After Payment:')
            ->assertSee('৳0.00');

        // Legacy post-payment adjustment isolation + updateCustomFeeAjax FeeAdjustmentLog
        $legInv = $this->createLegacyInvoice($student, $this->examCat, '1000.00', 'March', 'INV-202603-9002');
        $lp1 = $this->postJson(route('fees.collection.store'), [
            'invoice_id' => $legInv->id,
            'pay_amount' => '400.00',
            'payment_method' => 'Cash',
            'payment_date' => '2026-12-11',
        ])->assertOk();
        $legRec1 = $lp1->json('receipt_no');

        // Apply post-payment increase of +200.00 -> net becomes 1200.00, due becomes 800.00
        $this->postJson(route('fees.invoice.adjust'), [
            'invoice_id' => $legInv->id,
            'mode' => 'increase',
            'amount' => 200,
            'scope' => 'single',
            'reason' => 'Late material surcharge',
        ])->assertOk();

        // Receipt #1 snapshot MUST stay frozen at Net 1,000.00 / Due After 600.00, while Current Inv. Due shows 800.00!
        $legRec1Res = $this->get(route('fees.receipt.pos_print', $legRec1));
        $legRec1Res->assertOk()
            ->assertSee('৳1,000.00')
            ->assertSee('৳400.00')
            ->assertSee('৳600.00')
            ->assertSee('Current Inv. Due:')
            ->assertSee('৳800.00');

        // updateCustomFeeAjax writes FeeAdjustmentLog
        $logsBefore = FeeAdjustmentLog::where('fee_invoice_id', $legInv->id)->count();
        $this->postJson(route('fees.custom_fee.update_inline'), [
            'invoice_id' => $legInv->id,
            'amount' => 900,
        ])->assertOk();
        $this->assertSame($logsBefore + 1, FeeAdjustmentLog::where('fee_invoice_id', $legInv->id)->count());
    }

    public function test_ekdanto_branch_address_presnapshot_fallback_and_multi_student_bulk_receipt_separation(): void
    {
        $studentA = $this->createStudent('UNI-EKD-01', '01', $this->ekdantoBranch);
        $studentB = $this->createStudent('UNI-EKD-02', '02', $this->ekdantoBranch);

        $invA = $this->createLegacyInvoice($studentA, $this->tuitionCat, '1000.00', 'February', 'INV-202602-9101');
        $invB = $this->createLegacyInvoice($studentB, $this->tuitionCat, '1000.00', 'February', 'INV-202602-9102');

        $this->actingAs($this->adminUser);
        $bulkRes = $this->postJson(route('fees.collection.bulk_students_store'), [
            'invoice_ids' => [$invA->id, $invB->id],
            'paying_amounts' => [
                $invA->id => '600.00',
                $invB->id => '1000.00',
            ],
            'payment_method' => 'NAGAD', // case-normalized
            'payment_date' => '2026-12-22',
            'transaction_id' => 'NG-CLASS-01',
            'note' => 'Class One bulk collection',
        ])->assertOk();

        $masterBulkNo = $bulkRes->json('master_receipt_no');
        $this->assertStringStartsWith('REC-BULK-', $masterBulkNo);
        $this->assertSame('Nagad', FeePayment::where('fee_invoice_id', $invA->id)->firstOrFail()->payment_method);

        // Multi-student receipt MUST render 2 separate A5 page-containers (1 per student!) with Ekdanto address
        $html = $this->get(route('fees.receipt.pos_print', $masterBulkNo))
            ->assertOk()
            ->assertSee('Ekdanto Branch, Pabna')
            ->assertDontSee('Jalalpur, Pabna Sadar, Pabna (Ekdanto Branch)')
            ->assertSee('22-Dec-2026')
            ->assertSee('Print 2 Receipts')
            ->getContent();

        $this->assertSame(2, substr_count($html, '<div class="page-container">'));

        // Simulate pre-snapshot historical row (NULL snapshot columns) -> safe live fallback
        $payA = FeePayment::where('fee_invoice_id', $invA->id)->firstOrFail();
        DB::table('fee_payments')->where('id', $payA->id)->update([
            'invoice_gross_snapshot' => null,
            'invoice_discount_snapshot' => null,
            'invoice_fine_snapshot' => null,
            'invoice_net_snapshot' => null,
            'prev_paid_snapshot' => null,
            'remaining_due_snapshot' => null,
        ]);

        $this->get(route('fees.receipt.pos_print', $payA->receipt_no))
            ->assertOk()
            ->assertSee('(live)')
            ->assertSee('৳600.00')
            ->assertSee('৳400.00');
    }

    public function test_unified_receipt_links_on_collection_and_payments_pages(): void
    {
        $student = $this->createStudent('UNI-UI-01', '03');
        $inv1 = $this->createLegacyInvoice($student, $this->tuitionCat, '1000.00', 'February', 'INV-202602-9201');
        $inv2 = $this->createLegacyInvoice($student, $this->examCat, '500.00', 'February', 'INV-202602-9202');

        $this->actingAs($this->adminUser);

        // Web bulk_store redirect flashes unified Receipt button (NO Master/Individual split!)
        $redirectRes = $this->followingRedirects()->post(route('fees.collection.bulk_store'), [
            'invoice_ids' => [$inv1->id, $inv2->id],
            'payment_method' => 'Cash',
        ]);
        $redirectRes->assertOk()
            ->assertSee('Receipt')
            ->assertDontSee('Master Receipt')
            ->assertDontSee('Individual Receipts');

        $pay1 = FeePayment::where('fee_invoice_id', $inv1->id)->firstOrFail();
        $pay2 = FeePayment::where('fee_invoice_id', $inv2->id)->firstOrFail();

        // Reverse one payment -> verify both Active & Reversed rows on /fees/payments link to fees.receipt.pos_print
        $rev = $this->reversalService->reversePayment($pay2->id, 'Audit reversal check', $this->superAdmin->id);

        $paymentsHtml = $this->get(route('fees.payments.index'))
            ->assertOk()
            ->assertSee(route('fees.receipt.pos_print', $pay1->receipt_no), false)
            ->assertSee(route('fees.receipt.pos_print', $pay2->receipt_no), false)
            ->getContent();
        $this->assertSame(1, substr_count($paymentsHtml, 'https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js'));

        // Verify case-insensitive payment_method filter ('CASH' matches stored 'Cash')
        $this->get(route('fees.payments.index', ['payment_method' => 'CASH']))
            ->assertOk()
            ->assertSee($pay1->receipt_no);

        // Verify master receipt renders partial reversal notice + excludes reversed amount cleanly
        $masterNo = FeePayment::extractMasterReceiptNo($pay1->receipt_no);
        $this->get(route('fees.receipt.pos_print', $masterNo))
            ->assertOk()
            ->assertSee('PARTIAL REVERSAL NOTICE')
            ->assertSee($rev['reversal_reference'])
            ->assertSee('৳1,000.00')
            ->assertSee('One Thousand Taka Only.');
    }

    public function test_step2_store_bulk_store_and_bulk_students_store_return_unified_receipt_json_fields(): void
    {
        $student = $this->createStudent('UNI-JSON-01', '04');
        $leg1 = $this->createLegacyInvoice($student, $this->tuitionCat, '1000.00', 'April', 'INV-202604-9301');
        $leg2 = $this->createLegacyInvoice($student, $this->examCat, '500.00', 'April', 'INV-202604-9302');
        $sesInv = $this->createSessionInvoice($student);
        $leg3 = $this->createLegacyInvoice($student, $this->tuitionCat, '900.00', 'May', 'INV-202605-9303');

        $this->actingAs($this->adminUser);

        // 1. store() payment JSON includes receipt_no & receipt_url
        $singleRes = $this->postJson(route('fees.collection.store'), [
            'invoice_id' => $leg1->id,
            'pay_amount' => '1000.00',
            'payment_method' => 'Rocket',
            'payment_date' => '2026-12-25',
            'transaction_id' => 'RCK-SGL-1',
            'note' => 'Single checkout test',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertOk()
            ->assertJsonPath('success', true);
        $singleNo = (string) $singleRes->json('receipt_no');
        $this->assertNotEmpty($singleNo);
        $this->assertSame(route('fees.receipt.pos_print', $singleNo), $singleRes->json('receipt_url'));

        // 2. bulkStore() mixed JSON retains master_receipt_no AND adds receipt_no + receipt_url
        $bulkRes = $this->postJson(route('fees.collection.bulk_store'), [
            'invoice_ids' => [$leg2->id, $sesInv->id],
            'paying_amounts' => [$leg2->id => '500.00', $sesInv->id => '1000.00'],
            'payment_method' => 'Cash',
            'payment_date' => '2026-12-25',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertOk()
            ->assertJsonPath('success', true);
        $bulkNo = (string) $bulkRes->json('master_receipt_no');
        $this->assertNotEmpty($bulkNo);
        $this->assertSame($bulkNo, $bulkRes->json('receipt_no'));
        $this->assertSame(route('fees.receipt.pos_print', $bulkNo), $bulkRes->json('receipt_url'));

        // 3. bulkStudentsStore() JSON retains master_receipt_no AND adds receipt_no + receipt_url
        $classBulkRes = $this->postJson(route('fees.collection.bulk_students_store'), [
            'invoice_ids' => [$leg3->id],
            'paying_amounts' => [$leg3->id => '900.00'],
            'payment_method' => 'Rocket',
            'payment_date' => '2026-12-26',
            'transaction_id' => 'RCK-BLK-9',
            'note' => 'Bulk tab rocket test',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertOk()
            ->assertJsonPath('success', true);
        $classBulkNo = (string) $classBulkRes->json('master_receipt_no');
        $this->assertNotEmpty($classBulkNo);
        $this->assertSame($classBulkNo, $classBulkRes->json('receipt_no'));
        $this->assertSame(route('fees.receipt.pos_print', $classBulkNo), $classBulkRes->json('receipt_url'));
    }

    public function test_step2_unified_modal_rendering_apostrophe_safety_and_adjust_permission_gating(): void
    {
        $apostropheCat = FeeCategory::create([
            'name' => "Principal's Special Fee",
            'status' => 'Active',
            'user_id' => $this->superAdmin->id,
        ]);

        $student = $this->createStudent('UNI-UCM-01', '05');
        $this->createLegacyInvoice($student, $apostropheCat, '750.00', 'June', 'INV-202606-9401');
        $this->createSessionInvoice($student);

        // 1. Admin with fees.invoice.adjust sees UnifiedCollectionModal, Rocket, safe JSON registry, and NO legacy modals
        $adminHtml = $this->actingAs($this->adminUser)
            ->get(route('fees.collection.index', ['student_identity' => $student->student_identity]))
            ->assertOk()
            ->assertSee('id="unifiedCollectionModal"', false)
            ->assertSee('id="feeCheckoutInvoicesData"', false)
            ->assertSee('Pay Selected')
            ->assertSee('Rocket')
            ->assertSee('Transaction ID (Optional)')
            ->assertSee('Collection Note (Optional)')
            ->assertSee('canAdjustLegacyFee: true', false)
            ->assertSee('Principal\\u0027s Special Fee', false)
            ->assertDontSee('id="paymentModal"', false)
            ->assertDontSee('id="admissionPaymentModal"', false)
            ->assertDontSee('openPayModal(', false)
            ->assertDontSee('Confirm Bulk Payment')
            ->assertDontSee('FeeReceiptService', false)
            ->getContent();

        $this->assertStringContainsString('unifiedCollectionModalComponent()', $adminHtml);

        // 2. Deny fees.invoice.adjust explicitly -> inline discount inputs gated off in modal JS config & backend returns 403
        $viewPriv = Privilege::firstOrCreate(['slug' => 'fees.collection.view'], ['name' => 'View Fee Collection']);
        $collectPriv = Privilege::firstOrCreate(['slug' => 'fees.collection.collect'], ['name' => 'Collect Fees']);
        $grantDiscPriv = Privilege::firstOrCreate(['slug' => 'fees.discount.grant'], ['name' => 'Grant Admission Discount']);
        $adjustPriv = Privilege::firstOrCreate(['slug' => 'fees.invoice.adjust'], ['name' => 'Adjust Fee Invoices']);
        $restrictedAdmin = User::create([
            'name' => 'No-Adjust Cashier',
            'email' => 'uni_noadjust@macsschool.test',
            'password' => bcrypt('secret'),
        ]);
        $restrictedAdmin->assignRole(Role::where('slug', 'admin')->firstOrFail());
        foreach ([$viewPriv, $collectPriv, $grantDiscPriv] as $allowedPriv) {
            UserPrivilegeOverride::create([
                'user_id' => $restrictedAdmin->id,
                'privilege_id' => $allowedPriv->id,
                'effect' => UserPrivilegeOverride::EFFECT_ALLOW,
                'granted_by' => $this->superAdmin->id,
            ]);
        }
        UserPrivilegeOverride::create([
            'user_id' => $restrictedAdmin->id,
            'privilege_id' => $adjustPriv->id,
            'effect' => UserPrivilegeOverride::EFFECT_DENY,
            'granted_by' => $this->superAdmin->id,
        ]);

        $this->actingAs($restrictedAdmin)
            ->get(route('fees.collection.index', ['student_identity' => $student->student_identity]))
            ->assertOk()
            ->assertSee('canAdjustLegacyFee: false', false)
            ->assertSee('Inline discounts require invoice adjustment permission.');

        $legacyInv = FeeInvoice::where('invoice_no', 'INV-202606-9401')->firstOrFail();
        $this->actingAs($restrictedAdmin)
            ->postJson(route('fees.collection.store'), [
                'invoice_id' => $legacyInv->id,
                'discount_amount' => '100.00',
                'pay_amount' => '650.00',
                'payment_method' => 'Cash',
                'payment_date' => '2026-12-26',
            ])
            ->assertStatus(403);
    }

    public function test_step2_bulk_class_tab_renders_rocket_date_trx_note_and_idempotency_key(): void
    {
        $student = $this->createStudent('UNI-BLK-UI-01', '06');
        $this->createLegacyInvoice($student, $this->tuitionCat, '1000.00', 'February', 'INV-202602-9501');

        $bulkHtml = $this->actingAs($this->adminUser)
            ->get(route('fees.collection.index', [
                'mode' => 'bulk',
                'branch_id' => $this->jalalpurBranch->id,
                'session_year_id' => $this->session2026->id,
                'class_id' => $this->classOne->id,
                'fee_category_id' => $this->tuitionCat->id,
                'fee_month' => 'February',
            ]))
            ->assertOk()
            ->assertSee('Shared Payment Details')
            ->assertSee('Rocket')
            ->assertSee('name="payment_date"', false)
            ->assertSee('name="transaction_id"', false)
            ->assertSee('name="note"', false)
            ->assertSee('name="idempotency_key"', false)
            ->assertSee('submitBulkStudents', false)
            ->getContent();

        // Confirm zero native <input type="date"> elements exist anywhere in the rendered page
        $this->assertDoesNotMatchRegularExpression('/<input\b[^>]*type=["\']date["\']/i', $bulkHtml);
    }
}
