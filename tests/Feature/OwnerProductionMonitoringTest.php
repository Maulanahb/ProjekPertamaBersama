<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerProductionMonitoringTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    private User $gudang;

    private User $produksi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create([
            'role' => UserRole::Owner,
            'status' => 'aktif',
        ]);

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin,
            'status' => 'aktif',
        ]);

        $this->gudang = User::factory()->create([
            'role' => UserRole::Gudang,
            'status' => 'aktif',
        ]);

        $this->produksi = User::factory()->create([
            'role' => UserRole::Produksi,
            'status' => 'aktif',
        ]);
    }

    public function test_guest_is_redirected_to_login_when_accessing_production_monitoring(): void
    {
        $response = $this->get(route('owner.production-monitoring.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_access_production_monitoring_dashboard(): void
    {
        $response = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index'));

        $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Owner/ProductionMonitoring')
            ->where('auth.user.role', 'owner')
            ->where('period', 'today')
            ->has('plans.data', 0)
        );
    }

    public function test_admin_can_access_production_monitoring_dashboard(): void
    {
        $response = $this->actingAs($this->admin)->get(route('owner.production-monitoring.index'));

        $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Owner/ProductionMonitoring')
            ->where('auth.user.role', 'admin')
        );
    }

    public function test_gudang_cannot_access_production_monitoring_dashboard(): void
    {
        $response = $this->actingAs($this->gudang)->get(route('owner.production-monitoring.index'));

        $response->assertForbidden();
    }

    public function test_produksi_cannot_access_production_monitoring_dashboard(): void
    {
        $response = $this->actingAs($this->produksi)->get(route('owner.production-monitoring.index'));

        $response->assertForbidden();
    }

    public function test_monitoring_displays_planned_and_actual_portions_and_efficiency(): void
    {
        $today = Carbon::today();

        $plan = ProductionPlan::create([
            'plan_number' => 'PP-'.$today->format('Ymd').'-0001',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $this->produksi->id,
        ]);

        $product = Product::factory()->create(['name' => 'Nasi Kotak Ayam Panggang']);

        $detail = ProductionPlanDetail::create([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 100,
        ]);

        Production::create([
            'production_number' => 'PRD-'.$today->format('Ymd').'-0001',
            'production_plan_detail_id' => $detail->id,
            'created_by' => $this->produksi->id,
            'production_date' => $today,
            'actual_quantity' => 85,
            'status' => 'partial',
        ]);

        $response = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'today']));

        $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->component('Owner/ProductionMonitoring')
            ->where('totalActualPortions', 85)
            ->where('totalPlannedPortions', 100)
            ->where('overallEfficiencyRate', 85)
            ->where('plans.data.0.plan_number', $plan->plan_number)
            ->where('plans.data.0.status', 'in_progress')
            ->where('plans.data.0.details.0.name', $product->name)
            ->where('plans.data.0.details.0.actual_quantity', 85)
            ->where('plans.data.0.details.0.planned_quantity', 100)
            ->missing('plans.data.0.details.0.recipe_snapshot')
        );
    }

    public function test_monitoring_filters_by_period(): void
    {
        $today = Carbon::today();
        $pastDate = $today->copy()->subDays(20);

        $planToday = ProductionPlan::create([
            'plan_number' => 'PP-'.$today->format('Ymd').'-0099',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $this->produksi->id,
        ]);

        $planPast = ProductionPlan::create([
            'plan_number' => 'PP-'.$pastDate->format('Ymd').'-0088',
            'plan_date' => $pastDate,
            'production_date' => $pastDate,
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);

        // When period is today, only planToday is visible
        $responseToday = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'today']));
        $responseToday->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->has('plans.data', 1)
            ->where('plans.data.0.plan_number', $planToday->plan_number)
        );

        // When period is all, both are visible
        $responseAll = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'all']));
        $responseAll->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('period', 'all')
            ->has('plans.data', 2)
            ->where('plans.data.0.plan_number', $planToday->plan_number)
            ->where('plans.data.1.plan_number', $planPast->plan_number)
        );

    }

    public function test_search_matches_batch_order_or_customer_without_exposing_order_details(): void
    {
        $customer = Customer::factory()->create(['name' => 'Dapur Melati']);
        $order = CateringOrder::factory()->for($customer)->create(['order_number' => 'ORD-1234']);
        $this->freezeTime();
        foreach (['PP-0088' => $order->id, 'PP-0099' => null] as $number => $orderId) {
            ProductionPlan::create([
                'plan_number' => $number,
                'catering_order_id' => $orderId,
                'plan_date' => today(),
                'production_date' => today(),
                'status' => ProductionPlanStatus::Scheduled,
                'created_by' => $this->produksi->id,
            ]);
        }

        foreach (['-0088', 'ORD-1234', 'Melati'] as $search) {
            $response = $this->actingAs($this->admin)->get(route('owner.production-monitoring.index', [
                'period' => 'this_week', 'status' => 'scheduled', 'search' => "  {$search}  ",
            ]));
            $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
                ->where('currentSearch', $search)
                ->where('currentStatus', 'scheduled')
                ->where('period', 'this_week')
                ->has('plans.data', 1)
                ->where('plans.data.0.plan_number', 'PP-0088')
                ->where('plans.data.0.order_number', $order->order_number)
                ->where('plans.data.0.customer_name', $customer->name)
                ->missing('plans.data.0.catering_order')
            );
        }
    }

    public function test_monitoring_filters_by_status(): void
    {
        $today = Carbon::today();

        ProductionPlan::create([
            'plan_number' => 'PP-'.$today->format('Ymd').'-0101',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $this->produksi->id,
        ]);

        $planCompleted = ProductionPlan::create([
            'plan_number' => 'PP-'.$today->format('Ymd').'-0102',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);

        $response = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', [
            'period' => 'today',
            'status' => 'completed',
        ]));

        $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('currentStatus', 'completed')
            ->has('plans.data', 1)
            ->where('plans.data.0.plan_number', $planCompleted->plan_number)
            ->where('scheduledBatchCount', 1)
        );
    }

    public function test_monitoring_displays_material_usage_efficiency_variance(): void
    {
        $today = Carbon::today();

        $plan = ProductionPlan::create([
            'plan_number' => 'PP-'.$today->format('Ymd').'-0201',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);

        $ingredient = Ingredient::factory()->create(['name' => 'Beras Pandan Wangi']);

        // Planned 10 kg, actual 9.5 kg => -0.5 kg (hemat)
        ProductionMaterialUsage::create([
            'production_plan_id' => $plan->id,
            'ingredient_id' => $ingredient->id,
            'planned_quantity' => 10.0,
            'actual_quantity' => 9.5,
            'difference_quantity' => -0.5,
            'needs_review' => true,
            'unit' => 'kg',
            'recorded_by' => $this->produksi->id,
        ]);

        $response = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'today']));

        $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('materialVariance', -0.5)
            ->where('totalPlannedMaterial', 10)
            ->where('totalActualMaterial', 9.5)
            ->where('plans.data.0.material_variance', -0.5)
            ->where('plans.data.0.usages_count', 1)
            ->where('plans.data.0.needs_review', true)
        );
    }

    public function test_active_batch_count_respects_selected_period_filter(): void
    {
        $today = Carbon::today();
        $pastDate = $today->copy()->subDays(10);

        ProductionPlan::create([
            'plan_number' => 'PP-'.$today->format('Ymd').'-0301',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);

        ProductionPlan::create([
            'plan_number' => 'PP-'.$pastDate->format('Ymd').'-0302',
            'plan_date' => $pastDate,
            'production_date' => $pastDate,
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $this->produksi->id,
        ]);

        $responseToday = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'today']));
        $responseToday->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('activeBatchCount', 0)
            ->where('completedBatchCount', 1)
        );

        $responseAll = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'all']));
        $responseAll->assertOk()->assertInertia(fn (Assert $page): Assert => $page->where('activeBatchCount', 1));
    }

    public function test_owner_dashboard_and_monitoring_today_include_plans_realized_today_for_future_schedule(): void
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::today($timezone);
        $futureDate = $today->copy()->addDays(3);

        $product = Product::factory()->create(['name' => 'Paket Kotak Realisasi Hari Ini']);

        // Rencana A: dijadwalkan hari ini (target 20, realisasi 10 hari ini => efisiensi jadwal hari ini 50%)
        $todayPlan = ProductionPlan::create([
            'plan_number' => 'PLN-'.$today->format('Ymd').'-0400',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $this->produksi->id,
        ]);
        $todayDetail = ProductionPlanDetail::create([
            'production_plan_id' => $todayPlan->id,
            'product_id' => $product->id,
            'planned_quantity' => 20,
        ]);
        Production::create([
            'production_number' => 'PRD-'.$today->format('Ymd').'-0400',
            'production_plan_detail_id' => $todayDetail->id,
            'created_by' => $this->produksi->id,
            'production_date' => $today,
            'actual_quantity' => 10,
            'status' => 'in_progress',
        ]);

        // Rencana B: dijadwalkan +3 hari (target 50), dimasak lebih awal hari ini sebanyak 15 porsi
        $futurePlan = ProductionPlan::create([
            'plan_number' => 'PLN-'.$today->format('Ymd').'-0401',
            'plan_date' => $today,
            'production_date' => $futureDate,
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);
        $futureDetail = ProductionPlanDetail::create([
            'production_plan_id' => $futurePlan->id,
            'product_id' => $product->id,
            'planned_quantity' => 50,
        ]);
        Production::create([
            'production_number' => 'PRD-'.$today->format('Ymd').'-0401',
            'production_plan_detail_id' => $futureDetail->id,
            'created_by' => $this->produksi->id,
            'production_date' => $today,
            'actual_quantity' => 15,
            'status' => 'completed',
        ]);

        // Target hari ini tetap 20 (bukan 70), realisasi jadwal = 10/20 (50%), total masak hari ini = 25 (+15 awal)
        $dashboard = $this->actingAs($this->owner)->get(route('owner.dashboard', ['periode' => 'today']));
        $dashboard->assertOk()
            ->assertSee('Pencapaian 50% dari target 20 porsi (+15 porsi realisasi awal)');

        $monitoring = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'today']));
        $monitoring->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('plans.data.0.plan_number', $futurePlan->plan_number)
            ->where('plans.data.1.plan_number', $todayPlan->plan_number)
            ->where('totalPlannedPortions', 20)
            ->where('scheduledActualPortions', 10)
            ->where('totalActualPortions', 25)
            ->where('earlyRealizedPortions', 15)
            ->where('overallEfficiencyRate', 50)
            ->where('activeBatchCount', 1)
            ->where('completedBatchCount', 1)
        );
    }

    public function test_today_headline_matches_scheduled_progress_when_plan_was_realized_earlier(): void
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::today($timezone);
        $yesterday = $today->copy()->subDay();

        $product = Product::factory()->create(['name' => 'Menu Jadwal Hari Ini Dimasak Kemarin']);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-'.$today->format('Ymd').'-0501',
            'plan_date' => $yesterday,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);

        $detail = ProductionPlanDetail::create([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 10,
        ]);

        Production::create([
            'production_number' => 'PRD-'.$yesterday->format('Ymd').'-0501',
            'production_plan_detail_id' => $detail->id,
            'created_by' => $this->produksi->id,
            'production_date' => $yesterday,
            'actual_quantity' => 10,
            'status' => 'completed',
        ]);

        $monitoring = $this->actingAs($this->owner)->get(route('owner.production-monitoring.index', ['period' => 'today']));
        $monitoring->assertOk()->assertInertia(fn (Assert $page): Assert => $page
            ->where('scheduledActualPortions', 10)
            ->where('totalPlannedPortions', 10)
            ->where('overallEfficiencyRate', 100)
        );
    }
}
