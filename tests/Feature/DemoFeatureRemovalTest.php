<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoFeatureRemovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_switch_routes_no_longer_exist(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->post('/demo/switch-role', ['role' => 'gudang'])->assertNotFound();
        $this->actingAs($admin)->get('/demo/switch-role')->assertNotFound();
        $this->actingAs($admin)->post('/demo/switch-role/return')->assertNotFound();
    }

    public function test_homepage_has_no_demo_button_or_segera_demo_badge(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertDontSee('Demo belum tersedia');
        $response->assertDontSee('demo-role-switcher');
    }

    public function test_users_is_demo_column_is_dropped_by_migration(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'is_demo'));
    }

    public function test_real_admin_and_other_roles_retain_normal_rbac_boundaries(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        // Admin can CRUD supplier & export
        $this->actingAs($admin)->post(route('suppliers.store'), [
            'name' => 'CV Mitra Resmi',
            'phone' => '081234567890',
            'email' => 'resmi@mitra.example',
            'address' => 'Jl. Dhoho No. 1, Kediri',
            'is_active' => '1',
        ])->assertRedirect(route('suppliers.index'));

        $this->actingAs($admin)->get(route('suppliers.index'))
            ->assertOk()
            ->assertSee('081234567890');
        $this->actingAs($admin)->get('/export/suppliers/csv')->assertOk();

        // Cross-role 403 preserved
        foreach ([$gudang, $produksi, $owner] as $nonAdmin) {
            $this->actingAs($nonAdmin)->get(route('admin.users.index'))->assertForbidden();
            $this->actingAs($nonAdmin)->get(route('admin.account-requests.index'))->assertForbidden();
            $this->actingAs($nonAdmin)->get(route('admin.password-resets.index'))->assertForbidden();
        }

        // Owner remains read-only on write actions
        $this->actingAs($owner)->post(route('suppliers.store'), ['name' => 'Blocked'])->assertForbidden();
        $this->actingAs($owner)->get(route('owner.dashboard'))->assertOk();
    }

    public function test_cleanup_demo_accounts_command_dry_run_execute_and_idempotency(): void
    {
        $realAdmin = User::factory()->create([
            'name' => 'Admin Resmi',
            'email' => 'admin.resmi@foodflow.id',
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);

        // Demo account with 0 relations -> should be deleted permanently
        $cleanDemo = User::factory()->create([
            'name' => 'Demo Gudang',
            'email' => 'demo.gudang@foodflow.test',
            'role' => UserRole::Gudang,
            'status' => UserStatus::Aktif,
        ]);

        // Demo account WITH historical relation -> should be deactivated & anonymized, NOT force-deleted
        $historicalDemo = User::factory()->create([
            'name' => 'Demo Admin',
            'email' => 'demo.admin@foodflow.test',
            'role' => UserRole::Admin,
            'status' => UserStatus::Aktif,
        ]);

        $customer = Customer::create(['name' => 'Pelanggan Historis', 'is_active' => true]);
        CateringOrder::create([
            'order_number' => 'ORD-HIST-001',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->addDay()->toDateString(),
            'status' => 'confirmed',
            'total_amount' => 100000,
            'created_by' => $historicalDemo->id,
        ]);

        // Dry-run makes 0 DB changes
        Artisan::call('foodflow:cleanup-demo-accounts');
        $this->assertDatabaseHas('users', ['id' => $cleanDemo->id, 'email' => 'demo.gudang@foodflow.test']);
        $this->assertDatabaseHas('users', ['id' => $historicalDemo->id, 'email' => 'demo.admin@foodflow.test']);

        // Execute processes only demo accounts
        Artisan::call('foodflow:cleanup-demo-accounts', ['--execute' => true]);

        $this->assertDatabaseMissing('users', ['id' => $cleanDemo->id]);
        $this->assertDatabaseHas('users', [
            'id' => $historicalDemo->id,
            'email' => 'removed-demo-'.$historicalDemo->id.'@archived.invalid',
            'status' => UserStatus::TidakAktif->value,
        ]);
        // Real admin & historical order completely untouched
        $this->assertDatabaseHas('users', [
            'id' => $realAdmin->id,
            'email' => 'admin.resmi@foodflow.id',
            'status' => UserStatus::Aktif->value,
        ]);
        $this->assertDatabaseHas('catering_orders', ['order_number' => 'ORD-HIST-001', 'created_by' => $historicalDemo->id]);

        // Second execute is idempotent
        Artisan::call('foodflow:cleanup-demo-accounts', ['--execute' => true]);
        $this->assertStringContainsString('Tidak ditemukan akun demo', Artisan::output());
    }
}
