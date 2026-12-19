<?php

namespace Tests\Feature\Auth;

use App\Enums\AccountRequestStatus;
use App\Models\AccountRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class SocialiteAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_redirect_to_google_fails_gracefully_when_keys_are_missing(): void
    {
        config(['services.google.client_id' => null]);
        config(['services.google.client_secret' => null]);

        $response = $this->get(route('auth.google'));

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_redirect_to_google_redirects_to_google_url_when_keys_are_configured(): void
    {
        config(['services.google.client_id' => 'test-client-id']);
        config(['services.google.client_secret' => 'test-client-secret']);
        config(['services.google.redirect' => 'https://foodflow-app.duckdns.org/auth/google/callback']);

        $provider = Mockery::mock('Laravel\Socialite\Two\GoogleProvider');
        $provider->shouldReceive('redirect')->once()->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google'));

        $response->assertRedirect('https://accounts.google.com/o/oauth2/auth');
    }

    public function test_google_callback_requires_explicit_email_verification(): void
    {
        $user = User::factory()->create();
        Socialite::fake('google', SocialiteUser::fake(['email' => $user->email]));

        $this->get(route('auth.google.callback'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_google_callback_rejects_a_missing_google_id(): void
    {
        $user = User::factory()->create();
        Socialite::fake('google', SocialiteUser::fake([
            'id' => null,
            'email' => $user->email,
            'email_verified' => true,
        ]));

        $this->get(route('auth.google.callback'))->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_id);
    }

    public function test_google_callback_prefers_linked_identity_over_another_users_email(): void
    {
        $other = User::factory()->create();
        $linked = User::factory()->gudang()->create(['google_id' => 'linked-id']);
        Socialite::fake('google', SocialiteUser::fake([
            'id' => $linked->google_id,
            'email' => $other->email,
            'email_verified' => true,
        ]));

        $this->get(route('auth.google.callback'))->assertRedirect(route('gudang.dashboard'));
        $this->assertAuthenticatedAs($linked);
        $this->assertNull($other->fresh()->google_id);
    }

    public function test_google_callback_authenticates_existing_active_user(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@foodflow.test',
            'status' => 'aktif',
            'role' => 'admin',
            'remember_token' => null,
        ]);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->user = ['email_verified' => true];
        $googleUser->shouldReceive('getId')->andReturn('google-id-12345');
        $googleUser->shouldReceive('getEmail')->andReturn('admin@foodflow.test');
        $googleUser->shouldReceive('getAvatar')->andReturn('https://lh3.googleusercontent.com/avatar.jpg');

        $provider = Mockery::mock('Laravel\Socialite\Two\GoogleProvider');
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->remember_token);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'google_id' => 'google-id-12345',
        ]);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertStringNotContainsString('remember_web', $cookie->getName());
        }
    }

    public function test_google_callback_rejects_unregistered_google_account(): void
    {
        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->user = ['email_verified' => true];
        $googleUser->shouldReceive('getId')->andReturn('unknown-google-id');
        $googleUser->shouldReceive('getEmail')->andReturn('stranger@gmail.com');
        $googleUser->shouldReceive('getName')->andReturn('Stranger User');

        $provider = Mockery::mock('Laravel\Socialite\Two\GoogleProvider');
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect();
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(route('login').'?google_notice=', $location);
        $response->assertSessionHasErrors('email');
        $response->assertSessionHas('google_unauthorized');
        $this->assertSame('Stranger User', session('google_unauthorized.name'));
        $this->assertGuest();

        $loginPage = $this->followRedirects($response);
        $loginPage->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/Login')
            ->where('googleAlert.email', 'stranger@gmail.com')
            ->where('googleAlert.has_pending_request', false)
        );

        $loginSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Auth/Login.tsx')));
        $this->assertStringContainsString('Akses Google Ditolak', (string) $loginSource);
        $this->assertStringContainsString('Akun Google Belum Dibuat', (string) $loginSource);
        $this->assertStringContainsString('Ajukan Akun Staf untuk email ini', (string) $loginSource);
        $this->assertStringContainsString('Ya, Ajukan Akun Sekarang', (string) $loginSource);
    }

    public function test_google_unregistered_notice_still_displays_even_if_session_cookie_is_lost(): void
    {
        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->user = ['email_verified' => true];
        $googleUser->shouldReceive('getId')->andReturn('lost-session-google-id');
        $googleUser->shouldReceive('getEmail')->andReturn('tanpasesi@gmail.com');
        $googleUser->shouldReceive('getName')->andReturn('Tanpa Sesi');

        $provider = Mockery::mock('Laravel\Socialite\Two\GoogleProvider');
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));
        $redirectLocation = (string) $response->headers->get('Location');

        // Simulasikan browser yang membuang flash session pada cross-site redirect
        $this->flushSession();

        $loginPage = $this->get($redirectLocation);
        $loginPage->assertOk();
        $loginPage->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/Login')
            ->where('googleAlert.email', 'tanpasesi@gmail.com')
            ->where('googleAlert.has_pending_request', false)
        );
    }

    public function test_google_callback_returns_uniform_unregistered_notice_even_when_account_request_exists(): void
    {
        AccountRequest::factory()->create([
            'email' => 'menunggu@gmail.com',
            'status' => AccountRequestStatus::Diajukan,
        ]);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->user = ['email_verified' => true];
        $googleUser->shouldReceive('getId')->andReturn('pending-google-id');
        $googleUser->shouldReceive('getEmail')->andReturn('menunggu@gmail.com');
        $googleUser->shouldReceive('getName')->andReturn('Staf Menunggu');

        $provider = Mockery::mock('Laravel\Socialite\Two\GoogleProvider');
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect();
        $this->assertStringStartsWith(route('login').'?google_notice=', (string) $response->headers->get('Location'));
        $this->assertFalse((bool) session('google_unauthorized.has_pending_request'));

        $loginPage = $this->followRedirects($response);
        $loginPage->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/Login')
            ->where('googleAlert.email', 'menunggu@gmail.com')
            ->where('googleAlert.has_pending_request', false)
        );
    }

    public function test_google_callback_rejects_inactive_user(): void
    {
        User::factory()->create([
            'email' => 'inactive@foodflow.test',
            'status' => 'tidak_aktif',
            'role' => 'gudang',
        ]);

        $googleUser = Mockery::mock(SocialiteUser::class);
        $googleUser->user = ['email_verified' => true];
        $googleUser->shouldReceive('getId')->andReturn('inactive-google-id');
        $googleUser->shouldReceive('getEmail')->andReturn('inactive@foodflow.test');

        $provider = Mockery::mock('Laravel\Socialite\Two\GoogleProvider');
        $provider->shouldReceive('user')->once()->andReturn($googleUser);

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect();
        $this->assertStringStartsWith(route('login').'?google_notice=', (string) $response->headers->get('Location'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_google_callback_handles_user_cancellation(): void
    {
        $response = $this->get(route('auth.google.callback', ['error' => 'access_denied']));

        $response->assertRedirect();
        $this->assertStringStartsWith(route('login').'?google_notice=', (string) $response->headers->get('Location'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->flushSession();
        $loginPage = $this->get((string) $response->headers->get('Location'));
        $loginPage->assertOk();
        $loginPage->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/Login')
            ->where('googleError', fn ($msg): bool => is_string($msg) && str_contains($msg, 'dibatalkan oleh pengguna'))
        );
    }

    public function test_session_same_site_is_never_strict_to_preserve_google_oauth_callbacks(): void
    {
        $this->assertNotSame('strict', strtolower((string) config('session.same_site')));
    }

    public function test_google_callback_rejects_state_mismatch_without_stateless_fallback(): void
    {
        User::factory()->create([
            'email' => 'admin.state@ptmas.test',
            'status' => 'aktif',
            'role' => 'admin',
        ]);

        $provider = Mockery::mock('Laravel\Socialite\Two\GoogleProvider');
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        $provider->shouldNotReceive('stateless');

        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect();
        $this->assertStringStartsWith(route('login').'?google_notice=', (string) $response->headers->get('Location'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
