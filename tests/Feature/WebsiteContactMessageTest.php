<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Website\WebContactMessage;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WebsiteContactMessageTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_TOKEN = 'macs-test-contact-token-64chars-0123456789abcdef0123456789ab';
    private const TEST_HMAC_SECRET = 'macs-test-contact-hmac-64chars-fedcba9876543210fedcba9876543';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'website.api_token'                     => self::TEST_API_TOKEN,
            'website.hmac_secret'                   => self::TEST_HMAC_SECRET,
            'website.timestamp_tolerance_seconds'   => 300,
            'website.contact.rate_limit_per_10_min' => 5,
            'website.contact.rate_limit_per_day'    => 20,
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
    private function signedPost(string $path, array $payload, string $clientIp = '203.0.113.70'): TestResponse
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
        return array_merge([
            'fullName'           => 'Md. Tanvir Ahmed',
            'mobile'             => '০১৭০৬-৩৪৪৩৬২',
            'email'              => 'tanvir@example.com',
            'department'         => 'admission',
            'preferredVisitDate' => '2026-12-20',
            'message'            => 'I would like to know Class 5 admission test dates and seat availability.',
            'locale'             => 'bn',
        ], $overrides);
    }

    public function test_unauthenticated_contact_api_request_is_rejected(): void
    {
        $this->postJson('/api/v1/website/contact/submit', $this->validPayload())
            ->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);
    }

    public function test_valid_contact_submission_persists_isolated_without_staff_activity_log(): void
    {
        $beforeLogs = UserActivityLog::count();

        $response = $this->signedPost('/api/v1/website/contact/submit', $this->validPayload(), '198.51.100.31');

        $response->assertStatus(201)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertJsonPath('fullName', 'Md. Tanvir Ahmed')
            ->assertJsonPath('department', 'admission')
            ->assertJsonPath('departmentLabel', 'Admission Inquiry (Play–Class 9)')
            ->assertJsonPath('mobileMasked', '017****4362')
            ->assertJsonPath('preferredVisitDate', '2026-12-20');

        $refId = (string) $response->json('referenceId');
        $this->assertMatchesRegularExpression('/^MACS-MSG-\d{4}-[A-Z0-9]{6}$/', $refId);

        $record = WebContactMessage::where('reference_id', $refId)->first();
        $this->assertNotNull($record);
        $this->assertSame('01706344362', $record->mobile);
        $this->assertSame(WebContactMessage::STATUS_NEW, $record->status);

        // Must never pollute staff activity logs
        $this->assertSame($beforeLogs, UserActivityLog::count());
    }

    public function test_invalid_mobile_and_rate_limiting_are_enforced(): void
    {
        $this->signedPost(
            '/api/v1/website/contact/submit',
            $this->validPayload(['mobile' => '99999']),
            '198.51.100.32'
        )->assertStatus(422)
            ->assertJson(['code' => 'CONTACT_INVALID_MOBILE']);

        RateLimiter::clear('wpc:10m:' . hash_hmac('sha256', '198.51.100.88', self::TEST_HMAC_SECRET));
        config(['website.contact.rate_limit_per_10_min' => 2]);

        $this->signedPost('/api/v1/website/contact/submit', $this->validPayload(), '198.51.100.88')->assertStatus(201);
        $this->signedPost('/api/v1/website/contact/submit', $this->validPayload(), '198.51.100.88')->assertStatus(201);
        $this->signedPost('/api/v1/website/contact/submit', $this->validPayload(), '198.51.100.88')
            ->assertStatus(429)
            ->assertJson(['code' => 'CONTACT_RATE_LIMITED']);
    }

    public function test_erp_contact_inbox_rbac_triage_and_deletion(): void
    {
        $this->signedPost('/api/v1/website/contact/submit', $this->validPayload(), '198.51.100.33')
            ->assertStatus(201);

        $msg = WebContactMessage::firstOrFail();

        $teacher = $this->createUserWithRole('teacher', 'teacher.contact@macs.test');
        $accountManager = $this->createUserWithRole('account-manager', 'accounts.contact@macs.test');
        $officeAssistant = $this->createUserWithRole('office-assistant', 'office.contact@macs.test');

        $this->actingAs($teacher)->get(route('website.contact_messages.index'))->assertStatus(403);
        $this->actingAs($accountManager)->get(route('website.contact_messages.index'))->assertStatus(403);

        $this->actingAs($officeAssistant)
            ->get(route('website.contact_messages.index'))
            ->assertStatus(200)
            ->assertSee($msg->reference_id)
            ->assertSee('Md. Tanvir Ahmed');

        $beforeLogs = UserActivityLog::count();
        $this->actingAs($officeAssistant)
            ->patch(route('website.contact_messages.update_status', $msg), [
                'status'      => WebContactMessage::STATUS_REPLIED,
                'admin_notes' => 'Called guardian and confirmed admission test schedule.',
            ])
            ->assertRedirect();

        $msg->refresh();
        $this->assertSame(WebContactMessage::STATUS_REPLIED, $msg->status);
        $this->assertSame($officeAssistant->id, $msg->handled_by);
        $this->assertNotNull($msg->handled_at);
        $this->assertGreaterThan($beforeLogs, UserActivityLog::count());

        $this->actingAs($officeAssistant)
            ->delete(route('website.contact_messages.destroy', $msg))
            ->assertRedirect(route('website.contact_messages.index'));

        $this->assertDatabaseMissing('web_contact_messages', ['id' => $msg->id]);
    }
}
