<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Classes;
use App\Models\Section;
use App\Models\SessionYear;
use App\Models\Shift;
use App\Models\Student;
use App\Models\StudentAcademicHistory;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Website\WebStudentAuthLog;
use App\Models\Website\WebStudentSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StudentPortalPhase2ATest extends TestCase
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
            'website.api_token'                             => self::TEST_API_TOKEN,
            'website.hmac_secret'                           => self::TEST_HMAC_SECRET,
            'website.timestamp_tolerance_seconds'           => 300,
            'website.student_portal.session_ttl_seconds'    => 86400,
            'website.student_portal.max_concurrent_sessions'=> 5,
            'website.student_portal.lockout_max_attempts'   => 5,
            'website.student_portal.lockout_seconds'        => 900,
        ]);

        $this->operator = User::create([
            'name'     => 'ERP Operator',
            'email'    => 'operator.portal@macs.test',
            'password' => Hash::make('SecretPass123!'),
        ]);

        $this->branch = Branch::create(['branch_name' => 'Jalalpur Branch', 'user_id' => $this->operator->id]);
        $this->schoolClass = Classes::create(['class_name' => 'Six', 'user_id' => $this->operator->id]);
        $this->section = Section::create(['section_name' => 'A', 'user_id' => $this->operator->id]);
        $this->shift = Shift::create([
            'name'       => 'Morning',
            'shift_name' => 'Morning',
            'type'       => 'student',
            'user_id'    => $this->operator->id,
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
            'student_identity'    => '24120P' . $suffix,
            'card_number'         => '00095' . $suffix,
            'roll_number'         => '01',
            'student_name'        => 'Test Student One',
            'name_in_bangla'      => 'টেস্ট শিক্ষার্থী এক',
            'birth_certificate'   => '20157615509104825',
            'blood_group'         => 'B+',
            'religion'            => 'Islam',
            'photo'               => 'img/boy.png',
            'document_file'       => 'student_documents/secret-doc.pdf',
            'dob'                 => '2015-03-01',
            'gender'              => 'Female',
            'email'               => 'private.student@macs.test',
            'father_name'         => 'Father Name En',
            'father_name_bn'      => 'পিতার নাম',
            'father_nid'          => '19801234567890123',
            'father_mobile'       => '01811223344',
            'father_occupation'   => 'Business',
            'mother_name'         => 'Mother Name En',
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
            'guardian_name'       => 'Guardian Name',
            'guardian_occupation' => 'Service',
            'guardian_mobile'     => '01706344362',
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
        ?string $hmacSecret = null,
    ): array {
        $ts = (string) time();
        $nonce = 'nonce-' . Str::uuid()->toString();
        $canonicalPath = '/' . ltrim((string) (parse_url($path, PHP_URL_PATH) ?: $path), '/');
        $canonical = strtoupper($method)
            . "\n" . $canonicalPath
            . "\n" . $ts
            . "\n" . $nonce
            . "\n" . hash('sha256', $rawBody);

        $signature = hash_hmac('sha256', $canonical, $hmacSecret ?? self::TEST_HMAC_SECRET);

        return array_merge([
            'Authorization'    => 'Bearer ' . self::TEST_API_TOKEN,
            'X-MACS-Timestamp' => $ts,
            'X-MACS-Nonce'     => $nonce,
            'X-MACS-Signature' => $signature,
            'Accept'           => 'application/json',
        ], $extraHeaders);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $extraHeaders
     */
    private function signedPostJson(string $path, array $payload, array $extraHeaders = []): TestResponse
    {
        $rawBody = (string) json_encode($payload);
        $headers = $this->signedHeaders('POST', $path, $rawBody, array_merge([
            'Content-Type' => 'application/json',
        ], $extraHeaders));

        return $this->call(
            'POST',
            $path,
            [],
            [],
            [],
            $this->transformHeadersToServerVars($headers),
            $rawBody
        );
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    private function signedGet(string $path, array $extraHeaders = []): TestResponse
    {
        return $this->withHeaders($this->signedHeaders('GET', $path, '', $extraHeaders))
            ->get($path);
    }

    private function tinyPngBytes(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
    }

    public function test_s2s_boundary_rejects_unsigned_and_invalid_hmac_with_json_401(): void
    {
        $resLogin = $this->post('/api/v1/website/student/auth/login', [
            'studentId' => '24120P00057',
            'password'  => '01706344362',
        ]);
        $resLogin->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);
        $this->assertStringNotContainsString('<html', strtolower((string) $resLogin->getContent()));

        $badHeaders = $this->signedHeaders('GET', '/api/v1/website/student/me', '', [], 'wrong-secret');
        $resMe = $this->withHeaders($badHeaders)->get('/api/v1/website/student/me');
        $resMe->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson(['code' => 'WEBSITE_API_INVALID_SIGNATURE']);
    }

    public function test_active_student_logs_in_with_all_phone_formats_hashes_token_and_never_pollutes_staff_activity_logs(): void
    {
        $student = $this->createStudent([
            'student_identity' => '24120P00057',
            'guardian_mobile'  => '01706344362',
        ]);

        // Clear any creation logs from fixture setup so we assert strictly ZERO staff logs during student auth
        UserActivityLog::query()->delete();

        $variants = [
            ['id' => '  24120p00057 ', 'pw' => '01706344362', 'ip' => '203.0.113.10'],
            ['id' => '24120P00057',    'pw' => '+8801706344362', 'ip' => '203.0.113.11'],
            ['id' => '24120P00057',    'pw' => '8801706344362', 'ip' => '203.0.113.12'],
            ['id' => '24120P00057',    'pw' => '01706-344 362', 'ip' => '203.0.113.13'],
            ['id' => '24120P00057',    'pw' => '০১৭০৬৩৪৪৩৬২', 'ip' => '203.0.113.14'],
        ];

        foreach ($variants as $v) {
            $res = $this->signedPostJson('/api/v1/website/student/auth/login', [
                'studentId' => $v['id'],
                'password'  => $v['pw'],
            ], ['X-Forwarded-Client-IP' => $v['ip']]);

            $res->assertStatus(200)
                ->assertJsonPath('session.ttlSeconds', 86400)
                ->assertJsonPath('student.studentIdentity', '24120P00057')
                ->assertJsonPath('student.className', 'Six')
                ->assertJsonPath('student.hasPhoto', false);

            $cacheControl = (string) $res->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cacheControl);
            $this->assertStringContainsString('no-store', $cacheControl);

            $plainToken = (string) $res->json('session.token');
            $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $plainToken);

            // DB stores ONLY SHA-256 hash, NEVER plaintext token
            $this->assertDatabaseMissing('web_student_sessions', ['token_hash' => $plainToken]);
            $this->assertDatabaseHas('web_student_sessions', [
                'student_id' => $student->id,
                'token_hash' => hash('sha256', $plainToken),
            ]);
        }

        $this->assertSame(5, WebStudentAuthLog::where('event_type', 'login_success')->count());
        $this->assertSame(0, UserActivityLog::count(), 'Student portal auth must NEVER write to staff user_activity_logs.');
    }

    public function test_anti_enumeration_rejects_unknown_wrong_father_mobile_and_inactive_with_identical_401(): void
    {
        $this->createStudent([
            'student_identity' => '24120P00101',
            'guardian_mobile'  => '01706344362',
            'father_mobile'    => '01811223344',
            'status'           => 'Active',
        ]);

        $this->createStudent([
            'student_identity' => '24120P00102',
            'guardian_mobile'  => '01706344362',
            'status'           => 'Inactive',
        ]);

        $cases = [
            ['studentId' => '99999X99999', 'password' => '01706344362', 'ip' => '198.51.100.1'], // unknown ID
            ['studentId' => '24120P00101', 'password' => '01799999999', 'ip' => '198.51.100.2'], // wrong phone
            ['studentId' => '24120P00101', 'password' => '01811223344', 'ip' => '198.51.100.3'], // father_mobile (NOT guardian_mobile!)
            ['studentId' => '24120P00102', 'password' => '01706344362', 'ip' => '198.51.100.4'], // Inactive student
        ];

        $bodies = [];
        foreach ($cases as $c) {
            $res = $this->signedPostJson('/api/v1/website/student/auth/login', [
                'studentId' => $c['studentId'],
                'password'  => $c['password'],
            ], ['X-Forwarded-Client-IP' => $c['ip']]);

            $res->assertStatus(401)
                ->assertJson([
                    'error' => 'Invalid Student ID or password.',
                    'code'  => 'STUDENT_AUTH_INVALID_CREDENTIALS',
                ]);
            $bodies[] = $res->getContent();
        }

        // All 4 failure responses must be byte-for-byte identical (zero enumeration oracle)
        $this->assertCount(1, array_unique($bodies));
    }

    public function test_five_consecutive_failures_trigger_per_identity_lockout_and_block_valid_password(): void
    {
        $this->createStudent([
            'student_identity' => '24120P00201',
            'guardian_mobile'  => '01706344362',
        ]);

        // Send 4 wrong attempts from distinct IPs (avoiding per-IP limiter while hitting per-identity counter)
        for ($i = 1; $i <= 4; $i++) {
            $this->signedPostJson('/api/v1/website/student/auth/login', [
                'studentId' => '24120P00201',
                'password'  => '0170000000' . $i,
            ], ['X-Forwarded-Client-IP' => "198.51.100.1{$i}"])
                ->assertStatus(401)
                ->assertJson(['code' => 'STUDENT_AUTH_INVALID_CREDENTIALS']);
        }

        // 5th consecutive failure triggers 15-min lockout (429 + Retry-After)
        $lockRes = $this->signedPostJson('/api/v1/website/student/auth/login', [
            'studentId' => '24120P00201',
            'password'  => '01700000005',
        ], ['X-Forwarded-Client-IP' => '198.51.100.15']);

        $lockRes->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson(['code' => 'STUDENT_AUTH_LOCKED']);

        // Subsequent VALID password from another IP is STILL blocked during lockout
        $blockedValid = $this->signedPostJson('/api/v1/website/student/auth/login', [
            'studentId' => '24120P00201',
            'password'  => '01706344362',
        ], ['X-Forwarded-Client-IP' => '198.51.100.16']);

        $blockedValid->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson(['code' => 'STUDENT_AUTH_LOCKED']);

        $this->assertGreaterThanOrEqual(2, WebStudentAuthLog::where('event_type', 'login_locked')->count());
    }

    public function test_authenticated_me_returns_whitelisted_masked_profile_with_zero_pii_or_erp_leakage(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('student_photos/student-a.png', $this->tinyPngBytes());

        $student = $this->createStudent([
            'student_identity'  => '24120P00301',
            'guardian_mobile'   => '01706344362',
            'father_mobile'     => '01811223344',
            'mother_mobile'     => '01911223344',
            'father_nid'        => '19801234567890123',
            'mother_nid'        => '19851234567890456',
            'birth_certificate' => '20157615509104825',
            'card_number'       => '0009544276',
            'photo'             => 'student_photos/student-a.png',
            'document_file'     => 'student_documents/private-birth-cert.pdf',
        ]);

        StudentAcademicHistory::create([
            'student_id'      => $student->id,
            'session_year_id' => $this->sessionYear->id,
            'class_id'        => $this->schoolClass->id,
            'section_id'      => $this->section->id,
            'roll_number'     => '01',
            'status'          => 'Promoted',
        ]);

        $loginRes = $this->signedPostJson('/api/v1/website/student/auth/login', [
            'studentId' => '24120P00301',
            'password'  => '01706344362',
        ], ['X-Forwarded-Client-IP' => '203.0.113.50']);

        $loginRes->assertStatus(200)->assertJsonPath('student.hasPhoto', true);
        $token = (string) $loginRes->json('session.token');

        $meRes = $this->signedGet('/api/v1/website/student/me', [
            'X-MACS-Student-Token'  => $token,
            'X-Forwarded-Client-IP' => '203.0.113.50',
        ]);

        $meRes->assertStatus(200)
            ->assertJsonPath('data.studentIdentity', '24120P00301')
            ->assertJsonPath('data.hasPhoto', true)
            ->assertJsonPath('data.photoUrl', '/api/student/photo')
            ->assertJsonPath('data.family.emergencyContactMasked', '017****4362')
            ->assertJsonPath('data.identitySummary.birthCertificateMasked', '*************4825')
            ->assertJsonPath('data.identitySummary.rfidCardMasked', '******4276')
            ->assertJsonPath('meta.phase', '2B')
            ->assertJsonPath('meta.modulesAvailable.profile', true)
            ->assertJsonPath('meta.modulesAvailable.attendance', true)
            ->assertJsonPath('meta.modulesAvailable.results', true)
            ->assertJsonPath('meta.modulesAvailable.fees', true);

        $cacheControl = (string) $meRes->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertSame('nosniff', $meRes->headers->get('X-Content-Type-Options'));

        // Zero forbidden PII / internal ERP leakage anywhere in JSON body
        $rawJson = (string) $meRes->getContent();
        foreach ([
            '19801234567890123',  // father_nid
            '19851234567890456',  // mother_nid
            '20157615509104825',  // raw birth_certificate
            '0009544276',         // raw RFID card_number
            '01706344362',        // raw guardian_mobile
            '01811223344',        // raw father_mobile
            '01911223344',        // raw mother_mobile
            'student_documents/', // document_file
            'student_photos/',    // raw photo disk path
            '/admin',
            'http://localhost',
            'father_nid',
            'mother_nid',
            'sms_status',
            'discontinued_month',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $rawJson, "Leaked forbidden string: {$forbidden}");
        }

        // Verify internal PK `id` is NOT present in `data`
        $this->assertArrayNotHasKey('id', (array) $meRes->json('data'));
    }

    public function test_cross_student_idor_attempts_strictly_return_authenticated_student_only(): void
    {
        Storage::fake('public');
        $pngA = $this->tinyPngBytes();
        $jpgB = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";
        Storage::disk('public')->put('student_photos/a.png', $pngA);
        Storage::disk('public')->put('student_photos/b.jpg', $jpgB);

        $studentA = $this->createStudent([
            'student_identity' => '24120P00401',
            'student_name'     => 'Student Alpha',
            'guardian_mobile'  => '01711111111',
            'photo'            => 'student_photos/a.png',
        ]);

        $studentB = $this->createStudent([
            'student_identity' => '24120P00402',
            'student_name'     => 'Student Beta',
            'guardian_mobile'  => '01722222222',
            'photo'            => 'student_photos/b.jpg',
        ]);

        $tokenA = (string) $this->signedPostJson('/api/v1/website/student/auth/login', [
            'studentId' => '24120P00401',
            'password'  => '01711111111',
        ], ['X-Forwarded-Client-IP' => '203.0.113.61'])->json('session.token');

        // Attempt IDOR on /me with Student B query params
        $meRes = $this->signedGet(
            "/api/v1/website/student/me?student_id={$studentB->id}&studentIdentity={$studentB->student_identity}",
            ['X-MACS-Student-Token' => $tokenA, 'X-Forwarded-Client-IP' => '203.0.113.61']
        );
        $meRes->assertStatus(200)
            ->assertJsonPath('data.studentIdentity', '24120P00401')
            ->assertJsonPath('data.nameEn', 'Student Alpha');
        $this->assertStringNotContainsString('Student Beta', (string) $meRes->getContent());

        // Attempt IDOR on /photo with Student B query params -> strictly returns Student A's PNG, NOT Student B's JPEG
        $photoRes = $this->signedGet(
            "/api/v1/website/student/photo?student_id={$studentB->id}&studentIdentity={$studentB->student_identity}",
            ['X-MACS-Student-Token' => $tokenA, 'X-Forwarded-Client-IP' => '203.0.113.61']
        );
        $photoRes->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_logout_revocation_inactive_cutoff_and_max_concurrent_sessions_cap(): void
    {
        $student = $this->createStudent([
            'student_identity' => '24120P00501',
            'guardian_mobile'  => '01733333333',
        ]);

        // Issue 6 sessions (max_concurrent_sessions = 5 -> session #1 must be revoked automatically)
        $tokens = [];
        for ($i = 1; $i <= 6; $i++) {
            $res = $this->signedPostJson('/api/v1/website/student/auth/login', [
                'studentId' => '24120P00501',
                'password'  => '01733333333',
            ], ['X-Forwarded-Client-IP' => "203.0.113.7{$i}"]);
            $res->assertStatus(200);
            $tokens[$i] = (string) $res->json('session.token');
        }

        // Token #1 was auto-revoked; Token #6 is active
        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokens[1]])
            ->assertStatus(401)
            ->assertJson(['code' => 'STUDENT_SESSION_INVALID']);

        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokens[6]])
            ->assertStatus(200);

        // Logout revokes Token #6 immediately
        $this->signedPostJson('/api/v1/website/student/auth/logout', [], [
            'X-MACS-Student-Token' => $tokens[6],
        ])->assertStatus(200)->assertJson(['authenticated' => false]);

        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokens[6]])
            ->assertStatus(401);

        // Switching student to Inactive immediately invalidates remaining active session (#5)
        $student->update(['status' => 'Inactive']);
        $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $tokens[5]])
            ->assertStatus(401)
            ->assertJson(['code' => 'STUDENT_SESSION_INVALID']);

        $session5 = WebStudentSession::where('token_hash', hash('sha256', $tokens[5]))->firstOrFail();
        $this->assertNotNull($session5->revoked_at);
    }

    public function test_photo_endpoint_streams_valid_images_and_rejects_default_missing_traversal_and_svg(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('student_photos/valid.png', $this->tinyPngBytes());
        Storage::disk('public')->put('student_photos/evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        $cases = [
            ['id' => '24120P00601', 'photo' => 'student_photos/valid.png', 'expectStatus' => 200, 'hasPhoto' => true],
            ['id' => '24120P00602', 'photo' => 'img/boy.png',              'expectStatus' => 404, 'hasPhoto' => false],
            ['id' => '24120P00603', 'photo' => 'student_photos/ghost.jpg', 'expectStatus' => 404, 'hasPhoto' => false],
            ['id' => '24120P00604', 'photo' => 'student_photos/../.env',   'expectStatus' => 404, 'hasPhoto' => false],
            ['id' => '24120P00605', 'photo' => 'student_photos/evil.svg',  'expectStatus' => 404, 'hasPhoto' => false],
        ];

        foreach ($cases as $idx => $case) {
            $this->createStudent([
                'student_identity' => $case['id'],
                'guardian_mobile'  => '01744444444',
                'photo'            => $case['photo'],
            ]);

            $token = (string) $this->signedPostJson('/api/v1/website/student/auth/login', [
                'studentId' => $case['id'],
                'password'  => '01744444444',
            ], ['X-Forwarded-Client-IP' => '203.0.113.8' . $idx])->json('session.token');

            $this->signedGet('/api/v1/website/student/me', ['X-MACS-Student-Token' => $token])
                ->assertStatus(200)
                ->assertJsonPath('data.hasPhoto', $case['hasPhoto'])
                ->assertJsonPath('data.photoUrl', $case['hasPhoto'] ? '/api/student/photo' : null);

            $photoRes = $this->signedGet('/api/v1/website/student/photo', ['X-MACS-Student-Token' => $token]);
            $photoRes->assertStatus($case['expectStatus']);

            $cacheControl = (string) $photoRes->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cacheControl);
            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertSame('nosniff', $photoRes->headers->get('X-Content-Type-Options'));

            if ($case['expectStatus'] === 200) {
                $photoRes->assertHeader('Content-Type', 'image/png');
            } else {
                $photoRes->assertJson(['code' => 'STUDENT_PHOTO_NOT_FOUND']);
            }
        }
    }
}
