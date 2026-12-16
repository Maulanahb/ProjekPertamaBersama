<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\ProductionPlanStatus;
use App\Models\CateringOrder;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\GudangDashboardService;
use App\Services\OwnerDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DashboardServicesExtractionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_shows_todays_workflow_and_limits_recent_activity_per_source_and_globally(): void
    {
        $this->travelTo(now()->setDate(2026, 6, 17)->setTime(10, 0));
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->createPlan($admin, '2026-06-17', 40, 30);
        $this->createPlan($admin, '2026-06-16', 90);
        Ingredient::factory()->lowStock(10)->create();
        Ingredient::factory()->sufficientStock()->create();
        CateringOrder::factory()->create(['created_by' => $admin->id, 'delivery_date' => '2026-06-17']);
        $this->createReceipt($admin, 'RC-01', MaterialReceiptStatus::Confirmed);
        $this->createReceipt($admin, 'RC-02', MaterialReceiptStatus::PendingConfirmation);
        for ($minute = 1; $minute <= 6; $minute++) {
            $this->travel(1)->minutes();
            $request = MaterialRequest::factory()->create(['requested_by' => $admin->id]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = app(AdminDashboardService::class)->build(now()->toImmutable());
        $this->assertQueryBudget('admin', 6);

        $this->assertSame(['1', '40', '1', '8'], array_column($data['metrics'], 'value'));
        $this->assertSame(['1', '1', '6', '1', '30'], array_column($data['flow'], 'value'));
        $this->assertSame([null, 100, 0, null, 75], array_column($data['flow'], 'progress'));
        $this->assertSame([0, 1, 6, 0, 1, 0], array_column($data['actions'], 'count'));
        $this->assertSame([75, 50, 100], array_column(array_column($data['divisions'], 'bar'), 'pct'));
        $this->assertCount(8, $data['feed']);
        $this->assertSame('Permintaan bahan #'.$request->id, $data['feed']->first()['text']);
        $this->assertCount(5, $data['feed']->filter(fn (array $item): bool => str_starts_with($item['text'], 'Permintaan bahan #')));
        $this->assertInertiaEndpointRespectsBudget(route('admin.dashboard'), 'Dashboards/Admin', 6, 'Target 40 porsi');
    }

    #[TestWith(['today', 40, 2, 7])]
    #[TestWith(['7', 60, 3, 7])]
    #[TestWith(['month', 70, 4, 17])]
    #[TestWith(['invalid', 40, 2, 7])]
    public function test_owner_uses_calendar_periods_and_separates_plan_statuses_from_targets(
        string $period, int $target, int $planCount, int $days,
    ): void {
        $this->travelTo(now()->setDate(2026, 6, 17)->setTime(10, 0));
        $owner = User::factory()->owner()->create();
        $this->actingAs($owner);
        $this->createPlan($owner, '2026-06-17', 40, 30);
        $this->createPlan($owner, '2026-06-15', 20);
        $this->createPlan($owner, '2026-06-01', 10);
        $this->createPlan($owner, '2026-05-31', 99);
        $this->createPlan($owner, '2026-06-17', 100, status: ProductionPlanStatus::Cancelled);
        Ingredient::factory()->lowStock()->count(6)->create();
        Ingredient::factory()->sufficientStock()->count(2)->create();
        PurchaseOrder::factory()->ordered()->create(['created_by' => $owner->id, 'order_date' => '2026-06-17']);
        PurchaseOrder::factory()->cancelled()->create(['created_by' => $owner->id, 'order_date' => '2026-06-17']);
        $this->createReceipt($owner, 'RC-01', MaterialReceiptStatus::Confirmed);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = app(OwnerDashboardService::class)->build($period, now()->toImmutable());
        $this->assertQueryBudget('owner-'.$period, $period === 'month' ? 14 : 17);

        $this->assertSame($period === 'invalid' ? 'today' : $period, $data['periode']);
        $this->assertSame($target, $data['target']);
        $this->assertSame($target, $data['menuSum']);
        $this->assertSame(30, $data['actual']);
        $this->assertSame($planCount, $data['planTotal']);
        $this->assertSame(1, $data['statusCounts']['cancelled']);
        $this->assertCount($days, $data['trend']);
        $this->assertSame(['label' => '17 Jun', 'target' => 40, 'actual' => 30], $data['trend'][$days - 1]);
        $this->assertSame(['30', '0', '1', '25%'], array_column($data['metrics'], 'value'));
        $this->assertSame('1', $data['divisions'][2]['tiles'][2][1]);
        $this->assertCount(5, $data['lowStockItems']);
        $this->assertInertiaEndpointRespectsBudget(
            route('owner.dashboard', ['periode' => $period]),
            'Dashboards/Owner',
            $period === 'month' ? 14 : 17,
            '1 purchase order pada periode ini'
        );
    }

    public function test_owner_groups_remaining_menus_after_the_four_largest(): void
    {
        $owner = User::factory()->owner()->create();
        foreach ([5, 3, 6, 2, 4, 1] as $quantity) {
            $this->createPlan($owner, '2026-06-17', $quantity);
        }

        $data = app(OwnerDashboardService::class)->build('today', now()->setDate(2026, 6, 17));

        $this->assertSame([6, 5, 4, 3, 3], $data['menuRows']->pluck('qty')->all());
        $this->assertSame('Menu lainnya', $data['menuRows']->last()['name']);
        $this->assertSame(21, $data['menuSum']);
    }

    public function test_gudang_limits_lists_but_counts_all_critical_stock_and_classifies_the_last_seven_days(): void
    {
        $this->travelTo(now()->setDate(2026, 6, 17)->setTime(10, 0));
        $staff = User::factory()->gudang()->create();
        $this->actingAs($staff);
        $requester = User::factory()->produksi()->create(['name' => 'Dapur Pagi']);
        $plan = $this->createPlan($requester, '2026-06-17', 10);
        $supplier = Supplier::factory()->create(['name' => 'Pasar Pagi']);
        $ingredient = Ingredient::factory()->outOfStock()->create();
        Ingredient::factory()->lowStock(10)->count(8)->create();
        Ingredient::factory()->sufficientStock()->create();
        Ingredient::factory()->inactive()->outOfStock()->create();

        foreach (range(1, 7) as $index) {
            MaterialRequest::factory()->create(['requested_by' => $requester->id, 'production_plan_id' => $plan->id]);
            $order = PurchaseOrder::factory()->ordered()->create([
                'order_number' => 'PO-'.$index, 'created_by' => $staff->id, 'vendor_id' => $supplier->id,
            ]);
            $this->createReceipt($staff, 'RC-'.$index, MaterialReceiptStatus::PendingConfirmation, $order);
        }
        $this->createReceipt($staff, 'RC-08', MaterialReceiptStatus::Confirmed);
        foreach ([
            [7, 'in', 100], [6, 'receipt', 1], [5, 'in', 2], [4, 'out', 3], [3, 'usage', 4],
            [0, 'stock_in', 2.234], [0, 'masuk', 3], [0, 'production', -2], [0, 'adjustment', 50],
        ] as [$daysAgo, $type, $quantity]) {
            $date = now()->subDays($daysAgo);
            $transaction = new IngredientStockTransaction([
                'ingredient_id' => $ingredient->id, 'created_by' => $staff->id,
                'transaction_type' => $type, 'quantity' => $quantity, 'transaction_date' => $date,
            ]);
            $transaction->created_at = $date;
            $transaction->save();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = app(GudangDashboardService::class)->build(now()->toImmutable());
        $this->assertQueryBudget('gudang', 15);

        $this->assertSame(['safe' => 1, 'low' => 8, 'out' => 1], $data['stockSummary']);
        $this->assertSame(9, $data['criticalCount']);
        $this->assertSame(['10', '7', '7', '9'], array_column($data['metrics'], 'value'));
        $this->assertCount(8, $data['lowStockItems']);
        $this->assertSame($ingredient->id, $data['lowStockItems']->first()->id);
        $this->assertSame([1.0, 2.0, 0.0, 0.0, 0.0, 0.0, 5.23], array_column($data['flowChart'], 'in'));
        $this->assertSame([0.0, 0.0, 3.0, 4.0, 0.0, 0.0, 2.0], array_column($data['flowChart'], 'out'));
        $this->assertCount(8, $data['recentTransactions']);
        $this->assertCount(5, $data['pendingRequests']);
        $this->assertCount(5, $data['incomingOrders']);
        $this->assertCount(6, $data['pendingReceipts']);
        $this->assertSame(1, $data['todayReceiptCount']);
        $this->assertInertiaEndpointRespectsBudget(route('gudang.dashboard'), 'Dashboards/Gudang', 15, 'Dapur Pagi', 'Pasar Pagi', 'PO-7');
    }

    public function test_role_dashboards_render_inertia_components_with_serialized_props(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->owner()->create();
        $gudang = User::factory()->gudang()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Dashboards/Admin')
                ->has('metrics', 4)
                ->has('flow', 5)
                ->has('divisions', 3)
                ->has('actions')
                ->has('feed')
            );

        $this->actingAs($owner)->get(route('owner.dashboard', ['periode' => 'month']))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Dashboards/Owner')
                ->where('periode', 'month')
                ->has('metrics', 4)
                ->has('divisions', 3)
                ->has('trend')
            );

        $this->actingAs($gudang)->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('Dashboards/Gudang')
                ->has('metrics', 4)
                ->has('flowChart', 7)
                ->has('stockSummary')
            );
    }

    private function createPlan(
        User $creator, string $date, int $target, int $actual = 0, ProductionPlanStatus $status = ProductionPlanStatus::Completed,
    ): ProductionPlan {
        $product = Product::factory()->create();
        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-'.$product->id, 'created_by' => $creator->id,
            'plan_date' => $date, 'production_date' => $date, 'status' => $status,
        ]);
        $detail = $plan->details()->create(['product_id' => $product->id, 'planned_quantity' => $target]);
        if ($actual > 0) {
            Production::create([
                'production_number' => 'PRD-'.$detail->id, 'production_plan_detail_id' => $detail->id,
                'created_by' => $creator->id, 'production_date' => $date, 'actual_quantity' => $actual, 'status' => 'completed',
            ]);
        }

        return $plan;
    }

    private function createReceipt(User $staff, string $number, MaterialReceiptStatus $status, ?PurchaseOrder $order = null): void
    {
        MaterialReceipt::create([
            'receipt_number' => $number, 'received_by' => $staff->id, 'receipt_date' => now()->toDateString(),
            'purchase_order_id' => $order?->id, 'supplier_id' => $order?->vendor_id ?? Supplier::factory()->create()->id,
            'status' => $status->value,
        ]);
    }

    private function assertQueryBudget(string $name, int $limit): void
    {
        DB::disableQueryLog();
        $count = count(DB::getQueryLog());
        $this->assertLessThanOrEqual($limit, $count, $name);
    }

    private function assertInertiaEndpointRespectsBudget(string $url, string $component, int $limit, string ...$expected): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get($url);
        } finally {
            DB::disableQueryLog();
        }

        $response->assertOk()->assertInertia(fn (Assert $page): Assert => $page->component($component));
        $this->assertLessThanOrEqual($limit, count(DB::getQueryLog()), $component);

        $serialized = json_encode($response->inertiaProps(), JSON_UNESCAPED_UNICODE) ?: '';
        foreach ($expected as $text) {
            $this->assertStringContainsString($text, $serialized);
        }
    }
}
