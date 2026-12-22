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
use App\Services\Results\AcademicProgressReportService;
use Barryvdh\DomPDF\PDF as DomPdfInstance;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarksheetHubBranchFilterTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Branch $branchJalalpur;
    protected Branch $branchEkdanto;
    protected SessionYear $session2026;
    protected SessionYear $session2027;
    protected Classes $clsPlay;
    protected Classes $clsNursery;
    protected Section $secJalPlay;
    protected Section $secEkdPlay;
    protected Section $secJalNursery2027;
    protected Exam $exam1;
    protected Exam $exam2;
    protected Exam $exam3;
    protected Subject $subBangla;

    protected Student $jalRoll1;
    protected Student $jalRoll2;
    protected Student $ekdRoll1;
    protected Student $ekdRoll2;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']);
        $this->admin = User::create([
            'name' => 'Results Admin',
            'email' => 'res_admin@macs.test',
            'password' => bcrypt('secret'),
        ]);
        $this->admin->assignRole($adminRole);

        $this->branchJalalpur = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->admin->id]);
        $this->branchEkdanto = Branch::create(['branch_name' => 'Ekdanto Branch', 'user_id' => $this->admin->id]);

        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->admin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->admin->id]);

        $this->clsPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->admin->id]);
        $this->clsNursery = Classes::create(['class_name' => 'Nursery', 'user_id' => $this->admin->id]);

        $this->secJalPlay = Section::create([
            'section_name' => 'Jalalpur-A',
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'user_id' => $this->admin->id,
        ]);
        $this->secEkdPlay = Section::create([
            'section_name' => 'Ekdanto-A',
            'class_id' => $this->clsPlay->id,
            'session_year_id' => $this->session2026->id,
            'user_id' => $this->admin->id,
        ]);
        $this->secJalNursery2027 = Section::create([
            'section_name' => 'Nursery-A',
            'class_id' => $this->clsNursery->id,
            'session_year_id' => $this->session2027->id,
            'user_id' => $this->admin->id,
        ]);

        // Only Session 2026 has exams; Session 2027 has ZERO exams.
        $this->exam1 = Exam::create([
            'name' => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status' => 'upcoming',
        ]);
        $this->exam2 = Exam::create([
            'name' => '2nd Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status' => 'upcoming',
        ]);
        $this->exam3 = Exam::create([
            'name' => 'Annual Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status' => 'upcoming',
        ]);

        $this->subBangla = Subject::create([
            'class_id' => $this->clsPlay->id,
            'subject_name' => 'Bangla',
            'subject_code' => '101',
            'status' => 'Active',
            'user_id' => $this->admin->id,
        ]);

        ExamSchedule::create([
            'branch_id' => $this->branchJalalpur->id,
            'class_id' => $this->clsPlay->id,
            'subject_id' => $this->subBangla->id,
            'full_marks' => 100,
        ]);
        ExamSchedule::create([
            'branch_id' => $this->branchEkdanto->id,
            'class_id' => $this->clsPlay->id,
            'subject_id' => $this->subBangla->id,
            'full_marks' => 100,
        ]);

        // Seed Roll 1 & Roll 2 in BOTH branches
        $this->jalRoll1 = $this->makeStudent('JAL-001', 'Jalalpur Top', $this->branchJalalpur, $this->secJalPlay, '1');
        $this->jalRoll2 = $this->makeStudent('JAL-002', 'Jalalpur Second', $this->branchJalalpur, $this->secJalPlay, '2');

        $this->ekdRoll1 = $this->makeStudent('EKD-001', 'Ekdanto Second', $this->branchEkdanto, $this->secEkdPlay, '1');
        $this->ekdRoll2 = $this->makeStudent('EKD-002', 'Ekdanto Top', $this->branchEkdanto, $this->secEkdPlay, '2');

        // Distinct marks so branch top marks & ranks are provably isolated:
        // Jalalpur: Roll 1 = 98 (A+, Rank 1), Roll 2 = 75 (A, Rank 2) -> Branch Top = 98
        // Ekdanto:  Roll 1 = 72 (A, Rank 2),  Roll 2 = 84 (A+, Rank 1) -> Branch Top = 84
        foreach ([$this->exam1, $this->exam2, $this->exam3] as $exam) {
            $this->makeMark($this->jalRoll1, $exam, 98, 'A+', 5.0);
            $this->makeMark($this->jalRoll2, $exam, 75, 'A', 4.0);
            $this->makeMark($this->ekdRoll1, $exam, 72, 'A', 4.0);
            $this->makeMark($this->ekdRoll2, $exam, 84, 'A+', 5.0);
        }
    }

    private function makeStudent(string $identity, string $name, Branch $branch, Section $section, string $roll): Student
    {
        return Student::create([
            'user_id' => $this->admin->id,
            'student_identity' => $identity,
            'student_name' => $name,
            'roll_number' => $roll,
            'dob' => '2019-01-10',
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

    private function makeMark(Student $student, Exam $exam, float $total, string $grade, float $gp): Mark
    {
        return Mark::create([
            'session_year_id' => $student->session_year_id,
            'branch_id' => $student->branch_id,
            'exam_id' => $exam->id,
            'class_id' => $student->class_id,
            'section_id' => $student->section_id,
            'subject_id' => $this->subBangla->id,
            'student_id' => $student->id,
            'ct_mark' => 0,
            'written_mark' => $total,
            'mcq_mark' => 0,
            'total_mark' => $total,
            'letter_grade' => $grade,
            'grade_point' => $gp,
            'is_absent' => 0,
        ]);
    }

    /**
     * Swap AcademicProgressReportService with a lightweight capturing subclass so tests inspect
     * exact report payloads AND rendered Blade HTML without relying on binary PDF text extraction.
     *
     * @return object{singleReports: array<int, array<string, mixed>>, combinedReports: array<int, array<string, mixed>>, lastHtml: string}
     */
    private function bindCapturingReportService(): object
    {
        $capture = new class {
            public array $singleReports = [];
            public array $combinedReports = [];
            public string $lastHtml = '';
        };

        $service = new class($capture) extends AcademicProgressReportService {
            public function __construct(private object $capture)
            {
            }

            public function renderSingleReportPdf(array $reports, ?string $publishDateFormatted = null): DomPdfInstance
            {
                $this->capture->singleReports = $reports;
                $this->capture->lastHtml = view('pages.results.marksheet_single_pdf', array_merge([
                    'reports' => $reports,
                    'publishDateFormatted' => $publishDateFormatted ?? '22 Dec, 2026',
                ], self::getFontPaths()))->render();

                return \Mockery::mock(DomPdfInstance::class, function ($mock): void {
                    $mock->shouldReceive('stream')->andReturn(response('%PDF-FAKE-SINGLE', 200, ['Content-Type' => 'application/pdf']));
                });
            }

            public function renderCombinedReportPdf(array $reports, ?string $publishDateFormatted = null): DomPdfInstance
            {
                $this->capture->combinedReports = $reports;
                $this->capture->lastHtml = view('pages.results.marksheet_combined_pdf', array_merge([
                    'reports' => $reports,
                    'publishDateFormatted' => $publishDateFormatted ?? '22 Dec, 2026',
                ], self::getFontPaths()))->render();

                return \Mockery::mock(DomPdfInstance::class, function ($mock): void {
                    $mock->shouldReceive('stream')->andReturn(response('%PDF-FAKE-COMBINED', 200, ['Content-Type' => 'application/pdf']));
                });
            }
        };

        $this->app->instance(AcademicProgressReportService::class, $service);

        return $capture;
    }

    public function test_hub_defaults_to_latest_session_with_exams_and_jalalpur_branch_with_dynamic_exam_payload(): void
    {
        $res = $this->actingAs($this->admin)->get(route('results.index'));

        $res->assertOk();
        $this->assertSame($this->session2026->id, $res->viewData('defaultSessionId'));
        $this->assertSame($this->branchJalalpur->id, $res->viewData('defaultBranchId'));

        $examsPayload = $res->viewData('examsPayload');
        $this->assertCount(3, $examsPayload);
        foreach ($examsPayload as $row) {
            $this->assertSame($this->session2026->id, $row['session_year_id']);
        }

        $html = $res->getContent();
        $this->assertStringContainsString('name="branch_id"', $html);
        $this->assertStringContainsString('Jalalpur Branch', $html);
        $this->assertStringContainsString('Ekdanto Branch', $html);
        $this->assertStringContainsString('No exams found for selected session', $html);
        $this->assertStringNotContainsString('<select', strtolower($html));
    }

    public function test_same_roll_lookup_is_strictly_isolated_by_branch_and_requires_branch_id(): void
    {
        // Missing branch_id is rejected cleanly on both Single & Combined
        $this->actingAs($this->admin)
            ->from(route('results.index'))
            ->post(route('results.generate'), [
                'report_type' => 'single',
                'session_year_id' => $this->session2026->id,
                'exam_id' => $this->exam1->id,
                'class_id' => $this->clsPlay->id,
                'student_identity' => '1',
            ])
            ->assertRedirect(route('results.index'))
            ->assertSessionHasErrors('branch_id');

        $this->actingAs($this->admin)
            ->from(route('results.index'))
            ->post(route('results.generate'), [
                'report_type' => 'combined',
                'session_year_id' => $this->session2026->id,
                'class_id' => $this->clsPlay->id,
                'student_identity' => '1',
            ])
            ->assertRedirect(route('results.index'))
            ->assertSessionHasErrors('branch_id');

        $capture = $this->bindCapturingReportService();

        // Ekdanto Roll 1 -> ONLY ekdRoll1 (Single)
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchEkdanto->id,
            'exam_id' => $this->exam1->id,
            'class_id' => $this->clsPlay->id,
            'student_identity' => '1',
        ])->assertOk();
        $this->assertCount(1, $capture->singleReports);
        $this->assertSame('EKD-001', $capture->singleReports[0]['student']->student_identity);
        $this->assertSame(2, $capture->singleReports[0]['totalClassStudents']);
        $this->assertEquals(84.0, (float) $capture->singleReports[0]['subjectResults'][0]['top_mark']);
        $this->assertSame(2, $capture->singleReports[0]['meritPosition']['class_wise']);

        // Jalalpur Roll 1 -> ONLY jalRoll1 (Single)
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'exam_id' => $this->exam1->id,
            'class_id' => $this->clsPlay->id,
            'student_identity' => '1',
        ])->assertOk();
        $this->assertCount(1, $capture->singleReports);
        $this->assertSame('JAL-001', $capture->singleReports[0]['student']->student_identity);
        $this->assertSame(2, $capture->singleReports[0]['totalClassStudents']);
        $this->assertEquals(98.0, (float) $capture->singleReports[0]['subjectResults'][0]['top_mark']);
        $this->assertSame(1, $capture->singleReports[0]['meritPosition']['class_wise']);

        // Ekdanto Roll 1 -> ONLY ekdRoll1 (Combined)
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'combined',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchEkdanto->id,
            'class_id' => $this->clsPlay->id,
            'student_identity' => '1',
        ])->assertOk();
        $this->assertCount(1, $capture->combinedReports);
        $this->assertSame('EKD-001', $capture->combinedReports[0]['student']->student_identity);
        $this->assertSame(2, $capture->combinedReports[0]['totalClassStudents']);
    }

    public function test_bulk_generation_isolates_cohort_top_marks_and_merit_strictly_by_branch(): void
    {
        $capture = $this->bindCapturingReportService();

        // Bulk Single for Ekdanto
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchEkdanto->id,
            'exam_id' => $this->exam1->id,
            'class_id' => $this->clsPlay->id,
        ])->assertOk();

        $ids = collect($capture->singleReports)->map(fn ($r) => $r['student']->student_identity)->sort()->values()->all();
        $this->assertSame(['EKD-001', 'EKD-002'], $ids);
        foreach ($capture->singleReports as $report) {
            $this->assertSame(2, $report['totalClassStudents']);
            $this->assertEquals(84.0, (float) $report['subjectResults'][0]['top_mark']);
        }

        // Bulk Combined for Ekdanto
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'combined',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchEkdanto->id,
            'class_id' => $this->clsPlay->id,
        ])->assertOk();

        $combIds = collect($capture->combinedReports)->map(fn ($r) => $r['student']->student_identity)->sort()->values()->all();
        $this->assertSame(['EKD-001', 'EKD-002'], $combIds);
        foreach ($capture->combinedReports as $report) {
            $this->assertSame(2, $report['totalClassStudents']);
        }
    }

    public function test_historical_promoted_2026_student_still_resolves_with_branch_filter(): void
    {
        // Promote jalRoll1 from 2026 Play -> 2027 Nursery
        StudentAcademicHistory::create([
            'student_id' => $this->jalRoll1->id,
            'session_year_id' => $this->session2026->id,
            'class_id' => $this->clsPlay->id,
            'section_id' => $this->secJalPlay->id,
            'branch_id' => $this->branchJalalpur->id,
            'roll_number' => '1',
            'status' => 'Promoted',
        ]);
        $this->jalRoll1->update([
            'session_year_id' => $this->session2027->id,
            'class_id' => $this->clsNursery->id,
            'section_id' => $this->secJalNursery2027->id,
            'roll_number' => '5',
        ]);

        $capture = $this->bindCapturingReportService();

        // Single 2026 lookup by historical Roll 1 + Jalalpur Branch
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'exam_id' => $this->exam1->id,
            'class_id' => $this->clsPlay->id,
            'student_identity' => '1',
        ])->assertOk();
        $this->assertCount(1, $capture->singleReports);
        $this->assertSame('JAL-001', $capture->singleReports[0]['student']->student_identity);
        $this->assertSame('Play', $capture->singleReports[0]['student']->schoolClass->class_name);

        // Combined 2026 lookup by student_identity + Jalalpur Branch
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'combined',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'student_identity' => 'JAL-001',
        ])->assertOk();
        $this->assertCount(1, $capture->combinedReports);
        $this->assertSame('JAL-001', $capture->combinedReports[0]['student']->student_identity);
        $this->assertSame('Play', $capture->combinedReports[0]['student']->schoolClass->class_name);
    }

    public function test_session_exam_mismatch_guard_and_dynamic_pdf_branch_headers(): void
    {
        $capture = $this->bindCapturingReportService();

        // Mismatched session (2027) + exam (1st Term Exam 2026) is rejected cleanly
        $this->actingAs($this->admin)
            ->from(route('results.index'))
            ->post(route('results.generate'), [
                'report_type' => 'single',
                'session_year_id' => $this->session2027->id,
                'branch_id' => $this->branchJalalpur->id,
                'exam_id' => $this->exam1->id,
                'class_id' => $this->clsPlay->id,
                'student_identity' => 'JAL-001',
            ])
            ->assertRedirect(route('results.index'))
            ->assertSessionHasErrors('exam_id');

        // Combined mode on session 2027 (0 exams) fails cleanly
        $this->actingAs($this->admin)
            ->from(route('results.index'))
            ->post(route('results.generate'), [
                'report_type' => 'combined',
                'session_year_id' => $this->session2027->id,
                'branch_id' => $this->branchJalalpur->id,
                'class_id' => $this->clsPlay->id,
            ])
            ->assertRedirect(route('results.index'))
            ->assertSessionHasErrors('session_year_id');

        // Ekdanto Single PDF Header -> dynamic Ekdanto Branch, NO hardcoded Jalalpur
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchEkdanto->id,
            'exam_id' => $this->exam1->id,
            'class_id' => $this->clsPlay->id,
            'student_identity' => '1',
        ])->assertOk();
        $this->assertStringContainsString('Ekdanto Branch • Pabna Sadar, Pabna • Bangladesh', $capture->lastHtml);
        $this->assertStringNotContainsString('Jalalpur, Pabna Sadar, Pabna', $capture->lastHtml);

        // Ekdanto Combined PDF Header -> dynamic Ekdanto Branch, NO hardcoded Jalalpur
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'combined',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchEkdanto->id,
            'class_id' => $this->clsPlay->id,
            'student_identity' => '1',
        ])->assertOk();
        $this->assertStringContainsString('Ekdanto Branch • Pabna Sadar, Pabna • Bangladesh', $capture->lastHtml);
        $this->assertStringNotContainsString('Jalalpur, Pabna Sadar, Pabna', $capture->lastHtml);

        // Jalalpur Single PDF Header -> preserves Jalalpur, Pabna Sadar, Pabna • Bangladesh
        $this->actingAs($this->admin)->post(route('results.generate'), [
            'report_type' => 'single',
            'session_year_id' => $this->session2026->id,
            'branch_id' => $this->branchJalalpur->id,
            'exam_id' => $this->exam1->id,
            'class_id' => $this->clsPlay->id,
            'student_identity' => '1',
        ])->assertOk();
        $this->assertStringContainsString('Jalalpur, Pabna Sadar, Pabna • Bangladesh', $capture->lastHtml);
    }
}
