<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeedDummySuperAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_dummy_pak_iwan_super_admin_with_generated_password_and_profile_can_be_replaced(): void
    {
        config(['services.ptmas.dummy_owner_password' => null]);

        $this->artisan('ptmas:seed-dummy-super-admin')
            ->expectsOutputToContain('Akun dummy Super Admin berhasil dibuat.')
            ->expectsOutputToContain('Nama   : Pak Iwan')
            ->expectsOutputToContain('Email  : pakiwan@ptmas.test')
            ->expectsOutputToContain('(acak sekali tampil)')
            ->assertSuccessful();

        $user = User::query()->where('email', 'pakiwan@ptmas.test')->firstOrFail();

        $this->assertSame('Pak Iwan', $user->name);
        $this->assertSame(UserRole::SuperAdmin, $user->role);
        $this->assertSame(UserStatus::Aktif, $user->status);
        $this->assertNull($user->customer_id);
        $this->assertNotNull($user->email_verified_at);

        // Akun dummy dapat login dan mengganti nama + emailnya sendiri melalui /profile
        $this->actingAs($user)
            ->patch('/profile', [
                'name' => 'Iwan Setiawan',
                'email' => 'iwan@ptmassupply.web.id',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('Iwan Setiawan', $user->name);
        $this->assertSame('iwan@ptmassupply.web.id', $user->email);
    }

    public function test_it_uses_configured_env_password_is_idempotent_and_revokes_tokens_on_force_password(): void
    {
        config(['services.ptmas.dummy_owner_password' => 'SandiAwalOwner#2026']);

        $this->artisan('ptmas:seed-dummy-super-admin')
            ->expectsOutputToContain('(dari opsi/env)')
            ->assertSuccessful();

        $user = User::query()->where('email', 'pakiwan@ptmas.test')->firstOrFail();
        $this->assertTrue(Hash::check('SandiAwalOwner#2026', $user->password));

        // Ubah sandi pengguna, lalu jalankan ulang tanpa --force-password -> sandi baru tidak tertimpa
        $user->update(['password' => Hash::make('SandiBaruOwner#2026')]);
        $user->createToken('uji-token');

        $this->artisan('ptmas:seed-dummy-super-admin')
            ->expectsOutputToContain('tidak diubah')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('SandiBaruOwner#2026', $user->password));
        $this->assertSame(1, $user->tokens()->count());

        // Jalankan dengan --force-password -> sandi direset & token lama dicabut
        $this->artisan('ptmas:seed-dummy-super-admin', [
            '--password' => 'SandiResetOwner#2026',
            '--force-password' => true,
        ])->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('SandiResetOwner#2026', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, User::query()->where('email', 'pakiwan@ptmas.test')->count());
    }

    public function test_it_fails_closed_in_production_and_rejects_weak_inputs(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('ptmas:seed-dummy-super-admin')
                ->expectsOutputToContain('diblokir di environment production')
                ->assertFailed();
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertDatabaseMissing('users', ['email' => 'pakiwan@ptmas.test']);

        $this->artisan('ptmas:seed-dummy-super-admin', [
            '--password' => 'pendek123',
        ])->assertFailed();

        $this->artisan('ptmas:seed-dummy-super-admin', [
            '--password' => 'SandiPakIwan#2026',
        ])->assertFailed();

        $this->artisan('ptmas:seed-dummy-super-admin', [
            '--email' => 'pakiwan@archived.invalid',
            '--password' => 'SandiKuatOwner#2026',
        ])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
