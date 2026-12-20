<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use App\Models\StudentStatusLog;
use App\Models\Subject;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentPromotionUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private Branch $jalalpur;
    private Branch $ekdanto;
    private SessionYear $session2026;
    private SessionYear $session2027;
    private Classes $classPlay;
    private Classes $classNursery;
    private Classes $classSix;
    private Classes $classTen;
    private Section $sectionA;
    private Shift $shiftMorning;
    private Shift $shiftDay;
    private Exam $exam1;
    private Exam $exam2;
    private Exam $examAnnual;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::create([
            'name'     => 'Promo Super Admin',
            'email'    => 'promo_super@macsschool.test',
            'password' => Hash::make('Password123!'),
        ]);
        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin->assignRole($superRole);
        $this->actingAs($this->superAdmin);

        $this->jalalpur = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->superAdmin->id]);
        $this->ekdanto = Branch::create(['branch_name' => 'Ekdanto Branch', 'user_id' => $this->superAdmin->id]);

        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->superAdmin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->superAdmin->id]);

        $this->classPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->superAdmin->id]);
        $this->classNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->superAdmin->id]);
        $this->classSix = Classes::create(['class_name' => 'Six', 'user_id' => $this->superAdmin->id]);
        $this->classTen = Classes::create(['class_name' => 'Ten', 'user_id' => $this->superAdmin->id]);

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

        $this->shiftDay = Shift::create([
            'name'          => 'Day Student',
            'shift_name'    => 'Day Student',
            'type'          => 'student',
            'in_time_start' => '11:30:00',
            'in_time_end'   => '12:00:00',
            'late_time_end' => '12:15:00',
            'absent_time'   => '12:30:00',
            'out_time'      => '16:00:00',
            'user_id'       => $this->superAdmin->id,
        ]);

        $this->exam1 = Exam::create(['name' => '1st Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
        $this->exam2 = Exam::create(['name' => '2nd Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
        $this->examAnnual = Exam::create(['name' => 'Annual Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'completed']);
    }

    private function createStudent(
        Branch $branch,
        SessionYear $session,
        Classes $class,
        string $roll,
        string $name,
        string $status = 'Active',
        ?Shift $shift = null
    ): Student {
        static $seq = 100;
        $seq++;

        return Student::create([
            'student_identity'      => sprintf('26%02d%05d', $class->id, $seq),
            'student_name'          => $name,
            'roll_number'           => $roll,
            'dob'                   => '2016-01-01',
            'gender'                => 'Male',
            'religion'              => 'Islam',
            'father_name'           => 'Father ' . $name,
            'father_mobile'         => '01710000001',
            'mother_name'           => 'Mother ' . $name,
            'mother_mobile'         => '01720000001',
            'guardian_name'         => 'Father ' . $name,
            'guardian_mobile'       => '01710000001',
            'branch_id'             => $branch->id,
            'session_year_id'       => $session->id,
            'class_id'              => $class->id,
            'section_id'            => $this->sectionA->id,
            'shift_id'              => $shift?->id ?? $this->shiftMorning->id,
            'status'                => $status,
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
    }

    private function createScheduledSubject(Branch $branch, Classes $class, string $name, float $fullMarks = 100.0): Subject
    {
        $subject = Subject::create([
            'subject_name' => $name,
            'class_id'     => $class->id,
            'branch_id'    => $branch->id,
            'user_id'      => $this->superAdmin->id,
        ]);

        ExamSchedule::create([
            'branch_id'    => $branch->id,
            'exam_id'      => null,
            'class_id'     => $class->id,
            'subject_id'   => $subject->id,
            'full_marks'   => $fullMarks,
            'pass_marks'   => 33.0,
            'ct_marks'     => 0.0,
            'written_marks' => $fullMarks,
            'mcq_marks'    => 0.0,
        ]);

        return $subject;
    }

    private function seedMark(Student $student, Exam $exam, Subject $subject, float $totalMark): void
    {
        Mark::create([
            'session_year_id' => $student->session_year_id,
            'branch_id'       => $student->branch_id,
            'exam_id'         => $exam->id,
            'class_id'        => $student->class_id,
            'section_id'      => $student->section_id,
            'subject_id'      => $subject->id,
            'student_id'      => $student->id,
            'ct_mark'         => 0.0,
            'mcq_mark'        => 0.0,
            'written_mark'    => $totalMark,
            'total_mark'      => $totalMark,
            'letter_grade'    => $totalMark >= 80 ? 'A+' : ($totalMark >= 70 ? 'A' : ($totalMark >= 33 ? 'C' : 'F')),
            'grade_point'     => $totalMark >= 80 ? 5.0 : ($totalMark >= 70 ? 4.0 : ($totalMark >= 33 ? 2.0 : 0.0)),
            'is_absent'       => 0,
        ]);
    }

    public function test_combined_three_term_ranking_tie_breaker_defaults_and_inactive_exclusion(): void
    {
        $bangla = $this->createScheduledSubject($this->jalalpur, $this->classPlay, 'Bangla', 100);
        $english = $this->createScheduledSubject($this->jalalpur, $this->classPlay, 'English', 100);

        $sTopRoll5 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '5', 'Top Scorer');
        $sTieRoll2 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '2', 'Tie Roll Two');
        $sTieRoll9 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '9', 'Tie Roll Nine');
        $sFailed   = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '1', 'Failed Student');
        $sNoMarks  = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '11', 'No Marks Student');
        $sInactive = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '12', 'Inactive Student', 'Inactive');

        foreach ([$this->exam1, $this->exam2, $this->examAnnual] as $exam) {
            // Top scorer: 95 + 95 (GPA 5.00, higher total)
            $this->seedMark($sTopRoll5, $exam, $bangla, 95);
            $this->seedMark($sTopRoll5, $exam, $english, 95);

            // Tie pair: identical 85 + 85 (GPA 5.00, identical total) -> Roll 2 precedes Roll 9
            $this->seedMark($sTieRoll2, $exam, $bangla, 85);
            $this->seedMark($sTieRoll2, $exam, $english, 85);
            $this->seedMark($sTieRoll9, $exam, $bangla, 85);
            $this->seedMark($sTieRoll9, $exam, $english, 85);

            // Failed student: 20 + 60
            $this->seedMark($sFailed, $exam, $bangla, 20);
            $this->seedMark($sFailed, $exam, $english, 60);

            // Inactive student also has marks — must stay excluded
            $this->seedMark($sInactive, $exam, $bangla, 99);
            $this->seedMark($sInactive, $exam, $english, 99);
        }

        $res = $this->getJson(route('students.promotion.list', [
            'branch_id'       => $this->jalalpur->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classPlay->id,
            'result_basis'    => 'auto',
        ]))->assertOk();

        $res->assertJsonPath('resolved_basis', 'combined')
            ->assertJsonPath('counts.total_active', 5)
            ->assertJsonPath('counts.passed', 3)
            ->assertJsonPath('counts.failed', 1)
            ->assertJsonPath('counts.no_marks', 1)
            ->assertJsonPath('counts.excluded_inactive', 1)
            ->assertJsonPath('completeness_warning', null);

        $rows = collect($res->json('students'));
        $this->assertFalse($rows->pluck('id')->contains($sInactive->id));

        // Exact merit + tie-breaker sequence
        $this->assertSame(
            [$sTopRoll5->id, $sTieRoll2->id, $sTieRoll9->id, $sFailed->id, $sNoMarks->id],
            $rows->pluck('id')->all()
        );

        // Option 3A defaults: only Pass checked
        $byId = $rows->keyBy('id');
        $this->assertTrue($byId[$sTopRoll5->id]['default_selected']);
        $this->assertTrue($byId[$sTieRoll2->id]['default_selected']);
        $this->assertTrue($byId[$sTieRoll9->id]['default_selected']);
        $this->assertFalse($byId[$sFailed->id]['default_selected']);
        $this->assertFalse($byId[$sNoMarks->id]['default_selected']);
    }

    public function test_gapless_fill_up_server_verified_history_and_preserved_shift(): void
    {
        $bangla = $this->createScheduledSubject($this->jalalpur, $this->classPlay, 'Bangla', 100);

        $s1 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '10', 'First Student', 'Active', $this->shiftMorning);
        $s2 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '20', 'Unchecked Student', 'Active', $this->shiftMorning);
        $s3 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '30', 'Third Student', 'Active', $this->shiftDay);
        $sFail = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '40', 'Failed Student', 'Active', $this->shiftMorning);

        foreach ([$this->exam1, $this->exam2, $this->examAnnual] as $exam) {
            $this->seedMark($s1, $exam, $bangla, 90);
            $this->seedMark($s2, $exam, $bangla, 85);
            $this->seedMark($s3, $exam, $bangla, 80);
            $this->seedMark($sFail, $exam, $bangla, 15);
        }

        // Promote s1 -> roll 1 and s3 -> roll 2 (skipping unchecked s2 and failed sFail); attempt to spoof marks/grade
        $res = $this->postJson(route('students.promote'), [
            'action'       => 'promote',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classPlay->id,
            'result_basis' => 'combined',
            'to_branch'    => $this->jalalpur->id,
            'to_session'   => $this->session2027->id,
            'to_class'     => $this->classNursery->id,
            'to_section'   => $this->sectionA->id,
            'to_shift'     => '', // keep original shift
            'total_marks'  => [$s1->id => '99999'],
            'grades'       => [$s1->id => 'FAKE_GRADE'],
            'items'        => [
                ['student_id' => $s1->id, 'new_roll' => '1'],
                ['student_id' => $s3->id, 'new_roll' => '2'],
            ],
        ])->assertOk();

        $res->assertJsonPath('processed_count', 2)
            ->assertJsonPath('roll_range', '1 → 2');

        // Verify target cohort + preserved shifts
        $this->assertDatabaseHas('students', [
            'id'              => $s1->id,
            'session_year_id' => $this->session2027->id,
            'class_id'        => $this->classNursery->id,
            'shift_id'        => $this->shiftMorning->id,
            'roll_number'     => '1',
        ]);
        $this->assertDatabaseHas('students', [
            'id'              => $s3->id,
            'session_year_id' => $this->session2027->id,
            'class_id'        => $this->classNursery->id,
            'shift_id'        => $this->shiftDay->id,
            'roll_number'     => '2',
        ]);

        // Unchecked & Failed remain untouched in 2026 Play
        $this->assertDatabaseHas('students', ['id' => $s2->id, 'session_year_id' => $this->session2026->id, 'class_id' => $this->classPlay->id, 'roll_number' => '20']);
        $this->assertDatabaseHas('students', ['id' => $sFail->id, 'session_year_id' => $this->session2026->id, 'class_id' => $this->classPlay->id, 'roll_number' => '40']);

        // Server-verified history snapshot ignored spoofed client marks/grade
        $history = StudentAcademicHistory::where('student_id', $s1->id)->firstOrFail();
        $this->assertSame('Promoted', $history->status);
        $this->assertSame('10', (string) $history->roll_number);
        $this->assertNotSame('99999', (string) $history->total_marks);
        $this->assertNotSame('FAKE_GRADE', (string) $history->cgpa_or_grade);
        $this->assertStringContainsString('5.00', (string) $history->cgpa_or_grade);
    }

    public function test_target_occupied_roll_avoidance_and_collision_rejection_without_partial_writes(): void
    {
        // Pre-existing Active students in Nursery 2027 occupying rolls 2 and 46
        $existing2  = $this->createStudent($this->jalalpur, $this->session2027, $this->classNursery, '2', 'Existing Two');
        $existing46 = $this->createStudent($this->jalalpur, $this->session2027, $this->classNursery, '46', 'Existing Forty Six');

        $occRes = $this->getJson(route('students.promotion.target-info', [
            'branch_id'       => $this->jalalpur->id,
            'session_year_id' => $this->session2027->id,
            'class_id'        => $this->classNursery->id,
            'section_id'      => $this->sectionA->id,
        ]))->assertOk();

        $occRes->assertJsonPath('existing_count', 2)
            ->assertJsonPath('occupied_rolls', [2, 46])
            ->assertJsonPath('next_free_roll', 1);

        $p1 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '1', 'Candidate One');
        $p2 = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '2', 'Candidate Two');

        // Collision against occupied roll 2 -> 422, ZERO partial writes
        $this->postJson(route('students.promote'), [
            'action'       => 'promote',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classPlay->id,
            'result_basis' => 'current_roll',
            'to_branch'    => $this->jalalpur->id,
            'to_session'   => $this->session2027->id,
            'to_class'     => $this->classNursery->id,
            'to_section'   => $this->sectionA->id,
            'items'        => [
                ['student_id' => $p1->id, 'new_roll' => '1'],
                ['student_id' => $p2->id, 'new_roll' => '2'],
            ],
        ])->assertStatus(422);

        $this->assertSame(0, StudentAcademicHistory::count());
        $this->assertSame($this->classPlay->id, $p1->fresh()->class_id);

        // Duplicate roll within batch -> 422, ZERO partial writes
        $this->postJson(route('students.promote'), [
            'action'       => 'promote',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classPlay->id,
            'result_basis' => 'current_roll',
            'to_branch'    => $this->jalalpur->id,
            'to_session'   => $this->session2027->id,
            'to_class'     => $this->classNursery->id,
            'to_section'   => $this->sectionA->id,
            'items'        => [
                ['student_id' => $p1->id, 'new_roll' => '5'],
                ['student_id' => $p2->id, 'new_roll' => '5'],
            ],
        ])->assertStatus(422);

        $this->assertSame(0, StudentAcademicHistory::count());

        // Valid rolls skipping occupied 2 -> succeeds cleanly without disturbing existing students
        $this->postJson(route('students.promote'), [
            'action'       => 'promote',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classPlay->id,
            'result_basis' => 'current_roll',
            'to_branch'    => $this->jalalpur->id,
            'to_session'   => $this->session2027->id,
            'to_class'     => $this->classNursery->id,
            'to_section'   => $this->sectionA->id,
            'items'        => [
                ['student_id' => $p1->id, 'new_roll' => '1'],
                ['student_id' => $p2->id, 'new_roll' => '3'],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('students', ['id' => $existing2->id, 'roll_number' => '2']);
        $this->assertDatabaseHas('students', ['id' => $existing46->id, 'roll_number' => '46']);
        $this->assertDatabaseHas('students', ['id' => $p1->id, 'class_id' => $this->classNursery->id, 'roll_number' => '1']);
        $this->assertDatabaseHas('students', ['id' => $p2->id, 'class_id' => $this->classNursery->id, 'roll_number' => '3']);
    }

    public function test_zero_marks_current_roll_fallback_and_partial_annual_warning(): void
    {
        // Ekdanto has 0 marks -> current_roll fallback, all Active default_selected = true
        $eRoll10 = $this->createStudent($this->ekdanto, $this->session2026, $this->classPlay, '10', 'Ekdanto Ten');
        $eRoll2  = $this->createStudent($this->ekdanto, $this->session2026, $this->classPlay, '2', 'Ekdanto Two');

        $ekRes = $this->getJson(route('students.promotion.list', [
            'branch_id'       => $this->ekdanto->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classPlay->id,
            'result_basis'    => 'auto',
        ]))->assertOk();

        $ekRes->assertJsonPath('resolved_basis', 'current_roll')
            ->assertJsonPath('counts.total_active', 2);
        $this->assertSame([$eRoll2->id, $eRoll10->id], collect($ekRes->json('students'))->pluck('id')->all());
        $this->assertTrue($ekRes->json('students.0.default_selected'));
        $this->assertTrue($ekRes->json('students.1.default_selected'));

        // Class Six partial Annual (1/2 subjects entered while 1st & 2nd terms have 2/2)
        $sub1 = $this->createScheduledSubject($this->jalalpur, $this->classSix, 'Bangla', 100);
        $sub2 = $this->createScheduledSubject($this->jalalpur, $this->classSix, 'Math', 100);
        $s6   = $this->createStudent($this->jalalpur, $this->session2026, $this->classSix, '1', 'Six Student');

        $this->seedMark($s6, $this->exam1, $sub1, 80);
        $this->seedMark($s6, $this->exam1, $sub2, 80);
        $this->seedMark($s6, $this->exam2, $sub1, 82);
        $this->seedMark($s6, $this->exam2, $sub2, 84);
        // Only 1 of 2 subjects in Annual
        $this->seedMark($s6, $this->examAnnual, $sub1, 90);

        $autoSix = $this->getJson(route('students.promotion.list', [
            'branch_id'       => $this->jalalpur->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classSix->id,
            'result_basis'    => 'auto',
        ]))->assertOk();

        $autoSix->assertJsonPath('resolved_basis', 'combined_t1_t2');
        $this->assertStringContainsString('1/2 subjects', (string) $autoSix->json('completeness_warning'));

        // Switching manually to combined works and retains warning
        $manualSix = $this->getJson(route('students.promotion.list', [
            'branch_id'       => $this->jalalpur->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classSix->id,
            'result_basis'    => 'combined',
        ]))->assertOk();

        $manualSix->assertJsonPath('resolved_basis', 'combined');
        $this->assertStringContainsString('incomplete', strtolower((string) $manualSix->json('completeness_warning')));
    }

    public function test_double_promotion_inactive_guard_same_cohort_and_class_ten_graduation(): void
    {
        $inactive = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '1', 'Inactive Kid', 'Inactive');
        $active   = $this->createStudent($this->jalalpur, $this->session2026, $this->classPlay, '2', 'Active Kid');

        // Inactive rejected
        $this->postJson(route('students.promote'), [
            'action'       => 'promote',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classPlay->id,
            'result_basis' => 'current_roll',
            'to_branch'    => $this->jalalpur->id,
            'to_session'   => $this->session2027->id,
            'to_class'     => $this->classNursery->id,
            'to_section'   => $this->sectionA->id,
            'items'        => [['student_id' => $inactive->id, 'new_roll' => '1']],
        ])->assertStatus(422);

        // Same cohort rejected
        $this->postJson(route('students.promote'), [
            'action'       => 'promote',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classPlay->id,
            'result_basis' => 'current_roll',
            'to_branch'    => $this->jalalpur->id,
            'to_session'   => $this->session2026->id,
            'to_class'     => $this->classPlay->id,
            'to_section'   => $this->sectionA->id,
            'items'        => [['student_id' => $active->id, 'new_roll' => '1']],
        ])->assertStatus(422);

        // Pre-existing history blocks double promotion
        StudentAcademicHistory::create([
            'student_id'      => $active->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classPlay->id,
            'section_id'      => $this->sectionA->id,
            'roll_number'     => '2',
            'status'          => 'Promoted',
        ]);

        $this->postJson(route('students.promote'), [
            'action'       => 'promote',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classPlay->id,
            'result_basis' => 'current_roll',
            'to_branch'    => $this->jalalpur->id,
            'to_session'   => $this->session2027->id,
            'to_class'     => $this->classNursery->id,
            'to_section'   => $this->sectionA->id,
            'items'        => [['student_id' => $active->id, 'new_roll' => '1']],
        ])->assertStatus(422);

        // Class Ten Graduate / Pass Out
        $tenStudent = $this->createStudent($this->jalalpur, $this->session2026, $this->classTen, '1', 'Senior Graduate');
        $gradRes = $this->postJson(route('students.promote'), [
            'action'       => 'graduate',
            'from_branch'  => $this->jalalpur->id,
            'from_session' => $this->session2026->id,
            'from_class'   => $this->classTen->id,
            'result_basis' => 'current_roll',
            'items'        => [['student_id' => $tenStudent->id]],
        ])->assertOk();

        $gradRes->assertJsonPath('action', 'graduate')
            ->assertJsonPath('processed_count', 1);

        $this->assertDatabaseHas('students', [
            'id'              => $tenStudent->id,
            'status'          => 'Graduated',
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classTen->id,
        ]);
        $this->assertDatabaseHas('student_academic_histories', [
            'student_id'      => $tenStudent->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classTen->id,
            'status'          => 'Graduated',
        ]);
        $this->assertDatabaseHas('student_status_logs', [
            'student_id'      => $tenStudent->id,
            'previous_status' => 'Active',
            'new_status'      => 'Graduated',
            'action_type'     => 'graduation',
        ]);
        $this->assertSame(1, StudentStatusLog::where('student_id', $tenStudent->id)->count());
    }

    public function test_rbac_enforcement_and_blade_ui_guardrails(): void
    {
        // Page renders cleanly for authorized super-admin
        $this->get(route('student.promotion'))
            ->assertOk()
            ->assertViewHas('branches')
            ->assertViewHas('sessions')
            ->assertViewHas('classes')
            ->assertViewHas('shifts')
            ->assertViewHas('sections');

        // Unprivileged teacher user receives 403 across all 4 promotion routes
        $teacherRole = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher']);
        $teacherUser = User::create([
            'name'     => 'Regular Teacher',
            'email'    => 'teacher_promo@macsschool.test',
            'password' => Hash::make('Password123!'),
        ]);
        $teacherUser->assignRole($teacherRole);
        $this->actingAs($teacherUser);

        $this->get(route('student.promotion'))->assertForbidden();
        $this->getJson(route('students.promotion.target-info', [
            'branch_id'       => $this->jalalpur->id,
            'session_year_id' => $this->session2027->id,
            'class_id'        => $this->classNursery->id,
        ]))->assertForbidden();
        $this->getJson(route('students.promotion.list', [
            'branch_id'       => $this->jalalpur->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classPlay->id,
        ]))->assertForbidden();
        $this->postJson(route('students.promote'), [])->assertForbidden();

        // Blade static UI guardrail scan
        $blade = file_get_contents(resource_path('views/pages/students/promotion.blade.php'));
        $this->assertNotFalse($blade);
        $stripped = preg_replace('/<!--.*?-->/s', '', $blade);

        $this->assertStringNotContainsString('cdn.tailwindcss.com', $blade);
        $this->assertStringNotContainsString('alpinejs', $blade);
        $this->assertStringNotContainsString('axios.min.js', $blade);
        $this->assertDoesNotMatchRegularExpression('/<select\b/i', (string) $stripped);
        $this->assertDoesNotMatchRegularExpression('/gray-(150|450|550|555|850)\b/', $blade);
        $this->assertStringNotContainsString('x-html', $blade);
        $this->assertDoesNotMatchRegularExpression('/\b(alert|confirm)\s*\(/', (string) $stripped);
    }
}
