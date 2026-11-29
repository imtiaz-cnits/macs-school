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
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TabulationSheetPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $adminUser;
    private Branch $branch;
    private SessionYear $session2026;
    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::create([
            'name'     => 'MACS Super Admin',
            'email'    => 'admin_tabulation_pdf@macsschool.com',
            'password' => bcrypt('secret'),
        ]);
        $superAdminRole = Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $this->adminUser->assignRole($superAdminRole);
        $this->actingAs($this->adminUser);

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

        $this->exam = Exam::create([
            'name'            => '2nd Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'status'          => 'upcoming',
        ]);
    }

    /**
     * Test 1 (Comfortable Spacing, 9mm Footer Margin & Last-Page Clearance CSS):
     * Verifies comfortable data row spacing (>= 9px font, >= 2.2px vertical padding),
     * @page bottom margin = 9mm (not 22mm), 20mm .signature-clearance inside last part only,
     * and .signatures-section placed strictly after .signature-clearance inside @if($isLastPart).
     */
    public function test_tabulation_pdf_has_comfortable_spacing_9mm_margin_and_last_page_clearance(): void
    {
        $classObj = Classes::create(['class_name' => 'Nine', 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $section = Section::create(['section_name' => 'Section A', 'class_id' => $classObj->id, 'status' => 'Active', 'user_id' => $this->adminUser->id]);
        $subject = Subject::create(['class_id' => $classObj->id, 'subject_name' => 'ধর্ম শিক্ষা', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->adminUser->id]);

        $schedule = (object) [
            'subject_id'             => $subject->id,
            'subject'                => $subject,
            'formatted_subject_name' => ResultController::formatSubjectName($subject->subject_name, true),
        ];

        $html = view('pages.results.tabulation_pdf', array_merge([
            'exam'          => $this->exam,
            'schoolClass'   => $classObj,
            'section'       => $section,
            'branch'        => $this->branch,
            'sessionYear'   => $this->session2026,
            'schedules'     => collect([$schedule]),
            'subjectChunks' => collect([collect([$schedule]), collect([$schedule])]),
            'totalSubjects' => 2,
            'studentData'   => [],
            'sortBy'        => 'roll',
            'componentMode' => 'all',
            'logoSrc'       => '',
            'signatureSrc'  => '',
        ], ResultController::getFontPaths()))->render();

        // 1. Verify @page bottom margin is exactly 9mm (NOT 22mm)
        $this->assertMatchesRegularExpression('/@page\s*\{[^}]*margin:\s*3mm\s+4mm\s+9mm\s+4mm;/s', $html);

        // 2. Verify comfortable row spacing: font-size >= 9px, padding >= 2.2px, line-height >= 1.2
        $this->assertMatchesRegularExpression('/\.tabulation-table\s+td\s*\{([^}]*)\}/s', $html);
        preg_match('/\.tabulation-table\s+td\s*\{([^}]*)\}/s', $html, $tdMatch);
        $tdCss = $tdMatch[1] ?? '';

        preg_match('/font-size:\s*(\d+(?:\.\d+)?)px/', $tdCss, $fsMatch);
        preg_match('/padding:\s*(\d+(?:\.\d+)?)px/', $tdCss, $padMatch);
        preg_match('/line-height:\s*(\d+(?:\.\d+)?)/', $tdCss, $lhMatch);

        $this->assertGreaterThanOrEqual(9.0, (float) ($fsMatch[1] ?? 0));
        $this->assertGreaterThanOrEqual(2.2, (float) ($padMatch[1] ?? 0));
        $this->assertGreaterThanOrEqual(1.2, (float) ($lhMatch[1] ?? 0));

        // 3. Verify 20mm .signature-clearance block with page-break-inside: avoid exists once (in last part)
        $this->assertMatchesRegularExpression('/\.signature-clearance\s*\{([^}]*)\}/s', $html);
        preg_match('/\.signature-clearance\s*\{([^}]*)\}/s', $html, $clrMatch);
        $clrCss = $clrMatch[1] ?? '';
        $this->assertStringContainsString('height: 20mm', $clrCss);
        $this->assertStringContainsString('page-break-inside: avoid', $clrCss);

        $this->assertSame(1, substr_count($html, '<div class="signature-clearance"></div>'));
        $this->assertSame(1, substr_count($html, '<div class="signatures-section">'));

        // Verify .signatures-section comes strictly AFTER the second .tabulation-part AND AFTER .signature-clearance
        $lastPartPos = strrpos($html, '<div class="tabulation-part"');
        $clearancePos = strpos($html, '<div class="signature-clearance"></div>');
        $sigPos = strpos($html, '<div class="signatures-section">');
        $this->assertNotFalse($lastPartPos);
        $this->assertNotFalse($clearancePos);
        $this->assertNotFalse($sigPos);
        $this->assertGreaterThan($lastPartPos, $clearancePos);
        $this->assertGreaterThan($clearancePos, $sigPos);

        // 4. Verify thead repeat, tr break protection, and clean Religious Studies translation
        $this->assertMatchesRegularExpression('/thead\s*\{[^}]*display:\s*table-header-group;/s', $html);
        $this->assertMatchesRegularExpression('/tr\s*\{[^}]*page-break-inside:\s*avoid;/s', $html);
        $this->assertStringContainsString('Religious Studies', $html);
        $this->assertStringNotContainsString('ধর্ম শিক্ষা', $html);
    }

    /**
     * Test 2 (Per-Page CPDF Stream Assertion & Multi-Class Compilation):
     * Generates real DomPDF outputs across Small (12), Boundary (30 & 31), and Large (45) classes
     * and inspects actual CPDF per-page streams to prove:
     *   - Page 1 (PART 1 OF 2) and ALL intermediate pages have ZERO signature labels.
     *   - ONLY the very last page contains all 3 signature labels anchored near the bottom.
     *   - Zero overlap: the last student row's PDF Y coordinate sits strictly ABOVE the signature Y coordinate.
     */
    public function test_dompdf_renders_signatures_strictly_on_last_page_bottom_without_overlap(): void
    {
        $scenarios = [
            ['label' => 'Small 12 (1p)',    'class' => 'Play',    'students' => 12, 'subjects' => 7,  'parts' => 1],
            ['label' => 'Boundary 30 (2p)', 'class' => 'Nine',    'students' => 30, 'subjects' => 13, 'parts' => 2],
            ['label' => 'Boundary 31 (1p)', 'class' => 'Nursery', 'students' => 31, 'subjects' => 7,  'parts' => 1],
            ['label' => 'Large 45 (2p)',    'class' => 'Seven',   'students' => 45, 'subjects' => 11, 'parts' => 2],
        ];

        $subjectPool = [
            'বাংলা ১ম পত্র',
            'বাংলা ২য় পত্র',
            'ইংরেজী ১ম পত্র',
            'ইংরেজী ২য় পত্র',
            'সাধারণ গণিত',
            'ধর্ম শিক্ষা',
            'জীব বিজ্ঞান / ভূগোল',
            'রসায়ন / অর্থনীতি',
            'পদার্থ / ইতিহাস',
            'বাংলাদেশ ও বিশ্বপরিচয় / সাধারণ বিজ্ঞান',
            'উচ্চতর গণিত / কৃষি শিক্ষা',
            'তথ্য ও যোগাযোগ প্রযুক্তি',
            'S.B.A',
        ];

        foreach ($scenarios as $sIdx => $scenario) {
            $classObj = Classes::create([
                'class_name' => $scenario['class'],
                'status'     => 'Active',
                'user_id'    => $this->adminUser->id,
            ]);
            $section = Section::create([
                'section_name' => 'Section A',
                'class_id'     => $classObj->id,
                'status'       => 'Active',
                'user_id'      => $this->adminUser->id,
            ]);

            $schedules = collect();
            for ($subI = 0; $subI < $scenario['subjects']; $subI++) {
                $subName = $subjectPool[$subI];
                $sub = Subject::create([
                    'class_id'     => $classObj->id,
                    'subject_name' => $subName,
                    'subject_type' => 'Theory',
                    'status'       => 'Active',
                    'user_id'      => $this->adminUser->id,
                ]);
                $sch = ExamSchedule::create([
                    'branch_id'     => $this->branch->id,
                    'class_id'      => $classObj->id,
                    'subject_id'    => $sub->id,
                    'full_marks'    => 100,
                    'pass_marks'    => 33,
                    'ct_marks'      => 10,
                    'mcq_marks'     => 20,
                    'written_marks' => 70,
                ]);
                $sch->setRelation('subject', $sub);
                $sch->formatted_subject_name = ResultController::formatSubjectName($sub->subject_name, true);
                $schedules->push($sch);
            }

            $studentData = [];
            for ($stI = 1; $stI <= $scenario['students']; $stI++) {
                $stu = Student::create([
                    'student_identity'      => sprintf('26%02d%05d', $sIdx + 1, $stI),
                    'student_name'          => "Student {$scenario['class']} Roll {$stI}",
                    'roll_number'           => $stI,
                    'dob'                   => '2014-01-01',
                    'gender'                => 'Male',
                    'religion'              => 'Islam',
                    'father_name'           => "Father {$stI}",
                    'father_mobile'         => '01710000001',
                    'mother_name'           => "Mother {$stI}",
                    'mother_mobile'         => '01720000001',
                    'guardian_name'         => "Father {$stI}",
                    'guardian_mobile'       => '01710000001',
                    'branch_id'             => $this->branch->id,
                    'session_year_id'       => $this->session2026->id,
                    'class_id'              => $classObj->id,
                    'section_id'            => $section->id,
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

                $marks = collect();
                $grandTotal = 0.0;
                foreach ($schedules as $sch) {
                    $m = Mark::create([
                        'session_year_id' => $this->session2026->id,
                        'branch_id'       => $this->branch->id,
                        'exam_id'         => $this->exam->id,
                        'class_id'        => $classObj->id,
                        'section_id'      => $section->id,
                        'subject_id'      => $sch->subject_id,
                        'student_id'      => $stu->id,
                        'ct_mark'         => 7.00,
                        'mcq_mark'        => 14.00,
                        'written_mark'    => 52.00,
                        'total_mark'      => 73.00,
                        'letter_grade'    => 'A',
                        'grade_point'     => 4.00,
                        'is_absent'       => 0,
                    ]);
                    $marks->put($sch->subject_id, $m);
                    $grandTotal += 73.0;
                }

                $studentData[] = (object) [
                    'student'       => $stu,
                    'marks'         => $marks,
                    'partial_marks' => null,
                    'grand_total'   => $grandTotal,
                    'cgpa'          => '4.00',
                    'final_grade'   => 'A',
                    'merit_rank'    => $stI,
                ];
            }

            // Route-level HTTP 200 smoke check
            $routeResponse = $this->post(route('results.tabulation.generate'), [
                'session_year_id'     => $this->session2026->id,
                'branch_id'           => $this->branch->id,
                'exam_id'             => $this->exam->id,
                'class_id'            => $classObj->id,
                'section_id'          => $section->id,
                'sort_by'             => 'roll',
                'exam_component_mode' => 'all',
            ]);
            $routeResponse->assertOk();
            $this->assertStringStartsWith('%PDF-', $routeResponse->getContent());

            $totalSubjects = $schedules->count();
            $subjectChunks = $totalSubjects <= 8
                ? collect([$schedules])
                : $schedules->chunk((int) ceil($totalSubjects / 2))->values();

            $viewData = array_merge([
                'exam'          => $this->exam,
                'schoolClass'   => $classObj,
                'section'       => $section,
                'branch'        => $this->branch,
                'sessionYear'   => $this->session2026,
                'schedules'     => $schedules,
                'subjectChunks' => $subjectChunks,
                'totalSubjects' => $totalSubjects,
                'studentData'   => $studentData,
                'sortBy'        => 'roll',
                'componentMode' => 'all',
                'logoSrc'       => '',
                'signatureSrc'  => '',
            ], ResultController::getFontPaths());

            $html = view('pages.results.tabulation_pdf', $viewData)->render();
            $this->assertStringContainsString('Religious Studies', $html);
            $this->assertStringNotContainsString('ধর্ম শিক্ষা', $html);

            $pdf = PDF::loadView('pages.results.tabulation_pdf', $viewData)->setPaper('a4', 'landscape');
            $binary = $pdf->output();
            $this->assertStringStartsWith('%PDF-', $binary);

            $pages = $this->extractDecodedCpdfPages($pdf);
            $pageCount = count($pages);
            $this->assertGreaterThanOrEqual($scenario['parts'], $pageCount);

            // Inspect EVERY page strictly:
            //   - Pages 1 .. (N-1): ZERO signature labels!
            //   - Page N (final page): ALL 3 signature labels anchored near the bottom (< 80pt from bottom)!
            for ($p = 1; $p <= $pageCount; $p++) {
                $pageText = $pages[$p]['text'];
                if ($p < $pageCount) {
                    $this->assertStringNotContainsString(
                        "Class Teacher's Signature",
                        $pageText,
                        "{$scenario['label']} Page {$p} must NOT contain Class Teacher's Signature"
                    );
                    $this->assertStringNotContainsString(
                        "Principal's Signature",
                        $pageText,
                        "{$scenario['label']} Page {$p} must NOT contain Principal's Signature"
                    );
                } else {
                    $this->assertStringContainsString("Class Teacher's Signature", $pageText, "{$scenario['label']} final page missing Class Teacher's Signature");
                    $this->assertStringContainsString("Exam Controller's Signature", $pageText, "{$scenario['label']} final page missing Exam Controller's Signature");
                    $this->assertStringContainsString("Principal's Signature", $pageText, "{$scenario['label']} final page missing Principal's Signature");

                    $sigY = $pages[$p]['signature_y'];
                    $this->assertNotNull($sigY, "{$scenario['label']} could not locate signature Y coordinate");
                    $this->assertLessThan(80.0, $sigY, "{$scenario['label']} signature should be pinned near page bottom");

                    // If the final student row is on the final page, its Y coordinate must sit strictly ABOVE the signature block (top of sig block is ~71pt)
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
     * Decode UTF-16BE CPDF text streams per page so tests inspect actual rendered page text & Y coordinates.
     *
     * @return array<int, array{text: string, signature_y: ?float, lowest_student_y: ?float}>
     */
    private function extractDecodedCpdfPages($pdf): array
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

            // Decode CPDF UTF-16BE parenthesized strings inside TJ/Tj operators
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

            $result[$pageNum] = [
                'text'             => implode("\n", $allTokens),
                'signature_y'      => $sigY,
                'lowest_student_y' => $lowestStudentY,
            ];
        }

        return $result;
    }
}
