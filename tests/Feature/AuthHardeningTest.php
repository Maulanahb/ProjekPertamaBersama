<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AccountRequest;
use App\Models\PasswordResetRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
            'password' => Hash::make('AdminStrong123'),
        ]);
    }

    public function test_admin_create_user_rejects_weak_password_and_password_containing_email(): void
    {
        $admin = $this->createAdmin();

        // Terlalu pendek (< 10)
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi.santoso@example.com',
            'password' => 'Budi1234',
            'password_confirmation' => 'Budi1234',
            'role' => UserRole::Gudang->value,
        ])->assertSessionHasErrors('password');

        // Tidak punya huruf besar
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi.santoso@example.com',
            'password' => 'rahasia12345',
            'password_confirmation' => 'rahasia12345',
            'role' => UserRole::Gudang->value,
        ])->assertSessionHasErrors('password');

        // Mengandung bagian lokal email
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budisantoso@example.com',
            'password' => 'Budisantoso99',
            'password_confirmation' => 'Budisantoso99',
            'role' => UserRole::Gudang->value,
        ])->assertSessionHasErrors('password');

        // Password kuat diterima
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budisantoso@example.com',
            'password' => 'KateringAman2026',
            'password_confirmation' => 'KateringAman2026',
            'role' => UserRole::Gudang->value,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'email' => 'budisantoso@example.com',
        ]);
    }

    public function test_login_still_allows_existing_account_without_leaking_password_policy(): void
    {
        $user = User::factory()->create([
            'email' => 'legacy.staff@example.com',
            'password' => Hash::make('short1'),
            'role' => UserRole::Produksi,
            'status' => UserStatus::Aktif,
        ]);

        $response = $this->post(route('login'), [
            'email' => 'legacy.staff@example.com',
            'password' => 'short1',
        ]);

        $response->assertRedirect(route($user->getDashboardRoute()));
        $this->assertAuthenticatedAs($user);
    }

    public function test_public_account_request_blocks_admin_role_and_validates_name_phone_and_honeypot(): void
    {
        // Form publik tidak menampilkan opsi role admin
        $this->get(route('account-request.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Auth/AccountRequest')
                ->where('roles', fn ($roles): bool => ! in_array(UserRole::Admin->value, collect($roles)->pluck('value')->all(), true))
            );

        $accountRequestSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Auth/AccountRequest.tsx')));
        $this->assertStringContainsString('Kembali ke Halaman Masuk', (string) $accountRequestSource);
        $this->assertStringContainsString('placeholder="nama@email.com"', (string) $accountRequestSource);

        // Submit role admin ditolak
        $this->post(route('account-request.store'), [
            'name' => 'Andi Pratama',
            'email' => 'andi@example.com',
            'requested_role' => UserRole::Admin->value,
            'phone' => '081234567890',
        ])->assertSessionHasErrors('requested_role');

        // Nama 1 huruf ditolak
        $this->post(route('account-request.store'), [
            'name' => 'A',
            'email' => 'andi@example.com',
            'requested_role' => UserRole::Gudang->value,
            'phone' => '081234567890',
        ])->assertSessionHasErrors('name');

        // Telepon berisi huruf ditolak
        $this->post(route('account-request.store'), [
            'name' => 'Andi Pratama',
            'email' => 'andi@example.com',
            'requested_role' => UserRole::Gudang->value,
            'phone' => '0812abc67890',
        ])->assertSessionHasErrors('phone');

        // Honeypot terisi ditolak
        $this->post(route('account-request.store'), [
            'name' => 'Andi Pratama',
            'email' => 'andi@example.com',
            'requested_role' => UserRole::Gudang->value,
            'phone' => '081234567890',
            'website' => 'https://spam-bot.example',
        ])->assertSessionHasErrors('website');

        $this->assertSame(0, AccountRequest::count());
    }

    public function test_forgot_password_honeypot_silently_ignores_bot_without_creating_request(): void
    {
        User::factory()->create([
            'email' => 'staf.dapur@example.com',
            'role' => UserRole::Produksi,
            'status' => UserStatus::Aktif,
        ]);

        $response = $this->post(route('password.email'), [
            'email' => 'staf.dapur@example.com',
            'website' => 'http://bot.invalid',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');
        $this->assertSame(0, PasswordResetRequest::count());
    }

    public function test_google_sso_rejects_invalid_state_without_stateless_fallback(): void
    {
        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->once()->andThrow(new InvalidStateException);
        $provider->shouldNotReceive('stateless');

        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $response = $this->get(route('auth.google.callback'));

        $response->assertRedirect();
        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }

    public function test_google_sso_rejects_unverified_email_and_conflicting_google_id(): void
    {
        $unverifiedGoogleUser = new SocialiteUser;
        $unverifiedGoogleUser->id = 'google-unverified-1';
        $unverifiedGoogleUser->email = 'unverified@example.com';
        $unverifiedGoogleUser->name = 'Unverified User';
        $unverifiedGoogleUser->user = ['email_verified' => false];

        $provider1 = Mockery::mock(SocialiteProvider::class);
        $provider1->shouldReceive('user')->once()->andReturn($unverifiedGoogleUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider1);

        $this->get(route('auth.google.callback'))
            ->assertRedirect()
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Akun sudah punya google_id berbeda tidak boleh ditimpa
        User::factory()->create([
            'email' => 'bound@example.com',
            'google_id' => 'google-original-id',
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
        ]);

        $conflictingGoogleUser = new SocialiteUser;
        $conflictingGoogleUser->id = 'google-attacker-id';
        $conflictingGoogleUser->email = 'bound@example.com';
        $conflictingGoogleUser->name = 'Bound User';
        $conflictingGoogleUser->user = ['email_verified' => true];

        $provider2 = Mockery::mock(SocialiteProvider::class);
        $provider2->shouldReceive('user')->once()->andReturn($conflictingGoogleUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider2);

        $this->get(route('auth.google.callback'))
            ->assertRedirect()
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('users', [
            'email' => 'bound@example.com',
            'google_id' => 'google-original-id',
        ]);
    }

    public function test_login_page_has_clean_ux_copy_autocomplete_and_no_duplicate_error(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Auth/Login')
                ->where('canResetPassword', true)
            )
            ->assertDontSee('admin@foodflow.test');

        $loginSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Auth/Login.tsx')));
        $this->assertStringContainsString('Lupa Kata Sandi?', (string) $loginSource);
        $this->assertStringContainsString('autoComplete="email"', (string) $loginSource);
        $this->assertStringContainsString('autoComplete="current-password"', (string) $loginSource);
        $this->assertStringContainsString('placeholder="nama@email.com"', (string) $loginSource);
        $this->assertStringNotContainsString('admin@foodflow.test', (string) $loginSource);
        $this->assertStringContainsString('showEmailFieldError', (string) $loginSource);

        $response = $this->followingRedirects()->post(route('login'), [
            'email' => 'nobody@example.com',
            'password' => 'WrongPassword123',
        ]);

        $response->assertInertia(fn (Assert $page): Assert => $page
            ->component('Auth/Login')
            ->where('errors.email', fn ($msg): bool => is_string($msg) && str_contains($msg, 'Email atau kata sandi tidak sesuai'))
        );
    }

    public function test_auth_and_profile_views_have_consistent_indonesian_copy_and_password_policy_hints(): void
    {
        $admin = $this->createAdmin();

        // /login punya catatan tombol Google khusus akun terdaftar
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Auth/Login'));

        $loginSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Auth/Login.tsx')));
        $this->assertStringContainsString('Khusus akun Google staf yang sudah didaftarkan oleh Admin FoodFlow.', (string) $loginSource);

        // /account-request tidak punya tautan footer dobel dan menjelaskan kebijakan Manajemen/Admin
        $this->get(route('account-request.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Auth/AccountRequest'));

        $accountRequestSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Auth/AccountRequest.tsx')));
        $this->assertStringContainsString('hideAccountRequestFooter', (string) $accountRequestSource);
        $this->assertStringContainsString('Pemilik / Manajemen', (string) $accountRequestSource);

        // /profile menampilkan panduan aturan kata sandi 10 karakter
        $this->actingAs($admin)->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Profile/Edit'));

        $passwordPartialSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Profile/Partials/UpdatePasswordForm.tsx')));
        $this->assertStringContainsString('Minimal 10 karakter, mengandung huruf besar, huruf kecil, dan angka', (string) $passwordPartialSource);

        // Error current_password kosong berbahasa Indonesia (bukan "current password wajib diisi")
        $this->actingAs($admin)->put(route('password.update'), [
            'current_password' => '',
            'password' => 'KateringAman2026',
            'password_confirmation' => 'KateringAman2026',
        ])->assertSessionHasErrors([
            'current_password' => 'kata sandi saat ini wajib diisi.',
        ], null, 'updatePassword');

        // Form buat akun Admin punya novalidate dan panduan 10 karakter (bukan 8 karakter)
        $this->actingAs($admin)->get(route('admin.users.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Users/Create')
                ->where('roles', fn ($roles): bool => ! in_array('Staff Gudang / Inventory', collect($roles)->all(), true))
            );

        $userFormSource = (string) file_get_contents(resource_path('js/Pages/Admin/Users/UserForm.tsx'));
        $this->assertStringContainsString('noValidate={!user}', $userFormSource);
        $this->assertStringContainsString('Minimal 10 karakter', $userFormSource);
        $this->assertStringNotContainsString('Minimal 8 karakter', $userFormSource);
        $this->assertStringNotContainsString('Staff Gudang / Inventory', $userFormSource);
    }
}
