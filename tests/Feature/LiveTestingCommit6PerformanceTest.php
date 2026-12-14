<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\Product;
use App\Models\User;
use App\Services\DashboardMetricsCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LiveTestingCommit6PerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_nutrition_monitoring_uses_single_aggregate_query_instead_of_five(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);

        for ($i = 1; $i <= 12; $i++) {
            Product::create([
                'name' => "Menu Gizi Perf {$i}",
                'category' => 'Paket Utama',
                'selling_price' => 25000,
                'calories' => 550 + $i,
                'protein' => 25,
                'fat' => 15,
                'carbohydrates' => 70,
                'dietary_fiber' => 8,
                'is_active' => true,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($owner)->get(route('owner.nutrition.index'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $avgQueries = collect($queries)->filter(
            fn (array $q): bool => str_contains(strtolower($q['query']), 'avg(')
        )->count();

        $this->assertSame(1, $avgQueries, '5 AVG queries harus dikonsolidasikan menjadi 1 query SQL');
    }

    public function test_inventory_report_uses_sql_group_by_with_constant_query_count(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);

        $ing = Ingredient::create([
            'name' => 'Beras Uji Perf',
            'category' => 'Bahan Pokok',
            'unit' => 'kg',
            'current_stock' => 100,
            'minimum_stock' => 10,
        ]);

        for ($i = 0; $i < 30; $i++) {
            IngredientStockTransaction::create([
                'ingredient_id' => $ing->id,
                'transaction_type' => $i % 2 === 0 ? 'in' : 'out',
                'quantity' => 5,
                'transaction_date' => Carbon::today()->toDateString(),
                'created_by' => $gudang->id,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($gudang)->get(route('reports.inventory'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(4, count($queries));
        $hasGroupBy = collect($queries)->contains(
            fn (array $q): bool => str_contains(strtolower($q['query']), 'group by')
        );
        $this->assertTrue($hasGroupBy, 'Laporan persediaan harus memakai agregasi SQL GROUP BY');
    }

    public function test_server_side_lookup_endpoints_filter_and_cap_results(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);

        Product::create(['name' => 'Ayam Panggang Perf', 'category' => 'Paket Utama', 'selling_price' => 28000, 'is_active' => true]);
        Product::create(['name' => 'Sup Sayur Perf', 'category' => 'Paket Utama', 'selling_price' => 20000, 'is_active' => true]);

        Ingredient::create(['name' => 'Bawang Merah Perf', 'category' => 'Bumbu', 'unit' => 'kg', 'current_stock' => 10, 'minimum_stock' => 2]);
        Ingredient::create(['name' => 'Garam Halus Perf', 'category' => 'Bumbu', 'unit' => 'kg', 'current_stock' => 5, 'minimum_stock' => 1]);

        // Guest ditolak
        $this->get(route('lookup.products'))->assertRedirect(route('login'));

        // Pencarian server-side produk
        $prodResp = $this->actingAs($admin)->getJson(route('lookup.products', ['q' => 'Ayam', 'limit' => 10]));
        $prodResp->assertOk();
        $this->assertCount(1, $prodResp->json('data'));
        $this->assertSame('Ayam Panggang Perf', $prodResp->json('data.0.name'));

        // Pencarian server-side bahan
        $ingResp = $this->actingAs($admin)->getJson(route('lookup.ingredients', ['q' => 'Bawang', 'limit' => 10]));
        $ingResp->assertOk();
        $this->assertCount(1, $ingResp->json('data'));
        $this->assertSame('Bawang Merah Perf', $ingResp->json('data.0.name'));
    }

    public function test_dashboard_metrics_cache_remembers_and_invalidates_cleanly(): void
    {
        $calls = 0;

        $first = DashboardMetricsCache::remember('test-scope', function () use (&$calls): int {
            $calls++;

            return 42;
        });

        $second = DashboardMetricsCache::remember('test-scope', function () use (&$calls): int {
            $calls++;

            return 99;
        });

        $this->assertSame(42, $first);
        $this->assertSame(42, $second);
        $this->assertSame(1, $calls);

        DashboardMetricsCache::invalidate();

        $third = DashboardMetricsCache::remember('test-scope', function () use (&$calls): int {
            $calls++;

            return 99;
        });

        $this->assertSame(99, $third);
        $this->assertSame(2, $calls);
    }
}
