<?php

namespace Tests\Feature;

use App\Enums\AccountRequestStatus;
use App\Enums\PasswordResetStatus;
use App\Models\AccountRequest;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\PasswordResetRequest;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\NavigationMenuService;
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
        $inactiveCustomer = Customer::factory()->create(['is_active' => false]);
        $portalUser = User::factory()->customer($customer->id)->create();
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);

        $now = now((string) config('app.timezone', 'Asia/Jakarta'));
        $today = $now->toDateString();
        $yesterday = $now->copy()->subDay()->toDateString();
        $tomorrow = $now->copy()->addDay()->toDateString();
        $currentMonth = $now->format('Y-m');
        $lastMonth = $now->copy()->subMonthNoOverflow()->startOfMonth()->addDays(5)->toDateString();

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

        // Overdue confirmed order (yesterday) -> counts in timbang, NOT belanja (default shopping-list is today)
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

        // Today confirmed order (even when fully reserved) -> counts in belanja (1) & timbang
        $todayOrder = SupplyOrder::create([
            'order_number' => 'SO-UX-0002',
            'nota_number' => 'NT-UX-0002',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $todayOrder->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => 'kg',
            'quantity' => 4,
            'reserved_quantity' => 4,
            'unit_sell_price' => 10000,
            'subtotal_sell' => 40000,
        ]);

        // Tomorrow preparing order -> counts in timbang, NOT belanja
        $tomorrowOrder = SupplyOrder::create([
            'order_number' => 'SO-UX-0003',
            'nota_number' => 'NT-UX-0003',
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

        // Delivered today (unbilled, active RS, current month) -> counts in nota & invoice
        SupplyOrder::create([
            'order_number' => 'SO-UX-0004',
            'nota_number' => 'NT-UX-0004',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'delivered',
            'delivered_at' => $today.' 10:00:00',
            'created_by' => $admin->id,
        ]);

        // Delivered today (disputed, active RS) -> counts in nota, NOT invoice
        SupplyOrder::create([
            'order_number' => 'SO-UX-0005',
            'nota_number' => 'NT-UX-0005',
            'customer_id' => $customer->id,
            'source_type' => 'portal',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'delivered',
            'delivered_at' => $today.' 10:30:00',
            'billing_dispute_reason' => 'Selisih berat',
            'created_by' => $admin->id,
        ]);

        // Delivered today (inactive RS) -> counts in nota, NOT invoice
        SupplyOrder::create([
            'order_number' => 'SO-UX-0006',
            'nota_number' => 'NT-UX-0006',
            'customer_id' => $inactiveCustomer->id,
            'source_type' => 'portal',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'delivered',
            'delivered_at' => $today.' 11:00:00',
            'created_by' => $admin->id,
        ]);

        // Delivered last month (unbilled, active RS) -> counts in NEITHER nota NOR current-month invoice
        SupplyOrder::create([
            'order_number' => 'SO-UX-0007',
            'nota_number' => 'NT-UX-0007',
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
                ->where('adminFlowCounts.timbang', 3)
                ->where('adminFlowCounts.nota', 3)
                ->where('adminFlowCounts.invoice', 1)
                ->where('app.operationalPeriod', $currentMonth)
                ->where('navigation.groups.0.items.0.label', 'Dashboard')
                ->where('navigation.groups.1.items.0.label', 'Pesanan RS')
                ->where('navigation.groups.1.items.1.label', 'Belanja & Packing')
                ->where('navigation.groups.1.items.2.label', 'Nota & Invoice')
                ->where('navigation.groups.1.items.2.badgeKey', 'supply-orders.nota')
                ->has('navigation.groups.1.items', 5)
                ->where('navigation.groups.1.items.3.label', 'Harga Jual')
                ->where('navigation.groups.1.items.4.label', 'Katalog Bahan (SKU)')
                ->where('navigation.groups.2.title', 'Inventori')
                ->where('navigation.groups.2.isDropdown', true)
                ->where('navigation.groups.2.items.0.label', 'Beranda Gudang')
                ->where('navigation.groups.2.items.1.label', 'Pembelian & Penerimaan')
                ->where('navigation.groups.2.items.2.label', 'Kartu Stok')
                ->where('navigation.groups.2.items.3.label', 'Pembelian Vendor')
                ->where('navigation.groups.2.items.4.label', 'Pemasok')
                ->where('navigation.groups.2.items.5.label', 'Cetak Laporan')
                ->has('navigation.groups.3.items', 2)
                ->where('navigation.groups.3.items.0.label', 'Riwayat Transaksi')
                ->where('navigation.groups.3.items.1.label', 'Manajemen Akun')
            );

        // Verify clicking each target route returns the exact count shown in adminFlowCounts
        $this->actingAs($admin)
            ->get('/shopping-list')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 1)
                ->where('rows.0.number', 'SO-UX-0002')
                ->where('overdueCount', 1)
            );

        $this->actingAs($admin)
            ->get(route('monthly-invoices.index', ['billing_period' => $currentMonth]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.billing_period', $currentMonth)
                ->where('selection.eligible_count', 1)
            );

        // Admin opening Gudang dashboard activates Gudang & Pengadaan collapsible group
        $this->actingAs($admin)
            ->get('/gudang/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('navigation.groups.0.items.0.active', false)
                ->where('navigation.groups.2.active', true)
                ->where('navigation.groups.2.items.0.active', true)
                ->where('stats.ready_to_fulfill', 3)
                ->where('stats.shopping_today_count', 1)
                ->where('stats.overdue_fulfillment_count', 1)
                ->where('stats.delivered_today', 3)
            );

        // Verify sidebar pending badges expose Nota Harian count for Admin only
        $menuService = app(NavigationMenuService::class);
        AccountRequest::factory()->create(['status' => AccountRequestStatus::Diajukan]);
        PasswordResetRequest::create([
            'user_id' => $gudang->id,
            'email' => $gudang->email,
            'status' => PasswordResetStatus::Diajukan,
        ]);
        foreach (['admin.users.index', 'customers.index', 'admin.account-requests.index', 'admin.password-resets.index'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk()
                ->assertInertia(fn ($page) => $page->where('navigation.groups.3.items.1.active', true));
        }

        $adminBadges = $menuService->pendingBadgesForUser($admin);
        $this->assertSame(2, $adminBadges['admin.users.index']);
        $this->assertSame(1, $adminBadges['order-intakes.index'] ?? null);
        $this->assertSame(1, $adminBadges['shopping-list.index'] ?? null);
        $this->assertSame(3, $adminBadges['supply-orders.index'] ?? null);
        $this->assertSame(3, $adminBadges['supply-orders.nota'] ?? null);
        $this->assertSame(1, $adminBadges['monthly-invoices.index'] ?? null);

        $gudangBadges = $menuService->pendingBadgesForUser($gudang);
        $this->assertArrayNotHasKey('admin.users.index', $gudangBadges);
        $this->assertArrayNotHasKey('supply-orders.nota', $gudangBadges);

        // Role isolation: Gudang and Customer do not receive adminFlowCounts or Admin-only menus
        $this->actingAs($gudang)
            ->get('/gudang/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts', null)
                ->where('navigation.groups', function ($groups): bool {
                    $routes = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('routeName'))->all();

                    return ! in_array('order-intakes.index', $routes, true)
                        && ! in_array('monthly-invoices.index', $routes, true)
                        && ! in_array('purchase-orders.index', $routes, true)
                        && ! in_array('admin.account-requests.index', $routes, true);
                })
            );

        $this->actingAs($portalUser)
            ->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts', null)
                ->where('navigation.groups', function ($groups): bool {
                    $routes = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('routeName'))->all();

                    return ! in_array('order-intakes.index', $routes, true)
                        && ! in_array('monthly-invoices.index', $routes, true)
                        && ! in_array('material-receipts.index', $routes, true);
                })
            );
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

        // Timbang tab: confirmed/preparing (activates Belanja & Packing in Admin sidebar)
        $this->actingAs($admin)
            ->get('/supply-orders?tab=timbang')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'timbang')
                ->where('navigation.groups.1.items.0.active', false)
                ->where('navigation.groups.1.items.1.active', true)
                ->has('orders', 1)
                ->where('orders.0.order_number', 'SO-TAB-0001')
            );

        // Nota tab: delivered today only (Nota & Invoice active, Pesanan RS & Belanja & Packing inactive)
        $this->actingAs($admin)
            ->get('/supply-orders?tab=nota')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'nota')
                ->where('navigation.groups.1.items.0.active', false)
                ->where('navigation.groups.1.items.1.active', false)
                ->where('navigation.groups.1.items.2.active', true)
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
