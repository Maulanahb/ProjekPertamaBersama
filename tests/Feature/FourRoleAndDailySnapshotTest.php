<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DailyOperationalSnapshot;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\DailySnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FourRoleAndDailySnapshotTest extends TestCase
{
    use RefreshDatabase;

    public function test_four_role_boundary_isolates_super_admin_admin_gudang_and_customer(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Pak Iwan']);
        $admin = User::factory()->admin()->create(['name' => 'Admin Operasional']);
        $gudang = User::factory()->gudang()->create(['name' => 'Staf Gudang']);
        $rs = Customer::factory()->create(['name' => 'RS Hermina Pasuruan', 'nota_code' => 'HPSN', 'is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create();

        $ingredient = Ingredient::factory()->create([
            'name' => 'Daging Sapi',
            'unit' => 'kg',
            'standard_price' => 110000,
            'selling_price' => 130000,
            'current_stock' => 15,
            'is_active' => true,
        ]);

        $draftPeriodId = DB::table('price_periods')->insertGetId([
            'customer_id' => $rs->id,
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'prices' => json_encode([
                $ingredient->id => ['name' => $ingredient->name, 'unit' => 'kg', 'price' => 130000],
            ], JSON_THROW_ON_ERROR),
            'published_at' => null,
            'created_by' => $superAdmin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoice = MonthlyInvoice::create([
            'invoice_number' => 'INV-TEST-4ROLE',
            'customer_id' => $rs->id,
            'billing_period' => now()->format('Y-m'),
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(30)->toDateString(),
            'status' => 'sent',
            'nota_count' => 1,
            'nota_subtotal' => 130000,
            'adjustment_amount' => 0,
            'total_amount' => 130000,
            'created_by' => $superAdmin->id,
        ]);

        // 1. Admin Operasional: 403 pada rute khusus Super Admin (Pemilik)
        $this->actingAs($admin)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('transaction-history.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('admin.expenses.store'), [
            'expense_date' => today()->toDateString(),
            'category' => 'transport',
            'description' => 'BBM',
            'amount' => 50000,
        ])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.price-periods.publish', $draftPeriodId))->assertForbidden();
        $this->actingAs($admin)->post(route('monthly-invoices.mark-paid', $invoice), [
            'paid_date' => today()->toDateString(),
            'paid_amount' => 130000,
        ])->assertForbidden();

        // 2. Admin Operasional di Dashboard: bebas data laba/HPP/margin/biaya lain, namun omzet & piutang tampil
        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasAdmin')
                ->where('canViewProfit', false)
                ->has('summary.total_revenue')
                ->missing('summary.net_profit')
                ->missing('summary.gross_profit')
                ->missing('summary.total_cogs')
                ->missing('summary.total_expenses')
                ->where('marketTrendAnalytics', [])
                ->missing('summary.period_purchases_total')
                ->missing('summary.period_received_total')
                ->missing('summary.period_purchase_difference')
                ->missing('summary.purchases_missing_price_count')
                ->missing('summary.purchases_fallback_receipt_date_count')
                ->missing('summary.is_cost_complete')
                ->has('timeReconciliation', fn (Assert $time) => $time
                    ->has('period_start')->has('period_end')
                    ->has('cash_in_total')->has('cash_in_count')
                    ->has('period_end_receivables_total')->has('period_end_receivables_count')
                )
                ->where('ownerReport', null)
                ->where('expenses', [])
            );

        // 1b. Admin Operasional: 403 pada seluruh rute Gudang & Pengadaan Vendor (termasuk catat pembelian, quick add vendor, AI nota, referensi beli, dan laporan persediaan)
        $this->actingAs($admin)->get(route('gudang.dashboard'))->assertForbidden();
        $this->actingAs($admin)->get(route('shopping-list.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('material-receipts.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('material-receipts.create'))->assertForbidden();
        $this->actingAs($admin)->post(route('material-receipts.store'), [])->assertForbidden();
        $this->actingAs($admin)->postJson(route('material-receipts.vendors.store'), ['name' => 'Vendor X'])->assertForbidden();
        $this->actingAs($admin)->postJson(route('material-receipts.interpret'), ['raw_text' => 'Beras 1kg'])->assertForbidden();
        $this->actingAs($admin)->getJson(route('admin.price-periods.purchase-reference'))->assertForbidden();
        $this->actingAs($admin)->get(route('stock-cards.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('stock-adjustments.create'))->assertForbidden();
        $this->actingAs($admin)->get(route('purchase-orders.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('purchase-orders.create'))->assertForbidden();
        $this->actingAs($admin)->get(route('suppliers.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('reports.inventory'))->assertForbidden();
        $this->actingAs($admin)->get(route('reports.stock-cards'))->assertForbidden();
        $this->actingAs($admin)->get(route('reports.material-receipts'))->assertForbidden();
        $this->actingAs($admin)->get(route('reports.purchase-orders'))->assertForbidden();
        $this->actingAs($admin)->get(route('reports.suppliers'))->assertForbidden();
        $this->actingAs($admin)->get(route('export.data', ['module' => 'suppliers', 'format' => 'csv']))->assertForbidden();

        // Admin Operasional tidak menerima laporan gudang di hub laporan, tidak menerima antrean gudang di flow counts, dan tidak menerima metrik gudang di dashboard
        $this->actingAs($admin)->get(route('reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('reports', fn ($reports): bool => collect($reports)->pluck('routeName')->all() === ['reports.supply-orders'])
            );
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('fulfillmentAnalytics', null)
                ->missing('summary.overdue_orders_count')
                ->missing('summary.today_shopping_orders_count')
                ->missing('summary.active_fulfillment_count')
                ->where('adminFlowCounts.belanja', 0)
                ->where('adminFlowCounts.timbang', 0)
            );

        // 3. Admin Operasional tetap boleh akses operasional RS (Pesanan, Nota, Invoice, Harga Jual, Katalog, RS, Laporan RS)
        $this->actingAs($admin)->get(route('order-intakes.index'))->assertOk();
        $this->actingAs($admin)->get(route('supply-orders.index', ['tab' => 'nota']))->assertOk();
        $this->actingAs($admin)->get(route('admin.price-periods.index'))->assertOk();
        $this->actingAs($admin)->get(route('monthly-invoices.index'))->assertOk();
        $this->actingAs($admin)->get(route('ingredients.index'))->assertOk();
        $this->actingAs($admin)->get(route('customers.index'))->assertOk();
        $this->actingAs($admin)->get(route('reports.index'))->assertOk();

        // 4. Super Admin boleh akses seluruh rute pemilik, gudang & pengadaan, serta melihat laba di Dashboard
        $this->actingAs($superAdmin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.margin.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('transaction-history.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('shopping-list.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('material-receipts.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('purchase-orders.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('suppliers.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('stock-cards.index'))->assertOk();
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasAdmin')
                ->where('canViewProfit', true)
                ->has('summary.total_revenue')
                ->has('summary.total_expenses')
                ->has('dailyTrend.points')
            );

        // 5. Gudang: 403 di PO Masuk, Harga Jual, Invoice, Manajemen Akun, Margin, Riwayat Transaksi; akses sidebar ringkas Stok & Kartu Stok
        $this->actingAs($gudang)->get(route('order-intakes.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.price-periods.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('transaction-history.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('ingredients.index'))->assertOk();
        $this->actingAs($gudang)->get(route('stock-cards.index'))->assertOk();
        $this->actingAs($gudang)->get(route('material-receipts.index'))->assertOk();

        // 6. Customer tetap terisolasi penuh
        $this->actingAs($customerUser)->get(route('shopping-list.index'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('gudang.dashboard'))->assertForbidden();
    }

    public function test_gudang_can_input_market_price_and_complete_packing_while_free_of_selling_prices(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Hermina Malang', 'nota_code' => 'HTKP', 'is_active' => true]);

        $ayam = Ingredient::factory()->create([
            'name' => 'Ayam Fillet',
            'unit' => 'kg',
            'standard_price' => 34000,
            'selling_price' => 45000,
            'current_stock' => 5,
            'is_active' => true,
        ]);

        $order = SupplyOrder::create([
            'order_number' => 'PO-GDG-001',
            'nota_number' => 'NT-GDG-001',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->toDateString(),
            'status' => 'confirmed',
            'total_sell_amount' => 900000,
            'created_by' => $superAdmin->id,
            'confirmed_by' => $superAdmin->id,
            'confirmed_at' => now(),
        ]);

        $orderItem = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'quantity' => 20,
            'unit' => 'kg',
            'unit_sell_price' => 45000,
            'subtotal_sell' => 900000,
        ]);

        // 1. Dashboard Gudang mendukung filter RS & menampilkan peruntukan
        $this->actingAs($gudang)
            ->get(route('gudang.dashboard', ['customer_id' => $rs->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasGudang')
                ->where('selectedCustomerId', (string) $rs->id)
                ->where('fulfillmentQueue.0.nota_category', 'Pasien')
                ->missing('fulfillmentQueue.0.total_sell_amount')
            );

        // 2. Belanja & Packing untuk Gudang: canInputMarketPrice=true, admin=false, bebas harga jual
        $this->actingAs($gudang)
            ->get(route('shopping-list.index', ['customer_id' => $rs->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ShoppingList/Index')
                ->where('admin', false)
                ->where('canInputMarketPrice', true)
                ->missing('rows.0.lines.0.unit_sell_price')
            );

        // 3. Detail SupplyOrder untuk Gudang: ZERO unit_sell_price, ZERO total_sell_amount, ZERO margin_amount
        $this->actingAs($gudang)
            ->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SupplyOrders/Show')
                ->where('canViewFinancials', false)
                ->missing('order.total_sell_amount')
                ->missing('order.margin_amount')
                ->missing('order.items.0.unit_sell_price')
            );

        // 4. Gudang boleh memanggil AI parser nota pembelian
        $this->actingAs($gudang)
            ->postJson(route('material-receipts.interpret'), [
                'raw_text' => 'Ayam Fillet 21 kg @Rp36.000/kg',
            ])
            ->assertOk()
            ->assertJsonStructure(['items']);

        // 5. Gudang menyelesaikan Belanja & Packing (beli 21 kg @Rp36.000, kirim 20 kg, sisa 1 kg masuk stok)
        $this->actingAs($gudang)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'finalize',
                'post_action' => 'save',
                'version' => 1,
                'submission_id' => 'gdg-pack-001',
                'purchase_date' => today()->toDateString(),
                'realization_date' => today()->toDateString(),
                'weight_confirmed' => true,
                'items' => [
                    [
                        'id' => $orderItem->id,
                        'bought_quantity' => 21,
                        'delivered_quantity' => 20,
                        'unit_buy_price' => 36000,
                        'remainder_action' => 'stock',
                    ],
                ],
            ])
            ->assertRedirect();

        $order->refresh();
        $ayam->refresh();
        $this->assertSame('delivered', $order->status);
        // Stok awal 5 + beli 21 - kirim 20 = 6 kg
        $this->assertEqualsWithDelta(6.0, (float) $ayam->current_stock, 0.01);
        // Harga beli tercatat ke average_unit_cost dan terkunci di unit_cost_snapshot
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $ayam->id,
            'unit_price' => 36000,
        ]);
    }

    public function test_only_owner_sees_costs_in_orders_and_intake_review(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $item = Ingredient::factory()->create(['name' => 'Bayam', 'unit' => 'kg', 'standard_price' => 8000, 'selling_price' => 12000, 'is_active' => true]);
        $intake = OrderIntake::create([
            'customer_id' => $customer->id, 'uploaded_by' => $admin->id, 'source_type' => 'manual',
            'status' => 'needs_review', 'parsed_payload' => ['items' => [['raw_name' => 'Bayam', 'quantity' => 1, 'unit' => 'kg']]],
        ]);
        $order = SupplyOrder::create([
            'order_number' => 'PO-MARGIN-1', 'customer_id' => $customer->id, 'created_by' => $admin->id,
            'source_type' => 'manual', 'order_date' => today(), 'delivery_date' => today(), 'status' => 'confirmed',
            'total_sell_amount' => 12000, 'total_cost_amount' => 8000,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order->id, 'ingredient_id' => $item->id, 'raw_item_name' => 'Bayam',
            'quantity' => 1, 'unit' => 'kg', 'unit_sell_price' => 12000, 'subtotal_sell' => 12000,
            'unit_cost_price' => 8000, 'unit_cost_snapshot' => 8000, 'subtotal_cost' => 8000, 'is_cost_complete' => true,
        ]);

        $this->actingAs($admin)->get(route('supply-orders.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canViewMargin', false)->where('orders.0.total_sell_amount', 12000)
            ->missing('orders.0.margin_amount')->missing('orders.0.total_cost_amount')->missing('orders.0.is_cost_complete'));
        $this->get(route('supply-orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canViewMargin', false)->where('order.total_sell_amount', 12000)
            ->where('order.items.0.unit_sell_price', 12000)->where('order.items.0.subtotal_sell', 12000)
            ->missing('order.margin_amount')->missing('order.total_cost_amount')->missing('order.is_cost_complete')
            ->missing('order.items.0.unit_cost_price')->missing('order.items.0.subtotal_cost')->missing('order.items.0.is_cost_complete'));
        $this->get(route('order-intakes.review', $intake))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canViewMargin', false)->has('matchedItems', 1)->missing('matchedItems.0.cost_price'));

        $this->actingAs($owner)->get(route('supply-orders.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canViewMargin', true)->where('orders.0.margin_amount', 4000)->where('orders.0.total_cost_amount', 8000));
        $this->get(route('supply-orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canViewMargin', true)->where('order.margin_amount', 4000)->where('order.total_cost_amount', 8000)
            ->where('order.items.0.unit_cost_price', 8000)->where('order.items.0.subtotal_cost', 8000));
        $this->get(route('order-intakes.review', $intake))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('canViewMargin', true)->has('matchedItems.0.cost_price'));
    }

    public function test_promotion_selects_one_configured_or_oldest_active_admin(): void
    {
        $inactive = User::factory()->admin()->inactive()->create();
        $first = User::factory()->admin()->create();
        $second = User::factory()->admin()->create();
        $migration = require database_path('migrations/2026_12_28_000002_promote_existing_admins_to_super_admin.php');
        $key = 'PTMAS_SUPER_ADMIN_EMAIL';
        $previous = $_SERVER[$key] ?? null;
        try {
            foreach ([' '.$second->email.' ' => $second, 'unknown@example.test' => $first, '' => $inactive] as $email => $expected) {
                if ($email === '') {
                    User::query()->update(['status' => 'tidak_aktif']);
                }
                $_SERVER[$key] = $email;
                $migration->up();
                $migration->up();
                $this->assertSame([$expected->id], DB::table('users')->where('role', 'super_admin')->pluck('id')->all());
                DB::table('users')->where('id', $expected->id)->update(['role' => 'admin']);
            }
        } finally {
            if ($previous === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $previous;
            }
        }
    }

    public function test_daily_operational_snapshot_captures_idempotently_and_feeds_dashboard_trend(): void
    {
        $this->travelTo('2026-12-15 20:00:00');
        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Hermina Pandanaran', 'nota_code' => 'HPDN', 'is_active' => true]);

        $ayam = Ingredient::factory()->create([
            'name' => 'Dada Ayam',
            'unit' => 'kg',
            'current_stock' => 10,
            'minimum_stock' => 12, // stok kritis
            'average_unit_cost' => 35000,
            'inventory_value' => 350000,
            'is_active' => true,
        ]);

        OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $superAdmin->id,
            'source_type' => 'manual',
            'status' => 'approved',
            'parsed_payload' => ['items' => []],
        ]);

        $order = SupplyOrder::create([
            'order_number' => 'PO-SNAP-001',
            'nota_number' => 'NT-SNAP-001',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-15',
            'delivery_date' => '2026-12-15',
            'realization_date' => '2026-12-15',
            'status' => 'delivered',
            'total_sell_amount' => 500000,
            'total_cost_amount' => 350000,
            'created_by' => $superAdmin->id,
            'delivered_by' => $superAdmin->id,
            'delivered_at' => now(),
        ]);

        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Dada Ayam',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit' => 'kg',
            'unit_sell_price' => 50000,
            'subtotal_sell' => 500000,
            'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000,
            'subtotal_cost' => 350000,
            'is_cost_complete' => true,
        ]);

        OperationalExpense::create([
            'expense_date' => '2026-12-15',
            'category' => 'transport',
            'description' => 'BBM Pengiriman',
            'amount' => 25000,
            'created_by' => $superAdmin->id,
        ]);

        // Jalankan command 2x -> wajib idempoten (tidak menggandakan baris)
        $this->artisan('ptmas:capture-daily-snapshot', ['date' => '2026-12-15'])->assertSuccessful();
        $this->artisan('ptmas:capture-daily-snapshot', ['date' => '2026-12-15'])->assertSuccessful();

        $this->assertSame(1, DailyOperationalSnapshot::whereDate('snapshot_date', '2026-12-15')->where('scope_key', 'global')->count());
        $this->assertSame(1, DailyOperationalSnapshot::whereDate('snapshot_date', '2026-12-15')->where('scope_key', "rs:{$rs->id}")->count());

        $global = DailyOperationalSnapshot::whereDate('snapshot_date', '2026-12-15')->where('scope_key', 'global')->firstOrFail();
        $this->assertEqualsWithDelta(500000.0, (float) $global->revenue_amount, 0.01);
        $this->assertEqualsWithDelta(350000.0, (float) $global->cogs_amount, 0.01);
        $this->assertEqualsWithDelta(150000.0, (float) $global->gross_profit_amount, 0.01);
        $this->assertEqualsWithDelta(25000.0, (float) $global->other_expense_amount, 0.01);
        $this->assertEqualsWithDelta(125000.0, (float) $global->estimated_net_profit, 0.01);
        $this->assertSame(1, $global->nota_final_count);
        $this->assertSame(1, $global->po_incoming_count);
        $this->assertSame(1, $global->low_stock_sku_count);
        $this->assertEqualsWithDelta(350000.0, (float) $global->inventory_value, 0.01);

        // dailyTrendForPeriod menggabungkan tanggal tersnapshot ('snapshot') & tanggal belum tersnapshot ('live')
        $trend = app(DailySnapshotService::class)->dailyTrendForPeriod('2026-12');
        $this->assertSame(1, $trend['snapshot_days_count']);
        $day15 = collect($trend['points'])->firstWhere('date', '2026-12-15');
        $this->assertNotNull($day15);
        $this->assertSame('snapshot', $day15['source']);
        $this->assertEqualsWithDelta(500000.0, (float) $day15['revenue'], 0.01);
        $this->assertEqualsWithDelta(125000.0, (float) $day15['net_profit'], 0.01);
        $this->assertSame(1, $day15['nota_final_count']);
        $this->assertSame(1, $day15['po_incoming_count']);
    }

    public function test_gudang_persediaan_sidebar_tabs_badges_and_admin_warehouse_prop_isolation(): void
    {
        $gudang = User::factory()->gudang()->create();
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);

        $lowSku = Ingredient::factory()->create([
            'name' => 'Wortel Kritis',
            'unit' => 'kg',
            'current_stock' => 2,
            'minimum_stock' => 10,
            'standard_price' => 14000,
            'selling_price' => 19000,
            'is_active' => true,
        ]);

        $vendor = Supplier::factory()->create(['is_active' => true]);
        $pendingReceipt = MaterialReceipt::create([
            'receipt_number' => 'MR-TAB-0001',
            'supplier_id' => $vendor->id,
            'receipt_date' => today()->toDateString(),
            'status' => 'pending_confirmation',
            'created_by' => $gudang->id,
        ]);

        $order = SupplyOrder::create([
            'customer_id' => $rs->id,
            'order_number' => 'SO-ISO-0001',
            'source_type' => 'manual',
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->toDateString(),
            'status' => 'confirmed',
            'total_sell_amount' => 19000,
            'total_cost_amount' => 14000,
        ]);
        $orderItem = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $lowSku->id,
            'raw_item_name' => 'Wortel Kritis',
            'unit' => 'kg',
            'quantity' => 1,
            'unit_sell_price' => 19000,
            'subtotal_sell' => 19000,
            'reserved_quantity' => 1,
        ]);
        $detail = MaterialReceiptDetail::create([
            'material_receipt_id' => $pendingReceipt->id,
            'ingredient_id' => $lowSku->id,
            'quantity' => 1,
            'unit' => 'kg',
            'unit_price' => 14000,
            'condition' => 'baik',
        ]);
        DB::table('receipt_allocations')->insert([
            'material_receipt_detail_id' => $detail->id,
            'supply_order_item_id' => $orderItem->id,
            'quantity' => 1,
            'created_by' => $gudang->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $activeLabels = static function (array $groups): array {
            return collect($groups)
                ->flatMap(fn (array $group): array => $group['items'])
                ->filter(fn (array $item): bool => (bool) ($item['active'] ?? false))
                ->pluck('label')
                ->values()
                ->all();
        };

        // Gudang: hanya satu item sidebar aktif + badge gabungan Persediaan (1 low stock + 1 pending receipt = 2)
        foreach ([
            route('ingredients.index'),
            route('stock-cards.index'),
            route('stock-adjustments.create'),
            route('material-receipts.index'),
            route('material-receipts.show', $pendingReceipt),
        ] as $persediaanUrl) {
            $this->actingAs($gudang)->get($persediaanUrl)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('navigation.groups', fn ($groups): bool => $activeLabels($groups->all()) === ['Persediaan'])
                    ->where('navBadges', fn ($badges): bool => ($badges['ingredients.index'] ?? null) === 1
                        && ($badges['material-receipts.index'] ?? null) === 1
                        && ($badges['persediaan.index'] ?? null) === 2)
                );
        }

        foreach ([
            route('material-receipts.create'),
            route('suppliers.index'),
        ] as $purchaseUrl) {
            $this->actingAs($gudang)->get($purchaseUrl)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('navigation.groups', fn ($groups): bool => $activeLabels($groups->all()) === ['Pembelian Bahan Baku'])
                );
        }

        // Admin Operasional: isolasi penuh pada ingredients (abaikan stock_status & sort=current_stock), export, supply-orders.show, dashboard & navBadges
        $this->actingAs($admin)->get(route('ingredients.index', ['stock_status' => 'low_stock', 'sort' => 'current_stock']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.stock_status', '')
                ->where('filters.sort', 'name')
                ->missing('criticalCount')
                ->missing('ingredients.data.0.current_stock')
                ->missing('ingredients.data.0.minimum_stock')
                ->missing('ingredients.data.0.is_out_of_stock')
                ->missing('ingredients.data.0.is_low_stock')
                ->missing('ingredients.data.0.stock_deficit')
                ->missing('ingredients.data.0.standard_price')
            );

        $csvExport = $this->actingAs($admin)->get(route('export.data', ['module' => 'ingredients', 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Stok Saat Ini', $csvExport);
        $this->assertStringNotContainsString('Stok Minimum', $csvExport);
        $this->assertStringNotContainsString('Harga Beli Pasar', $csvExport);
        $this->assertStringContainsString('Harga Jual Kontrak', $csvExport);
        $this->assertStringNotContainsString('14.000', $csvExport);

        $this->actingAs($admin)->get(route('supply-orders.show', [
            'supplyOrder' => $order,
            'from' => 'material-receipt',
            'receipt_id' => $pendingReceipt->id,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('shoppingListUrl')
                ->where('backUrl', route('supply-orders.index'))
                ->missing('order.items.0.sources')
                ->missing('order.items.0.available_quantity')
                ->missing('order.items.0.reserved_quantity')
                ->where('canFulfill', false)
            );

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('activeOrders', fn ($orders): bool => collect($orders)->every(fn ($row): bool => ! array_key_exists('shopping_url', $row)))
                ->loadDeferredProps('nav-badges', fn (Assert $reload) => $reload
                    ->where('navBadges', fn ($badges): bool => ! isset($badges['ingredients.index'])
                        && ! isset($badges['material-receipts.index'])
                        && ! isset($badges['purchase-orders.index'])
                        && ! isset($badges['shopping-list.index'])
                        && ! isset($badges['supply-orders.index']))
                )
            );
    }
}
