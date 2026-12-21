<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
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
use App\Models\Subject;
use App\Models\User;
use App\Services\Results\AcademicProgressReportService;
use App\Services\Results\CombinedTabulationService;
use App\Services\Students\StudentCohortResolver;
use App\Services\Students\StudentPromotionService;
use App\Services\Website\WebResultPublishService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HistoricalSessionVisibilityTest extends TestCase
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
    private Exam $exam1;
    private Exam $exam2;
    private Exam $examAnnual;
    private Subject $bangla;
    private FeeCategory $tuitionCat;
    private FeeSetup $playTuition2026;

    /** @var list<Student> */
    private array $passedStudents = [];
    private Student $failedStudent;

    protected function setUp(): void
    {
        parent::setUp();
        StudentCohortResolver::resetSchemaCache();

        $this->superAdmin = User::create([
            'name'     => 'Hist Super Admin',
            'email'    => 'hist_super@macsschool.test',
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
            'name'          => 'Morning Student',
            'shift_name'    => 'Morning Student',
            'type'          => 'student',
            'in_time_start' => '07:30:00',
            'in_time_end'   => '08:00:00',
            'late_time_end' => '08:15:00',
            'absent_time'   => '08:30:00',
            'out_time'      => '12:00:00',
            'user_id'       => $this->superAdmin->id,
        ]);

        $this->exam1 = Exam::create(['name' => '1st Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
        $this->exam2 = Exam::create(['name' => '2nd Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
        $this->examAnnual = Exam::create(['name' => 'Annual Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);

        $this->bangla = Subject::create([
            'subject_name' => 'Bangla',
            'class_id'     => $this->play->id,
            'branch_id'    => $this->branch->id,
            'user_id'      => $this->superAdmin->id,
        ]);

        ExamSchedule::create([
            'branch_id'     => $this->branch->id,
            'exam_id'       => null,
            'class_id'      => $this->play->id,
            'subject_id'    => $this->bangla->id,
            'full_marks'    => 100,
            'pass_marks'    => 33,
            'ct_marks'      => 0,
            'written_marks' => 100,
            'mcq_marks'     => 0,
        ]);

        $this->tuitionCat = FeeCategory::create([
            'name'    => 'Monthly Tuition',
            'status'  => 'Active',
            'user_id' => $this->superAdmin->id,
        ]);

        $this->playTuition2026 = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->play->id,
            'fee_category_id' => $this->tuitionCat->id,
            'fee_month'       => 'January',
            'amount'          => 500,
            'user_id'         => $this->superAdmin->id,
        ]);

        // Seed 4 Play 2026 students: 3 pass (to be promoted) + 1 fails (stays in Play 2026)
        $this->passedStudents = [
            $this->seedStudentWith2026Data('10', 'Alpha Pass', 92, true),
            $this->seedStudentWith2026Data('11', 'Beta Pass', 84, false),
            $this->seedStudentWith2026Data('12', 'Gamma Pass', 76, true),
        ];
        $this->failedStudent = $this->seedStudentWith2026Data('13', 'Delta Retain', 20, false);

        // Promote ONLY the 3 passed students from Play 2026 -> Nursery 2027 (rolls 1, 2, 3)
        app(StudentPromotionService::class)->executePromotion([
            'action'       => 'promote',
            'from_branch'  => $this->branch->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->play->id,
            'result_basis' => 'combined',
            'to_branch'    => $this->branch->id,
            'to_session'   => $this->session2027->id,
            'to_class'     => $this->nursery->id,
            'to_section'   => $this->sectionA->id,
            'to_shift'     => $this->shiftMorning->id,
            'items'        => [
                ['student_id' => $this->passedStudents[0]->id, 'new_roll' => '1'],
                ['student_id' => $this->passedStudents[1]->id, 'new_roll' => '2'],
                ['student_id' => $this->passedStudents[2]->id, 'new_roll' => '3'],
            ],
        ], $this->superAdmin->id);
    }

    private function seedStudentWith2026Data(string $roll, string $name, float $mark, bool $paidInvoice): Student
    {
        static $seq = 500;
        $seq++;

        $student = Student::create([
            'student_identity'      => sprintf('26HS%05d', $seq),
            'student_name'          => $name,
            'roll_number'           => $roll,
            'dob'                   => '2018-01-01',
            'gender'                => 'Male',
            'religion'              => 'Islam',
            'father_name'           => 'Father ' . $name,
            'father_mobile'         => '01710000001',
            'mother_name'           => 'Mother ' . $name,
            'mother_mobile'         => '01720000001',
            'guardian_name'         => 'Father ' . $name,
            'guardian_mobile'       => '01710000001',
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $this->session2026->id,
            'class_id'              => $this->play->id,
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

        foreach ([$this->exam1, $this->exam2, $this->examAnnual] as $exam) {
            Mark::create([
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'exam_id'         => $exam->id,
                'class_id'        => $this->play->id,
                'section_id'      => $this->sectionA->id,
                'subject_id'      => $this->bangla->id,
                'student_id'      => $student->id,
                'ct_mark'         => 0,
                'mcq_mark'        => 0,
                'written_mark'    => $mark,
                'total_mark'      => $mark,
                'letter_grade'    => $mark >= 80 ? 'A+' : ($mark >= 70 ? 'A' : 'F'),
                'grade_point'     => $mark >= 80 ? 5.0 : ($mark >= 70 ? 4.0 : 0.0),
                'is_absent'       => 0,
            ]);
        }

        Attendance::create([
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->play->id,
            'section_id'      => $this->sectionA->id,
            'user_id'         => $this->superAdmin->id,
            'attendance_date' => '2026-03-10',
            'status'          => 'Present',
        ]);

        $inv = FeeInvoice::create([
            'invoice_no'      => 'INV-202601-' . $seq,
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->session2026->id,
            'fee_setup_id'    => $this->playTuition2026->id,
            'amount'          => 500,
            'discount'        => 0,
            'net_amount'      => 500,
            'paid_amount'     => $paidInvoice ? 500 : 0,
            'due_amount'      => $paidInvoice ? 0 : 500,
            'status'          => $paidInvoice ? 'Paid' : 'Unpaid',
            'due_date'        => '2026-01-15',
            'user_id'         => $this->superAdmin->id,
        ]);

        if ($paidInvoice) {
            FeePayment::create([
                'receipt_no'     => 'REC-202601-' . $seq,
                'fee_invoice_id' => $inv->id,
                'student_id'     => $student->id,
                'branch_id'      => $this->branch->id,
                'paid_amount'    => 500,
                'payment_date'   => '2026-01-12',
                'payment_method' => 'Cash',
                'status'         => 'Active',
                'collected_by'   => $this->superAdmin->id,
            ]);
        }

        return $student;
    }

    public function test_students_directory_profile_and_history_metadata_after_partial_promotion(): void
    {
        // Promotion saved branch_id & shift_id into student_academic_histories
        $hist = StudentAcademicHistory::where('student_id', $this->passedStudents[0]->id)->firstOrFail();
        $this->assertSame($this->branch->id, (int) $hist->branch_id);
        $this->assertSame($this->shiftMorning->id, (int) $hist->shift_id);

        // Unique constraint blocks duplicate (student_id, session_year_id, class_id) at DB level too
        $this->expectException(QueryException::class);
        StudentAcademicHistory::create([
            'student_id'      => $this->passedStudents[0]->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->play->id,
            'section_id'      => $this->sectionA->id,
            'branch_id'       => $this->branch->id,
            'shift_id'        => $this->shiftMorning->id,
            'roll_number'     => '10',
            'status'          => 'Promoted',
        ]);
    }

    public function test_directory_profile_tabulation_merit_denominator_and_no_live_mutation(): void
    {
        // 1. Students Directory: 2026 Play shows ALL 4 students with 2026 rolls & historical metadata
        $dir2026 = $this->getJson(route('ajax.students.index', [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->play->id,
        ]))->assertOk();

        $rows2026 = collect($dir2026->json('studentData.data'));
        $this->assertCount(4, $rows2026);
        $this->assertSame(['10', '11', '12', '13'], $rows2026->pluck('roll_number')->all());
        $this->assertSame(3, $rows2026->where('is_historical', true)->count());
        $this->assertSame(1, $rows2026->where('is_historical', false)->count());

        // 2027 Nursery shows ONLY the 3 promoted students with 2027 rolls
        $dir2027 = $this->getJson(route('ajax.students.index', [
            'session_year_id' => $this->session2027->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->nursery->id,
        ]))->assertOk();

        $rows2027 = collect($dir2027->json('studentData.data'));
        $this->assertCount(3, $rows2027);
        $this->assertSame(['1', '2', '3'], $rows2027->pluck('roll_number')->all());

        // 2. Student Profile JSON includes academicHistories alongside intact 2026 marks & invoices
        $profileRes = $this->getJson('/ajax/students/' . $this->passedStudents[0]->id)->assertOk();
        $profileRes->assertJsonCount(1, 'academicHistories')
            ->assertJsonPath('academicHistories.0.class_name', 'Play')
            ->assertJsonPath('academicHistories.0.session_name', '2026')
            ->assertJsonPath('academicHistories.0.roll_number', '10')
            ->assertJsonPath('academicHistories.0.status', 'Promoted');
        $this->assertGreaterThanOrEqual(3, count($profileRes->json('marks')));
        $this->assertGreaterThanOrEqual(1, count($profileRes->json('invoices')));

        // 3. Combined Tabulation includes ALL 4 students (not just 1 retained failed student!)
        $combined = app(CombinedTabulationService::class)->buildTabulationData(
            $this->session2026,
            $this->branch,
            $this->play,
            collect([$this->exam1, $this->exam2, $this->examAnnual]),
            null,
            'merit'
        );
        $this->assertCount(4, $combined['studentData']);
        $this->assertSame('10', (string) $combined['studentData'][0]->student->roll_number);

        // 4. AcademicProgressReportService enrolment denominator = 4 (NOT 1!) and merit map ranks ALL 4
        $reportService = app(AcademicProgressReportService::class);
        $this->assertSame(4, $reportService->getTotalClassStudents($this->play->id, $this->session2026->id, $this->examAnnual->id, $this->branch->id));
        $meritMap = $reportService->getClassMeritMap($this->session2026->id, $this->play->id, $this->examAnnual->id, true, $this->branch->id);
        $this->assertCount(4, $meritMap);
        $this->assertSame(1, $meritMap[$this->passedStudents[0]->id]['class_wise']);
        $this->assertSame(4, $meritMap[$this->failedStudent->id]['class_wise']);

        // Single-student historical report resolves Play + Roll 10
        $singleReport = $reportService->buildSingleStudentReport(
            $this->passedStudents[0]->fresh(),
            $this->examAnnual,
            $this->session2026,
            $this->play->id,
            $this->sectionA->id,
            '10'
        );
        $this->assertNotNull($singleReport);
        $this->assertSame('Play', $singleReport['student']->schoolClass->class_name);
        $this->assertSame('10', (string) $singleReport['student']->roll_number);

        // 5. CRITICAL: Live 2027 student DB rows were NEVER mutated by any 2026 historical read!
        foreach ([0 => '1', 1 => '2', 2 => '3'] as $idx => $expectedRoll) {
            $fresh = $this->passedStudents[$idx]->fresh();
            $this->assertSame($this->session2027->id, (int) $fresh->session_year_id);
            $this->assertSame($this->nursery->id, (int) $fresh->class_id);
            $this->assertSame($expectedRoll, (string) $fresh->roll_number);
        }
    }

    public function test_attendance_fees_publish_marks_certificates_and_id_cards_preserve_2026_cohort(): void
    {
        // 1. Attendance Report for 2026 Play shows ALL 4 students' 2026 rows
        $attRes = $this->getJson(route('attendance.report.data', [
            'report_type'     => 'monthly',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->play->id,
            'date_from'       => '2026-03-01',
            'date_to'         => '2026-03-31',
        ]))->assertOk();

        $this->assertSame(4, (int) $attRes->json('stats.total_students'));
        $this->assertSame(4, (int) $attRes->json('stats.total_records'));
        $this->assertSame(['10', '11', '12', '13'], collect($attRes->json('data'))->pluck('roll_number')->all());

        // 2. Fee Payments History & Fee Report keep Play 2026 payments/dues strictly under Play (NOT Nursery!)
        $alphaReceipt = FeePayment::where('student_id', $this->passedStudents[0]->id)->value('receipt_no');
        $this->assertNotEmpty($alphaReceipt);

        $payPlay = $this->get(route('fees.payments.index', [
            'branch_id' => $this->branch->id,
            'class_id'  => $this->play->id,
        ]))->assertOk();
        $payPlay->assertSee($alphaReceipt);

        $payNursery = $this->get(route('fees.payments.index', [
            'branch_id' => $this->branch->id,
            'class_id'  => $this->nursery->id,
        ]))->assertOk();
        $payNursery->assertDontSee($alphaReceipt);

        $feeReportPlay = $this->get(route('fees.reports.index', [
            'branch_id'  => $this->branch->id,
            'class_id'   => $this->play->id,
            'start_date' => '2026-01-01',
            'end_date'   => '2026-01-31',
        ]))->assertOk();
        $feeReportPlay->assertSee('Alpha Pass')->assertSee('Beta Pass');

        $feeReportNursery = $this->get(route('fees.reports.index', [
            'branch_id'  => $this->branch->id,
            'class_id'   => $this->nursery->id,
            'start_date' => '2026-01-01',
            'end_date'   => '2026-01-31',
        ]))->assertOk();
        $feeReportNursery->assertDontSee('Alpha Pass')->assertDontSee('Beta Pass');

        // 3. WebResultPublishService reports 4 eligible in Play 2026 (NOT 1!)
        $matrix = app(WebResultPublishService::class)->getExamMatrix($this->examAnnual, $this->branch);
        $playRow = collect($matrix['rows'])->firstWhere('classId', $this->play->id);
        $this->assertNotNull($playRow);
        $this->assertSame(4, (int) $playRow['activeStudentsCount']);

        // 4. MarkController view includes all 4 students with Promoted badge for historical rows
        $marksRes = $this->get(route('marks.index', [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->examAnnual->id,
            'class_id'        => $this->play->id,
            'subject_id'      => $this->bangla->id,
        ]))->assertOk();
        $marksRes->assertSee('Alpha Pass')->assertSee('Delta Retain')->assertSee('Promoted');

        // 5. CertificateController search returns all 4 Play 2026 students with roll 10..13
        $certRes = $this->getJson(route('certificates.students', [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->play->id,
        ]))->assertOk();
        $this->assertCount(4, $certRes->json());
        $this->assertSame(['10', '11', '12', '13'], collect($certRes->json())->pluck('roll_number')->all());
        $this->assertSame('Play', $certRes->json('0.class_name'));

        // 6. Bulk ID Card PDF returns 200 PDF stream for Play 2026 (not empty redirect!)
        $idCardRes = $this->post(route('id-cards.generate'), [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->play->id,
        ]);
        $idCardRes->assertOk();
        $this->assertStringContainsString('pdf', strtolower((string) $idCardRes->headers->get('Content-Type')));
    }
}
