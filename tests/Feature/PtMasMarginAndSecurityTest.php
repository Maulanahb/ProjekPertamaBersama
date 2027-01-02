<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\MarketPriceNote;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\OperationalExpense;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PtMasMarginAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_margin_dashboard_calculates_net_profit_logs_market_price_updates_and_blocks_other_roles(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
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
                ->has('marketTrendAnalytics', 0)
                ->has('topItems', 1)
                ->where('topItems.0.total_revenue', 425000)
                ->where('fulfillmentAnalytics.exact_count', 1)
                ->where('fulfillmentAnalytics.short_return_count', 0)
            );
    }

    public function test_bi_analytics_calculates_market_trend_top_items_and_return_discrepancies(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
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
            'selling_price' => 12000,
            'is_active' => true,
        ]);
        $this->publishTestPrices([$sawi->id => 23500]);

        $gudang = User::factory()->gudang()->create();
        foreach (['2026-12-01' => 15000, '2026-12-09' => 19000] as $date => $price) {
            $receipt = MaterialReceipt::query()->create([
                'receipt_number' => 'RCV-'.$date, 'receipt_date' => $date, 'purchase_date' => $date,
                'status' => MaterialReceiptStatus::Confirmed, 'created_by' => $admin->id,
                'confirmed_by' => $gudang->id, 'confirmed_at' => $date,
            ]);
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $receipt->id, 'ingredient_id' => $sawi->id,
                'quantity' => 5, 'unit' => 'kg', 'unit_price' => $price, 'condition' => MaterialCondition::Baik,
            ]);
        }

        IngredientPriceLog::query()->create([
            'ingredient_id' => $sawi->id,
            'price_type' => 'buy_market',
            'old_price' => 15000,
            'new_price' => 22000,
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

    public function test_gudang_cannot_see_purchase_prices_on_material_receipt_show_or_print_report(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 20,
            'standard_price' => 36543,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RCV-SEC-001',
            'receipt_date' => '2026-12-15',
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id,
            'received_by' => $gudang->id,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => now(),
        ]);

        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $receipt->id,
            'ingredient_id' => $ayam->id,
            'quantity' => 10,
            'unit' => 'kg',
            'unit_price' => 36543,
            'condition' => MaterialCondition::Baik,
        ]);

        // Gudang tidak boleh menerima kunci unit_price di halaman detail maupun laporan cetak
        $gudangShow = $this->actingAs($gudang)
            ->get(route('material-receipts.show', $receipt))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MaterialReceipts/Show')
                ->where('canViewPrices', false)
                ->missing('receipt.details.0.unit_price')
            );
        $gudangShow->assertDontSee('36543');
        $this->assertNoForbiddenKeys(
            $gudangShow->viewData('page')['props'],
            ['standard_price', 'selling_price', 'unit_price', 'cost_price', 'unit_cost_price', 'subtotal_cost', 'total_cost_amount', 'total_sell_amount', 'margin_amount', 'po_unit_price', 'has_price_discrepancy', 'monthly_invoice_id', 'invoice_number', 'unbilled_nota'],
        );

        // Gudang tidak boleh menerima kunci harga beli/jual pada katalog /ingredients maupun detail bahan
        $gudangIngredients = $this->actingAs($gudang)
            ->get(route('ingredients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Index')
                ->missing('ingredients.data.0.standard_price')
                ->missing('ingredients.data.0.selling_price')
            );
        $this->assertNoForbiddenKeys(
            $gudangIngredients->viewData('page')['props'],
            ['standard_price', 'selling_price', 'unit_price', 'cost_price', 'margin_amount'],
        );

        $gudangIngredientShow = $this->actingAs($gudang)
            ->get(route('ingredients.show', $ayam))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Show')
                ->missing('ingredient.standard_price')
                ->missing('ingredient.selling_price')
            );
        $this->assertNoForbiddenKeys(
            $gudangIngredientShow->viewData('page')['props'],
            ['standard_price', 'selling_price', 'unit_price', 'cost_price', 'margin_amount'],
        );

        $gudangPrint = $this->actingAs($gudang)
            ->get(route('reports.material-receipts', ['from_date' => '2026-12-01', 'to_date' => '2026-12-31']))
            ->assertOk();
        $gudangPrint->assertDontSee('365.430');
        $gudangPrint->assertDontSee('Nilai (Rp)');

        // Admin tetap melihat harga pembelian & harga katalog penuh
        $this->actingAs($admin)
            ->get(route('material-receipts.show', $receipt))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewPrices', true)
                ->where('receipt.details.0.unit_price', 36543)
            );
        $this->actingAs($admin)
            ->get(route('ingredients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ingredients.data.0.standard_price', 36543)
                ->where('ingredients.data.0.selling_price', 42500)
            );
        $this->actingAs($admin)
            ->get(route('ingredients.show', $ayam))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('ingredient.standard_price', 36543)
                ->where('ingredient.selling_price', 42500)
            );

        // Customer dilarang mengakses katalog & penerimaan internal
        $rs = Customer::query()->create(['name' => 'RS Isolasi', 'email' => 'iso@rs.test', 'city' => 'Malang', 'is_active' => true]);
        $customer = User::factory()->customer($rs->id)->create();
        $this->actingAs($customer)->get(route('ingredients.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('ingredients.show', $ayam))->assertForbidden();
        $this->actingAs($customer)->get(route('material-receipts.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('material-receipts.show', $receipt))->assertForbidden();
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeys(array $data, array $forbiddenKeys, string $path = 'props'): void
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
                $this->fail("Kunci khusus Admin '{$key}' masih ada di {$path}.{$key}");
            }
            if (is_array($value)) {
                $this->assertNoForbiddenKeys($value, $forbiddenKeys, "{$path}.{$key}");
            }
        }
    }

    public function test_margin_dashboard_separates_realized_revenue_from_pipeline_and_handles_month_rollover(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 1, 31, 12, 0, 0));

        try {
            $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
            $rs = Customer::query()->create(['name' => 'RS Malang', 'email' => 'pipe@rs.test', 'city' => 'Malang', 'is_active' => true]);

            // Order 1: delivered di Feb 2026 -> masuk realisasi
            SupplyOrder::query()->create([
                'order_number' => 'SO-FEB-DEL',
                'nota_number' => 'NT-FEB-DEL',
                'customer_id' => $rs->id,
                'source_type' => 'pdf',
                'order_date' => '2026-02-10',
                'delivery_date' => '2026-02-11',
                'status' => 'delivered',
                'total_sell_amount' => 500000,
                'total_cost_amount' => 400000,
                'created_by' => $admin->id,
            ]);

            // Order 2: confirmed (belum kirim) di Feb 2026 -> masuk pipeline, BUKAN realisasi omzet
            SupplyOrder::query()->create([
                'order_number' => 'SO-FEB-PIPE',
                'nota_number' => 'NT-FEB-PIPE',
                'customer_id' => $rs->id,
                'source_type' => 'text',
                'order_date' => '2026-02-14',
                'delivery_date' => '2026-02-15',
                'status' => 'confirmed',
                'total_sell_amount' => 300000,
                'total_cost_amount' => 240000,
                'created_by' => $admin->id,
            ]);

            $this->actingAs($admin)
                ->get(route('admin.margin.index', ['period' => '2026-02']))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('period', '2026-02')
                    ->where('summary.total_revenue', 500000)
                    ->where('summary.total_cogs', 400000)
                    ->where('summary.gross_profit', 100000)
                    ->where('summary.order_count', 1)
                    ->where('summary.pipeline_order_count', 1)
                    ->where('summary.pipeline_revenue', 300000)
                );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_latest_purchase_price_from_receipt_and_market_note_refreshes_analytics_dashboard(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 10, 0, 0));

        try {
            $admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
            $gudang = User::factory()->create(['role' => UserRole::Gudang]);
            $rs = Customer::query()->create(['name' => 'RS Analitik', 'email' => 'analitik@rs.test', 'city' => 'Malang', 'is_active' => true]);

            // Buat 7 SKU dengan nota lama (awal Desember)
            $oldSkus = [];
            for ($i = 1; $i <= 7; $i++) {
                $sku = Ingredient::query()->create([
                    'name' => sprintf('Bahan Lama %02d', $i),
                    'unit' => 'kg',
                    'minimum_stock' => 1,
                    'current_stock' => 10,
                    'standard_price' => 10000,
                    'selling_price' => 15000,
                    'is_active' => true,
                ]);
                $oldSkus[] = $sku;
                $rc = MaterialReceipt::query()->create([
                    'receipt_number' => sprintf('RC-OLD-%02d', $i),
                    'receipt_date' => '2026-12-02',
                    'purchase_date' => '2026-12-02',
                    'status' => MaterialReceiptStatus::Confirmed,
                    'created_by' => $admin->id,
                    'confirmed_by' => $gudang->id,
                    'confirmed_at' => '2026-12-02 09:00:00',
                ]);
                MaterialReceiptDetail::query()->create([
                    'material_receipt_id' => $rc->id,
                    'ingredient_id' => $sku->id,
                    'quantity' => 5,
                    'unit' => 'kg',
                    'unit_price' => 10000,
                    'condition' => MaterialCondition::Baik,
                ]);
            }

            // SKU ke-8 dengan nota confirmed hari ini -> harus muncul paling depan di grafik
            $newest = Ingredient::query()->create([
                'name' => 'Ayam Kampung Baru',
                'unit' => 'kg',
                'minimum_stock' => 1,
                'current_stock' => 10,
                'standard_price' => 40000,
                'selling_price' => 55000,
                'is_active' => true,
            ]);
            $rcNew = MaterialReceipt::query()->create([
                'receipt_number' => 'RC-NEW-08',
                'receipt_date' => '2026-12-20',
                'purchase_date' => '2026-12-20',
                'status' => MaterialReceiptStatus::Confirmed,
                'created_by' => $admin->id,
                'confirmed_by' => $gudang->id,
                'confirmed_at' => '2026-12-20 08:30:00',
            ]);
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $rcNew->id,
                'ingredient_id' => $newest->id,
                'quantity' => 4,
                'unit' => 'kg',
                'unit_price' => 47500,
                'condition' => MaterialCondition::Baik,
            ]);

            // Order terkirim historis untuk memastikan HPP historis tidak berubah oleh Catatan Pasar
            $delivered = SupplyOrder::query()->create([
                'order_number' => 'SO-HIST-01',
                'nota_number' => 'NT-HIST-01',
                'customer_id' => $rs->id,
                'source_type' => 'manual',
                'order_date' => '2026-12-05',
                'delivery_date' => '2026-12-05',
                'status' => 'delivered',
                'delivered_at' => '2026-12-05 10:00:00',
                'total_sell_amount' => 150000,
                'total_cost_amount' => 100000,
                'created_by' => $admin->id,
            ]);
            $histLine = SupplyOrderItem::query()->create([
                'supply_order_id' => $delivered->id,
                'ingredient_id' => $oldSkus[0]->id,
                'raw_item_name' => $oldSkus[0]->name,
                'unit' => 'kg',
                'quantity' => 10,
                'delivered_quantity' => 10,
                'unit_sell_price' => 15000,
                'unit_cost_price' => 10000,
                'subtotal_sell' => 150000,
                'subtotal_cost' => 100000,
            ]);

            // Catatan pasar lebih baru untuk SKU lama #1
            MarketPriceNote::query()->create([
                'ingredient_id' => $oldSkus[0]->id,
                'unit' => 'kg',
                'date' => '2026-12-20',
                'price' => 14500,
                'reason' => 'Survei pasar pagi',
                'previous_id' => null,
                'initial_slot' => 1,
                'changed_by' => $admin->id,
                'recorded_at' => now(),
            ]);

            // Conflicting same-day receipts on another SKU must retain ambiguous_price
            $conflictSku = Ingredient::query()->create([
                'name' => 'Ikan Konflik Hari Sama',
                'unit' => 'kg',
                'minimum_stock' => 1,
                'current_stock' => 10,
                'standard_price' => 30000,
                'selling_price' => 45000,
                'is_active' => true,
            ]);
            foreach ([['RC-CF-1', 30000, '08:00:00'], ['RC-CF-2', 35000, '09:00:00']] as [$num, $prc, $time]) {
                $rcCf = MaterialReceipt::query()->create([
                    'receipt_number' => $num,
                    'receipt_date' => '2026-12-19',
                    'purchase_date' => '2026-12-19',
                    'status' => MaterialReceiptStatus::Confirmed,
                    'created_by' => $admin->id,
                    'confirmed_by' => $gudang->id,
                    'confirmed_at' => "2026-12-19 {$time}",
                ]);
                MaterialReceiptDetail::query()->create([
                    'material_receipt_id' => $rcCf->id,
                    'ingredient_id' => $conflictSku->id,
                    'quantity' => 2,
                    'unit' => 'kg',
                    'unit_price' => $prc,
                    'condition' => MaterialCondition::Baik,
                ]);
            }

            $res = $this->actingAs($admin)
                ->get(route('admin.margin.index', ['period' => '2026-12']))
                ->assertOk();
            $props = $res->viewData('page')['props'];

            $trends = collect($props['marketTrendAnalytics'])->keyBy('name');
            $this->assertTrue($trends->has('Ayam Kampung Baru'));
            $this->assertEquals(47500.0, (float) $trends['Ayam Kampung Baru']['current_buy_price']);
            $this->assertContains('Ayam Kampung Baru (kg)', $props['priceComparisonChart']['labels']);

            $this->assertTrue($trends->has('Bahan Lama 01'));
            $this->assertEquals(14500.0, (float) $trends['Bahan Lama 01']['current_buy_price']);
            $this->assertSame('Catatan pasar', $trends['Bahan Lama 01']['price_source_label']);

            $riskByName = collect($props['purchasePriceAnalytics']['items'])->keyBy('name');
            $this->assertEquals(14500.0, (float) $riskByName['Bahan Lama 01']['latest_buy_price']);
            $this->assertSame('Catatan pasar', $riskByName['Bahan Lama 01']['price_source_label']);
            $this->assertTrue($riskByName['Ikan Konflik Hari Sama']['same_day_order_ambiguous']);
            $this->assertSame('ambiguous_price', $riskByName['Ikan Konflik Hari Sama']['indicator_code']);
            $this->assertNull($trends['Ikan Konflik Hari Sama']['current_buy_price']);

            // HPP historis nota terkirim tidak boleh berubah
            $this->assertEquals(100000.0, (float) $histLine->fresh()->subtotal_cost);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_daily_market_price_update_chains_market_note_and_refreshes_analytics_immediately(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 10, 0, 0));

        try {
            $owner = User::factory()->create(['role' => UserRole::SuperAdmin]);
            $sku = Ingredient::query()->create([
                'name' => 'Cabai Rawit Merah',
                'unit' => 'kg',
                'minimum_stock' => 1,
                'current_stock' => 5,
                'standard_price' => 30000,
                'selling_price' => 50000,
                'is_active' => true,
            ]);

            $this->actingAs($owner)
                ->post(route('admin.market-prices.update'), [
                    'ingredient_id' => $sku->id,
                    'new_buy_price' => 38000,
                    'reason' => 'Survei pagi Pasar Induk',
                ])
                ->assertRedirect()
                ->assertSessionHas('success');

            $firstNote = MarketPriceNote::query()->where('ingredient_id', $sku->id)->sole();
            $this->assertSame(1, (int) $firstNote->initial_slot);
            $this->assertNull($firstNote->previous_id);

            $res1 = $this->actingAs($owner)
                ->get(route('admin.margin.index', ['period' => '2026-12']))
                ->assertOk();
            $p1 = $res1->viewData('page')['props'];
            $this->assertEquals(38000.0, (float) collect($p1['marketTrendAnalytics'])->firstWhere('name', 'Cabai Rawit Merah')['current_buy_price']);
            $this->assertContains('Cabai Rawit Merah (kg)', $p1['priceComparisonChart']['labels']);
            $this->assertEquals(38000.0, (float) collect($p1['purchasePriceAnalytics']['items'])->firstWhere('name', 'Cabai Rawit Merah')['latest_buy_price']);

            // Update kedua di hari yang sama wajib merantai previous_id tanpa bentrok unique slot
            $this->actingAs($owner)
                ->post(route('admin.market-prices.update'), [
                    'ingredient_id' => $sku->id,
                    'new_buy_price' => 41500,
                    'reason' => 'Update siang Pasar Induk',
                ])
                ->assertRedirect()
                ->assertSessionHas('success');

            $secondNote = MarketPriceNote::query()->where('ingredient_id', $sku->id)->latest('id')->firstOrFail();
            $this->assertSame($firstNote->id, (int) $secondNote->previous_id);
            $this->assertNull($secondNote->initial_slot);

            $res2 = $this->actingAs($owner)
                ->get(route('admin.margin.index', ['period' => '2026-12']))
                ->assertOk();
            $p2 = $res2->viewData('page')['props'];
            $this->assertEquals(41500.0, (float) collect($p2['marketTrendAnalytics'])->firstWhere('name', 'Cabai Rawit Merah')['current_buy_price']);
            $this->assertEquals(41500.0, (float) collect($p2['purchasePriceAnalytics']['items'])->firstWhere('name', 'Cabai Rawit Merah')['latest_buy_price']);
            $this->assertSame('Catatan pasar', collect($p2['purchasePriceAnalytics']['items'])->firstWhere('name', 'Cabai Rawit Merah')['price_source_label']);
            $this->assertSame('Cabai Rawit Merah', $p2['purchasePriceAnalytics']['items'][0]['name']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_same_day_market_price_update_after_confirmed_receipt_refreshes_analytics(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 20, 9, 0, 0, 'Asia/Jakarta'));

        try {
            $owner = User::factory()->create(['role' => UserRole::SuperAdmin]);
            $gudang = User::factory()->create(['role' => UserRole::Gudang]);
            $sku = Ingredient::query()->create([
                'name' => 'Bawang Merah Brebes',
                'unit' => 'kg',
                'minimum_stock' => 1,
                'current_stock' => 10,
                'standard_price' => 30000,
                'selling_price' => 45000,
                'is_active' => true,
            ]);

            $receipt = MaterialReceipt::query()->create([
                'receipt_number' => 'RC-SAMEDAY-0900',
                'receipt_date' => '2026-12-20',
                'purchase_date' => '2026-12-20',
                'status' => MaterialReceiptStatus::Confirmed,
                'created_by' => $owner->id,
                'confirmed_by' => $gudang->id,
                'confirmed_at' => now(),
            ]);
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $receipt->id,
                'ingredient_id' => $sku->id,
                'quantity' => 5,
                'unit' => 'kg',
                'unit_price' => 32000,
                'condition' => MaterialCondition::Baik,
            ]);

            // Update harga pasar harian 1 jam kemudian di hari yang sama (10:00)
            Carbon::setTestNow(Carbon::create(2026, 12, 20, 10, 0, 0, 'Asia/Jakarta'));

            $this->actingAs($owner)
                ->post(route('admin.market-prices.update'), [
                    'ingredient_id' => $sku->id,
                    'new_buy_price' => 39500,
                    'reason' => 'Kenaikan harga siang',
                ])
                ->assertRedirect()
                ->assertSessionHas('success');

            $res = $this->actingAs($owner)
                ->get(route('admin.margin.index', ['period' => '2026-12']))
                ->assertOk();
            $props = $res->viewData('page')['props'];

            $trend = collect($props['marketTrendAnalytics'])->firstWhere('name', 'Bawang Merah Brebes');
            $this->assertNotNull($trend);
            $this->assertEquals(39500.0, (float) $trend['current_buy_price']);
            $this->assertSame('Catatan pasar', $trend['price_source_label']);

            $chartIdx = array_search('Bawang Merah Brebes (kg)', $props['priceComparisonChart']['labels'], true);
            $this->assertNotFalse($chartIdx);
            $this->assertEquals(39500.0, (float) $props['priceComparisonChart']['buyPrices'][$chartIdx]);

            $risk = collect($props['purchasePriceAnalytics']['items'])->firstWhere('name', 'Bawang Merah Brebes');
            $this->assertNotNull($risk);
            $this->assertEquals(39500.0, (float) $risk['latest_buy_price']);
            $this->assertSame('Catatan pasar', $risk['price_source_label']);
        } finally {
            Carbon::setTestNow();
        }
    }
}
