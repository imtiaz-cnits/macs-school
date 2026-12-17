<?php

namespace Tests\Feature;

use App\Http\Controllers\ResultController;
use App\Models\Branch;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Mark;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\AccessControlService;
use App\Services\Results\CombinedTabulationService;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;
use Tests\TestCase;

class CombinedTabulationSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private Branch $branch;
    private SessionYear $session2026;
    private SessionYear $session2027;
    private Exam $exam1;
    private Exam $exam2;
    private Exam $exam3;
    private Exam $exam4;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::create([
            'name'     => 'MACS Super Admin',
            'email'    => 'super_combined_tab@macsschool.edu.bd',
            'password' => Hash::make('Password123!'),
        ]);
        $superRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->superAdmin->assignRole($superRole);
        $this->actingAs($this->superAdmin);

        $this->branch = Branch::create([
            'branch_name' => 'Jalalpur Branch',
            'status'      => 'Active',
            'user_id'     => $this->superAdmin->id,
        ]);

        $this->session2026 = SessionYear::create([
            'session_name' => '2026',
            'status'       => 'Active',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->session2027 = SessionYear::create([
            'session_name' => '2027',
            'status'       => 'Active',
            'user_id'      => $this->superAdmin->id,
        ]);

        $this->exam1 = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'completed',
        ]);
        $this->exam2 = Exam::create([
            'name'            => '2nd Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'completed',
        ]);
        $this->exam3 = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'completed',
        ]);
        $this->exam4 = Exam::create([
            'name'            => '3rd Term Model Test 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'completed',
        ]);
    }

    private function createStudent(
        Classes $class,
        Section $section,
        string $roll,
        string $name,
        string $status = 'Active'
    ): Student {
        static $seq = 1;
        $seq++;

        return Student::create([
            'student_identity'      => sprintf('26%03d%05d', $class->id, $seq),
            'student_name'          => $name,
            'roll_number'           => $roll,
            'dob'                   => '2014-01-01',
            'gender'                => 'Male',
            'religion'              => 'Islam',
            'father_name'           => 'Father ' . $roll,
            'father_mobile'         => '01710000001',
            'mother_name'           => 'Mother ' . $roll,
            'mother_mobile'         => '01720000001',
            'guardian_name'         => 'Father ' . $roll,
            'guardian_mobile'       => '01710000001',
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $this->session2026->id,
            'class_id'              => $class->id,
            'section_id'            => $section->id,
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

    private function seedMark(Student $student, Exam $exam, Subject $subject, float $totalMark): Mark
    {
        return Mark::create([
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam->id,
            'class_id'        => $student->class_id,
            'section_id'      => $student->section_id,
            'subject_id'      => $subject->id,
            'student_id'      => $student->id,
            'ct_mark'         => 0.00,
            'mcq_mark'        => 0.00,
            'written_mark'    => $totalMark,
            'total_mark'      => $totalMark,
            'letter_grade'    => 'A',
            'grade_point'     => 4.00,
            'is_absent'       => 0,
        ]);
    }

    /**
     * Test 1: 3-Term exact parity with ResultController::buildCombinedReportData() across
     * mixed 100, 50, and 35-mark subjects + accurate 2-decimal subject & grand averages.
     */
    public function test_three_term_exact_parity_with_combined_marksheet_and_averages(): void
    {
        $classPlay = Classes::create(['class_name' => 'Play', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $sectionA = Section::create(['section_name' => 'Section A', 'class_id' => $classPlay->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $student = $this->createStudent($classPlay, $sectionA, '1', 'Parity Student');

        $specs = [
            // [name, full_marks, t1, t2, t3, expected_avg_str, expected_lg, expected_gp]
            ['বাংলা', 100.0, 99.0, 100.0, 100.0, '99.67', 'A+', 5.0],
            ['সাধারণ জ্ঞান', 50.0, 49.0, 49.0, 49.0, '49.00', 'A+', 5.0],
            ['ড্রইং', 35.0, 34.0, 34.0, 35.0, '34.33', 'A+', 5.0],
        ];

        $schedulesMap = collect();
        $topCombined = collect();
        $subjects = [];

        foreach ($specs as [$name, $full, $t1, $t2, $t3]) {
            $sub = Subject::create([
                'class_id'     => $classPlay->id,
                'subject_name' => $name,
                'subject_type' => 'Theory',
                'status'       => 'Active',
                'user_id'      => $this->superAdmin->id,
            ]);
            $subjects[] = $sub;

            $sch = ExamSchedule::create([
                'branch_id'     => $this->branch->id,
                'class_id'      => $classPlay->id,
                'subject_id'    => $sub->id,
                'full_marks'    => $full,
                'pass_marks'    => (int) ceil($full * 0.33),
                'ct_marks'      => 0,
                'mcq_marks'     => 0,
                'written_marks' => $full,
            ]);
            $schedulesMap->put($sub->id, $sch);

            $this->seedMark($student, $this->exam1, $sub, $t1);
            $this->seedMark($student, $this->exam2, $sub, $t2);
            $this->seedMark($student, $this->exam3, $sub, $t3);
            $topCombined->put($sub->id, $t1 + $t2 + $t3);
        }

        // Compare against existing ResultController::buildCombinedReportData()
        $controller = app(ResultController::class);
        $combinedMethod = new ReflectionMethod($controller, 'buildCombinedReportData');
        $combinedMethod->setAccessible(true);

        $marksheetReport = $combinedMethod->invoke(
            $controller,
            $student->fresh(['schoolClass', 'branch', 'section', 'shift', 'sessionYear']),
            $this->session2026,
            $this->exam1,
            $this->exam2,
            $this->exam3,
            $schedulesMap,
            collect(),
            $topCombined,
            1,
            '',
            '',
            []
        );

        $service = app(CombinedTabulationService::class);
        $tabulation = $service->buildTabulationData(
            $this->session2026,
            $this->branch,
            $classPlay,
            collect([$this->exam3, $this->exam1, $this->exam2]), // deliberately unordered
            $sectionA,
            'roll'
        );

        // Chronological exam ordering & compact term legend verified
        $this->assertSame(
            ['1st Term Exam 2026', '2nd Term Exam 2026', 'Annual Exam 2026'],
            $tabulation['exams']->pluck('name')->all()
        );
        $this->assertSame(['T1', 'T2', 'T3'], array_column($tabulation['termColumns'], 'short_label'));
        $this->assertSame(
            'T1: 1st Term Exam 2026 • T2: 2nd Term Exam 2026 • T3: Annual Exam 2026',
            $tabulation['examLegendLabel']
        );

        $row = $tabulation['studentData'][0];

        // Exact parity with Combined Marksheet totals, CGPA, and Final Grade
        $this->assertEquals((float) $marksheetReport['grandTotalMarks'], (float) $row->grand_total);
        $this->assertSame(number_format((float) $marksheetReport['cgpa'], 2, '.', ''), $row->cgpa);
        $this->assertSame($marksheetReport['finalGrade'], $row->final_grade);
        $this->assertSame('Pass', $row->status);
        $this->assertSame(1, $row->merit_rank);

        // Per-term totals: T1 = 99+49+34 = 182, T2 = 100+49+34 = 183, T3 = 100+49+35 = 184; Sum = 549.0 === grand_total
        $this->assertEquals(182.0, $row->term_totals[$this->exam1->id]['obtained']);
        $this->assertSame('182', $row->term_totals[$this->exam1->id]['display']);
        $this->assertTrue($row->term_totals[$this->exam1->id]['has_marks']);
        $this->assertEquals(183.0, $row->term_totals[$this->exam2->id]['obtained']);
        $this->assertSame('183', $row->term_totals[$this->exam2->id]['display']);
        $this->assertEquals(184.0, $row->term_totals[$this->exam3->id]['obtained']);
        $this->assertSame('184', $row->term_totals[$this->exam3->id]['display']);
        $this->assertEquals(
            round((float) $row->grand_total, 2),
            round(array_sum(array_column($row->term_totals, 'obtained')), 2)
        );

        // Grand Total = 299 + 147 + 103 = 549.0; Grand Avg = 549 / 3 = 183.00
        $this->assertEquals(549.0, $row->grand_total);
        $this->assertSame('183.00', $row->grand_average_display);

        // Exact per-subject 2-decimal averages & LG/GP parity
        foreach ($specs as $idx => [$name, $full, $t1, $t2, $t3, $expectedAvg, $expectedLg, $expectedGp]) {
            $cell = $row->subject_results->get($subjects[$idx]->id);
            $this->assertSame($expectedAvg, $cell->avg_display);
            $this->assertSame($expectedLg, $cell->letter_grade);
            $this->assertSame($expectedGp, $cell->grade_point);
            $this->assertSame($marksheetReport['combinedSubjectResults'][$idx]['final']['letter_grade'], $cell->letter_grade);
            $this->assertSame($marksheetReport['combinedSubjectResults'][$idx]['final']['grade_point'], $cell->grade_point);
        }
    }

    /**
     * Test 2: Rounding drift safety — unrounded sumObtained / sumFullMarks strictly governs LG/GP.
     * Sum = 98.99 across 300 full marks -> 32.9966% (< 33%) even though display avg rounds to 33.00.
     */
    public function test_rounding_drift_safety_grades_strictly_from_unrounded_combined_ratio(): void
    {
        $classOne = Classes::create(['class_name' => 'One', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $sectionA = Section::create(['section_name' => 'Section A', 'class_id' => $classOne->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $studentA = $this->createStudent($classOne, $sectionA, '1', 'Boundary 98.9');
        $studentB = $this->createStudent($classOne, $sectionA, '2', 'Boundary 98.99');

        $math = Subject::create(['class_id' => $classOne->id, 'subject_name' => 'Mathematics', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        ExamSchedule::create([
            'branch_id' => $this->branch->id, 'class_id' => $classOne->id, 'subject_id' => $math->id,
            'full_marks' => 100, 'pass_marks' => 33, 'written_marks' => 100,
        ]);

        // Student A: 33.00 + 33.00 + 32.90 = 98.90 / 300 = 32.966% (display avg 32.97) -> MUST be F
        $this->seedMark($studentA, $this->exam1, $math, 33.00);
        $this->seedMark($studentA, $this->exam2, $math, 33.00);
        $this->seedMark($studentA, $this->exam3, $math, 32.90);

        // Student B: 33.00 + 33.00 + 32.99 = 98.99 / 300 = 32.9966% (display avg 33.00!) -> MUST STILL be F!
        $this->seedMark($studentB, $this->exam1, $math, 33.00);
        $this->seedMark($studentB, $this->exam2, $math, 33.00);
        $this->seedMark($studentB, $this->exam3, $math, 32.99);

        $data = app(CombinedTabulationService::class)->buildTabulationData(
            $this->session2026,
            $this->branch,
            $classOne,
            collect([$this->exam1, $this->exam2, $this->exam3]),
            $sectionA,
            'roll'
        );

        $cellA = $data['studentData'][0]->subject_results->get($math->id);
        $this->assertSame('32.97', $cellA->avg_display);
        $this->assertSame('F', $cellA->letter_grade);
        $this->assertSame(0.0, $cellA->grade_point);
        $this->assertSame('Fail', $data['studentData'][0]->status);

        $cellB = $data['studentData'][1]->subject_results->get($math->id);
        $this->assertSame('33.00', $cellB->avg_display);
        $this->assertSame('F', $cellB->letter_grade, 'Display average rounding to 33.00 must never turn unrounded 32.9966% into D.');
        $this->assertSame(0.0, $cellB->grade_point);
        $this->assertSame('Fail', $data['studentData'][1]->status);
    }

    /**
     * Test 3: Dynamic 2-term and 4-term support (zero hardcoded 3-term assumptions).
     */
    public function test_dynamic_two_term_and_four_term_aggregation(): void
    {
        $classTwo = Classes::create(['class_name' => 'Two', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $sectionA = Section::create(['section_name' => 'Section A', 'class_id' => $classTwo->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $student = $this->createStudent($classTwo, $sectionA, '1', 'Dynamic Terms Student');

        $eng = Subject::create(['class_id' => $classTwo->id, 'subject_name' => 'English', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        ExamSchedule::create([
            'branch_id' => $this->branch->id, 'class_id' => $classTwo->id, 'subject_id' => $eng->id,
            'full_marks' => 100, 'pass_marks' => 33, 'written_marks' => 100,
        ]);

        // T1=60, T2=80, T3(Model)=70, Annual=90
        $this->seedMark($student, $this->exam1, $eng, 60.0);
        $this->seedMark($student, $this->exam2, $eng, 80.0);
        $this->seedMark($student, $this->exam4, $eng, 70.0);
        $this->seedMark($student, $this->exam3, $eng, 90.0);

        $service = app(CombinedTabulationService::class);

        // 2 Terms (T1 + T2): 140 / 200 = 70.00% -> A (4.00), avg = 70.00
        $twoTerm = $service->buildTabulationData(
            $this->session2026, $this->branch, $classTwo,
            collect([$this->exam1, $this->exam2]), $sectionA, 'roll'
        );
        $this->assertSame(2, $twoTerm['termCount']);
        $this->assertSame(['T1', 'T2'], array_column($twoTerm['termColumns'], 'short_label'));
        $this->assertSame('1st Term Exam 2026 + 2nd Term Exam 2026', $twoTerm['examNamesLabel']);
        $this->assertSame('60', $twoTerm['studentData'][0]->term_totals[$this->exam1->id]['display']);
        $this->assertSame('80', $twoTerm['studentData'][0]->term_totals[$this->exam2->id]['display']);
        $this->assertEquals(140.0, array_sum(array_column($twoTerm['studentData'][0]->term_totals, 'obtained')));
        $this->assertSame('70.00', $twoTerm['studentData'][0]->subject_results->get($eng->id)->avg_display);
        $this->assertSame('A', $twoTerm['studentData'][0]->final_grade);
        $this->assertSame('4.00', $twoTerm['studentData'][0]->cgpa);

        // 4 Terms (T1 + T2 + 3rd Term Model + Annual): 300 / 400 = 75.00% -> A (4.00), avg = 75.00
        $fourTerm = $service->buildTabulationData(
            $this->session2026, $this->branch, $classTwo,
            collect([$this->exam3, $this->exam4, $this->exam2, $this->exam1]), $sectionA, 'roll'
        );
        $this->assertSame(4, $fourTerm['termCount']);
        $this->assertSame(['T1', 'T2', 'T3', 'T4'], array_column($fourTerm['termColumns'], 'short_label'));
        $this->assertSame(
            ['1st Term Exam 2026', '2nd Term Exam 2026', '3rd Term Model Test 2026', 'Annual Exam 2026'],
            $fourTerm['exams']->pluck('name')->all()
        );
        $this->assertSame('60', $fourTerm['studentData'][0]->term_totals[$this->exam1->id]['display']);
        $this->assertSame('80', $fourTerm['studentData'][0]->term_totals[$this->exam2->id]['display']);
        $this->assertSame('70', $fourTerm['studentData'][0]->term_totals[$this->exam4->id]['display']);
        $this->assertSame('90', $fourTerm['studentData'][0]->term_totals[$this->exam3->id]['display']);
        $this->assertEquals(300.0, array_sum(array_column($fourTerm['studentData'][0]->term_totals, 'obtained')));
        $this->assertEquals(300.0, $fourTerm['studentData'][0]->grand_total);
        $this->assertSame('75.00', $fourTerm['studentData'][0]->grand_average_display);
        $this->assertSame('75.00', $fourTerm['studentData'][0]->subject_results->get($eng->id)->avg_display);
        $this->assertSame('A', $fourTerm['studentData'][0]->final_grade);
        $this->assertSame('4.00', $fourTerm['studentData'][0]->cgpa);
    }

    /**
     * Test 4: Rule 2A & 3A edge cases — partial-term denominator=N, individual-term fail passing
     * on combined %, ungraded S.B.A excluded from GPA denominator, orphan subjects & inactive students excluded.
     */
    public function test_rule_2a_and_3a_edge_cases_partial_terms_recovery_ungraded_sba_orphans_and_inactive(): void
    {
        $classFour = Classes::create(['class_name' => 'Four', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $sectionA = Section::create(['section_name' => 'Section A', 'class_id' => $classFour->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);

        $partialStudent = $this->createStudent($classFour, $sectionA, '1', 'Partial Term Student');
        $recoveryStudent = $this->createStudent($classFour, $sectionA, '2', 'Recovery Student');
        $inactiveStudent = $this->createStudent($classFour, $sectionA, '3', 'Inactive Student', 'Inactive');

        $math = Subject::create(['class_id' => $classFour->id, 'subject_name' => 'Mathematics', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $sba = Subject::create(['class_id' => $classFour->id, 'subject_name' => 'S.B.A', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);

        ExamSchedule::create(['branch_id' => $this->branch->id, 'class_id' => $classFour->id, 'subject_id' => $math->id, 'full_marks' => 100, 'pass_marks' => 33, 'written_marks' => 100]);
        ExamSchedule::create(['branch_id' => $this->branch->id, 'class_id' => $classFour->id, 'subject_id' => $sba->id, 'full_marks' => 100, 'pass_marks' => 33, 'written_marks' => 100]);

        // Partial student sat ONLY T2 (48) & T3 (48), missed T1 -> 96 / 300 = 32.00% -> F (Rule 2A)
        $this->seedMark($partialStudent, $this->exam2, $math, 48.0);
        $this->seedMark($partialStudent, $this->exam3, $math, 48.0);

        // Recovery student failed T1 (25), passed T2 (50) & T3 (50) -> 125 / 300 = 41.67% -> C (2.00) PASS (Rule 3A)
        // S.B.A has ZERO marks -> must show '-' and NOT drag GPA below 2.00!
        $this->seedMark($recoveryStudent, $this->exam1, $math, 25.0);
        $this->seedMark($recoveryStudent, $this->exam2, $math, 50.0);
        $this->seedMark($recoveryStudent, $this->exam3, $math, 50.0);

        // Inactive student has perfect marks -> MUST be excluded from sheet & merit
        $this->seedMark($inactiveStudent, $this->exam1, $math, 100.0);
        $this->seedMark($inactiveStudent, $this->exam2, $math, 100.0);
        $this->seedMark($inactiveStudent, $this->exam3, $math, 100.0);

        // Insert an orphan deleted subject_id row directly in marks table -> MUST be excluded
        DB::table('marks')->insert([
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->exam1->id,
            'class_id'        => $classFour->id,
            'section_id'      => $sectionA->id,
            'subject_id'      => 999999,
            'student_id'      => $recoveryStudent->id,
            'ct_mark'         => 0,
            'mcq_mark'        => 0,
            'written_mark'    => 95,
            'total_mark'      => 95,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.00,
            'is_absent'       => 0,
        ]);

        $data = app(CombinedTabulationService::class)->buildTabulationData(
            $this->session2026,
            $this->branch,
            $classFour,
            collect([$this->exam1, $this->exam2, $this->exam3]),
            $sectionA,
            'roll'
        );

        // Only the 2 active students exist; orphan subject excluded (only Math & S.B.A present)
        $this->assertCount(2, $data['studentData']);
        $this->assertSame([$math->id, $sba->id], $data['subjects']->pluck('subject_id')->all());

        // Roll 1: Partial student fails under Rule 2A (denom = 3), displays '-' for absent T1 while contributing 0 to TOTAL
        $rowPartial = $data['studentData'][0];
        $this->assertFalse($rowPartial->term_totals[$this->exam1->id]['has_marks']);
        $this->assertSame('-', $rowPartial->term_totals[$this->exam1->id]['display']);
        $this->assertEquals(0.0, $rowPartial->term_totals[$this->exam1->id]['obtained']);
        $this->assertSame('48', $rowPartial->term_totals[$this->exam2->id]['display']);
        $this->assertSame('48', $rowPartial->term_totals[$this->exam3->id]['display']);
        $this->assertEquals(96.0, $rowPartial->grand_total);
        $this->assertEquals(96.0, array_sum(array_column($rowPartial->term_totals, 'obtained')));
        $this->assertSame('32.00', $rowPartial->subject_results->get($math->id)->avg_display);
        $this->assertSame('F', $rowPartial->subject_results->get($math->id)->letter_grade);
        $this->assertSame('Fail', $rowPartial->status);
        $this->assertSame('0.00', $rowPartial->cgpa);

        // Roll 2: Recovery student passes combined with C (2.00) and ungraded S.B.A does not distort GPA
        $rowRecovery = $data['studentData'][1];
        $this->assertSame('41.67', $rowRecovery->subject_results->get($math->id)->avg_display);
        $this->assertSame('C', $rowRecovery->subject_results->get($math->id)->letter_grade);
        $this->assertSame('-', $rowRecovery->subject_results->get($sba->id)->avg_display);
        $this->assertSame('-', $rowRecovery->subject_results->get($sba->id)->letter_grade);
        $this->assertFalse($rowRecovery->subject_results->get($sba->id)->is_graded);
        $this->assertSame(1, $rowRecovery->graded_subject_count);
        $this->assertEquals(125.0, $rowRecovery->grand_total);
        $this->assertSame('2.00', $rowRecovery->cgpa);
        $this->assertSame('C', $rowRecovery->final_grade);
        $this->assertSame('Pass', $rowRecovery->status);
        $this->assertSame(1, $rowRecovery->merit_rank);
    }

    /**
     * Test 5: Dense merit ranking, Roll Wise vs Merit Wise display sorting, and optional Section filtering.
     */
    public function test_dense_merit_ranking_roll_vs_merit_sorting_and_optional_section_filter(): void
    {
        $classEight = Classes::create(['class_name' => 'Eight', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $secA = Section::create(['section_name' => 'Section A', 'class_id' => $classEight->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $secB = Section::create(['section_name' => 'Section B', 'class_id' => $classEight->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);

        $sub = Subject::create(['class_id' => $classEight->id, 'subject_name' => 'Bangla', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        ExamSchedule::create(['branch_id' => $this->branch->id, 'class_id' => $classEight->id, 'subject_id' => $sub->id, 'full_marks' => 100, 'pass_marks' => 33, 'written_marks' => 100]);

        $sRoll10 = $this->createStudent($classEight, $secA, '10', 'Roll 10 Tie First');
        $sRoll2  = $this->createStudent($classEight, $secA, '2', 'Roll 2 Tie First');
        $sRoll1  = $this->createStudent($classEight, $secB, '1', 'Roll 1 Second');
        $sRoll5  = $this->createStudent($classEight, $secB, '5', 'Roll 5 Fail');
        $sRoll9  = $this->createStudent($classEight, $secB, '9', 'Roll 9 No Marks');

        foreach ([$sRoll10, $sRoll2] as $st) {
            $this->seedMark($st, $this->exam1, $sub, 90.0);
            $this->seedMark($st, $this->exam2, $sub, 90.0);
        }
        $this->seedMark($sRoll1, $this->exam1, $sub, 75.0);
        $this->seedMark($sRoll1, $this->exam2, $sub, 75.0);
        $this->seedMark($sRoll5, $this->exam1, $sub, 20.0);
        $this->seedMark($sRoll5, $this->exam2, $sub, 20.0);

        $service = app(CombinedTabulationService::class);

        // All sections, Merit Wise: Roll 2 (rank 1), Roll 10 (rank 1), Roll 1 (rank 2), Roll 5 (rank 3 Fail), Roll 9 ('-')
        $meritData = $service->buildTabulationData(
            $this->session2026, $this->branch, $classEight,
            collect([$this->exam1, $this->exam2]), null, 'merit'
        );
        $this->assertSame(['2', '10', '1', '5', '9'], array_map(fn ($r) => (string) $r->student->roll_number, $meritData['studentData']));
        $this->assertSame([1, 1, 2, 3, '-'], array_map(fn ($r) => $r->merit_rank, $meritData['studentData']));

        // All sections, Roll Wise (natural numeric order): 1, 2, 5, 9, 10
        $rollData = $service->buildTabulationData(
            $this->session2026, $this->branch, $classEight,
            collect([$this->exam1, $this->exam2]), null, 'roll'
        );
        $this->assertSame(['1', '2', '5', '9', '10'], array_map(fn ($r) => (string) $r->student->roll_number, $rollData['studentData']));

        // Filtered strictly to Section A -> only Roll 2 & Roll 10
        $secAData = $service->buildTabulationData(
            $this->session2026, $this->branch, $classEight,
            collect([$this->exam1, $this->exam2]), $secA, 'roll'
        );
        $this->assertCount(2, $secAData['studentData']);
        $this->assertSame(['2', '10'], array_map(fn ($r) => (string) $r->student->roll_number, $secAData['studentData']));
    }

    /**
     * Test 6: Server-side validation & RBAC parity (`tabulation.view` allows Admin/Principal/Office Assistant,
     * denies Teacher and Account Manager with 403).
     */
    public function test_validation_and_rbac_parity_on_combined_tabulation_endpoint(): void
    {
        (new RbacCatalogSeeder())->run();

        $classFive = Classes::create(['class_name' => 'Five', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $sectionA = Section::create(['section_name' => 'Section A', 'class_id' => $classFive->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        $student = $this->createStudent($classFive, $sectionA, '1', 'RBAC Student');

        $sub = Subject::create(['class_id' => $classFive->id, 'subject_name' => 'Bangla', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
        ExamSchedule::create(['branch_id' => $this->branch->id, 'class_id' => $classFive->id, 'subject_id' => $sub->id, 'full_marks' => 100, 'pass_marks' => 33, 'written_marks' => 100]);
        $this->seedMark($student, $this->exam1, $sub, 80.0);
        $this->seedMark($student, $this->exam2, $sub, 85.0);

        $otherSessionExam = Exam::create([
            'name'            => '1st Term Exam 2027',
            'session_year_id' => $this->session2027->id,
            'status'          => 'upcoming',
        ]);

        // Validation: fewer than 2 exams rejected
        $this->actingAs($this->superAdmin)
            ->post(route('results.tabulation.combined.generate'), [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'class_id'        => $classFive->id,
                'exam_ids'        => [$this->exam1->id],
                'sort_by'         => 'roll',
            ])
            ->assertSessionHasErrors('exam_ids');

        // Validation: duplicate exam IDs rejected
        $this->actingAs($this->superAdmin)
            ->post(route('results.tabulation.combined.generate'), [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'class_id'        => $classFive->id,
                'exam_ids'        => [$this->exam1->id, $this->exam1->id],
                'sort_by'         => 'roll',
            ])
            ->assertSessionHasErrors('exam_ids.0');

        // Validation: cross-session exam ID rejected cleanly (422 JSON / session error)
        $this->actingAs($this->superAdmin)
            ->postJson(route('results.tabulation.combined.generate'), [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'class_id'        => $classFive->id,
                'exam_ids'        => [$this->exam1->id, $otherSessionExam->id],
                'sort_by'         => 'roll',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('exam_ids');

        // RBAC matrix verification across canonical roles
        $validPayload = [
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'class_id'        => $classFive->id,
            'section_id'      => 'all',
            'exam_ids'        => [$this->exam1->id, $this->exam2->id],
            'sort_by'         => 'merit',
        ];

        $roleExpectations = [
            'admin'            => 200,
            'principal'        => 200,
            'office-assistant' => 200,
            'teacher'          => 403,
            'account-manager'  => 403,
        ];

        foreach ($roleExpectations as $slug => $expectedStatus) {
            $role = Role::where('slug', $slug)->firstOrFail();
            $actor = User::create([
                'name'     => ucfirst($slug) . ' Tester',
                'email'    => "{$slug}.combtab@macsschool.edu.bd",
                'password' => Hash::make('Password123!'),
            ]);
            $actor->assignRole($role);
            app(AccessControlService::class)->forgetAllCache();

            $resp = $this->actingAs($actor)->post(route('results.tabulation.combined.generate'), $validPayload);
            $resp->assertStatus($expectedStatus);

            if ($expectedStatus === 200) {
                $this->assertSame('application/pdf', $resp->headers->get('Content-Type'));
                $this->assertStringStartsWith('%PDF-', $resp->getContent());
            }
        }
    }

    /**
     * Test 7: DomPDF rendering, spacing guardrails, single-width 13-subject Class Nine fit,
     * 4-term 45-student multi-page pagination, and CPDF verification of last-page-only signatures.
     */
    public function test_dompdf_renders_7_and_13_subject_and_45_student_combined_sheets_with_last_page_signatures(): void
    {
        $subjectPool = [
            ['বাংলা ১ম পত্র', 100],
            ['বাংলা ২য় পত্র', 100],
            ['ইংরেজী ১ম পত্র', 100],
            ['ইংরেজী ২য় পত্র', 100],
            ['সাধারণ গণিত', 100],
            ['ধর্ম শিক্ষা', 100],
            ['জীব বিজ্ঞান / ভূগোল', 100],
            ['রসায়ন / অর্থনীতি', 100],
            ['পদার্থ / ইতিহাস', 100],
            ['বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান', 100],
            ['উচ্চতর গণিত / কৃষি শিক্ষা', 100],
            ['তথ্য ও যোগাযোগ প্রযুক্তি', 50],
            ['S.B.A', 100],
        ];

        $scenarios = [
            ['label' => 'Play 7-sub 12-stu 3-term',    'class' => 'Play',  'students' => 12, 'subjects' => 7,  'exams' => [$this->exam1, $this->exam2, $this->exam3]],
            ['label' => 'Nine 13-sub 30-stu 3-term',   'class' => 'Nine',  'students' => 30, 'subjects' => 13, 'exams' => [$this->exam1, $this->exam2, $this->exam3]],
            ['label' => 'Seven 11-sub 45-stu 4-term',  'class' => 'Seven', 'students' => 45, 'subjects' => 11, 'exams' => [$this->exam1, $this->exam2, $this->exam4, $this->exam3]],
        ];

        foreach ($scenarios as $scenario) {
            $classObj = Classes::create(['class_name' => $scenario['class'], 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
            $section = Section::create(['section_name' => 'Section A', 'class_id' => $classObj->id, 'status' => 'Active', 'user_id' => $this->superAdmin->id]);

            $createdSubs = [];
            for ($i = 0; $i < $scenario['subjects']; $i++) {
                [$subName, $full] = $subjectPool[$i];
                $sub = Subject::create(['class_id' => $classObj->id, 'subject_name' => $subName, 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->superAdmin->id]);
                ExamSchedule::create([
                    'branch_id' => $this->branch->id, 'class_id' => $classObj->id, 'subject_id' => $sub->id,
                    'full_marks' => $full, 'pass_marks' => (int) ceil($full * 0.33), 'written_marks' => $full,
                ]);
                $createdSubs[] = [$sub, $full];
            }

            for ($stI = 1; $stI <= $scenario['students']; $stI++) {
                $stu = $this->createStudent($classObj, $section, (string) $stI, "Student {$scenario['class']} Roll {$stI}");
                foreach ($createdSubs as [$sub, $full]) {
                    foreach ($scenario['exams'] as $ex) {
                        $score = $full === 50 ? 41.5 : 78.5;
                        $this->seedMark($stu, $ex, $sub, $score);
                    }
                }
            }

            $examIds = array_map(static fn (Exam $e): int => (int) $e->id, $scenario['exams']);

            // Verify HTTP POST route returns valid PDF
            $routeResp = $this->actingAs($this->superAdmin)->post(route('results.tabulation.combined.generate'), [
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'class_id'        => $classObj->id,
                'section_id'      => $section->id,
                'exam_ids'        => $examIds,
                'sort_by'         => 'roll',
            ]);
            $routeResp->assertOk();
            $this->assertSame('application/pdf', $routeResp->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $routeResp->getContent());

            // Inspect compiled HTML + real CPDF page streams
            $payload = app(CombinedTabulationService::class)->buildTabulationData(
                $this->session2026, $this->branch, $classObj, collect($scenario['exams']), $section, 'roll'
            );
            $this->assertSame(1, $payload['subjectChunks']->count(), "{$scenario['label']} (<= 14 subjects) should fit in 1 horizontal part.");

            $viewData = array_merge($payload, ['logoSrc' => '', 'signatureSrc' => ''], ResultController::getFontPaths());
            $html = view('pages.results.tabulation_combined_pdf', $viewData)->render();

            $this->assertMatchesRegularExpression('/@page\s*\{[^}]*margin:\s*3mm\s+4mm\s+9mm\s+4mm;/s', $html);
            $this->assertStringContainsString('COMBINED MULTI-TERM TABULATION SHEET', $html);
            $this->assertStringContainsString('Religious Studies', $html);
            $this->assertStringContainsString('height: 20mm', $html);
            $this->assertSame(1, substr_count($html, '<div class="signature-clearance"></div>'));
            $this->assertSame(1, substr_count($html, '<div class="signatures-section">'));

            // Layout regression assertions: no nowrap/ellipsis on .name-col, no break-all, exact ~100% <col> widths & explicit <th> widths
            $this->assertStringNotContainsString('word-break: break-all', $html);
            $this->assertMatchesRegularExpression('/\.name-col\s*\{([^}]*)\}/s', $html);
            preg_match('/\.name-col\s*\{([^}]*)\}/s', $html, $nameCssMatch);
            $nameCss = $nameCssMatch[1] ?? '';
            $this->assertStringContainsString('white-space: normal', $nameCss);
            $this->assertStringNotContainsString('white-space: nowrap', $nameCss);
            $this->assertStringNotContainsString('text-overflow: ellipsis', $nameCss);

            $termCount = count($scenario['exams']);
            $summaryCols = $termCount + 4;

            // Verify COMBINED SUMMARY header structure: colspan = N + 4, T1..TN + TOTAL + GPA + GRADE + MERIT, NO summary AVG
            $this->assertStringContainsString('colspan="' . $summaryCols . '" class="th-main th-summary-group">COMBINED SUMMARY</th>', $html);
            $this->assertStringContainsString('Term Legend:', $html);
            for ($tIdx = 1; $tIdx <= $termCount; $tIdx++) {
                $this->assertMatchesRegularExpression('/<th[^>]*class="th-sub-summary[^"]*th-sub-term[^"]*"[^>]*>T' . $tIdx . '<\/th>/', $html);
            }
            $this->assertMatchesRegularExpression('/<th[^>]*class="th-sub-summary[^"]*th-sub-grand-total[^"]*"[^>]*>TOTAL<\/th>/', $html);
            $this->assertDoesNotMatchRegularExpression('/<th[^>]*class="th-sub-summary[^"]*"[^>]*>AVG<\/th>/', $html, 'Summary section must not render an AVG column.');
            $this->assertMatchesRegularExpression('/<th[^>]*class="th-sub"[^>]*>AVG<\/th>/', $html, 'Per-subject AVG columns must remain intact.');

            preg_match('/<colgroup>(.*?)<\/colgroup>/s', $html, $colgroupMatch);
            preg_match_all('/<col\s+style="width:\s*([0-9.]+)%;"/', $colgroupMatch[1] ?? '', $colWidths);
            $widths = array_map('floatval', $colWidths[1] ?? []);
            $colCount = 2 + ($scenario['subjects'] * 2) + $summaryCols;
            $this->assertCount($colCount, $widths);
            $this->assertEqualsWithDelta(100.0, array_sum($widths), 0.05, "{$scenario['label']} <col> widths must sum to 100%.");
            $this->assertGreaterThanOrEqual(2.5, $widths[0], "{$scenario['label']} ROLL column must be >= 2.5%.");
            if ($scenario['subjects'] <= 8) {
                $this->assertGreaterThanOrEqual(15.0, $widths[1], "{$scenario['label']} STUDENT NAME column must be >= 15%.");
            } else {
                $this->assertGreaterThanOrEqual(10.5, $widths[1], "{$scenario['label']} STUDENT NAME column must be >= 10.5%.");
            }

            // Weighted COMBINED SUMMARY columns: T1..TN, TOTAL > GRADE & MERIT
            $summaryTotalCol = $widths[$colCount - 4];
            $summaryGradeCol = $widths[$colCount - 2];
            $summaryMeritCol = $widths[$colCount - 1];
            for ($tIdx = 0; $tIdx < $termCount; $tIdx++) {
                $termColWidth = $widths[$colCount - $summaryCols + $tIdx];
                $this->assertGreaterThanOrEqual(3.1, $termColWidth, "{$scenario['label']} T" . ($tIdx + 1) . ' <col> must be >= 3.1%.');
            }
            $this->assertGreaterThanOrEqual(3.6, $summaryTotalCol, "{$scenario['label']} SUMMARY TOTAL <col> must be >= 3.6%.");
            $this->assertGreaterThan($summaryGradeCol, $summaryTotalCol, "{$scenario['label']} SUMMARY TOTAL must be strictly wider than GRADE.");
            $this->assertGreaterThan($summaryMeritCol, $summaryTotalCol, "{$scenario['label']} SUMMARY TOTAL must be strictly wider than MERIT.");
            $this->assertStringContainsString('table-layout: auto;', $html, 'DomPDF requires table-layout: auto so colspan COMBINED SUMMARY preserves weighted column widths.');
            $this->assertMatchesRegularExpression('/<th[^>]*class="th-main th-roll"[^>]*style="width:\s*[0-9.]+%;"/', $html);
            $this->assertMatchesRegularExpression('/<th[^>]*class="th-main th-student"[^>]*style="width:\s*[0-9.]+%;"/', $html);

            $pdf = PDF::loadView('pages.results.tabulation_combined_pdf', $viewData)->setPaper('a4', 'landscape');
            $binary = $pdf->output();
            $this->assertStringStartsWith('%PDF-', $binary);

            $pages = $this->extractDecodedCpdfPages($pdf, $summaryCols);
            $pageCount = count($pages);
            $this->assertGreaterThanOrEqual(1, $pageCount);

            // Verify actual rendered CPDF cell widths allocate >= 25pt per term, >= 29pt to TOTAL, and strictly wider than GRADE & MERIT
            $renderedSummaryPt = $pages[1]['summary_col_widths_pt'] ?? [];
            $this->assertCount($summaryCols, $renderedSummaryPt, "{$scenario['label']} Page 1 CPDF must detect all {$summaryCols} rendered COMBINED SUMMARY columns.");
            for ($tIdx = 0; $tIdx < $termCount; $tIdx++) {
                $this->assertGreaterThanOrEqual(24.0, $renderedSummaryPt[$tIdx], "{$scenario['label']} rendered T" . ($tIdx + 1) . ' cell must be >= 24pt.');
            }
            $renderedTotalPt = $renderedSummaryPt[$summaryCols - 4];
            $renderedGradePt = $renderedSummaryPt[$summaryCols - 2];
            $renderedMeritPt = $renderedSummaryPt[$summaryCols - 1];
            $this->assertGreaterThanOrEqual(29.0, $renderedTotalPt, "{$scenario['label']} rendered TOTAL cell must be >= 29pt.");
            $this->assertGreaterThan($renderedGradePt, $renderedTotalPt, "{$scenario['label']} rendered TOTAL must exceed GRADE width.");
            $this->assertGreaterThan($renderedMeritPt, $renderedTotalPt, "{$scenario['label']} rendered TOTAL must exceed MERIT width.");

            // Verify headers never split mid-word in actual CPDF streams (no ROL/L or STUDE/NT)
            $this->assertStringContainsString('ROLL', $pages[1]['text'], "{$scenario['label']} Page 1 header must keep ROLL intact.");
            $this->assertStringContainsString('STUDENT', $pages[1]['text'], "{$scenario['label']} Page 1 header must keep STUDENT intact.");
            $this->assertStringNotContainsString("STUDE\n", $pages[1]['text'], "{$scenario['label']} Page 1 must never split STUDENT mid-word.");

            for ($p = 1; $p <= $pageCount; $p++) {
                $pageText = $pages[$p]['text'];
                if ($p < $pageCount) {
                    $this->assertStringNotContainsString("Class Teacher's Signature", $pageText, "{$scenario['label']} intermediate page {$p} must not contain signatures.");
                    $this->assertStringNotContainsString("Principal's Signature", $pageText, "{$scenario['label']} intermediate page {$p} must not contain signatures.");
                } else {
                    $this->assertStringContainsString("Class Teacher's Signature", $pageText, "{$scenario['label']} final page missing Class Teacher's Signature.");
                    $this->assertStringContainsString("Exam Controller's Signature", $pageText, "{$scenario['label']} final page missing Exam Controller's Signature.");
                    $this->assertStringContainsString("Principal's Signature", $pageText, "{$scenario['label']} final page missing Principal's Signature.");

                    $sigY = $pages[$p]['signature_y'];
                    $this->assertNotNull($sigY);
                    $this->assertLessThan(80.0, $sigY);

                    $lastRowY = $pages[$p]['lowest_student_y'];
                    if ($lastRowY !== null) {
                        $this->assertGreaterThan(
                            $sigY + 25.0,
                            $lastRowY,
                            "{$scenario['label']} final student row (y={$lastRowY}) overlapped signature (y={$sigY})"
                        );
                    }
                }
            }
        }
    }

    /**
     * Test 8: GET /tabulation renders both Single Exam (default) and Combined (Multi-Term) mode switcher.
     */
    public function test_tabulation_index_renders_single_default_and_combined_mode_switcher(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('results.tabulation'));
        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('Single Exam', $html);
        $this->assertStringContainsString('Combined (Multi-Term)', $html);
        $this->assertStringContainsString(route('results.tabulation.generate'), $html);
        $this->assertStringContainsString(route('results.tabulation.combined.generate'), $html);
        $this->assertStringContainsString("tabulationMode: 'single'", $html);
    }

    /**
     * Decode UTF-16BE CPDF text streams per page so tests inspect actual rendered page text & Y coordinates.
     *
     * @return array<int, array{text: string, signature_y: ?float, lowest_student_y: ?float}>
     */
    private function extractDecodedCpdfPages($pdf, int $summaryColCount = 7): array
    {
        $cpdf = $pdf->getDomPDF()->getCanvas()->get_cpdf();
        $result = [];
        $pageNum = 0;

        foreach ($cpdf->objects as $obj) {
            if (($obj['t'] ?? '') !== 'page') {
                continue;
            }
            $pageNum++;
            $raw = '';
            foreach ($obj['info']['contents'] ?? [] as $cid) {
                $raw .= ($cpdf->objects[$cid]['c'] ?? '') . "\n";
            }

            $decoded = preg_replace_callback('/\((?:\\\\.|[^\\\\()])*\)/s', static function (array $m): string {
                $inner = substr($m[0], 1, -1);
                $unescaped = str_replace(['\\(', '\\)', '\\\\', '\\r', '\\n'], ['(', ')', '\\', "\r", "\n"], $inner);
                if (strlen($unescaped) >= 2 && strlen($unescaped) % 2 === 0 && str_contains($unescaped, "\x00")) {
                    $utf8 = @mb_convert_encoding($unescaped, 'UTF-8', 'UTF-16BE');

                    return '(' . str_replace(['(', ')'], ['[', ']'], $utf8) . ')';
                }

                return $m[0];
            }, $raw);

            $sigY = null;
            $lowestStudentY = null;
            $allTokens = [];

            if (preg_match_all('/BT\s+([0-9.-]+)\s+([0-9.-]+)\s+Td.*?\[(.*?)\]\s*TJ\s*ET/s', (string) $decoded, $blocks, PREG_SET_ORDER)) {
                foreach ($blocks as $b) {
                    $y = (float) $b[2];
                    preg_match_all('/\(([^)]*)\)/', $b[3], $parts);
                    $line = implode('', $parts[1] ?? []);
                    $allTokens[] = $line;

                    if (str_contains($line, "Class Teacher's Signature") || str_contains($line, "Principal's Signature")) {
                        $sigY = $y;
                    }
                    if (str_contains($line, 'Student ') && str_contains($line, 'Roll ')) {
                        if ($lowestStudentY === null || $y < $lowestStudentY) {
                            $lowestStudentY = $y;
                        }
                    }
                }
            }

            $xs = [];
            if (preg_match_all('/([0-9.]+)\s+([0-9.]+)\s+m\s+([0-9.]+)\s+([0-9.]+)\s+l/', $raw, $lines, PREG_SET_ORDER)) {
                foreach ($lines as $ln) {
                    $x1 = (float) $ln[1];
                    $y1 = (float) $ln[2];
                    $x2 = (float) $ln[3];
                    $y2 = (float) $ln[4];
                    if (abs($x1 - $x2) < 0.1 && abs($y1 - $y2) >= 12.0 && max($y1, $y2) <= 512.0 && min($y1, $y2) >= 420.0) {
                        $xs[round($x1, 1)] = true;
                    }
                }
            }
            $xList = array_keys($xs);
            sort($xList);
            $cleanX = [];
            foreach ($xList as $xCoord) {
                if (empty($cleanX) || ($xCoord - end($cleanX)) > 2.0) {
                    $cleanX[] = $xCoord;
                }
            }
            $colWidthsPt = [];
            for ($i = 1; $i < count($cleanX); $i++) {
                $colWidthsPt[] = round($cleanX[$i] - $cleanX[$i - 1], 1);
            }

            $result[$pageNum] = [
                'text'                  => implode("\n", $allTokens),
                'signature_y'           => $sigY,
                'lowest_student_y'      => $lowestStudentY,
                'summary_col_widths_pt' => count($colWidthsPt) >= $summaryColCount ? array_slice($colWidthsPt, -$summaryColCount) : [],
            ];
        }

        return $result;
    }
}
