<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Website\WebAdmissionApplication;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebsiteAdmissionTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_TOKEN = 'macs-test-admission-token-64chars-0123456789abcdef0123456789';
    private const TEST_HMAC_SECRET = 'macs-test-admission-hmac-64chars-fedcba9876543210fedcba987654';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'website.api_token'                      => self::TEST_API_TOKEN,
            'website.hmac_secret'                    => self::TEST_HMAC_SECRET,
            'website.timestamp_tolerance_seconds'    => 300,
            'website.admissions.private_disk'        => 'local',
            'website.admissions.rate_limit_per_10_min' => 5,
            'website.admissions.rate_limit_per_day'  => 15,
        ]);

        (new RbacCatalogSeeder())->run();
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
     * @param  array<string, mixed>  $payload
     */
    private function signedPost(string $path, array $payload, string $clientIp = '203.0.113.50'): TestResponse
    {
        $canonicalPath = '/' . ltrim($path, '/');
        $rawBody = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = (string) time();
        $nonce = (string) Str::uuid();
        $canonical = "POST\n{$canonicalPath}\n{$timestamp}\n{$nonce}\n" . hash('sha256', $rawBody);
        $signature = hash_hmac('sha256', $canonical, self::TEST_HMAC_SECRET);

        return $this->call(
            'POST',
            $canonicalPath,
            [],
            [],
            [],
            [
                'CONTENT_TYPE'               => 'application/json',
                'HTTP_ACCEPT'                => 'application/json',
                'HTTP_AUTHORIZATION'         => 'Bearer ' . self::TEST_API_TOKEN,
                'HTTP_X_MACS_TIMESTAMP'      => $timestamp,
                'HTTP_X_MACS_NONCE'          => $nonce,
                'HTTP_X_MACS_SIGNATURE'      => $signature,
                'HTTP_X_FORWARDED_CLIENT_IP' => $clientIp,
            ],
            $rawBody
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        // Minimal valid 1x1 PNG binary
        $tinyPng = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            true
        );
        $tinyPdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";

        return array_merge([
            'sessionYear'        => '2026-27',
            'targetClass'        => 'class-5',
            'preferredShift'     => 'morning',
            'studentNameEn'      => 'Tanvir Ahmed',
            'studentNameBn'      => 'তানভীর আহমেদ',
            'dateOfBirth'        => '2016-05-14',
            'gender'             => 'Male',
            'religion'           => 'Islam',
            'bloodGroup'         => 'O+',
            'birthCertificateNo' => '20167615509104825',
            'previousSchool'     => 'Jalalpur Primary School',
            'previousClass'      => 'Class 4',
            'fatherName'         => 'Md. Rafiqul Islam',
            'fatherOccupation'   => 'Business',
            'fatherMobile'       => '+880 1711-223344',
            'motherName'         => 'Mst. Nasima Khatun',
            'motherOccupation'   => 'Homemaker',
            'motherMobile'       => '০১৮১২-৩৩৪৪৫৫',
            'guardianMobile'     => '০১৭০৬-৩৪৪৩৬২',
            'guardianEmail'      => 'guardian@example.com',
            'presentAddress'     => 'Jalalpur, Pabna Sadar, Pabna',
            'permanentAddress'   => 'Jalalpur, Pabna Sadar, Pabna',
            'applicantNote'      => 'Sibling currently studies in Class 8.',
            'locale'             => 'bn',
            'photo'              => [
                'filename'      => 'tanvir-photo.png',
                'contentBase64' => base64_encode((string) $tinyPng),
            ],
            'document'           => [
                'filename'      => 'birth-cert.pdf',
                'contentBase64' => base64_encode($tinyPdf),
            ],
        ], $overrides);
    }

    public function test_unauthenticated_api_request_is_rejected(): void
    {
        $response = $this->postJson('/api/v1/website/admissions/submit', $this->validPayload());

        $response->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);
    }

    public function test_valid_submission_persists_in_isolated_table_with_private_files_and_no_activity_log(): void
    {
        $initialLogCount = UserActivityLog::count();

        $response = $this->signedPost('/api/v1/website/admissions/submit', $this->validPayload(), '198.51.100.10');

        $response->assertStatus(201)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertJsonPath('sessionYear', '2026-27')
            ->assertJsonPath('targetClass', 'class-5')
            ->assertJsonPath('targetClassLabel', 'Class 5')
            ->assertJsonPath('preferredShift', 'morning')
            ->assertJsonPath('studentNameEn', 'Tanvir Ahmed')
            ->assertJsonPath('guardianMobileMasked', '017****4362')
            ->assertJsonPath('hasPhoto', true)
            ->assertJsonPath('hasDocument', true);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);

        $trackingId = (string) $response->json('trackingId');
        $this->assertMatchesRegularExpression('/^MACS-2026-[A-Z0-9]{6}$/', $trackingId);

        $record = WebAdmissionApplication::where('tracking_id', $trackingId)->first();
        $this->assertNotNull($record);
        $this->assertSame('01706344362', $record->guardian_mobile);
        $this->assertSame('01711223344', $record->father_mobile);
        $this->assertSame('01812334455', $record->mother_mobile);
        $this->assertSame('pending', $record->status);
        $this->assertNotNull($record->photo_path);
        $this->assertNotNull($record->document_path);
        $this->assertStringStartsWith('website_private/admissions/photos/', $record->photo_path);
        $this->assertStringStartsWith('website_private/admissions/documents/', $record->document_path);
        Storage::disk('local')->assertExists($record->photo_path);
        Storage::disk('local')->assertExists($record->document_path);

        // Public unauthenticated submit MUST NOT pollute staff user_activity_logs
        $this->assertSame($initialLogCount, UserActivityLog::count());
    }

    public function test_svg_and_invalid_mobile_are_rejected(): void
    {
        $svgPayload = $this->validPayload([
            'photo' => [
                'filename'      => 'evil.svg',
                'contentBase64' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            ],
        ]);

        $this->signedPost('/api/v1/website/admissions/submit', $svgPayload, '198.51.100.11')
            ->assertStatus(422)
            ->assertJson(['code' => 'ADMISSION_INVALID_ATTACHMENT']);

        $badPhone = $this->validPayload([
            'guardianMobile' => '12345',
            'photo'          => null,
            'document'       => null,
        ]);

        $this->signedPost('/api/v1/website/admissions/submit', $badPhone, '198.51.100.12')
            ->assertStatus(422)
            ->assertJson(['code' => 'ADMISSION_INVALID_MOBILE']);

        $this->assertSame(0, WebAdmissionApplication::count());
    }

    public function test_per_ip_rate_limit_blocks_excessive_submissions(): void
    {
        RateLimiter::clear('wpa:10m:' . hash_hmac('sha256', '198.51.100.99', self::TEST_HMAC_SECRET));
        config(['website.admissions.rate_limit_per_10_min' => 2]);

        $base = $this->validPayload(['photo' => null, 'document' => null]);

        $this->signedPost('/api/v1/website/admissions/submit', $base, '198.51.100.99')->assertStatus(201);
        $this->signedPost('/api/v1/website/admissions/submit', $base, '198.51.100.99')->assertStatus(201);
        $this->signedPost('/api/v1/website/admissions/submit', $base, '198.51.100.99')
            ->assertStatus(429)
            ->assertJson(['code' => 'ADMISSION_RATE_LIMITED']);
    }

    public function test_erp_admin_console_rbac_private_file_streaming_review_and_deletion(): void
    {
        $submitRes = $this->signedPost('/api/v1/website/admissions/submit', $this->validPayload(), '198.51.100.20');
        $submitRes->assertStatus(201);

        $app = WebAdmissionApplication::firstOrFail();
        $photoPath = $app->photo_path;
        $docPath = $app->document_path;

        $teacher = $this->createUserWithRole('teacher', 'teacher.adm@macs.test');
        $accountManager = $this->createUserWithRole('account-manager', 'accounts.adm@macs.test');
        $officeAssistant = $this->createUserWithRole('office-assistant', 'office.adm@macs.test');

        // Unauthorized roles are strictly blocked
        $this->actingAs($teacher)->get(route('website.admissions.index'))->assertStatus(403);
        $this->actingAs($teacher)->get(route('website.admissions.photo', $app))->assertStatus(403);
        $this->actingAs($accountManager)->get(route('website.admissions.index'))->assertStatus(403);

        // Authorized staff (`office-assistant`) can view list, stream private photo & doc, and review
        $this->actingAs($officeAssistant)
            ->get(route('website.admissions.index'))
            ->assertStatus(200)
            ->assertSee($app->tracking_id)
            ->assertSee('Tanvir Ahmed');

        $photoRes = $this->actingAs($officeAssistant)->get(route('website.admissions.photo', $app));
        $photoRes->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $docRes = $this->actingAs($officeAssistant)->get(route('website.admissions.document', $app));
        $docRes->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Review status update logs explicit staff activity
        $beforeLogs = UserActivityLog::count();
        $this->actingAs($officeAssistant)
            ->patch(route('website.admissions.update_status', $app), [
                'status'      => WebAdmissionApplication::STATUS_SHORTLISTED,
                'admin_notes' => 'Called father, invited for oral assessment on Sunday.',
            ])
            ->assertRedirect();

        $app->refresh();
        $this->assertSame(WebAdmissionApplication::STATUS_SHORTLISTED, $app->status);
        $this->assertSame($officeAssistant->id, $app->reviewed_by);
        $this->assertNotNull($app->reviewed_at);
        $this->assertGreaterThan($beforeLogs, UserActivityLog::count());

        // Deletion removes DB record AND cleans up private files
        $this->actingAs($officeAssistant)
            ->delete(route('website.admissions.destroy', $app))
            ->assertRedirect(route('website.admissions.index'));

        $this->assertDatabaseMissing('web_admission_applications', ['id' => $app->id]);
        Storage::disk('local')->assertMissing((string) $photoPath);
        Storage::disk('local')->assertMissing((string) $docPath);
    }
}
