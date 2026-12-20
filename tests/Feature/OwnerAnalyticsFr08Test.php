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

        $admin = User::factory()->admin()->create();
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
            'status' => 'delivered',
            'items' => [['id' => $itemA->id, 'delivered_quantity' => 20]],
        ])->assertRedirect();
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderB), [
            'status' => 'delivered',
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

        $admin = User::factory()->admin()->create();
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

        // Aman (>=15%), same-day ambiguous dipertahankan semua & rata-rata tertimbang = (10*80k + 10*85k)/20 = 82.500
        $this->assertSame('safe', $byName['Item safe']['indicator_code']);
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
        $admin = User::factory()->admin()->create();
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
        $admin = User::factory()->admin()->create();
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
            'status' => 'delivered', 'items' => [['id' => $item->id, 'delivered_quantity' => 10]],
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
            'status' => 'delivered', 'items' => [['id' => $unvaluedItem->id, 'delivered_quantity' => 2]],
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
        $admin = User::factory()->admin()->create();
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
        $admin = User::factory()->admin()->create();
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
            'status' => 'delivered', 'items' => [['id' => $itemFrac->id, 'delivered_quantity' => 3]],
        ])->assertRedirect();
        $this->assertEquals(301.00, (float) $itemFrac->fresh()->subtotal_cost);
        $this->assertEquals(100.3333, (float) $itemFrac->fresh()->unit_cost_snapshot);

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderFrac), [
            'status' => 'delivered', 'items' => [['id' => $itemFrac->id, 'delivered_quantity' => 3]],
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
            'status' => 'delivered', 'items' => [['id' => $item->id, 'delivered_quantity' => 5]],
        ])->assertRedirect();

        $receipt = app(MaterialReceiptService::class)->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $ing->id, 'quantity' => 10, 'unit' => 'kg', 'unit_price' => 50000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        app(MaterialReceiptService::class)->confirmReceipt($receipt, $gudang);
        $this->assertEquals(500000.0, (float) $ing->fresh()->inventory_value);

        // Retur 2 kg dari pengiriman lama berbiaya Rp 30.000/kg -> nilai 560.000 untuk 12 kg, avg = 46.666,6667
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'status' => 'delivered', 'items' => [['id' => $item->id, 'delivered_quantity' => 3]],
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
            'unit' => 'kg', 'quantity' => 2, 'unit_sell_price' => 200, 'unit_cost_price' => 100,
            'unit_cost_snapshot' => 100, 'subtotal_sell' => 400, 'subtotal_cost' => 200, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $negOrder), [
            'status' => 'delivered', 'items' => [['id' => $negItem->id, 'delivered_quantity' => 2]],
        ])->assertRedirect();

        $cheapReceipt = app(MaterialReceiptService::class)->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $negIng->id, 'quantity' => 10, 'unit' => 'kg', 'unit_price' => 10, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        app(MaterialReceiptService::class)->confirmReceipt($cheapReceipt, $gudang);
        $this->assertEquals(100.0, (float) $negIng->fresh()->inventory_value);

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $negOrder), [
            'status' => 'delivered', 'items' => [['id' => $negItem->id, 'delivered_quantity' => 4]],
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
            'status' => 'delivered', 'items' => [['id' => $precItem->id, 'delivered_quantity' => 0.001]],
        ])->assertSessionHas('error');
        $this->assertSame('confirmed', $precOrder->fresh()->status);
        $this->assertEquals(1.0, (float) $precIng->fresh()->current_stock);
        $this->assertEquals(35000.0, (float) $precIng->fresh()->inventory_value);
    }

    public function test_h4_mixed_costs_hide_partial_aggregates_across_dashboard_and_supply_orders(): void
    {
        $admin = User::factory()->admin()->create();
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

        $admin = User::factory()->admin()->create();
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

        $this->assertSame('caution', $byName['Item 85004']['indicator_code']);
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
        $admin = User::factory()->admin()->create();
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
        $admin = User::factory()->admin()->create();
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
        $admin = User::factory()->admin()->create();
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
            'status' => 'delivered',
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
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'status' => 'delivered',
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
            'status' => 'delivered', 'items' => [['id' => $itemC->id, 'delivered_quantity' => 5]],
        ])->assertSessionHas('success');
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderC), [
            'status' => 'delivered', 'items' => [['id' => $itemC->id, 'delivered_quantity' => 0]],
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

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $orderC), [
            'status' => 'delivered', 'items' => [['id' => $itemC->id, 'delivered_quantity' => 4]],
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
            'status' => 'delivered', 'items' => [['id' => $overItem->id, 'delivered_quantity' => 25]],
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
            'status' => 'delivered',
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
        $admin = User::factory()->admin()->create();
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

        $admin = User::factory()->admin()->create();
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
        foreach (['null_price' => 25000, 'zero_price' => 25000, 'safe_item' => 85000] as $k => $unitPrice) {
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

        $admin = User::factory()->admin()->create();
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
            'status' => 'delivered', 'items' => [['id' => $delItem->id, 'delivered_quantity' => 3]],
        ])->assertSessionHas('error');
        $this->assertSame('confirmed', $delOrder->fresh()->status);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order', 'reference_id' => $delOrder->id,
        ]);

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
            'unit' => 'kg', 'quantity' => 5, 'unit_sell_price' => 55000, 'unit_cost_price' => 30000,
            'unit_cost_snapshot' => 30000, 'subtotal_sell' => 275000, 'subtotal_cost' => 150000, 'is_cost_complete' => true,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $consOrder), [
            'status' => 'delivered', 'items' => [['id' => $consItem->id, 'delivered_quantity' => 5]],
        ])->assertSessionHas('success');

        $buy5 = $receiptService->createDraft([
            'supplier_id' => $vendor->id, 'receipt_date' => '2026-12-12',
            'items' => [['ingredient_id' => $consIng->id, 'quantity' => 5, 'unit' => 'kg', 'unit_price' => 50000, 'condition' => MaterialCondition::Baik->value]],
        ], $admin);
        $receiptService->confirmReceipt($buy5, $gudang);

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $consOrder), [
            'status' => 'delivered', 'items' => [['id' => $consItem->id, 'delivered_quantity' => 10]],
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

        // 5. Market trend: no-buy-data (standard_price=0, no log) MUST NOT be 'safe', unit mismatch MUST be 'unit_mismatch', exact decimal 10%/15% thresholds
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

        // Tanpa log buy_market: fallback 6 bahan aktif teratas mencakup A0..A3
        $fallbackRes = $this->actingAs($admin)->get(route('admin.margin.index', ['period' => '2026-12']))->assertOk();
        $fallbackTrends = collect($fallbackRes->viewData('page')['props']['marketTrendAnalytics'])->keyBy('name');
        $this->assertSame('missing_buy_data', $fallbackTrends['A0 Tanpa Harga Beli']['margin_alert']);
        $this->assertNull($fallbackTrends['A0 Tanpa Harga Beli']['spread_rp']);
        $this->assertNull($fallbackTrends['A0 Tanpa Harga Beli']['spread_pct']);
        $this->assertSame('unit_mismatch', $fallbackTrends['A1 Satuan Ikat']['margin_alert']);
        $this->assertNull($fallbackTrends['A1 Satuan Ikat']['spread_rp']);
        $this->assertSame('caution', $fallbackTrends['A2 Exact 10']['margin_alert']);
        $this->assertSame('safe', $fallbackTrends['A3 Exact 15']['margin_alert']);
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
}
