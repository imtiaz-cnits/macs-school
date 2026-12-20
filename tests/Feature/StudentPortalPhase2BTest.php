<?php

namespace Tests\Feature;

use App\Models\AdmissionFeeStructure;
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
use App\Models\Subject;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Website\WebPublishedResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentPortalPhase2BTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_TOKEN = 'macs-test-api-token-64chars-0123456789abcdef0123456789abcdef';
    private const TEST_HMAC_SECRET = 'macs-test-hmac-secret-64chars-fedcba9876543210fedcba9876543210';

    private User $operator;
    private Branch $branch;
    private Classes $schoolClass;
    private Section $section;
    private Shift $shift;
    private SessionYear $sessionYear;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'website.api_token'                              => self::TEST_API_TOKEN,
            'website.hmac_secret'                            => self::TEST_HMAC_SECRET,
            'website.timestamp_tolerance_seconds'            => 300,
            'website.student_portal.session_ttl_seconds'     => 86400,
            'website.student_portal.max_concurrent_sessions' => 5,
            'website.student_portal.lockout_max_attempts'    => 5,
            'website.student_portal.lockout_seconds'         => 900,
            'website.student_portal.results_visibility'      => 'portal_published',
        ]);

        $this->operator = User::create([
            'name'     => 'ERP Operator',
            'email'    => 'operator.phase2b@macs.test',
            'password' => Hash::make('SecretPass123!'),
        ]);

        $this->branch = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->operator->id]);
        $this->schoolClass = Classes::create(['class_name' => 'Six', 'user_id' => $this->operator->id]);
        $this->section = Section::create(['section_name' => 'A', 'user_id' => $this->operator->id]);
        $this->shift = Shift::create([
            'name'          => 'Morning',
            'shift_name'    => 'Morning',
            'type'          => 'student',
            'in_time_start' => '07:30:00',
            'in_time_end'   => '08:15:00',
            'late_time_end' => '08:45:00',
            'out_time'      => '13:30:00',
            'user_id'       => $this->operator->id,
        ]);
        $this->sessionYear = SessionYear::create(['session_name' => '2026', 'user_id' => $this->operator->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createStudent(array $overrides = []): Student
    {
        $suffix = (string) random_int(10000, 99999);

        return Student::create(array_merge([
            'student_identity'    => '26120P' . $suffix,
            'card_number'         => '00095' . $suffix,
            'roll_number'         => '01',
            'student_name'        => 'Portal Student',
            'name_in_bangla'      => 'পোর্টাল শিক্ষার্থী',
            'birth_certificate'   => '20157615509104825',
            'blood_group'         => 'O+',
            'religion'            => 'Islam',
            'photo'               => 'img/boy.png',
            'dob'                 => '2015-03-01',
            'gender'              => 'Female',
            'father_name'         => 'Father En',
            'father_name_bn'      => 'পিতার নাম',
            'father_nid'          => '19801234567890123',
            'father_mobile'       => '01811223344',
            'father_occupation'   => 'Business',
            'mother_name'         => 'Mother En',
            'mother_name_bn'      => 'মাতার নাম',
            'mother_nid'          => '19851234567890456',
            'mother_mobile'       => '01911223344',
            'mother_occupation'   => 'Homemaker',
            'present_village'     => 'Jalalpur',
            'present_post_office' => 'Jalalpur',
            'present_district'    => 'Pabna',
            'present_post_code'   => '6600',
            'present_division'    => 'Rajshahi',
            'permanent_village'   => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district'  => 'Pabna',
            'permanent_post_code' => '6600',
            'permanent_division'  => 'Rajshahi',
            'guardian_name'       => 'Guardian En',
            'guardian_occupation' => 'Service',
            'guardian_mobile'     => '01706344362',
            'email'               => 'student.' . $suffix . '@macs.test',
            'sms_status'          => 'Active',
            'status'              => 'Active',
            'branch_id'           => $this->branch->id,
            'class_id'            => $this->schoolClass->id,
            'section_id'          => $this->section->id,
            'shift_id'            => $this->shift->id,
            'session_year_id'     => $this->sessionYear->id,
            'user_id'             => $this->operator->id,
        ], $overrides));
    }

    /**
     * @param  array<string, string>  $extraHeaders
     * @return array<string, string>
     */
    private function signedHeaders(
        string $method,
        string $path,
        string $rawBody = '',
        array $extraHeaders = [],
    ): array {
        $ts = (string) time();
        $nonce = 'nonce-' . Str::uuid()->toString();
        $canonicalPath = '/' . ltrim((string) (parse_url($path, PHP_URL_PATH) ?: $path), '/');
        $canonical = strtoupper($method)
            . "\n" . $canonicalPath
            . "\n" . $ts
            . "\n" . $nonce
            . "\n" . hash('sha256', $rawBody);

        $signature = hash_hmac('sha256', $canonical, self::TEST_HMAC_SECRET);

        return array_merge([
            'Authorization'    => 'Bearer ' . self::TEST_API_TOKEN,
            'X-MACS-Timestamp' => $ts,
            'X-MACS-Nonce'     => $nonce,
            'X-MACS-Signature' => $signature,
            'Accept'           => 'application/json',
        ], $extraHeaders);
    }

    private function signedGet(string $path, array $extraHeaders = []): TestResponse
    {
        return $this->flushHeaders()
            ->withHeaders($this->signedHeaders('GET', $path, '', $extraHeaders))
            ->get($path);
    }

    private function loginStudent(Student $student, string $ip = '203.0.113.10'): string
    {
        $rawBody = (string) json_encode([
            'studentId' => $student->student_identity,
            'password'  => $student->guardian_mobile,
        ]);

        $headers = $this->signedHeaders('POST', '/api/v1/website/student/auth/login', $rawBody, [
            'Content-Type'          => 'application/json',
            'X-Forwarded-Client-IP' => $ip,
        ]);

        $res = $this->call(
            'POST',
            '/api/v1/website/student/auth/login',
            [],
            [],
            [],
            $this->transformHeadersToServerVars($headers),
            $rawBody
        );

        $res->assertStatus(200);

        return (string) $res->json('session.token');
    }

    private function assertPrivateNoStoreHeaders(TestResponse $response): void
    {
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_phase2b_endpoints_reject_unsigned_and_invalid_student_tokens_with_private_no_store_401(): void
    {
        foreach (['/attendance', '/results', '/fees'] as $suffix) {
            $path = '/api/v1/website/student' . $suffix;

            // Unsigned request fails S2S boundary
            $unsigned = $this->flushHeaders()->get($path);
            $unsigned->assertStatus(401)
                ->assertHeader('Content-Type', 'application/json')
                ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);

            // Signed S2S request with invalid student token fails student session boundary
            $badToken = $this->signedGet($path, [
                'X-MACS-Student-Token' => str_repeat('a', 64),
            ]);
            $badToken->assertStatus(401)
                ->assertJson(['code' => 'STUDENT_SESSION_INVALID']);
            $this->assertPrivateNoStoreHeaders($badToken);
        }
    }

    public function test_attendance_projection_parses_in_out_times_missing_out_month_filter_validation_and_schedule(): void
    {
        $student = $this->createStudent([
            'student_identity' => '26120P00101',
            'guardian_mobile'  => '01710000101',
        ]);

        // December 2026 records (3 days: Present, Late with Missing Out, Absent)
        Attendance::create([
            'student_id'         => $student->id,
            'branch_id'          => $this->branch->id,
            'session_year_id'    => $this->sessionYear->id,
            'class_id'           => $this->schoolClass->id,
            'section_id'         => $this->section->id,
            'user_id'            => $this->operator->id,
            'attendance_date'    => '2026-12-10',
            'status'             => 'Present',
            'schedule_mode'      => 'normal',
            'schedule_slot_name' => 'Morning Slot',
            'remarks'            => 'Card Swiped (In: 07:51:12, Out: 13:30:05)',
        ]);
        Attendance::create([
            'student_id'         => $student->id,
            'branch_id'          => $this->branch->id,
            'session_year_id'    => $this->sessionYear->id,
            'class_id'           => $this->schoolClass->id,
            'section_id'         => $this->section->id,
            'user_id'            => $this->operator->id,
            'attendance_date'    => '2026-12-09',
            'status'             => 'Late',
            'schedule_mode'      => 'exam',
            'schedule_slot_name' => 'Exam Slot',
            'remarks'            => 'Card Swiped (In: 08:25:00) [Missing Out Punch]',
        ]);
        Attendance::create([
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'class_id'        => $this->schoolClass->id,
            'section_id'      => $this->section->id,
            'user_id'         => $this->operator->id,
            'attendance_date' => '2026-12-08',
            'status'          => 'Absent',
            'remarks'         => 'Absent (Biometric Check)',
        ]);

        // November 2026 record (1 Leave day)
        Attendance::create([
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'class_id'        => $this->schoolClass->id,
            'section_id'      => $this->section->id,
            'user_id'         => $this->operator->id,
            'attendance_date' => '2026-11-20',
            'status'          => 'Leave',
            'remarks'         => 'Approved medical leave',
        ]);

        $token = $this->loginStudent($student, '203.0.113.11');

        // Default (latest month = 2026-12)
        $res = $this->signedGet('/api/v1/website/student/attendance', [
            'X-MACS-Student-Token' => $token,
        ]);
        $res->assertStatus(200)
            ->assertJsonPath('data.selectedMonth', '2026-12')
            ->assertJsonPath('data.availableMonths', ['2026-12', '2026-11'])
            ->assertJsonPath('data.summary.totalDays', 3)
            ->assertJsonPath('data.summary.presentCount', 1)
            ->assertJsonPath('data.summary.lateCount', 1)
            ->assertJsonPath('data.summary.absentCount', 1)
            ->assertJsonPath('data.summary.leaveCount', 0)
            ->assertJsonPath('data.summary.attendanceRate', 66.7)
            ->assertJsonPath('data.overallSummary.totalDays', 4)
            ->assertJsonPath('data.overallSummary.leaveCount', 1)
            ->assertJsonPath('data.overallSummary.attendanceRate', 50)
            ->assertJsonPath('data.records.0.date', '2026-12-10')
            ->assertJsonPath('data.records.0.inTime', '07:51 AM')
            ->assertJsonPath('data.records.0.outTime', '01:30 PM')
            ->assertJsonPath('data.records.0.isMissingOut', false)
            ->assertJsonPath('data.records.0.scheduleMode', 'normal')
            ->assertJsonPath('data.records.1.date', '2026-12-09')
            ->assertJsonPath('data.records.1.inTime', '08:25 AM')
            ->assertJsonPath('data.records.1.outTime', null)
            ->assertJsonPath('data.records.1.isMissingOut', true)
            ->assertJsonPath('data.records.1.scheduleMode', 'exam')
            ->assertJsonPath('data.records.2.status', 'Absent')
            ->assertJsonPath('data.records.2.inTime', null)
            ->assertJsonPath('data.activeSchedule.mode', 'normal')
            ->assertJsonPath('data.activeSchedule.onTimeStart', '07:30 AM');
        $this->assertPrivateNoStoreHeaders($res);

        // Explicit month filter (?month=2026-11)
        $novRes = $this->signedGet('/api/v1/website/student/attendance?month=2026-11', [
            'X-MACS-Student-Token' => $token,
        ]);
        $novRes->assertStatus(200)
            ->assertJsonPath('data.selectedMonth', '2026-11')
            ->assertJsonPath('data.summary.totalDays', 1)
            ->assertJsonPath('data.summary.leaveCount', 1)
            ->assertJsonCount(1, 'data.records');

        // Invalid month format returns clean 422 JSON with private no-store
        $invalidRes = $this->signedGet('/api/v1/website/student/attendance?month=2026-13', [
            'X-MACS-Student-Token' => $token,
        ]);
        $invalidRes->assertStatus(422)
            ->assertJson(['code' => 'WEBSITE_API_VALIDATION_ERROR']);
        $this->assertPrivateNoStoreHeaders($invalidRes);
    }

    public function test_results_projection_computes_grades_gpa_bilingual_subjects_and_honors_visibility_policy(): void
    {
        $student = $this->createStudent([
            'student_identity' => '26120P00201',
            'guardian_mobile'  => '01710000201',
        ]);

        $token = $this->loginStudent($student, '203.0.113.21');

        // 0 marks returns clean empty payload
        $emptyRes = $this->signedGet('/api/v1/website/student/results', [
            'X-MACS-Student-Token' => $token,
        ]);
        $emptyRes->assertStatus(200)
            ->assertJsonPath('data.summary.totalExams', 0)
            ->assertJsonPath('data.summary.avgGpa', null)
            ->assertJsonPath('data.exams', []);
        $this->assertPrivateNoStoreHeaders($emptyRes);

        $subBangla = Subject::create([
            'class_id'     => $this->schoolClass->id,
            'subject_name' => 'বাংলা',
            'subject_code' => '101',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->operator->id,
        ]);
        $subMath = Subject::create([
            'class_id'     => $this->schoolClass->id,
            'subject_name' => 'গণিত',
            'subject_code' => '102',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->operator->id,
        ]);

        // Shared schedule (exam_id = null): Bangla out of 100, Math out of 50 (pass 17)
        ExamSchedule::create([
            'branch_id'  => $this->branch->id,
            'exam_id'    => null,
            'class_id'   => $this->schoolClass->id,
            'subject_id' => $subBangla->id,
            'full_marks' => 100,
            'pass_marks' => 33,
        ]);
        ExamSchedule::create([
            'branch_id'  => $this->branch->id,
            'exam_id'    => null,
            'class_id'   => $this->schoolClass->id,
            'subject_id' => $subMath->id,
            'full_marks' => 50,
            'pass_marks' => 17,
        ]);

        // Exam 1: upcoming (default ERP status) -> passed (Bangla 85/100 A+ 5.0, Math 36/50 A 4.0 -> GPA 4.50, A)
        $examUpcoming = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-04-10',
            'status'          => 'upcoming',
        ]);
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $examUpcoming->id,
            'class_id'        => $this->schoolClass->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subBangla->id,
            'student_id'      => $student->id,
            'ct_mark'         => 15,
            'written_mark'    => 50,
            'mcq_mark'        => 20,
            'total_mark'      => 85,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $examUpcoming->id,
            'class_id'        => $this->schoolClass->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subMath->id,
            'student_id'      => $student->id,
            'ct_mark'         => 6,
            'written_mark'    => 30,
            'mcq_mark'        => 0,
            'total_mark'      => 36,
            'letter_grade'    => 'A',
            'grade_point'     => 4.0,
            'is_absent'       => 0,
        ]);

        // Exam 2: published -> 1 absent subject causes exam failure (GPA 0.0, F)
        $examPublished = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-11-15',
            'status'          => 'published',
        ]);
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $examPublished->id,
            'class_id'        => $this->schoolClass->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subBangla->id,
            'student_id'      => $student->id,
            'ct_mark'         => 10,
            'written_mark'    => 60,
            'mcq_mark'        => 10,
            'total_mark'      => 80,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $examPublished->id,
            'class_id'        => $this->schoolClass->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subMath->id,
            'student_id'      => $student->id,
            'ct_mark'         => 0,
            'written_mark'    => 0,
            'mcq_mark'        => 0,
            'total_mark'      => 0,
            'letter_grade'    => 'F',
            'grade_point'     => 0.0,
            'is_absent'       => 1,
        ]);

        // Fail-closed default ('portal_published'): unpublished exams stay hidden until published in web_published_results
        $unpublishedRes = $this->signedGet('/api/v1/website/student/results', [
            'X-MACS-Student-Token' => $token,
        ]);
        $unpublishedRes->assertStatus(200)
            ->assertJsonPath('data.visibilityPolicy', 'portal_published')
            ->assertJsonPath('data.summary.totalExams', 0)
            ->assertJsonPath('data.summary.avgGpa', null)
            ->assertJsonPath('data.exams', []);

        // Publish both exams for this student's branch/class in web_published_results
        WebPublishedResult::create([
            'branch_id'    => $this->branch->id,
            'exam_id'      => $examUpcoming->id,
            'class_id'     => $this->schoolClass->id,
            'result_mode'  => WebPublishedResult::MODE_SINGLE,
            'is_published' => true,
            'published_at' => now(),
            'published_by' => $this->operator->id,
        ]);
        WebPublishedResult::create([
            'branch_id'    => $this->branch->id,
            'exam_id'      => $examPublished->id,
            'class_id'     => $this->schoolClass->id,
            'result_mode'  => WebPublishedResult::MODE_SINGLE,
            'is_published' => true,
            'published_at' => now(),
            'published_by' => $this->operator->id,
        ]);

        // Default policy ('portal_published'): returns BOTH published exams, sorted by start_date DESC
        $portalPublishedRes = $this->signedGet('/api/v1/website/student/results', [
            'X-MACS-Student-Token' => $token,
        ]);
        $portalPublishedRes->assertStatus(200)
            ->assertJsonPath('data.visibilityPolicy', 'portal_published')
            ->assertJsonPath('data.summary.totalExams', 2)
            ->assertJsonPath('data.summary.passedExams', 1)
            ->assertJsonPath('data.summary.failedExams', 1)
            ->assertJsonPath('data.summary.avgGpa', 2.25)
            ->assertJsonPath('data.exams.0.examName', 'Annual Exam 2026')
            ->assertJsonPath('data.exams.0.passed', false)
            ->assertJsonPath('data.exams.0.resultStatus', 'Failed')
            ->assertJsonPath('data.exams.0.gpa', 0)
            ->assertJsonPath('data.exams.0.grade', 'F')
            ->assertJsonPath('data.exams.0.failedSubjectCount', 1)
            ->assertJsonPath('data.exams.0.subjects.1.isAbsent', true)
            ->assertJsonPath('data.exams.1.examName', '1st Term Exam 2026')
            ->assertJsonPath('data.exams.1.passed', true)
            ->assertJsonPath('data.exams.1.resultStatus', 'Passed')
            ->assertJsonPath('data.exams.1.gpa', 4.5)
            ->assertJsonPath('data.exams.1.grade', 'A')
            ->assertJsonPath('data.exams.1.subjects.0.nameBn', 'বাংলা')
            ->assertJsonPath('data.exams.1.subjects.0.nameEn', 'Bangla')
            ->assertJsonPath('data.exams.1.subjects.1.nameBn', 'গণিত')
            ->assertJsonPath('data.exams.1.subjects.1.nameEn', 'Mathematics')
            ->assertJsonPath('data.exams.1.subjects.1.fullMarks', 50);

        // Switch policy to 'published_only': ONLY Annual Exam 2026 (exams.status = 'published') appears
        config(['website.student_portal.results_visibility' => 'published_only']);

        $publishedOnlyRes = $this->signedGet('/api/v1/website/student/results', [
            'X-MACS-Student-Token' => $token,
        ]);
        $publishedOnlyRes->assertStatus(200)
            ->assertJsonPath('data.visibilityPolicy', 'published_only')
            ->assertJsonPath('data.summary.totalExams', 1)
            ->assertJsonPath('data.exams.0.examName', 'Annual Exam 2026');

        // Switch policy to legacy 'marks_present': returns exams even without web_published_results rows
        WebPublishedResult::query()->delete();
        config(['website.student_portal.results_visibility' => 'marks_present']);

        $marksPresentRes = $this->signedGet('/api/v1/website/student/results', [
            'X-MACS-Student-Token' => $token,
        ]);
        $marksPresentRes->assertStatus(200)
            ->assertJsonPath('data.visibilityPolicy', 'marks_present')
            ->assertJsonPath('data.summary.totalExams', 2);
    }

    public function test_fees_projection_handles_admission_invoices_safely_excludes_cancelled_and_reversed_and_consolidates_bulk_receipts(): void
    {
        $student = $this->createStudent([
            'student_identity' => '26120P00301',
            'guardian_mobile'  => '01710000301',
        ]);

        $catMonthly = FeeCategory::create([
            'name'    => 'Monthly Fee',
            'status'  => 'Active',
            'user_id' => $this->operator->id,
        ]);
        $catExam = FeeCategory::create([
            'name'    => 'Term Exam Fee',
            'status'  => 'Active',
            'user_id' => $this->operator->id,
        ]);

        $setupMonthly = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->schoolClass->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_category_id' => $catMonthly->id,
            'amount'          => 500,
            'fee_month'       => 'July',
            'user_id'         => $this->operator->id,
            'status'          => 'Active',
        ]);
        $setupExam = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->schoolClass->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_category_id' => $catExam->id,
            'amount'          => 300,
            'fee_month'       => 'August',
            'user_id'         => $this->operator->id,
            'status'          => 'Active',
        ]);

        // Admission structure + Admission invoice with ZERO head allocations (MUST NOT throw HistoricalSnapshotCorruptException!)
        $admStructure = AdmissionFeeStructure::create([
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->schoolClass->id,
            'session_year_id' => $this->sessionYear->id,
            'structure_name'  => 'Class Six Admission 2026',
            'total_amount'    => 2000,
            'status'          => 'Active',
            'created_by'      => $this->operator->id,
        ]);

        $invAdmission = FeeInvoice::create([
            'invoice_no'                 => 'INV-ADM-S1-202601-1001',
            'student_id'                 => $student->id,
            'branch_id'                  => $this->branch->id,
            'session_year_id'            => $this->sessionYear->id,
            'branch_name_snapshot'       => null, // deliberately null to prove feeSetup() is NEVER called!
            'fee_setup_id'               => null,
            'admission_fee_structure_id' => $admStructure->id,
            'amount'                     => 2000,
            'discount'                   => 200,
            'net_amount'                 => 1800,
            'fine_amount'                => 0,
            'paid_amount'                => 1800,
            'due_amount'                 => 0,
            'status'                     => 'Paid',
            'due_date'                   => '2026-01-15',
            'user_id'                    => $this->operator->id,
        ]);

        // Paid Monthly invoice (with late fine)
        $invMonthly = FeeInvoice::create([
            'invoice_no'      => 'INV-202607-0001',
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_setup_id'    => $setupMonthly->id,
            'amount'          => 500,
            'discount'        => 0,
            'net_amount'      => 500,
            'fine_amount'     => 50,
            'paid_amount'     => 550,
            'due_amount'      => 0,
            'status'          => 'Paid',
            'due_date'        => '2026-07-10',
            'user_id'         => $this->operator->id,
        ]);

        // Overdue Unpaid Exam invoice
        $invExam = FeeInvoice::create([
            'invoice_no'      => 'INV-202608-0002',
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_setup_id'    => $setupExam->id,
            'amount'          => 300,
            'discount'        => 0,
            'net_amount'      => 300,
            'fine_amount'     => 0,
            'paid_amount'     => 0,
            'due_amount'      => 300,
            'status'          => 'Unpaid',
            'due_date'        => '2026-08-10',
            'user_id'         => $this->operator->id,
        ]);

        // Cancelled invoice -> MUST BE EXCLUDED from totals and list
        FeeInvoice::create([
            'invoice_no'      => 'INV-202609-9999',
            'student_id'      => $student->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_setup_id'    => $setupMonthly->id,
            'amount'          => 9999,
            'discount'        => 0,
            'net_amount'      => 9999,
            'fine_amount'     => 0,
            'paid_amount'     => 0,
            'due_amount'      => 9999,
            'status'          => 'Cancelled',
            'due_date'        => '2026-09-10',
            'user_id'         => $this->operator->id,
        ]);

        // Bulk active receipt spanning Admission + Monthly invoices
        FeePayment::create([
            'receipt_no'     => 'REC-BULK-20260715-0001-' . $invAdmission->id,
            'fee_invoice_id' => $invAdmission->id,
            'student_id'     => $student->id,
            'branch_id'      => $this->branch->id,
            'paid_amount'    => 1800,
            'fine_amount'    => 0,
            'payment_date'   => '2026-07-15',
            'payment_method' => 'Cash',
            'note'           => 'Paid at office counter',
            'collected_by'   => $this->operator->id,
        ]);
        FeePayment::create([
            'receipt_no'     => 'REC-BULK-20260715-0001-' . $invMonthly->id,
            'fee_invoice_id' => $invMonthly->id,
            'student_id'     => $student->id,
            'branch_id'      => $this->branch->id,
            'paid_amount'    => 550,
            'fine_amount'    => 50,
            'payment_date'   => '2026-07-15',
            'payment_method' => 'Cash',
            'note'           => 'http://localhost/admin/pos/receipt internal staff note',
            'collected_by'   => $this->operator->id,
        ]);

        // Reversed payment -> MUST BE EXCLUDED
        $reversed = FeePayment::create([
            'receipt_no'     => 'REC-20260716-0099',
            'fee_invoice_id' => $invExam->id,
            'student_id'     => $student->id,
            'branch_id'      => $this->branch->id,
            'paid_amount'    => 300,
            'fine_amount'    => 0,
            'payment_date'   => '2026-07-16',
            'payment_method' => 'Cash',
            'collected_by'   => $this->operator->id,
        ]);
        $reversed->forceFill(['status' => 'Reversed'])->save();

        $token = $this->loginStudent($student, '203.0.113.31');

        $res = $this->signedGet('/api/v1/website/student/fees', [
            'X-MACS-Student-Token' => $token,
        ]);

        // Totals: netPayable = 1800 + 550 + 300 = 2650; paid = 2350; due = 300; discount = 200; lateFine = 50
        $res->assertStatus(200)
            ->assertJsonPath('data.summary.totalBilled', 2650)
            ->assertJsonPath('data.summary.totalDiscount', 200)
            ->assertJsonPath('data.summary.totalLateFine', 50)
            ->assertJsonPath('data.summary.totalPaid', 2350)
            ->assertJsonPath('data.summary.totalDue', 300)
            ->assertJsonPath('data.summary.currency', 'BDT')
            ->assertJsonPath('data.summary.paidCount', 2)
            ->assertJsonPath('data.summary.partialCount', 0)
            ->assertJsonPath('data.summary.unpaidCount', 1)
            ->assertJsonPath('data.summary.overdueCount', 1)
            ->assertJsonCount(3, 'data.invoices')
            ->assertJsonCount(1, 'data.receipts')
            ->assertJsonPath('data.receipts.0.receiptNo', 'REC-BULK-20260715-0001')
            ->assertJsonPath('data.receipts.0.totalAmount', 2350)
            ->assertJsonPath('data.receipts.0.fineAmount', 50)
            ->assertJsonCount(2, 'data.receipts.0.items');
        $this->assertPrivateNoStoreHeaders($res);

        $rawJson = (string) $res->getContent();
        $this->assertStringNotContainsString('INV-202609-9999', $rawJson);
        $this->assertStringNotContainsString('REC-20260716-0099', $rawJson);
        $this->assertStringNotContainsString('pos_print_url', $rawJson);
        $this->assertStringNotContainsString('/admin/', $rawJson);
        $this->assertStringNotContainsString('collected_by', $rawJson);
    }

    public function test_cross_student_idor_isolation_zero_leakage_live_kpis_and_zero_staff_activity_logs(): void
    {
        $studentA = $this->createStudent([
            'student_identity' => '26120P00401',
            'student_name'     => 'Alpha Student',
            'guardian_mobile'  => '01711111401',
        ]);
        $studentB = $this->createStudent([
            'student_identity' => '26120P00402',
            'student_name'     => 'Beta Student',
            'guardian_mobile'  => '01722222402',
        ]);

        // Seed distinct data for A vs B
        Attendance::create([
            'student_id'      => $studentA->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'class_id'        => $this->schoolClass->id,
            'user_id'         => $this->operator->id,
            'attendance_date' => '2026-12-01',
            'status'          => 'Present',
            'remarks'         => 'Card Swiped (In: 08:00:00, Out: 13:00:00)',
        ]);
        Attendance::create([
            'student_id'      => $studentB->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'class_id'        => $this->schoolClass->id,
            'user_id'         => $this->operator->id,
            'attendance_date' => '2026-12-02',
            'status'          => 'Absent',
            'remarks'         => 'Student B Secret Absent Row',
        ]);

        $subject = Subject::create([
            'class_id'     => $this->schoolClass->id,
            'subject_name' => 'ইংরেজী',
            'subject_code' => '107',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->operator->id,
        ]);
        $examA = Exam::create([
            'name'            => 'Alpha Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'status'          => 'upcoming',
        ]);
        $examB = Exam::create([
            'name'            => 'Beta Secret Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'status'          => 'published',
        ]);

        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $examA->id,
            'class_id'        => $this->schoolClass->id,
            'subject_id'      => $subject->id,
            'student_id'      => $studentA->id,
            'written_mark'    => 92,
            'total_mark'      => 92,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
        ]);
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $examB->id,
            'class_id'        => $this->schoolClass->id,
            'subject_id'      => $subject->id,
            'student_id'      => $studentB->id,
            'written_mark'    => 45,
            'total_mark'      => 45,
            'letter_grade'    => 'C',
            'grade_point'     => 2.0,
        ]);

        WebPublishedResult::create([
            'branch_id'    => $this->branch->id,
            'exam_id'      => $examA->id,
            'class_id'     => $this->schoolClass->id,
            'result_mode'  => WebPublishedResult::MODE_SINGLE,
            'is_published' => true,
            'published_at' => now(),
            'published_by' => $this->operator->id,
        ]);
        WebPublishedResult::create([
            'branch_id'    => $this->branch->id,
            'exam_id'      => $examB->id,
            'class_id'     => $this->schoolClass->id,
            'result_mode'  => WebPublishedResult::MODE_SINGLE,
            'is_published' => true,
            'published_at' => now(),
            'published_by' => $this->operator->id,
        ]);

        $cat = FeeCategory::create(['name' => 'Monthly Fee', 'status' => 'Active', 'user_id' => $this->operator->id]);
        $setup = FeeSetup::create([
            'branch_id'       => $this->branch->id,
            'class_id'        => $this->schoolClass->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_category_id' => $cat->id,
            'amount'          => 600,
            'fee_month'       => 'December',
            'user_id'         => $this->operator->id,
            'status'          => 'Active',
        ]);

        $invA = FeeInvoice::create([
            'invoice_no'      => 'INV-202612-ALPHA',
            'student_id'      => $studentA->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_setup_id'    => $setup->id,
            'amount'          => 600,
            'discount'        => 0,
            'net_amount'      => 600,
            'fine_amount'     => 0,
            'paid_amount'     => 150,
            'due_amount'      => 450,
            'status'          => 'Partial',
            'due_date'        => '2026-12-25',
            'user_id'         => $this->operator->id,
        ]);
        $invB = FeeInvoice::create([
            'invoice_no'      => 'INV-202612-BETA',
            'student_id'      => $studentB->id,
            'branch_id'       => $this->branch->id,
            'session_year_id' => $this->sessionYear->id,
            'fee_setup_id'    => $setup->id,
            'amount'          => 900,
            'discount'        => 0,
            'net_amount'      => 900,
            'fine_amount'     => 0,
            'paid_amount'     => 900,
            'due_amount'      => 0,
            'status'          => 'Paid',
            'due_date'        => '2026-12-25',
            'user_id'         => $this->operator->id,
        ]);
        $payB = FeePayment::create([
            'receipt_no'     => 'REC-20261205-BETA',
            'fee_invoice_id' => $invB->id,
            'student_id'     => $studentB->id,
            'branch_id'      => $this->branch->id,
            'paid_amount'    => 900,
            'fine_amount'    => 0,
            'payment_date'   => '2026-12-05',
            'payment_method' => 'Cash',
            'collected_by'   => $this->operator->id,
        ]);

        // Clear fixture setup logs so we assert ZERO writes to staff user_activity_logs
        UserActivityLog::query()->delete();

        $tokenA = $this->loginStudent($studentA, '203.0.113.41');
        $idorQuery = "?student_id={$studentB->id}&studentIdentity={$studentB->student_identity}&invoice_id={$invB->id}&payment_id={$payB->id}&exam_id={$examB->id}";

        // 1. /me -> live KPIs for Student A only + phase 2B flags
        $meRes = $this->signedGet('/api/v1/website/student/me' . $idorQuery, [
            'X-MACS-Student-Token' => $tokenA,
        ]);
        $meRes->assertStatus(200)
            ->assertJsonPath('data.studentIdentity', '26120P00401')
            ->assertJsonPath('data.kpis.attendanceRate', 100)
            ->assertJsonPath('data.kpis.avgGpa', 5)
            ->assertJsonPath('data.kpis.dueFee', 450)
            ->assertJsonPath('meta.phase', '2B')
            ->assertJsonPath('meta.modulesAvailable', [
                'profile'    => true,
                'attendance' => true,
                'results'    => true,
                'fees'       => true,
            ]);
        $this->assertPrivateNoStoreHeaders($meRes);

        // 2. /attendance -> ONLY Student A's 2026-12-01 Present row
        $attRes = $this->signedGet('/api/v1/website/student/attendance' . $idorQuery, [
            'X-MACS-Student-Token' => $tokenA,
        ]);
        $attRes->assertStatus(200)
            ->assertJsonCount(1, 'data.records')
            ->assertJsonPath('data.records.0.date', '2026-12-01');
        $this->assertStringNotContainsString('2026-12-02', (string) $attRes->getContent());

        // 3. /results -> ONLY Student A's Alpha Exam 2026
        $resRes = $this->signedGet('/api/v1/website/student/results' . $idorQuery, [
            'X-MACS-Student-Token' => $tokenA,
        ]);
        $resRes->assertStatus(200)
            ->assertJsonCount(1, 'data.exams')
            ->assertJsonPath('data.exams.0.examName', 'Alpha Exam 2026');
        $this->assertStringNotContainsString('Beta Secret Exam', (string) $resRes->getContent());

        // 4. /fees -> ONLY Student A's INV-202612-ALPHA (zero Beta invoice/receipt)
        $feeRes = $this->signedGet('/api/v1/website/student/fees' . $idorQuery, [
            'X-MACS-Student-Token' => $tokenA,
        ]);
        $feeRes->assertStatus(200)
            ->assertJsonCount(1, 'data.invoices')
            ->assertJsonPath('data.invoices.0.invoiceNo', 'INV-202612-ALPHA')
            ->assertJsonPath('data.summary.totalDue', 450)
            ->assertJsonCount(0, 'data.receipts');
        $this->assertStringNotContainsString('INV-202612-BETA', (string) $feeRes->getContent());
        $this->assertStringNotContainsString('REC-20261205-BETA', (string) $feeRes->getContent());

        // Zero forbidden ERP strings or internal IDs across all 4 payloads
        foreach ([$meRes, $attRes, $resRes, $feeRes] as $resp) {
            $body = (string) $resp->getContent();
            foreach (['pos_print_url', 'http://localhost', '/admin', 'collected_by', 'user_id', 'Beta Student'] as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $body, "Leaked forbidden string: {$forbidden}");
            }
        }

        // Zero staff activity logs created during student reads
        $this->assertSame(0, UserActivityLog::count());
    }
}
