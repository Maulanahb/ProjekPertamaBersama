<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OwnerQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_dashboard_uses_group_by_and_sargable_dates_with_low_query_count(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);
        $product = Product::factory()->create(['is_active' => true]);
        $today = now()->toDateString();

        foreach (range(1, 5) as $i) {
            $plan = ProductionPlan::create([
                'plan_number' => sprintf('PLN-OWNP-%04d', $i),
                'plan_date' => $today,
                'production_date' => $today,
                'status' => ProductionPlanStatus::Scheduled,
                'created_by' => $owner->id,
            ]);
            ProductionPlanDetail::create([
                'production_plan_id' => $plan->id,
                'product_id' => $product->id,
                'planned_quantity' => 30,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($owner)->get(route('owner.dashboard', ['periode' => 'month']))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(14, count($queries), 'Dashboard Owner harus berjalan dalam <= 14 query (ditemukan '.count($queries).' query).');

        foreach ($queries as $entry) {
            $sql = strtolower((string) ($entry['query'] ?? ''));
            $this->assertStringNotContainsString('date(delivery_date)', $sql);
            $this->assertStringNotContainsString('date(order_date)', $sql);
            $this->assertStringNotContainsString('date(receipt_date)', $sql);
        }
    }

    public function test_owner_production_monitoring_uses_sql_sum_aggregate_for_material_usage(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);
        $ingredient = Ingredient::factory()->create(['is_active' => true]);
        $today = now()->toDateString();

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-MONP-0001',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $owner->id,
        ]);

        ProductionMaterialUsage::create([
            'production_plan_id' => $plan->id,
            'ingredient_id' => $ingredient->id,
            'planned_quantity' => 10.0,
            'actual_quantity' => 9.5,
            'difference_quantity' => -0.5,
            'unit' => 'kg',
            'recorded_by' => $owner->id,
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($owner)->get(route('owner.production-monitoring.index'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $hasSqlSum = collect($queries)->contains(
            fn (array $q): bool => str_contains(strtolower((string) ($q['query'] ?? '')), 'sum(planned_quantity)')
        );
        $this->assertTrue($hasSqlSum, 'ProductionMonitoringController::index harus memakai SQL SUM() untuk agregasi pemakaian bahan.');
    }
}
