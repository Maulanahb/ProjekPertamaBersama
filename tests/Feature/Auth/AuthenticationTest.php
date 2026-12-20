<?php

namespace Tests\Feature\Auth;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/Login')
            ->where('canResetPassword', true)
        );
        $response->assertDontSee('Ingat sesi saya');

        $loginSource = (string) file_get_contents(resource_path('js/Pages/Auth/Login.tsx'));
        $this->assertStringNotContainsString('Ingat sesi saya', $loginSource);
    }

    public function test_session_is_configured_to_expire_on_close(): void
    {
        $this->assertTrue((bool) config('session.expire_on_close'));
    }

    public function test_login_does_not_issue_persistent_remember_cookie(): void
    {
        $user = User::factory()->admin()->create([
            'remember_token' => null,
        ]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => '1',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('admin.dashboard', absolute: false));
        $this->assertNull($user->fresh()->remember_token);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertStringNotContainsString('remember_web', $cookie->getName());
        }
    }

    public function test_admin_can_authenticate_and_redirect_to_admin_dashboard(): void
    {
        $user = User::factory()->admin()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('admin.dashboard', absolute: false));
    }

    public function test_gudang_can_authenticate_and_redirect_to_gudang_dashboard(): void
    {
        $user = User::factory()->gudang()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('gudang.dashboard', absolute: false));
    }

    public function test_customer_can_authenticate_and_redirect_to_portal_dashboard(): void
    {
        $rs = Customer::factory()->create();
        $user = User::factory()->customer($rs->id)->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('portal.dashboard', absolute: false));
    }

    public function test_inactive_user_cannot_authenticate(): void
    {
        $user = User::factory()->inactive()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect(route('welcome'));
        $response->assertSessionHas('inertia.clear_history', true);
    }

    public function test_user_cannot_access_other_role_dashboard(): void
    {
        $gudang = User::factory()->gudang()->create();

        $response = $this->actingAs($gudang)->get(route('admin.dashboard'));

        $response->assertStatus(403);
    }

    public function test_login_validation_errors_are_in_indonesian(): void
    {
        $response = $this->from(route('login'))->post('/login', [
            'email' => '',
            'password' => '',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors([
            'email' => 'Alamat email wajib diisi.',
            'password' => 'Kata sandi wajib diisi.',
        ]);

        $invalidEmailResponse = $this->from(route('login'))->post('/login', [
            'email' => 'bukan-email',
            'password' => 'secret123',
        ]);

        $invalidEmailResponse->assertSessionHasErrors([
            'email' => 'Format alamat email tidak valid. Contoh: nama@email.com.',
        ]);
    }

    public function test_login_throttle_cannot_be_bypassed_with_email_case_variations(): void
    {
        User::factory()->create([
            'email' => 'blk.t1@example.com',
        ]);

        $variants = [
            'blk.t1@example.com',
            'BLK.T1@EXAMPLE.COM',
            'Blk.T1@example.com',
            'bLk.t1@Example.com',
            'blk.t1@EXAMPLE.com',
        ];

        foreach ($variants as $index => $variant) {
            $response = $this->post('/login', [
                'email' => $variant,
                'password' => 'wrong-password',
            ]);

            $response->assertStatus(302);
            $this->assertSame((string) (4 - $index), $response->headers->get('X-RateLimit-Remaining'));
        }

        $blockedResponse = $this->post('/login', [
            'email' => 'BLK.t1@example.com',
            'password' => 'wrong-password',
        ]);

        $blockedResponse->assertStatus(429);
    }

    public function test_inertia_history_encryption_respects_secure_context_and_gudang_nav_badges_are_inline(): void
    {
        $gudang = User::factory()->gudang()->create();

        $plainVirtualHost = $this->actingAs($gudang)
            ->get('http://foodflow.test/gudang/dashboard')
            ->assertOk();
        $this->assertFalse((bool) ($plainVirtualHost->viewData('page')['encryptHistory'] ?? false));
        $this->assertArrayNotHasKey('nav-badges', $plainVirtualHost->viewData('page')['deferredProps'] ?? []);

        $loopback = $this->actingAs($gudang)
            ->get('http://127.0.0.1/gudang/dashboard')
            ->assertOk();
        $this->assertTrue((bool) ($loopback->viewData('page')['encryptHistory'] ?? false));

        $httpsHost = $this->actingAs($gudang)
            ->get('https://foodflow.test/gudang/dashboard')
            ->assertOk();
        $this->assertTrue((bool) ($httpsHost->viewData('page')['encryptHistory'] ?? false));
    }
}
