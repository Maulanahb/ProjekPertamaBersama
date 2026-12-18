<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\OperationalExpense;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PtMasMarginAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_margin_dashboard_calculates_net_profit_logs_market_price_updates_and_blocks_other_roles(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $rs = Customer::query()->create(['name' => 'RS Malang', 'email' => 'rs@malang.test', 'city' => 'Malang', 'is_active' => true]);
        $customer = User::factory()->create(['role' => UserRole::Customer, 'customer_id' => $rs->id]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 50,
            'standard_price' => 35000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-MARGIN-01',
            'nota_number' => 'NT-MARGIN-01',
            'customer_id' => $rs->id,
            'source_type' => 'pdf',
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'status' => 'delivered',
            'total_sell_amount' => 425000,
            'total_cost_amount' => 350000,
            'created_by' => $admin->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'ayam dada/paha',
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 42500,
            'unit_cost_price' => 35000,
            'subtotal_sell' => 425000,
            'subtotal_cost' => 350000,
        ]);

        // 1. Gudang & Customer ditolak 403 untuk semua endpoint Margin, Harga Beli Pasar, & Beban Operasional
        $this->actingAs($gudang)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($gudang)->post(route('admin.market-prices.update'), [
            'ingredient_id' => $ayam->id,
            'new_buy_price' => 39000,
        ])->assertForbidden();
        $this->actingAs($gudang)->post(route('admin.expenses.store'), [
            'expense_date' => '2026-12-11',
            'category' => 'manpower',
            'description' => 'Upah harian',
            'amount' => 25000,
        ])->assertForbidden();

        // 2. Admin mencatat beban operasional (manpower 25.000)
        $this->actingAs($admin)->post(route('admin.expenses.store'), [
            'expense_date' => '2026-12-11',
            'category' => 'manpower',
            'description' => 'Tenaga sortir & packing',
            'amount' => 25000,
        ])->assertRedirect();

        $this->assertSame(1, OperationalExpense::query()->count());

        // 3. Admin memperbarui harga beli pasar ayam (35.000 -> 38.000): tercatat di log, TIDAK mengubah order lama
        $this->actingAs($admin)->post(route('admin.market-prices.update'), [
            'ingredient_id' => $ayam->id,
            'new_buy_price' => 38000,
            'reason' => 'Kenaikan harga ayam pasar Gadang',
        ])->assertRedirect();

        $this->assertEquals(38000.0, (float) $ayam->fresh()->standard_price);
        $this->assertEquals(425000.0, (float) $order->fresh()->total_sell_amount);
        $this->assertDatabaseHas('ingredient_price_logs', [
            'ingredient_id' => $ayam->id,
            'price_type' => 'buy_market',
            'old_price' => 35000,
            'new_price' => 38000,
            'changed_by' => $admin->id,
        ]);
        $this->assertSame(1, IngredientPriceLog::query()->count());

        // 4. Dashboard Margin mengembalikan angka profit bersih akurat: 425.000 - 350.000 - 25.000 = 50.000
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasAdmin')
                ->where('summary.total_revenue', 425000)
                ->where('summary.total_cogs', 350000)
                ->where('summary.total_expenses', 25000)
                ->where('summary.gross_profit', 75000)
                ->where('summary.net_profit', 50000)
                ->has('marketTrendAnalytics', 1)
                ->where('marketTrendAnalytics.0.name', 'ayam dada/paha')
                ->where('marketTrendAnalytics.0.current_buy_price', 38000)
                ->has('topItems', 1)
                ->where('topItems.0.total_revenue', 425000)
                ->where('fulfillmentAnalytics.exact_count', 1)
                ->where('fulfillmentAnalytics.short_return_count', 0)
            );
    }

    public function test_bi_analytics_calculates_market_trend_top_items_and_return_discrepancies(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $rsMalang = Customer::query()->create(['name' => 'RS Malang', 'email' => 'bi-a@rs.test', 'city' => 'Malang', 'is_active' => true]);
        $rsBali = Customer::query()->create(['name' => 'RS Bali', 'email' => 'bi-b@rs.test', 'city' => 'Denpasar', 'is_active' => true]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 50,
            'standard_price' => 38000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $sawi = Ingredient::query()->create([
            'name' => 'sawi hijau',
            'category' => 'Sayuran',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 40,
            'standard_price' => 19000,
            'selling_price' => 23500,
            'is_active' => true,
        ]);

        IngredientPriceLog::query()->create([
            'ingredient_id' => $sawi->id,
            'price_type' => 'buy_market',
            'old_price' => 15000,
            'new_price' => 19000,
            'changed_by' => $admin->id,
            'reason' => 'Cuaca hujan',
            'recorded_at' => '2026-12-10 08:00:00',
        ]);

        // Order RS Malang: ayam lebih timbang (+0.5 kg)
        $orderA = SupplyOrder::query()->create([
            'order_number' => 'SO-BI-01',
            'nota_number' => 'NT-BI-01',
            'customer_id' => $rsMalang->id,
            'source_type' => 'pdf',
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'status' => 'delivered',
            'total_sell_amount' => 446250,
            'total_cost_amount' => 399000,
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'ayam dada/paha',
            'unit' => 'kg',
            'quantity' => 10.0,
            'delivered_quantity' => 10.5,
            'unit_sell_price' => 42500,
            'unit_cost_price' => 38000,
            'subtotal_sell' => 446250,
            'subtotal_cost' => 399000,
        ]);

        // Order RS Bali: sawi retur/kurang kirim (-2.0 kg) + ayam tepat
        $orderB = SupplyOrder::query()->create([
            'order_number' => 'SO-BI-02',
            'nota_number' => 'NT-BI-02',
            'customer_id' => $rsBali->id,
            'source_type' => 'excel',
            'order_date' => '2026-12-12',
            'delivery_date' => '2026-12-13',
            'status' => 'delivered',
            'total_sell_amount' => 613000,
            'total_cost_amount' => 532000,
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id,
            'ingredient_id' => $sawi->id,
            'raw_item_name' => 'sawi hijau',
            'unit' => 'kg',
            'quantity' => 10.0,
            'delivered_quantity' => 8.0,
            'unit_sell_price' => 23500,
            'unit_cost_price' => 19000,
            'subtotal_sell' => 188000,
            'subtotal_cost' => 152000,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'ayam dada/paha',
            'unit' => 'kg',
            'quantity' => 10.0,
            'delivered_quantity' => 10.0,
            'unit_sell_price' => 42500,
            'unit_cost_price' => 38000,
            'subtotal_sell' => 425000,
            'subtotal_cost' => 380000,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasAdmin')
                ->has('revenueByHospital', 2)
                ->has('marketTrendAnalytics', 1)
                ->where('marketTrendAnalytics.0.name', 'sawi hijau')
                ->where('marketTrendAnalytics.0.start_buy_price', 15000)
                ->where('marketTrendAnalytics.0.current_buy_price', 19000)
                ->where('marketTrendAnalytics.0.spread_rp', 4500)
                ->has('topItems', 2)
                ->where('topItems.0.name', 'ayam dada/paha')
                ->where('topItems.0.total_qty', 20.5)
                ->where('topItems.0.orders_count', 2)
                ->where('fulfillmentAnalytics.delivered_lines_count', 3)
                ->where('fulfillmentAnalytics.exact_count', 1)
                ->where('fulfillmentAnalytics.short_return_count', 1)
                ->where('fulfillmentAnalytics.over_count', 1)
                ->where('fulfillmentAnalytics.total_short_qty', 2)
                ->where('fulfillmentAnalytics.short_value_rp', 47000)
                ->where('fulfillmentAnalytics.discrepancies.0.type', 'short_return')
                ->where('fulfillmentAnalytics.discrepancies.0.item_name', 'sawi hijau')
            );
    }
}
