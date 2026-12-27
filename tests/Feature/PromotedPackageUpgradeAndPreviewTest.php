<?php

namespace Tests\Feature;

use App\Models\AdmissionFeeStructure;
use App\Models\AdmissionInvoiceHeadAllocation;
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
use App\Services\AdmissionFeeStructureService;
use App\Services\AdmissionInvoiceService;
use App\Services\PromotedSessionInvoiceService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class PromotedPackageUpgradeAndPreviewTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected Branch $branch;
    protected SessionYear $session2026;
    protected SessionYear $session2027;
    protected Classes $clsNine;
    protected Classes $clsTen;
    protected Section $secNine2026;
    protected Section $secTen2027;
    protected FeeCategory $monthlyCat;
    protected FeeCategory $sessionCat;
    protected FeeSetup $janMonthlySetup2027;
    protected AdmissionFeeStructureService $structureService;
    protected AdmissionInvoiceService $invoiceService;
    protected PromotedSessionInvoiceService $promotedService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->structureService = app(AdmissionFeeStructureService::class);
        $this->invoiceService = app(AdmissionInvoiceService::class);
        $this->promotedService = app(PromotedSessionInvoiceService::class);

        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin = User::create([
            'name'     => 'System Owner',
            'email'    => 'pkg_upgrade_super@macs.test',
            'password' => bcrypt('secret123'),
        ]);
        $this->superAdmin->roles()->syncWithoutDetaching([$superRole->id]);

        $this->branch = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->superAdmin->id]);
        $this->clsNine = Classes::create(['class_name' => 'Nine', 'user_id' => $this->superAdmin->id]);
        $this->clsTen = Classes::create(['class_name' => 'Ten', 'user_id' => $this->superAdmin->id]);

        $this->secNine2026 = Section::create([
            'section_name'    => 'A',
            'class_id'        => $this->clsNine->id,
            'session_year_id' => $this->session2026->id,
            'user_id'         => $this->superAdmin->id,
        ]);
        $this->secTen2027 = Section::create([
            'section_name'    => 'A',
            'class_id'        => $this->clsTen->id,
            'session_year_id' => $this->session2027->id,
            'user_id'         => $this->superAdmin->id,
        ]);

        $this->monthlyCat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->sessionCat = FeeCategory::create(['name' => 'Session Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);

        $this->janMonthlySetup2027 = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'fee_category_id' => $this->monthlyCat->id,
            'class_id'        => $this->clsTen->id,
            'session_year_id' => $this->session2027->id,
            'amount'          => 1120.00,
            'status'          => 'Active',
            'user_id'         => $this->superAdmin->id,
        ]);

        $this->actingAs($this->superAdmin);
    }

    protected function makePromotedStudent(int $roll, string $identity): Student
    {
        $student = Student::create([
            'user_id'          => $this->superAdmin->id,
            'branch_id'        => $this->branch->id,
            'session_year_id'  => $this->session2027->id,
            'class_id'         => $this->clsTen->id,
            'section_id'       => $this->secTen2027->id,
            'student_identity' => $identity,
            'student_name'     => "Student {$roll}",
            'father_name'      => "Father {$roll}",
            'father_mobile'    => '0171000' . str_pad((string) $roll, 4, '0', STR_PAD_LEFT),
            'mother_name'      => "Mother {$roll}",
            'mother_mobile'    => '0172000' . str_pad((string) $roll, 4, '0', STR_PAD_LEFT),
            'guardian_name'    => "Guardian {$roll}",
            'guardian_mobile'  => '0170000' . str_pad((string) $roll, 4, '0', STR_PAD_LEFT),
            'roll_number'      => $roll,
            'gender'                => 'Male',
            'dob'                   => '2011-01-01',
            'status'                => 'Active',
            'sms_status'            => 'active',
            'present_village'       => 'Jalalpur',
            'present_post_office'   => 'Jalalpur',
            'present_district'      => 'Pabna',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district'    => 'Pabna',
            'permanent_division'    => 'Rajshahi',
        ]);

        StudentAcademicHistory::create([
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->clsNine->id,
            'section_id'      => $this->secNine2026->id,
            'roll_number'     => $roll,
            'status'          => 'Promoted',
        ]);

        return $student;
    }

    protected function makePromotedStructure(string $status, string $tuitionAmt, string $sessionAmt): AdmissionFeeStructure
    {
        $total = bcadd($tuitionAmt, $sessionAmt, 2);

        return $this->structureService->createStructure([
            'branch_id'                => $this->branch->id,
            'class_id'                 => $this->clsTen->id,
            'session_year_id'          => null,
            'structure_type'           => AdmissionFeeStructure::TYPE_PROMOTED,
            'structure_name'           => 'Ten Session Fee',
            'status'                   => $status,
            'includes_monthly_tuition' => true,
            'tuition_month_number'     => 1,
            'total_amount'             => $total,
            'items'                    => [
                [
                    'fee_category_id' => $this->monthlyCat->id,
                    'head_name'       => 'Monthly Tuition Fee (January)',
                    'amount'          => $tuitionAmt,
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order'      => 10,
                ],
                [
                    'fee_category_id' => $this->sessionCat->id,
                    'head_name'       => 'Session Fee',
                    'amount'          => $sessionAmt,
                    'is_discountable' => true,
                    'is_tuition_head' => false,
                    'sort_order'      => 20,
                ],
            ],
        ], $this->superAdmin->id);
    }

    public function test_preview_never_shows_pending_label_when_all_promoted_students_already_have_package(): void
    {
        $s1 = $this->makePromotedStudent(1, '26120100001');
        $s2 = $this->makePromotedStudent(2, '26120100002');

        $v1 = $this->makePromotedStructure(AdmissionFeeStructureService::STATUS_ACTIVE, '1120.00', '2580.00');
        $this->invoiceService->generateForStudent($s1, ['structure_type' => AdmissionFeeStructure::TYPE_PROMOTED], $this->superAdmin->id);
        $this->invoiceService->generateForStudent($s2, ['structure_type' => AdmissionFeeStructure::TYPE_PROMOTED], $this->superAdmin->id);

        // Supersede v1 with active v2 (4200.00) via updateStructure (archives v1, creates v2)
        $v2 = $this->structureService->updateStructureWithVersioning($v1->id, [
            'structure_name'           => 'Ten Session Fee',
            'status'                   => AdmissionFeeStructureService::STATUS_ACTIVE,
            'includes_monthly_tuition' => true,
            'tuition_month_number'     => 1,
            'total_amount'             => '4200.00',
            'items'                    => [
                [
                    'fee_category_id' => $this->monthlyCat->id,
                    'head_name'       => 'Monthly Tuition Fee (January)',
                    'amount'          => '1120.00',
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order'      => 10,
                ],
                [
                    'fee_category_id' => $this->sessionCat->id,
                    'head_name'       => 'Session Fee',
                    'amount'          => '3080.00',
                    'is_discountable' => true,
                    'is_tuition_head' => false,
                    'sort_order'      => 20,
                ],
            ],
        ], $this->superAdmin->id);
        $this->assertSame(AdmissionFeeStructureService::STATUS_ARCHIVED, $v1->fresh()->status);
        $this->assertSame(2, $v2->version);

        $res = $this->getJson("/fees/admission-structures/{$v2->id}/promoted-invoices/preview?session_year_id={$this->session2027->id}")
            ->assertOk();

        $this->assertSame(2, $res->json('totals.eligible'));
        $this->assertSame(2, $res->json('totals.skipped_existing_package'));
        $this->assertSame(0, $res->json('totals.pending_count'));
        $this->assertSame('All Issued — Ten Session Fee (v2)', $res->json('rows.0.status'));
        $this->assertNotSame('Pending', $res->json('rows.0.status'));
        $this->assertSame($v2->id, $res->json('rows.0.structure_id'));

        // Also check fallback label when NO active promoted structure exists
        $v2->update(['status' => AdmissionFeeStructureService::STATUS_ARCHIVED]);
        $noStructPreview = $this->promotedService->preview($this->session2027, $this->branch->id, $this->clsTen->id);
        $this->assertSame('All Issued (No Active Structure)', $noStructPreview['rows'][0]['status']);
    }

    public function test_cancel_command_enforces_dry_run_active_guard_actor_check_and_protects_paid_partial_invoices(): void
    {
        $unpaidStudent = $this->makePromotedStudent(10, '26120100010');
        $paidStudent = $this->makePromotedStudent(11, '26120100011');
        $partialStudent = $this->makePromotedStudent(12, '26120100012');

        $v1 = $this->makePromotedStructure(AdmissionFeeStructureService::STATUS_ACTIVE, '1120.00', '2580.00');
        $unpaidInv = $this->invoiceService->generateForStudent($unpaidStudent, ['structure_type' => 'promoted'], $this->superAdmin->id)['invoice'];
        $paidInv = $this->invoiceService->generateForStudent($paidStudent, ['structure_type' => 'promoted'], $this->superAdmin->id)['invoice'];
        $partialInv = $this->invoiceService->generateForStudent($partialStudent, ['structure_type' => 'promoted'], $this->superAdmin->id)['invoice'];

        // Simulate Paid & Partial rows (with real FeePayment records)
        $paidInv->update(['status' => 'Paid', 'paid_amount' => '3700.00', 'due_amount' => '0.00']);
        FeePayment::create([
            'fee_invoice_id' => $paidInv->id,
            'student_id'     => $paidStudent->id,
            'branch_id'      => $this->branch->id,
            'receipt_no'     => 'REC-TEST-PAID-1',
            'paid_amount'    => '3700.00',
            'payment_method' => 'Cash',
            'payment_date'   => '2026-12-27',
            'collected_by'   => $this->superAdmin->id,
            'status'         => 'Active',
        ]);

        $partialInv->update(['status' => 'Partial', 'paid_amount' => '500.00', 'due_amount' => '3200.00']);
        FeePayment::create([
            'fee_invoice_id' => $partialInv->id,
            'student_id'     => $partialStudent->id,
            'branch_id'      => $this->branch->id,
            'receipt_no'     => 'REC-TEST-PART-1',
            'paid_amount'    => '500.00',
            'payment_method' => 'Cash',
            'payment_date'   => '2026-12-27',
            'collected_by'   => $this->superAdmin->id,
            'status'         => 'Active',
        ]);

        // 1. Active structure blocked without --allow-active
        $this->assertSame(1, Artisan::call('fees:cancel-unpaid-promoted-package', [
            'structure_id' => $v1->id,
            '--actor'      => $this->superAdmin->id,
        ]));

        // 2. Invalid actor blocked
        $this->assertSame(1, Artisan::call('fees:cancel-unpaid-promoted-package', [
            'structure_id'   => $v1->id,
            '--actor'        => 999999,
            '--allow-active' => true,
        ]));

        // 3. Dry-run with --allow-active succeeds and makes ZERO DB writes
        $logCountBefore = FeeAdjustmentLog::count();
        $this->assertSame(0, Artisan::call('fees:cancel-unpaid-promoted-package', [
            'structure_id'   => $v1->id,
            '--actor'        => $this->superAdmin->id,
            '--allow-active' => true,
        ]));
        $this->assertSame('Unpaid', $unpaidInv->fresh()->status);
        $this->assertSame('Paid', $paidInv->fresh()->status);
        $this->assertSame('Partial', $partialInv->fresh()->status);
        $this->assertSame($logCountBefore, FeeAdjustmentLog::count());

        // 4. --commit without --reason is blocked
        $this->assertSame(1, Artisan::call('fees:cancel-unpaid-promoted-package', [
            'structure_id'   => $v1->id,
            '--actor'        => $this->superAdmin->id,
            '--allow-active' => true,
            '--commit'       => true,
        ]));

        // 5. --commit cancels ONLY the unpaid invoice and protects Paid & Partial strictly
        $this->assertSame(0, Artisan::call('fees:cancel-unpaid-promoted-package', [
            'structure_id'   => $v1->id,
            '--actor'        => $this->superAdmin->id,
            '--allow-active' => true,
            '--reason'       => 'Test safe partial protection',
            '--commit'       => true,
        ]));

        $this->assertSame('Cancelled', $unpaidInv->fresh()->status);
        $this->assertSame('0.00', number_format((float) $unpaidInv->fresh()->due_amount, 2, '.', ''));
        $this->assertSame('Paid', $paidInv->fresh()->status);
        $this->assertSame('Partial', $partialInv->fresh()->status);
        $this->assertSame($logCountBefore + 1, FeeAdjustmentLog::count());
    }

    public function test_full_v1_to_v2_upgrade_preserves_head_allocations_jan_cancelled_rows_and_issues_v2_invoices(): void
    {
        $s1 = $this->makePromotedStudent(21, '26120100021');
        $s2 = $this->makePromotedStudent(22, '26120100022');

        // Seed standalone Unpaid January monthly invoices (auto-cancelled when v1 issues)
        $jan1 = FeeInvoice::create([
            'invoice_no'           => 'INV-202701-9001',
            'student_id'           => $s1->id,
            'branch_id'            => $this->branch->id,
            'session_year_id'      => $this->session2027->id,
            'branch_name_snapshot' => $this->branch->branch_name,
            'fee_setup_id'         => $this->janMonthlySetup2027->id,
            'amount'               => '1120.00',
            'discount'             => '0.00',
            'net_amount'           => '1120.00',
            'paid_amount'          => '0.00',
            'due_amount'           => '1120.00',
            'status'               => 'Unpaid',
            'due_date'             => '2027-01-10',
            'user_id'              => $this->superAdmin->id,
        ]);
        $jan2 = FeeInvoice::create([
            'invoice_no'           => 'INV-202701-9002',
            'student_id'           => $s2->id,
            'branch_id'            => $this->branch->id,
            'session_year_id'      => $this->session2027->id,
            'branch_name_snapshot' => $this->branch->branch_name,
            'fee_setup_id'         => $this->janMonthlySetup2027->id,
            'amount'               => '1120.00',
            'discount'             => '0.00',
            'net_amount'           => '1120.00',
            'paid_amount'          => '0.00',
            'due_amount'           => '1120.00',
            'status'               => 'Unpaid',
            'due_date'             => '2027-01-10',
            'user_id'              => $this->superAdmin->id,
        ]);

        // Create v1 (3700.00) and generate invoices (auto-cancels Jan invoices)
        $v1 = $this->makePromotedStructure(AdmissionFeeStructureService::STATUS_ACTIVE, '1120.00', '2580.00');
        $v1Inv1 = $this->invoiceService->generateForStudent($s1, ['structure_type' => 'promoted'], $this->superAdmin->id)['invoice'];
        $v1Inv2 = $this->invoiceService->generateForStudent($s2, ['structure_type' => 'promoted'], $this->superAdmin->id)['invoice'];

        $this->assertSame('Cancelled', $jan1->fresh()->status);
        $this->assertSame('Cancelled', $jan2->fresh()->status);
        $v1HeadCountBefore = AdmissionInvoiceHeadAllocation::whereIn('fee_invoice_id', [$v1Inv1->id, $v1Inv2->id])->count();
        $this->assertSame(4, $v1HeadCountBefore);

        // Create & activate v2 (4200.00) via updateStructure — automatically archives v1
        $v2 = $this->structureService->updateStructureWithVersioning($v1->id, [
            'structure_name'           => 'Ten Session Fee',
            'status'                   => AdmissionFeeStructureService::STATUS_ACTIVE,
            'includes_monthly_tuition' => true,
            'tuition_month_number'     => 1,
            'total_amount'             => '4200.00',
            'items'                    => [
                [
                    'fee_category_id' => $this->monthlyCat->id,
                    'head_name'       => 'Monthly Tuition Fee (January)',
                    'amount'          => '1120.00',
                    'is_discountable' => false,
                    'is_tuition_head' => true,
                    'sort_order'      => 10,
                ],
                [
                    'fee_category_id' => $this->sessionCat->id,
                    'head_name'       => 'Session Fee',
                    'amount'          => '3080.00',
                    'is_discountable' => true,
                    'is_tuition_head' => false,
                    'sort_order'      => 20,
                ],
            ],
        ], $this->superAdmin->id);
        $this->assertSame(AdmissionFeeStructureService::STATUS_ARCHIVED, $v1->fresh()->status);

        // Run cancel command on archived v1 with --commit
        $logsBefore = FeeAdjustmentLog::count();
        $this->assertSame(0, Artisan::call('fees:cancel-unpaid-promoted-package', [
            'structure_id' => $v1->id,
            '--reason'       => 'Upgrading unpaid Class Ten v1 to v2 (4200)',
            '--actor'        => $this->superAdmin->id,
            '--commit'       => true,
        ]));

        // Verify v1 rows cancelled, due zeroed, head allocations intact, audit logs created
        $this->assertSame('Cancelled', $v1Inv1->fresh()->status);
        $this->assertSame('Cancelled', $v1Inv2->fresh()->status);
        $this->assertSame('0.00', number_format((float) $v1Inv1->fresh()->due_amount, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $v1Inv2->fresh()->due_amount, 2, '.', ''));
        $this->assertSame(4, AdmissionInvoiceHeadAllocation::whereIn('fee_invoice_id', [$v1Inv1->id, $v1Inv2->id])->count());
        $this->assertSame($logsBefore + 2, FeeAdjustmentLog::count());

        // Re-running --commit is 100% idempotent
        $this->assertSame(0, Artisan::call('fees:cancel-unpaid-promoted-package', [
            'structure_id' => $v1->id,
            '--reason'       => 'Idempotent re-run',
            '--actor'        => $this->superAdmin->id,
            '--commit'       => true,
        ]));
        $this->assertSame($logsBefore + 2, FeeAdjustmentLog::count());

        // Preview v2 now shows HAS PKG = 0, PENDING = 2, FULL = 2, projected = 8400.00
        $preview = $this->promotedService->preview($this->session2027, $this->branch->id, $this->clsTen->id, $v2->id);
        $this->assertSame(2, $preview['totals']['eligible']);
        $this->assertSame(0, $preview['totals']['skipped_existing_package']);
        $this->assertSame(2, $preview['totals']['pending_count']);
        $this->assertSame(2, $preview['totals']['will_issue_full']);
        $this->assertSame('8400.00', $preview['totals']['expected_gross_total']);
        $this->assertSame('Ten Session Fee (v2)', $preview['rows'][0]['status']);

        // Confirm & generate v2 invoices via PromotedSessionInvoiceService
        $gen = $this->promotedService->generate($this->session2027, $this->superAdmin->id, $this->branch->id, $this->clsTen->id, $v2->id);
        $this->assertSame(2, $gen['committed']);
        $this->assertSame(0, $gen['failed']);

        $v2Invoices = FeeInvoice::with('admissionHeadAllocations')
            ->where('admission_fee_structure_id', $v2->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $v2Invoices);
        foreach ($v2Invoices as $inv) {
            $this->assertStringEndsWith('-V2', (string) $inv->invoice_no);
            $this->assertSame('Unpaid', $inv->status);
            $this->assertSame('4200.00', number_format((float) $inv->net_amount, 2, '.', ''));
            $this->assertSame('4200.00', number_format((float) $inv->due_amount, 2, '.', ''));
            $this->assertTrue($inv->admissionHeadAllocations->contains('is_tuition_head', true));
        }

        // Pre-existing cancelled standalone January invoices remain untouched
        $this->assertSame('Cancelled', $jan1->fresh()->status);
        $this->assertSame('Cancelled', $jan2->fresh()->status);
    }
}
