<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\HerminaCustomerLoginSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class HerminaCustomerLoginSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_four_active_hermina_customer_logins_with_portal_isolation(): void
    {
        config(['services.ptmas.dummy_customer_password' => null]);

        $this->artisan('db:seed', ['--class' => HerminaCustomerLoginSeeder::class])
            ->expectsOutputToContain('Akun login Portal RS (4 RS Hermina) siap digunakan:')
            ->expectsOutputToContain('customer@htkp.test')
            ->expectsOutputToContain('customer@hkpn.test')
            ->expectsOutputToContain('customer@hpsn.test')
            ->expectsOutputToContain('customer@hbbd.test')
            ->expectsOutputToContain('acak untuk setiap akun')
            ->assertSuccessful();

        $expected = [
            'HTKP' => 'customer@htkp.test',
            'HKPN' => 'customer@hkpn.test',
            'HPSN' => 'customer@hpsn.test',
            'HBBD' => 'customer@hbbd.test',
        ];

        foreach ($expected as $code => $email) {
            $customer = Customer::query()->where('nota_code', $code)->firstOrFail();
            $this->assertTrue($customer->is_active);

            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame(UserRole::Customer, $user->role);
            $this->assertSame(UserStatus::Aktif, $user->status);
            $this->assertSame($customer->id, $user->customer_id);
            $this->assertNotNull($user->email_verified_at);
            $this->assertTrue($user->isActive());
        }

        $htkpUser = User::query()->where('email', 'customer@htkp.test')->firstOrFail();
        $this->actingAs($htkpUser)->get(route('portal.dashboard'))->assertOk();
        $this->actingAs($htkpUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($htkpUser)->get(route('gudang.dashboard'))->assertForbidden();
    }

    public function test_configured_password_is_never_printed_in_testing_or_staging(): void
    {
        $password = 'HerminaPortal#2026';
        config(['services.ptmas.dummy_customer_password' => $password]);
        $originalEnv = $this->app['env'];

        try {
            foreach (['testing', 'staging'] as $environment) {
                $this->app['env'] = $environment;
                $this->assertSame(0, Artisan::call('db:seed', ['--class' => HerminaCustomerLoginSeeder::class]));
                $output = Artisan::output();
                $this->assertStringNotContainsString($password, $output);
                $this->assertStringContainsString('PTMAS_DUMMY_CUSTOMER_PASSWORD', $output);
            }
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_random_passwords_are_independent_and_never_printed(): void
    {
        config(['services.ptmas.dummy_customer_password' => null]);
        $hasher = Hash::getFacadeRoot();
        $passwords = [];
        $spy = Mockery::mock($hasher);
        $spy->shouldReceive('make')->andReturnUsing(static function (string $password) use (&$passwords, $hasher): string {
            $passwords[] = $password;

            return $hasher->make($password);
        });
        Hash::swap($spy);
        try {
            $this->assertSame(0, Artisan::call('db:seed', ['--class' => HerminaCustomerLoginSeeder::class]));
            $output = Artisan::output();
        } finally {
            Hash::swap($hasher);
        }

        $users = User::query()->orderBy('id')->get();
        $this->assertCount(4, $users);
        $this->assertCount(4, array_unique($passwords));
        $this->assertCount(4, $users->pluck('password')->unique());
        foreach ($users as $index => $user) {
            $this->assertTrue($user->isActive());
            $this->assertTrue(Hash::check($passwords[$index], $user->password));
            $this->assertStringNotContainsString($passwords[$index], $output);
        }
    }

    public function test_it_applies_configured_password_idempotently_restores_records_and_revokes_old_tokens(): void
    {
        $inactiveOtherHospital = Customer::factory()->create([
            'name' => 'RSUD Dr. Saiful Anwar Malang',
            'nota_code' => 'RSSA',
            'is_active' => false,
        ]);

        $htkp = Customer::factory()->create([
            'name' => 'RS Hermina Tangkuban Perahu Malang',
            'nota_code' => 'HTKP',
            'is_active' => false,
        ]);
        $htkp->delete();

        $existingUser = User::factory()->customer($htkp->id)->create([
            'email' => 'customer@htkp.test',
            'password' => Hash::make('OldRandomPassword#123'),
            'status' => UserStatus::TidakAktif,
            'email_verified_at' => null,
        ]);
        $existingUser->createToken('sesi-lama');
        $existingUser->delete();

        config(['services.ptmas.dummy_customer_password' => 'HerminaPortal#2026']);

        $this->artisan('db:seed', ['--class' => HerminaCustomerLoginSeeder::class])
            ->expectsOutputToContain('dari PTMAS_DUMMY_CUSTOMER_PASSWORD')
            ->assertSuccessful();

        // Jalankan ulang untuk memastikan idempoten
        $this->artisan('db:seed', ['--class' => HerminaCustomerLoginSeeder::class])
            ->assertSuccessful();

        $htkp->refresh();
        $this->assertFalse($htkp->trashed());
        $this->assertTrue($htkp->is_active);

        $existingUser->refresh();
        $this->assertFalse($existingUser->trashed());
        $this->assertSame(UserStatus::Aktif, $existingUser->status);
        $this->assertSame($htkp->id, $existingUser->customer_id);
        $this->assertNotNull($existingUser->email_verified_at);
        $this->assertTrue(Hash::check('HerminaPortal#2026', $existingUser->password));
        $this->assertSame(0, $existingUser->tokens()->count());
        $this->assertSame(4, User::query()->where('role', UserRole::Customer)->count());

        // RS non-Hermina tetap tidak diaktifkan
        $inactiveOtherHospital->refresh();
        $this->assertFalse($inactiveOtherHospital->is_active);

        // Login nyata melalui endpoint web /login berhasil masuk Portal RS
        $this->post('/login', [
            'email' => 'customer@htkp.test',
            'password' => 'HerminaPortal#2026',
        ])->assertRedirect(route('portal.dashboard', absolute: false));

        $this->assertAuthenticatedAs($existingUser);
    }

    public function test_it_fails_closed_in_production_and_rejects_weak_configured_passwords(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->expectException(RuntimeException::class);
            (new HerminaCustomerLoginSeeder)->run();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_it_rejects_short_or_email_containing_passwords(): void
    {
        config(['services.ptmas.dummy_customer_password' => 'pendek123']);

        try {
            (new HerminaCustomerLoginSeeder)->run();
            $this->fail('Seeder seharusnya menolak sandi kurang dari 12 karakter.');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        config(['services.ptmas.dummy_customer_password' => 'customer#202699']);

        try {
            (new HerminaCustomerLoginSeeder)->run();
            $this->fail('Seeder seharusnya menolak sandi yang mengandung bagian email.');
        } catch (RuntimeException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }
}
