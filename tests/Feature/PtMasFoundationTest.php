<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\User;
use Database\Seeders\PtMasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PtMasFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pt_mas_demo_seeder_imports_all_294_skus_idempotently(): void
    {
        $this->seed(PtMasDemoSeeder::class);
        $this->seed(PtMasDemoSeeder::class);

        $this->assertSame(294, Ingredient::query()->count());
        $this->assertSame(4, Customer::query()->count());

        $slaIkat = Ingredient::query()->where('name', 'sla keriting')->where('unit', 'ikat')->first();
        $slaKg = Ingredient::query()->where('name', 'sla keriting')->where('unit', 'kg')->first();

        $this->assertNotNull($slaIkat);
        $this->assertNotNull($slaKg);
        $this->assertEquals(13500.0, (float) $slaIkat->selling_price);
        $this->assertEquals(18500.0, (float) $slaKg->selling_price);

        $sawiHijau = Ingredient::query()->where('name', 'sawi hijau')->first();
        $this->assertNotNull($sawiHijau);
        $this->assertEquals(23500.0, (float) $sawiHijau->selling_price);
        $this->assertEquals((float) $sawiHijau->standard_price, (float) $sawiHijau->average_unit_cost);
        $this->assertEquals(
            round((float) $sawiHijau->current_stock * (float) $sawiHijau->standard_price, 2),
            (float) $sawiHijau->inventory_value,
        );
        $this->assertFalse((bool) $sawiHijau->cost_incomplete);
        $this->assertDatabaseHas('supply_order_items', [
            'is_cost_complete' => true,
        ]);
        $this->assertDatabaseMissing('supply_order_items', [
            'unit_cost_snapshot' => null,
        ]);

        $customerUser = User::query()->where('email', 'customer@rsmalang.test')->first();
        $this->assertNotNull($customerUser);
        $this->assertSame(UserRole::Customer, $customerUser->role);
        $this->assertNotNull($customerUser->customer_id);
        $this->assertTrue($customerUser->isCustomer());
    }

    public function test_gudang_cannot_modify_ingredient_buy_price_but_super_admin_can_with_audit_log(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);

        $ingredient = Ingredient::query()->create([
            'name' => 'Ayam Dada/Paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 25,
            'standard_price' => 36000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        // Gudang mencoba ubah harga beli -> ditolak 403 dan harga tidak berubah
        $this->actingAs($gudang)
            ->put(route('ingredients.update', $ingredient), [
                'name' => 'Ayam Dada/Paha',
                'category' => 'Hewani & Frozen',
                'unit' => 'kg',
                'minimum_stock' => 10,
                'standard_price' => 99999,
                'is_active' => true,
            ])
            ->assertForbidden();

        // Admin Operasional juga ditolak 403 saat mencoba ubah harga beli atau stok minimum
        $this->actingAs($admin)
            ->put(route('ingredients.update', $ingredient), [
                'name' => 'Ayam Dada/Paha',
                'category' => 'Hewani & Frozen',
                'unit' => 'kg',
                'standard_price' => 99999,
                'is_active' => true,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('ingredients.update', $ingredient), [
                'name' => 'Ayam Dada/Paha',
                'category' => 'Hewani & Frozen',
                'unit' => 'kg',
                'minimum_stock' => 99,
                'is_active' => true,
            ])
            ->assertForbidden();

        $this->assertEquals(36000.0, (float) $ingredient->fresh()->standard_price);
        $this->assertEquals(10.0, (float) $ingredient->fresh()->minimum_stock);

        // Super Admin mengubah harga beli -> berhasil dan tercatat di ingredient_price_logs
        $this->actingAs($superAdmin)
            ->put(route('ingredients.update', $ingredient), [
                'name' => 'Ayam Dada/Paha',
                'category' => 'Hewani & Frozen',
                'unit' => 'kg',
                'minimum_stock' => 10,
                'standard_price' => 38500,
                'selling_price' => 42500,
                'is_active' => true,
            ])
            ->assertRedirect(route('ingredients.index'));

        $this->assertEquals(38500.0, (float) $ingredient->fresh()->standard_price);
        $this->assertDatabaseHas('ingredient_price_logs', [
            'ingredient_id' => $ingredient->id,
            'price_type' => 'buy_market',
            'old_price' => 36000,
            'new_price' => 38500,
            'changed_by' => $superAdmin->id,
        ]);
        $this->assertSame(1, IngredientPriceLog::query()->where('ingredient_id', $ingredient->id)->count());
    }

    public function test_three_actor_navigation_hides_cooking_menus_for_admin_and_gudang_and_exposes_customer_portal(): void
    {
        $superAdminLabels = collect(config('menu.super_admin'))
            ->flatMap(fn (array $group): array => array_column($group['items'], 'label'))
            ->all();
        $adminLabels = collect(config('menu.admin'))
            ->flatMap(fn (array $group): array => array_column($group['items'], 'label'))
            ->all();
        $gudangLabels = collect(config('menu.gudang'))
            ->flatMap(fn (array $group): array => array_column($group['items'], 'label'))
            ->all();
        $customerLabels = collect(config('menu.customer'))
            ->flatMap(fn (array $group): array => array_column($group['items'], 'label'))
            ->all();

        $this->assertNotContains('Menu & Gizi', $superAdminLabels);
        $this->assertNotContains('Monitoring Produksi', $superAdminLabels);
        $this->assertContains('Pesanan (PO) Masuk', $superAdminLabels);
        $this->assertContains('Belanja & Packing', $superAdminLabels);
        $this->assertContains('Riwayat Transaksi', $superAdminLabels);
        $this->assertContains('Manajemen Akun', $superAdminLabels);
        $this->assertContains('Cetak Laporan', $superAdminLabels);

        $this->assertNotContains('Menu & Gizi', $adminLabels);
        $this->assertNotContains('Monitoring Produksi', $adminLabels);
        $this->assertContains('Pesanan (PO) Masuk', $adminLabels);
        $this->assertNotContains('Belanja & Packing', $adminLabels);
        $this->assertNotContains('Pembelian Bahan Baku', $adminLabels);
        $this->assertContains('Nota & Invoice', $adminLabels);
        $this->assertNotContains('Pengadaan Vendor', $adminLabels);
        $this->assertNotContains('Pesanan & Nota Kirim', $adminLabels);
        $this->assertNotContains('Nota', $adminLabels);
        $this->assertContains('Katalog Bahan (SKU)', $adminLabels);
        $this->assertNotContains('Riwayat Transaksi', $adminLabels);
        $this->assertNotContains('Manajemen Akun', $adminLabels);
        $this->assertContains('Cetak Laporan', $adminLabels);

        $this->assertNotContains('Verifikasi Permintaan', $gudangLabels);
        $this->assertNotContains('Antrean Kirim RS', $gudangLabels);
        $this->assertContains('Belanja & Packing', $gudangLabels);
        $this->assertNotContains('Pembelian Bahan Baku', $gudangLabels);
        $this->assertNotContains('Vendor', $gudangLabels);
        $this->assertContains('Persediaan', $gudangLabels);
        $this->assertNotContains('Stok & Kartu Stok', $gudangLabels);

        $this->assertNotEmpty($customerLabels);
        $this->assertContains('Kirim Pesanan', $customerLabels);
    }

    public function test_three_actor_dashboards_render_pt_mas_pages_and_legacy_catering_routes_return_404(): void
    {
        $rs = Customer::factory()->create(['name' => 'RSUD Kanjuruhan']);
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = User::factory()->customer($rs->id)->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Dashboards/PtMasAdmin'));

        $this->actingAs($gudang)->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Dashboards/PtMasGudang'));

        $this->actingAs($customer)->get(route('portal.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('CustomerPortal/Dashboard'));

        foreach ([
            '/production-plans',
            '/products',
            '/catering-orders',
            '/material-requests',
            '/productions',
            '/material-returns',
            '/owner/production-monitoring',
            '/owner/nutrition-monitoring',
            '/tentang-foodflow',
            '/fitur-foodflow',
        ] as $removedPath) {
            $this->actingAs($admin)->get($removedPath)->assertNotFound();
        }

        // Laporan persediaan untuk Gudang wajib menyembunyikan harga beli pasar; Admin Operasional 403; Super Admin melihat penuh
        $this->actingAs($gudang)->get(route('reports.inventory'))
            ->assertOk()
            ->assertDontSee('Harga Beli Pasar')
            ->assertDontSee('Estimasi Nilai Stok');

        $this->actingAs($admin)->get(route('reports.inventory'))
            ->assertForbidden();

        $this->actingAs($superAdmin)->get(route('reports.inventory'))
            ->assertOk()
            ->assertSee('Harga Beli Pasar');
    }
}
