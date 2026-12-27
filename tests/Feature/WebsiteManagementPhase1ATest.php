<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Website\WebEvent;
use App\Models\Website\WebEventMedia;
use App\Models\Website\WebNotice;
use Database\Seeders\RbacCatalogSeeder;
use Database\Seeders\WebsiteRbacSeeder;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebsiteManagementPhase1ATest extends TestCase
{
    use RefreshDatabase;

    private const TEST_API_TOKEN = 'macs-test-api-token-64chars-0123456789abcdef0123456789abcdef';
    private const TEST_HMAC_SECRET = 'macs-test-hmac-secret-64chars-fedcba9876543210fedcba9876543210';
    private const TEST_REVALIDATE_URL = 'https://public-site.example/api/revalidate';
    private const TEST_REVALIDATE_SECRET = 'macs-test-revalidate-secret-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'website.api_token'                   => self::TEST_API_TOKEN,
            'website.hmac_secret'                 => self::TEST_HMAC_SECRET,
            'website.timestamp_tolerance_seconds' => 300,
            'website.revalidate_url'              => self::TEST_REVALIDATE_URL,
            'website.revalidate_secret'           => self::TEST_REVALIDATE_SECRET,
            'website.revalidate_timeout'          => 3,
            'website.storage_disk'                => 'public',
            'website.storage_prefix'              => 'website',
        ]);
    }

    /**
     * Build valid Server-to-Server signed headers for `/api/v1/website/*`.
     *
     * @return array<string, string>
     */
    private function signedHeaders(
        string $method,
        string $path,
        string $body = '',
        ?int $timestamp = null,
        ?string $nonce = null,
        ?string $token = null,
        ?string $hmacSecret = null,
    ): array {
        $ts = (string) ($timestamp ?? time());
        $nonceValue = $nonce ?? ('nonce-' . Str::uuid()->toString());
        $canonicalPath = '/' . ltrim(parse_url($path, PHP_URL_PATH) ?: $path, '/');
        $canonical = strtoupper($method)
            . "\n" . $canonicalPath
            . "\n" . $ts
            . "\n" . $nonceValue
            . "\n" . hash('sha256', $body);

        $signature = hash_hmac('sha256', $canonical, $hmacSecret ?? self::TEST_HMAC_SECRET);

        return [
            'Authorization'    => 'Bearer ' . ($token ?? self::TEST_API_TOKEN),
            'X-MACS-Timestamp' => $ts,
            'X-MACS-Nonce'     => $nonceValue,
            'X-MACS-Signature' => $signature,
        ];
    }

    private function createUserWithRole(string $roleSlug, string $email): User
    {
        $role = Role::where('slug', $roleSlug)->firstOrFail();

        $user = User::create([
            'name'     => ucfirst($roleSlug) . ' Tester',
            'email'    => $email,
            'password' => Hash::make('SecretPass123!'),
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function createFakePdf(string $filename = 'notice.pdf'): UploadedFile
    {
        $pdfBytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($filename, $pdfBytes);
    }

    private function createFakePng(string $filename = 'banner.png'): UploadedFile
    {
        // Minimal valid 1x1 PNG binary
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );

        return UploadedFile::fake()->createWithContent($filename, (string) $pngBytes);
    }

    private function createFakeMp4(string $filename = 'highlight.mp4'): UploadedFile
    {
        // Minimal valid ISO BMFF MP4 header (`ftypisom`) + payload bytes
        $mp4Bytes = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41" . str_repeat("\x00", 64);

        return UploadedFile::fake()->createWithContent($filename, $mp4Bytes);
    }

    public function test_api_rejects_missing_invalid_expired_bad_signature_and_replayed_requests_with_json_only(): void
    {
        // 1. Missing Bearer token (NO Accept: application/json header — must STILL be JSON 401, never 302 /login)
        $resMissing = $this->get('/api/v1/website/notices');
        $resMissing->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);
        $this->assertStringNotContainsString('<html', strtolower($resMissing->getContent()));

        // 2. Invalid Bearer token
        $badTokenHeaders = $this->signedHeaders('GET', '/api/v1/website/notices', '', null, null, 'wrong-token');
        $this->withHeaders($badTokenHeaders)
            ->get('/api/v1/website/notices')
            ->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_UNAUTHORIZED']);

        // 3. Expired timestamp (> 300s ago)
        $expiredHeaders = $this->signedHeaders('GET', '/api/v1/website/notices', '', time() - 600);
        $this->withHeaders($expiredHeaders)
            ->get('/api/v1/website/notices')
            ->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_EXPIRED_TIMESTAMP']);

        // 4. Invalid HMAC signature
        $badSigHeaders = $this->signedHeaders('GET', '/api/v1/website/notices', '', null, null, null, 'wrong-hmac-secret');
        $this->withHeaders($badSigHeaders)
            ->get('/api/v1/website/notices')
            ->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_INVALID_SIGNATURE']);

        // 5. Replayed nonce
        $replayHeaders = $this->signedHeaders('GET', '/api/v1/website/notices');
        $this->withHeaders($replayHeaders)
            ->get('/api/v1/website/notices')
            ->assertStatus(200);

        $this->withHeaders($replayHeaders)
            ->get('/api/v1/website/notices')
            ->assertStatus(401)
            ->assertJson(['code' => 'WEBSITE_API_REPLAY_DETECTED']);

        // 6. Unknown route under /api/v1/website/* returns clean JSON 404 (never HTML)
        $res404 = $this->get('/api/v1/website/nonexistent-endpoint');
        $res404->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJson(['code' => 'WEBSITE_API_NOT_FOUND']);
        $this->assertStringNotContainsString('<html', strtolower($res404->getContent()));
    }

    public function test_signed_notices_and_events_endpoints_return_bilingual_schema_only_published_and_zero_erp_urls(): void
    {
        WebNotice::create([
            'memo_no'               => 'MACS/ADM/2026/01',
            'title_bn'              => 'ভর্তি সংক্রান্ত জরুরি বিজ্ঞপ্তি',
            'title_en'              => 'Urgent Admission Circular',
            'category'              => 'important',
            'notice_date'           => '2026-12-10',
            'issued_by_bn'          => 'অধ্যক্ষের কার্যালয়',
            'issued_by_en'          => 'Office of the Principal',
            'target_audience_bn'    => 'সকল অভিভাবক',
            'target_audience_en'    => 'All Guardians',
            'summary_bn'            => 'ভর্তি ফরম বিতরণ শুরু হয়েছে।',
            'summary_en'            => 'Admission form distribution has started.',
            'details_json'          => [['bn' => 'সকাল ৯টা থেকে বিকেল ৩টা', 'en' => '9:00 AM to 3:00 PM']],
            'attachment_path'       => 'website/notices/2026-12/abcdef0123456789abcdef0123456789.pdf',
            'attachment_name'       => 'admission-2026.pdf',
            'attachment_size_bytes' => 430080,
            'is_pinned'             => true,
            'is_urgent'             => true,
            'status'                => 'published',
            'published_at'          => now(),
        ]);

        WebNotice::create([
            'memo_no'            => 'MACS/ADM/2026/DRAFT',
            'title_bn'           => 'খসড়া নোটিশ',
            'title_en'           => 'Internal Draft Notice',
            'category'           => 'others',
            'notice_date'        => '2026-12-10',
            'issued_by_bn'       => 'অফিস',
            'issued_by_en'       => 'Office',
            'target_audience_bn' => 'স্টাফ',
            'target_audience_en' => 'Staff',
            'summary_bn'         => 'খসড়া',
            'summary_en'         => 'Draft summary',
            'status'             => 'draft',
        ]);

        WebEvent::create([
            'slug'          => 'annual-science-fair-2026',
            'event_date'    => '2026-12-15',
            'tag_bn'        => 'বিজ্ঞান মেলা',
            'tag_en'        => 'Science Fair',
            'tag_tone'      => 'emerald',
            'date_box_tone' => 'amber',
            'title_bn'      => 'বার্ষিক বিজ্ঞান মেলা ২০২৬',
            'title_en'      => 'Annual Science Fair 2026',
            'subtitle_bn'   => 'উদ্ভাবনী প্রজেক্ট প্রদর্শনী',
            'subtitle_en'   => 'Innovative project exhibition',
            'modal_body_bn' => 'বিস্তারিত সূচি এখানে দেওয়া হলো।',
            'modal_body_en' => 'Full event schedule is provided here.',
            'banner_path'   => 'website/events/2026-12/0123456789abcdef0123456789abcdef.png',
            'status'        => 'published',
            'published_at'  => now(),
            'sort_order'    => 1,
        ]);

        WebEvent::create([
            'slug'          => 'archived-event-2024',
            'event_date'    => '2024-05-01',
            'tag_bn'        => 'পুরোনো',
            'tag_en'        => 'Archived',
            'tag_tone'      => 'blue',
            'date_box_tone' => 'slate',
            'title_bn'      => 'আর্কাইভ ইভেন্ট',
            'title_en'      => 'Archived Event',
            'subtitle_bn'   => 'পুরোনো সাবটাইটেল',
            'subtitle_en'   => 'Old subtitle',
            'modal_body_bn' => 'পুরোনো বিবরণ',
            'modal_body_en' => 'Old body',
            'status'        => 'archived',
            'sort_order'    => 2,
        ]);

        // Notices response
        $noticeResponse = $this->withHeaders($this->signedHeaders('GET', '/api/v1/website/notices'))
            ->get('/api/v1/website/notices');

        $noticeResponse->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.memoNo', 'MACS/ADM/2026/01')
            ->assertJsonPath('data.0.title.en', 'Urgent Admission Circular')
            ->assertJsonPath('data.0.catLabel.en', 'Important')
            ->assertJsonPath('data.0.isoDate', '2026-12-10')
            ->assertJsonPath('data.0.date.en', '10 Dec 2026')
            ->assertJsonPath('data.0.isPinned', true)
            ->assertJsonPath('data.0.isUrgent', true)
            ->assertJsonPath('data.0.fileSize', '420 KB')
            ->assertJsonPath('data.0.mediaKey', 'notices/2026-12/abcdef0123456789abcdef0123456789.pdf');

        $rawNoticeJson = (string) $noticeResponse->getContent();
        $this->assertStringNotContainsString('/admin', $rawNoticeJson);
        $this->assertStringNotContainsString('/dashboard', $rawNoticeJson);
        $this->assertStringNotContainsString('http://localhost', $rawNoticeJson);
        $this->assertStringNotContainsString('MACS/ADM/2026/DRAFT', $rawNoticeJson);

        // Events response
        $eventResponse = $this->withHeaders($this->signedHeaders('GET', '/api/v1/website/events'))
            ->get('/api/v1/website/events');

        $eventResponse->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'annual-science-fair-2026')
            ->assertJsonPath('data.0.eventDate', '2026-12-15')
            ->assertJsonPath('data.0.day.en', '15')
            ->assertJsonPath('data.0.monthYear.en', 'Dec 2026')
            ->assertJsonPath('data.0.modalTitle.en', 'Annual Science Fair 2026')
            ->assertJsonPath('data.0.mediaKey', 'events/2026-12/0123456789abcdef0123456789abcdef.png');

        $rawEventJson = (string) $eventResponse->getContent();
        $this->assertStringNotContainsString('/admin', $rawEventJson);
        $this->assertStringNotContainsString('/dashboard', $rawEventJson);
        $this->assertStringNotContainsString('http://localhost', $rawEventJson);
        $this->assertStringNotContainsString('archived-event-2024', $rawEventJson);
    }

    public function test_media_endpoint_streams_allowed_files_and_blocks_traversal_unwhitelisted_buckets_and_svg(): void
    {
        Storage::fake('public');

        $pdfBytes = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
        $pngBytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );

        Storage::disk('public')->put('website/notices/2026-12/test1234567890abcdef1234567890ab.pdf', $pdfBytes);
        Storage::disk('public')->put('website/events/2026-12/test1234567890abcdef1234567890cd.png', (string) $pngBytes);
        Storage::disk('public')->put('website/events/2026-12/malicious.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        Storage::disk('public')->put('student_photos/private-student.png', (string) $pngBytes);

        // Valid notice PDF
        $pdfPath = '/api/v1/website/media/notices/2026-12/test1234567890abcdef1234567890ab.pdf';
        $this->withHeaders($this->signedHeaders('GET', $pdfPath))
            ->get($pdfPath)
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Valid event PNG (legacy path route)
        $pngPath = '/api/v1/website/media/events/2026-12/test1234567890abcdef1234567890cd.png';
        $this->withHeaders($this->signedHeaders('GET', $pngPath))
            ->get($pngPath)
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Valid event PNG (extensionless query route for Nginx/aaPanel compatibility)
        $queryPngPath = '/api/v1/website/media?bucket=events&path=2026-12%2Ftest1234567890abcdef1234567890cd.png';
        $this->withHeaders($this->signedHeaders('GET', $queryPngPath))
            ->get($queryPngPath)
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Unwhitelisted ERP bucket rejected on extensionless query route with 404 JSON
        $queryErpBucketPath = '/api/v1/website/media?bucket=student_photos&path=private-student.png';
        $this->withHeaders($this->signedHeaders('GET', $queryErpBucketPath))
            ->get($queryErpBucketPath)
            ->assertStatus(404)
            ->assertJson(['code' => 'WEBSITE_MEDIA_NOT_FOUND']);

        // Unwhitelisted ERP bucket rejected with 404 JSON
        $erpBucketPath = '/api/v1/website/media/student_photos/private-student.png';
        $this->withHeaders($this->signedHeaders('GET', $erpBucketPath))
            ->get($erpBucketPath)
            ->assertStatus(404)
            ->assertJson(['code' => 'WEBSITE_MEDIA_NOT_FOUND']);

        // Path traversal rejected with 404 JSON
        $traversalPath = '/api/v1/website/media/notices/..%2F..%2Fstudent_photos%2Fprivate-student.png';
        $this->withHeaders($this->signedHeaders('GET', $traversalPath))
            ->get($traversalPath)
            ->assertStatus(404);

        // SVG rejected with 404 JSON
        $svgPath = '/api/v1/website/media/events/2026-12/malicious.svg';
        $this->withHeaders($this->signedHeaders('GET', $svgPath))
            ->get($svgPath)
            ->assertStatus(404)
            ->assertJson(['code' => 'WEBSITE_MEDIA_NOT_FOUND']);
    }

    public function test_website_rbac_seeder_is_additive_non_destructive_and_idempotent(): void
    {
        // Seed base ERP roles & permissions, then delete website.* to simulate an existing live ERP DB before Phase 1A
        (new RbacCatalogSeeder())->run();

        Privilege::where('slug', 'like', 'website.%')->delete();

        $accountRole = Role::where('slug', 'account-manager')->firstOrFail();
        $officeRole = Role::where('slug', 'office-assistant')->firstOrFail();
        $adminRole = Role::where('slug', 'admin')->firstOrFail();
        $principalRole = Role::where('slug', 'principal')->firstOrFail();
        $teacherRole = Role::where('slug', 'teacher')->firstOrFail();

        // Simulate live custom permission edit on Account Manager (revoke expenses.edit)
        $expensesEdit = Privilege::where('slug', 'expenses.edit')->firstOrFail();
        $accountRole->privileges()->detach($expensesEdit->id);

        // Run additive WebsiteRbacSeeder
        (new WebsiteRbacSeeder())->run();

        // 1. Live custom revocation on ERP role MUST remain preserved
        $this->assertFalse(
            $accountRole->privileges()->where('slug', 'expenses.edit')->exists(),
            'WebsiteRbacSeeder must never overwrite existing ERP role customizations.'
        );

        // 2. Default assignments applied via syncWithoutDetaching
        $this->assertTrue($adminRole->privileges()->where('slug', 'website.notices.manage')->exists());
        $this->assertTrue($adminRole->privileges()->where('slug', 'website.cache.revalidate')->exists());
        $this->assertTrue($principalRole->privileges()->where('slug', 'website.events.manage')->exists());
        $this->assertTrue($principalRole->privileges()->where('slug', 'website.cache.revalidate')->exists());
        $this->assertTrue($officeRole->privileges()->where('slug', 'website.notices.manage')->exists());
        $this->assertFalse($officeRole->privileges()->where('slug', 'website.cache.revalidate')->exists());
        $this->assertFalse($accountRole->privileges()->where('slug', 'website.notices.view')->exists());
        $this->assertFalse($teacherRole->privileges()->where('slug', 'website.notices.view')->exists());

        // 3. Re-running seeder preserves subsequent manual revocations of website.* permissions
        $officeNoticesManage = Privilege::where('slug', 'website.notices.manage')->firstOrFail();
        $officeRole->privileges()->detach($officeNoticesManage->id);

        (new WebsiteRbacSeeder())->run();

        $this->assertFalse(
            $officeRole->privileges()->where('slug', 'website.notices.manage')->exists(),
            'Re-running WebsiteRbacSeeder must remain idempotent and preserve manual website.* revocations.'
        );
    }

    public function test_admin_rbac_enforcement_for_notices_events_and_revalidate(): void
    {
        (new RbacCatalogSeeder())->run();

        $teacher = $this->createUserWithRole('teacher', 'teacher.web@macs.test');
        $accountant = $this->createUserWithRole('account-manager', 'accountant.web@macs.test');
        $office = $this->createUserWithRole('office-assistant', 'office.web@macs.test');
        $principal = $this->createUserWithRole('principal', 'principal.web@macs.test');

        // Teacher & Account Manager blocked (403)
        foreach ([$teacher, $accountant] as $blockedUser) {
            $this->actingAs($blockedUser)->get(route('website.notices.index'))->assertStatus(403);
            $this->actingAs($blockedUser)->get(route('website.events.index'))->assertStatus(403);
            $this->actingAs($blockedUser)->post(route('website.revalidate'))->assertStatus(403);
        }

        // Office Assistant allowed on Notices & Events, blocked on manual Revalidate
        $this->actingAs($office)->get(route('website.notices.index'))->assertStatus(200);
        $this->actingAs($office)->get(route('website.events.index'))->assertStatus(200);
        $this->actingAs($office)->post(route('website.revalidate'))->assertStatus(403);

        // Principal allowed on Notices, Events, and Revalidate
        Http::fake([self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200)]);

        $this->actingAs($principal)->get(route('website.notices.index'))
            ->assertStatus(200)
            ->assertSee('Website Management')
            ->assertSee('Notices')
            ->assertSee('News &amp; Events', false);

        $this->actingAs($principal)->post(route('website.revalidate'), ['scope' => 'all'])
            ->assertRedirect();
    }

    public function test_publishing_notices_and_events_stores_hashed_media_logs_activity_and_sends_signed_webhooks(): void
    {
        (new RbacCatalogSeeder())->run();
        Storage::fake('public');

        $admin = $this->createUserWithRole('admin', 'admin.web@macs.test');

        Http::fake([
            self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200),
        ]);

        // 1. Create normal published notice with PDF -> mode 'max'
        $pdf = $this->createFakePdf('exam-schedule.pdf');
        $resNormal = $this->actingAs($admin)->post(route('website.notices.store'), [
            'memo_no'            => 'MACS/EXAM/2026/100',
            'title_bn'           => 'বার্ষিক পরীক্ষার সময়সূচি',
            'title_en'           => 'Annual Exam Schedule',
            'category'           => 'exam',
            'notice_date'        => '2026-12-10',
            'issued_by_bn'       => 'পরীক্ষা নিয়ন্ত্রক',
            'issued_by_en'       => 'Exam Controller',
            'target_audience_bn' => 'সকল শিক্ষার্থী',
            'target_audience_en' => 'All Students',
            'summary_bn'         => 'পরীক্ষা আগামী সপ্তাহে শুরু হবে।',
            'summary_en'         => 'Exams begin next week.',
            'details_bn'         => ['প্রবেশপত্র সংগ্রহ করুন'],
            'details_en'         => ['Collect admit cards'],
            'attachment'         => $pdf,
            'is_pinned'          => false,
            'is_urgent'          => false,
            'status'             => 'published',
        ]);
        $resNormal->assertRedirect(route('website.notices.index'));

        $notice = WebNotice::where('memo_no', 'MACS/EXAM/2026/100')->firstOrFail();
        $this->assertNotNull($notice->attachment_path);
        $this->assertMatchesRegularExpression('#^website/notices/\d{4}-\d{2}/[a-f0-9]{32}\.pdf$#', $notice->attachment_path);
        Storage::disk('public')->assertExists($notice->attachment_path);

        // Verify activity log recorded under Website module
        $this->assertTrue(
            UserActivityLog::where('module', 'Website')
                ->where('event_type', 'website.notice.published')
                ->where('subject_id', $notice->id)
                ->exists()
        );

        // Verify HMAC-signed webhook dispatched with mode 'max'
        Http::assertSent(function (HttpClientRequest $req): bool {
            $ts = $req->header('X-MACS-Webhook-Timestamp')[0] ?? '';
            $sig = $req->header('X-MACS-Webhook-Signature')[0] ?? '';
            $expected = hash_hmac('sha256', $ts . '.' . $req->body(), self::TEST_REVALIDATE_SECRET);
            $payload = json_decode($req->body(), true);

            return $req->url() === self::TEST_REVALIDATE_URL
                && $sig !== ''
                && hash_equals($expected, $sig)
                && ($payload['mode'] ?? null) === 'max'
                && ($payload['tags'] ?? []) === ['notices'];
        });

        // 2. Create URGENT published notice -> mode 'expire' + tags ['notices', 'ticker']
        Http::fake([
            self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200),
        ]);

        $this->actingAs($admin)->post(route('website.notices.store'), [
            'memo_no'            => 'MACS/URG/2026/101',
            'title_bn'           => 'জরুরি ছুটি ঘোষণা',
            'title_en'           => 'Urgent Holiday Declaration',
            'category'           => 'holiday',
            'notice_date'        => '2026-12-10',
            'issued_by_bn'       => 'অধ্যক্ষ',
            'issued_by_en'       => 'Principal',
            'target_audience_bn' => 'সকলের জন্য',
            'target_audience_en' => 'Everyone',
            'summary_bn'         => 'আগামীকাল বিদ্যালয় বন্ধ থাকবে।',
            'summary_en'         => 'School will remain closed tomorrow.',
            'is_urgent'          => true,
            'status'             => 'published',
        ])->assertRedirect(route('website.notices.index'));

        Http::assertSent(function (HttpClientRequest $req): bool {
            $payload = json_decode($req->body(), true);

            return $req->url() === self::TEST_REVALIDATE_URL
                && ($payload['mode'] ?? null) === 'expire'
                && ($payload['tags'] ?? []) === ['notices', 'ticker'];
        });

        // 3. Create published event with PNG banner -> hashed path + signed webhook
        //    AND verify webhook HTTP 500 failure NEVER breaks ERP save!
        Http::fake([
            self::TEST_REVALIDATE_URL => Http::response(['error' => 'upstream down'], 500),
        ]);

        $png = $this->createFakePng('sports-day.png');
        $resEvent = $this->actingAs($admin)->post(route('website.events.store'), [
            'event_date'    => '2026-12-20',
            'tag_bn'        => 'ক্রীড়া',
            'tag_en'        => 'Sports',
            'tag_tone'      => 'amber',
            'date_box_tone' => 'emerald',
            'title_bn'      => 'বার্ষিক ক্রীড়া প্রতিযোগিতা',
            'title_en'      => 'Annual Sports Day',
            'subtitle_bn'   => 'বিদ্যালয় মাঠে অনুষ্ঠিত হবে',
            'subtitle_en'   => 'Held at the school ground',
            'modal_body_bn' => 'বিস্তারিত সূচি।',
            'modal_body_en' => 'Detailed program schedule.',
            'banner'        => $png,
            'sort_order'    => 5,
            'status'        => 'published',
        ]);

        $resEvent->assertRedirect(route('website.events.index'));
        $event = WebEvent::where('slug', 'annual-sports-day')->firstOrFail();
        $this->assertNotNull($event->banner_path);
        $this->assertMatchesRegularExpression('#^website/events/\d{4}-\d{2}/[a-f0-9]{32}\.png$#', $event->banner_path);
        Storage::disk('public')->assertExists($event->banner_path);

        $this->assertTrue(
            UserActivityLog::where('module', 'Website')
                ->where('event_type', 'website.event.published')
                ->where('subject_id', $event->id)
                ->exists()
        );
    }

    public function test_event_multi_image_and_video_gallery_slides_publish_stream_with_range_and_cleanup(): void
    {
        (new RbacCatalogSeeder())->run();
        Storage::fake('public');

        $admin = $this->createUserWithRole('admin', 'admin.gallery@macs.test');

        Http::fake([
            self::TEST_REVALIDATE_URL => Http::response(['revalidated' => true], 200),
        ]);

        $photo1 = $this->createFakePng('slide-1.png');
        $video1 = $this->createFakeMp4('highlight.mp4');
        $poster1 = $this->createFakePng('poster-1.png');

        // 1. Create published event with 3 mixed slides (Photo + Uploaded MP4 w/ Poster + YouTube URL)
        $resCreate = $this->actingAs($admin)->post(route('website.events.store'), [
            'event_date'              => '2026-12-26',
            'event_time'              => '10:30 AM',
            'tag_bn'                  => 'বিজ্ঞান অলিম্পিয়াড',
            'tag_en'                  => 'Science Olympiad',
            'tag_tone'                => 'emerald',
            'date_box_tone'           => 'emerald',
            'title_bn'                => 'বিজ্ঞান অলিম্পিয়াড ২০২৬',
            'title_en'                => 'Science Olympiad 2026',
            'subtitle_bn'             => 'পুরস্কার বিতরণী অনুষ্ঠান',
            'subtitle_en'             => 'Prize distribution ceremony',
            'location_bn'             => 'ম্যাকস অডিটোরিয়াম, জালালপুর',
            'location_en'             => 'MACS Auditorium, Jalalpur',
            'modal_body_bn'           => 'বিস্তারিত বিবরণ বাংলায়।',
            'modal_body_en'           => 'Detailed description in English.',
            'show_in_gallery'         => 1,
            'sort_order'              => 1,
            'status'                  => 'published',
            'gallery_items_submitted' => 1,
            'gallery_items'           => [
                [
                    'media_type'     => 'photo',
                    'file'           => $photo1,
                    'title_bn'       => 'প্রথম স্লাইড ছবি',
                    'title_en'       => 'First Slide Photo',
                    'sort_order'     => 0,
                ],
                [
                    'media_type'     => 'video',
                    'file'           => $video1,
                    'thumbnail'      => $poster1,
                    'duration'       => '02:45',
                    'sort_order'     => 1,
                ],
                [
                    'media_type'     => 'video',
                    'video_url'      => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                    'duration'       => '03:15',
                    'sort_order'     => 2,
                ],
            ],
        ]);

        $resCreate->assertRedirect(route('website.events.index'));

        $event = WebEvent::with('media')->where('slug', 'science-olympiad-2026')->firstOrFail();
        $this->assertTrue($event->show_in_gallery);
        $this->assertSame('10:30 AM', $event->event_time);
        $this->assertCount(3, $event->media);

        $firstPhoto = $event->media[0];
        $secondVideo = $event->media[1];
        $thirdYoutube = $event->media[2];

        $this->assertSame(WebEventMedia::TYPE_PHOTO, $firstPhoto->media_type);
        $this->assertNotNull($firstPhoto->file_path);
        Storage::disk('public')->assertExists($firstPhoto->file_path);

        $this->assertSame(WebEventMedia::TYPE_VIDEO, $secondVideo->media_type);
        $this->assertMatchesRegularExpression('#^website/events/\d{4}-\d{2}/[a-f0-9]{32}\.mp4$#', (string) $secondVideo->file_path);
        $this->assertNotNull($secondVideo->thumbnail_path);
        Storage::disk('public')->assertExists((string) $secondVideo->file_path);
        Storage::disk('public')->assertExists((string) $secondVideo->thumbnail_path);

        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $thirdYoutube->video_url);

        // 2. Verify signed `/api/v1/website/events` emits full bilingual gallerySlides with zero ERP URLs
        $apiResponse = $this->withHeaders($this->signedHeaders('GET', '/api/v1/website/events'))
            ->get('/api/v1/website/events');

        $apiResponse->assertStatus(200)
            ->assertJsonPath('data.0.showInGallery', true)
            ->assertJsonPath('data.0.eventTime.en', '10:30 AM')
            ->assertJsonPath('data.0.location.en', 'MACS Auditorium, Jalalpur')
            ->assertJsonCount(3, 'data.0.gallerySlides')
            ->assertJsonPath('data.0.gallerySlides.0.type', 'photo')
            ->assertJsonPath('data.0.gallerySlides.0.title.en', 'First Slide Photo')
            ->assertJsonPath('data.0.gallerySlides.1.type', 'video')
            ->assertJsonPath('data.0.gallerySlides.1.duration.en', '02:45 min')
            ->assertJsonPath('data.0.gallerySlides.2.type', 'video')
            ->assertJsonPath('data.0.gallerySlides.2.videoUrl', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        $videoMediaKey = (string) $apiResponse->json('data.0.gallerySlides.1.videoMediaKey');
        $this->assertStringStartsWith('events/', $videoMediaKey);

        $rawApiJson = (string) $apiResponse->getContent();
        $this->assertStringNotContainsString('/admin', $rawApiJson);
        $this->assertStringNotContainsString('http://localhost', $rawApiJson);

        // 3. Verify signed media endpoint streams uploaded MP4 with Accept-Ranges & 206 Partial Content
        $mediaApiPath = '/api/v1/website/media/' . $videoMediaKey;
        $rangeHeaders = array_merge(
            $this->signedHeaders('GET', $mediaApiPath),
            ['Range' => 'bytes=0-15']
        );
        $this->withHeaders($rangeHeaders)
            ->get($mediaApiPath)
            ->assertStatus(206)
            ->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Accept-Ranges', 'bytes');

        // 4. Delete event -> unreferenced gallery media files cleaned up from storage
        $videoStoredPath = (string) $secondVideo->file_path;
        $this->actingAs($admin)
            ->delete(route('website.events.destroy', $event))
            ->assertRedirect(route('website.events.index'));

        $this->assertDatabaseMissing('web_event_media', ['id' => $secondVideo->id]);
        Storage::disk('public')->assertMissing($videoStoredPath);
    }
}
