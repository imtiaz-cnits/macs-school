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
use App\Models\Website\WebPublishedResult;
use App\Services\Results\AcademicProgressReportService;
use App\Services\Website\PublicResultSearchService;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\View;
use ReflectionMethod;
use Tests\TestCase;

class CombinedMarksheetReportTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private Branch $branch;
    private SessionYear $session2026;
    private Classes $classNine;
    private Section $sectionA;
    private Exam $exam1;
    private Exam $exam2;
    private Exam $exam3;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::create([
            'name'     => 'MACS Admin',
            'email'    => 'admin_combined_test@macsschool.com',
            'password' => bcrypt('secret'),
        ]);

        $this->branch = Branch::create([
            'branch_name' => 'Jalalpur Branch',
            'status'      => 'Active',
            'user_id'     => $this->adminUser->id,
        ]);

        $this->session2026 = SessionYear::create([
            'session_name' => '2026',
            'status'       => 'Active',
            'user_id'      => $this->adminUser->id,
        ]);

        $this->classNine = Classes::create([
            'class_name' => 'Nine',
            'status'     => 'Active',
            'user_id'    => $this->adminUser->id,
        ]);

        $this->sectionA = Section::create([
            'section_name' => 'Section A',
            'class_id'     => $this->classNine->id,
            'status'       => 'Active',
            'user_id'      => $this->adminUser->id,
        ]);

        $this->exam1 = Exam::create(['name' => '1st Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'upcoming']);
        $this->exam2 = Exam::create(['name' => '2nd Term Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'upcoming']);
        $this->exam3 = Exam::create(['name' => 'Annual Exam 2026', 'session_year_id' => $this->session2026->id, 'status' => 'upcoming']);

        $this->student = Student::create([
            'student_identity'      => '26020900511',
            'student_name'          => 'Md. Saifuddin Disan',
            'roll_number'           => 30,
            'dob'                   => '2011-01-01',
            'gender'                => 'Male',
            'religion'              => 'Islam',
            'father_name'           => 'Md. Father',
            'father_mobile'         => '01710000030',
            'mother_name'           => 'Mst. Mother',
            'mother_mobile'         => '01720000030',
            'guardian_name'         => 'Md. Father',
            'guardian_mobile'       => '01710000030',
            'branch_id'             => $this->branch->id,
            'session_year_id'       => $this->session2026->id,
            'class_id'              => $this->classNine->id,
            'section_id'            => $this->sectionA->id,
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
            'user_id'               => $this->adminUser->id,
        ]);
    }

    /**
     * Test 1: buildCombinedReportData() computes exact per-subject LG/GP (including 50-mark ICT & 100-mark subjects),
     * exact per-term totals (T1 + T2 + T3 === Final), and exact per-term GPA/LG matching buildSingleReportData().
     */
    public function test_combined_report_computes_per_term_lg_gp_totals_and_matches_single_report_parity(): void
    {
        $subSpecs = [
            // [name, full, t1_total, t2_total, t3_total]
            ['বাংলা ১ম পত্র', 100, 82.0, 65.0, 74.0], // T1: A+(5.0), T2: A-(3.5), T3: A(4.0)
            ['ধর্ম শিক্ষা', 100, 75.0, 20.0, 55.0],   // T1: A(4.0),  T2: F(0.0),  T3: B(3.0)
            ['তথ্য ও যোগাযোগ প্রযুক্তি', 50, 41.0, 38.0, 40.0], // 50-mark! T1: 82%=A+(5.0), T2: 76%=A(4.0), T3: 80%=A+(5.0)
        ];

        $schedules = collect();
        $topTerm3 = collect();
        $topCombined = collect();

        foreach ($subSpecs as [$name, $full, $t1, $t2, $t3]) {
            $sub = Subject::create([
                'class_id'     => $this->classNine->id,
                'subject_name' => $name,
                'subject_type' => 'Theory',
                'status'       => 'Active',
                'user_id'      => $this->adminUser->id,
            ]);

            $sch = ExamSchedule::create([
                'branch_id'     => $this->branch->id,
                'class_id'      => $this->classNine->id,
                'subject_id'    => $sub->id,
                'full_marks'    => $full,
                'pass_marks'    => (int) ceil($full * 0.33),
                'ct_marks'      => 10,
                'mcq_marks'     => 20,
                'written_marks' => max(0, $full - 30),
            ]);
            $schedules->put($sub->id, $sch);

            foreach ([[$this->exam1, $t1], [$this->exam2, $t2], [$this->exam3, $t3]] as [$exam, $tot]) {
                Mark::create([
                    'session_year_id' => $this->session2026->id,
                    'branch_id'       => $this->branch->id,
                    'exam_id'         => $exam->id,
                    'class_id'        => $this->classNine->id,
                    'section_id'      => $this->sectionA->id,
                    'subject_id'      => $sub->id,
                    'student_id'      => $this->student->id,
                    'ct_mark'         => 5.00,
                    'mcq_mark'        => 10.00,
                    'written_mark'    => max(0.0, $tot - 15.0),
                    'total_mark'      => $tot,
                    'letter_grade'    => 'A',
                    'grade_point'     => 4.00,
                    'is_absent'       => 0,
                ]);
            }

            $topTerm3->put($sub->id, $t3);
            $topCombined->put($sub->id, $t1 + $t2 + $t3);
        }

        $controller = app(ResultController::class);
        $combinedMethod = new ReflectionMethod($controller, 'buildCombinedReportData');
        $combinedMethod->setAccessible(true);

        $singleMethod = new ReflectionMethod($controller, 'buildSingleReportData');
        $singleMethod->setAccessible(true);

        $combined = $combinedMethod->invoke(
            $controller,
            $this->student->fresh(['schoolClass', 'branch', 'section', 'shift', 'sessionYear']),
            $this->session2026,
            $this->exam1,
            $this->exam2,
            $this->exam3,
            $schedules,
            $topTerm3,
            $topCombined,
            1,
            '',
            '',
            []
        );

        $single1 = $singleMethod->invoke($controller, $this->student, $this->exam1, $this->session2026, $schedules, collect(), 1, '', '', []);
        $single2 = $singleMethod->invoke($controller, $this->student, $this->exam2, $this->session2026, $schedules, collect(), 1, '', '', []);
        $single3 = $singleMethod->invoke($controller, $this->student, $this->exam3, $this->session2026, $schedules, collect(), 1, '', '', []);

        // Exact term totals & additive invariant
        $this->assertEquals(198.0, $combined['term1TotalMarks']); // 82 + 75 + 41
        $this->assertEquals(123.0, $combined['term2TotalMarks']); // 65 + 20 + 38
        $this->assertEquals(169.0, $combined['term3TotalMarks']); // 74 + 55 + 40
        $this->assertEquals(490.0, $combined['grandTotalMarks']);
        $this->assertSame(
            round($combined['term1TotalMarks'] + $combined['term2TotalMarks'] + $combined['term3TotalMarks'], 1),
            round($combined['grandTotalMarks'], 1)
        );

        // Per-term GPA & Final Grade match buildSingleReportData() 100%
        $this->assertTrue($combined['term1HasMarks']);
        $this->assertTrue($combined['term2HasMarks']);
        $this->assertTrue($combined['term3HasMarks']);

        // Term 1: (5.0 + 4.0 + 5.0) / 3 = 4.67 -> A
        $this->assertSame($single1['cgpa'], $combined['term1Cgpa']);
        $this->assertSame($single1['finalGrade'], $combined['term1FinalGrade']);
        $this->assertSame(4.67, $combined['term1Cgpa']);
        $this->assertSame('A', $combined['term1FinalGrade']);

        // Term 2: has 20/100 (F) -> GPA 0.00, Final Grade F
        $this->assertSame($single2['cgpa'], $combined['term2Cgpa']);
        $this->assertSame($single2['finalGrade'], $combined['term2FinalGrade']);
        $this->assertSame(0.00, $combined['term2Cgpa']);
        $this->assertSame('F', $combined['term2FinalGrade']);

        // Term 3: (4.0 + 3.0 + 5.0) / 3 = 4.00 -> A
        $this->assertSame($single3['cgpa'], $combined['term3Cgpa']);
        $this->assertSame($single3['finalGrade'], $combined['term3FinalGrade']);
        $this->assertSame(4.00, $combined['term3Cgpa']);
        $this->assertSame('A', $combined['term3FinalGrade']);

        // Check per-subject LG/GP including 50-mark ICT & Religious Studies
        $ictRow = collect($combined['combinedSubjectResults'])->firstWhere('subject_name', 'Information & Communication Tech (ICT)');
        $this->assertNotNull($ictRow);
        $this->assertSame('A+', $ictRow['term1']['letter_grade']);
        $this->assertSame(5.0, $ictRow['term1']['grade_point']);
        $this->assertSame('A', $ictRow['term2']['letter_grade']);
        $this->assertSame(4.0, $ictRow['term2']['grade_point']);
        $this->assertSame('A+', $ictRow['term3']['letter_grade']);
        $this->assertSame(5.0, $ictRow['term3']['grade_point']);

        $relRow = collect($combined['combinedSubjectResults'])->firstWhere('subject_name', 'Religious Studies');
        $this->assertNotNull($relRow);
        $this->assertSame('A', $relRow['term1']['letter_grade']);
        $this->assertSame('F', $relRow['term2']['letter_grade']);
        $this->assertSame('B', $relRow['term3']['letter_grade']);
    }

    /**
     * Test 2: Rendered HTML of marksheet_combined_pdf has strictly 25 columns across thead/tbody/footer,
     * shows LG & GP for Term 1 & 2, shows all 3 numeric Term Totals, drops TOP from 3rd Term only,
     * and renders '-' cleanly for an unheld 3rd Term (keeping 0.0 in footer TOTAL).
     */
    public function test_combined_view_renders_exact_25_columns_term_totals_unheld_term_dashes_and_no_term3_top(): void
    {
        $sub1 = Subject::create(['class_id' => $this->classNine->id, 'subject_name' => 'বাংলা ১ম পত্র', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $sub2 = Subject::create(['class_id' => $this->classNine->id, 'subject_name' => 'ধর্ম শিক্ষা', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->adminUser->id]);

        // Term 1 has a 0.00 score on sub2 (held exam -> must show 0.0 | F | 0.00), Term 2 held, Term 3 UNHELD (0 marks!)
        Mark::create(['session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'exam_id' => $this->exam1->id, 'class_id' => $this->classNine->id, 'section_id' => $this->sectionA->id, 'subject_id' => $sub1->id, 'student_id' => $this->student->id, 'ct_mark' => 8, 'mcq_mark' => 12, 'written_mark' => 60, 'total_mark' => 80, 'letter_grade' => 'A+', 'grade_point' => 5.0, 'is_absent' => 0]);
        Mark::create(['session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'exam_id' => $this->exam1->id, 'class_id' => $this->classNine->id, 'section_id' => $this->sectionA->id, 'subject_id' => $sub2->id, 'student_id' => $this->student->id, 'ct_mark' => 0, 'mcq_mark' => 0, 'written_mark' => 0, 'total_mark' => 0, 'letter_grade' => 'F', 'grade_point' => 0.0, 'is_absent' => 1]);

        Mark::create(['session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'exam_id' => $this->exam2->id, 'class_id' => $this->classNine->id, 'section_id' => $this->sectionA->id, 'subject_id' => $sub1->id, 'student_id' => $this->student->id, 'ct_mark' => 7, 'mcq_mark' => 13, 'written_mark' => 55, 'total_mark' => 75, 'letter_grade' => 'A', 'grade_point' => 4.0, 'is_absent' => 0]);
        Mark::create(['session_year_id' => $this->session2026->id, 'branch_id' => $this->branch->id, 'exam_id' => $this->exam2->id, 'class_id' => $this->classNine->id, 'section_id' => $this->sectionA->id, 'subject_id' => $sub2->id, 'student_id' => $this->student->id, 'ct_mark' => 6, 'mcq_mark' => 10, 'written_mark' => 50, 'total_mark' => 66, 'letter_grade' => 'A-', 'grade_point' => 3.5, 'is_absent' => 0]);

        $controller = app(ResultController::class);
        $combinedMethod = new ReflectionMethod($controller, 'buildCombinedReportData');
        $combinedMethod->setAccessible(true);

        $report = $combinedMethod->invoke(
            $controller,
            $this->student->fresh(['schoolClass', 'branch', 'section', 'shift', 'sessionYear']),
            $this->session2026,
            $this->exam1,
            $this->exam2,
            $this->exam3,
            collect(),
            collect(),
            collect([$sub1->id => 155.0, $sub2->id => 66.0]),
            1,
            '',
            '',
            []
        );

        $this->assertTrue($report['term1HasMarks']);
        $this->assertTrue($report['term2HasMarks']);
        $this->assertFalse($report['term3HasMarks']);
        $this->assertSame('-', $report['term3FinalGrade']);

        $html = view('pages.results.marksheet_combined_pdf', array_merge(
            ['reports' => [$report]],
            ResultController::getFontPaths()
        ))->render();

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        // Verify <colgroup> has 25 columns
        $this->assertSame(25, $xpath->query('//table[contains(@class,"marks-table")]/colgroup/col')->length);

        // Verify Header Row 1 colspan sum === 25 and 3rd Term colspan === 6 (not 7)
        $headRow1Cells = $xpath->query('//table[contains(@class,"marks-table")]/thead/tr[1]/th');
        $row1SpanSum = 0;
        $term3Colspan = null;
        $finalColspan = null;
        foreach ($headRow1Cells as $th) {
            $span = (int) ($th->getAttribute('colspan') ?: 1);
            $row1SpanSum += $span;
            $text = trim($th->textContent);
            if (stripos($text, '3rd Term') !== false) {
                $term3Colspan = $span;
            }
            if (stripos($text, 'Final Combined') !== false) {
                $finalColspan = $span;
            }
        }
        $this->assertSame(25, $row1SpanSum);
        $this->assertSame(6, $term3Colspan);
        $this->assertSame(4, $finalColspan);

        // Verify Header Row 2 has 22 sub-headers (+3 rowspan=2 cols = 25), NO Top under Term 3, YES Top under Final
        $headRow2Cells = $xpath->query('//table[contains(@class,"marks-table")]/thead/tr[2]/th');
        $this->assertSame(22, $headRow2Cells->length);
        $term3SubHeaders = [];
        $finalSubHeaders = [];
        foreach ($headRow2Cells as $th) {
            $cls = $th->getAttribute('class');
            if (str_contains($cls, 'sub-head-term3')) {
                $term3SubHeaders[] = trim($th->textContent);
            }
            if (str_contains($cls, 'sub-head-final')) {
                $finalSubHeaders[] = trim($th->textContent);
            }
        }
        $this->assertSame(['CT', 'MT', 'Term', 'Total', 'LG', 'GP'], $term3SubHeaders);
        $this->assertSame(['Total', 'LG', 'GP', 'Top'], $finalSubHeaders);

        // Verify every subject row has strictly 25 <td> cells
        $bodyRows = $xpath->query('//table[contains(@class,"marks-table")]/tbody/tr[not(contains(@class,"total-summary-row"))]');
        $this->assertSame(2, $bodyRows->length);
        foreach ($bodyRows as $tr) {
            $tds = $xpath->query('./td', $tr);
            $this->assertSame(25, $tds->length);
            // Term 3 cells (indices 15..20) must all be '-' because Term 3 is unheld!
            for ($c = 15; $c <= 20; $c++) {
                $this->assertSame('-', trim($tds->item($c)->textContent), "Expected '-' in unheld Term 3 col {$c}");
            }
        }

        // Row 2 (sub2 Religious Studies) had 0.0 in held Term 1 -> must show 0.0 | F | 0.00 (NOT '-')
        $row2Tds = $xpath->query('./td', $bodyRows->item(1));
        $this->assertSame('Religious Studies', trim($row2Tds->item(1)->textContent));
        $this->assertSame('0.0', trim($row2Tds->item(6)->textContent));  // Term 1 Total
        $this->assertSame('F', trim($row2Tds->item(7)->textContent));    // Term 1 LG
        $this->assertSame('0.00', trim($row2Tds->item(8)->textContent)); // Term 1 GP

        // Verify GRAND TOTAL & PERFORMANCE summary row colspan sum === 25 & exact values
        $summaryCells = $xpath->query('//table[contains(@class,"marks-table")]/tbody/tr[contains(@class,"total-summary-row")]/td');
        $summarySpanSum = 0;
        $summaryTexts = [];
        foreach ($summaryCells as $td) {
            $summarySpanSum += (int) ($td->getAttribute('colspan') ?: 1);
            $summaryTexts[] = trim($td->textContent);
        }
        $this->assertSame(25, $summarySpanSum);
        $this->assertSame([
            'GRAND TOTAL & PERFORMANCE',
            '600',
            'Term 1:', '80.0', 'F', '0.00',
            'Term 2:', '141.0', 'A-', '3.75',
            'Term 3:', '0.0', '-', '-',
            '221.0', 'F', '0.00', '',
        ], $summaryTexts);

        // Verify bold vertical group dividers (2.2px solid #002C53) and subtle group tints across thead/tbody/footer
        $this->assertStringContainsString('2.2px solid #002C53', $html);
        $this->assertGreaterThanOrEqual(4, $xpath->query('//table[contains(@class,"marks-table")]/thead/tr[1]/th[contains(@class,"group-sep-left")]')->length);
        $this->assertGreaterThanOrEqual(4, $xpath->query('//table[contains(@class,"marks-table")]/thead/tr[1]/th[contains(@class,"group-sep-right")]')->length);
        $this->assertSame(4, $xpath->query('//table[contains(@class,"marks-table")]/thead/tr[2]/th[contains(@class,"group-sep-left")]')->length);
        $this->assertSame(3, $xpath->query('//table[contains(@class,"marks-table")]/thead/tr[2]/th[contains(@class,"group-sep-right")]')->length);

        foreach ($bodyRows as $tr) {
            // 4 left-boundaries (T1 CT, T2 CT, T3 CT [unheld], Final Total) and 4 right-boundaries (Full, T1 GP, T2 GP, T3 GP [unheld])
            $this->assertSame(4, $xpath->query('./td[contains(@class,"group-sep-left")]', $tr)->length);
            $this->assertSame(4, $xpath->query('./td[contains(@class,"group-sep-right")]', $tr)->length);
            $this->assertSame(6, $xpath->query('./td[contains(@class,"term2-cell")]', $tr)->length);
            $this->assertSame(4, $xpath->query('./td[contains(@class,"final-cell")]', $tr)->length);
        }

        $this->assertSame(4, $xpath->query('//table[contains(@class,"marks-table")]/tbody/tr[contains(@class,"total-summary-row")]/td[contains(@class,"group-sep-left")]')->length);
        $this->assertSame(4, $xpath->query('//table[contains(@class,"marks-table")]/tbody/tr[contains(@class,"total-summary-row")]/td[contains(@class,"group-sep-right")]')->length);
        $this->assertSame(4, $xpath->query('//table[contains(@class,"marks-table")]/tbody/tr[contains(@class,"total-summary-row")]/td[contains(@class,"term2-cell")]')->length);
        $this->assertSame(4, $xpath->query('//table[contains(@class,"marks-table")]/tbody/tr[contains(@class,"total-summary-row")]/td[contains(@class,"final-cell")]')->length);

        // Verify signature & publish date labels
        $this->assertStringContainsString("Exam Controller's Signature", $html);
        $this->assertStringNotContainsString("Guardian's Signature", $html);
        $this->assertStringContainsString('Publish Date:', $html);
        $this->assertStringNotContainsString('Date of Issue:', $html);
    }

    /**
     * Test 3: DomPDF renders a realistic 13-subject Class Nine combined report into strictly 1 Landscape A4 page.
     */
    public function test_dompdf_renders_13_subject_combined_report_strictly_on_one_landscape_a4_page(): void
    {
        $names13 = [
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

        $schedules = collect();
        $topCombined = collect();
        foreach ($names13 as [$name, $full]) {
            $sub = Subject::create([
                'class_id'     => $this->classNine->id,
                'subject_name' => $name,
                'subject_type' => 'Theory',
                'status'       => 'Active',
                'user_id'      => $this->adminUser->id,
            ]);
            $sch = ExamSchedule::create([
                'branch_id'     => $this->branch->id,
                'class_id'      => $this->classNine->id,
                'subject_id'    => $sub->id,
                'full_marks'    => $full,
                'pass_marks'    => (int) ceil($full * 0.33),
                'ct_marks'      => 10,
                'mcq_marks'     => 20,
                'written_marks' => max(0, $full - 30),
            ]);
            $schedules->put($sub->id, $sch);

            foreach ([$this->exam1, $this->exam2] as $exam) {
                $tot = $full === 50 ? 41.0 : 68.0;
                Mark::create([
                    'session_year_id' => $this->session2026->id,
                    'branch_id'       => $this->branch->id,
                    'exam_id'         => $exam->id,
                    'class_id'        => $this->classNine->id,
                    'section_id'      => $this->sectionA->id,
                    'subject_id'      => $sub->id,
                    'student_id'      => $this->student->id,
                    'ct_mark'         => 8.00,
                    'mcq_mark'        => 14.00,
                    'written_mark'    => max(0.0, $tot - 22.0),
                    'total_mark'      => $tot,
                    'letter_grade'    => 'A-',
                    'grade_point'     => 3.50,
                    'is_absent'       => 0,
                ]);
            }
            $topCombined->put($sub->id, $full === 50 ? 88.0 : 195.0);
        }

        $controller = app(ResultController::class);
        $combinedMethod = new ReflectionMethod($controller, 'buildCombinedReportData');
        $combinedMethod->setAccessible(true);

        $report = $combinedMethod->invoke(
            $controller,
            $this->student->fresh(['schoolClass', 'branch', 'section', 'shift', 'sessionYear']),
            $this->session2026,
            $this->exam1,
            $this->exam2,
            $this->exam3,
            $schedules,
            collect(),
            $topCombined,
            30,
            '',
            '',
            []
        );

        $this->assertCount(13, $report['combinedSubjectResults']);

        $data = array_merge(['reports' => [$report]], ResultController::getFontPaths());
        $pdf = PDF::loadView('pages.results.marksheet_combined_pdf', $data)->setPaper('a4', 'landscape');
        $binary = $pdf->output();

        $this->assertStringStartsWith('%PDF-', $binary);
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }

    /**
     * Test 4: Marksheet Hub UI renders Rule-10 custom Publish Date picker, manual publish_date flows cleanly
     * into both Single & Combined Marksheets (with fallback & validation), and Public Result PDF uses published_at.
     */
    public function test_marksheet_hub_ui_manual_publish_date_endpoints_and_public_published_at(): void
    {
        $superAdminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->adminUser->assignRole($superAdminRole);
        $this->actingAs($this->adminUser);

        $sub1 = Subject::create([
            'class_id'     => $this->classNine->id,
            'subject_name' => 'Bangla 1st Paper',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->adminUser->id,
        ]);

        Mark::create([
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $this->exam1->id,
            'class_id'        => $this->classNine->id,
            'section_id'      => $this->sectionA->id,
            'subject_id'      => $sub1->id,
            'student_id'      => $this->student->id,
            'ct_mark'         => 9,
            'mcq_mark'        => 18,
            'written_mark'    => 61,
            'total_mark'      => 88,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);

        // 1. Marksheet Hub UI renders custom Rule-10 Publish Date picker (no native date input, no duplicate Alpine script)
        $uiResponse = $this->get(route('results.index'));
        $uiResponse->assertOk();
        $uiHtml = $uiResponse->getContent();
        $this->assertStringContainsString('name="publish_date"', $uiHtml);
        $this->assertStringContainsString('x-data="datePicker(form.publish_date)"', $uiHtml);
        $this->assertStringContainsString('Publish Date', $uiHtml);
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*type=["\']date["\']/i', $uiHtml);
        $this->assertSame(1, substr_count(strtolower($uiHtml), 'alpinejs'), 'Admin layout should load Alpine.js strictly once (zero duplicate script tags).');

        // 2. Invalid publish_date fails validation cleanly on both Single and Combined modes
        $this->post(route('results.generate'), [
            'report_type'      => 'single',
            'session_year_id'  => $this->session2026->id,
            'exam_id'          => $this->exam1->id,
            'student_identity' => $this->student->student_identity,
            'publish_date'     => 'not-a-valid-date',
        ])->assertSessionHasErrors('publish_date');

        $this->post(route('results.generate'), [
            'report_type'      => 'combined',
            'session_year_id'  => $this->session2026->id,
            'student_identity' => $this->student->student_identity,
            'publish_date'     => 'invalid-date',
        ])->assertSessionHasErrors('publish_date');

        // Capture rendered view variables cleanly without mocking DomPDF or services
        $capturedSingleDates = [];
        $capturedCombinedDates = [];
        View::composer('pages.results.marksheet_single_pdf', static function ($view) use (&$capturedSingleDates): void {
            $capturedSingleDates[] = $view->getData()['publishDateFormatted'] ?? null;
        });
        View::composer('pages.results.marksheet_combined_pdf', static function ($view) use (&$capturedCombinedDates): void {
            $capturedCombinedDates[] = $view->getData()['publishDateFormatted'] ?? null;
        });

        // 3. Single Marksheet endpoint with custom publish_date='2026-12-25'
        $singleRes = $this->post(route('results.generate'), [
            'report_type'      => 'single',
            'session_year_id'  => $this->session2026->id,
            'exam_id'          => $this->exam1->id,
            'student_identity' => $this->student->student_identity,
            'publish_date'     => '2026-12-25',
        ]);
        $singleRes->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $singleRes->getContent());
        $this->assertSame('25 Dec, 2026', end($capturedSingleDates));

        // 4. Combined Marksheet endpoint with custom publish_date='2026-12-25' + fallback when omitted
        $combinedRes = $this->post(route('results.generate'), [
            'report_type'      => 'combined',
            'session_year_id'  => $this->session2026->id,
            'student_identity' => $this->student->student_identity,
            'publish_date'     => '2026-12-25',
        ]);
        $combinedRes->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $combinedRes->getContent());
        $this->assertSame('25 Dec, 2026', end($capturedCombinedDates));

        $todayDhaka = Carbon::now('Asia/Dhaka')->format('d M, Y');
        $combinedDefaultRes = $this->post(route('results.generate'), [
            'report_type'      => 'combined',
            'session_year_id'  => $this->session2026->id,
            'student_identity' => $this->student->student_identity,
        ]);
        $combinedDefaultRes->assertOk();
        $this->assertSame($todayDhaka, end($capturedCombinedDates));

        // 5. Direct HTML assertions on Single Marksheet template
        $singleReport = app(AcademicProgressReportService::class)->buildSingleStudentReport(
            $this->student->fresh(['schoolClass', 'branch', 'section', 'shift', 'sessionYear']),
            $this->exam1,
            $this->session2026
        );
        $this->assertNotNull($singleReport);
        $singleHtml = view('pages.results.marksheet_single_pdf', array_merge([
            'reports'              => [$singleReport],
            'publishDateFormatted' => '25 Dec, 2026',
        ], AcademicProgressReportService::getFontPaths()))->render();

        $this->assertStringContainsString("Exam Controller's Signature", $singleHtml);
        $this->assertStringNotContainsString("Guardian's Signature", $singleHtml);
        $this->assertStringContainsString('Publish Date: 25 Dec, 2026', $singleHtml);
        $this->assertStringNotContainsString('Date of Issue:', $singleHtml);

        // 6. PublicResultSearchService uses web_published_results.published_at for Publish Date
        WebPublishedResult::create([
            'branch_id'    => $this->branch->id,
            'exam_id'      => $this->exam1->id,
            'class_id'     => $this->classNine->id,
            'result_mode'  => WebPublishedResult::MODE_SINGLE,
            'is_published' => true,
            'published_at' => Carbon::create(2026, 12, 14, 13, 47, 21, 'Asia/Dhaka'),
            'published_by' => $this->adminUser->id,
        ]);

        $publicRes = app(PublicResultSearchService::class)->resolveAndGeneratePdf(
            $this->session2026->id,
            $this->exam1->id,
            $this->classNine->id,
            $this->sectionA->id,
            $this->student->student_identity
        );
        $this->assertTrue($publicRes['ok']);
        $this->assertStringStartsWith('%PDF-', $publicRes['pdf']);
        $this->assertSame('14 Dec, 2026', end($capturedSingleDates));
    }
}
