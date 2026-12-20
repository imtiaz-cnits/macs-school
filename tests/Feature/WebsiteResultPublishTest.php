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
use App\Models\Subject;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Website\WebPublishedResult;
use Database\Seeders\RbacCatalogSeeder;
use Database\Seeders\WebsiteRbacSeeder;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebsiteResultPublishTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_TOKEN = 'macs-test-api-token-64chars-0123456789abcdef0123456789abcdef';
    private const TEST_HMAC_SECRET = 'macs-test-hmac-secret-64chars-fedcba9876543210fedcba9876543210';

    private User $operator;
    private Branch $branch;
    private Classes $classFive;
    private Classes $classSix;
    private Classes $classSeven;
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

        (new RbacCatalogSeeder())->run();

        $this->operator = $this->createUserWithRole('admin', 'admin.results@macs.test');
        $this->branch = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->operator->id]);
        $this->classFive = Classes::create(['class_name' => 'Five', 'user_id' => $this->operator->id]);
        $this->classSix = Classes::create(['class_name' => 'Six', 'user_id' => $this->operator->id]);
        $this->classSeven = Classes::create(['class_name' => 'Seven', 'user_id' => $this->operator->id]);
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
    private function createStudent(Classes $schoolClass, array $overrides = []): Student
    {
        $suffix = (string) random_int(10000, 99999);

        return Student::create(array_merge([
            'student_identity'      => '26120P' . $suffix,
            'card_number'           => '00095' . $suffix,
            'roll_number'           => '01',
            'student_name'          => 'Student ' . $suffix,
            'name_in_bangla'        => 'শিক্ষার্থী ' . $suffix,
            'birth_certificate'     => '20157615509104825',
            'blood_group'           => 'O+',
            'religion'              => 'Islam',
            'photo'                 => 'img/boy.png',
            'dob'                   => '2015-03-01',
            'gender'                => 'Female',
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
            'present_post_office'   => 'Jalalpur',
            'present_district'      => 'Pabna',
            'present_post_code'     => '6600',
            'present_division'      => 'Rajshahi',
            'permanent_village'     => 'Jalalpur',
            'permanent_post_office' => 'Jalalpur',
            'permanent_district'    => 'Pabna',
            'permanent_post_code'   => '6600',
            'permanent_division'    => 'Rajshahi',
            'guardian_name'         => 'Guardian En',
            'guardian_occupation'   => 'Service',
            'guardian_mobile'       => '01706344362',
            'email'                 => 'student.' . $suffix . '@macs.test',
            'sms_status'            => 'Active',
            'status'                => 'Active',
            'branch_id'             => $this->branch->id,
            'class_id'              => $schoolClass->id,
            'section_id'            => $this->section->id,
            'shift_id'              => $this->shift->id,
            'session_year_id'       => $this->sessionYear->id,
            'user_id'               => $this->operator->id,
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

    private function loginStudent(Student $student, string $ip = '203.0.113.50'): string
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

    public function test_fail_closed_default_exam_class_isolation_historical_promotion_and_instant_unpublish(): void
    {
        $studentFive = $this->createStudent($this->classFive, [
            'student_identity' => '26120P50001',
            'guardian_mobile'  => '01750000001',
        ]);
        $studentSix = $this->createStudent($this->classSix, [
            'student_identity' => '26120P60001',
            'guardian_mobile'  => '01760000001',
        ]);
        // Promoted student: currently in Class Six, has historical Class Five marks
        $promotedStudent = $this->createStudent($this->classSix, [
            'student_identity' => '26120P60002',
            'guardian_mobile'  => '01760000002',
        ]);

        $subFive = Subject::create([
            'class_id'     => $this->classFive->id,
            'subject_name' => 'বাংলা',
            'subject_code' => '101',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->operator->id,
        ]);
        $subSix = Subject::create([
            'class_id'     => $this->classSix->id,
            'subject_name' => 'গণিত',
            'subject_code' => '102',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->operator->id,
        ]);

        ExamSchedule::create([
            'branch_id'  => $this->branch->id,
            'exam_id'    => null,
            'class_id'   => $this->classFive->id,
            'subject_id' => $subFive->id,
            'full_marks' => 100,
            'pass_marks' => 33,
        ]);
        ExamSchedule::create([
            'branch_id'  => $this->branch->id,
            'exam_id'    => null,
            'class_id'   => $this->classSix->id,
            'subject_id' => $subSix->id,
            'full_marks' => 100,
            'pass_marks' => 33,
        ]);

        $term1 = Exam::create([
            'name'            => '1st Term Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => null,
            'start_date'      => '2026-04-10',
            'status'          => 'upcoming',
        ]);
        $annual = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => null,
            'start_date'      => '2026-11-20',
            'status'          => 'upcoming',
        ]);

        // Class Five student: 1st Term (90/100 -> GPA 5.00) + incomplete Annual Exam (0/100 -> FAILED)
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $term1->id,
            'class_id'        => $this->classFive->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subFive->id,
            'student_id'      => $studentFive->id,
            'written_mark'    => 90,
            'total_mark'      => 90,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $annual->id,
            'class_id'        => $this->classFive->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subFive->id,
            'student_id'      => $studentFive->id,
            'written_mark'    => 0,
            'total_mark'      => 0,
            'letter_grade'    => 'F',
            'grade_point'     => 0.0,
            'is_absent'       => 0,
        ]);

        // Class Six student: 1st Term marks in Class Six
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $term1->id,
            'class_id'        => $this->classSix->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subSix->id,
            'student_id'      => $studentSix->id,
            'written_mark'    => 82,
            'total_mark'      => 82,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);

        // Promoted student (now in Class Six) has historical 1st Term marks recorded under Class Five
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $term1->id,
            'class_id'        => $this->classFive->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subFive->id,
            'student_id'      => $promotedStudent->id,
            'written_mark'    => 75,
            'total_mark'      => 75,
            'letter_grade'    => 'A',
            'grade_point'     => 4.0,
            'is_absent'       => 0,
        ]);

        $tokenFive = $this->loginStudent($studentFive, '203.0.113.51');
        $tokenSix = $this->loginStudent($studentSix, '203.0.113.52');
        $tokenPromoted = $this->loginStudent($promotedStudent, '203.0.113.53');

        // 1. Fail-closed default: 0 rows in web_published_results -> hidden on BOTH /results and /me
        $this->signedGet('/api/v1/website/student/results', ['X-MACS-Student-Token' => $tokenFive])
            ->assertStatus(200)
            ->assertJsonPath('data.visibilityPolicy', 'portal_published')
            ->assertJsonPath('data.summary.totalExams', 0)
            ->assertJsonPath('data.summary.avgGpa', null)
            ->assertJsonPath('data.exams', []);

        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokenFive])
            ->assertStatus(200)
            ->assertJsonPath('data.kpis.avgGpa', null);

        // 2. Publish ONLY (1st Term Exam 2026, Class Five) via Admin controller
        $this->actingAs($this->operator)
            ->post(route('website.results.publish'), [
                'exam_id'      => $term1->id,
                'class_id'     => $this->classFive->id,
                'publish_note' => 'Verified Class Five 1st Term',
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $term1->id]));

        // Class Five student sees ONLY 1st Term (GPA 5.00), NOT incomplete Annual Exam
        $resFive = $this->signedGet('/api/v1/website/student/results', ['X-MACS-Student-Token' => $tokenFive]);
        $resFive->assertStatus(200)
            ->assertJsonPath('data.summary.totalExams', 1)
            ->assertJsonPath('data.summary.avgGpa', 5)
            ->assertJsonPath('data.exams.0.examName', '1st Term Exam 2026')
            ->assertJsonPath('data.exams.0.gpa', 5);
        $this->assertStringNotContainsString('Annual Exam 2026', (string) $resFive->getContent());
        $this->assertStringNotContainsString('Verified Class Five 1st Term', (string) $resFive->getContent());

        // /me KPI matches published-only Avg GPA = 5.00
        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokenFive])
            ->assertStatus(200)
            ->assertJsonPath('data.kpis.avgGpa', 5);

        // Class Six student STILL sees 0 exams (Class Six was NOT published!)
        $this->signedGet('/api/v1/website/student/results', ['X-MACS-Student-Token' => $tokenSix])
            ->assertStatus(200)
            ->assertJsonPath('data.summary.totalExams', 0)
            ->assertJsonPath('data.summary.avgGpa', null)
            ->assertJsonPath('data.exams', []);

        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokenSix])
            ->assertStatus(200)
            ->assertJsonPath('data.kpis.avgGpa', null);

        // 3. Historical promotion accuracy: promoted student in Class Six sees published historical Class Five result!
        $this->signedGet('/api/v1/website/student/results', ['X-MACS-Student-Token' => $tokenPromoted])
            ->assertStatus(200)
            ->assertJsonPath('data.summary.totalExams', 1)
            ->assertJsonPath('data.summary.avgGpa', 4)
            ->assertJsonPath('data.exams.0.examName', '1st Term Exam 2026')
            ->assertJsonPath('data.exams.0.className', 'Five');

        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokenPromoted])
            ->assertStatus(200)
            ->assertJsonPath('data.kpis.avgGpa', 4);

        // 4. Instant Unpublish: unpublishing (1st Term, Class Five) immediately hides results and resets /me avgGpa to null
        $this->actingAs($this->operator)
            ->post(route('website.results.unpublish'), [
                'exam_id'      => $term1->id,
                'class_id'     => $this->classFive->id,
                'publish_note' => 'Rechecking marks',
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $term1->id]));

        $this->signedGet('/api/v1/website/student/results', ['X-MACS-Student-Token' => $tokenFive])
            ->assertStatus(200)
            ->assertJsonPath('data.summary.totalExams', 0)
            ->assertJsonPath('data.summary.avgGpa', null)
            ->assertJsonPath('data.exams', []);

        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokenFive])
            ->assertStatus(200)
            ->assertJsonPath('data.kpis.avgGpa', null);
    }

    public function test_incomplete_guard_no_marks_rejection_and_bulk_publish_skips_incomplete_classes(): void
    {
        // Class Five -> READY (2/2 active students = 100%, 2/2 scheduled subjects)
        $fiveS1 = $this->createStudent($this->classFive);
        $fiveS2 = $this->createStudent($this->classFive);

        // Class Six -> INCOMPLETE (1/2 active students = 50% < 80%, 1/2 scheduled subjects)
        $sixS1 = $this->createStudent($this->classSix);
        $this->createStudent($this->classSix);

        // Class Seven -> NO MARKS (1 active student, 0 marks)
        $this->createStudent($this->classSeven);

        $sub5A = Subject::create(['class_id' => $this->classFive->id, 'subject_name' => 'Bangla', 'subject_code' => '101', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->operator->id]);
        $sub5B = Subject::create(['class_id' => $this->classFive->id, 'subject_name' => 'Math', 'subject_code' => '102', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->operator->id]);
        $sub6A = Subject::create(['class_id' => $this->classSix->id, 'subject_name' => 'Bangla', 'subject_code' => '201', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->operator->id]);
        $sub6B = Subject::create(['class_id' => $this->classSix->id, 'subject_name' => 'Math', 'subject_code' => '202', 'subject_type' => 'Theory', 'status' => 'Active', 'user_id' => $this->operator->id]);

        foreach ([[$this->classFive, $sub5A], [$this->classFive, $sub5B], [$this->classSix, $sub6A], [$this->classSix, $sub6B]] as [$cls, $sub]) {
            ExamSchedule::create([
                'branch_id'  => $this->branch->id,
                'exam_id'    => null,
                'class_id'   => $cls->id,
                'subject_id' => $sub->id,
                'full_marks' => 100,
                'pass_marks' => 33,
            ]);
        }

        $exam = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => null,
            'start_date'      => '2026-11-25',
            'status'          => 'upcoming',
        ]);

        // Populate Class Five completely (2 students x 2 subjects = 4 marks)
        foreach ([$fiveS1, $fiveS2] as $st) {
            foreach ([$sub5A, $sub5B] as $sub) {
                Mark::create([
                    'session_year_id' => $this->sessionYear->id,
                    'branch_id'       => $this->branch->id,
                    'exam_id'         => $exam->id,
                    'class_id'        => $this->classFive->id,
                    'subject_id'      => $sub->id,
                    'student_id'      => $st->id,
                    'written_mark'    => 85,
                    'total_mark'      => 85,
                    'letter_grade'    => 'A+',
                    'grade_point'     => 5.0,
                    'is_absent'       => 0,
                ]);
            }
        }

        // Populate Class Six partially (only 1 of 2 students, 1 of 2 subjects, zero mark)
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam->id,
            'class_id'        => $this->classSix->id,
            'subject_id'      => $sub6A->id,
            'student_id'      => $sixS1->id,
            'written_mark'    => 0,
            'total_mark'      => 0,
            'letter_grade'    => 'F',
            'grade_point'     => 0.0,
            'is_absent'       => 0,
        ]);

        UserActivityLog::query()->delete();

        // 1. Publishing a no_marks class (Class Seven) fails validation cleanly
        $this->actingAs($this->operator)
            ->from(route('website.results.index', ['exam_id' => $exam->id]))
            ->post(route('website.results.publish'), [
                'exam_id'  => $exam->id,
                'class_id' => $this->classSeven->id,
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $exam->id]))
            ->assertSessionHasErrors('class_id');

        $this->assertDatabaseMissing('web_published_results', [
            'exam_id'  => $exam->id,
            'class_id' => $this->classSeven->id,
        ]);

        // 2. Publishing an incomplete class (Class Six) WITHOUT confirm_incomplete=1 is rejected server-side
        $this->actingAs($this->operator)
            ->from(route('website.results.index', ['exam_id' => $exam->id]))
            ->post(route('website.results.publish'), [
                'exam_id'  => $exam->id,
                'class_id' => $this->classSix->id,
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $exam->id]))
            ->assertSessionHasErrors('confirm_incomplete');

        $this->assertDatabaseMissing('web_published_results', [
            'exam_id'      => $exam->id,
            'class_id'     => $this->classSix->id,
            'is_published' => true,
        ]);

        // 3. Bulk Publish publishes ONLY Ready classes (Class Five) and strictly skips Incomplete (Class Six) & No Marks (Class Seven)
        $this->actingAs($this->operator)
            ->post(route('website.results.bulk-publish'), [
                'exam_id'      => $exam->id,
                'publish_note' => 'Bulk release ready classes',
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $exam->id]))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('web_published_results', [
            'exam_id'      => $exam->id,
            'class_id'     => $this->classFive->id,
            'is_published' => true,
        ]);
        $this->assertDatabaseMissing('web_published_results', [
            'exam_id'      => $exam->id,
            'class_id'     => $this->classSix->id,
            'is_published' => true,
        ]);
        $this->assertDatabaseMissing('web_published_results', [
            'exam_id'      => $exam->id,
            'class_id'     => $this->classSeven->id,
            'is_published' => true,
        ]);

        $this->assertTrue(
            UserActivityLog::where('module', 'Website')
                ->where('event_type', 'website.results.bulk_published')
                ->where('subject_id', $exam->id)
                ->exists()
        );

        // 4. Publishing an incomplete class WITH confirm_incomplete=1 succeeds and logs activity
        $this->actingAs($this->operator)
            ->post(route('website.results.publish'), [
                'exam_id'            => $exam->id,
                'class_id'           => $this->classSix->id,
                'confirm_incomplete' => 1,
                'publish_note'       => 'Override approved by Principal',
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $exam->id]))
            ->assertSessionHas('success');

        $pubSix = WebPublishedResult::where('exam_id', $exam->id)
            ->where('class_id', $this->classSix->id)
            ->firstOrFail();
        $this->assertTrue($pubSix->is_published);

        $this->assertTrue(
            UserActivityLog::where('module', 'Website')
                ->where('event_type', 'website.results.published')
                ->where('subject_id', $pubSix->id)
                ->exists()
        );
    }

    public function test_rbac_enforcement_activity_logs_and_additive_website_rbac_seeder(): void
    {
        $principal = $this->createUserWithRole('principal', 'principal.results@macs.test');
        $office = $this->createUserWithRole('office-assistant', 'office.results@macs.test');
        $teacher = $this->createUserWithRole('teacher', 'teacher.results@macs.test');
        $accountant = $this->createUserWithRole('account-manager', 'accountant.results@macs.test');

        $student = $this->createStudent($this->classFive);
        $subject = Subject::create([
            'class_id'     => $this->classFive->id,
            'subject_name' => 'English',
            'subject_code' => '107',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->operator->id,
        ]);
        $exam = Exam::create([
            'name'            => '2nd Term Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => null,
            'start_date'      => '2026-08-10',
            'status'          => 'upcoming',
        ]);
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $exam->id,
            'class_id'        => $this->classFive->id,
            'subject_id'      => $subject->id,
            'student_id'      => $student->id,
            'written_mark'    => 88,
            'total_mark'      => 88,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);

        // 1. Teacher & Account Manager blocked (403) from viewing AND managing
        foreach ([$teacher, $accountant] as $blocked) {
            $this->actingAs($blocked)->get(route('website.results.index'))->assertStatus(403);
            $this->actingAs($blocked)->post(route('website.results.publish'), [
                'exam_id'  => $exam->id,
                'class_id' => $this->classFive->id,
            ])->assertStatus(403);
        }

        // 2. Office Assistant can GET /website/results (200, read-only), but 403 on all POST mutations
        $this->actingAs($office)
            ->get(route('website.results.index'))
            ->assertStatus(200)
            ->assertSee('Published Portal Results')
            ->assertSee('View Only Access');

        $this->actingAs($office)->post(route('website.results.publish'), [
            'exam_id'  => $exam->id,
            'class_id' => $this->classFive->id,
        ])->assertStatus(403);

        $this->actingAs($office)->post(route('website.results.unpublish'), [
            'exam_id'  => $exam->id,
            'class_id' => $this->classFive->id,
        ])->assertStatus(403);

        $this->actingAs($office)->post(route('website.results.bulk-publish'), [
            'exam_id' => $exam->id,
        ])->assertStatus(403);

        // 3. Principal can view, publish, unpublish, and bulk-publish — each recording Website activity log
        UserActivityLog::query()->delete();

        $this->actingAs($principal)
            ->get(route('website.results.index'))
            ->assertStatus(200)
            ->assertSee('Published Results')
            ->assertSee('Publish All Ready Classes');

        $this->actingAs($principal)
            ->post(route('website.results.publish'), [
                'exam_id'  => $exam->id,
                'class_id' => $this->classFive->id,
            ])
            ->assertRedirect();

        $this->actingAs($principal)
            ->post(route('website.results.unpublish'), [
                'exam_id'  => $exam->id,
                'class_id' => $this->classFive->id,
            ])
            ->assertRedirect();

        $this->actingAs($principal)
            ->post(route('website.results.bulk-publish'), [
                'exam_id' => $exam->id,
            ])
            ->assertRedirect();

        $this->assertTrue(
            UserActivityLog::where('module', 'Website')
                ->where('event_type', 'website.results.published')
                ->where('actor_user_id', $principal->id)
                ->exists()
        );
        $this->assertTrue(
            UserActivityLog::where('module', 'Website')
                ->where('event_type', 'website.results.unpublished')
                ->where('actor_user_id', $principal->id)
                ->exists()
        );
        $this->assertTrue(
            UserActivityLog::where('module', 'Website')
                ->where('event_type', 'website.results.bulk_published')
                ->where('actor_user_id', $principal->id)
                ->exists()
        );

        // 4. WebsiteRbacSeeder additive non-destructive verification
        Privilege::whereIn('slug', ['website.results.view', 'website.results.manage'])->delete();

        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $principalRole = Role::where('slug', 'principal')->firstOrFail();
        $officeRole = Role::where('slug', 'office-assistant')->firstOrFail();
        $accountRole = Role::where('slug', 'account-manager')->firstOrFail();
        $teacherRole = Role::where('slug', 'teacher')->firstOrFail();

        // Simulate custom live revocation on Account Manager (`expenses.edit`)
        $expensesEdit = Privilege::where('slug', 'expenses.edit')->firstOrFail();
        $accountRole->privileges()->detach($expensesEdit->id);

        (new WebsiteRbacSeeder())->run();

        // Custom revocation untouched
        $this->assertFalse($accountRole->privileges()->where('slug', 'expenses.edit')->exists());

        // Exact new default assignments
        $this->assertTrue($adminRole->privileges()->where('slug', 'website.results.view')->exists());
        $this->assertTrue($adminRole->privileges()->where('slug', 'website.results.manage')->exists());
        $this->assertTrue($principalRole->privileges()->where('slug', 'website.results.view')->exists());
        $this->assertTrue($principalRole->privileges()->where('slug', 'website.results.manage')->exists());
        $this->assertTrue($officeRole->privileges()->where('slug', 'website.results.view')->exists());
        $this->assertFalse($officeRole->privileges()->where('slug', 'website.results.manage')->exists());
        $this->assertFalse($accountRole->privileges()->where('slug', 'website.results.view')->exists());
        $this->assertFalse($teacherRole->privileges()->where('slug', 'website.results.view')->exists());

        // Idempotency: revoking website.results.view from office-assistant is preserved on re-run
        $resultsViewPriv = Privilege::where('slug', 'website.results.view')->firstOrFail();
        $officeRole->privileges()->detach($resultsViewPriv->id);

        (new WebsiteRbacSeeder())->run();

        $this->assertFalse($officeRole->privileges()->where('slug', 'website.results.view')->exists());
    }

    public function test_branch_scoped_publishing_combined_default_mode_toggle_and_portal_branch_isolation(): void
    {
        $ekdanto = Branch::create([
            'branch_name' => 'Ekdanto Branch',
            'status'      => 'Active',
            'user_id'     => $this->operator->id,
        ]);

        // 1 active student in Jalalpur Class Five with marks in Annual Exam 2026
        $jalalpurStu = $this->createStudent($this->classFive, [
            'student_identity' => '26120J50001',
            'guardian_mobile'  => '01750000111',
            'branch_id'        => $this->branch->id,
        ]);

        // 2 active students in Ekdanto Class Five with ZERO marks (must NOT dilute Jalalpur readiness!)
        $ekdantoStu = $this->createStudent($this->classFive, [
            'student_identity' => '26120E50001',
            'guardian_mobile'  => '01750000222',
            'branch_id'        => $ekdanto->id,
        ]);
        $this->createStudent($this->classFive, [
            'student_identity' => '26120E50002',
            'guardian_mobile'  => '01750000223',
            'branch_id'        => $ekdanto->id,
        ]);

        $subFive = Subject::create([
            'class_id'     => $this->classFive->id,
            'subject_name' => 'বাংলা',
            'subject_code' => '101',
            'subject_type' => 'Theory',
            'status'       => 'Active',
            'user_id'      => $this->operator->id,
        ]);
        ExamSchedule::create([
            'branch_id'  => $this->branch->id,
            'exam_id'    => null,
            'class_id'   => $this->classFive->id,
            'subject_id' => $subFive->id,
            'full_marks' => 100,
            'pass_marks' => 33,
        ]);

        $annual = Exam::create([
            'name'            => 'Annual Exam 2026',
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => null,
            'start_date'      => '2026-11-20',
            'status'          => 'upcoming',
        ]);

        // Mark ONLY Jalalpur student
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $this->branch->id,
            'exam_id'         => $annual->id,
            'class_id'        => $this->classFive->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subFive->id,
            'student_id'      => $jalalpurStu->id,
            'written_mark'    => 90,
            'total_mark'      => 90,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);

        // Jalalpur publishes Annual Exam 2026 WITHOUT explicit result_mode -> auto-defaults to 'combined'!
        $this->actingAs($this->operator)
            ->post(route('website.results.publish'), [
                'branch_id' => $this->branch->id,
                'exam_id'   => $annual->id,
                'class_id'  => $this->classFive->id,
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $annual->id, 'branch_id' => $this->branch->id]))
            ->assertSessionHas('success');

        $jalalpurPub = WebPublishedResult::where('branch_id', $this->branch->id)
            ->where('exam_id', $annual->id)
            ->where('class_id', $this->classFive->id)
            ->firstOrFail();

        $this->assertTrue($jalalpurPub->is_published);
        $this->assertSame(WebPublishedResult::MODE_COMBINED, $jalalpurPub->result_mode);

        // Admin toggles mode to 'single' cleanly via website.results.mode
        $this->actingAs($this->operator)
            ->post(route('website.results.mode'), [
                'branch_id'   => $this->branch->id,
                'exam_id'     => $annual->id,
                'class_id'    => $this->classFive->id,
                'result_mode' => 'single',
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $annual->id, 'branch_id' => $this->branch->id]))
            ->assertSessionHas('success');

        $this->assertSame(WebPublishedResult::MODE_SINGLE, $jalalpurPub->fresh()->result_mode);

        // Ekdanto has 0 marks so publishing Ekdanto Class Five is blocked cleanly
        $this->actingAs($this->operator)
            ->from(route('website.results.index', ['exam_id' => $annual->id, 'branch_id' => $ekdanto->id]))
            ->post(route('website.results.publish'), [
                'branch_id' => $ekdanto->id,
                'exam_id'   => $annual->id,
                'class_id'  => $this->classFive->id,
            ])
            ->assertRedirect(route('website.results.index', ['exam_id' => $annual->id, 'branch_id' => $ekdanto->id]))
            ->assertSessionHasErrors('class_id');

        // StudentPortalResultService branch isolation: even if Ekdanto student gets marks later,
        // Jalalpur's publication row MUST NOT expose them on Ekdanto student's /portal!
        Mark::create([
            'session_year_id' => $this->sessionYear->id,
            'branch_id'       => $ekdanto->id,
            'exam_id'         => $annual->id,
            'class_id'        => $this->classFive->id,
            'section_id'      => $this->section->id,
            'subject_id'      => $subFive->id,
            'student_id'      => $ekdantoStu->id,
            'written_mark'    => 85,
            'total_mark'      => 85,
            'letter_grade'    => 'A+',
            'grade_point'     => 5.0,
            'is_absent'       => 0,
        ]);

        $tokenJalalpur = $this->loginStudent($jalalpurStu, '203.0.113.91');
        $tokenEkdanto = $this->loginStudent($ekdantoStu, '203.0.113.92');

        $this->signedGet('/api/v1/website/student/results', ['X-MACS-Student-Token' => $tokenJalalpur])
            ->assertStatus(200)
            ->assertJsonPath('data.summary.totalExams', 1);

        $this->signedGet('/api/v1/website/student/results', ['X-MACS-Student-Token' => $tokenEkdanto])
            ->assertStatus(200)
            ->assertJsonPath('data.summary.totalExams', 0)
            ->assertJsonPath('data.summary.avgGpa', null);
    }
}
