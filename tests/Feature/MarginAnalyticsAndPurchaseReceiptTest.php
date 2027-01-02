<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MarketPriceNote;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\OperationalExpense;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MarginAnalyticsAndPurchaseReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_margin_dashboard_filters_by_hospital_and_uses_hospital_contract_prices(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Hermina Malang', 'city' => 'Malang', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Hermina Bali', 'city' => 'Badung', 'is_active' => true]);

        $ayam = Ingredient::factory()->create([
            'name' => 'Ayam Fillet',
            'unit' => 'kg',
            'standard_price' => 35000,
            'selling_price' => 40000,
            'is_active' => true,
        ]);

        foreach ([[$rsA, 50000], [$rsB, 42000]] as [$rs, $contractPrice]) {
            DB::table('price_periods')->insert([
                'customer_id' => $rs->id,
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-12-31',
                'prices' => json_encode([
                    $ayam->id => ['name' => $ayam->name, 'unit' => 'kg', 'price' => $contractPrice],
                ], JSON_THROW_ON_ERROR),
                'published_at' => now(),
                'created_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        MarketPriceNote::query()->create([
            'ingredient_id' => $ayam->id,
            'unit' => 'kg',
            'date' => '2026-12-10',
            'price' => 36000,
            'reason' => 'Catatan Pasar Gadang',
            'initial_slot' => 1,
            'changed_by' => $owner->id,
            'recorded_at' => now(),
        ]);

        foreach ([[$rsA, 'SO-RS-A', 500000, 350000, 50000], [$rsB, 'SO-RS-B', 420000, 350000, 42000]] as [$rs, $num, $sellTotal, $costTotal, $unitSell]) {
            $order = SupplyOrder::query()->create([
                'order_number' => $num,
                'nota_number' => 'NT-'.$num,
                'customer_id' => $rs->id,
                'source_type' => 'manual',
                'order_date' => '2026-12-10',
                'delivery_date' => '2026-12-11',
                'delivered_at' => '2026-12-11 08:00:00',
                'status' => 'delivered',
                'total_sell_amount' => $sellTotal,
                'total_cost_amount' => $costTotal,
                'created_by' => $owner->id,
            ]);
            SupplyOrderItem::query()->create([
                'supply_order_id' => $order->id,
                'ingredient_id' => $ayam->id,
                'raw_item_name' => $ayam->name,
                'unit' => 'kg',
                'quantity' => 10,
                'delivered_quantity' => 10,
                'unit_sell_price' => $unitSell,
                'unit_cost_price' => 35000,
                'unit_cost_snapshot' => 35000,
                'is_cost_complete' => true,
                'subtotal_sell' => $sellTotal,
                'subtotal_cost' => $costTotal,
            ]);
        }

        // Semua RS: total omzet gabungan 920.000
        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedCustomerId', null)
                ->has('customers', 2)
                ->where('summary.total_revenue', 920000)
                ->has('revenueByHospital', 2)
            );

        // Filter khusus RS A: omzet 500.000 & harga kontrak memakai periode RS A (50.000)
        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12', 'customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedCustomerId', $rsA->id)
                ->where('summary.total_revenue', 500000)
                ->where('summary.total_cogs', 350000)
                ->where('summary.gross_profit', 150000)
                ->has('revenueByHospital', 1)
                ->where('revenueByHospital.0.customer_id', $rsA->id)
                ->where('marketTrendAnalytics.0.contract_price', 50000)
                ->where('marketTrendAnalytics.0.current_buy_price', 36000)
                ->where('marketTrendAnalytics.0.spread_rp', 14000)
            );

        // Admin operasional bisa filter RS tanpa pernah menerima data profit/HPP/beban
        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsB->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedCustomerId', $rsB->id)
                ->where('summary.total_revenue', 420000)
                ->missing('summary.total_cogs')
                ->missing('summary.net_profit')
                ->where('expensesByCategory', [])
            );
    }

    public function test_super_admin_can_record_salary_and_tax_expenses_and_delete_expense_while_other_roles_are_forbidden(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = User::factory()->customer()->create();

        $this->actingAs($owner)->post(route('admin.expenses.store'), [
            'expense_date' => '2026-12-15',
            'category' => 'salary',
            'description' => 'Gaji Karyawan Desember',
            'amount' => 3500000,
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('admin.expenses.store'), [
            'expense_date' => '2026-12-20',
            'category' => 'tax',
            'description' => 'PPh Final UMKM',
            'amount' => 450000,
        ])->assertRedirect();

        $taxExpense = OperationalExpense::query()->where('category', 'tax')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_expenses', 3950000)
                ->has('expenses', 2)
                ->has('expensesByCategory', 2)
                ->has('ownerReport.business.expenses_by_category', 2)
            );

        // Role selain super_admin dilarang menghapus biaya operasional
        $this->actingAs($admin)->delete(route('admin.expenses.destroy', $taxExpense))->assertForbidden();
        $this->actingAs($gudang)->delete(route('admin.expenses.destroy', $taxExpense))->assertForbidden();
        $this->actingAs($customer)->delete(route('admin.expenses.destroy', $taxExpense))->assertForbidden();
        $this->assertDatabaseHas('operational_expenses', ['id' => $taxExpense->id]);

        // Super Admin dapat menghapus biaya operasional dan total langsung berkurang
        $this->actingAs($owner)->delete(route('admin.expenses.destroy', $taxExpense))->assertRedirect();
        $this->assertDatabaseMissing('operational_expenses', ['id' => $taxExpense->id]);

        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_expenses', 3500000)
                ->has('expenses', 1)
            );
    }

    public function test_daily_market_price_notes_immediately_update_margin_analytics_trends_and_risk_while_receipt_wins_same_day(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $cabai = Ingredient::factory()->create([
            'name' => 'Cabai Rawit Merah',
            'unit' => 'kg',
            'standard_price' => 30000,
            'selling_price' => 40000,
            'is_active' => true,
        ]);

        $this->publishTestPrices([$cabai->id => 40000]);

        // 1. Catat harga beli harian via endpoint Harga Beli Harian (bisa dilakukan Gudang)
        $this->actingAs($gudang)->postJson(route('admin.price-periods.market-notes.store'), [
            'ingredient_id' => $cabai->id,
            'date' => '2026-12-10',
            'price' => 38000,
            'reason' => 'Harga pagi Pasar Gadang',
        ])->assertCreated();

        // Dashboard Margin & Analitik langsung menampilkan harga beli harian tsb
        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('marketTrendAnalytics', 1)
                ->where('marketTrendAnalytics.0.ingredient_id', $cabai->id)
                ->where('marketTrendAnalytics.0.current_buy_price', 38000)
                ->where('marketTrendAnalytics.0.contract_price', 40000)
                ->where('marketTrendAnalytics.0.price_source', 'market_note')
                ->where('marketTrendAnalytics.0.price_source_label', 'Catatan pasar')
                ->where('marketTrendAnalytics.0.spread_rp', 2000)
                ->where('priceComparisonChart.buyPrices.0', 38000)
                ->where('priceComparisonChart.sellPrices.0', 40000)
                ->where('purchasePriceAnalytics.items.0.latest_buy_price', 38000)
                ->where('purchasePriceAnalytics.items.0.latest_buy_source', 'market_note')
                ->where('purchasePriceAnalytics.items.0.weighted_avg_buy_price', null)
                ->has('purchasePriceAnalytics.items.0.market_notes', 1)
                ->where('purchasePriceAnalytics.items.0.market_notes.0.date', '2026-12-10')
                ->where('purchasePriceAnalytics.items.0.market_notes.0.price', 38000)
                ->where('purchasePriceAnalytics.items.0.market_notes.0.comparable', true)
                ->where('purchasePriceAnalytics.items.0.market_notes.0.normalized_unit_price', 38000)
                ->where('purchasePriceAnalytics.items.0.market_notes.0.reason', 'Harga pagi Pasar Gadang')
                ->where('purchasePriceAnalytics.items.0.indicator_code', 'alert')
                ->where('marketTrendAnalytics.0.revenue', 0)
                ->has('marketTrendAnalytics.0.history_points', 1)
            );

        // 2. Jika ada nota penerimaan terkonfirmasi lebih baru pada tanggal yang sama, nota menang atas catatan manual
        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RCV-SYNC-01',
            'purchase_date' => '2026-12-10',
            'receipt_date' => '2026-12-10',
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $owner->id,
            'confirmed_by' => $gudang->id,
            'confirmed_at' => now()->addMinute(),
        ]);
        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $receipt->id,
            'ingredient_id' => $cabai->id,
            'quantity' => 5,
            'unit' => 'kg',
            'unit_price' => 34000,
            'condition' => MaterialCondition::Baik,
        ]);

        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('marketTrendAnalytics.0.current_buy_price', 34000)
                ->where('marketTrendAnalytics.0.price_source', 'purchase_receipt')
                ->where('purchasePriceAnalytics.items.0.latest_buy_price', 34000)
                ->where('purchasePriceAnalytics.items.0.latest_buy_source', 'purchase_receipt')
                ->where('purchasePriceAnalytics.items.0.indicator_code', 'safe')
            );

        // 3. Catatan harga beli harian pada tanggal lebih baru (12 Des) meng-update analitik ke status merugi
        $this->actingAs($gudang)->postJson(route('admin.price-periods.market-notes.store'), [
            'ingredient_id' => $cabai->id,
            'date' => '2026-12-12',
            'price' => 42000,
            'reason' => 'Lonjakan harga cabai',
        ])->assertCreated();

        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('marketTrendAnalytics.0.current_buy_price', 42000)
                ->where('marketTrendAnalytics.0.price_source', 'market_note')
                ->where('marketTrendAnalytics.0.points.0.buy_price', 34000)
                ->where('marketTrendAnalytics.0.points.1.buy_price', 42000)
                ->where('purchasePriceAnalytics.items.0.latest_buy_price', 42000)
                ->where('purchasePriceAnalytics.items.0.latest_buy_source', 'market_note')
                ->where('purchasePriceAnalytics.items.0.weighted_avg_buy_price', 34000)
                ->has('purchasePriceAnalytics.items.0.market_notes', 2)
                ->where('purchasePriceAnalytics.items.0.market_notes.0.date', '2026-12-12')
                ->where('purchasePriceAnalytics.items.0.market_notes.0.price', 42000)
                ->where('purchasePriceAnalytics.items.0.market_notes.0.reason', 'Lonjakan harga cabai')
                ->where('purchasePriceAnalytics.items.0.market_notes.1.date', '2026-12-10')
                ->where('purchasePriceAnalytics.items.0.market_notes.1.price', 38000)
                ->where('purchasePriceAnalytics.items.0.indicator_code', 'loss')
                ->has('marketTrendAnalytics.0.history_points', 2)
            );
    }

    public function test_fulfillment_analytics_includes_order_revisions_summary_and_entries(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Revisi A', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Revisi B', 'is_active' => true]);

        $orderA = SupplyOrder::query()->create([
            'order_number' => 'SO-REV-A',
            'nota_number' => 'NT-REV-A',
            'customer_id' => $rsA->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'delivered_at' => '2026-12-11 08:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 200000,
            'total_cost_amount' => 150000,
            'created_by' => $owner->id,
        ]);

        $orderB = SupplyOrder::query()->create([
            'order_number' => 'SO-REV-B',
            'nota_number' => 'NT-REV-B',
            'customer_id' => $rsB->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-12',
            'delivery_date' => '2026-12-13',
            'status' => 'confirmed',
            'total_sell_amount' => 100000,
            'total_cost_amount' => 80000,
            'created_by' => $owner->id,
        ]);

        DB::table('order_revisions')->insert([
            [
                'supply_order_id' => $orderA->id,
                'version' => 2,
                'status' => 'approved',
                'source' => 'whatsapp',
                'message' => 'Tambah wortel 2 kg',
                'changes' => json_encode([
                    ['line' => 1, 'action' => 'add', 'quantity' => 2, 'name' => 'Wortel', 'unit' => 'kg', 'old' => 5, 'after' => 7, 'delta' => 2, 'price' => 15000, 'difference' => 30000],
                ], JSON_THROW_ON_ERROR),
                'requested_by' => $owner->id,
                'decided_by' => $owner->id,
                'reason' => null,
                'decided_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'supply_order_id' => $orderA->id,
                'version' => 3,
                'status' => 'rejected',
                'source' => 'whatsapp',
                'message' => 'Batal kentang',
                'changes' => json_encode([
                    ['line' => 2, 'action' => 'cancel', 'quantity' => 0, 'name' => 'Kentang', 'unit' => 'kg', 'old' => 3, 'after' => 0, 'delta' => -3, 'price' => 18000, 'difference' => -54000],
                ], JSON_THROW_ON_ERROR),
                'requested_by' => $owner->id,
                'decided_by' => $owner->id,
                'reason' => 'Sudah dikirim',
                'decided_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'supply_order_id' => $orderB->id,
                'version' => 2,
                'status' => 'pending',
                'source' => 'portal',
                'message' => 'Kurangi telur 1 kg',
                'changes' => json_encode([
                    ['line' => 3, 'action' => 'subtract', 'quantity' => 1, 'name' => 'Telur Ayam', 'unit' => 'kg', 'old' => 4, 'after' => 3, 'delta' => -1, 'price' => 28000, 'difference' => -28000],
                ], JSON_THROW_ON_ERROR),
                'requested_by' => $owner->id,
                'decided_by' => null,
                'reason' => null,
                'decided_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Semua RS: 3 revisi pada 2 pesanan
        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('fulfillmentAnalytics.revisions_count', 3)
                ->where('fulfillmentAnalytics.approved_revisions_count', 1)
                ->where('fulfillmentAnalytics.pending_revisions_count', 1)
                ->where('fulfillmentAnalytics.rejected_revisions_count', 1)
                ->where('fulfillmentAnalytics.revised_orders_count', 2)
                ->where('fulfillmentAnalytics.revised_lines_count', 1)
                ->where('fulfillmentAnalytics.revision_net_value_rp', 30000)
                ->has('fulfillmentAnalytics.revision_entries', 3)
            );

        // Filter khusus RS A: hanya 2 revisi milik RS A
        $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12', 'customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('fulfillmentAnalytics.revisions_count', 2)
                ->where('fulfillmentAnalytics.approved_revisions_count', 1)
                ->where('fulfillmentAnalytics.pending_revisions_count', 0)
                ->where('fulfillmentAnalytics.rejected_revisions_count', 1)
                ->has('fulfillmentAnalytics.revision_entries', 2)
            );
    }

    public function test_super_admin_and_gudang_can_interpret_purchase_receipt_photo_and_save_daily_notes_with_role_isolation(): void
    {
        config([
            'services.gemini.api_key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);

        $owner = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->customer()->create();

        $ayam = Ingredient::factory()->create([
            'name' => 'Ayam Dada',
            'unit' => 'kg',
            'standard_price' => 33000,
            'selling_price' => 45000,
            'is_active' => true,
        ]);
        $cabai = Ingredient::factory()->create([
            'name' => 'Cabai Rawit',
            'unit' => 'kg',
            'standard_price' => 28000,
            'selling_price' => 40000,
            'is_active' => true,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'shop' => 'Pasar Gadang Malang',
                                'date' => '2026-12-15',
                                'total' => 275000,
                                'items' => [
                                    ['name' => 'Ayam Dada', 'unit' => 'kg', 'bought' => 5, 'price' => 37000, 'written' => 185000],
                                    ['name' => 'Cabe Rawit', 'unit' => 'kg', 'bought' => 2, 'price' => null, 'written' => 90000],
                                ],
                            ], JSON_THROW_ON_ERROR),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $interpretUrl = route('admin.purchase-prices.interpret-receipt');
        $saveUrl = route('admin.purchase-prices.save-receipt-notes');

        // Admin operasional & customer tetap diblokir 403
        $this->actingAs($admin)->postJson($interpretUrl, [
            'document' => UploadedFile::fake()->image('nota.png'),
        ])->assertForbidden();
        $this->actingAs($customer)->postJson($interpretUrl, [
            'document' => UploadedFile::fake()->image('nota.png'),
        ])->assertForbidden();
        $this->actingAs($admin)->postJson($saveUrl, [
            'date' => '2026-12-15',
            'items' => [['ingredient_id' => $ayam->id, 'price' => 37000]],
        ])->assertForbidden();
        $this->actingAs($customer)->postJson($saveUrl, [
            'date' => '2026-12-15',
            'items' => [['ingredient_id' => $ayam->id, 'price' => 37000]],
        ])->assertForbidden();

        // Gudang unggah & baca foto nota pembelian -> cocok otomatis ke katalog tanpa membocorkan harga jual/master
        $interpretRes = $this->actingAs($gudang)->postJson($interpretUrl, [
            'document' => UploadedFile::fake()->image('nota-pasar.png'),
        ])->assertOk();

        $interpretRes->assertJsonPath('shop', 'Pasar Gadang Malang')
            ->assertJsonPath('date', '2026-12-15')
            ->assertJsonPath('items.0.ingredient_id', $ayam->id)
            ->assertJsonPath('items.0.unit_price', 37000)
            ->assertJsonPath('items.1.ingredient_id', $cabai->id)
            ->assertJsonPath('items.1.unit_price', 45000);

        $rawBody = json_encode($interpretRes->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('selling_price', $rawBody);
        $this->assertStringNotContainsString('standard_price', $rawBody);

        // Gudang menyimpan hasil verifikasi nota ke market_price_notes
        $this->actingAs($gudang)->postJson($saveUrl, [
            'date' => '2026-12-15',
            'shop' => 'Pasar Gadang Malang',
            'items' => [
                ['ingredient_id' => $ayam->id, 'price' => 37000, 'reason' => 'Qty 5 kg'],
                ['ingredient_id' => $cabai->id, 'price' => 45000, 'reason' => 'Qty 2 kg'],
            ],
        ])->assertCreated()
            ->assertJsonPath('saved_count', 2)
            ->assertJsonPath('date', '2026-12-15');

        $this->assertDatabaseHas('market_price_notes', [
            'ingredient_id' => $ayam->id,
            'date' => '2026-12-15',
            'price' => 37000,
            'initial_slot' => 1,
            'changed_by' => $gudang->id,
        ]);
        // Tidak menimpa standard_price master
        $this->assertEquals(33000.0, (float) $ayam->fresh()->standard_price);

        // Unggahan kedua di tanggal sama oleh Super Admin otomatis menautkan previous_id tanpa konflik
        $firstNoteId = (int) MarketPriceNote::query()
            ->where('ingredient_id', $ayam->id)
            ->where('date', '2026-12-15')
            ->value('id');

        $this->actingAs($owner)->postJson($saveUrl, [
            'date' => '2026-12-15',
            'shop' => 'Pasar Induk',
            'items' => [
                ['ingredient_id' => $ayam->id, 'price' => 38500, 'reason' => 'Koreksi nota siang'],
            ],
        ])->assertCreated()->assertJsonPath('saved_count', 1);

        $this->assertDatabaseHas('market_price_notes', [
            'ingredient_id' => $ayam->id,
            'date' => '2026-12-15',
            'price' => 38500,
            'previous_id' => $firstNoteId,
            'initial_slot' => null,
            'changed_by' => $owner->id,
        ]);

        // Gudang tetap diblokir dari Harga Kontrak RS & Margin Analitik
        $this->actingAs($gudang)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.price-periods.index'))->assertForbidden();
        $this->actingAs($gudang)->post(route('admin.expenses.store'), [
            'expense_date' => '2026-12-15',
            'category' => 'salary',
            'description' => 'Coba ilegal',
            'amount' => 10000,
        ])->assertForbidden();
    }

    public function test_market_trend_analytics_includes_revenue_history_points_and_all_priced_ingredients_beyond_ten(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Tren Lengkap', 'is_active' => true]);

        $ingredients = [];
        for ($i = 1; $i <= 12; $i++) {
            $ing = Ingredient::factory()->create([
                'name' => sprintf('Komoditas %02d', $i),
                'unit' => 'kg',
                'standard_price' => 10000 * $i,
                'selling_price' => 12000 * $i,
                'is_active' => true,
            ]);
            $ingredients[$i] = $ing;

            MarketPriceNote::query()->create([
                'ingredient_id' => $ing->id,
                'unit' => 'kg',
                'date' => '2026-12-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'price' => 10000 + ($i * 500),
                'reason' => 'Catatan harian '.$i,
                'initial_slot' => 1,
                'changed_by' => $owner->id,
                'recorded_at' => now(),
            ]);
        }

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-TREND-12',
            'nota_number' => 'NT-TREND-12',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'delivered_at' => '2026-12-11 08:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 750000,
            'total_cost_amount' => 500000,
            'created_by' => $owner->id,
        ]);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredients[12]->id,
            'raw_item_name' => $ingredients[12]->name,
            'unit' => 'kg',
            'quantity' => 5,
            'delivered_quantity' => 5,
            'unit_sell_price' => 150000,
            'unit_cost_price' => 100000,
            'unit_cost_snapshot' => 100000,
            'is_cost_complete' => true,
            'subtotal_sell' => 750000,
            'subtotal_cost' => 500000,
        ]);

        $response = $this->actingAs($owner)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk();

        $series = collect($response->viewData('page')['props']['marketTrendAnalytics'])->keyBy('ingredient_id');
        $this->assertCount(12, $series);
        $this->assertEquals(750000.0, (float) $series[$ingredients[12]->id]['revenue']);
        $this->assertEquals(0.0, (float) $series[$ingredients[1]->id]['revenue']);
        $this->assertCount(1, $series[$ingredients[12]->id]['history_points']);
        $this->assertCount(1, $series[$ingredients[1]->id]['history_points']);
    }

    public function test_purchase_receipt_interpret_supports_csv_and_whatsapp_text_with_upload_tab_and_role_isolation(): void
    {
        $owner = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $customer = User::factory()->customer()->create();

        $ayam = Ingredient::factory()->create([
            'name' => 'Ayam Dada Segar',
            'unit' => 'kg',
            'standard_price' => 33000,
            'selling_price' => 45000,
            'is_active' => true,
        ]);
        $bawang = Ingredient::factory()->create([
            'name' => 'Bawang Merah',
            'unit' => 'kg',
            'standard_price' => 31000,
            'selling_price' => 42000,
            'is_active' => true,
        ]);
        $telur = Ingredient::factory()->create([
            'name' => 'Telur Ayam',
            'unit' => 'kg',
            'standard_price' => 26000,
            'selling_price' => 33000,
            'is_active' => true,
        ]);

        // Tab upload dapat dibuka langsung oleh Super Admin & Gudang; ditolak untuk Customer
        $this->actingAs($owner)
            ->get(route('admin.purchase-prices.index', ['tab' => 'upload']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PurchasePrices/Index')
                ->where('initialTab', 'upload')
                ->has('geminiEnabled')
            );

        $this->actingAs($gudang)
            ->get(route('admin.purchase-prices.index', ['tab' => 'upload']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('initialTab', 'upload'));

        $this->actingAs($customer)
            ->get(route('admin.purchase-prices.index', ['tab' => 'upload']))
            ->assertForbidden();

        // Jalur CSV dibaca langsung secara lokal tanpa perlu API key Gemini
        config(['services.gemini.api_key' => null, 'services.gemini.model' => null]);

        $csvContent = "Nama Bahan,Satuan,Qty,Harga\nAyam Dada Segar,kg,5,37500\nBawang Merah,kg,3,35000\n";
        $csvFile = UploadedFile::fake()->createWithContent('nota-belanja.csv', $csvContent);

        $csvRes = $this->actingAs($gudang)
            ->postJson(route('admin.purchase-prices.interpret-receipt'), [
                'source_type' => 'file',
                'document' => $csvFile,
            ])
            ->assertOk();

        $csvRes->assertJsonPath('source_type', 'csv')
            ->assertJsonPath('parser_engine', 'local_spreadsheet')
            ->assertJsonPath('items.0.ingredient_id', $ayam->id)
            ->assertJsonPath('items.0.unit_price', 37500)
            ->assertJsonPath('items.1.ingredient_id', $bawang->id)
            ->assertJsonPath('items.1.unit_price', 35000);

        $rawCsvBody = json_encode($csvRes->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('selling_price', $rawCsvBody);
        $this->assertStringNotContainsString('standard_price', $rawCsvBody);

        // Jalur Teks WA offline: menangani format "@ harga", "Rp .../unit", dan "Nama 28000"
        $waText = "Toko: Pasar Gadang\nTanggal: 15/12/2026\n- Ayam Dada Segar 5 kg @ 37.000\n- Bawang Merah Rp 35.500/kg\n- Telur Ayam 28.000";

        $textRes = $this->actingAs($owner)
            ->postJson(route('admin.purchase-prices.interpret-receipt'), [
                'source_type' => 'text',
                'raw_text' => $waText,
            ])
            ->assertOk();

        $textRes->assertJsonPath('source_type', 'text')
            ->assertJsonPath('parser_engine', 'local_text')
            ->assertJsonPath('shop', 'Pasar Gadang')
            ->assertJsonPath('date', '2026-12-15');

        $waItems = collect($textRes->json('items'))->keyBy('ingredient_id');
        $this->assertEquals(37000.0, (float) $waItems[$ayam->id]['unit_price']);
        $this->assertEquals(35500.0, (float) $waItems[$bawang->id]['unit_price']);
        $this->assertEquals(28000.0, (float) $waItems[$telur->id]['unit_price']);

        // Teks kosong ditolak 422
        $this->actingAs($owner)
            ->postJson(route('admin.purchase-prices.interpret-receipt'), [
                'source_type' => 'text',
                'raw_text' => '   ',
            ])
            ->assertStatus(422);

        // Simpan catatan harga dengan source_label khusus
        $this->actingAs($owner)
            ->postJson(route('admin.purchase-prices.save-receipt-notes'), [
                'date' => '2026-12-15',
                'shop' => 'Pasar Gadang',
                'source_label' => 'Teks WA nota pembelian',
                'items' => [
                    ['ingredient_id' => $telur->id, 'price' => 28000, 'reason' => 'Harga pagi'],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('saved_count', 1);

        $this->assertDatabaseHas('market_price_notes', [
            'ingredient_id' => $telur->id,
            'date' => '2026-12-15',
            'price' => 28000,
            'reason' => 'Teks WA nota pembelian · Pasar Gadang · Harga pagi',
        ]);
    }
}
