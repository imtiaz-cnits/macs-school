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
use App\Models\Subject;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Website\WebPublishedResult;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PublicResultSearchApiTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_TOKEN = 'macs-test-api-token-64chars-0123456789abcdef0123456789abcdef';
    private const TEST_HMAC_SECRET = 'macs-test-hmac-secret-64chars-fedcba9876543210fedcba9876543210';
    private const TEST_REVALIDATE_URL = 'https://public-site.macs.test/api/revalidate';
    private const TEST_REVALIDATE_SECRET = 'macs-test-revalidate-secret-64chars-abcdef0123456789abcdef01';

    private User $admin;
    private Branch $branch;
    private Classes $classPlay;
    private Classes $classEight;
    private Classes $classNine;
    private Section $sectionA;
    private Section $sectionB;
    private Shift $shift;
    private SessionYear $session2026;
    private SessionYear $session2027;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'website.api_token'                                => self::TEST_API_TOKEN,
            'website.hmac_secret'                              => self::TEST_HMAC_SECRET,
            'website.timestamp_tolerance_seconds'              => 300,
            'website.revalidate_url'                           => self::TEST_REVALIDATE_URL,
            'website.revalidate_secret'                        => self::TEST_REVALIDATE_SECRET,
            'website.revalidate_timeout'                       => 3,
            'website.public_results.rate_limit_per_minute'     => 10,
            'website.public_results.rate_limit_per_hour'       => 40,
            'website.public_results.include_inactive_students' => true,
        ]);

        (new RbacCatalogSeeder())->run();

        $this->admin = $this->createUserWithRole('admin', 'admin.public.results@macs.test');
        $this->branch = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->admin->id]);
        $this->classPlay = Classes::create(['class_name' => 'Play', 'user_id' => $this->admin->id]);
        $this->classEight = Classes::create(['class_name' => 'Eight', 'user_id' => $this->admin->id]);
        $this->classNine = Classes::create(['class_name' => 'Nine', 'user_id' => $this->admin->id]);
        $this->sectionA = Section::create(['section_name' => 'Section A', 'user_id' => $this->admin->id]);
        $this->sectionB = Section::create(['section_name' => 'Section B', 'user_id' => $this->admin->id]);
        $this->shift = Shift::create([
            'name'          => 'Morning Student',
            'shift_name'    => 'Morning Student',
            'type'          => 'student',
            'in_time_start' => '08:00:00',
            'in_time_end'   => '08:30:00',
            'late_time_end' => '08:45:00',
            'out_time'      => '12:30:00',
            'user_id'       => $this->admin->id,
        ]);
        $this->session2026 = SessionYear::create(['session_name' => '2026', 'user_id' => $this->admin->id]);
        $this->session2027 = SessionYear::create(['session_name' => '2027', 'user_id' => $this->admin->id]);
    }

    private function createUserWithRole(string $roleSlug, string $email): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        $user = User::create([
            'name'     => ucfirst(str_replace('-', ' ', $roleSlug)) . ' User',
            'email'    => $email,
            'password' => Hash::make('SecretPass123!'),
        ]);
        $user->assignRole($role);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createStudent(Classes $schoolClass, Section $section, array $overrides = []): Student
    {
        $suffix = (string) random_int(10000, 99999);

        return Student::create(array_merge([
            'student_identity'      => '26120P' . $suffix,
            'card_number'           => '00095' . $suffix,
            'roll_number'           => '1',
            'student_name'          => 'Student ' . $suffix,
            'name_in_bangla'        => 'শিক্ষার্থী ' . $suffix,
            'birth_certificate'     => '20157615509104825',
            'blood_group'           => 'O+',
            'religion'              => 'Islam',
            'photo'                 => 'img/boy.png',
            'dob'                   => '2015-03-01',
            'gender'                => 'Male',
            'father_name'           => 'Father En',
            'father_name_bn'        => 'পিতার নাম',
            'father_nid'            => '19801234567890123',
            'father_mobile'         => '01811223344',
            'father_occupation'     => 'Business',
            'mother_name'           => 'Mother En',
            'mother_name_bn'        => 'মাতার নাম',
            'mother_nid'            => '19851234567890456',
            'mother_mobile'         => '01911223344',
            'mother_occupation'     => 'Homemaker',
            'present_village'       => 'Jalalpur',
            'present_post_office'   => 'Pabna',
            'present_district'      => 'Pabna',
            'present_post_code'     => '6600',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Jalalpur',
            'permanent_post_office' => 'Pabna',
            'permanent_district'    => 'Pabna',
            'permanent_post_code'   => '6600',
            'permanent_division'    => 'Rajshahi',
            'guardian_name'         => 'Father En',
            'guardian_occupation'   => 'Business',
            'guardian_mobile'       => '01706344362',
            'sms_status'            => 'active',
            'status'                => 'Active',
            'branch_id'             => $this->branch->id,
            'class_id'              => $schoolClass->id,
            'section_id'            => $section->id,
            'shift_id'              => $this->shift->id,
            'session_year_id'       => $this->session2026->id,
            'user_id'               => $this->admin->id,
        ], $overrides));
    }

    private function createSubjectAndSchedule(Classes $schoolClass, string $name, string $code, float $fullMarks = 100.0): Subject
    {
        $subject = Subject::create([
            'subject_name' => $name,
            'subject_code' => $code,
            'class_id'     => $schoolClass->id,
            'user_id'      => $this->admin->id,
        ]);

        ExamSchedule::create([
            'branch_id'     => $this->branch->id,
            'class_id'      => $schoolClass->id,
            'subject_id'    => $subject->id,
            'full_marks'    => $fullMarks,
            'pass_marks'    => 33,
            'ct_marks'      => 10,
            'mcq_marks'     => 20,
            'written_marks' => max(0, $fullMarks - 30),
        ]);

        return $subject;
    }

    private function addMark(
        Exam $exam,
        Student $student,
        Subject $subject,
        float $totalMark,
        ?Classes $classOverride = null,
        ?Section $sectionOverride = null,
        ?SessionYear $sessionOverride = null
    ): Mark {
        return Mark::create([
            'session_year_id' => $sessionOverride?->id ?? $exam->session_year_id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam->id,
            'class_id'        => $classOverride?->id ?? $student->class_id,
            'section_id'      => $sectionOverride?->id ?? $student->section_id,
            'subject_id'      => $subject->id,
            'student_id'      => $student->id,
            'ct_mark'         => 10.00,
            'mcq_mark'        => 20.00,
            'written_mark'    => max(0.0, $totalMark - 30.0),
            'total_mark'      => $totalMark,
            'letter_grade'    => $totalMark >= 80 ? 'A+' : ($totalMark >= 33 ? 'A' : 'F'),
            'grade_point'     => $totalMark >= 80 ? 5.00 : ($totalMark >= 33 ? 4.00 : 0.00),
            'is_absent'       => 0,
        ]);
    }

    private function signedGet(string $uri, array $extraHeaders = []): TestResponse
    {
        $path = '/' . ltrim((string) parse_url($uri, PHP_URL_PATH), '/');
        $timestamp = (string) time();
        $nonce = Str::random(32);
        $canonical = "GET\n{$path}\n{$timestamp}\n{$nonce}\n" . hash('sha256', '');
        $signature = hash_hmac('sha256', $canonical, self::TEST_HMAC_SECRET);

        return $this->withHeaders(array_merge([
            'Accept'           => 'application/json',
            'Authorization'    => 'Bearer ' . self::TEST_API_TOKEN,
            'X-MACS-Timestamp' => $timestamp,
            'X-MACS-Nonce'     => $nonce,
            'X-MACS-Signature' => $signature,
        ], $extraHeaders))->get($uri);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $extraHeaders
     */
    private function signedPost(string $uri, array $payload, array $extraHeaders = []): TestResponse
    {
        $path = '/' . ltrim((string) parse_url($uri, PHP_URL_PATH), '/');
        $rawBody = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) time();
        $nonce = Str::random(32);
        $canonical = "POST\n{$path}\n{$timestamp}\n{$nonce}\n" . hash('sha256', $rawBody);
        $signature = hash_hmac('sha256', $canonical, self::TEST_HMAC_SECRET);

        $server = [
            'CONTENT_TYPE'          => 'application/json',
            'HTTP_ACCEPT'           => 'application/pdf, application/json',
            'HTTP_AUTHORIZATION'    => 'Bearer ' . self::TEST_API_TOKEN,
            'HTTP_X_MACS_TIMESTAMP' => $timestamp,
            'HTTP_X_MACS_NONCE'     => $nonce,
            'HTTP_X_MACS_SIGNATURE' => $signature,
        ];

        foreach ($extraHeaders as $key => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
        }

        return $this->call('POST', $uri, [], [], [], $server, $rawBody);
    }

    public function test_unsigned_and_invalid_hmac_requests_are_rejected_with_json_401(): void
    {
        $resGet = $this->getJson('/api/v1/website/results/filters');
        $resGet->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);

        $resPost = $this->postJson('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => 1,
            'classId'       => $this->classEight->id,
            'identifier'    => '1',
        ]);
        $resPost->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);

        $resBadSig = $this->postJson('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => 1,
            'classId'       => $this->classEight->id,
            'identifier'    => '1',
        ], [
            'Authorization'    => 'Bearer ' . self::TEST_API_TOKEN,
            'X-MACS-Timestamp' => (string) time(),
            'X-MACS-Nonce'     => Str::random(32),
            'X-MACS-Signature' => str_repeat('a', 64),
        ]);
        $resBadSig->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_INVALID_SIGNATURE']);
    }

    public function test_filters_return_only_published_exam_class_pairs_with_ordered_classes_and_sections(): void
    {
        $exam1 = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-04-01',
            'status'          => 'upcoming',
        ]);
        $exam2 = Exam::create([
            'name'            => '2nd Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-08-15',
            'status'          => 'upcoming',
        ]);
        $examUnpublished = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-11-20',
            'status'          => 'upcoming',
        ]);

        $subPlay = $this->createSubjectAndSchedule($this->classPlay, 'বাংলা', 'PLAY-101');
        $subEight = $this->createSubjectAndSchedule($this->classEight, 'গণিত', 'EIG-101');
        $subNine = $this->createSubjectAndSchedule($this->classNine, 'ইংরেজি', 'NIN-101');

        $stPlay = $this->createStudent($this->classPlay, $this->sectionA, ['roll_number' => '1']);
        $stEightA = $this->createStudent($this->classEight, $this->sectionA, ['roll_number' => '1']);
        $stEightB = $this->createStudent($this->classEight, $this->sectionB, ['roll_number' => '1']);
        $stNine = $this->createStudent($this->classNine, $this->sectionA, ['roll_number' => '1']);

        // Marks in Exam 2 (Play + Eight A/B + Nine)
        $this->addMark($exam2, $stPlay, $subPlay, 88);
        $this->addMark($exam2, $stEightA, $subEight, 92);
        $this->addMark($exam2, $stEightB, $subEight, 85);
        $this->addMark($exam2, $stNine, $subNine, 77);

        // Marks in Exam 1 (Eight A only)
        $this->addMark($exam1, $stEightA, $subEight, 80);

        // Marks in Unpublished Annual Exam
        $this->addMark($examUnpublished, $stEightA, $subEight, 0);

        // Publish ONLY: Exam 2 -> Play & Eight (NOT Nine), Exam 1 -> Eight; leave Annual unpublished (even with is_published=false row)
        WebPublishedResult::create(['branch_id' => $this->branch->id, 'exam_id' => $exam2->id, 'class_id' => $this->classEight->id, 'result_mode' => WebPublishedResult::MODE_SINGLE, 'is_published' => true, 'published_at' => now(), 'published_by' => $this->admin->id, 'publish_note' => 'SECRET INTERNAL NOTE']);
        WebPublishedResult::create(['branch_id' => $this->branch->id, 'exam_id' => $exam2->id, 'class_id' => $this->classPlay->id, 'result_mode' => WebPublishedResult::MODE_SINGLE, 'is_published' => true, 'published_at' => now(), 'published_by' => $this->admin->id]);
        WebPublishedResult::create(['branch_id' => $this->branch->id, 'exam_id' => $exam1->id, 'class_id' => $this->classEight->id, 'result_mode' => WebPublishedResult::MODE_SINGLE, 'is_published' => true, 'published_at' => now()->subDay(), 'published_by' => $this->admin->id]);
        WebPublishedResult::create(['branch_id' => $this->branch->id, 'exam_id' => $examUnpublished->id, 'class_id' => $this->classEight->id, 'result_mode' => WebPublishedResult::MODE_COMBINED, 'is_published' => false]);

        $response = $this->signedGet('/api/v1/website/results/filters');
        $response->assertStatus(200);

        $json = $response->json();
        $rawJson = $response->getContent();

        // Zero unpublished exam or internal publish_note leakage
        $this->assertStringNotContainsString('Annual Exam 2026', $rawJson);
        $this->assertStringNotContainsString('SECRET INTERNAL NOTE', $rawJson);
        $this->assertStringNotContainsString('Nine', $rawJson);

        $this->assertSame($this->branch->id, $json['data']['defaultBranchId']);
        $this->assertSame($this->session2026->id, $json['data']['defaultSessionId']);
        $this->assertSame($exam2->id, $json['data']['defaultExamId']);
        $this->assertSame(2, $json['meta']['publishedExamCount']);
        $this->assertSame(3, $json['meta']['publishedClassCount']);

        // Latest exam first (2nd Term before 1st Term), with explicit resultMode
        $exams = $json['data']['sessions'][0]['exams'];
        $this->assertSame([$exam2->id, $exam1->id], array_column($exams, 'id'));
        $this->assertSame(['single', 'single'], array_column($exams, 'resultMode'));

        // Classes ordered Play -> Eight inside Exam 2
        $exam2Classes = $exams[0]['classes'];
        $this->assertSame(['Play', 'Eight'], array_column($exam2Classes, 'name'));
        $this->assertCount(1, $exam2Classes[0]['sections']); // Play -> Section A
        $this->assertSame(['Section A', 'Section B'], array_column($exam2Classes[1]['sections'], 'name')); // Eight -> A & B

        // Exam 1 has only Section A marks for Eight
        $exam1Classes = $exams[1]['classes'];
        $this->assertSame(['Section A'], array_column($exam1Classes[0]['sections'], 'name'));
    }

    public function test_report_pdf_enforces_fail_closed_gate_streams_official_pdf_with_zero_leaks_and_zero_activity_logs(): void
    {
        Storage::fake('public');

        // Put a real minimal valid 1x1 PNG in fake public storage to verify safe photo loading
        $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN9cAAAAASUVORK5CYII=');
        Storage::disk('public')->put('student_photos/sample_valid.png', $validPng);

        $examPublished = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-04-01',
            'status'          => 'upcoming',
        ]);
        $examUnpublished = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-11-20',
            'status'          => 'upcoming',
        ]);

        $sub1 = $this->createSubjectAndSchedule($this->classEight, 'বাংলা', 'BAN-801');
        $sub2 = $this->createSubjectAndSchedule($this->classEight, 'গণিত', 'MAT-801');

        $student = $this->createStudent($this->classEight, $this->sectionA, [
            'student_identity' => '24120P00057',
            'roll_number'      => '1',
            'photo'            => 'student_photos/sample_valid.png',
        ]);

        $this->addMark($examPublished, $student, $sub1, 86);
        $this->addMark($examPublished, $student, $sub2, 92);
        $this->addMark($examUnpublished, $student, $sub1, 10);

        // Before publishing -> fail-closed 404 with private, no-store
        $beforePublish = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $examPublished->id,
            'classId'       => $this->classEight->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '1',
        ], ['X-Forwarded-Client-IP' => '203.0.113.10']);

        $beforePublish->assertStatus(404)
            ->assertJson(['code' => 'RESULT_NOT_FOUND']);
        $this->assertStringContainsString('no-store', (string) $beforePublish->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $beforePublish->headers->get('Cache-Control'));

        // Publish ONLY examPublished for Class Eight
        WebPublishedResult::create([
            'branch_id'    => $this->branch->id,
            'exam_id'      => $examPublished->id,
            'class_id'     => $this->classEight->id,
            'result_mode'  => WebPublishedResult::MODE_SINGLE,
            'is_published' => true,
            'published_at' => now(),
            'published_by' => $this->admin->id,
        ]);

        // Unpublished Annual Exam still returns 404
        $unpublishedProbe = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $examUnpublished->id,
            'classId'       => $this->classEight->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '24120P00057',
        ], ['X-Forwarded-Client-IP' => '203.0.113.10']);
        $unpublishedProbe->assertStatus(404)
            ->assertJson(['code' => 'RESULT_NOT_FOUND']);

        $logsBefore = UserActivityLog::count();

        // Valid lookup returns official PDF binary
        $resPdf = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $examPublished->id,
            'classId'       => $this->classEight->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '1',
            'disposition'   => 'attachment',
        ], ['X-Forwarded-Client-IP' => '203.0.113.11']);

        $resPdf->assertStatus(200);
        $this->assertSame('application/pdf', $resPdf->headers->get('Content-Type'));
        $this->assertStringContainsString('private', (string) $resPdf->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $resPdf->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $resPdf->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('attachment; filename="MACS_Progress_Report_24120P00057_1st_Term_Exam_2026.pdf"', (string) $resPdf->headers->get('Content-Disposition'));

        $binary = (string) $resPdf->getContent();
        $this->assertTrue(str_starts_with($binary, '%PDF-'), 'Response must begin with %PDF- magic header');
        $this->assertGreaterThan(5000, strlen($binary));

        foreach (['macs.injaazh.com', '127.0.0.1', '/results/generate', '/admin', '/storage/'] as $forbidden) {
            $this->assertFalse(
                stripos($binary, $forbidden) !== false,
                "PDF binary must not contain internal ERP string: {$forbidden}"
            );
        }

        // Public result lookup must never pollute staff user_activity_logs
        $this->assertSame($logsBefore, UserActivityLog::count());
    }

    public function test_multi_section_and_same_section_roll_disambiguation_bangla_digits_identity_and_inactive_student(): void
    {
        $exam = Exam::create([
            'name'            => '2nd Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-08-15',
            'status'          => 'upcoming',
        ]);

        $subEight = $this->createSubjectAndSchedule($this->classEight, 'গণিত', 'MAT-801');
        $subPlay = $this->createSubjectAndSchedule($this->classPlay, 'বাংলা', 'BAN-P01');

        // Class Eight: Roll 1 in Section A and Roll 1 in Section B
        $eightA = $this->createStudent($this->classEight, $this->sectionA, [
            'student_identity' => '26120E80001',
            'roll_number'      => '1',
        ]);
        $eightB = $this->createStudent($this->classEight, $this->sectionB, [
            'student_identity' => '26120E80002',
            'roll_number'      => '1',
        ]);
        // Inactive historical student in Class Eight Section A (Roll 9)
        $inactiveStudent = $this->createStudent($this->classEight, $this->sectionA, [
            'student_identity' => '26120E80009',
            'roll_number'      => '9',
            'status'           => 'Inactive',
        ]);

        // Class Play: two students sharing Roll 5 in the SAME Section A (mirrors live Play duplicate hygiene)
        $playDup1 = $this->createStudent($this->classPlay, $this->sectionA, [
            'student_identity' => '26120P50001',
            'roll_number'      => '5',
        ]);
        $playDup2 = $this->createStudent($this->classPlay, $this->sectionA, [
            'student_identity' => '26120P50002',
            'roll_number'      => '5',
        ]);

        // Historical promoted student: now in Class Nine (2027) with Roll 12, but took 2nd Term 2026 in Class Eight with Roll 7
        $promoted = $this->createStudent($this->classNine, $this->sectionA, [
            'student_identity' => '26120E80007',
            'roll_number'      => '12',
            'session_year_id'  => $this->session2027->id,
        ]);
        StudentAcademicHistory::create([
            'student_id'      => $promoted->id,
            'session_year_id' => $this->session2026->id,
            'class_id'        => $this->classEight->id,
            'section_id'      => $this->sectionA->id,
            'roll_number'     => '7',
            'status'          => 'Promoted',
        ]);

        $this->addMark($exam, $eightA, $subEight, 90);
        $this->addMark($exam, $eightB, $subEight, 82);
        $this->addMark($exam, $inactiveStudent, $subEight, 76);
        $this->addMark($exam, $promoted, $subEight, 88, $this->classEight, $this->sectionA, $this->session2026);
        $this->addMark($exam, $playDup1, $subPlay, 91);
        $this->addMark($exam, $playDup2, $subPlay, 84);

        WebPublishedResult::create(['branch_id' => $this->branch->id, 'exam_id' => $exam->id, 'class_id' => $this->classEight->id, 'result_mode' => WebPublishedResult::MODE_SINGLE, 'is_published' => true, 'published_at' => now(), 'published_by' => $this->admin->id]);
        WebPublishedResult::create(['branch_id' => $this->branch->id, 'exam_id' => $exam->id, 'class_id' => $this->classPlay->id, 'result_mode' => WebPublishedResult::MODE_SINGLE, 'is_published' => true, 'published_at' => now(), 'published_by' => $this->admin->id]);

        // 1. Class Eight Roll 1 WITHOUT sectionId -> 409 RESULT_AMBIGUOUS_ROLL
        $ambiguousCrossSection = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classEight->id,
            'identifier'    => '1',
        ], ['X-Forwarded-Client-IP' => '203.0.113.20']);
        $ambiguousCrossSection->assertStatus(409)
            ->assertJson(['code' => 'RESULT_AMBIGUOUS_ROLL']);

        // 2. Class Eight Bangla Roll '১' WITH sectionB -> resolves cleanly to 26120E80002
        $resolvedBangla = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classEight->id,
            'sectionId'     => $this->sectionB->id,
            'identifier'    => '১',
        ], ['X-Forwarded-Client-IP' => '203.0.113.21']);
        $resolvedBangla->assertStatus(200);
        $this->assertStringContainsString('26120E80002', (string) $resolvedBangla->headers->get('Content-Disposition'));
        $this->assertTrue(str_starts_with((string) $resolvedBangla->getContent(), '%PDF-'));

        // 3. Class Play Roll 5 WITH sectionA (two students share Roll 5 in same section) -> 409 RESULT_AMBIGUOUS_ROLL
        $ambiguousSameSection = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classPlay->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '5',
        ], ['X-Forwarded-Client-IP' => '203.0.113.22']);
        $ambiguousSameSection->assertStatus(409)
            ->assertJson(['code' => 'RESULT_AMBIGUOUS_ROLL']);

        // 4. Class Play queried by Student ID -> resolves cleanly to 26120P50002
        $resolvedByIdentity = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classPlay->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '26120p50002',
        ], ['X-Forwarded-Client-IP' => '203.0.113.23']);
        $resolvedByIdentity->assertStatus(200);
        $this->assertStringContainsString('26120P50002', (string) $resolvedByIdentity->headers->get('Content-Disposition'));

        // 5. Historical promoted student resolves via StudentAcademicHistory roll '7' (even though current roll is '12' in Class Nine)
        $resolvedHistorical = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classEight->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '07',
        ], ['X-Forwarded-Client-IP' => '203.0.113.24']);
        $resolvedHistorical->assertStatus(200);
        $this->assertStringContainsString('26120E80007', (string) $resolvedHistorical->headers->get('Content-Disposition'));

        // 6. Historical Inactive student returns 200 when include_inactive_students = true
        $resolvedInactive = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classEight->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '9',
        ], ['X-Forwarded-Client-IP' => '203.0.113.25']);
        $resolvedInactive->assertStatus(200);
        $this->assertStringContainsString('26120E80009', (string) $resolvedInactive->headers->get('Content-Disposition'));

        // 7. When include_inactive_students = false -> Inactive student returns 404
        config(['website.public_results.include_inactive_students' => false]);
        $blockedInactive = $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classEight->id,
            'sectionId'     => $this->sectionA->id,
            'identifier'    => '9',
        ], ['X-Forwarded-Client-IP' => '203.0.113.26']);
        $blockedInactive->assertStatus(404)
            ->assertJson(['code' => 'RESULT_NOT_FOUND']);
    }

    public function test_per_client_ip_rate_limiting_blocks_excessive_pdf_lookups_without_affecting_other_ips(): void
    {
        config([
            'website.public_results.rate_limit_per_minute' => 2,
            'website.public_results.rate_limit_per_hour'   => 10,
        ]);

        $exam = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-04-01',
            'status'          => 'upcoming',
        ]);

        $payload = [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $exam->id,
            'classId'       => $this->classEight->id,
            'identifier'    => '999',
        ];

        // First 2 requests from IP A reach controller (404)
        $this->signedPost('/api/v1/website/results/report-pdf', $payload, ['X-Forwarded-Client-IP' => '198.51.100.50'])->assertStatus(404);
        $this->signedPost('/api/v1/website/results/report-pdf', $payload, ['X-Forwarded-Client-IP' => '198.51.100.50'])->assertStatus(404);

        // 3rd request from IP A is throttled with 429 PUBLIC_RESULT_RATE_LIMITED
        $throttled = $this->signedPost('/api/v1/website/results/report-pdf', $payload, ['X-Forwarded-Client-IP' => '198.51.100.50']);
        $throttled->assertStatus(429)
            ->assertJson(['code' => 'PUBLIC_RESULT_RATE_LIMITED']);
        $this->assertNotNull($throttled->headers->get('Retry-After'));
        $this->assertGreaterThanOrEqual(1, (int) $throttled->json('retryAfterSeconds'));
        $this->assertStringContainsString('no-store', (string) $throttled->headers->get('Cache-Control'));

        // Distinct client IP B is completely unaffected
        $this->signedPost('/api/v1/website/results/report-pdf', $payload, ['X-Forwarded-Client-IP' => '198.51.100.51'])
            ->assertStatus(404);
    }

    public function test_result_publish_unpublish_bulk_publish_and_manual_sync_send_signed_results_filters_webhooks(): void
    {
        $exam = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'start_date'      => '2026-04-01',
            'status'          => 'upcoming',
        ]);

        $subPlay = $this->createSubjectAndSchedule($this->classPlay, 'বাংলা', 'BAN-P01');
        $subEight = $this->createSubjectAndSchedule($this->classEight, 'গণিত', 'MAT-801');

        $stPlay = $this->createStudent($this->classPlay, $this->sectionA, ['roll_number' => '1']);
        $stEight = $this->createStudent($this->classEight, $this->sectionA, ['roll_number' => '1']);

        $this->addMark($exam, $stPlay, $subPlay, 85);
        $this->addMark($exam, $stEight, $subEight, 90);

        $assertWebhookSent = function (array $expectedTags, array $expectedPaths): void {
            Http::assertSent(function (HttpClientRequest $req) use ($expectedTags, $expectedPaths): bool {
                $ts = $req->header('X-MACS-Webhook-Timestamp')[0] ?? '';
                $sig = $req->header('X-MACS-Webhook-Signature')[0] ?? '';
                $expectedSig = hash_hmac('sha256', $ts . '.' . $req->body(), self::TEST_REVALIDATE_SECRET);
                $payload = json_decode($req->body(), true);

                return $req->url() === self::TEST_REVALIDATE_URL
                    && $sig !== ''
                    && hash_equals($expectedSig, $sig)
                    && ($payload['mode'] ?? null) === 'expire'
                    && ($payload['tags'] ?? []) === $expectedTags
                    && ($payload['paths'] ?? []) === $expectedPaths;
            });
        };

        // 1. Single publish -> sends results-filters expire webhook
        Http::fake([self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200)]);
        $this->actingAs($this->admin)->post(route('website.results.publish'), [
            'exam_id'  => $exam->id,
            'class_id' => $this->classPlay->id,
        ])->assertRedirect();
        $assertWebhookSent(['results-filters'], ['/']);

        // 2. Single unpublish -> sends results-filters expire webhook
        Http::fake([self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200)]);
        $this->actingAs($this->admin)->post(route('website.results.unpublish'), [
            'exam_id'  => $exam->id,
            'class_id' => $this->classPlay->id,
        ])->assertRedirect();
        $assertWebhookSent(['results-filters'], ['/']);

        // 3. Bulk publish ready classes -> sends results-filters expire webhook
        Http::fake([self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200)]);
        $this->actingAs($this->admin)->post(route('website.results.bulk-publish'), [
            'exam_id' => $exam->id,
        ])->assertRedirect();
        $assertWebhookSent(['results-filters'], ['/']);

        // 4. Manual Sync Website (scope = all) includes results-filters
        Http::fake([self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200)]);
        $this->actingAs($this->admin)->post(route('website.revalidate'), [
            'scope' => 'all',
        ])->assertRedirect();
        $assertWebhookSent(['notices', 'ticker', 'events', 'results-filters'], ['/', '/notices']);

        // 5. Manual Sync Website (scope = results) sends only results-filters on '/'
        Http::fake([self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200)]);
        $this->actingAs($this->admin)->post(route('website.revalidate'), [
            'scope' => 'results',
        ])->assertRedirect();
        $assertWebhookSent(['results-filters'], ['/']);
    }

    public function test_multi_branch_roll_disambiguation_combined_annual_pdf_and_branch_isolated_merit(): void
    {
        $ekdanto = Branch::create([
            'branch_name' => 'Ekdanto Branch',
            'status'      => 'Active',
            'user_id'     => $this->admin->id,
        ]);

        // Unrelated empty branch to prove Option 2A returns ALL active branches with sessions: []
        $emptyBranch = Branch::create([
            'branch_name' => 'Future Campus Branch',
            'status'      => 'Active',
            'user_id'     => $this->admin->id,
        ]);

        $exam1 = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => null,
            'start_date'      => '2026-04-01',
            'status'          => 'upcoming',
        ]);
        $exam2 = Exam::create([
            'name'            => '2nd Term Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => null,
            'start_date'      => '2026-08-01',
            'status'          => 'upcoming',
        ]);
        $annual = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->session2026->id,
            'branch_id'       => null,
            'start_date'      => '2026-11-25',
            'status'          => 'upcoming',
        ]);

        $subEight = $this->createSubjectAndSchedule($this->classEight, 'গণিত', 'MAT-801');

        // Same class + same roll_number = 1 in BOTH Jalalpur and Ekdanto!
        $jalalpurStu1 = $this->createStudent($this->classEight, $this->sectionA, [
            'student_identity' => '26120J80001',
            'roll_number'      => '1',
            'branch_id'        => $this->branch->id,
        ]);
        $jalalpurStu2 = $this->createStudent($this->classEight, $this->sectionA, [
            'student_identity' => '26120J80002',
            'roll_number'      => '2',
            'branch_id'        => $this->branch->id,
        ]);
        $ekdantoStu1 = $this->createStudent($this->classEight, $this->sectionA, [
            'student_identity' => '26120E80001',
            'roll_number'      => '1',
            'branch_id'        => $ekdanto->id,
        ]);

        // Jalalpur marks across all 3 terms (Stu1 = 80+82+84 = 246, Stu2 = 70+72+74 = 216)
        foreach ([[$exam1, 80], [$exam2, 82], [$annual, 84]] as [$ex, $score]) {
            Mark::create([
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'exam_id'         => $ex->id,
                'class_id'        => $this->classEight->id,
                'section_id'      => $this->sectionA->id,
                'subject_id'      => $subEight->id,
                'student_id'      => $jalalpurStu1->id,
                'ct_mark'         => 10,
                'mcq_mark'        => 20,
                'written_mark'    => $score - 30,
                'total_mark'      => $score,
                'letter_grade'    => $score >= 80 ? 'A+' : 'A',
                'grade_point'     => $score >= 80 ? 5.0 : 4.0,
                'is_absent'       => 0,
            ]);
            Mark::create([
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $this->branch->id,
                'exam_id'         => $ex->id,
                'class_id'        => $this->classEight->id,
                'section_id'      => $this->sectionA->id,
                'subject_id'      => $subEight->id,
                'student_id'      => $jalalpurStu2->id,
                'ct_mark'         => 10,
                'mcq_mark'        => 20,
                'written_mark'    => $score - 40,
                'total_mark'      => $score - 10,
                'letter_grade'    => 'A',
                'grade_point'     => 4.0,
                'is_absent'       => 0,
            ]);
        }

        // Orphan mark for a deleted exam_id (must NEVER leak into Combined report)
        Mark::create([
            'session_year_id' => $this->session2026->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => 9999,
            'class_id'        => $this->classEight->id,
            'section_id'      => $this->sectionA->id,
            'subject_id'      => $subEight->id,
            'student_id'      => $jalalpurStu1->id,
                'ct_mark'     => 10,
                'mcq_mark'    => 20,
                'written_mark'=> 69,
                'total_mark'  => 99,
                'letter_grade'=> 'A+',
                'grade_point' => 5.0,
                'is_absent'   => 0,
        ]);

        // Ekdanto student has higher marks (98 in every term) — must NEVER inflate Jalalpur's Top/Merit/Enrolment!
        foreach ([[$exam1, 98], [$exam2, 98], [$annual, 98]] as [$ex, $score]) {
            Mark::create([
                'session_year_id' => $this->session2026->id,
                'branch_id'       => $ekdanto->id,
                'exam_id'         => $ex->id,
                'class_id'        => $this->classEight->id,
                'section_id'      => $this->sectionA->id,
                'subject_id'      => $subEight->id,
                'student_id'      => $ekdantoStu1->id,
                'ct_mark'         => 10,
                'mcq_mark'        => 20,
                'written_mark'    => $score - 30,
                'total_mark'      => $score,
                'letter_grade'    => 'A+',
                'grade_point'     => 5.0,
                'is_absent'       => 0,
            ]);
        }

        // Publish ONLY Annual Exam 2026 as COMBINED for Jalalpur & Ekdanto (1st & 2nd Term NOT published individually!)
        $annualPublishedAt = \Carbon\Carbon::create(2026, 12, 20, 11, 30, 0, 'Asia/Dhaka');
        WebPublishedResult::create([
            'branch_id'    => $this->branch->id,
            'exam_id'      => $annual->id,
            'class_id'     => $this->classEight->id,
            'result_mode'  => WebPublishedResult::MODE_COMBINED,
            'is_published' => true,
            'published_at' => $annualPublishedAt,
            'published_by' => $this->admin->id,
        ]);
        WebPublishedResult::create([
            'branch_id'    => $ekdanto->id,
            'exam_id'      => $annual->id,
            'class_id'     => $this->classEight->id,
            'result_mode'  => WebPublishedResult::MODE_COMBINED,
            'is_published' => true,
            'published_at' => $annualPublishedAt,
            'published_by' => $this->admin->id,
        ]);

        // 1. Filters include ALL active branches (even Future Campus Branch with sessions: []) and resultMode = combined
        $filtersRes = $this->signedGet('/api/v1/website/results/filters');
        $filtersRes->assertStatus(200);
        $filtersJson = $filtersRes->json();

        $this->assertSame($this->branch->id, $filtersJson['data']['defaultBranchId']);
        $branchesById = collect($filtersJson['data']['branches'])->keyBy('id');
        $this->assertTrue($branchesById->has($this->branch->id));
        $this->assertTrue($branchesById->has($ekdanto->id));
        $this->assertTrue($branchesById->has($emptyBranch->id));
        $this->assertSame([], $branchesById->get($emptyBranch->id)['sessions']);
        $this->assertSame('combined', $branchesById->get($this->branch->id)['sessions'][0]['exams'][0]['resultMode']);

        // 2. Capture Combined view data for Publish Date + Branch isolation assertions
        $capturedReports = [];
        $capturedDates = [];
        \Illuminate\Support\Facades\View::composer('pages.results.marksheet_combined_pdf', static function ($view) use (&$capturedReports, &$capturedDates): void {
            $capturedReports[] = $view->getData()['reports'][0] ?? null;
            $capturedDates[] = $view->getData()['publishDateFormatted'] ?? null;
        });

        // 3. Cross-branch roll=1 WITHOUT branchId fails closed with 422 RESULT_BRANCH_REQUIRED
        $this->signedPost('/api/v1/website/results/report-pdf', [
            'sessionYearId' => $this->session2026->id,
            'examId'        => $annual->id,
            'classId'       => $this->classEight->id,
            'identifier'    => '1',
        ], ['X-Forwarded-Client-IP' => '203.0.113.80'])
            ->assertStatus(422)
            ->assertJson(['code' => 'RESULT_BRANCH_REQUIRED']);

        // 4. Jalalpur branchId + roll=1 returns Jalalpur student's Combined 3-Terms PDF (zero 409 collision!)
        $jalalpurPdf = $this->signedPost('/api/v1/website/results/report-pdf', [
            'branchId'      => $this->branch->id,
            'sessionYearId' => $this->session2026->id,
            'examId'        => $annual->id,
            'classId'       => $this->classEight->id,
            'identifier'    => '1',
            'disposition'   => 'attachment',
        ], ['X-Forwarded-Client-IP' => '203.0.113.81']);

        $jalalpurPdf->assertStatus(200);
        $this->assertSame('combined', $jalalpurPdf->headers->get('X-Result-Mode'));
        $this->assertStringContainsString('progress-report-combined-3terms-26120J80001.pdf', (string) $jalalpurPdf->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $jalalpurPdf->getContent());

        $jReport = end($capturedReports);
        $this->assertSame('20 Dec, 2026', end($capturedDates));
        $this->assertSame('26120J80001', $jReport['student']->student_identity);
        // Jalalpur cohort ONLY = 2 (NOT 3 with Ekdanto!), Top combined = 246 (NOT 294 from Ekdanto!), orphan mark 99 excluded
        $this->assertSame(2, $jReport['totalClassStudents']);
        $this->assertEquals(246.0, $jReport['combinedSubjectResults'][0]['final']['total']);
        $this->assertEquals(246.0, $jReport['combinedSubjectResults'][0]['final']['top_mark']);
        $this->assertSame(1, $jReport['examMerits'][0]['class_wise']);

        // 5. Ekdanto branchId + roll=1 returns Ekdanto student's Combined 3-Terms PDF
        $ekdantoPdf = $this->signedPost('/api/v1/website/results/report-pdf', [
            'branchId'      => $ekdanto->id,
            'sessionYearId' => $this->session2026->id,
            'examId'        => $annual->id,
            'classId'       => $this->classEight->id,
            'identifier'    => '1',
        ], ['X-Forwarded-Client-IP' => '203.0.113.82']);

        $ekdantoPdf->assertStatus(200);
        $this->assertSame('combined', $ekdantoPdf->headers->get('X-Result-Mode'));
        $eReport = end($capturedReports);
        $this->assertSame('26120E80001', $eReport['student']->student_identity);
        $this->assertSame(1, $eReport['totalClassStudents']);
        $this->assertEquals(294.0, $eReport['combinedSubjectResults'][0]['final']['total']);
        $this->assertEquals(294.0, $eReport['combinedSubjectResults'][0]['final']['top_mark']);
    }
}
