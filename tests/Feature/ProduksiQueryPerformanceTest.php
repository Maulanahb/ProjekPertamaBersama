<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\CateringOrderDetail;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProduksiQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_calendar_has_constant_query_count_with_many_plans_and_confirmed_orders(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);
        $customer = Customer::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'current_stock' => 50, 'minimum_stock' => 5, 'is_active' => true]);
        $product = Product::factory()->create(['is_active' => true]);
        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $date = now()->toDateString();

        // Buat 10 rencana produksi bersnapshot & 10 pesanan terkonfirmasi belum direncanakan
        foreach (range(1, 10) as $i) {
            $plan = ProductionPlan::create([
                'plan_number' => sprintf('PLN-PERF-%04d', $i),
                'plan_date' => $date,
                'production_date' => $date,
                'status' => ProductionPlanStatus::Scheduled,
                'created_by' => $produksi->id,
            ]);
            ProductionPlanDetail::create(array_merge([
                'production_plan_id' => $plan->id,
                'product_id' => $product->id,
                'planned_quantity' => 25,
            ], ProductionPlanDetail::buildSnapshotAttributes($product, 25)));

            $order = CateringOrder::create([
                'order_number' => sprintf('ORD-PERF-%04d', $i),
                'customer_id' => $customer->id,
                'order_date' => $date,
                'delivery_date' => $date,
                'status' => 'confirmed',
                'total_amount' => 500000,
                'created_by' => $produksi->id,
            ]);
            CateringOrderDetail::create([
                'catering_order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => 20,
                'unit_price' => 25000,
                'subtotal' => 500000,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($produksi)
            ->get(route('production-plans.calendar', ['month' => now()->month, 'year' => now()->year]))
            ->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Tanpa batch preloading, 10 plan + 10 order akan memicu 30-45+ query! Dengan optimasi harus <= 16 query.
        $this->assertLessThanOrEqual(
            16,
            count($queries),
            'Kalender produksi tidak boleh memiliki N+1 query (ditemukan '.count($queries).' query).'
        );
    }

    public function test_produksi_dashboard_stays_lean(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($produksi)->get(route('produksi.dashboard'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(8, count($queries), 'Dashboard Produksi harus berjalan dalam <= 8 query.');
    }
}
