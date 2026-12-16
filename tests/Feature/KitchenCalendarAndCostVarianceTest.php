<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class KitchenCalendarAndCostVarianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_roles_can_access_kitchen_production_calendar(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        foreach ([$admin, $produksi, $gudang, $owner] as $user) {
            $response = $this->actingAs($user)->get(route('production-plans.calendar'));
            $response->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('ProductionPlans/Calendar')
                    ->has('calendarDays')
                );
        }

        $calendarTsx = (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Calendar.tsx'));
        $this->assertStringContainsString('Kalender Jadwal Masak Dapur', $calendarTsx);
    }

    public function test_calendar_displays_production_plans_for_the_month(): void
    {
        $user = User::factory()->create(['role' => UserRole::Produksi]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-TEST-CAL-01',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Scheduled,
            'notes' => 'Jadwal tes kalender dapur',
            'created_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('production-plans.calendar', [
            'month' => now()->month,
            'year' => now()->year,
        ]));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Calendar')
                ->where('calendarDays', function ($days): bool {
                    foreach ($days as $day) {
                        foreach ($day['plans'] ?? [] as $item) {
                            if (($item['plan_number'] ?? null) === 'PLN-TEST-CAL-01' && ($item['status'] ?? null) === 'scheduled') {
                                return true;
                            }
                        }
                    }

                    return false;
                })
            );
    }

    public function test_material_usage_page_displays_cost_variance_metrics(): void
    {
        $user = User::factory()->create(['role' => UserRole::Produksi]);

        $ingredient = Ingredient::create([
            'name' => 'Daging Sapi Has Luar',
            'category' => 'Protein Hewani',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 30,
            'calories' => 250,
            'protein' => 26,
            'fat' => 15,
            'carbohydrates' => 0,
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Rendang Padang Spesial',
            'description' => 'Menu katering rendang',
            'unit' => 'porsi',
            'selling_price' => 35000,
            'is_active' => true,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-TEST-VAR-01',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $user->id,
        ]);

        ProductionPlanDetail::create([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 10,
        ]);

        ProductionMaterialUsage::create([
            'production_plan_id' => $plan->id,
            'ingredient_id' => $ingredient->id,
            'planned_quantity' => 2.0,
            'actual_quantity' => 2.5,
            'difference_quantity' => 0.5,
            'unit' => 'kg',
            'notes' => 'Penyusutan saat trimming lemak',
            'recorded_by' => $user->id,
        ]);

        $response = $this->actingAs($user)->get(route('production-plans.material-usages.show', $plan));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/MaterialUsages/Show')
                ->where('usages.0.ingredient_name', 'Daging Sapi Has Luar')
                ->has('totalPlannedCost')
                ->has('totalActualCost')
                ->has('costVariance')
            );

        $usageShowTsx = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/MaterialUsages/Show.tsx')));
        $this->assertStringContainsString('Estimasi Biaya Resep', (string) $usageShowTsx);
        $this->assertStringContainsString('Realisasi Biaya Aktual', (string) $usageShowTsx);
        $this->assertStringContainsString('Varians Efisiensi Biaya', (string) $usageShowTsx);
    }

    public function test_database_seeder_executes_completely_for_all_modules(): void
    {
        $this->seed();

        $this->assertDatabaseHas('users', ['email' => 'admin@foodflow.test']);
        $this->assertDatabaseHas('users', ['email' => 'produksi@foodflow.test']);
        $this->assertGreaterThan(0, Customer::count());
        $this->assertGreaterThan(0, Supplier::count());
        $this->assertGreaterThan(0, Ingredient::count());
        $this->assertGreaterThan(0, Product::count());
        $this->assertGreaterThan(0, CateringOrder::count());
        $this->assertGreaterThan(0, PurchaseOrder::count());
        $this->assertGreaterThan(0, ProductionPlan::count());
        $this->assertGreaterThan(0, ProductionMaterialUsage::count());
    }
}
