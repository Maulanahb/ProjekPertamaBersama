<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LiveTestingCommit5UnifiedReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_nutrition_monitoring_includes_only_active_menus_and_their_averages(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);
        Product::factory()->inactive()->create(['calories' => 100]);
        $product = Product::factory()->create([
            'is_active' => true, 'calories' => 620.5, 'protein' => 28,
            'fat' => 18.5, 'carbohydrates' => 75, 'dietary_fiber' => 6.2,
        ]);

        $response = $this->actingAs($owner)->get(route('owner.nutrition.index'));
        $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Owner/NutritionMonitoring')
            ->where('avgCalories', 620.5)
            ->where('avgProtein', 28)
            ->where('avgFat', 18.5)
            ->where('avgCarbs', 75)
            ->where('avgFiber', 6.2)
            ->has('products.data', 1)
            ->where('products.data.0.name', $product->name)
            ->where('products.data.0.calories', '620,5')
            ->where('products.data.0.protein', '28,0')
            ->where('products.data.0.recipe_items_count', 0)
            ->missing('products.data.0.selling_price')
        );
    }

    public function test_all_roles_have_unified_report_hub_without_owner_label_leak(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif', 'name' => 'Admin Uji Laporan']);
        $owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif', 'name' => 'Owner Uji Laporan']);
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif', 'name' => 'Gudang Uji Laporan']);
        $produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif', 'name' => 'Produksi Uji Laporan']);

        $this->travelTo(now()->setDate(2028, 2, 12));
        $management = ['owner.reports.production', 'reports.orders', 'owner.reports.inventory'];
        $warehouse = ['reports.inventory', 'reports.stock-cards', 'reports.material-receipts', 'reports.purchase-orders', 'reports.material-requests'];
        $kitchen = ['reports.production-plans', 'reports.production', 'reports.material-requests'];

        foreach ([
            [$admin, 'reports.index', 'Pusat Cetak Laporan Operasional Admin', $management],
            [$owner, 'owner.reports.index', 'Pusat Cetak Laporan Eksekutif', [...$management, 'owner.reports.suppliers']],
            [$gudang, 'reports.index', 'Pusat Cetak Laporan Gudang & Persediaan', $warehouse],
            [$produksi, 'reports.index', 'Pusat Cetak Laporan Produksi & Dapur', $kitchen],
        ] as [$user, $hub, $title, $routes]) {
            $response = $this->actingAs($user)->get(route($hub));
            $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->component('Reports/Hub')
                ->where('title', $title)
                ->where('auth.user.role', $user->role->value)
                ->where('fromDate', '2028-02-01')
                ->where('toDate', '2028-02-29')
                ->where('reports', fn (Collection $reports): bool => $reports->pluck('routeName')->all() === $routes)
            );
        }
        $this->travelBack();

        // Gudang hub & print laporan stok/kartu stok/penerimaan/PO/MR
        foreach ($warehouse as $routeName) {
            $resp = $this->actingAs($gudang)->get(route($routeName));
            $resp->assertOk();
            $resp->assertSee('FOODFLOW');
            $resp->assertSee('Catering &amp; Logistics', false);
            $resp->assertSee('Sistem Informasi Manajemen Katering');
            $resp->assertSee('Jl. Perintis Kemerdekaan No. 85, Kota Kediri 64127');
            $resp->assertSee('Telp 0853-3477-2234');
            $resp->assertSee('Staff Gudang &amp; Persediaan', false);
            $resp->assertSee('Gudang Uji Laporan');
            $resp->assertDontSee('Owner / Manajemen');
        }

        // Produksi hub & print laporan rencana/realisasi/pemakaian bahan/MR
        foreach (['reports.production-plans', 'reports.production', 'reports.material-usages', 'reports.material-requests'] as $routeName) {
            $resp = $this->actingAs($produksi)->get(route($routeName));
            $resp->assertOk();
            $resp->assertSee('FOODFLOW');
            $resp->assertSee('Catering &amp; Logistics', false);
            $resp->assertSee('Telp 0853-3477-2234');
            $resp->assertSee('Staff Produksi Dapur');
            $resp->assertSee('Produksi Uji Laporan');
            $resp->assertDontSee('Owner / Manajemen');
        }

        // Admin & Owner print laporan pesanan
        $this->actingAs($admin)->get(route('reports.orders'))
            ->assertOk()
            ->assertSee('FOODFLOW')
            ->assertSee('Catering &amp; Logistics', false)
            ->assertSee('Staff Operasional (Admin)')
            ->assertDontSee('Owner / Manajemen');

        $this->actingAs($owner)->get(route('reports.orders'))
            ->assertOk()
            ->assertSee('Owner / Manajemen');

        // Cross-role 403 tetap ketat: Gudang ditolak di laporan pesanan & rencana produksi; Produksi ditolak di laporan PO & kartu stok
        $this->actingAs($gudang)->get(route('reports.orders'))->assertForbidden();
        $this->actingAs($gudang)->get(route('reports.production-plans'))->assertForbidden();
        $this->actingAs($produksi)->get(route('reports.purchase-orders'))->assertForbidden();
        $this->actingAs($produksi)->get(route('reports.stock-cards'))->assertForbidden();
    }
}
