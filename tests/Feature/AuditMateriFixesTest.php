<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuditMateriFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_received_and_cancelled_purchase_orders_cannot_change_status_and_hide_status_form(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $supplier = Supplier::factory()->create();

        $receivedPo = PurchaseOrder::create([
            'order_number' => 'PO-20261212-8001',
            'vendor_id' => $supplier->id,
            'order_date' => '2026-12-12',
            'expected_delivery_date' => '2026-12-13',
            'status' => PurchaseOrderStatus::Received,
            'total_amount' => 50000,
            'created_by' => $admin->id,
        ]);

        $cancelledPo = PurchaseOrder::create([
            'order_number' => 'PO-20261212-8002',
            'vendor_id' => $supplier->id,
            'order_date' => '2026-12-12',
            'expected_delivery_date' => '2026-12-13',
            'status' => PurchaseOrderStatus::Cancelled,
            'total_amount' => 25000,
            'created_by' => $admin->id,
        ]);

        $showReceived = $this->actingAs($admin)->get(route('purchase-orders.show', $receivedPo));
        $showReceived->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('PurchaseOrders/Show')
                ->where('order.status', 'received')
                ->where('order.is_locked', true)
            );
        $this->assertStringContainsString(
            'PO sudah diterima (terkunci)',
            (string) file_get_contents(resource_path('js/Pages/PurchaseOrders/Show.tsx'))
        );

        $revertReceived = $this->actingAs($admin)->patch(route('purchase-orders.update-status', $receivedPo), [
            'status' => PurchaseOrderStatus::Draft->value,
        ]);
        $revertReceived->assertSessionHas('error');
        $this->assertSame(PurchaseOrderStatus::Received, $receivedPo->fresh()->status);

        $revertCancelled = $this->actingAs($admin)->patch(route('purchase-orders.update-status', $cancelledPo), [
            'status' => PurchaseOrderStatus::Ordered->value,
        ]);
        $revertCancelled->assertSessionHas('error');
        $this->assertSame(PurchaseOrderStatus::Cancelled, $cancelledPo->fresh()->status);
    }

    public function test_production_plans_status_counts_reflect_active_search_and_date_filters(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        ProductionPlan::create([
            'plan_number' => 'PLN-20261212-8101',
            'plan_date' => '2026-12-12',
            'production_date' => '2026-12-12',
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $admin->id,
        ]);

        ProductionPlan::create([
            'plan_number' => 'PLN-20261215-8102',
            'plan_date' => '2026-12-12',
            'production_date' => '2026-12-15',
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get(route('production-plans.index', ['search' => '8101']));
        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Index')
                ->where('statusCounts.all', 1)
                ->where('statusCounts.scheduled', 1)
                ->where('statusCounts.completed', 0)
            );
    }

    public function test_production_calendar_has_horizontal_scroll_wrapper_for_mobile(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)->get(route('production-plans.calendar'));
        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Calendar')
            );

        $calendarTsx = (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Calendar.tsx'));
        $this->assertStringContainsString('overflow-x-auto', $calendarTsx);
        $this->assertStringContainsString('min-w-[680px]', $calendarTsx);
    }

    public function test_homepage_seo_keywords_use_kediri_not_malang(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $response->assertDontSee('katering Malang', false);
    }
}
