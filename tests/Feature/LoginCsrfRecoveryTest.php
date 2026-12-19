<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControlService;
use Database\Seeders\RbacCatalogSeeder;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LoginCsrfRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected User $officeAssistant;

    protected function setUp(): void
    {
        parent::setUp();

        (new RbacCatalogSeeder())->run();

        $officeRole = Role::where('slug', 'office-assistant')->firstOrFail();

        $this->officeAssistant = User::create([
            'name'     => 'Front Desk Officer',
            'email'    => 'office.csrf@macsschool.edu.bd',
            'password' => Hash::make('Password123!'),
        ]);
        $this->officeAssistant->assignRole($officeRole);
        $this->officeAssistant = $this->officeAssistant->fresh('roles');

        app(AccessControlService::class)->forgetAllCache();
    }

    /**
     * Force Laravel's genuine ValidateCsrfToken middleware to run during this test
     * so real TokenMismatchException -> Handler::prepareException() -> HttpException(419)
     * -> bootstrap/app.php recovery is exercised end-to-end without modifying production code.
     */
    protected function enforceRealCsrfValidation(): void
    {
        $this->app->bind(ValidateCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends ValidateCsrfToken
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
    }

    protected function assertNoStoreHeaders($response): void
    {
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control', ''));
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertStringContainsString('must-revalidate', $cacheControl);
        $this->assertSame('no-cache', strtolower((string) $response->headers->get('Pragma', '')));
    }

    public function test_login_page_emits_no_store_headers_and_mobile_recovery_markup(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $this->assertNoStoreHeaders($response);
        $response->assertSee('<meta name="csrf-token"', false);
        $response->assertSee('id="loginForm"', false);
        $response->assertSee('id="loginSubmitBtn"', false);
        $response->assertSee('pageshow', false);
        $response->assertSee('visibilitychange', false);
    }

    public function test_csrf_token_endpoint_returns_valid_token_with_no_store_headers(): void
    {
        $response = $this->getJson(route('csrf.token'));

        $response->assertOk();
        $this->assertNoStoreHeaders($response);
        $response->assertJsonStructure(['token']);
        $this->assertNotEmpty($response->json('token'));
        $this->assertSame(session()->token(), $response->json('token'));
    }

    public function test_stale_csrf_on_guest_login_redirects_gracefully_without_flashing_password(): void
    {
        $this->enforceRealCsrfValidation();

        // Start a genuine session first
        $this->get('/login')->assertOk();
        $originalToken = session()->token();

        $response = $this->post('/login', [
            '_token'   => 'stale-mobile-bfcache-token',
            'email'    => $this->officeAssistant->email,
            'password' => 'SecretPasswordNeverFlash!',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertNoStoreHeaders($response);
        $response->assertSessionHas('error', 'Your session expired. Please sign in again.');

        $oldInput = session('_old_input', []);
        $this->assertSame($this->officeAssistant->email, $oldInput['email'] ?? null);
        $this->assertArrayNotHasKey('password', $oldInput);
        $this->assertArrayNotHasKey('_token', $oldInput);
        $this->assertNotSame($originalToken, session()->token());
        $this->assertGuest();
    }

    public function test_stale_csrf_on_login_when_already_authenticated_redirects_to_dashboard(): void
    {
        $this->enforceRealCsrfValidation();

        $response = $this->actingAs($this->officeAssistant)->post('/login', [
            '_token'   => 'stale-double-tap-token',
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ]);

        $response->assertRedirect(route('dashboard.dashboard'));
        $this->assertNoStoreHeaders($response);
        $this->assertAuthenticatedAs($this->officeAssistant);
    }

    public function test_stale_csrf_on_logout_redirects_gracefully_to_login_with_status(): void
    {
        $this->enforceRealCsrfValidation();

        $response = $this->actingAs($this->officeAssistant)->post('/logout', [
            '_token' => 'stale-logout-tab-token',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertNoStoreHeaders($response);
        $response->assertSessionHas('status', 'Your session had already expired. Please sign in again.');
    }

    public function test_stale_csrf_on_json_request_returns_clean_419_json(): void
    {
        $this->enforceRealCsrfValidation();

        $this->get('/login')->assertOk();

        $response = $this->postJson('/login', [
            '_token'   => 'stale-json-token',
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ]);

        $response->assertStatus(419);
        $this->assertNoStoreHeaders($response);
        $response->assertJson([
            'status'  => 'error',
            'success' => false,
            'code'    => 'csrf_token_mismatch',
            'message' => 'Your session expired. Please refresh the page and try again.',
        ]);
    }

    public function test_stale_csrf_on_authenticated_web_post_handles_missing_cross_origin_and_same_origin_referers(): void
    {
        $this->enforceRealCsrfValidation();

        Route::middleware(['web', 'auth'])->post('/_test/csrf-protected-form', function () {
            return response('ok');
        });

        // 1. No Referer -> renders branded MACS 419 error page
        $noRefererResponse = $this->actingAs($this->officeAssistant)->post('/_test/csrf-protected-form', [
            '_token' => 'stale-auth-token',
            'note'   => 'Draft text',
        ]);

        $noRefererResponse->assertStatus(419);
        $this->assertNoStoreHeaders($noRefererResponse);
        $noRefererResponse->assertSee('Page Expired', false);
        $noRefererResponse->assertSee('Refresh Page', false);
        $noRefererResponse->assertSee('Back to Dashboard', false);

        // 2. Cross-origin Referer -> never open-redirects; renders branded 419 page
        $crossOriginResponse = $this->actingAs($this->officeAssistant)
            ->withHeader('Referer', 'https://evil.example/phish')
            ->post('/_test/csrf-protected-form', [
                '_token' => 'stale-auth-token',
            ]);

        $crossOriginResponse->assertStatus(419);
        $this->assertNoStoreHeaders($crossOriginResponse);
        $crossOriginResponse->assertSee('Page Expired', false);

        // 3. Valid same-origin Referer -> 302 redirect back with error flash and password stripped
        $sameOriginUrl = url('/dashboard');
        $sameOriginResponse = $this->actingAs($this->officeAssistant)
            ->withHeader('Referer', $sameOriginUrl)
            ->post('/_test/csrf-protected-form', [
                '_token'           => 'stale-auth-token',
                'note'             => 'Preserve safe form input',
                'password'         => 'NeverFlashPassword!',
                'current_password' => 'NeverFlashCurrent!',
            ]);

        $sameOriginResponse->assertRedirect($sameOriginUrl);
        $this->assertNoStoreHeaders($sameOriginResponse);
        $sameOriginResponse->assertSessionHas('error', 'Your session expired before your changes could be saved. Please try again.');

        $oldInput = session('_old_input', []);
        $this->assertSame('Preserve safe form input', $oldInput['note'] ?? null);
        $this->assertArrayNotHasKey('password', $oldInput);
        $this->assertArrayNotHasKey('current_password', $oldInput);
        $this->assertArrayNotHasKey('_token', $oldInput);
    }

    public function test_valid_login_with_fresh_csrf_token_authenticates_normally(): void
    {
        $this->enforceRealCsrfValidation();

        $tokenResponse = $this->getJson(route('csrf.token'));
        $tokenResponse->assertOk();
        $freshToken = (string) $tokenResponse->json('token');

        $loginResponse = $this->post('/login', [
            '_token'   => $freshToken,
            'email'    => $this->officeAssistant->email,
            'password' => 'Password123!',
        ]);

        $loginResponse->assertRedirect();
        $this->assertAuthenticatedAs($this->officeAssistant);
        $this->get('/dashboard')->assertOk();
    }
}
