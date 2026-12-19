<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_access_two_factor_settings(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => UserStatus::Aktif]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => UserStatus::Aktif]);
        $customer = User::factory()->create(['role' => UserRole::Customer, 'status' => UserStatus::Aktif]);

        $this->actingAs($admin)->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Profile/Edit')
                ->where('twoFactor.canUse', true)
            );

        $this->actingAs($gudang)->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Profile/Edit')
                ->where('twoFactor.canUse', false)
                ->where('twoFactor.formattedSecret', null)
            );

        $twoFactorSource = (string) file_get_contents(resource_path('js/Pages/Profile/Partials/TwoFactorForm.tsx'));
        $this->assertStringContainsString('Autentikasi Dua Faktor (2FA)', $twoFactorSource);

        $this->actingAs($gudang)->post(route('profile.two-factor.enable'))->assertForbidden();
        $this->actingAs($customer)->post(route('profile.two-factor.enable'))->assertForbidden();
    }

    public function test_admin_can_enable_confirm_and_login_with_totp_code(): void
    {
        $totp = app(TotpService::class);
        $admin = User::factory()->create([
            'email' => 'admin.2fa@example.com',
            'password' => Hash::make('AdminStrong2026'),
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);

        // 1. Mulai aktivasi 2FA
        $this->actingAs($admin)
            ->post(route('profile.two-factor.enable'))
            ->assertRedirect(route('profile.edit'));

        $admin->refresh();
        $this->assertTrue($admin->hasPendingTwoFactorSetup());
        $this->assertFalse($admin->hasTwoFactorEnabled());
        $this->assertArrayNotHasKey('two_factor_secret', $admin->toArray());

        // 2. Kode salah ditolak saat konfirmasi
        $this->actingAs($admin)
            ->post(route('profile.two-factor.confirm'), ['code' => '000000'])
            ->assertSessionHasErrors('code', null, 'twoFactorConfirm');

        // 3. Konfirmasi dengan kode TOTP valid
        $admin->createToken('pre-2fa');
        $validCode = $totp->getCode((string) $admin->two_factor_secret);
        $confirmResponse = $this->actingAs($admin)
            ->post(route('profile.two-factor.confirm'), ['code' => $validCode]);

        $confirmResponse->assertRedirect(route('profile.edit'));
        $confirmResponse->assertSessionHas('two_factor_recovery_codes');

        $admin->refresh();
        $this->assertTrue($admin->hasTwoFactorEnabled());
        $this->assertCount(0, $admin->tokens);
        $this->assertNull($admin->remember_token);
        $this->assertCount(8, $admin->two_factor_recovery_codes);

        // 4. Logout lalu login ulang -> harus tertahan di tantangan 2FA
        $this->post(route('logout'));
        $this->assertGuest();

        $loginResponse = $this->post(route('login'), [
            'email' => 'admin.2fa@example.com',
            'password' => 'AdminStrong2026',
        ]);

        $loginResponse->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Auth/TwoFactorChallenge')
                ->has('maskedEmail')
            );

        $challengeSource = (string) file_get_contents(resource_path('js/Pages/Auth/TwoFactorChallenge.tsx'));
        $this->assertStringContainsString('Masukkan Kode Autentikasi', $challengeSource);

        // 5. Kode TOTP salah ditolak
        $this->post(route('two-factor.verify'), ['code' => '999999'])
            ->assertSessionHasErrors('code');
        $this->assertGuest();

        // 6. Kode TOTP valid menyelesaikan login
        $freshCode = $totp->getCode((string) $admin->two_factor_secret);
        $this->post(route('two-factor.verify'), ['code' => $freshCode])
            ->assertRedirect(route('admin.dashboard', absolute: false));

        $this->assertAuthenticatedAs($admin);

        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'AdminStrong2026'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.verify'), ['code' => implode(' ', str_split($freshCode, 3))])
            ->assertSessionHasErrors(['code' => 'Kode autentikasi sudah digunakan. Tunggu kode berikutnya.']);
        $this->assertGuest();
    }

    public function test_admin_with_two_factor_enabled_requires_challenge_on_google_sso_and_can_use_recovery_code_once(): void
    {
        $totp = app(TotpService::class);
        $recoveryCodes = $totp->generateRecoveryCodes(4);

        $admin = User::factory()->create([
            'email' => 'owner.2fa@example.com',
            'google_id' => 'google-owner-2fa',
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);

        $admin->forceFill([
            'two_factor_secret' => $totp->generateSecret(),
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $googleUser = new SocialiteUser;
        $googleUser->id = 'google-owner-2fa';
        $googleUser->email = 'owner.2fa@example.com';
        $googleUser->name = 'Owner 2FA';
        $googleUser->user = ['email_verified' => true];

        $provider = Mockery::mock(SocialiteProvider::class);
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $usedCode = $recoveryCodes[0];
        $this->post(route('two-factor.verify'), ['recovery_code' => $usedCode])
            ->assertRedirect(route('admin.dashboard', absolute: false));

        $this->assertAuthenticatedAs($admin);

        $admin->refresh();
        $this->assertCount(3, $admin->two_factor_recovery_codes);
        $this->assertNotContains($usedCode, $admin->two_factor_recovery_codes);
        $this->post(route('logout'));
        $this->withSession(['two_factor.login.id' => $admin->id, 'two_factor.login.expires_at' => now()->addMinute()->timestamp])
            ->post(route('two-factor.verify'), ['recovery_code' => $usedCode])
            ->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_admin_can_regenerate_recovery_codes_and_disable_two_factor_with_password(): void
    {
        $totp = app(TotpService::class);
        $oldCodes = $totp->generateRecoveryCodes(8);

        $admin = User::factory()->create([
            'password' => Hash::make('AdminStrong2026'),
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);

        $admin->forceFill([
            'two_factor_secret' => $totp->generateSecret(),
            'two_factor_recovery_codes' => $oldCodes,
            'two_factor_confirmed_at' => now(),
        ])->save();

        // Regenerasi dengan password salah ditolak
        $this->actingAs($admin)
            ->post(route('profile.two-factor.recovery-codes'), ['current_password' => 'WrongPass123'])
            ->assertSessionHasErrors('current_password', null, 'twoFactorRecovery');

        // Regenerasi dengan password benar mengganti semua kode
        $this->actingAs($admin)
            ->post(route('profile.two-factor.recovery-codes'), ['current_password' => 'AdminStrong2026'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('two_factor_recovery_codes');

        $admin->refresh();
        $this->assertNotSame($oldCodes, $admin->two_factor_recovery_codes);

        // Nonaktifkan dengan password salah ditolak
        $this->actingAs($admin)
            ->delete(route('profile.two-factor.destroy'), ['current_password' => 'WrongPass123'])
            ->assertSessionHasErrors('current_password', null, 'twoFactorDisable');

        // Nonaktifkan dengan password benar berhasil
        $this->actingAs($admin)
            ->delete(route('profile.two-factor.destroy'), ['current_password' => 'AdminStrong2026'])
            ->assertRedirect(route('profile.edit'));

        $admin->refresh();
        $this->assertFalse($admin->hasTwoFactorEnabled());
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_confirmed_at);
    }

    public function test_challenge_page_redirects_to_login_without_pending_session(): void
    {
        $this->get(route('two-factor.challenge'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }
}
