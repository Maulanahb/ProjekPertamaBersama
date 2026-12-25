<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\OrderIntake;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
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

        $supplier = Supplier::factory()->create(['is_active' => true]);
        PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $admin->id,
            'order_number' => 'PO-UX-VEND-01',
            'order_date' => $today,
            'status' => PurchaseOrderStatus::Ordered,
        ]);
        MaterialReceipt::create([
            'receipt_number' => 'RC-UX-0001',
            'supplier_id' => $supplier->id,
            'supplier_name_snapshot' => $supplier->name,
            'received_by' => $admin->id,
            'receipt_date' => $today,
            'status' => MaterialReceiptStatus::PendingConfirmation,
        ]);

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts.po_masuk', 1)
                ->where('adminFlowCounts.belanja', 1)
                ->where('adminFlowCounts.pembelian_vendor', 1)
                ->where('adminFlowCounts.penerimaan', 1)
                ->where('adminFlowCounts.timbang', 3)
                ->where('adminFlowCounts.nota', 3)
                ->where('adminFlowCounts.invoice', 1)
                ->where('app.operationalPeriod', $currentMonth)
                ->where('navigation.isDropdownRole', true)
                ->has('navigation.groups', 6)
                ->where('navigation.groups.0.title', 'Utama')
                ->where('navigation.groups.0.isDropdown', true)
                ->where('navigation.groups.0.defaultOpen', true)
                ->where('navigation.groups.0.items.0.label', 'Beranda & Margin')
                ->where('navigation.groups.0.items.1.label', 'Beranda Gudang')
                ->where('navigation.groups.1.title', 'Pesanan RS')
                ->where('navigation.groups.1.isDropdown', true)
                ->where('navigation.groups.1.defaultOpen', true)
                ->where('navigation.groups.1.items.0.label', 'PO Masuk')
                ->where('navigation.groups.1.items.1.label', 'Daftar Belanja')
                ->has('navigation.groups.1.items', 2)
                ->where('navigation.groups.2.title', 'Gudang & Pengadaan')
                ->where('navigation.groups.2.isDropdown', true)
                ->where('navigation.groups.2.defaultOpen', true)
                ->where('navigation.groups.2.items.0.label', 'Pembelian Vendor')
                ->where('navigation.groups.2.items.1.label', 'Pembelian & Penerimaan')
                ->where('navigation.groups.2.items.2.label', 'Kartu Stok')
                ->where('navigation.groups.2.items.3.label', 'Pemasok')
                ->where('navigation.groups.3.title', 'Pengiriman & Penagihan')
                ->where('navigation.groups.3.isDropdown', true)
                ->where('navigation.groups.3.defaultOpen', true)
                ->where('navigation.groups.3.items.0.label', 'Antrean Timbang')
                ->where('navigation.groups.3.items.1.label', 'Nota Harian')
                ->where('navigation.groups.3.items.1.badgeKey', 'supply-orders.nota')
                ->where('navigation.groups.3.items.2.label', 'Invoice')
                ->where('navigation.groups.3.items.2.href', route('monthly-invoices.index', ['billing_period' => $currentMonth]))
                ->where('navigation.groups.4.title', 'Master Data')
                ->where('navigation.groups.4.isDropdown', true)
                ->where('navigation.groups.4.defaultOpen', false)
                ->where('navigation.groups.4.items.0.label', 'Rumah Sakit (Klien)')
                ->where('navigation.groups.4.items.1.label', 'Katalog Bahan (SKU)')
                ->where('navigation.groups.4.items.2.label', 'Harga Jual')
                ->where('navigation.groups.5.title', 'Akun & Laporan')
                ->where('navigation.groups.5.isDropdown', true)
                ->where('navigation.groups.5.defaultOpen', false)
                ->where('navigation.groups.5.items.0.label', 'Kelola Akun')
                ->where('navigation.groups.5.items.1.label', 'Pengajuan Akun')
                ->where('navigation.groups.5.items.2.label', 'Reset Kata Sandi')
                ->where('navigation.groups.5.items.3.label', 'Cetak Laporan')
            );

        // Verify Admin operational routes (purchase-orders, material-receipts, stock-cards) also receive adminFlowCounts
        foreach (['/purchase-orders', '/material-receipts', '/stock-cards'] as $operationalUrl) {
            $this->actingAs($admin)
                ->get($operationalUrl)
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('adminFlowCounts.pembelian_vendor', 1)
                    ->where('adminFlowCounts.penerimaan', 1)
                    ->where('adminFlowCounts.timbang', 3)
                );
        }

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

        // Admin opening Gudang dashboard activates Beranda Gudang inside Utama
        $this->actingAs($admin)
            ->get('/gudang/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('navigation.groups.0.active', true)
                ->where('navigation.groups.0.items.0.active', false)
                ->where('navigation.groups.0.items.1.active', true)
                ->where('stats.ready_to_fulfill', 3)
                ->where('stats.shopping_today_count', 1)
                ->where('stats.overdue_fulfillment_count', 1)
                ->where('stats.delivered_today', 3)
            );

        // Verify sidebar pending badges expose Nota Harian & Pembelian Vendor counts for Admin only
        $menuService = app(NavigationMenuService::class);
        $adminBadges = $menuService->pendingBadgesForUser($admin);
        $this->assertSame(1, $adminBadges['order-intakes.index'] ?? null);
        $this->assertSame(1, $adminBadges['shopping-list.index'] ?? null);
        $this->assertSame(1, $adminBadges['purchase-orders.index'] ?? null);
        $this->assertSame(1, $adminBadges['material-receipts.index'] ?? null);
        $this->assertSame(3, $adminBadges['supply-orders.index'] ?? null);
        $this->assertSame(3, $adminBadges['supply-orders.nota'] ?? null);
        $this->assertSame(1, $adminBadges['monthly-invoices.index'] ?? null);

        $gudangBadges = $menuService->pendingBadgesForUser($gudang);
        $this->assertSame(1, $gudangBadges['shopping-list.index'] ?? null);
        $this->assertSame(1, $gudangBadges['material-receipts.index'] ?? null);
        $this->assertSame(3, $gudangBadges['supply-orders.index'] ?? null);
        $this->assertArrayNotHasKey('supply-orders.nota', $gudangBadges);
        $this->assertArrayNotHasKey('purchase-orders.index', $gudangBadges);
        $this->assertArrayNotHasKey('order-intakes.index', $gudangBadges);
        $this->assertArrayNotHasKey('monthly-invoices.index', $gudangBadges);

        // Role isolation + uniform dropdowns & exact order for Gudang
        $this->actingAs($gudang)
            ->get('/gudang/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts', null)
                ->where('navigation.isDropdownRole', true)
                ->where('navigation.groups', function ($groups): bool {
                    $allDropdown = collect($groups)->every(fn ($g) => (bool) ($g['isDropdown'] ?? false));
                    $labels = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->values()->all();
                    $routes = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('routeName'))->all();
                    $antreanItem = collect($groups)
                        ->flatMap(fn ($g) => $g['items'])
                        ->firstWhere('label', 'Antrean Timbang');

                    return $allDropdown
                        && $labels === [
                            'Beranda',
                            'Daftar Belanja',
                            'Pembelian & Penerimaan',
                            'Kartu Stok',
                            'Stok Bahan Baku',
                            'Antrean Timbang',
                            'Cetak Laporan',
                        ]
                        && ($antreanItem['href'] ?? null) === route('supply-orders.index', ['tab' => 'timbang'])
                        && ! in_array('order-intakes.index', $routes, true)
                        && ! in_array('monthly-invoices.index', $routes, true)
                        && ! in_array('purchase-orders.index', $routes, true)
                        && ! in_array('admin.account-requests.index', $routes, true);
                })
                ->where('navigation.groups.2.title', 'Laporan')
                ->where('navigation.groups.2.defaultOpen', false)
            );

        // Gudang on operational pages never receives adminFlowCounts
        foreach (['/shopping-list', '/material-receipts', '/stock-cards', '/supply-orders?tab=timbang'] as $gudangOpUrl) {
            $this->actingAs($gudang)
                ->get($gudangOpUrl)
                ->assertOk()
                ->assertInertia(fn ($page) => $page->where('adminFlowCounts', null));
        }

        // Role isolation + uniform dropdown & exact order for Customer
        $this->actingAs($portalUser)
            ->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts', null)
                ->where('navigation.isDropdownRole', true)
                ->where('navigation.groups', function ($groups): bool {
                    $allDropdown = collect($groups)->every(fn ($g) => (bool) ($g['isDropdown'] ?? false));
                    $labels = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->values()->all();
                    $routes = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('routeName'))->all();

                    return $allDropdown
                        && $labels === [
                            'Ringkasan RS',
                            'Daftar Harga Jual',
                            'Kirim Pesanan',
                            'Riwayat & Nota',
                            'Invoice Bulanan',
                        ]
                        && ! in_array('order-intakes.index', $routes, true)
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

        // Timbang tab: confirmed/preparing (Pengiriman & Penagihan -> Timbang active)
        $this->actingAs($admin)
            ->get('/supply-orders?tab=timbang')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'timbang')
                ->where('navigation.groups.1.items.0.active', false)
                ->where('navigation.groups.3.active', true)
                ->where('navigation.groups.3.items.0.active', true)
                ->where('navigation.groups.3.items.1.active', false)
                ->has('orders', 1)
                ->where('orders.0.order_number', 'SO-TAB-0001')
            );

        // Nota tab: delivered today only (Nota Harian active, PO Masuk & Timbang inactive)
        $this->actingAs($admin)
            ->get('/supply-orders?tab=nota')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', 'nota')
                ->where('navigation.groups.1.items.0.active', false)
                ->where('navigation.groups.3.active', true)
                ->where('navigation.groups.3.items.0.active', false)
                ->where('navigation.groups.3.items.1.active', true)
                ->has('orders', 1)
                ->where('orders.0.order_number', 'SO-TAB-0002')
            );

        // Arsip ?status=delivered activates Nota Harian (not Timbang) for Admin, and Antrean Kirim RS for Gudang
        $this->actingAs($admin)
            ->get('/supply-orders?status=delivered')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filters.tab', '')
                ->where('navigation.groups.3.active', true)
                ->where('navigation.groups.3.items.0.active', false)
                ->where('navigation.groups.3.items.1.active', true)
                ->has('orders', 2)
            );

        // Post-finalization detail URL with stale ?tab=timbang on a delivered order still activates Nota Harian for Admin
        $deliveredOrder = SupplyOrder::where('order_number', 'SO-TAB-0002')->firstOrFail();
        $this->actingAs($admin)
            ->get("/supply-orders/{$deliveredOrder->id}?tab=timbang")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('order.status', 'delivered')
                ->where('navigation.groups.3.active', true)
                ->where('navigation.groups.3.items.0.active', false)
                ->where('navigation.groups.3.items.1.active', true)
            );

        // Gudang on delivered detail with ?tab=timbang & Arsip ?status=delivered keeps Antrean Timbang active without adminFlowCounts
        $this->actingAs($gudang)
            ->get("/supply-orders/{$deliveredOrder->id}?tab=timbang")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts', null)
                ->where('navigation.groups.1.active', true)
                ->where('navigation.groups.1.items.4.label', 'Antrean Timbang')
                ->where('navigation.groups.1.items.4.active', true)
            );

        $this->actingAs($gudang)
            ->get('/supply-orders?status=delivered')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('adminFlowCounts', null)
                ->where('navigation.groups.1.active', true)
                ->where('navigation.groups.1.items.4.active', true)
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
