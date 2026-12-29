<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeedDummyAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_dummy_admin_without_warehouse_access_and_profile_can_be_replaced(): void
    {
        config(['services.ptmas.dummy_admin_password' => null]);

        $this->artisan('ptmas:seed-dummy-admin')
            ->expectsOutputToContain('Akun dummy Admin Operasional berhasil dibuat.')
            ->expectsOutputToContain('Nama   : Admin Operasional')
            ->expectsOutputToContain('Email  : admin.ops@ptmas.test')
            ->expectsOutputToContain('Role   : admin')
            ->expectsOutputToContain('(acak sekali tampil)')
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin.ops@ptmas.test')->firstOrFail();

        $this->assertSame('Admin Operasional', $user->name);
        $this->assertSame(UserRole::Admin, $user->role);
        $this->assertSame(UserStatus::Aktif, $user->status);
        $this->assertFalse($user->canAccessWarehouse());
        $this->assertNotNull($user->email_verified_at);

        // Akun admin biasa diblokir dari gudang & tetap boleh masuk alur RS dan ubah profil
        $this->actingAs($user)->get(route('gudang.dashboard'))->assertForbidden();
        $this->actingAs($user)->get(route('shopping-list.index'))->assertForbidden();
        $this->actingAs($user)->get(route('order-intakes.index'))->assertOk();

        $this->actingAs($user)
            ->patch('/profile', [
                'name' => 'Rina Admin RS',
                'email' => 'rina@ptmassupply.web.id',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('Rina Admin RS', $user->name);
        $this->assertSame('rina@ptmassupply.web.id', $user->email);
    }

    public function test_it_uses_configured_env_password_is_idempotent_and_revokes_tokens_on_force_password(): void
    {
        config(['services.ptmas.dummy_admin_password' => 'SandiAwalOps#2026']);

        $this->artisan('ptmas:seed-dummy-admin')
            ->expectsOutputToContain('(dari opsi/env)')
            ->assertSuccessful();

        $user = User::query()->where('email', 'admin.ops@ptmas.test')->firstOrFail();
        $this->assertTrue(Hash::check('SandiAwalOps#2026', $user->password));

        $user->update(['password' => Hash::make('SandiBaruOps#2026')]);
        $user->createToken('uji-token');

        $this->artisan('ptmas:seed-dummy-admin')
            ->expectsOutputToContain('tidak diubah')
            ->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('SandiBaruOps#2026', $user->password));
        $this->assertSame(1, $user->tokens()->count());

        $this->artisan('ptmas:seed-dummy-admin', [
            '--password' => 'SandiResetOps#2026',
            '--force-password' => true,
        ])->assertSuccessful();

        $user->refresh();
        $this->assertTrue(Hash::check('SandiResetOps#2026', $user->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertSame(1, User::query()->where('email', 'admin.ops@ptmas.test')->count());
    }

    public function test_it_fails_closed_in_production_and_rejects_weak_inputs(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('ptmas:seed-dummy-admin')
                ->expectsOutputToContain('diblokir di environment production')
                ->assertFailed();
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertDatabaseMissing('users', ['email' => 'admin.ops@ptmas.test']);

        $this->artisan('ptmas:seed-dummy-admin', [
            '--password' => 'pendek123',
        ])->assertFailed();

        $this->artisan('ptmas:seed-dummy-admin', [
            '--email' => 'admin.ops@archived.invalid',
            '--password' => 'SandiKuatOps#2026',
        ])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
