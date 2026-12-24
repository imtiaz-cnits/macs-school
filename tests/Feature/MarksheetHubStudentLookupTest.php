<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use App\Models\Subject;
use App\Models\User;
use App\Services\Students\StudentCohortResolver;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarksheetHubStudentLookupTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Branch $branchJalalpur;
    protected SessionYear $session2026;
    protected SessionYear $session2027;
    protected Classes $clsPlay;
    protected Classes $clsNursery;
    protected Classes $clsSix;
    protected Classes $clsSeven;
    protected Classes $clsEight;
    protected Section $secA;
    protected Section $secB;
    protected Exam $exam1;
    protected Exam $exam2;
    protected Exam $exam3;
    protected Subject $subBanglaSeven;
    protected Subject $subBanglaPlay;
    protected Subject $subBanglaNursery;

    protected Student $studentA;
    protected Student $studentB;
    protected Student $studentC;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $this->admin = User::create([
            'name' => 'Results Admin',
            'email' => 'lookup_admin@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->admin->assignRole($adminRole);

        $this->branchJalalpur = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->admin->id]);

        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->admin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->admin->id]);

        $this->clsPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->admin->id]);
        $this->clsNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->admin->id]);
        $this->clsSix = Classes::create(['class_name' => 'Six', 'user_id' => $this->admin->id]);
        $this->clsSeven = Classes::create(['class_name' => 'Seven', 'user_id' => $this->admin->id]);
        $this->clsEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->admin->id]);

        $this->secA = Section::create([
            'section_name' => 'Section A',
            'class_id' => $this->clsSeven->id,
            'session_year_id' => $this->session2026->id,
            'user_id' => $this->admin->id,
        ]);
        $this->secB = Section::create([
            'section_name' => 'Section B',
            'class_id' => $this->clsSeven->id,
            'session_year_id' => $this->session2026->id,
            'user_id' => $this->admin->id,
        ]);

        $this->exam1 = Exam::create(['name' => '1st Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
        $this->exam2 = Exam::create(['name' => '2nd Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
        $this->exam3 = Exam::create(['name' => 'Annual Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);

        $this->subBanglaSeven = Subject::create([
            'class_id' => $this->clsSeven->id,
            'subject_name' => 'Bangla',
            'subject_code' => '101',
            'status' => 'Active',
            'user_id' => $this->admin->id,
        ]);
        $this->subBanglaPlay = Subject::create([
            'class_id' => $this->clsPlay->id,
            'subject_name' => 'Bangla',
            'subject_code' => '101',
            'status' => 'Active',
            'user_id' => $this->admin->id,
        ]);
        $this->subBanglaNursery = Subject::create([
            'class_id' => $this->clsNursery->id,
            'subject_name' => 'Bangla',
            'subject_code' => '101',
            'status' => 'Active',
            'user_id' => $this->admin->id,
        ]);

        foreach ([$this->clsSeven->id => $this->subBanglaSeven->id, $this->clsPlay->id => $this->subBanglaPlay->id, $this->clsNursery->id => $this->subBanglaNursery->id] as $cid => $sid) {
            ExamSchedule::create([
                'branch_id' => $this->branchJalalpur->id,
                'class_id' => $cid,
                'subject_id' => $sid,
                'full_marks' => 100,
            ]);
        }

        // Student A: DB id = 32, identity = 25110P00001, live 2027 Nursery Roll 1, 2026 Play Roll 1
        $this->studentA = $this->makeStudent(32, '25110P00001', 'Md. Tahasan Mahmud', $this->session2027, $this->clsNursery, $this->secA, '1');
        StudentAcademicHistory::create([
            'student_id' => $this->studentA->id,
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsPlay->id,
            'section_id' => $this->secA->id,
            'roll_number' => '1',
            'status' => 'Promoted',
        ]);

        // Student B: DB id = 438, identity = 24120600406, live 2027 Eight Roll 35, 2026 Seven Roll 32 (branch_id = NULL inherits live branch!)
        $this->studentB = $this->makeStudent(438, '24120600406', 'True Seven Roll 32', $this->session2027, $this->clsEight, $this->secA, '35');
        StudentAcademicHistory::create([
            'student_id' => $this->studentB->id,
            'session_year_id' => $this->session2026->id,
            'branch_id' => null,
            'class_id' => $this->clsSeven->id,
            'section_id' => $this->secA->id,
            'roll_number' => '32',
            'status' => 'Promoted',
        ]);

        // Student C: DB id = 374, identity = 25010500342, live 2027 Seven Roll 32, 2026 Six Roll 23
        $this->studentC = $this->makeStudent(374, '25010500342', 'Live 2027 Seven Roll 32', $this->session2027, $this->clsSeven, $this->secA, '32');
        StudentAcademicHistory::create([
            'student_id' => $this->studentC->id,
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsSix->id,
            'section_id' => $this->secA->id,
            'roll_number' => '23',
            'status' => 'Promoted',
        ]);

        // Seed complete 2026 marks for all 3 term exams
        foreach ([$this->exam1, $this->exam2, $this->exam3] as $exam) {
            $this->makeMark($this->studentA, $exam, $this->clsPlay->id, $this->subBanglaPlay->id, 90, 'A+', 5.0);
            $this->makeMark($this->studentB, $exam, $this->clsSeven->id, $this->subBanglaSeven->id, 88, 'A+', 5.0);
            $this->makeMark($this->studentC, $exam, $this->clsSix->id, $this->subBanglaSeven->id, 77, 'A', 4.0);
        }

        $this->actingAs($this->admin);
    }

    private function makeStudent(
        int $id,
        string $identity,
        string $name,
        SessionYear $session,
        Classes $class,
        Section $section,
        string $roll
    ): Student {
        return Student::create([
            'id' => $id,
            'user_id' => $this->admin->id,
            'student_identity' => $identity,
            'student_name' => $name,
            'roll_number' => $roll,
            'dob' => '2014-01-10',
            'gender' => 'Male',
            'father_name' => 'Father ' . $identity,
            'father_mobile' => '01711111111',
            'mother_name' => 'Mother ' . $identity,
            'mother_mobile' => '01722222222',
            'guardian_name' => 'Guardian ' . $identity,
            'guardian_mobile' => '01733333333',
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $session->id,
            'class_id' => $class->id,
            'section_id' => $section->id,
            'status' => 'Active',
            'sms_status' => 'active',
            'present_village' => 'Village',
            'present_post_office' => 'PO',
            'present_district' => 'Pabna',
            'present_division' => 'Rajshahi',
            'permanent_village' => 'Village',
            'permanent_post_office' => 'PO',
            'permanent_district' => 'Pabna',
            'permanent_division' => 'Rajshahi',
        ]);
    }

    private function makeMark(
        Student $student,
        Exam $exam,
        int $classId,
        int $subjectId,
        float $total,
        string $grade,
        float $gp
    ): Mark {
        return Mark::create([
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'exam_id' => $exam->id,
            'class_id' => $classId,
            'section_id' => $this->secA->id,
            'student_id' => $student->id,
            'subject_id' => $subjectId,
            'ct_mark' => 0,
            'written_mark' => $total,
            'mcq_mark' => 0,
            'total_mark' => $total,
            'letter_grade' => $grade,
            'grade_point' => $gp,
            'is_absent' => 0,
        ]);
    }

    public function test_roll_32_in_2026_class_seven_resolves_student_b_and_never_pk_32_or_2027_roll_32(): void
    {
        // Combined 3-Terms
        $combinedRes = $this->post(route('results.generate'), [
            'report_type' => 'combined',
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsSeven->id,
            'student_identity' => '32',
        ]);
        $combinedRes->assertOk();
        $this->assertStringContainsString(
            'Progress_Report_Combined_24120600406.pdf',
            (string) $combinedRes->headers->get('content-disposition')
        );

        // Single Exam (also verify leading-zero normalization "032" -> "32")
        $singleRes = $this->post(route('results.generate'), [
            'report_type' => 'single',
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2026->id,
            'exam_id' => $this->exam1->id,
            'class_id' => $this->clsSeven->id,
            'student_identity' => '032',
        ]);
        $singleRes->assertOk();
        $this->assertStringContainsString(
            'Progress_Report_24120600406.pdf',
            (string) $singleRes->headers->get('content-disposition')
        );
    }

    public function test_wrong_class_for_full_student_identity_is_rejected_without_leaking_nursery_or_play(): void
    {
        // Unit check on StudentCohortResolver strictMatch
        $resolver = app(StudentCohortResolver::class);
        $this->assertNull($resolver->resolveForStudentSession($this->studentA, $this->session2026->id, $this->clsSeven->id, true));
        $inherited = $resolver->resolveForStudentSession($this->studentB, $this->session2026->id, $this->clsSeven->id, true);
        $this->assertNotNull($inherited);
        $this->assertSame($this->branchJalalpur->id, (int) $inherited->branch_id);
        $this->assertSame($this->clsSeven->id, (int) $inherited->class_id);

        foreach (['combined', 'single'] as $mode) {
            $payload = [
                'report_type' => $mode,
                'branch_id' => $this->branchJalalpur->id,
                'session_year_id' => $this->session2026->id,
                'class_id' => $this->clsSeven->id,
                'student_identity' => '25110P00001',
            ];
            if ($mode === 'single') {
                $payload['exam_id'] = $this->exam1->id;
            }

            $res = $this->from(route('results.index'))->post(route('results.generate'), $payload);
            $res->assertRedirect(route('results.index'));
            $res->assertSessionHasErrors('error');
            $this->assertStringContainsString('25110P00001', (string) session('errors')->first('error'));
        }
    }

    public function test_full_student_identity_works_without_selecting_class_in_both_modes(): void
    {
        $combinedRes = $this->post(route('results.generate'), [
            'report_type' => 'combined',
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => '',
            'student_identity' => '  24120600406  ',
        ]);
        $combinedRes->assertOk();
        $this->assertStringContainsString(
            'Progress_Report_Combined_24120600406.pdf',
            (string) $combinedRes->headers->get('content-disposition')
        );

        $singleRes = $this->post(route('results.generate'), [
            'report_type' => 'single',
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2026->id,
            'exam_id' => $this->exam2->id,
            'class_id' => '',
            'student_identity' => '24120600406',
        ]);
        $singleRes->assertOk();
        $this->assertStringContainsString(
            'Progress_Report_24120600406.pdf',
            (string) $singleRes->headers->get('content-disposition')
        );
    }

    public function test_roll_lookup_without_class_returns_clear_validation_error(): void
    {
        foreach (['combined', 'single'] as $mode) {
            $payload = [
                'report_type' => $mode,
                'branch_id' => $this->branchJalalpur->id,
                'session_year_id' => $this->session2026->id,
                'class_id' => '',
                'student_identity' => '32',
            ];
            if ($mode === 'single') {
                $payload['exam_id'] = $this->exam1->id;
            }

            $res = $this->from(route('results.index'))->post(route('results.generate'), $payload);
            $res->assertRedirect(route('results.index'));
            $res->assertSessionHasErrors('error');
            $this->assertStringContainsString('select a Class', (string) session('errors')->first('error'));
        }
    }

    public function test_duplicate_roll_across_sections_returns_ambiguity_error_until_section_is_selected(): void
    {
        // Add second student holding Roll 32 in 2026 Class Seven Section B
        $secBStudent = $this->makeStudent(501, '24120600501', 'Seven Sec B Roll 32', $this->session2027, $this->clsEight, $this->secB, '36');
        StudentAcademicHistory::create([
            'student_id' => $secBStudent->id,
            'session_year_id' => $this->session2026->id,
            'branch_id' => null,
            'class_id' => $this->clsSeven->id,
            'section_id' => $this->secB->id,
            'roll_number' => '32',
            'status' => 'Promoted',
        ]);
        foreach ([$this->exam1, $this->exam2, $this->exam3] as $exam) {
            Mark::create([
                'session_year_id' => $this->session2026->id,
                'branch_id' => $this->branchJalalpur->id,
                'exam_id' => $exam->id,
                'class_id' => $this->clsSeven->id,
                'section_id' => $this->secB->id,
                'student_id' => $secBStudent->id,
                'subject_id' => $this->subBanglaSeven->id,
                'ct_mark' => 0,
                'written_mark' => 81,
                'mcq_mark' => 0,
                'total_mark' => 81,
                'letter_grade' => 'A+',
                'grade_point' => 5.0,
                'is_absent' => 0,
            ]);
        }

        // Without section_id -> clear ambiguity error in BOTH modes (never silently picks ->first())
        foreach (['combined', 'single'] as $mode) {
            $payload = [
                'report_type' => $mode,
                'branch_id' => $this->branchJalalpur->id,
                'session_year_id' => $this->session2026->id,
                'class_id' => $this->clsSeven->id,
                'student_identity' => '32',
            ];
            if ($mode === 'single') {
                $payload['exam_id'] = $this->exam1->id;
            }

            $res = $this->from(route('results.index'))->post(route('results.generate'), $payload);
            $res->assertRedirect(route('results.index'));
            $res->assertSessionHasErrors('error');
            $errMsg = (string) session('errors')->first('error');
            $this->assertStringContainsString('Multiple students share Roll 32', $errMsg);
            $this->assertStringContainsString('Section A', $errMsg);
            $this->assertStringContainsString('Section B', $errMsg);
            $this->assertStringContainsString('select a Section', $errMsg);
        }

        // With explicit section_id = Section B -> resolves Section B student cleanly
        $resolvedRes = $this->post(route('results.generate'), [
            'report_type' => 'combined',
            'branch_id' => $this->branchJalalpur->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsSeven->id,
            'section_id' => $this->secB->id,
            'student_identity' => '32',
        ]);
        $resolvedRes->assertOk();
        $this->assertStringContainsString(
            'Progress_Report_Combined_24120600501.pdf',
            (string) $resolvedRes->headers->get('content-disposition')
        );
    }
}
