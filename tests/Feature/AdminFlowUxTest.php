<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminFlowUxTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_flow_counts_menu_and_role_isolation(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = Customer::factory()->create(['is_active' => true]);
        $portalUser = User::factory()->customer($customer->id)->create();
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);

        $today = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
        $yesterday = now((string) config('app.timezone', 'Asia/Jakarta'))->subDay()->toDateString();
        $tomorrow = now((string) config('app.timezone', 'Asia/Jakarta'))->addDay()->toDateString();
        $lastMonth = now((string) config('app.timezone', 'Asia/Jakarta'))->subMonthNoOverflow()->startOfMonth()->addDays(5)->toDateString();

        OrderIntake::create([
            'customer_id' => $customer->id,
            'source_type' => 'text',
            'status' => 'needs_review',
            'uploaded_by' => $admin->id,
        ]);
        OrderIntake::create([
            'customer_id' => $customer->id,
            'source_type' => 'text',
            'status' => 'approved',
            'uploaded_by' => $admin->id,
        ]);

        // Overdue confirmed order with unreserved item -> counts in belanja & timbang
        $overdueOrder = SupplyOrder::create([
            'order_number' => 'SO-UX-0001',
            'nota_number' => 'NT-UX-0001',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $yesterday,
            'delivery_date' => $yesterday,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $overdueOrder->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => 'kg',
            'quantity' => 5,
            'reserved_quantity' => 0,
            'unit_sell_price' => 10000,
            'subtotal_sell' => 50000,
        ]);

        // Tomorrow preparing order -> counts in timbang, NOT belanja (delivery_date > today)
        $tomorrowOrder = SupplyOrder::create([
            'order_number' => 'SO-UX-0002',
            'nota_number' => 'NT-UX-0002',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $today,
            'delivery_date' => $tomorrow,
            'status' => 'preparing',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $tomorrowOrder->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => 'kg',
            'quantity' => 3,
            'reserved_quantity' => 0,
            'unit_sell_price' => 10000,
            'subtotal_sell' => 30000,
        ]);

        // Delivered today (unbilled, current month) -> counts in nota, NOT invoice
        SupplyOrder::create([
            'order_number' => 'SO-UX-0003',
            'nota_number' => 'NT-UX-0003',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'delivered',
            'delivered_at' => $today.' 10:00:00',
            'created_by' => $admin->id,
        ]);

        // Delivered last month (unbilled) -> counts in invoice, NOT nota
        SupplyOrder::create([
            'order_number' => 'SO-UX-0004',
            'nota_number' => 'NT-UX-0004',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $lastMonth,
            'delivery_date' => $lastMonth,
            'status' => 'delivered',
            'delivered_at' => $lastMonth.' 10:00:00',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts.po_masuk', 1)
                ->where('adminFlowCounts.belanja', 1)
                ->where('adminFlowCounts.timbang', 2)
                ->where('adminFlowCounts.nota', 1)
                ->where('adminFlowCounts.invoice', 1)
                ->where('navigation.groups.1.items.0.label', 'PO Masuk')
                ->where('navigation.groups.1.items.1.label', 'Belanja')
                ->where('navigation.groups.1.items.2.label', 'Timbang')
                ->has('navigation.groups.1.items', 4)
                ->where('navigation.groups.1.items.3.label', 'Invoice')
                ->where('navigation.groups.2.items.0.label', 'Harga Jual')
            );

        // Role isolation: Gudang and Customer do not receive adminFlowCounts
        $this->actingAs($gudang)
            ->get('/gudang/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('adminFlowCounts', null));

        $this->actingAs($portalUser)
            ->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('adminFlowCounts', null));
    }

    public function test_shopping_list_and_supply_order_tabs_match_admin_flow_counts(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = Customer::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);

        $today = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
        $yesterday = now((string) config('app.timezone', 'Asia/Jakarta'))->subDay()->toDateString();

        $overdue = SupplyOrder::create([
            'order_number' => 'SO-TAB-0001',
            'nota_number' => 'NT-TAB-0001',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $yesterday,
            'delivery_date' => $yesterday,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $overdue->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => 'kg',
            'quantity' => 2,
            'reserved_quantity' => 0,
            'unit_sell_price' => 10000,
            'subtotal_sell' => 20000,
        ]);

        SupplyOrder::create([
            'order_number' => 'SO-TAB-0002',
            'nota_number' => 'NT-TAB-0002',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'delivered',
            'delivered_at' => $today.' 09:00:00',
            'created_by' => $admin->id,
        ]);

        SupplyOrder::create([
            'order_number' => 'SO-TAB-0003',
            'nota_number' => 'NT-TAB-0003',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $yesterday,
            'delivery_date' => $yesterday,
            'status' => 'delivered',
            'delivered_at' => $yesterday.' 09:00:00',
            'created_by' => $admin->id,
        ]);

        // Admin shopping list defaults to today and reports overdueCount
        $this->actingAs($admin)
            ->get('/shopping-list')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('overdue', false)
                ->where('overdueCount', 1)
                ->has('rows', 0)
            );

        // Overdue view lists overdue orders with customer_id
        $this->actingAs($admin)
            ->get('/shopping-list?overdue=1')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('overdue', true)
                ->has('rows', 1)
                ->where('rows.0.number', 'SO-TAB-0001')
                ->where('rows.0.customer_id', $customer->id)
            );

        // Gudang shopping list defaults to today and also sees overdueCount
        $this->actingAs($gudang)
            ->get('/shopping-list')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('overdue', false)
                ->where('overdueCount', 1)
                ->has('rows', 0)
            );

        // Timbang tab: confirmed/preparing
        $this->actingAs($admin)
            ->get('/supply-orders?tab=timbang')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'timbang')
                ->where('navigation.groups.1.items.0.active', false)
                ->where('navigation.groups.1.items.2.active', true)
                ->has('orders', 1)
                ->where('orders.0.order_number', 'SO-TAB-0001')
            );

        // Nota tab: delivered today only
        $this->actingAs($admin)
            ->get('/supply-orders?tab=nota')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'nota')
                ->where('navigation.groups.1.items.0.active', false)
                ->where('navigation.groups.1.items.2.active', false)
                ->has('orders', 1)
                ->where('orders.0.order_number', 'SO-TAB-0002')
            );

        // Status filter delivered still shows older delivered notas
        $this->actingAs($admin)
            ->get('/supply-orders?status=delivered')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', '')
                ->has('orders', 2)
            );
    }

    public function test_order_intakes_defaults_to_needs_review_and_supports_all_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['is_active' => true]);

        OrderIntake::create([
            'customer_id' => $customer->id,
            'source_type' => 'text',
            'status' => 'needs_review',
            'uploaded_by' => $admin->id,
        ]);
        OrderIntake::create([
            'customer_id' => $customer->id,
            'source_type' => 'text',
            'status' => 'approved',
            'uploaded_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get('/order-intakes')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.status', 'needs_review')
                ->where('navigation.groups.1.items.0.active', true)
                ->has('intakes', 1)
                ->where('intakes.0.status', 'needs_review')
            );

        $this->actingAs($admin)
            ->get('/order-intakes?status=all')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.status', 'all')
                ->has('intakes', 2)
            );
    }
}
