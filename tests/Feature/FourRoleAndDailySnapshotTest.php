<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DailyOperationalSnapshot;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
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
                ->missing('summary.is_cost_complete')
                ->missing('summary.period_purchases_total')
                ->missing('summary.purchases_missing_price_count')
                ->where('timeReconciliation', null)
                ->where('ownerReport', null)
                ->where('expenses', [])
            );

        // 3. Admin Operasional tetap boleh akses operasional harian
        $this->actingAs($admin)->get(route('order-intakes.index'))->assertOk();
        $this->actingAs($admin)->get(route('shopping-list.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.price-periods.index'))->assertOk();
        $this->actingAs($admin)->get(route('monthly-invoices.index'))->assertOk();

        // 4. Super Admin boleh akses seluruh rute pemilik & melihat laba di Dashboard
        $this->actingAs($superAdmin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('admin.margin.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('transaction-history.index'))->assertOk();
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

        // 5. Gudang: 403 di PO Masuk, Harga Jual, Invoice, Manajemen Akun, Margin, Riwayat Transaksi
        $this->actingAs($gudang)->get(route('order-intakes.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.price-periods.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('transaction-history.index'))->assertForbidden();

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
}
