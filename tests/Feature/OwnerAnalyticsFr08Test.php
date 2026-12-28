<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\MaterialReceiptService;
use Database\Seeders\PtMasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerAnalyticsFr08Test extends TestCase
{
    use RefreshDatabase;

    public function test_uat22_moving_average_hpp_persists_historically_and_reconciles_all_three_report_levels(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS A', 'city' => 'Malang']);
        $rsB = Customer::factory()->create(['name' => 'RS B', 'city' => 'Pasuruan']);
        $vendor = Supplier::query()->create(['name' => 'RPA Pasar Gadang', 'is_active' => true]);

        // Stok awal ayam 5 kg bernilai Rp 160.000 (Rp 32.000/kg)
        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 5,
            'standard_price' => 32000,
            'average_unit_cost' => 32000,
            'inventory_value' => 160000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $this->publishTestPrices([$ayam->id => 42500]);

        // Penerimaan fisik terkonfirmasi 25 kg @ 35.000 -> avg = (160.000 + 875.000) / 30 = 34.500/kg
        $receiptService = app(MaterialReceiptService::class);
        $draftReceipt = $receiptService->createDraft([
            'supplier_id' => $vendor->id,
            'receipt_date' => '2026-12-10',
            'items' => [
                ['ingredient_id' => $ayam->id, 'quantity' => 25, 'unit' => 'kg', 'unit_price' => 35000, 'condition' => MaterialCondition::Baik->value],
            ],
        ], $admin);
        $receiptService->confirmReceipt($draftReceipt, $gudang);

        $ayam->refresh();
        $this->assertEquals(30.0, (float) $ayam->current_stock);
        $this->assertEquals(1035000.0, (float) $ayam->inventory_value);
        $this->assertEquals(34500.0, (float) $ayam->average_unit_cost);

        // Order RS A 20 kg & RS B 10 kg @ 42.500
        $orderA = SupplyOrder::query()->create([
            'order_number' => 'SO-UAT22-A', 'nota_number' => 'NT-UAT22-A', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $itemA = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => 'ayam dada/paha',
            'unit' => 'kg', 'quantity' => 20, 'unit_sell_price' => 42500, 'unit_cost_price' => 34500,
            'subtotal_sell' => 850000, 'subtotal_cost' => 690000, 'is_cost_complete' => true,
        ]);
        $orderA->recalculateTotals();

        $orderB = SupplyOrder::query()->create([
            'order_number' => 'SO-UAT22-B', 'nota_number' => 'NT-UAT22-B', 'customer_id' => $rsB->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $itemB = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => 'ayam dada/paha',
            'unit' => 'kg', 'quantity' => 10, 'unit_sell_price' => 42500, 'unit_cost_price' => 34500,
            'subtotal_sell' => 425000, 'subtotal_cost' => 345000, 'is_cost_complete' => true,
        ]);
        $orderB->recalculateTotals();

        $this->travelTo(now()->setDate(2026, 12, 11)->startOfDay());

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderA), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $itemA->id, 'delivered_quantity' => 20]],
        ])->assertRedirect();
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderB), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $itemB->id, 'delivered_quantity' => 10]],
        ])->assertRedirect();

        $this->travelTo(now()->setDate(2026, 12, 15)->startOfDay());

        // Ongkir Rp 40.000 dicatat via kategori shipping (tingkat usaha saja)
        $this->actingAs($admin)->post(route('admin.expenses.store'), [
            'expense_date' => '2026-12-12',
            'category' => 'shipping',
            'description' => 'Ongkir pengiriman RS A & RS B',
            'amount' => 40000,
        ])->assertRedirect();

        // Pembelian baru harga Rp 50.000/kg TIDAK boleh mengubah HPP historis order sebelumnya
        $laterReceipt = $receiptService->createDraft([
            'supplier_id' => $vendor->id,
            'receipt_date' => '2026-12-14',
            'items' => [
                ['ingredient_id' => $ayam->id, 'quantity' => 20, 'unit' => 'kg', 'unit_price' => 50000, 'condition' => MaterialCondition::Baik->value],
            ],
        ], $admin);
        $receiptService->confirmReceipt($laterReceipt, $gudang);

        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasAdmin')
                ->where('ownerReport.business.total_revenue', 1275000)
                ->where('ownerReport.business.estimated_cogs', 1035000)
                ->where('ownerReport.business.estimated_gross_profit', 240000)
                ->where('ownerReport.business.estimated_gross_margin_pct', 18.82)
                ->where('ownerReport.business.operational_expenses', 40000)
                ->where('ownerReport.business.estimated_operating_profit', 200000)
                ->where('ownerReport.business.is_cost_complete', true)
                ->where('ownerReport.by_hospital.0.revenue', 850000)
                ->where('ownerReport.by_hospital.0.estimated_cogs', 690000)
                ->where('ownerReport.by_hospital.0.estimated_gross_profit', 160000)
                ->where('ownerReport.by_hospital.1.revenue', 425000)
                ->where('ownerReport.by_hospital.1.estimated_cogs', 345000)
                ->where('ownerReport.by_hospital.1.estimated_gross_profit', 80000)
                ->where('ownerReport.by_item.0.revenue', 1275000)
                ->where('ownerReport.by_item.0.estimated_cogs', 1035000)
                ->where('ownerReport.by_item.0.estimated_gross_profit', 240000)
                ->where('ownerReport.by_item.0.physical_allocation_available', false)
                ->has('ownerReport.by_item.0.purchase_sources', 1)
                ->where('ownerReport.by_item.0.purchase_sources.0.receipt_id', $draftReceipt->id)
                ->where('expenses.0.category', 'shipping')
                ->where('expenses.0.created_by_name', $admin->name)
            );
    }

    public function test_purchase_price_history_same_day_ambiguity_and_all_risk_thresholds(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::query()->create(['name' => 'Pasar Induk', 'is_active' => true]);

        $items = [];
        foreach ([
            'safe' => ['unit' => 'kg', 'sell' => 100000],
            'caution' => ['unit' => 'kg', 'sell' => 100000],
            'alert' => ['unit' => 'kg', 'sell' => 100000],
            'zero_margin' => ['unit' => 'kg', 'sell' => 100000],
            'loss' => ['unit' => 'kg', 'sell' => 100000],
            'zero_sell' => ['unit' => 'kg', 'sell' => 0],
            'no_buy' => ['unit' => 'kg', 'sell' => 50000],
            'unit_mismatch' => ['unit' => 'kg', 'sell' => 50000],
            'no_sell' => ['unit' => 'kg', 'sell' => null],
        ] as $key => $cfg) {
            $items[$key] = Ingredient::query()->create([
                'name' => 'Item '.$key,
                'unit' => $cfg['unit'],
                'minimum_stock' => 1,
                'current_stock' => 10,
                'standard_price' => 0,
                'selling_price' => $cfg['sell'] ?? 0,
                'is_active' => true,
            ]);
        }

        $priceMap = [];
        foreach ($items as $key => $ing) {
            if ($key !== 'no_sell') {
                $priceMap[$ing->id] = ['name' => $ing->name, 'unit' => $ing->unit, 'price' => match ($key) {
                    'zero_sell' => 0,
                    'no_buy', 'unit_mismatch' => 50000,
                    default => 100000,
                }];
            }
        }
        DB::table('price_periods')->insert([
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'prices' => json_encode($priceMap, JSON_THROW_ON_ERROR),
            'published_at' => now(),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Dua penerimaan pada hari yang sama tanpa confirmed_at (urutan waktu tidak diketahui) -> safe (85.000) & 80.000
        $sameDayA = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-SAME-A', 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
            'status' => MaterialReceiptStatus::Confirmed, 'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => null,
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $sameDayA->id, 'ingredient_id' => $items['safe']->id,
            'quantity' => 10, 'unit' => 'kg', 'unit_price' => 80000, 'condition' => MaterialCondition::Baik,
        ]);

        $sameDayB = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-SAME-B', 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
            'status' => MaterialReceiptStatus::Confirmed, 'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => null,
        ]);
        foreach ([
            [$items['safe'], 10, 'kg', 85000],
            [$items['caution'], 5, 'kg', 88000],
            [$items['alert'], 5, 'kg', 95000],
            [$items['zero_margin'], 5, 'kg', 100000],
            [$items['loss'], 5, 'kg', 110000],
            [$items['zero_sell'], 5, 'kg', 20000],
            [$items['unit_mismatch'], 5, 'ikat', 12000],
            [$items['no_sell'], 5, 'kg', 15000],
        ] as [$ing, $qty, $unit, $price]) {
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $sameDayB->id, 'ingredient_id' => $ing->id,
                'quantity' => $qty, 'unit' => $unit, 'unit_price' => $price, 'condition' => MaterialCondition::Baik,
            ]);
        }

        $res = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $analytics = $res->viewData('page')['props']['purchasePriceAnalytics']['items'];
        $byName = collect($analytics)->keyBy('name');

        $this->assertSame('ambiguous_price', $byName['Item safe']['indicator_code']);
        $this->assertNull($byName['Item safe']['latest_buy_price']);
        $this->assertNull($byName['Item safe']['latest_receipt_id']);
        $this->assertEquals(82500.0, (float) $byName['Item safe']['weighted_avg_buy_price']);
        $this->assertTrue($byName['Item safe']['same_day_order_ambiguous']);
        $this->assertCount(2, $byName['Item safe']['transactions']);

        $this->assertSame('caution', $byName['Item caution']['indicator_code']);
        $this->assertSame('alert', $byName['Item alert']['indicator_code']);
        $this->assertSame('zero_margin', $byName['Item zero_margin']['indicator_code']);
        $this->assertSame('loss', $byName['Item loss']['indicator_code']);
        $this->assertSame('zero_sell_price', $byName['Item zero_sell']['indicator_code']);
        $this->assertNull($byName['Item zero_sell']['risk_margin_pct']);
        $this->assertSame('missing_buy_data', $byName['Item no_buy']['indicator_code']);
        $this->assertSame('unit_mismatch', $byName['Item unit_mismatch']['indicator_code']);
        $this->assertSame('missing_sell_price', $byName['Item no_sell']['indicator_code']);
    }

    public function test_time_reconciliation_and_incomplete_cost_flag_behave_honestly(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Lengkap']);
        $rsB = Customer::factory()->create(['name' => 'RS Kurang Biaya']);

        $goodItem = Ingredient::query()->create([
            'name' => 'Beras', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10,
            'standard_price' => 10000, 'selling_price' => 15000, 'is_active' => true,
        ]);
        $unknownCostItem = Ingredient::query()->create([
            'name' => 'Rempah Khusus', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10,
            'standard_price' => 0, 'selling_price' => 20000, 'is_active' => true,
        ]);

        // Order RS A di Desember, dibayar Januari (omzet Des, kas masuk Jan, piutang akhir Des)
        $orderA = SupplyOrder::query()->create([
            'order_number' => 'SO-DEC-A', 'nota_number' => 'NT-DEC-A', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-15', 'delivered_at' => '2026-12-15 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 300000, 'total_cost_amount' => 200000,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA->id, 'ingredient_id' => $goodItem->id, 'raw_item_name' => 'Beras',
            'unit' => 'kg', 'quantity' => 20, 'delivered_quantity' => 20, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'subtotal_sell' => 300000, 'subtotal_cost' => 200000, 'is_cost_complete' => true,
        ]);
        $invDec = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-7777', 'customer_id' => $rsA->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-28', 'due_date' => '2027-01-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_PAID, 'total_amount' => 300000, 'nota_count' => 1,
            'paid_date' => '2027-01-10', 'paid_amount' => 300000, 'paid_at' => '2027-01-10 10:00:00',
        ]);
        $orderA->update(['monthly_invoice_id' => $invDec->id]);

        // Order RS B di Desember dengan 1 baris biaya belum lengkap
        $orderB = SupplyOrder::query()->create([
            'order_number' => 'SO-DEC-B', 'nota_number' => 'NT-DEC-B', 'customer_id' => $rsB->id,
            'order_date' => '2026-12-12', 'delivery_date' => '2026-12-18', 'delivered_at' => '2026-12-18 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 200000, 'total_cost_amount' => 0,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id, 'ingredient_id' => $unknownCostItem->id, 'raw_item_name' => 'Rempah Khusus',
            'unit' => 'kg', 'quantity' => 10, 'delivered_quantity' => 10, 'unit_sell_price' => 20000,
            'unit_cost_price' => 0, 'subtotal_sell' => 200000, 'subtotal_cost' => 0, 'is_cost_complete' => false,
        ]);

        OperationalExpense::query()->create([
            'expense_date' => '2026-12-20', 'category' => 'shipping', 'description' => 'Ongkir Desember',
            'amount' => 25000, 'created_by' => $admin->id,
        ]);

        // Desember: omzet 500.000, kas masuk 0, piutang akhir Des 300.000, laba usaha null karena biaya belum lengkap
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 500000)
                ->where('summary.is_cost_complete', false)
                ->where('summary.incomplete_lines_count', 1)
                ->where('summary.gross_profit', null)
                ->where('summary.operating_profit', null)
                ->where('timeReconciliation.realized_revenue', 500000)
                ->where('timeReconciliation.cash_in_total', 0)
                ->where('timeReconciliation.period_end_receivables_total', 300000)
                ->where('timeReconciliation.operational_expenses_total', 25000)
                ->where('ownerReport.business.is_cost_complete', false)
                ->where('ownerReport.business.estimated_cogs', null)
                ->where('ownerReport.by_hospital.0.is_cost_complete', true)
                ->where('ownerReport.by_hospital.0.estimated_gross_profit', 100000)
                ->where('ownerReport.by_hospital.1.is_cost_complete', false)
                ->where('ownerReport.by_hospital.1.estimated_gross_profit', null)
            );

        // Januari: kas masuk 300.000, omzet 0, piutang akhir Jan 0
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('timeReconciliation.realized_revenue', 0)
                ->where('timeReconciliation.cash_in_total', 300000)
                ->where('timeReconciliation.period_end_receivables_total', 0)
                ->where('timeReconciliation.operational_expenses_total', 0)
            );

        // NFR-03: Gudang & Customer tetap 403
        $this->actingAs(User::factory()->gudang()->create())->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs(User::factory()->customer($rsA->id)->create())->get(route('admin.margin.index'))->assertForbidden();
    }

    public function test_b1_unknown_zero_and_unvalued_opening_stock_do_not_fabricate_cost(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::query()->create(['name' => 'Pasar B1', 'is_active' => true]);
        $rs = Customer::factory()->create(['name' => 'RS B1']);
        $receiptService = app(MaterialReceiptService::class);

        // 1. Penerimaan tanpa harga ketika standard_price positif -> cost_incomplete tetap true meski ada pembelian berharga berikutnya
        $ing = Ingredient::query()->create([
            'name' => 'Bawang Merah B1', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 0,
            'standard_price' => 32000, 'average_unit_cost' => null, 'inventory_value' => null, 'cost_incomplete' => false,
            'is_active' => true,
        ]);
        $noPriceDraft = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => null, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($noPriceDraft, $gudang);

        $ing->refresh();
        $this->assertTrue($ing->cost_incomplete);
        $this->assertNull($ing->average_unit_cost);
        $this->assertNull($ing->inventory_value);
        $this->assertNull($ing->resolvePilotUnitCost());

        $pricedDraft = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-11',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 35000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($pricedDraft, $gudang);

        $ing->refresh();
        $this->assertTrue($ing->cost_incomplete);
        $this->assertNull($ing->average_unit_cost);
        $this->assertNull($ing->inventory_value);

        // Pengiriman tidak boleh fallback ke standard_price / biaya lama saat cost_incomplete = true
        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-B1-01', 'nota_number' => 'NT-B1-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-11', 'delivery_date' => '2026-12-12', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $item = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id, 'ingredient_id' => $ing->id, 'raw_item_name' => $ing->name,
            'unit' => 'kg', 'quantity' => 10, 'unit_sell_price' => 45000, 'unit_cost_price' => 32000,
            'subtotal_sell' => 450000, 'subtotal_cost' => 320000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $item->id, 'delivered_quantity' => 10]],
        ])->assertRedirect();

        $item->refresh();
        $ing->refresh();
        $this->assertFalse($item->is_cost_complete);
        $this->assertNull($item->unit_cost_snapshot);
        // Setelah saldo habis (0), status tidak lengkap dibersihkan
        $this->assertEquals(0.0, (float) $ing->current_stock);
        $this->assertFalse($ing->cost_incomplete);
        $this->assertEquals(0.0, (float) $ing->inventory_value);

        // 2. Harga beli nol eksplisit valid & lengkap (0.0)
        $zeroDraft = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-13',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 4, 'unit' => 'kg', 'unit_price' => 0, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($zeroDraft, $gudang);
        $ing->refresh();
        $this->assertFalse($ing->cost_incomplete);
        $this->assertEquals(0.0, (float) $ing->average_unit_cost);
        $this->assertSame(0.0, $ing->resolvePilotUnitCost());

        // 3. Stok awal > 0 tanpa inventory_value/average_unit_cost tidak boleh mengarang nilai dari standard_price
        $unvalued = Ingredient::query()->create([
            'name' => 'Gula Unvalued', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 5,
            'standard_price' => 15000, 'average_unit_cost' => null, 'inventory_value' => null, 'cost_incomplete' => false,
            'is_active' => true,
        ]);
        $this->assertNull($unvalued->resolvePilotUnitCost());

        $unvaluedOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-B1-UNVAL', 'nota_number' => 'NT-B1-UNVAL', 'customer_id' => $rs->id,
            'order_date' => '2026-12-13', 'delivery_date' => '2026-12-13', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $unvaluedItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $unvaluedOrder->id, 'ingredient_id' => $unvalued->id, 'raw_item_name' => $unvalued->name,
            'unit' => 'kg', 'quantity' => 2, 'unit_sell_price' => 22000, 'unit_cost_price' => 0,
            'unit_cost_snapshot' => null, 'subtotal_sell' => 44000, 'subtotal_cost' => 0, 'is_cost_complete' => false,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $unvaluedOrder), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $unvaluedItem->id, 'delivered_quantity' => 2]],
        ])->assertRedirect();
        $this->assertFalse($unvaluedItem->fresh()->is_cost_complete);
        $this->assertNull($unvaluedItem->fresh()->unit_cost_snapshot);
        $this->assertTrue($unvalued->fresh()->cost_incomplete);

        $unvaluedDraft = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-13',
            'items' => [['ingredient_id' => $unvalued->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 16000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($unvaluedDraft, $gudang);
        $unvalued->refresh();
        $this->assertTrue($unvalued->cost_incomplete);
        $this->assertNull($unvalued->average_unit_cost);
        $this->assertNull($unvalued->inventory_value);
    }

    public function test_b2_unit_conversion_keeps_stock_card_and_po_progress_consistent_and_rejects_incompatible_units(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::query()->create(['name' => 'Vendor B2', 'is_active' => true]);
        $ing = Ingredient::query()->create([
            'name' => 'Bawang Putih B2', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 2,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 60000,
            'is_active' => true,
        ]);
        $po = PurchaseOrder::query()->create([
            'vendor_id' => $vendor->id, 'created_by' => $admin->id,
            'order_number' => 'PO-B2-001', 'order_date' => '2026-12-10', 'expected_date' => '2026-12-11',
            'status' => PurchaseOrderStatus::Ordered,
        ]);
        PurchaseOrderDetail::query()->create([
            'purchase_order_id' => $po->id, 'ingredient_id' => $ing->id, 'quantity' => 2, 'unit' => 'kg', 'price' => 35000, 'subtotal' => 70000,
        ]);

        $receiptService = app(MaterialReceiptService::class);

        // 1.000 gram -> +1 kg pada saldo, kartu stok, dan progres PO
        $gramDraft = $receiptService->createDraft([
            'purchase_order_id' => $po->id, 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-11',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 1000, 'unit' => 'gram', 'unit_price' => 40, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($gramDraft, $gudang);

        $ing->refresh();
        $this->assertEquals(3.0, (float) $ing->current_stock);
        $this->assertEquals(100000.0, (float) $ing->inventory_value);
        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $ing->id,
            'reference_type' => 'material_receipt',
            'reference_id' => $gramDraft->id,
            'quantity' => 1.0,
        ]);
        $progress = $po->fresh()->receiptProgress();
        $this->assertEquals(1.0, $progress['items'][$ing->id]['accepted']);
        $this->assertEquals(1.0, $progress['items'][$ing->id]['remaining']);

        // Satuan tidak kompatibel (ikat vs kg) ditolak saat draft PO maupun saat konfirmasi langsung
        try {
            $receiptService->createDraft([
                'purchase_order_id' => $po->id, 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
                'items' => [['ingredient_id' => $ing->id, 'quantity' => 1, 'unit' => 'ikat', 'unit_price' => 10000, 'condition' => MaterialCondition::Baik->value]],
            ], $admin);
            $this->fail('Draft penerimaan PO dengan satuan tidak kompatibel seharusnya melempar ValidationException.');
        } catch (ValidationException) {
            // Expected
        }

        $badDraft = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 1, 'unit' => 'ikat', 'unit_price' => 10000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        try {
            $receiptService->confirmReceipt($badDraft, $gudang);
            $this->fail('Konfirmasi satuan tidak kompatibel seharusnya melempar ValidationException.');
        } catch (ValidationException) {
            // Expected
        }

        $this->assertEquals(3.0, (float) $ing->fresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'material_receipt',
            'reference_id' => $badDraft->id,
        ]);

        // Fallback harga PO dikonversi sesuai satuan (Rp 35.000/kg + 1.000 gram tanpa harga eksplisit -> Rp 35/gram, +Rp 35.000 bukan Rp 35.000.000)
        $poFallbackDraft = $receiptService->createDraft([
            'purchase_order_id' => $po->id, 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 1000, 'unit' => 'gram', 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $this->assertEquals(35.0, (float) $poFallbackDraft->details->first()->unit_price);
        $receiptService->confirmReceipt($poFallbackDraft, $gudang);
        $ing->refresh();
        $this->assertEquals(4.0, (float) $ing->current_stock);
        $this->assertEquals(135000.0, (float) $ing->inventory_value);

        // Kuantitas 1 gram (0,001 kg) melebihi presisi 2 desimal stok master kg -> ditolak atomik
        $tinyDraft = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 1, 'unit' => 'gram', 'unit_price' => 40, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        try {
            $receiptService->confirmReceipt($tinyDraft, $gudang);
            $this->fail('Penerimaan 1 gram pada master kg (presisi 2 desimal) seharusnya ditolak.');
        } catch (ValidationException) {
            // Expected
        }
        $this->assertEquals(4.0, (float) $ing->fresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'material_receipt',
            'reference_id' => $tinyDraft->id,
        ]);

        // Kuantitas 10,001 gram (0,010001 kg) juga ditolak agar tidak dibulatkan diam-diam ke 0,01 kg
        $fracTinyDraft = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 10.001, 'unit' => 'gram', 'unit_price' => 40, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        try {
            $receiptService->confirmReceipt($fracTinyDraft, $gudang);
            $this->fail('Penerimaan 10,001 gram pada master kg seharusnya ditolak.');
        } catch (ValidationException) {
            // Expected
        }
        $this->assertEquals(4.0, (float) $ing->fresh()->current_stock);

        // Harga PO Rp 85.000,05/kg -> Rp 85,00005/gram tidak tepat 2 desimal -> wajib harga eksplisit
        $poFrac = PurchaseOrder::query()->create([
            'vendor_id' => $vendor->id, 'created_by' => $admin->id,
            'order_number' => 'PO-B2-FRAC', 'order_date' => '2026-12-10', 'expected_date' => '2026-12-11',
            'status' => PurchaseOrderStatus::Ordered,
        ]);
        PurchaseOrderDetail::query()->create([
            'purchase_order_id' => $poFrac->id, 'ingredient_id' => $ing->id, 'quantity' => 2, 'unit' => 'kg', 'price' => 85000.05, 'subtotal' => 170000.10,
        ]);
        try {
            $receiptService->createDraft([
                'purchase_order_id' => $poFrac->id, 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
                'items' => [['ingredient_id' => $ing->id, 'quantity' => 1000, 'unit' => 'gram', 'condition' => MaterialCondition::Baik->value]],
            ], $admin);
            $this->fail('Konversi harga PO Rp 85.000,05/kg ke gram seharusnya ditolak karena tidak tepat 2 desimal.');
        } catch (ValidationException) {
            // Expected
        }
    }

    public function test_h1_h2_fractional_cost_resave_delivery_correction_and_stock_opname_sync_valuation(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS H1H2']);
        $vendor = Supplier::query()->create(['name' => 'Vendor H1H2', 'is_active' => true]);

        // H1: 3 x 100.3333 = 301.00, simpan ulang qty 3 tetap 301.00 (bukan 300.99)
        $fracIng = Ingredient::query()->create([
            'name' => 'Item Pecahan', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10,
            'standard_price' => 100, 'average_unit_cost' => 100.3333, 'inventory_value' => 1003.33,
            'is_active' => true,
        ]);
        $orderFrac = SupplyOrder::query()->create([
            'order_number' => 'SO-H1-01', 'nota_number' => 'NT-H1-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $itemFrac = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderFrac->id, 'ingredient_id' => $fracIng->id, 'raw_item_name' => $fracIng->name,
            'unit' => 'kg', 'quantity' => 3, 'unit_sell_price' => 200, 'unit_cost_price' => 100.33,
            'unit_cost_snapshot' => 100.3333, 'subtotal_sell' => 600, 'subtotal_cost' => 301.00, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderFrac), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $itemFrac->id, 'delivered_quantity' => 3]],
        ])->assertRedirect();
        $this->assertEquals(301.00, (float) $itemFrac->fresh()->subtotal_cost);
        $this->assertEquals(100.3333, (float) $itemFrac->fresh()->unit_cost_snapshot);

        $this->actingAs($admin)->post(route('supply-orders.fulfill', $orderFrac), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang terverifikasi',
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $itemFrac->id, 'delivered_quantity' => 3]],
        ])->assertRedirect();
        $this->assertEquals(301.00, (float) $itemFrac->fresh()->subtotal_cost);

        // H2: Koreksi pengiriman setelah pembelian baru lebih mahal menghitung ulang average_unit_cost
        $ing = Ingredient::query()->create([
            'name' => 'Ayam H2', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 5,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 150000,
            'is_active' => true,
        ]);
        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-H2-01', 'nota_number' => 'NT-H2-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $item = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id, 'ingredient_id' => $ing->id, 'raw_item_name' => $ing->name,
            'unit' => 'kg', 'quantity' => 5, 'unit_sell_price' => 45000, 'unit_cost_price' => 30000,
            'unit_cost_snapshot' => 30000, 'subtotal_sell' => 225000, 'subtotal_cost' => 150000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $item->id, 'delivered_quantity' => 5]],
        ])->assertRedirect();

        $receipt = app(MaterialReceiptService::class)->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 10, 'unit' => 'kg', 'unit_price' => 50000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        app(MaterialReceiptService::class)->confirmReceipt($receipt, $gudang);
        $this->assertEquals(500000.0, (float) $ing->fresh()->inventory_value);

        // Retur 2 kg dari pengiriman lama berbiaya Rp 30.000/kg -> nilai 560.000 untuk 12 kg, avg = 46.666,6667
        $this->actingAs($admin)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang terverifikasi',
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $item->id, 'delivered_quantity' => 3]],
        ])->assertRedirect();
        $ing->refresh();
        $this->assertEquals(12.0, (float) $ing->current_stock);
        $this->assertEquals(560000.0, (float) $ing->inventory_value);
        $this->assertEquals(46666.6667, (float) $ing->average_unit_cost);

        // Opname susut (12 -> 10)
        $this->actingAs($gudang)->post(route('stock-adjustments.store'), [
            'ingredient_id' => $ing->id, 'physical_count' => 10, 'adjustment_date' => '2026-12-13',
            'notes' => 'Susut penimbangan fisik opname',
        ])->assertRedirect();
        $ing->refresh();
        $this->assertEquals(10.0, (float) $ing->current_stock);
        $this->assertEquals(466666.67, (float) $ing->inventory_value);
        $this->assertFalse($ing->cost_incomplete);

        // Opname surplus (10 -> 12) tanpa harga beli -> cost_incomplete = true
        $this->actingAs($gudang)->post(route('stock-adjustments.store'), [
            'ingredient_id' => $ing->id, 'physical_count' => 12, 'adjustment_date' => '2026-12-14',
            'notes' => 'Temuan stok tambahan saat opname',
        ])->assertRedirect();
        $ing->refresh();
        $this->assertTrue($ing->cost_incomplete);
        $this->assertNull($ing->inventory_value);
        $this->assertNull($ing->average_unit_cost);

        // Opname habis (12 -> 0) -> bersihkan cost_incomplete
        $this->actingAs($gudang)->post(route('stock-adjustments.store'), [
            'ingredient_id' => $ing->id, 'physical_count' => 0, 'adjustment_date' => '2026-12-15',
            'notes' => 'Penghapusan saldo kosong terverifikasi',
        ])->assertRedirect();
        $ing->refresh();
        $this->assertEquals(0.0, (float) $ing->inventory_value);
        $this->assertNull($ing->average_unit_cost);
        $this->assertFalse($ing->cost_incomplete);

        // H2 konservasi koreksi tambahan: 2 kg @ 100 -> beli 10 kg @ 10 -> edit 2 -> 4 (+2 kg @ avg berjalan 10)
        // Total biaya masuk 200 + 100 = 300 -> saldo 8 kg bernilai 80 + HPP 220 (unit snapshot 55) = 300 tepat
        $negIng = Ingredient::query()->create([
            'name' => 'Bahan Konservasi H2', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 2,
            'standard_price' => 100, 'average_unit_cost' => 100, 'inventory_value' => 200,
            'is_active' => true,
        ]);
        $negOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-H2-NEG', 'nota_number' => 'NT-H2-NEG', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $negItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $negOrder->id, 'ingredient_id' => $negIng->id, 'raw_item_name' => $negIng->name,
            'unit' => 'kg', 'quantity' => 4, 'unit_sell_price' => 200, 'unit_cost_price' => 100,
            'unit_cost_snapshot' => 100, 'subtotal_sell' => 400, 'subtotal_cost' => 200, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $negOrder), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $negItem->id, 'delivered_quantity' => 2]],
        ])->assertRedirect();

        $cheapReceipt = app(MaterialReceiptService::class)->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $negIng->id, 'quantity' => 10, 'unit' => 'kg', 'unit_price' => 10, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        app(MaterialReceiptService::class)->confirmReceipt($cheapReceipt, $gudang);
        $this->assertEquals(100.0, (float) $negIng->fresh()->inventory_value);

        $this->actingAs($admin)->post(route('supply-orders.fulfill', $negOrder), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang terverifikasi',
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $negItem->id, 'delivered_quantity' => 4]],
        ])->assertRedirect();
        $negIng->refresh();
        $negItem->refresh();
        $this->assertEquals(8.0, (float) $negIng->current_stock);
        $this->assertFalse($negIng->cost_incomplete);
        $this->assertEquals(80.0, (float) $negIng->inventory_value);
        $this->assertEquals(10.0, (float) $negIng->average_unit_cost);
        $this->assertEquals(220.0, (float) $negItem->subtotal_cost);
        $this->assertEquals(55.0, (float) $negItem->unit_cost_snapshot);
        $this->assertTrue($negItem->is_cost_complete);

        // H2 presisi pengiriman: pengiriman 0,001 kg ditolak agar saldo dan valuasi tidak berbeda
        $precIng = Ingredient::query()->create([
            'name' => 'Bahan Presisi H2', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 1,
            'standard_price' => 35000, 'average_unit_cost' => 35000, 'inventory_value' => 35000,
            'is_active' => true,
        ]);
        $precOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-H2-PREC', 'nota_number' => 'NT-H2-PREC', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $precItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $precOrder->id, 'ingredient_id' => $precIng->id, 'raw_item_name' => $precIng->name,
            'unit' => 'kg', 'quantity' => 1, 'unit_sell_price' => 45000, 'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000, 'subtotal_sell' => 45000, 'subtotal_cost' => 35000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $precOrder), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $precItem->id, 'delivered_quantity' => 0.001]],
        ])->assertSessionHasErrors('items.0.delivered_quantity');
        $this->assertSame('confirmed', $precOrder->fresh()->status);
        $this->assertEquals(1.0, (float) $precIng->fresh()->current_stock);
        $this->assertEquals(35000.0, (float) $precIng->fresh()->inventory_value);
    }

    public function test_h4_mixed_costs_hide_partial_aggregates_across_dashboard_and_supply_orders(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Lengkap H4']);
        $rsB = Customer::factory()->create(['name' => 'RS Parsial H4']);

        $completeIng = Ingredient::query()->create(['name' => 'Beras H4', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 10000, 'is_active' => true]);
        $missingIng = Ingredient::query()->create(['name' => 'Rempah H4', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 0, 'is_active' => true]);

        $orderA = SupplyOrder::query()->create([
            'order_number' => 'SO-H4-A', 'nota_number' => 'NT-H4-A', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'delivered',
            'total_sell_amount' => 300000, 'total_cost_amount' => 200000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA->id, 'ingredient_id' => $completeIng->id, 'raw_item_name' => 'Beras H4',
            'unit' => 'kg', 'quantity' => 20, 'delivered_quantity' => 20, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'unit_cost_snapshot' => 10000, 'subtotal_sell' => 300000, 'subtotal_cost' => 200000, 'is_cost_complete' => true,
        ]);

        $orderB = SupplyOrder::query()->create([
            'order_number' => 'SO-H4-B', 'nota_number' => 'NT-H4-B', 'customer_id' => $rsB->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'delivered',
            'total_sell_amount' => 450000, 'total_cost_amount' => 200000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id, 'ingredient_id' => $completeIng->id, 'raw_item_name' => 'Beras H4',
            'unit' => 'kg', 'quantity' => 20, 'delivered_quantity' => 20, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'unit_cost_snapshot' => 10000, 'subtotal_sell' => 300000, 'subtotal_cost' => 200000, 'is_cost_complete' => true,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id, 'ingredient_id' => $missingIng->id, 'raw_item_name' => 'Rempah H4',
            'unit' => 'kg', 'quantity' => 5, 'delivered_quantity' => 5, 'unit_sell_price' => 30000,
            'unit_cost_price' => 0, 'unit_cost_snapshot' => null, 'subtotal_sell' => 150000, 'subtotal_cost' => 0, 'is_cost_complete' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_cogs', null)
                ->where('summary.known_cogs', 400000)
                ->where('revenueByHospital.0.is_cost_complete', false)
                ->where('revenueByHospital.0.cogs', null)
                ->where('revenueByHospital.0.margin', null)
                ->where('revenueByHospital.0.margin_pct', null)
                ->where('revenueByHospital.1.is_cost_complete', true)
                ->where('revenueByHospital.1.margin', 100000)
                ->has('topItemsByMetric.margin', 1)
                ->where('topItemsByMetric.margin.0.name', 'Beras H4')
            );

        $this->actingAs($admin)
            ->get(route('supply-orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('orders.0.order_number', 'SO-H4-B')
                ->where('orders.0.is_cost_complete', false)
                ->where('orders.0.total_cost_amount', null)
                ->where('orders.0.margin_amount', null)
                ->where('orders.1.order_number', 'SO-H4-A')
                ->where('orders.1.is_cost_complete', true)
            );

        $this->actingAs($admin)
            ->get(route('supply-orders.show', $orderB))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.is_cost_complete', false)
                ->where('order.total_cost_amount', null)
                ->where('order.margin_amount', null)
                ->where('order.items.1.unit_cost_price', null)
                ->where('order.items.1.subtotal_cost', null)
            );
    }

    public function test_m1_m2_threshold_precision_and_same_day_latest_tie_ambiguity(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::query()->create(['name' => 'Pasar M1M2', 'is_active' => true]);

        $cautionIng = Ingredient::query()->create(['name' => 'Item 85004', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 0, 'is_active' => true]);
        $alertIng = Ingredient::query()->create(['name' => 'Item 90004', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 0, 'is_active' => true]);
        $lossIng = Ingredient::query()->create(['name' => 'Item 100001', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 0, 'is_active' => true]);

        $this->publishTestPrices([
            $cautionIng->id => 100000,
            $alertIng->id => 100000,
            $lossIng->id => 100000,
        ]);

        // Tiga pembelian pada hari sama (09:00, 10:00, 10:00) dengan harga berbeda -> tetap ambigu
        foreach ([
            ['RC-TIE-1', '2026-12-10 09:00:00', 80000],
            ['RC-TIE-2', '2026-12-10 10:00:00', 85004],
            ['RC-TIE-3', '2026-12-10 10:00:00', 85004],
        ] as [$num, $confirmedAt, $price]) {
            $r = MaterialReceipt::query()->create([
                'receipt_number' => $num, 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
                'purchase_date' => '2026-12-10', 'status' => MaterialReceiptStatus::Confirmed,
                'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => $confirmedAt,
            ]);
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $r->id, 'ingredient_id' => $cautionIng->id,
                'quantity' => 5, 'unit' => 'kg', 'unit_price' => $price, 'condition' => MaterialCondition::Baik,
            ]);
        }

        $rAlert = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-ALERT-1', 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
            'purchase_date' => '2026-12-10', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-10 10:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rAlert->id, 'ingredient_id' => $alertIng->id,
            'quantity' => 5, 'unit' => 'kg', 'unit_price' => 90004, 'condition' => MaterialCondition::Baik,
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rAlert->id, 'ingredient_id' => $lossIng->id,
            'quantity' => 5, 'unit' => 'kg', 'unit_price' => 100001, 'condition' => MaterialCondition::Baik,
        ]);

        $res = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $byName = collect($res->viewData('page')['props']['purchasePriceAnalytics']['items'])->keyBy('name');

        $this->assertSame('ambiguous_price', $byName['Item 85004']['indicator_code']);
        $this->assertTrue($byName['Item 85004']['same_day_order_ambiguous']);
        $this->assertCount(3, $byName['Item 85004']['transactions']);
        $this->assertSame('alert', $byName['Item 90004']['indicator_code']);
        $this->assertSame('loss', $byName['Item 100001']['indicator_code']);

        // M1 presisi konversi satuan (gram): Rp 85.000/kg & Rp 85.004/kg sama-sama tampil Rp 85,00/gram tetapi tetap ambigu
        $gramIng = Ingredient::query()->create(['name' => 'Rempah Gram M1', 'unit' => 'gram', 'minimum_stock' => 1, 'current_stock' => 1000, 'standard_price' => 0, 'is_active' => true]);
        $this->publishTestPrices([$gramIng->id => 100]);

        $rGramA = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-GRAM-1', 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
            'purchase_date' => '2026-12-10', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-10 09:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rGramA->id, 'ingredient_id' => $gramIng->id,
            'quantity' => 1, 'unit' => 'kg', 'unit_price' => 85000, 'condition' => MaterialCondition::Baik,
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rGramA->id, 'ingredient_id' => $gramIng->id,
            'quantity' => 0.1, 'unit' => 'kg', 'unit_price' => 85000, 'condition' => MaterialCondition::Rusak,
        ]);

        $rGramB = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-GRAM-2', 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
            'purchase_date' => '2026-12-10', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-10 10:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rGramB->id, 'ingredient_id' => $gramIng->id,
            'quantity' => 1, 'unit' => 'kg', 'unit_price' => 85004, 'condition' => MaterialCondition::Baik,
        ]);

        $gramRes = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $gramItem = collect($gramRes->viewData('page')['props']['purchasePriceAnalytics']['items'])->firstWhere('name', 'Rempah Gram M1');
        $this->assertTrue($gramItem['same_day_order_ambiguous']);
        // 2 penerimaan unik (RC-GRAM-1 punya baik+rusak tetap dihitung 1 transaksi, seluruh 3 rincian dipertahankan)
        $this->assertSame(2, $gramItem['period_transaction_count']);
        $this->assertSame(2, $gramItem['total_transaction_count']);
        $this->assertCount(3, $gramItem['transactions']);
    }

    public function test_h3_h5_m3_cross_month_correction_purchase_date_and_damaged_exclusion(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Cross Month']);
        $vendor = Supplier::query()->create(['name' => 'Vendor Cross', 'is_active' => true]);
        $item = Ingredient::query()->create(['name' => 'Wortel Cross', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 10000, 'is_active' => true]);

        // Invoice terbit Des 2026 sebesar 300.000, lalu dikoreksi +50.000 pada 5 Jan 2027
        $inv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-8888', 'customer_id' => $rs->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-28', 'due_date' => '2027-01-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'total_amount' => 350000, 'adjustment_amount' => 50000, 'nota_count' => 1,
            'audit_trail' => [[
                'type' => 'correction', 'at' => '2027-01-05T10:00:00+07:00',
                'actor_id' => $admin->id, 'actor_name' => $admin->name,
                'delta_amount' => 50000, 'previous_total' => 300000, 'new_total' => 350000,
                'detail' => 'Koreksi susulan Januari',
            ]],
        ]);
        $this->assertEquals(300000.0, $inv->historicalTotalAsOf('2026-12-31'));
        $this->assertEquals(350000.0, $inv->historicalTotalAsOf('2027-01-31'));

        // Order realisasi Desember untuk melihat riwayat penerimaan layak
        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-XM-01', 'nota_number' => 'NT-XM-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-30', 'delivery_date' => '2026-12-31', 'delivered_at' => '2026-12-31 09:00:00',
            'status' => 'delivered', 'total_sell_amount' => 150000, 'total_cost_amount' => 100000,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id, 'ingredient_id' => $item->id, 'raw_item_name' => $item->name,
            'unit' => 'kg', 'quantity' => 10, 'delivered_quantity' => 10, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'unit_cost_snapshot' => 10000, 'subtotal_sell' => 150000, 'subtotal_cost' => 100000, 'is_cost_complete' => true,
        ]);

        // Penerimaan fisik 30 Des 2026 (1 baik + 1 rusak) -> muncul di purchase_sources hanya baris baik
        $decReceipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-DEC-PHY', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-29',
            'receipt_date' => '2026-12-30', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-30 08:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $decReceipt->id, 'ingredient_id' => $item->id,
            'quantity' => 8, 'unit' => 'kg', 'unit_price' => 9500, 'condition' => MaterialCondition::Baik,
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $decReceipt->id, 'ingredient_id' => $item->id,
            'quantity' => 1, 'unit' => 'kg', 'unit_price' => 9500, 'condition' => MaterialCondition::Rusak,
        ]);

        // Pembelian 31 Des 2026 yang baru diterima 1 Jan 2027 -> masuk pembelian Desember, tetapi DIKECUALIKAN dari purchase_sources Desember
        $crossReceipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-XM-01', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-31',
            'receipt_date' => '2027-01-01', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2027-01-01 08:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $crossReceipt->id, 'ingredient_id' => $item->id,
            'quantity' => 10, 'unit' => 'kg', 'unit_price' => 10000, 'condition' => MaterialCondition::Baik,
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $crossReceipt->id, 'ingredient_id' => $item->id,
            'quantity' => 2, 'unit' => 'kg', 'unit_price' => 10000, 'condition' => MaterialCondition::Rusak,
        ]);

        // Penerimaan fisik 30 Des 2026 dengan tanggal beli 2 Jan 2027 (lintas bulan arah sebaliknya) -> tampil di purchase_sources Des, masuk pembelian Jan
        $revCrossReceipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-REV-XM', 'supplier_id' => $vendor->id, 'purchase_date' => '2027-01-02',
            'receipt_date' => '2026-12-30', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-30 10:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $revCrossReceipt->id, 'ingredient_id' => $item->id,
            'quantity' => 4, 'unit' => 'kg', 'unit_price' => 12000, 'condition' => MaterialCondition::Baik,
        ]);

        // Penerimaan langsung tanpa purchase_date pada Januari -> fallback receipt_date dilaporkan
        $fallbackReceipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-FB-01', 'supplier_id' => $vendor->id, 'purchase_date' => null,
            'receipt_date' => '2027-01-10', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2027-01-10 08:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $fallbackReceipt->id, 'ingredient_id' => $item->id,
            'quantity' => 5, 'unit' => 'kg', 'unit_price' => 11000, 'condition' => MaterialCondition::Baik,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('timeReconciliation.period_end_receivables_total', 300000)
                ->where('timeReconciliation.period_purchases_count', 2)
                ->where('timeReconciliation.period_purchases_total', 205500)
                ->where('timeReconciliation.purchases_fallback_receipt_date_count', 0)
                ->where('ownerReport.by_item.0.physical_allocation_available', false)
                ->has('ownerReport.by_item.0.purchase_sources', 2)
                ->where('ownerReport.by_item.0.purchase_sources.0.receipt_id', $revCrossReceipt->id)
                ->where('ownerReport.by_item.0.purchase_sources.0.purchase_date', '2027-01-02')
                ->where('ownerReport.by_item.0.purchase_sources.0.receipt_date', '2026-12-30')
                ->where('ownerReport.by_item.0.purchase_sources.1.receipt_id', $decReceipt->id)
                ->where('ownerReport.by_item.0.purchase_sources.1.purchase_date', '2026-12-29')
                ->where('ownerReport.by_item.0.purchase_sources.1.receipt_date', '2026-12-30')
                ->where('ownerReport.by_item.0.purchase_sources.1.quantity', 8)
            );

        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('timeReconciliation.period_end_receivables_total', 350000)
                ->where('timeReconciliation.period_purchases_count', 2)
                ->where('timeReconciliation.period_purchases_total', 103000)
                ->where('timeReconciliation.purchases_fallback_receipt_date_count', 1)
            );

        // H5 formulir HTTP: store menyimpan purchase_date, edit mengembalikannya, update mempertahankan bila tidak dikirim
        $this->actingAs($admin)->post(route('material-receipts.store'), [
            'supplier_id' => $vendor->id,
            'purchase_date' => '2026-12-27',
            'receipt_date' => '2026-12-28',
            'items' => [[
                'ingredient_id' => $item->id, 'good_quantity' => 3, 'damaged_quantity' => 0,
                'unit' => 'kg', 'unit_price' => 10500,
            ]],
        ])->assertRedirect();

        $draft = MaterialReceipt::query()->whereDate('purchase_date', '2026-12-27')->firstOrFail();
        $this->actingAs($admin)->get(route('material-receipts.edit', $draft))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('receipt.purchase_date', '2026-12-27'));

        $this->actingAs($admin)->put(route('material-receipts.update', $draft), [
            'supplier_id' => $vendor->id,
            'receipt_date' => '2026-12-29',
            'items' => [[
                'ingredient_id' => $item->id, 'good_quantity' => 4, 'damaged_quantity' => 0,
                'unit' => 'kg', 'unit_price' => 10500,
            ]],
        ])->assertRedirect();
        $this->assertSame('2026-12-27', $draft->fresh()->purchase_date?->toDateString());
    }

    public function test_nfr03_gudang_and_customer_cannot_mutate_expenses_or_see_cost_fields(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS NFR03']);
        $customer = User::factory()->customer($rs->id)->create();
        $vendor = Supplier::query()->create(['name' => 'Vendor NFR03', 'is_active' => true]);

        $ing = Ingredient::query()->create([
            'name' => 'Ayam Rahasia', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10,
            'standard_price' => 36500, 'average_unit_cost' => 36543.21, 'inventory_value' => 365432.10,
            'cost_incomplete' => false, 'selling_price' => 45000, 'is_active' => true,
        ]);
        $this->publishTestPrices([$ing->id => 45000]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-NFR03-01', 'nota_number' => 'NT-NFR03-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id, 'ingredient_id' => $ing->id, 'raw_item_name' => $ing->name,
            'unit' => 'kg', 'quantity' => 5, 'unit_sell_price' => 45000, 'unit_cost_price' => 36543.21,
            'unit_cost_snapshot' => 36543.21, 'subtotal_sell' => 225000, 'subtotal_cost' => 182716.05, 'is_cost_complete' => true,
        ]);
        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-NFR03-01', 'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-10',
            'purchase_date' => '2026-12-10', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => now(),
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $receipt->id, 'ingredient_id' => $ing->id,
            'quantity' => 5, 'unit' => 'kg', 'unit_price' => 36543.21, 'condition' => MaterialCondition::Baik,
        ]);

        foreach ([$gudang, $customer] as $user) {
            $this->actingAs($user)->post(route('admin.expenses.store'), [
                'expense_date' => '2026-12-11', 'category' => 'shipping', 'description' => 'Ilegal', 'amount' => 10000,
            ])->assertForbidden();
        }

        foreach ([
            [$gudang, route('ingredients.index')],
            [$gudang, route('supply-orders.show', $order)],
            [$gudang, route('material-receipts.show', $receipt)],
            [$customer, route('portal.catalog')],
            [$customer, route('portal.orders.show', $order)],
        ] as [$user, $url]) {
            $propsJson = json_encode($this->actingAs($user)->get($url)->assertOk()->viewData('page')['props'], JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('average_unit_cost', $propsJson);
            $this->assertStringNotContainsString('inventory_value', $propsJson);
            $this->assertStringNotContainsString('cost_incomplete', $propsJson);
            $this->assertStringNotContainsString('unit_cost_snapshot', $propsJson);
            $this->assertStringNotContainsString('is_cost_complete', $propsJson);
            $this->assertStringNotContainsString('36543', $propsJson);
        }

        // Customer aktif dari RS nonaktif ditolak 403 pada PDF Nota
        $rs->update(['is_active' => false]);
        $this->actingAs($customer)->get(route('supply-orders.nota-pdf', $order))->assertForbidden();
    }

    public function test_fulfill_resolves_per_item_cost_on_zero_to_positive_and_blocks_over_stock_atomically(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Fulfill Guard']);
        $vendor = Supplier::query()->create(['name' => 'Vendor Guard', 'is_active' => true]);
        $receiptService = app(MaterialReceiptService::class);

        // #1A: Multi-item order — Item A siap kirim (5 kg), Item B awalnya 0 kg (stok 0 / avg null)
        $ingA = Ingredient::query()->create([
            'name' => 'Item A Guard', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10,
            'standard_price' => 20000, 'average_unit_cost' => 20000, 'inventory_value' => 200000, 'is_active' => true,
        ]);
        $ingB = Ingredient::query()->create([
            'name' => 'Item B Guard', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0,
            'standard_price' => 0, 'average_unit_cost' => null, 'inventory_value' => 0, 'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-MULTI-01', 'nota_number' => 'NT-MULTI-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $itemA = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id, 'ingredient_id' => $ingA->id, 'raw_item_name' => $ingA->name,
            'unit' => 'kg', 'quantity' => 5, 'unit_sell_price' => 30000, 'unit_cost_price' => 20000,
            'unit_cost_snapshot' => 20000, 'subtotal_sell' => 150000, 'subtotal_cost' => 100000, 'is_cost_complete' => true,
        ]);
        $itemB = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id, 'ingredient_id' => $ingB->id, 'raw_item_name' => $ingB->name,
            'unit' => 'kg', 'quantity' => 4, 'unit_sell_price' => 25000, 'unit_cost_price' => 0,
            'unit_cost_snapshot' => null, 'subtotal_sell' => 100000, 'subtotal_cost' => 0, 'is_cost_complete' => false,
        ]);

        // Delivery pertama: Item A = 5 kg, Item B = 0 kg
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 0],
            ],
        ])->assertSessionHas('success');

        // Stok Item B masuk 10 kg @ Rp15.000
        $draftB = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-11',
            'items' => [['ingredient_id' => $ingB->id, 'quantity' => 10, 'unit' => 'kg', 'unit_price' => 15000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($draftB, $gudang);

        // Edit Item B dari 0 -> 4 kg: wajib memakai Rp15.000 dan TIDAK merusak valuasi Item B
        $this->actingAs($admin)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang terverifikasi',
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 4],
            ],
        ])->assertSessionHas('success');

        $ingB->refresh();
        $itemB->refresh();
        $this->assertEquals(6.0, (float) $ingB->current_stock);
        $this->assertEquals(90000.0, (float) $ingB->inventory_value);
        $this->assertEquals(15000.0, (float) $ingB->average_unit_cost);
        $this->assertFalse($ingB->cost_incomplete);
        $this->assertTrue($itemB->is_cost_complete);
        $this->assertEquals(15000.0, (float) $itemB->unit_cost_snapshot);
        $this->assertEquals(60000.0, (float) $itemB->subtotal_cost);

        // #1A (5 -> 0 -> 4): retur penuh 5 -> 0 lalu harga beli naik, keluar lagi 4 memakai avg terbaru
        $ingC = Ingredient::query()->create([
            'name' => 'Item C Reissue', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 5,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 150000, 'is_active' => true,
        ]);
        $orderC = SupplyOrder::query()->create([
            'order_number' => 'SO-REISSUE-01', 'nota_number' => 'NT-REISSUE-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $itemC = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderC->id, 'ingredient_id' => $ingC->id, 'raw_item_name' => $ingC->name,
            'unit' => 'kg', 'quantity' => 5, 'unit_sell_price' => 50000, 'unit_cost_price' => 30000,
            'unit_cost_snapshot' => 30000, 'subtotal_sell' => 250000, 'subtotal_cost' => 150000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderC), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $itemC->id, 'delivered_quantity' => 5]],
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('supply-orders.fulfill', $orderC), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang terverifikasi',
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $itemC->id, 'delivered_quantity' => 0]],
        ])->assertSessionHas('success');
        $this->assertNull($itemC->fresh()->unit_cost_snapshot);
        $this->assertEquals(5.0, (float) $ingC->fresh()->current_stock);
        $this->assertEquals(150000.0, (float) $ingC->fresh()->inventory_value);

        // Beli 5 kg @ Rp50.000 -> total 10 kg bernilai 400.000 (avg = 40.000)
        $draftC = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $ingC->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 50000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($draftC, $gudang);

        $this->actingAs($admin)->post(route('supply-orders.fulfill', $orderC), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang terverifikasi',
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $itemC->id, 'delivered_quantity' => 4]],
        ])->assertSessionHas('success');
        $itemC->refresh();
        $ingC->refresh();
        $this->assertEquals(40000.0, (float) $itemC->unit_cost_snapshot);
        $this->assertEquals(160000.0, (float) $itemC->subtotal_cost);
        $this->assertEquals(6.0, (float) $ingC->current_stock);
        $this->assertEquals(240000.0, (float) $ingC->inventory_value);

        // #1B: Pengiriman melebihi saldo stok (10 -> 25 kg) diblokir atomik tanpa bocor harga beli ke Gudang
        $ingOver = Ingredient::query()->create([
            'name' => 'Ayam Overdraft', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10,
            'standard_price' => 35000, 'average_unit_cost' => 35000, 'inventory_value' => 350000, 'is_active' => true,
        ]);
        $overOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-OVER-01', 'nota_number' => 'NT-OVER-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $overItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $overOrder->id, 'ingredient_id' => $ingOver->id, 'raw_item_name' => $ingOver->name,
            'unit' => 'kg', 'quantity' => 25, 'unit_sell_price' => 42500, 'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000, 'subtotal_sell' => 1062500, 'subtotal_cost' => 875000, 'is_cost_complete' => true,
        ]);

        $overRes = $this->actingAs($gudang)->post(route('supply-orders.fulfill', $overOrder), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $overItem->id, 'delivered_quantity' => 25]],
        ])->assertSessionHas('error');
        $errMsg = (string) session('error');
        $this->assertStringNotContainsString('35000', $errMsg);
        $this->assertStringNotContainsString('35.000', $errMsg);
        $this->assertSame('confirmed', $overOrder->fresh()->status);
        $this->assertEquals(10.0, (float) $ingOver->fresh()->current_stock);
        $this->assertEquals(350000.0, (float) $ingOver->fresh()->inventory_value);
        $this->assertEquals(35000.0, (float) $ingOver->fresh()->average_unit_cost);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order', 'reference_id' => $overOrder->id,
        ]);

        // #1B kumulatif: 2 baris bahan sama (6 + 6 = 12 > 10 kg) ditolak atomik tanpa mutasi parsial baris pertama
        $cumOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-CUM-01', 'nota_number' => 'NT-CUM-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $cum1 = SupplyOrderItem::query()->create([
            'supply_order_id' => $cumOrder->id, 'ingredient_id' => $ingOver->id, 'raw_item_name' => $ingOver->name,
            'unit' => 'kg', 'quantity' => 6, 'unit_sell_price' => 42500, 'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000, 'subtotal_sell' => 255000, 'subtotal_cost' => 210000, 'is_cost_complete' => true,
        ]);
        $cum2 = SupplyOrderItem::query()->create([
            'supply_order_id' => $cumOrder->id, 'ingredient_id' => $ingOver->id, 'raw_item_name' => $ingOver->name,
            'unit' => 'kg', 'quantity' => 6, 'unit_sell_price' => 42500, 'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000, 'subtotal_sell' => 255000, 'subtotal_cost' => 210000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $cumOrder), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [
                ['id' => $cum1->id, 'delivered_quantity' => 6],
                ['id' => $cum2->id, 'delivered_quantity' => 6],
            ],
        ])->assertSessionHas('error');
        $this->assertSame('confirmed', $cumOrder->fresh()->status);
        $this->assertEquals(10.0, (float) $ingOver->fresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order', 'reference_id' => $cumOrder->id,
        ]);
    }

    public function test_historical_receivable_ignores_draft_correction_on_backdated_issue_and_reconciles_adjusted_revenue(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Adj Reconcile', 'payment_term_days' => 14, 'is_active' => true]);
        $item = Ingredient::query()->create([
            'name' => 'Ayam Adj', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 50,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 1500000, 'is_active' => true,
        ]);

        // 2 nota di Desember (600.000 + 400.000 = bruto 1.000.000, HPP 750.000)
        $order1 = SupplyOrder::query()->create([
            'order_number' => 'SO-ADJ-01', 'nota_number' => 'NT-ADJ-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-12', 'delivered_at' => '2026-12-12 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 600000, 'total_cost_amount' => 450000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order1->id, 'ingredient_id' => $item->id, 'raw_item_name' => $item->name,
            'unit' => 'kg', 'quantity' => 15, 'delivered_quantity' => 15, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 600000, 'subtotal_cost' => 450000, 'is_cost_complete' => true,
        ]);

        $order2 = SupplyOrder::query()->create([
            'order_number' => 'SO-ADJ-02', 'nota_number' => 'NT-ADJ-02', 'customer_id' => $rs->id,
            'order_date' => '2026-12-18', 'delivery_date' => '2026-12-20', 'delivered_at' => '2026-12-20 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 400000, 'total_cost_amount' => 300000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order2->id, 'ingredient_id' => $item->id, 'raw_item_name' => $item->name,
            'unit' => 'kg', 'quantity' => 10, 'delivered_quantity' => 10, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 400000, 'subtotal_cost' => 300000, 'is_cost_complete' => true,
        ]);

        // Draf dibuat 2 Jan 2027, koreksi draf -100.000 pada detik sama, lalu diterbitkan backdate issue_date = 2026-12-31
        $this->travelTo(now()->setDate(2027, 1, 2)->setTime(10, 0, 0));
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id, 'billing_period' => '2026-12',
        ])->assertRedirect();
        $invoice = MonthlyInvoice::query()->sole();

        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => -100000, 'reason' => 'Potongan klaim kemasan sebelum terbit', 'operation_id' => 'draft-corr-1',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invoice), [
            'issue_date' => '2026-12-31',
        ])->assertSessionHas('success');

        // Koreksi pasca-terbit -50.000 pada 5 Jan 2027 -> total invoice kini 850.000
        $this->travelTo(now()->setDate(2027, 1, 5)->setTime(9, 0, 0));
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => -50000, 'reason' => 'Potongan susulan Januari', 'operation_id' => 'post-corr-1',
        ])->assertSessionHas('success');

        $invoice->refresh();
        // Piutang akhir Desember = 900.000 (koreksi draf -100k TIDAK dibalik; hanya koreksi pasca-terbit -50k yang dibalik)
        $this->assertEquals(900000.0, $invoice->historicalTotalAsOf('2026-12-31'));
        // Piutang akhir Januari = 850.000
        $this->assertEquals(850000.0, $invoice->historicalTotalAsOf('2027-01-31'));

        // Laporan Desember: bruto 1.000.000, koreksi final unik -150.000 (TIDAK ganda 2x nota!), omzet terkoreksi 850.000, HPP 750.000, laba kotor 100.000
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('timeReconciliation.period_end_receivables_total', 900000)
                ->where('timeReconciliation.realized_revenue', 850000)
                ->where('summary.gross_revenue', 1000000)
                ->where('summary.invoice_adjustment', -150000)
                ->where('summary.total_revenue', 850000)
                ->where('summary.gross_profit', 100000)
                ->where('ownerReport.business.gross_revenue', 1000000)
                ->where('ownerReport.business.invoice_adjustment', -150000)
                ->where('ownerReport.business.total_revenue', 850000)
                ->where('ownerReport.business.estimated_gross_profit', 100000)
                ->where('ownerReport.unallocated_invoice_adjustment', -150000)
                ->where('ownerReport.by_hospital.0.gross_revenue', 1000000)
                ->where('ownerReport.by_hospital.0.invoice_adjustment', -150000)
                ->where('ownerReport.by_hospital.0.revenue', 850000)
                ->where('ownerReport.by_hospital.0.estimated_gross_profit', 100000)
                ->where('ownerReport.by_item.0.revenue', 1000000)
            );
    }

    public function test_null_sell_price_is_missing_not_zero_and_market_trend_uses_aligned_prd_thresholds(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::query()->create(['name' => 'Vendor BI Sync', 'is_active' => true]);

        $items = [];
        foreach ([
            'null_price' => 30000,
            'zero_price' => 20000,
            'loss_item' => 100001,
            'zero_margin_item' => 100000,
            'alert_item' => 90004,
            'caution_item' => 85004,
            'safe_item' => 85000,
        ] as $key => $buyPrice) {
            $items[$key] = Ingredient::query()->create([
                'name' => 'BI '.$key, 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10,
                'standard_price' => $buyPrice, 'is_active' => true,
            ]);
            if ($key !== 'safe_item') {
                IngredientPriceLog::query()->create([
                    'ingredient_id' => $items[$key]->id, 'price_type' => 'buy_market',
                    'old_price' => $buyPrice - 1000, 'new_price' => $buyPrice,
                    'changed_by' => $admin->id, 'reason' => 'Uji threshold', 'recorded_at' => '2026-12-10 08:00:00',
                ]);
            }
        }

        $priceMap = [
            $items['null_price']->id => ['name' => $items['null_price']->name, 'unit' => 'kg', 'price' => null],
            $items['zero_price']->id => ['name' => $items['zero_price']->name, 'unit' => 'kg', 'price' => 0],
            $items['loss_item']->id => ['name' => $items['loss_item']->name, 'unit' => 'kg', 'price' => 100000],
            $items['zero_margin_item']->id => ['name' => $items['zero_margin_item']->name, 'unit' => 'kg', 'price' => 100000],
            $items['alert_item']->id => ['name' => $items['alert_item']->name, 'unit' => 'kg', 'price' => 100000],
            $items['caution_item']->id => ['name' => $items['caution_item']->name, 'unit' => 'kg', 'price' => 100000],
            $items['safe_item']->id => ['name' => $items['safe_item']->name, 'unit' => 'kg', 'price' => 100000],
        ];
        DB::table('price_periods')->insert([
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
            'prices' => json_encode($priceMap, JSON_THROW_ON_ERROR),
            'published_at' => now(), 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-NULL-PRICE', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-10',
            'receipt_date' => '2026-12-10', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-10 09:00:00',
        ]);
        foreach (['null_price' => 25000, 'zero_price' => 25000, 'loss_item' => 100001, 'zero_margin_item' => 100000, 'alert_item' => 90004, 'caution_item' => 85004, 'safe_item' => 85000] as $k => $unitPrice) {
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $receipt->id, 'ingredient_id' => $items[$k]->id,
                'quantity' => 5, 'unit' => 'kg', 'unit_price' => $unitPrice, 'condition' => MaterialCondition::Baik,
            ]);
        }

        $res = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $props = $res->viewData('page')['props'];

        $riskByName = collect($props['purchasePriceAnalytics']['items'])->keyBy('name');
        $this->assertSame('missing_sell_price', $riskByName['BI null_price']['indicator_code']);
        $this->assertNull($riskByName['BI null_price']['active_sell_price']);
        $this->assertSame('zero_sell_price', $riskByName['BI zero_price']['indicator_code']);
        $this->assertSame('safe', $riskByName['BI safe_item']['indicator_code']);

        // Market trend panel lama menggunakan klasifikasi 7-level PRD yang sama (berbasis nilai mentah sebelum pembulatan)
        $trendByName = collect($props['marketTrendAnalytics'])->keyBy('name');
        $this->assertSame('missing_sell_price', $trendByName['BI null_price']['margin_alert']);
        $this->assertSame('zero_sell_price', $trendByName['BI zero_price']['margin_alert']);
        $this->assertNull($trendByName['BI zero_price']['spread_pct']);
        $this->assertSame('loss', $trendByName['BI loss_item']['margin_alert']);
        $this->assertSame('zero_margin', $trendByName['BI zero_margin_item']['margin_alert']);
        $this->assertSame('alert', $trendByName['BI alert_item']['margin_alert']);
        $this->assertSame('caution', $trendByName['BI caution_item']['margin_alert']);
    }

    public function test_review_hardening_guards_soft_deleted_stock_conserves_correction_cogs_gates_customer_nota_and_trend_data(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Review Guard', 'is_active' => true]);
        $customer = User::factory()->customer()->create(['customer_id' => $rs->id, 'status' => 'aktif']);
        $vendor = Supplier::query()->create(['name' => 'Vendor Review Guard', 'is_active' => true]);
        $receiptService = app(MaterialReceiptService::class);

        // 1. Soft-deleted ingredient MUST block delivery atomically before any stock mutation
        $deletedIng = Ingredient::query()->create([
            'name' => 'Ayam Arsip', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 5,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 150000, 'is_active' => true,
        ]);
        $delOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-SOFTDEL-01', 'nota_number' => 'NT-SOFTDEL-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $delItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $delOrder->id, 'ingredient_id' => $deletedIng->id, 'raw_item_name' => $deletedIng->name,
            'unit' => 'kg', 'quantity' => 3, 'unit_sell_price' => 45000, 'unit_cost_price' => 30000,
            'unit_cost_snapshot' => 30000, 'subtotal_sell' => 135000, 'subtotal_cost' => 90000, 'is_cost_complete' => true,
        ]);
        $deletedIng->delete();

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $delOrder), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $delItem->id, 'delivered_quantity' => 3]],
        ])->assertSessionHas('error');
        $this->assertSame('confirmed', $delOrder->fresh()->status);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order', 'reference_id' => $delOrder->id,
        ]);

        // Harga master saja tidak menghasilkan tren. Uji ambang dengan nota terverifikasi.
        $noBuyIng = Ingredient::query()->create([
            'name' => 'A0 Tanpa Harga Beli', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0,
            'standard_price' => 0, 'is_active' => true,
        ]);
        $mismatchIng = Ingredient::query()->create([
            'name' => 'A1 Satuan Ikat', 'unit' => 'ikat', 'minimum_stock' => 0, 'current_stock' => 0,
            'standard_price' => 5000, 'is_active' => true,
        ]);
        $exact10Ing = Ingredient::query()->create([
            'name' => 'A2 Exact 10', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0,
            'standard_price' => 9000.36, 'is_active' => true,
        ]);
        $exact15Ing = Ingredient::query()->create([
            'name' => 'A3 Exact 15', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0,
            'standard_price' => 8500.34, 'is_active' => true,
        ]);

        // Buat price period dengan satuan 'kg' untuk semua termasuk mismatchIng (master unit 'ikat')
        DB::table('price_periods')->insert([
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
            'prices' => json_encode([
                $noBuyIng->id => ['name' => $noBuyIng->name, 'unit' => 'kg', 'price' => 100000],
                $mismatchIng->id => ['name' => $mismatchIng->name, 'unit' => 'kg', 'price' => 50000],
                $exact10Ing->id => ['name' => $exact10Ing->name, 'unit' => 'kg', 'price' => 10000.40],
                $exact15Ing->id => ['name' => $exact15Ing->name, 'unit' => 'kg', 'price' => 10000.40],
            ], JSON_THROW_ON_ERROR),
            'published_at' => now(), 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertInertia(fn (Assert $page) => $page->has('marketTrendAnalytics', 0));
        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-THRESHOLD', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-10',
            'receipt_date' => '2026-12-10', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-10 09:00:00',
        ]);
        foreach ([$mismatchIng, $exact10Ing, $exact15Ing] as $item) {
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $receipt->id, 'ingredient_id' => $item->id,
                'quantity' => 1, 'unit' => $item->unit, 'unit_price' => $item->standard_price, 'condition' => MaterialCondition::Baik,
            ]);
        }
        $fallbackRes = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $fallbackTrends = collect($fallbackRes->viewData('page')['props']['marketTrendAnalytics'])->keyBy('name');
        $this->assertFalse($fallbackTrends->has('A0 Tanpa Harga Beli'));
        $this->assertSame('unit_mismatch', $fallbackTrends['A1 Satuan Ikat']['margin_alert']);
        $this->assertNull($fallbackTrends['A1 Satuan Ikat']['spread_rp']);
        $this->assertSame('caution', $fallbackTrends['A2 Exact 10']['margin_alert']);
        $this->assertSame('safe', $fallbackTrends['A3 Exact 15']['margin_alert']);

        // 2. Positive correction exhausting stock (5@30k -> buy 5@50k -> edit 5->10): COGS 400k, inventory 0, zero rupiah lost
        $consIng = Ingredient::query()->create([
            'name' => 'Ayam Konservasi', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 5,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 150000, 'is_active' => true,
        ]);
        $consOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-CONS-01', 'nota_number' => 'NT-CONS-01', 'customer_id' => $rs->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $consItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $consOrder->id, 'ingredient_id' => $consIng->id, 'raw_item_name' => $consIng->name,
            'unit' => 'kg', 'quantity' => 10, 'unit_sell_price' => 55000, 'unit_cost_price' => 30000,
            'unit_cost_snapshot' => 30000, 'subtotal_sell' => 275000, 'subtotal_cost' => 150000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $consOrder), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $consItem->id, 'delivered_quantity' => 5]],
        ])->assertSessionHas('success');

        $buy5 = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $consIng->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 50000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($buy5, $gudang);

        $this->actingAs($admin)->post(route('supply-orders.fulfill', $consOrder), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang terverifikasi',
            'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $consItem->id, 'delivered_quantity' => 10]],
        ])->assertSessionHas('success');
        $consIng->refresh();
        $consItem->refresh();
        $this->assertEquals(0.0, (float) $consIng->current_stock);
        $this->assertEquals(0.0, (float) $consIng->inventory_value);
        $this->assertNull($consIng->average_unit_cost);
        $this->assertFalse($consIng->cost_incomplete);
        $this->assertEquals(400000.0, (float) $consItem->subtotal_cost);
        $this->assertEquals(40000.0, (float) $consItem->unit_cost_snapshot);
        $this->assertTrue($consItem->is_cost_complete);

        // 3. confirmReceipt handles descending ingredient_id & duplicate lines cleanly with sorted upfront lock
        $ingLow = Ingredient::query()->create([
            'name' => 'Lock Low', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0,
            'standard_price' => 0, 'is_active' => true,
        ]);
        $ingHigh = Ingredient::query()->create([
            'name' => 'Lock High', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 0,
            'standard_price' => 0, 'is_active' => true,
        ]);
        $multiRc = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-13',
            'items' => [
                ['ingredient_id' => $ingHigh->id, 'quantity' => 2, 'unit' => 'kg', 'unit_price' => 20000, 'condition' => MaterialCondition::Baik->value],
                ['ingredient_id' => $ingLow->id, 'quantity' => 3, 'unit' => 'kg', 'unit_price' => 10000, 'condition' => MaterialCondition::Baik->value],
                ['ingredient_id' => $ingHigh->id, 'quantity' => 2, 'unit' => 'kg', 'unit_price' => 30000, 'condition' => MaterialCondition::Baik->value],
            ],
        ], $admin);
        $receiptService->confirmReceipt($multiRc, $gudang);
        $this->assertEquals(4.0, (float) $ingHigh->fresh()->current_stock);
        $this->assertEquals(100000.0, (float) $ingHigh->fresh()->inventory_value);
        $this->assertEquals(25000.0, (float) $ingHigh->fresh()->average_unit_cost);
        $this->assertEquals(3.0, (float) $ingLow->fresh()->current_stock);
        $this->assertEquals(30000.0, (float) $ingLow->fresh()->inventory_value);

        // 4. Customer MUST NOT download Nota PDF for confirmed (non-delivered) order; allowed once delivered
        $confirmedOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-CUST-CONF', 'nota_number' => 'NT-CUST-CONF', 'customer_id' => $rs->id,
            'order_date' => '2026-12-14', 'delivery_date' => '2026-12-15', 'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $this->actingAs($customer)->get(route('supply-orders.nota-pdf', $confirmedOrder))->assertForbidden();
        $this->actingAs($customer)->get(route('portal.orders.show', $confirmedOrder))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('order.nota_pdf_url', null));
        $this->actingAs($admin)->get(route('supply-orders.nota-pdf', $confirmedOrder))->assertOk();
        $this->actingAs($gudang)->get(route('supply-orders.nota-pdf', $confirmedOrder))->assertOk();

        $confirmedOrder->update(['status' => 'delivered', 'delivered_at' => now()]);
        $this->actingAs($customer)->get(route('supply-orders.nota-pdf', $confirmedOrder))->assertOk();
        $this->actingAs($customer)->get(route('portal.orders.show', $confirmedOrder))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('order.nota_pdf_url', route('supply-orders.nota-pdf', $confirmedOrder)));
    }

    public function test_qa_hardening_market_price_validation_optional_reason_full_volatile_options_and_seeded_fixtures(): void
    {
        $this->seed(PtMasDemoSeeder::class);
        $admin = User::query()->where('email', 'admin@ptmas.test')->firstOrFail();
        $ing = Ingredient::query()->where('is_active', true)->firstOrFail();

        // M-2: ingredient_id array ditolak
        $this->actingAs($admin)->post(route('admin.market-prices.update'), [
            'ingredient_id' => [$ing->id], 'new_buy_price' => 25000,
        ])->assertSessionHasErrors('ingredient_id');

        // M-4: update market price tanpa key reason tidak crash 500 dan memakai alasan default
        $this->actingAs($admin)->post(route('admin.market-prices.update'), [
            'ingredient_id' => $ing->id, 'new_buy_price' => 26000,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('ingredient_price_logs', [
            'ingredient_id' => $ing->id,
            'new_price' => 26000,
            'reason' => 'Update harga beli pasar harian oleh Owner/Admin',
        ]);

        // M-5 & L-3: volatileOptions memuat seluruh 294 SKU aktif & prop today dikirim dari server (WIB)
        $res = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => now()->format('Y-m')]))->assertOk();
        $props = $res->viewData('page')['props'];
        $this->assertCount(294, $props['volatileOptions']);
        $this->assertSame(today()->toDateString(), $props['today']);

        // L-2: seeder mengisi issued_at + audit_trail pada INV-202612-0001 dan prefix PO/RSSA untuk Malang
        $seededInv = MonthlyInvoice::query()->where('invoice_number', 'INV-202612-0001')->firstOrFail();
        $this->assertNotNull($seededInv->issued_at);
        $this->assertNotNull($seededInv->issued_by);
        $this->assertIsArray($seededInv->audit_trail);
        $this->assertNotEmpty($seededInv->audit_trail);
        $this->assertTrue(collect($seededInv->audit_trail)->contains(static fn (array $e): bool => ($e['type'] ?? null) === 'issued'));

        $seededIntake = OrderIntake::query()->firstOrFail();
        $this->assertSame('PO/RSSA/2026/12/025', $seededIntake->external_po_number);
    }

    public function test_purchases_reconcile_the_note_with_good_and_damaged_quantities_once_per_receipt(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $warehouse = User::factory()->gudang()->create();
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $service = app(MaterialReceiptService::class);
        $receipt = $service->createDraft([
            'shop' => 'Pasar', 'purchase_date' => '2026-03-31', 'receipt_date' => '2026-04-01',
            'invoice_total' => 350000, 'items' => [[
                'ingredient_id' => $ingredient->id, 'unit' => 'kg', 'bought' => 10,
                'good_quantity' => 7, 'damaged_quantity' => 1, 'unit_price' => 35000,
            ]],
        ], $admin);
        $service->confirmReceipt($receipt, $warehouse);

        $this->actingAs($admin)->get('/admin/margin?period=2026-03')
            ->assertInertia(fn ($page) => $page
                ->where('timeReconciliation.period_purchases_total', 350000)
                ->where('timeReconciliation.period_received_total', 280000)
                ->where('timeReconciliation.period_purchase_difference', 70000)
                ->where('timeReconciliation.period_purchases_count', 1));
        $this->get('/admin/margin?period=2026-04')
            ->assertInertia(fn ($page) => $page
                ->where('timeReconciliation.period_purchases_total', 0)
                ->where('timeReconciliation.period_purchase_difference', 0));
        $this->assertEquals(7, $ingredient->refresh()->current_stock);
        $this->assertEquals(245000, $ingredient->inventory_value);
    }

    public function test_receipt_precision_and_conflicting_prices_are_independent_of_input_order(): void
    {
        $this->travelTo('2026-12-20');
        $admin = User::factory()->superAdmin()->create();
        $supplier = Supplier::query()->create(['name' => 'Pasar', 'is_active' => true]);
        $ingredient = Ingredient::factory()->create(['unit' => 'gram', 'is_active' => true]);
        $this->publishTestPrices([$ingredient->id => 35]);
        foreach ([35004, 28000, 42000] as $index => $price) {
            $receipt = MaterialReceipt::query()->create([
                'receipt_number' => "RC-PREC-$index", 'supplier_id' => $supplier->id,
                'receipt_date' => '2026-12-19', 'purchase_date' => '2026-12-19',
                'status' => MaterialReceiptStatus::Confirmed, 'created_by' => $admin->id,
                'confirmed_at' => now(), 'confirmed_by' => $admin->id,
            ]);
            MaterialReceiptDetail::query()->create([
                'material_receipt_id' => $receipt->id, 'ingredient_id' => $ingredient->id,
                'quantity' => 1, 'unit' => 'kg', 'unit_price' => $price, 'condition' => MaterialCondition::Baik,
            ]);
            $props = $this->actingAs($admin)->get('/admin/margin?period=2026-12')->assertOk()->viewData('page')['props'];
            $trend = $props['marketTrendAnalytics'][0];
            $expected = $index === 0 ? 'loss' : 'ambiguous_price';
            $this->assertSame($expected, $trend['margin_alert']);
            $this->assertSame($expected, $props['purchasePriceAnalytics']['items'][0]['indicator_code']);
            $this->assertCount($index + 1, $trend['points']);
            if ($index > 0) {
                $this->assertNull($trend['current_buy_price']);
                $this->assertNull($trend['buy_change_pct']);
                $this->assertNull($trend['spread_pct']);
            }
        }
    }

    public function test_note_price_matches_physical_precision_and_missing_price_is_not_a_shortage(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $service = app(MaterialReceiptService::class);
        $receipt = $service->createDraft([
            'shop' => 'Pasar', 'purchase_date' => '2026-03-31', 'receipt_date' => '2026-03-31',
            'invoice_total' => 100003.30, 'items' => [[
                'ingredient_id' => $ingredient->id, 'unit' => 'kg', 'bought' => 10,
                'good_quantity' => 8, 'unit_price' => 10000.333,
            ]],
        ], $admin);
        $service->confirmReceipt($receipt, User::factory()->gudang()->create());
        $this->actingAs($admin)->get('/admin/margin?period=2026-03')->assertInertia(fn (Assert $page) => $page
            ->where('timeReconciliation.period_received_total', 80002.64)
            ->where('timeReconciliation.period_purchase_difference', 20000.66));
        $receipt->details()->update(['unit_price' => 15000]);
        $this->get('/admin/margin?period=2026-03')->assertInertia(fn (Assert $page) => $page
            ->where('timeReconciliation.period_purchase_difference', 20000.66));
        $receipt->details()->update(['unit_price' => null]);
        $this->get('/admin/margin?period=2026-03')->assertInertia(fn (Assert $page) => $page
            ->where('timeReconciliation.purchases_missing_price_count', 1)
            ->where('timeReconciliation.period_purchase_difference', 20000.66));
    }

    public function test_shortage_uses_the_verified_subtotal_for_fractional_quantities(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $service = app(MaterialReceiptService::class);
        $receipt = $service->createDraft([
            'shop' => 'Pasar', 'purchase_date' => '2026-03-31', 'receipt_date' => '2026-03-31',
            'invoice_total' => 35705.61, 'items' => [[
                'ingredient_id' => $ingredient->id, 'unit' => 'kg', 'bought' => 1.02,
                'good_quantity' => 1.01, 'unit_price' => 35005.50,
            ]],
        ], $admin);
        $service->confirmReceipt($receipt, User::factory()->gudang()->create());

        $this->actingAs($admin)->get('/admin/margin?period=2026-03')
            ->assertInertia(fn (Assert $page) => $page
                ->where('timeReconciliation.period_purchases_total', 35705.61)
                ->where('timeReconciliation.period_received_total', 35355.56)
                ->where('timeReconciliation.period_purchase_difference', 350.05));
    }

    public function test_market_trend_and_comparison_align_to_selected_month_sources_empty_state_and_delivery_accuracy(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $vendor = Supplier::query()->create(['name' => 'Vendor Tren', 'is_active' => true]);

        // Ayam hanya punya log Desember (tanpa data Nov atau sebelumnya) dan standard_price saat ini 40.000
        $ayam = Ingredient::query()->create([
            'name' => 'Ayam Tren', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10,
            'standard_price' => 40000, 'is_active' => true,
        ]);
        IngredientPriceLog::query()->create([
            'ingredient_id' => $ayam->id, 'price_type' => 'buy_market',
            'old_price' => 32000, 'new_price' => 38000,
            'changed_by' => $admin->id, 'reason' => 'Naik Desember', 'recorded_at' => '2026-12-10 08:00:00',
        ]);

        // November tanpa sumber log pasar / nota pembelian: grafik kosong, tanpa log Des, tanpa tanggal sintetis, akurasi kirim null
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-11']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('marketTrendAnalytics', 0)
                ->has('priceComparisonChart.labels', 0)
                ->has('priceComparisonChart.buyPrices', 0)
                ->where('fulfillmentAnalytics.delivered_lines_count', 0)
                ->where('fulfillmentAnalytics.fulfillment_accuracy_pct', null)
                ->where('fulfillmentAnalytics.return_line_rate_pct', null)
                ->where('fulfillmentAnalytics.return_volume_rate_pct', null)
            );

        // Log pasar dan harga master tanpa nota tidak membentuk tren.
        $decRes = $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk();
        $decProps = $decRes->viewData('page')['props'];
        $this->assertSame([], $decProps['marketTrendAnalytics']);
        $this->assertSame([], $decProps['priceComparisonChart']['buyPrices']);

        // Tambah carry-over log Okt (Beras), nota beli Nov + Des (Bawang), nota beli gram->kg (Gula), dan log lebih baru dari nota Nov (Cabai)
        $beras = Ingredient::query()->create(['name' => 'Beras Tren', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 16000, 'is_active' => true]);
        IngredientPriceLog::query()->create([
            'ingredient_id' => $beras->id, 'price_type' => 'buy_market',
            'old_price' => 12000, 'new_price' => 13000,
            'changed_by' => $admin->id, 'reason' => 'Harga Okt', 'recorded_at' => '2026-10-15 08:00:00',
        ]);
        IngredientPriceLog::query()->create([
            'ingredient_id' => $beras->id, 'price_type' => 'buy_market',
            'old_price' => 13000, 'new_price' => 15000,
            'changed_by' => $admin->id, 'reason' => 'Harga Des', 'recorded_at' => '2026-12-05 08:00:00',
        ]);

        $bawang = Ingredient::query()->create(['name' => 'Bawang Tren', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 36000, 'is_active' => true]);
        $gula = Ingredient::query()->create(['name' => 'Gula Tren', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 20000, 'is_active' => true]);
        DB::table('price_periods')->insert([
            'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30',
            'prices' => json_encode([$gula->id => ['name' => $gula->name, 'unit' => 'gram', 'price' => 20]], JSON_THROW_ON_ERROR),
            'published_at' => '2026-11-01', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $cabai = Ingredient::query()->create(['name' => 'Cabai Tren', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10, 'standard_price' => 52000, 'is_active' => true]);
        IngredientPriceLog::query()->create([
            'ingredient_id' => $cabai->id, 'price_type' => 'buy_market',
            'old_price' => 40000, 'new_price' => 42000,
            'changed_by' => $admin->id, 'reason' => 'Log setelah nota', 'recorded_at' => '2026-11-25 08:00:00',
        ]);

        $rcNov = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-TREN-NOV', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-11-12',
            'receipt_date' => '2026-11-12', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-11-12 09:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcNov->id, 'ingredient_id' => $bawang->id,
            'quantity' => 5, 'unit' => 'kg', 'unit_price' => 28000, 'condition' => MaterialCondition::Baik,
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcNov->id, 'ingredient_id' => $gula->id,
            'quantity' => 1000, 'unit' => 'gram', 'unit_price' => 18, 'condition' => MaterialCondition::Baik,
        ]);

        $rcNovLate = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-TREN-NOV2', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-11-20',
            'receipt_date' => '2026-11-20', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-11-20 09:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcNovLate->id, 'ingredient_id' => $cabai->id,
            'quantity' => 4, 'unit' => 'kg', 'unit_price' => 48000, 'condition' => MaterialCondition::Baik,
        ]);

        $rcDec = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-TREN-DEC', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-08',
            'receipt_date' => '2026-12-08', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-08 09:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcDec->id, 'ingredient_id' => $bawang->id,
            'quantity' => 5, 'unit' => 'kg', 'unit_price' => 35000, 'condition' => MaterialCondition::Baik,
        ]);

        $novRes = $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-11']))
            ->assertOk();
        $novProps = $novRes->viewData('page')['props'];
        $byName = collect($novProps['marketTrendAnalytics'])->keyBy('name');

        $this->assertFalse($byName->has('Ayam Tren'));

        $this->assertFalse($byName->has('Beras Tren'));

        $this->assertSame('purchase_receipt', $byName['Bawang Tren']['price_source']);
        $this->assertSame('Harga beli nota', $byName['Bawang Tren']['price_source_label']);
        $this->assertFalse($byName['Bawang Tren']['is_carry_over']);
        $this->assertEquals(28000.0, (float) $byName['Bawang Tren']['current_buy_price']);
        $this->assertSame('2026-11-12', $byName['Bawang Tren']['latest_price_date']);
        $this->assertSame('RC-TREN-NOV', $byName['Bawang Tren']['points'][0]['receipt_number']);

        $this->assertSame('purchase_receipt', $byName['Gula Tren']['price_source']);
        $this->assertEquals(18000.0, (float) $byName['Gula Tren']['current_buy_price']);
        $this->assertEquals(20000, $byName['Gula Tren']['contract_price']);
        $this->assertEquals(20000, $byName['Gula Tren']['points'][0]['contract_price']);
        $this->assertEquals(2000, $byName['Gula Tren']['spread_rp']);

        $this->assertSame('purchase_receipt', $byName['Cabai Tren']['price_source']);
        $this->assertEquals(48000.0, (float) $byName['Cabai Tren']['current_buy_price']);
        $this->assertSame('2026-11-20', $byName['Cabai Tren']['latest_price_date']);

        $pointsJson = json_encode($novProps['marketTrendAnalytics'], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('2026-12-', $pointsJson);

        foreach (Ingredient::factory()->count(6)->create(['is_active' => true]) as $older) {
            IngredientPriceLog::query()->create([
                'ingredient_id' => $older->id, 'price_type' => 'buy_market',
                'old_price' => 10000, 'new_price' => 12000, 'changed_by' => $admin->id,
                'reason' => 'Harga lama', 'recorded_at' => '2026-09-10 08:00:00',
            ]);
        }
        $response = $this->get(route('admin.margin.index', ['period' => '2026-11']))->assertOk();
        $visible = collect($response->viewData('page')['props']['marketTrendAnalytics'])->pluck('name');
        $this->assertContains('Bawang Tren', $visible);
        $this->assertContains('Gula Tren', $visible);
    }

    public function test_physical_receipt_allocations_integrate_without_altering_hpp_n_plus_one_or_role_leak(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alokasi A', 'city' => 'Malang']);
        $rsB = Customer::factory()->create(['name' => 'RS Alokasi B', 'city' => 'Surabaya']);
        $customerUser = User::factory()->customer($rsA->id)->create();
        $vendorA = Supplier::query()->create(['name' => 'Vendor Satu', 'is_active' => true]);
        $vendorB = Supplier::query()->create(['name' => 'Vendor Dua', 'is_active' => true]);

        $ayam = Ingredient::query()->create([
            'name' => 'Ayam Alokasi', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 0,
            'standard_price' => 30000, 'selling_price' => 45000, 'is_active' => true,
        ]);
        $telur = Ingredient::query()->create([
            'name' => 'Telur Alokasi', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 0,
            'standard_price' => 25000, 'selling_price' => 32000, 'is_active' => true,
        ]);
        $beras = Ingredient::query()->create([
            'name' => 'Beras Tanpa Alokasi', 'unit' => 'kg', 'minimum_stock' => 1, 'current_stock' => 10,
            'standard_price' => 12000, 'selling_price' => 16000, 'is_active' => true,
        ]);

        $receiptService = app(MaterialReceiptService::class);
        $rc1 = $receiptService->createDraft([
            'supplier_id' => $vendorA->id, 'purchase_date' => '2026-12-05', 'receipt_date' => '2026-12-05',
            'items' => [['ingredient_id' => $ayam->id, 'quantity' => 10, 'unit' => 'kg', 'unit_price' => 30000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($rc1, $gudang);

        $rc2 = $receiptService->createDraft([
            'supplier_id' => $vendorB->id, 'purchase_date' => '2026-12-06', 'receipt_date' => '2026-12-06',
            'items' => [
                ['ingredient_id' => $ayam->id, 'quantity' => 15, 'unit' => 'kg', 'unit_price' => 36000, 'condition' => MaterialCondition::Baik->value],
                ['ingredient_id' => $telur->id, 'quantity' => 10, 'unit' => 'kg', 'unit_price' => 25000, 'condition' => MaterialCondition::Baik->value],
            ],
        ], $admin);
        $receiptService->confirmReceipt($rc2, $gudang);

        // Draft (belum terkonfirmasi) tidak boleh muncul di alokasi fisik aktual
        $draftRc = $receiptService->createDraft([
            'supplier_id' => $vendorA->id, 'purchase_date' => '2026-12-07', 'receipt_date' => '2026-12-07',
            'items' => [['ingredient_id' => $beras->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 11000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);

        // Order RS A: Ayam 12 kg (HPP historis sengaja berbeda Rp31.000/kg = 372.000) & Telur 5 kg (HPP 125.000)
        $orderA = SupplyOrder::query()->create([
            'order_number' => 'SO-ALLOC-A', 'nota_number' => 'NT-ALLOC-A', 'external_po_number' => 'PO-RS-001',
            'customer_id' => $rsA->id, 'order_date' => '2026-12-07', 'delivery_date' => '2026-12-08',
            'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $itemAAyam = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 12, 'delivered_quantity' => 12, 'unit_sell_price' => 45000,
            'unit_cost_price' => 31000, 'unit_cost_snapshot' => 31000, 'subtotal_sell' => 540000, 'subtotal_cost' => 372000, 'is_cost_complete' => true,
        ]);
        $itemATelur = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA->id, 'ingredient_id' => $telur->id, 'raw_item_name' => $telur->name,
            'unit' => 'kg', 'quantity' => 5, 'delivered_quantity' => 5, 'unit_sell_price' => 32000,
            'unit_cost_price' => 25000, 'unit_cost_snapshot' => 25000, 'subtotal_sell' => 160000, 'subtotal_cost' => 125000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderA), [
            'version' => 1,
            'status' => 'delivered', 'weight_confirmed' => true, 'realization_date' => '2026-12-08',
            'items' => [
                ['id' => $itemAAyam->id, 'delivered_quantity' => 12],
                ['id' => $itemATelur->id, 'delivered_quantity' => 5],
            ],
        ])->assertSessionHas('success');
        $itemAAyam->refresh()->update(['unit_cost_price' => 31000, 'unit_cost_snapshot' => 31000, 'subtotal_cost' => 372000]);
        $orderA->refresh()->recalculateTotals();

        // Order RS B: Ayam 8 kg (HPP 34.000/kg = 272.000) & Beras 4 kg tanpa alokasi (HPP 48.000)
        $orderB = SupplyOrder::query()->create([
            'order_number' => 'SO-ALLOC-B', 'nota_number' => 'NT-ALLOC-B', 'external_po_number' => 'PO-RS-002',
            'customer_id' => $rsB->id, 'order_date' => '2026-12-08', 'delivery_date' => '2026-12-09',
            'delivered_at' => '2026-12-09 10:00:00', 'status' => 'delivered', 'created_by' => $admin->id,
        ]);
        $itemBAyam = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 8, 'delivered_quantity' => 8, 'unit_sell_price' => 45000,
            'unit_cost_price' => 34000, 'unit_cost_snapshot' => 34000, 'subtotal_sell' => 360000, 'subtotal_cost' => 272000, 'is_cost_complete' => true,
        ]);
        $itemBBeras = SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id, 'ingredient_id' => $beras->id, 'raw_item_name' => $beras->name,
            'unit' => 'kg', 'quantity' => 4, 'delivered_quantity' => 4, 'unit_sell_price' => 16000,
            'unit_cost_price' => 12000, 'unit_cost_snapshot' => 12000, 'subtotal_sell' => 64000, 'subtotal_cost' => 48000, 'is_cost_complete' => true,
        ]);
        $orderB->recalculateTotals();

        $rc1AyamDetail = $rc1->details()->sole();
        $rc2AyamDetail = $rc2->details()->where('ingredient_id', $ayam->id)->sole();
        $rc2TelurDetail = $rc2->details()->where('ingredient_id', $telur->id)->sole();
        $draftBerasDetail = $draftRc->details()->sole();

        DB::table('receipt_allocations')->insert([
            ['material_receipt_detail_id' => $rc1AyamDetail->id, 'supply_order_item_id' => $itemAAyam->id, 'quantity' => 10, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()],
            ['material_receipt_detail_id' => $rc2AyamDetail->id, 'supply_order_item_id' => $itemAAyam->id, 'quantity' => 2, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()],
            ['material_receipt_detail_id' => $rc2AyamDetail->id, 'supply_order_item_id' => $itemBAyam->id, 'quantity' => 3, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()],
            ['material_receipt_detail_id' => $rc2TelurDetail->id, 'supply_order_item_id' => $itemATelur->id, 'quantity' => 5, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()],
            ['material_receipt_detail_id' => $draftBerasDetail->id, 'supply_order_item_id' => $itemBBeras->id, 'quantity' => 4, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $allocationQueries = array_filter($queries, static fn (array $q): bool => str_contains((string) ($q['query'] ?? ''), 'receipt_allocations'));
        $this->assertCount(1, $allocationQueries);

        $byItem = collect($res->viewData('page')['props']['ownerReport']['by_item'])->keyBy('name');

        // Ayam: alokasi parsial (15 dari 20 kg), HPP historis tetap 372.000 + 272.000 = 644.000, riwayat umum tetap terpisah
        $ayamRow = $byItem['Ayam Alokasi'];
        $this->assertTrue($ayamRow['physical_allocation_available']);
        $this->assertSame('partial', $ayamRow['physical_allocation_status']);
        $this->assertEquals(15.0, (float) $ayamRow['physical_allocated_qty']);
        $this->assertEquals(5.0, (float) $ayamRow['physical_unallocated_qty']);
        $this->assertEquals(644000.0, (float) $ayamRow['estimated_cogs']);
        $this->assertEquals(256000.0, (float) $ayamRow['estimated_gross_profit']);
        $this->assertCount(3, $ayamRow['physical_allocations']);
        $this->assertSame('RS Alokasi A', $ayamRow['physical_allocations'][0]['customer_name']);
        $this->assertSame('NT-ALLOC-A', $ayamRow['physical_allocations'][0]['nota_number']);
        $this->assertSame('PO-RS-001', $ayamRow['physical_allocations'][0]['external_po_number']);
        $this->assertEquals(10.0, (float) $ayamRow['physical_allocations'][0]['quantity']);
        $this->assertSame($rc1->receipt_number, $ayamRow['physical_allocations'][0]['receipt_number']);
        $this->assertSame(route('material-receipts.show', $rc1), $ayamRow['physical_allocations'][0]['receipt_url']);
        $this->assertSame(route('supply-orders.show', $orderA), $ayamRow['physical_allocations'][0]['order_url']);
        $this->assertSame('Vendor Satu', $ayamRow['physical_allocations'][0]['supplier_name']);
        $this->assertEquals(30000.0, (float) $ayamRow['physical_allocations'][0]['unit_price']);
        $this->assertCount(2, $ayamRow['purchase_sources']);

        // Telur: alokasi lengkap (5 dari 5 kg)
        $telurRow = $byItem['Telur Alokasi'];
        $this->assertTrue($telurRow['physical_allocation_available']);
        $this->assertSame('complete', $telurRow['physical_allocation_status']);
        $this->assertEquals(5.0, (float) $telurRow['physical_allocated_qty']);
        $this->assertEquals(0.0, (float) $telurRow['physical_unallocated_qty']);
        $this->assertCount(1, $telurRow['physical_allocations']);
        $this->assertEquals(125000.0, (float) $telurRow['estimated_cogs']);

        // Beras: hanya tertaut ke draft -> tidak dianggap alokasi fisik terkonfirmasi
        $berasRow = $byItem['Beras Tanpa Alokasi'];
        $this->assertFalse($berasRow['physical_allocation_available']);
        $this->assertSame('none', $berasRow['physical_allocation_status']);
        $this->assertSame([], $berasRow['physical_allocations']);

        // Isolasi role: gudang & customer tetap 403 di dashboard/margin dan tidak bocor field alokasi finansial/harga beli
        $this->actingAs($gudang)->get(route('admin.margin.index', ['period' => '2026-12']))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.dashboard', ['period' => '2026-12']))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.margin.index', ['period' => '2026-12']))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.dashboard', ['period' => '2026-12']))->assertForbidden();

        foreach ([
            [$gudang, route('supply-orders.show', $orderA)],
            [$gudang, route('material-receipts.show', $rc1)],
            [$customerUser, route('portal.orders.show', $orderA)],
        ] as [$actor, $url]) {
            $json = json_encode($this->actingAs($actor)->get($url)->assertOk()->viewData('page')['props'], JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('physical_allocations', $json);
            $this->assertStringNotContainsString('physical_allocation_available', $json);
            $this->assertStringNotContainsString('36000', $json);
            $this->assertStringNotContainsString('31000', $json);
        }

        $this->actingAs($admin)->post(route('supply-orders.fulfill', $orderA), [
            'version' => 1,
            'reason' => 'Koreksi hasil timbang akhir', 'status' => 'delivered', 'weight_confirmed' => true, 'items' => [
                ['id' => $itemAAyam->id, 'delivered_quantity' => 8],
                ['id' => $itemATelur->id, 'delivered_quantity' => 5],
            ],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertEquals(8, $itemAAyam->refresh()->delivered_quantity);
        $this->assertEquals(8, DB::table('receipt_allocations')->where('supply_order_item_id', $itemAAyam->id)->sum('quantity'));

        DB::table('receipt_allocations')->where('supply_order_item_id', $itemAAyam->id)->update(['quantity' => 10]);
        $props = $this->actingAs($admin)->get('/admin/margin?period=2026-12')->viewData('page')['props'];
        $this->assertSame('excess', collect($props['ownerReport']['by_item'])->firstWhere('ingredient_id', $ayam->id)['physical_allocation_status']);
    }

    public function test_task24_two_rs_reconciliation_benchmark_matches_summary_report_and_hospital_chart(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS A Sintetis', 'city' => 'Malang', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS B Sintetis', 'city' => 'Surabaya', 'is_active' => true]);

        $ayam = Ingredient::query()->create([
            'name' => 'Ayam Rekonsiliasi', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 10,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 300000, 'is_active' => true,
        ]);

        // RS A: nota 1 (1,03 kg x 40.000 = 41.200, HPP 30.900) dan nota 2 (1,20 kg x 40.000 = 48.000, HPP 36.000)
        $orderA1 = SupplyOrder::query()->create([
            'order_number' => 'SO-T24-A1', 'nota_number' => 'NT-T24-A1', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-09', 'delivery_date' => '2026-12-10', 'delivered_at' => '2026-12-10 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 41200, 'total_cost_amount' => 30900, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA1->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1.03, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 41200, 'subtotal_cost' => 30900, 'is_cost_complete' => true,
        ]);

        $orderA2 = SupplyOrder::query()->create([
            'order_number' => 'SO-T24-A2', 'nota_number' => 'NT-T24-A2', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-14', 'delivery_date' => '2026-12-15', 'delivered_at' => '2026-12-15 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 48000, 'total_cost_amount' => 36000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderA2->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1.20, 'delivered_quantity' => 1.20, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 48000, 'subtotal_cost' => 36000, 'is_cost_complete' => true,
        ]);

        $invA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-T24A', 'customer_id' => $rsA->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-28', 'due_date' => '2027-01-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -1200, 'total_amount' => 88000, 'nota_count' => 2,
            'issued_at' => '2026-12-28 10:00:00',
        ]);
        $orderA1->update(['monthly_invoice_id' => $invA->id]);
        $orderA2->update(['monthly_invoice_id' => $invA->id]);

        // RS B: 1 kg x 45.000 = 45.000, HPP 30.000, tanpa koreksi
        $orderB = SupplyOrder::query()->create([
            'order_number' => 'SO-T24-B1', 'nota_number' => 'NT-T24-B1', 'customer_id' => $rsB->id,
            'order_date' => '2026-12-17', 'delivery_date' => '2026-12-18', 'delivered_at' => '2026-12-18 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 45000, 'total_cost_amount' => 30000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderB->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 45000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 45000, 'subtotal_cost' => 30000, 'is_cost_complete' => true,
        ]);

        OperationalExpense::query()->create([
            'expense_date' => '2026-12-20', 'category' => 'shipping', 'description' => 'Ongkir keluar RS A & RS B',
            'amount' => 6100, 'created_by' => $admin->id,
        ]);

        foreach ([route('admin.margin.index', ['period' => '2026-12']), route('admin.dashboard', ['period' => '2026-12'])] as $url) {
            $res = $this->actingAs($admin)->get($url)->assertOk();
            $res->assertInertia(fn (Assert $page) => $page
                ->where('summary.gross_revenue', 134200)
                ->where('summary.invoice_adjustment', -1200)
                ->where('summary.total_revenue', 133000)
                ->where('summary.total_cogs', 96900)
                ->where('summary.gross_profit', 36100)
                ->where('summary.gross_margin_pct', 27.14)
                ->where('summary.total_expenses', 6100)
                ->where('summary.operating_profit', 30000)
                ->where('summary.operating_margin_pct', 22.56)
                ->where('summary.is_cost_complete', true)
                ->where('ownerReport.business.gross_revenue', 134200)
                ->where('ownerReport.business.invoice_adjustment', -1200)
                ->where('ownerReport.business.total_revenue', 133000)
                ->where('ownerReport.business.estimated_cogs', 96900)
                ->where('ownerReport.business.estimated_gross_profit', 36100)
                ->where('ownerReport.business.estimated_gross_margin_pct', 27.14)
                ->where('ownerReport.business.operational_expenses', 6100)
                ->where('ownerReport.business.estimated_operating_profit', 30000)
                ->where('ownerReport.business.estimated_operating_margin_pct', 22.56)
                ->where('ownerReport.unallocated_invoice_adjustment', -1200)
                ->where('ownerReport.by_hospital.0.customer_id', $rsA->id)
                ->where('ownerReport.by_hospital.0.gross_revenue', 89200)
                ->where('ownerReport.by_hospital.0.invoice_adjustment', -1200)
                ->where('ownerReport.by_hospital.0.revenue', 88000)
                ->where('ownerReport.by_hospital.0.estimated_cogs', 66900)
                ->where('ownerReport.by_hospital.0.estimated_gross_profit', 21100)
                ->where('ownerReport.by_hospital.0.estimated_gross_margin_pct', 23.98)
                ->where('ownerReport.by_hospital.0.notas.0.revenue', 41200)
                ->where('ownerReport.by_hospital.0.notas.1.revenue', 48000)
                ->where('ownerReport.by_hospital.1.customer_id', $rsB->id)
                ->where('ownerReport.by_hospital.1.gross_revenue', 45000)
                ->where('ownerReport.by_hospital.1.invoice_adjustment', 0)
                ->where('ownerReport.by_hospital.1.revenue', 45000)
                ->where('ownerReport.by_hospital.1.estimated_cogs', 30000)
                ->where('ownerReport.by_hospital.1.estimated_gross_profit', 15000)
                ->where('ownerReport.by_hospital.1.estimated_gross_margin_pct', 33.33)
                ->where('revenueByHospital.0.customer_id', $rsA->id)
                ->where('revenueByHospital.0.gross_revenue', 89200)
                ->where('revenueByHospital.0.invoice_adjustment', -1200)
                ->where('revenueByHospital.0.revenue', 88000)
                ->where('revenueByHospital.0.cogs', 66900)
                ->where('revenueByHospital.0.margin', 21100)
                ->where('revenueByHospital.0.margin_pct', 23.98)
                ->where('revenueByHospital.1.customer_id', $rsB->id)
                ->where('revenueByHospital.1.gross_revenue', 45000)
                ->where('revenueByHospital.1.invoice_adjustment', 0)
                ->where('revenueByHospital.1.revenue', 45000)
                ->where('revenueByHospital.1.cogs', 30000)
                ->where('revenueByHospital.1.margin', 15000)
                ->where('revenueByHospital.1.margin_pct', 33.33)
                ->where('ownerReport.by_item.0.revenue', 134200)
                ->where('ownerReport.by_item.0.estimated_cogs', 96900)
                ->where('ownerReport.by_item.0.estimated_gross_profit', 37300)
            );
        }
    }

    public function test_task24_itemless_nota_mismatched_invoices_cross_month_incomplete_cost_and_zero_revenue(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS A Edge', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS B Edge', 'is_active' => true]);
        $rsC = Customer::factory()->create(['name' => 'RS C Lintas Bulan', 'is_active' => true]);

        $ayam = Ingredient::query()->create([
            'name' => 'Ayam Edge', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 20,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 600000, 'is_active' => true,
        ]);

        // --- Skenario A (2026-12): nota berbaris vs nota tanpa baris, invoice draf/periode beda/RS beda, dan pesanan batal ---
        $lined = SupplyOrder::query()->create([
            'order_number' => 'SO-EDGE-LINED', 'nota_number' => 'NT-EDGE-LINED', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-05', 'delivery_date' => '2026-12-06', 'delivered_at' => '2026-12-06 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 40000, 'total_cost_amount' => 30000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $lined->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 40000, 'subtotal_cost' => 30000, 'is_cost_complete' => true,
        ]);

        // Nota tanpa baris (total 10.000, HPP 6.000) -> masuk bruto RS & usaha, terpisah dari bruto by_item
        $itemless = SupplyOrder::query()->create([
            'order_number' => 'SO-EDGE-NOITEM', 'nota_number' => 'NT-EDGE-NOITEM', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-07', 'delivery_date' => '2026-12-08', 'delivered_at' => '2026-12-08 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 10000, 'total_cost_amount' => 6000, 'created_by' => $admin->id,
        ]);

        // Invoice draf (diabaikan)
        $draftInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-DRAFT-EDGE', 'customer_id' => $rsA->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-28', 'due_date' => '2027-01-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_DRAFT, 'adjustment_amount' => -5000, 'total_amount' => 35000, 'nota_count' => 1,
        ]);
        $lined->update(['monthly_invoice_id' => $draftInv->id]);

        // Invoice final periode berbeda (diabaikan di 2026-12)
        $wrongPeriodInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-WRONGPER-EDGE', 'customer_id' => $rsA->id, 'billing_period' => '2026-11',
            'issue_date' => '2026-11-28', 'due_date' => '2026-12-28', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -7000, 'total_amount' => 3000, 'nota_count' => 1,
            'issued_at' => '2026-11-28 08:00:00',
        ]);
        $itemless->update(['monthly_invoice_id' => $wrongPeriodInv->id]);

        // Nota ketiga terhubung ke invoice milik RS lain (diabaikan koreksinya karena customer_id tidak cocok)
        $wrongCustOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-EDGE-WRONGRS', 'nota_number' => 'NT-EDGE-WRONGRS', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-09', 'delivery_date' => '2026-12-10', 'delivered_at' => '2026-12-10 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 20000, 'total_cost_amount' => 15000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $wrongCustOrder->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 0.5, 'delivered_quantity' => 0.5, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 20000, 'subtotal_cost' => 15000, 'is_cost_complete' => true,
        ]);
        $wrongCustInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-WRONGCUST-EDGE', 'customer_id' => $rsB->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-28', 'due_date' => '2027-01-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -9000, 'total_amount' => 11000, 'nota_count' => 1,
            'issued_at' => '2026-12-28 08:00:00',
        ]);
        $wrongCustOrder->update(['monthly_invoice_id' => $wrongCustInv->id]);

        // Pesanan batal wajib diabaikan
        SupplyOrder::query()->create([
            'order_number' => 'SO-EDGE-CANCEL', 'nota_number' => 'NT-EDGE-CANCEL', 'customer_id' => $rsA->id,
            'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11',
            'status' => 'cancelled', 'total_sell_amount' => 50000, 'total_cost_amount' => 30000, 'created_by' => $admin->id,
        ]);

        // --- Skenario B (lintas bulan): PO Des, realisasi Jan + kontrak baru Jan, koreksi & lunas Feb ---
        DB::table('price_periods')->insert([
            [
                'customer_id' => $rsC->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
                'prices' => json_encode([$ayam->id => ['name' => $ayam->name, 'unit' => 'kg', 'price' => 40000]], JSON_THROW_ON_ERROR),
                'published_at' => '2026-12-01 00:00:00', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'customer_id' => $rsC->id, 'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31',
                'prices' => json_encode([$ayam->id => ['name' => $ayam->name, 'unit' => 'kg', 'price' => 55000]], JSON_THROW_ON_ERROR),
                'published_at' => '2027-01-01 00:00:00', 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
        $crossOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-EDGE-CROSS', 'nota_number' => 'NT-EDGE-CROSS', 'customer_id' => $rsC->id,
            'order_date' => '2026-12-28', 'delivery_date' => '2027-01-05', 'delivered_at' => '2027-01-05 09:00:00',
            'status' => 'delivered', 'total_sell_amount' => 40000, 'total_cost_amount' => 30000, 'created_by' => $admin->id,
        ]);
        $crossItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $crossOrder->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 40000, 'subtotal_cost' => 30000, 'is_cost_complete' => true,
        ]);
        $crossInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202701-CROSS', 'customer_id' => $rsC->id, 'billing_period' => '2027-01',
            'issue_date' => '2027-01-28', 'due_date' => '2027-02-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_PAID, 'adjustment_amount' => -2000, 'total_amount' => 38000, 'nota_count' => 1,
            'issued_at' => '2027-01-28 08:00:00', 'paid_date' => '2027-02-10', 'paid_amount' => 38000, 'paid_at' => '2027-02-10 10:00:00',
            'audit_trail' => [[
                'type' => 'correction', 'at' => '2027-02-05T10:00:00+07:00',
                'actor_id' => $admin->id, 'actor_name' => $admin->name,
                'delta_amount' => -2000, 'previous_total' => 40000, 'new_total' => 38000,
                'detail' => 'Koreksi susulan Februari',
            ]],
        ]);
        $crossOrder->update(['monthly_invoice_id' => $crossInv->id]);

        // --- Verifikasi 2026-12 ---
        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.gross_revenue', 70000)
                ->where('summary.invoice_adjustment', 0)
                ->where('summary.total_revenue', 70000)
                ->where('summary.total_cogs', 51000)
                ->where('ownerReport.by_item.0.revenue', 60000)
                ->where('ownerReport.by_hospital.0.customer_id', $rsA->id)
                ->where('ownerReport.by_hospital.0.revenue', 70000)
                ->has('ownerReport.invoice_discrepancies', 2)
                ->where('ownerReport.invoice_discrepancies.0.invoice_id', $wrongPeriodInv->id)
                ->where('ownerReport.invoice_discrepancies.0.invoice_number', 'INV-WRONGPER-EDGE')
                ->where('ownerReport.invoice_discrepancies.0.reason_code', 'period_mismatch')
                ->where('ownerReport.invoice_discrepancies.0.adjustment_amount', -7000)
                ->where('ownerReport.invoice_discrepancies.0.invoice_url', route('monthly-invoices.show', $wrongPeriodInv->id))
                ->has('ownerReport.invoice_discrepancies.0.orders', 1)
                ->where('ownerReport.invoice_discrepancies.0.orders.0.nota_number', 'NT-EDGE-NOITEM')
                ->where('ownerReport.invoice_discrepancies.0.orders.0.order_url', route('supply-orders.show', $itemless))
                ->where('ownerReport.invoice_discrepancies.1.invoice_id', $wrongCustInv->id)
                ->where('ownerReport.invoice_discrepancies.1.invoice_number', 'INV-WRONGCUST-EDGE')
                ->where('ownerReport.invoice_discrepancies.1.reason_code', 'customer_mismatch')
                ->where('ownerReport.invoice_discrepancies.1.adjustment_amount', -9000)
                ->where('ownerReport.invoice_discrepancies.1.invoice_url', route('monthly-invoices.show', $wrongCustInv->id))
                ->has('ownerReport.invoice_discrepancies.1.orders', 1)
                ->where('ownerReport.invoice_discrepancies.1.orders.0.nota_number', 'NT-EDGE-WRONGRS')
                ->where('ownerReport.invoice_discrepancies.1.orders.0.order_url', route('supply-orders.show', $wrongCustOrder))
                ->has('ownerReport.header_only_orders', 1)
                ->where('ownerReport.header_only_orders.0.order_id', $itemless->id)
                ->where('ownerReport.header_only_orders.0.nota_number', 'NT-EDGE-NOITEM')
                ->where('ownerReport.header_only_orders.0.revenue', 10000)
                ->where('ownerReport.header_only_orders.0.estimated_cogs', 6000)
                ->where('ownerReport.header_only_orders.0.is_cost_complete', true)
                ->where('ownerReport.header_only_orders.0.order_url', route('supply-orders.show', $itemless))
                ->where('timeReconciliation.realized_revenue', 70000)
                ->where('timeReconciliation.cash_in_total', 0)
                // Hanya wrongPeriodInv (3.000) + wrongCustInv (11.000) yang final & terbit <= 2026-12-31; draftInv diabaikan
                ->where('timeReconciliation.period_end_receivables_total', 14000)
            );

        // --- Verifikasi 2027-01: kontrak baru 55.000 tidak mengubah harga tersimpan (40.000) & HPP historis (30.000) ---
        $this->assertEquals(40000.0, (float) $crossItem->fresh()->unit_sell_price);
        $this->assertEquals(30000.0, (float) $crossItem->fresh()->unit_cost_snapshot);
        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.gross_revenue', 40000)
                ->where('summary.invoice_adjustment', -2000)
                ->where('summary.total_revenue', 38000)
                ->where('summary.total_cogs', 30000)
                ->where('summary.gross_profit', 8000)
                ->where('ownerReport.invoice_discrepancies', [])
                ->where('ownerReport.header_only_orders', [])
                ->where('timeReconciliation.realized_revenue', 38000)
                ->where('timeReconciliation.cash_in_total', 0)
                // Piutang akhir Januari = 3.000 + 11.000 + 40.000 (sebelum koreksi susulan Feb -2.000)
                ->where('timeReconciliation.period_end_receivables_total', 54000)
            );

        // --- Verifikasi 2027-02: kas masuk 38.000, piutang akhir Feb = 14.000 (invoice Des & Nov belum lunas) ---
        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2027-02']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('timeReconciliation.realized_revenue', 0)
                ->where('timeReconciliation.cash_in_total', 38000)
                ->where('timeReconciliation.period_end_receivables_total', 14000)
            );

        // --- Skenario C (2027-03): satu baris biaya hilang di RS A, RS B tetap lengkap ---
        $incOrderA = SupplyOrder::query()->create([
            'order_number' => 'SO-INC-A', 'nota_number' => 'NT-INC-A', 'customer_id' => $rsA->id,
            'order_date' => '2027-03-04', 'delivery_date' => '2027-03-05', 'delivered_at' => '2027-03-05 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 89200, 'total_cost_amount' => 30900, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $incOrderA->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1.03, 'delivered_quantity' => 1.03, 'unit_sell_price' => 40000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 41200, 'subtotal_cost' => 30900, 'is_cost_complete' => true,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $incOrderA->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1.20, 'delivered_quantity' => 1.20, 'unit_sell_price' => 40000,
            'unit_cost_price' => 0, 'unit_cost_snapshot' => null, 'subtotal_sell' => 48000, 'subtotal_cost' => 0, 'is_cost_complete' => false,
        ]);
        $incInvA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202703-INCA', 'customer_id' => $rsA->id, 'billing_period' => '2027-03',
            'issue_date' => '2027-03-28', 'due_date' => '2027-04-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -1200, 'total_amount' => 88000, 'nota_count' => 1,
            'issued_at' => '2027-03-28 08:00:00',
        ]);
        $incOrderA->update(['monthly_invoice_id' => $incInvA->id]);

        $compOrderB = SupplyOrder::query()->create([
            'order_number' => 'SO-COMP-B', 'nota_number' => 'NT-COMP-B', 'customer_id' => $rsB->id,
            'order_date' => '2027-03-04', 'delivery_date' => '2027-03-05', 'delivered_at' => '2027-03-05 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 45000, 'total_cost_amount' => 30000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $compOrderB->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 45000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 45000, 'subtotal_cost' => 30000, 'is_cost_complete' => true,
        ]);

        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2027-03']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 133000)
                ->where('summary.is_cost_complete', false)
                ->where('summary.total_cogs', null)
                ->where('summary.gross_profit', null)
                ->where('summary.gross_margin_pct', null)
                ->where('summary.operating_profit', null)
                ->where('summary.operating_margin_pct', null)
                ->where('ownerReport.by_hospital.0.customer_id', $rsA->id)
                ->where('ownerReport.by_hospital.0.revenue', 88000)
                ->where('ownerReport.by_hospital.0.is_cost_complete', false)
                ->where('ownerReport.by_hospital.0.estimated_cogs', null)
                ->where('ownerReport.by_hospital.0.estimated_gross_profit', null)
                ->where('ownerReport.by_hospital.0.estimated_gross_margin_pct', null)
                ->where('ownerReport.by_hospital.1.customer_id', $rsB->id)
                ->where('ownerReport.by_hospital.1.revenue', 45000)
                ->where('ownerReport.by_hospital.1.is_cost_complete', true)
                ->where('ownerReport.by_hospital.1.estimated_cogs', 30000)
                ->where('ownerReport.by_hospital.1.estimated_gross_profit', 15000)
                ->where('ownerReport.by_hospital.1.estimated_gross_margin_pct', 33.33)
                ->where('revenueByHospital.0.cogs', null)
                ->where('revenueByHospital.0.margin', null)
                ->where('revenueByHospital.0.margin_pct', null)
                ->where('revenueByHospital.1.cogs', 30000)
                ->where('revenueByHospital.1.margin', 15000)
                ->where('revenueByHospital.1.margin_pct', 33.33)
            );

        // --- Skenario D (2027-04 kosong & 2027-05 omzet nol): margin % wajib null ---
        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2027-04']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 0)
                ->where('summary.gross_margin_pct', null)
                ->where('summary.operating_margin_pct', null)
            );

        SupplyOrder::query()->create([
            'order_number' => 'SO-ZERO-REV', 'nota_number' => 'NT-ZERO-REV', 'customer_id' => $rsA->id,
            'order_date' => '2027-05-05', 'delivery_date' => '2027-05-06', 'delivered_at' => '2027-05-06 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 0, 'total_cost_amount' => 0, 'created_by' => $admin->id,
        ]);
        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2027-05']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 0)
                ->where('summary.is_cost_complete', true)
                ->where('summary.gross_margin_pct', null)
                ->where('summary.operating_margin_pct', null)
                ->where('ownerReport.by_hospital.0.estimated_gross_margin_pct', null)
                ->where('revenueByHospital.0.margin_pct', null)
            );
    }

    public function test_m1_unlinked_period_invoice_and_clean_period_discrepancies(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Unlinked M1', 'is_active' => true]);
        $item = Ingredient::query()->create([
            'name' => 'Beras M1', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 20,
            'standard_price' => 10000, 'average_unit_cost' => 10000, 'inventory_value' => 200000, 'is_active' => true,
        ]);

        // Invoice final periode 2026-12 dengan koreksi -5.000 tanpa order terkirim terhubung di periode itu
        $unlinked = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-UNLINKED-M1', 'customer_id' => $rs->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-28', 'due_date' => '2027-01-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -5000, 'total_amount' => 45000, 'nota_count' => 1,
            'issued_at' => '2026-12-28 08:00:00',
        ]);

        // Invoice draf periode 2026-12 dengan koreksi tetap diabaikan
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-DRAFT-UNLINKED-M1', 'customer_id' => $rs->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-29', 'due_date' => '2027-01-28', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_DRAFT, 'adjustment_amount' => -3000, 'total_amount' => 12000, 'nota_count' => 1,
        ]);

        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 0)
                ->where('summary.invoice_adjustment', 0)
                ->has('ownerReport.invoice_discrepancies', 1)
                ->where('ownerReport.invoice_discrepancies.0.invoice_id', $unlinked->id)
                ->where('ownerReport.invoice_discrepancies.0.invoice_number', 'INV-UNLINKED-M1')
                ->where('ownerReport.invoice_discrepancies.0.reason_code', 'unlinked_period_invoice')
                ->where('ownerReport.invoice_discrepancies.0.adjustment_amount', -5000)
                ->where('ownerReport.invoice_discrepancies.0.orders', [])
                ->where('ownerReport.header_only_orders', [])
            );

        // Periode normal 2027-01 dengan invoice cocok menghasilkan discrepancy & header_only_orders kosong
        $cleanOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-CLEAN-M1', 'nota_number' => 'NT-CLEAN-M1', 'customer_id' => $rs->id,
            'order_date' => '2027-01-10', 'delivery_date' => '2027-01-11', 'delivered_at' => '2027-01-11 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 30000, 'total_cost_amount' => 20000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $cleanOrder->id, 'ingredient_id' => $item->id, 'raw_item_name' => $item->name,
            'unit' => 'kg', 'quantity' => 2, 'delivered_quantity' => 2, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'unit_cost_snapshot' => 10000, 'subtotal_sell' => 30000, 'subtotal_cost' => 20000, 'is_cost_complete' => true,
        ]);
        $cleanInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-CLEAN-M1', 'customer_id' => $rs->id, 'billing_period' => '2027-01',
            'issue_date' => '2027-01-28', 'due_date' => '2027-02-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -2000, 'total_amount' => 28000, 'nota_count' => 1,
            'issued_at' => '2027-01-28 08:00:00',
        ]);
        $cleanOrder->update(['monthly_invoice_id' => $cleanInv->id]);

        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 28000)
                ->where('summary.invoice_adjustment', -2000)
                ->where('ownerReport.invoice_discrepancies', [])
                ->where('ownerReport.header_only_orders', [])
            );

        // Skenario lanjutan: period_and_customer_mismatch & mixed-order invoice (1 cocok, 1 RS beda -> is_adjustment_applied = true)
        $rsOther = Customer::factory()->create(['name' => 'RS Lain M1', 'is_active' => true]);

        $bothMismatchOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-BOTHMIS-M1', 'nota_number' => 'NT-BOTHMIS-M1', 'customer_id' => $rs->id,
            'order_date' => '2027-06-05', 'delivery_date' => '2027-06-06', 'delivered_at' => '2027-06-06 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 15000, 'total_cost_amount' => 10000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $bothMismatchOrder->id, 'ingredient_id' => $item->id, 'raw_item_name' => $item->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'unit_cost_snapshot' => 10000, 'subtotal_sell' => 15000, 'subtotal_cost' => 10000, 'is_cost_complete' => true,
        ]);
        $bothMismatchInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-BOTHMIS-M1', 'customer_id' => $rsOther->id, 'billing_period' => '2027-05',
            'issue_date' => '2027-05-28', 'due_date' => '2027-06-27', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -1000, 'total_amount' => 14000, 'nota_count' => 1,
            'issued_at' => '2027-05-28 08:00:00',
        ]);
        $bothMismatchOrder->update(['monthly_invoice_id' => $bothMismatchInv->id]);

        $mixedMatchOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-MIX-OK', 'nota_number' => 'NT-MIX-OK', 'customer_id' => $rs->id,
            'order_date' => '2027-06-10', 'delivery_date' => '2027-06-11', 'delivered_at' => '2027-06-11 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 30000, 'total_cost_amount' => 20000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $mixedMatchOrder->id, 'ingredient_id' => $item->id, 'raw_item_name' => $item->name,
            'unit' => 'kg', 'quantity' => 2, 'delivered_quantity' => 2, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'unit_cost_snapshot' => 10000, 'subtotal_sell' => 30000, 'subtotal_cost' => 20000, 'is_cost_complete' => true,
        ]);
        $mixedBadOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-MIX-BAD', 'nota_number' => 'NT-MIX-BAD', 'customer_id' => $rsOther->id,
            'order_date' => '2027-06-12', 'delivery_date' => '2027-06-13', 'delivered_at' => '2027-06-13 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 15000, 'total_cost_amount' => 10000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $mixedBadOrder->id, 'ingredient_id' => $item->id, 'raw_item_name' => $item->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 15000,
            'unit_cost_price' => 10000, 'unit_cost_snapshot' => 10000, 'subtotal_sell' => 15000, 'subtotal_cost' => 10000, 'is_cost_complete' => true,
        ]);
        $mixedInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-MIX-M1', 'customer_id' => $rs->id, 'billing_period' => '2027-06',
            'issue_date' => '2027-06-28', 'due_date' => '2027-07-28', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'adjustment_amount' => -4000, 'total_amount' => 26000, 'nota_count' => 2,
            'issued_at' => '2027-06-28 08:00:00',
        ]);
        $mixedMatchOrder->update(['monthly_invoice_id' => $mixedInv->id]);
        $mixedBadOrder->update(['monthly_invoice_id' => $mixedInv->id]);

        $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2027-06']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.gross_revenue', 60000)
                ->where('summary.invoice_adjustment', -4000)
                ->where('summary.total_revenue', 56000)
                ->has('ownerReport.invoice_discrepancies', 2)
                ->where('ownerReport.invoice_discrepancies.0.invoice_number', 'INV-BOTHMIS-M1')
                ->where('ownerReport.invoice_discrepancies.0.reason_code', 'period_and_customer_mismatch')
                ->where('ownerReport.invoice_discrepancies.0.is_adjustment_applied', false)
                ->where('ownerReport.invoice_discrepancies.1.invoice_number', 'INV-MIX-M1')
                ->where('ownerReport.invoice_discrepancies.1.reason_code', 'customer_mismatch')
                ->where('ownerReport.invoice_discrepancies.1.is_adjustment_applied', true)
                ->has('ownerReport.invoice_discrepancies.1.orders', 1)
                ->where('ownerReport.invoice_discrepancies.1.orders.0.nota_number', 'NT-MIX-BAD')
            );
    }

    public function test_m2_hospital_purchase_sources_fallback_filters_by_item_condition_and_date(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsEarly = Customer::factory()->create(['name' => 'RS Awal M2', 'is_active' => true]);
        $rsLate = Customer::factory()->create(['name' => 'RS Akhir M2', 'is_active' => true]);
        $customerUser = User::factory()->customer($rsEarly->id)->create();
        $vendor = Supplier::query()->create(['name' => 'Vendor Fallback M2', 'is_active' => true]);

        $ayam = Ingredient::query()->create([
            'name' => 'Ayam M2', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 20,
            'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 600000, 'is_active' => true,
        ]);
        $wortel = Ingredient::query()->create([
            'name' => 'Wortel M2', 'unit' => 'kg', 'minimum_stock' => 0, 'current_stock' => 20,
            'standard_price' => 12000, 'average_unit_cost' => 12000, 'inventory_value' => 240000, 'is_active' => true,
        ]);

        // Penerimaan 8 Des: Ayam Baik (masuk RS Awal & RS Akhir)
        $rcEarlyGood = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-M2-08-GOOD', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-08',
            'receipt_date' => '2026-12-08', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-08 08:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcEarlyGood->id, 'ingredient_id' => $ayam->id,
            'quantity' => 5, 'unit' => 'kg', 'unit_price' => 30000, 'condition' => MaterialCondition::Baik,
        ]);

        // Penerimaan 9 Des: Ayam Rusak (wajib dikecualikan) & Wortel Baik (hanya milik RS Akhir)
        $rcMixed = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-M2-09-MIX', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-09',
            'receipt_date' => '2026-12-09', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-09 08:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcMixed->id, 'ingredient_id' => $ayam->id,
            'quantity' => 2, 'unit' => 'kg', 'unit_price' => 28000, 'condition' => MaterialCondition::Rusak,
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcMixed->id, 'ingredient_id' => $wortel->id,
            'quantity' => 3, 'unit' => 'kg', 'unit_price' => 12000, 'condition' => MaterialCondition::Baik,
        ]);

        // Penerimaan 15 Des: Ayam Baik setelah pengiriman RS Awal (10 Des), tetapi sebelum pengiriman RS Akhir (20 Des)
        $rcLateGood = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-M2-15-LATE', 'supplier_id' => $vendor->id, 'purchase_date' => '2026-12-15',
            'receipt_date' => '2026-12-15', 'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id, 'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-15 08:00:00',
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $rcLateGood->id, 'ingredient_id' => $ayam->id,
            'quantity' => 4, 'unit' => 'kg', 'unit_price' => 35000, 'condition' => MaterialCondition::Baik,
        ]);

        // RS Awal: kirim 10 Des, hanya pesan Ayam (tanpa alokasi fisik)
        $orderEarly = SupplyOrder::query()->create([
            'order_number' => 'SO-M2-EARLY', 'nota_number' => 'NT-M2-EARLY', 'customer_id' => $rsEarly->id,
            'order_date' => '2026-12-09', 'delivery_date' => '2026-12-10', 'delivered_at' => '2026-12-10 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 45000, 'total_cost_amount' => 30000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderEarly->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 45000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 45000, 'subtotal_cost' => 30000, 'is_cost_complete' => true,
        ]);

        // RS Akhir: kirim 20 Des, pesan Ayam & Wortel (tanpa alokasi fisik)
        $orderLate = SupplyOrder::query()->create([
            'order_number' => 'SO-M2-LATE', 'nota_number' => 'NT-M2-LATE', 'customer_id' => $rsLate->id,
            'order_date' => '2026-12-19', 'delivery_date' => '2026-12-20', 'delivered_at' => '2026-12-20 08:00:00',
            'status' => 'delivered', 'total_sell_amount' => 65000, 'total_cost_amount' => 42000, 'created_by' => $admin->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderLate->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => $ayam->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 45000,
            'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 45000, 'subtotal_cost' => 30000, 'is_cost_complete' => true,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderLate->id, 'ingredient_id' => $wortel->id, 'raw_item_name' => $wortel->name,
            'unit' => 'kg', 'quantity' => 1, 'delivered_quantity' => 1, 'unit_sell_price' => 20000,
            'unit_cost_price' => 12000, 'unit_cost_snapshot' => 12000, 'subtotal_sell' => 20000, 'subtotal_cost' => 12000, 'is_cost_complete' => true,
        ]);

        $res = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $hospitals = collect($res->viewData('page')['props']['ownerReport']['by_hospital'])->keyBy('customer_id');

        $earlySources = $hospitals[$rsEarly->id]['purchase_sources'];
        $this->assertCount(1, $earlySources);
        $this->assertSame($rcEarlyGood->id, $earlySources[0]['receipt_id']);
        $this->assertSame($ayam->id, $earlySources[0]['ingredient_id']);
        $this->assertSame('Ayam M2', $earlySources[0]['item_name']);
        $this->assertSame(route('material-receipts.show', $rcEarlyGood->id), $earlySources[0]['receipt_url']);

        $lateSources = $hospitals[$rsLate->id]['purchase_sources'];
        $this->assertCount(3, $lateSources);
        $this->assertSame(
            ['RC-M2-15-LATE', 'RC-M2-09-MIX', 'RC-M2-08-GOOD'],
            array_column($lateSources, 'receipt_number'),
        );
        $this->assertSame(['Ayam M2', 'Wortel M2', 'Ayam M2'], array_column($lateSources, 'item_name'));

        // Pastikan Gudang & Customer tetap 403 pada rute analitik margin Admin
        $this->actingAs($gudang)->get(route('admin.margin.index', ['period' => '2026-12']))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.margin.index', ['period' => '2026-12']))->assertForbidden();
    }
}
