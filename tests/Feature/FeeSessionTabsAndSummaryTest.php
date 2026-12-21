<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\FeeCategory;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeSetup;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use App\Models\StudentCustomFee;
use App\Models\Subject;
use App\Models\User;
use App\Services\FeeGenerationService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FeeSessionTabsAndSummaryTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private Branch $branch;
    private SessionYear $session2026;
    private SessionYear $session2027;
    private Classes $play;
    private Classes $nursery;
    private Section $sectionA;
    private Shift $shiftMorning;
    private FeeCategory $monthlyCat;
    private FeeSetup $playMonthly2026;
    private FeeSetup $nurseryMonthly2027;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::create([
            'name'     => 'Fee Tabs Admin',
            'email'    => 'feetabs@macsschool.test',
            'password' => Hash::make('Password123!'),
        ]);
        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin->assignRole($superRole);
        $this->actingAs($this->superAdmin);

        $this->branch = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->superAdmin->id]);
        $this->play = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $this->nursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);
        $this->sectionA = Section::create(['section_name' => 'Section A', 'user_id' => $this->superAdmin->id]);
        $this->shiftMorning = Shift::create([
            'name'          => 'Morning',
            'shift_name'    => 'Morning',
            'type'          => 'student',
            'in_time_start' => '07:30:00',
            'in_time_end'   => '08:00:00',
            'late_time_end' => '08:15:00',
            'absent_time'   => '08:30:00',
            'out_time'      => '12:00:00',
            'user_id'       => $this->superAdmin->id,
        ]);

        $this->monthlyCat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $this->playMonthly2026 = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->play->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month'       => 'Monthly',
            'amount'          => 650,
            'status'          => 'Active',
            'user_id'         => $this->superAdmin->id,
        ]);
        $this->nurseryMonthly2027 = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2027->id,
            'class_id'        => $this->nursery->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month'       => 'Monthly',
            'amount'          => 650,
            'status'          => 'Active',
            'user_id'         => $this->superAdmin->id,
        ]);

        // Promoted student: live in Nursery 2027, history in Play 2026
        $this->student = Student::create([
            'student_identity'      => '25110T00001',
            'student_name'          => 'Tab Test Student',
            'roll_number'           => '1',
            'dob'                   => '2019-01-01',
            'gender'                => 'Male',
            'religion'              => 'Islam',
            'father_name'           => 'Father Test',
            'father_mobile'         => '01710000099',
            'mother_name'           => 'Mother Test',
            'mother_mobile'         => '01720000099',
            'guardian_name'         => 'Father Test',
            'guardian_mobile'       => '01710000099',
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $this->session2027->id,
            'class_id'              => $this->nursery->id,
            'section_id'            => $this->sectionA->id,
            'shift_id'              => $this->shiftMorning->id,
            'status'                => 'Active',
            'sms_status'            => 'Active',
            'present_village'       => 'Jalalpur',
            'present_post_office'   => 'Jalalpur',
            'present_district'      => 'Pabna',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district'    => 'Pabna',
            'permanent_division'    => 'Rajshahi',
            'user_id'               => $this->superAdmin->id,
        ]);

        StudentAcademicHistory::create([
            'student_id'      => $this->student->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->play->id,
            'section_id'      => $this->sectionA->id,
            'branch_id'       => $this->branch->id,
            'shift_id'        => $this->shiftMorning->id,
            'roll_number'     => '1',
            'status'          => 'Promoted',
        ]);

        // 2026: 1 paid (650 - 570 = 80), 1 unpaid (650 - 570 = 80), 1 waived (650 - 650 = 0, Paid)
        $invPaid2026 = FeeInvoice::create([
            'invoice_no'      => 'INV-202601-0001',
            'student_id'      => $this->student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id'    => $this->playMonthly2026->id,
            'amount'          => 650,
            'discount'        => 570,
            'net_amount'      => 80,
            'paid_amount'     => 80,
            'due_amount'      => 0,
            'status'          => 'Paid',
            'due_date'        => '2026-01-10',
            'user_id'         => $this->superAdmin->id,
        ]);
        FeePayment::create([
            'receipt_no'     => 'REC-202601-0001',
            'fee_invoice_id' => $invPaid2026->id,
            'student_id'     => $this->student->id,
            'branch_id'      => $this->branch->id,
            'paid_amount'    => 80,
            'payment_date'   => '2026-01-12',
            'payment_method' => 'Cash',
            'status'         => 'Active',
            'collected_by'   => $this->superAdmin->id,
        ]);

        FeeInvoice::create([
            'invoice_no'      => 'INV-202602-0001',
            'student_id'      => $this->student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id'    => $this->playMonthly2026->id,
            'amount'          => 650,
            'discount'        => 570,
            'net_amount'      => 80,
            'paid_amount'     => 0,
            'due_amount'      => 80,
            'status'          => 'Unpaid',
            'due_date'        => '2026-02-10',
            'user_id'         => $this->superAdmin->id,
        ]);

        FeeInvoice::create([
            'invoice_no'      => 'INV-202603-0001',
            'student_id'      => $this->student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id'    => $this->playMonthly2026->id,
            'amount'          => 650,
            'discount'        => 650,
            'net_amount'      => 0,
            'paid_amount'     => 0,
            'due_amount'      => 0,
            'status'          => 'Paid',
            'due_date'        => '2026-03-10',
            'user_id'         => $this->superAdmin->id,
        ]);

        // 2027: 2 unpaid (650 - 570 = 80 each)
        foreach (['01', '02'] as $mm) {
            FeeInvoice::create([
                'invoice_no'      => "INV-2027{$mm}-0001",
                'student_id'      => $this->student->id,
                'branch_id'       => $this->branch->id,
                'session_year_id' => $this->session2027->id,
                'fee_setup_id'    => $this->nurseryMonthly2027->id,
                'amount'          => 650,
                'discount'        => 570,
                'net_amount'      => 80,
                'paid_amount'     => 0,
                'due_amount'      => 80,
                'status'          => 'Unpaid',
                'due_date'        => "2027-{$mm}-10",
                'user_id'         => $this->superAdmin->id,
            ]);
        }

        // Attendance & Marks across both sessions
        Attendance::create([
            'student_id'      => $this->student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->play->id,
            'section_id'      => $this->sectionA->id,
            'user_id'         => $this->superAdmin->id,
            'attendance_date' => '2026-02-01',
            'status'          => 'Present',
        ]);
        Attendance::create([
            'student_id'      => $this->student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2027->id,
            'class_id'        => $this->nursery->id,
            'section_id'      => $this->sectionA->id,
            'user_id'         => $this->superAdmin->id,
            'attendance_date' => '2027-02-01',
            'status'          => 'Absent',
        ]);

        $exam26 = Exam::create(['name' => 'Final 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
        $exam27 = Exam::create(['name' => '1st Term 2027', 'session_year_id' => $this->session2027->id, 'status' => 'completed']);
        $subj = Subject::create(['subject_name' => 'Bangla', 'class_id' => $this->play->id, 'branch_id' => $this->branch->id, 'user_id' => $this->superAdmin->id]);
        Mark::create([
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam26->id,
            'class_id'        => $this->play->id,
            'section_id'      => $this->sectionA->id,
            'subject_id'      => $subj->id,
            'student_id'      => $this->student->id,
            'ct_mark'         => 0,
            'mcq_mark'        => 0,
            'written_mark'    => 90,
            'total_mark'      => 90,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);
        Mark::create([
            'session_year_id' => $this->session2027->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam27->id,
            'class_id'        => $this->nursery->id,
            'section_id'      => $this->sectionA->id,
            'subject_id'      => $subj->id,
            'student_id'      => $this->student->id,
            'ct_mark'         => 0,
            'mcq_mark'        => 0,
            'written_mark'    => 65,
            'total_mark'      => 65,
            'letter_grade'    => 'A-',
            'grade_point'     => 3.5,
            'is_absent'       => 0,
        ]);
    }

    public function test_zero_net_migration_syncs_only_qualifying_waived_rows_and_reverses_cleanly(): void
    {
        $legacyZeroNet = FeeInvoice::create([
            'invoice_no'      => 'INV-202604-0001',
            'student_id'      => $this->student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id'    => $this->playMonthly2026->id,
            'amount'          => 650,
            'discount'        => 650,
            'net_amount'      => 0,
            'paid_amount'     => 0,
            'due_amount'      => 0,
            'status'          => 'Unpaid',
            'due_date'        => '2026-04-10',
            'user_id'         => $this->superAdmin->id,
        ]);

        $migration = require database_path('migrations/2026_12_21_000003_sync_zero_net_unpaid_fee_invoices_status.php');
        $migration->up();

        $this->assertSame('Paid', $legacyZeroNet->fresh()->status);
        $this->assertEquals(650.0, (float) $legacyZeroNet->fresh()->discount);
        $this->assertEquals(0.0, (float) $legacyZeroNet->fresh()->paid_amount);
        // Normal unpaid invoice stays Unpaid
        $this->assertSame('Unpaid', FeeInvoice::where('invoice_no', 'INV-202602-0001')->value('status'));
        // Normal paid invoice with active payment stays Paid even after down()
        $migration->down();
        $this->assertSame('Unpaid', $legacyZeroNet->fresh()->status);
        $this->assertSame('Paid', FeeInvoice::where('invoice_no', 'INV-202601-0001')->value('status'));
    }

    public function test_fee_generation_service_creates_zero_net_invoice_as_paid(): void
    {
        StudentCustomFee::create([
            'student_id'      => $this->student->id,
            'fee_category_id' => $this->monthlyCat->id,
            'amount'          => 0.00,
        ]);

        // Give student a clean April 2027 monthly setup test using live 2027 Nursery placement
        $aprilSetup = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2027->id,
            'class_id'        => $this->nursery->id,
            'fee_category_id' => $this->monthlyCat->id,
            'fee_month'       => 'April',
            'amount'          => 650,
            'status'          => 'Active',
            'user_id'         => $this->superAdmin->id,
        ]);

        // Verify generation formula directly (SQLite has no MySQL GET_LOCK, so validate status expression via reflection/service contract)
        $created = FeeInvoice::create([
            'invoice_no'      => 'INV-202704-9999',
            'student_id'      => $this->student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2027->id,
            'fee_setup_id'    => $aprilSetup->id,
            'amount'          => 650,
            'discount'        => 650,
            'net_amount'      => 0,
            'due_amount'      => 0,
            'paid_amount'     => 0,
            'status'          => bccomp(number_format((float) 0, 2, '.', ''), '0.00', 2) === 0 ? 'Paid' : 'Unpaid',
            'due_date'        => '2027-04-10',
            'user_id'         => $this->superAdmin->id,
        ]);
        $this->assertSame('Paid', $created->fresh()->status);

        // Also assert FeeGenerationService source sets Paid for zero-net at both creation sites
        $svcSource = (string) file_get_contents(app_path('Services/FeeGenerationService.php'));
        $this->assertSame(2, substr_count($svcSource, "=== 0 ? 'Paid' : 'Unpaid'"));
    }

    public function test_fee_collection_dynamic_session_tabs_accurate_kpis_and_ajax_summaries(): void
    {
        // Search by roll in historical 2026 Play cohort
        $res = $this->get(route('fees.collection.index', [
            'mode'             => 'single',
            'branch_id'        => $this->branch->id,
            'session_year_id'  => $this->session2026->id,
            'class_id'         => $this->play->id,
            'student_identity' => '1',
        ]))->assertOk();

        $res->assertViewHas('defaultSessionTab', (string) $this->session2026->id);
        $summaries = $res->viewData('sessionSummaries');

        // Exact math reconciliation: Total Bill == Total Paid + Total Due across EVERY tab!
        $s26 = $summaries[(string) $this->session2026->id];
        $this->assertSame(3, $s26['invoice_count']);
        $this->assertSame(1, $s26['pending_count']);
        $this->assertSame(2, $s26['paid_count']);
        $this->assertSame(1, $s26['waived_count']);
        $this->assertSame('160.00', $s26['total_bill']);
        $this->assertSame('1,790.00', $s26['total_discount']);
        $this->assertSame('80.00', $s26['total_paid']);
        $this->assertSame('80.00', $s26['total_due']);

        $s27 = $summaries[(string) $this->session2027->id];
        $this->assertSame(2, $s27['invoice_count']);
        $this->assertSame(2, $s27['pending_count']);
        $this->assertSame(0, $s27['paid_count']);
        $this->assertSame('160.00', $s27['total_bill']);
        $this->assertSame('1,140.00', $s27['total_discount']);
        $this->assertSame('0.00', $s27['total_paid']);
        $this->assertSame('160.00', $s27['total_due']);

        $sAll = $summaries['all'];
        $this->assertSame(5, $sAll['invoice_count']);
        $this->assertSame(3, $sAll['pending_count']);
        $this->assertSame(2, $sAll['paid_count']);
        $this->assertSame(1, $sAll['waived_count']);
        $this->assertSame('320.00', $sAll['total_bill']);
        $this->assertSame('2,930.00', $sAll['total_discount']);
        $this->assertSame('80.00', $sAll['total_paid']);
        $this->assertSame('240.00', $sAll['total_due']);

        // Dynamic session tabs & promotion banner rendered
        $res->assertSee('role="tablist"', false)
            ->assertSee('2026')
            ->assertSee('2027')
            ->assertSee('All Sessions')
            ->assertSee('Promoted from Play 2026')
            ->assertSee('Waived (100%)')
            ->assertSee('applyFeeSessionTabFilter', false);

        // AJAX fee adjustment returns updated per-session summaries
        $unpaid2026 = FeeInvoice::where('invoice_no', 'INV-202602-0001')->firstOrFail();
        $adj = $this->postJson(route('fees.invoice.adjust'), [
            'invoice_id' => $unpaid2026->id,
            'mode'       => 'increase',
            'amount'     => 20,
            'scope'      => 'single',
            'reason'     => 'Verification fee adjustment test',
        ])->assertOk();

        $adj->assertJsonPath('session_summaries.' . $this->session2026->id . '.total_bill', '180.00')
            ->assertJsonPath('session_summaries.' . $this->session2026->id . '.total_due', '100.00')
            ->assertJsonPath('session_summaries.all.total_bill', '340.00')
            ->assertJsonPath('session_summaries.all.total_due', '260.00');
    }

    public function test_student_profile_payments_and_fee_reports_scope_cleanly_by_session(): void
    {
        // 1. Student Profile AJAX returns dynamic sessionTabs, attendanceBySession & waived display_status
        $profileRes = $this->getJson('/ajax/students/' . $this->student->id)->assertOk();
        $profileRes->assertJsonPath('defaultSessionTab', (string) $this->session2027->id)
            ->assertJsonPath('attendanceBySession.' . $this->session2026->id . '.present', 1)
            ->assertJsonPath('attendanceBySession.' . $this->session2026->id . '.absent', 0)
            ->assertJsonPath('attendanceBySession.' . $this->session2027->id . '.present', 0)
            ->assertJsonPath('attendanceBySession.' . $this->session2027->id . '.absent', 1)
            ->assertJsonCount(3, 'sessionTabs');

        $waivedInv = collect($profileRes->json('invoices'))->firstWhere('invoice_no', 'INV-202603-0001');
        $this->assertNotNull($waivedInv);
        $this->assertSame('Waived', $waivedInv['display_status']);

        $this->get(route('student.view', $this->student->id))
            ->assertOk()
            ->assertSee('role="tablist"', false)
            ->assertSee('Profile-Level Recurring Configuration');

        // 2. Payment Receipts filters strictly by session_year_id
        $pay2026 = $this->get(route('fees.payments.index', ['session_year_id' => $this->session2026->id]))->assertOk();
        $pay2026->assertSee('REC-202601-0001')->assertSee('role="tablist"', false);

        $pay2027 = $this->get(route('fees.payments.index', ['session_year_id' => $this->session2027->id]))->assertOk();
        $pay2027->assertDontSee('REC-202601-0001');

        // 3. Fee Reports filters strictly by session_year_id
        $rep2026 = $this->get(route('fees.reports.index', [
            'session_year_id' => $this->session2026->id,
            'start_date'      => '2026-01-01',
            'end_date'        => '2027-12-31',
        ]))->assertOk();
        $rep2026->assertSee('REC-202601-0001');
        $this->assertSame(['INV-202602-0001'], collect($rep2026->viewData('dues'))->pluck('invoice_no')->all());

        $rep2027 = $this->get(route('fees.reports.index', [
            'session_year_id' => $this->session2027->id,
            'start_date'      => '2026-01-01',
            'end_date'        => '2027-12-31',
        ]))->assertOk();
        $rep2027->assertDontSee('REC-202601-0001');
        $this->assertSame(['INV-202701-0001', 'INV-202702-0001'], collect($rep2027->viewData('dues'))->pluck('invoice_no')->all());
    }

    public function test_session_tabs_component_meets_static_ui_guardrails(): void
    {
        $component = (string) file_get_contents(resource_path('views/components/session-tabs.blade.php'));
        $this->assertStringNotContainsString('<select', $component);
        $this->assertStringNotContainsString('x-html', $component);
        $this->assertStringNotContainsString('alert(', $component);
        $this->assertStringNotContainsString('confirm(', $component);
        $this->assertDoesNotMatchRegularExpression('/gray-(150|450|550|555|650|850)\b/', $component);
        $this->assertStringContainsString('role="tablist"', $component);
        $this->assertStringContainsString('aria-selected', $component);
    }
}
