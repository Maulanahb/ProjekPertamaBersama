<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerItemAlias;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\ExportService;
use App\Services\PtMas\LocalTextOrderParser;
use App\Services\PtMas\MarginAnalyticsService;
use App\Services\PtMas\MonthlyInvoiceService;
use App\Services\PtMas\OrderItemMatcherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\View;
use Illuminate\View\View as ExportView;
use Tests\TestCase;

class PtMasReviewHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_critical_1_customer_blocked_from_erp_exports_and_gudang_cannot_leak_or_set_buy_price(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $rs = Customer::query()->create(['name' => 'RS Malang', 'email' => 'rs@m.test', 'is_active' => true]);
        $customer = User::factory()->create(['role' => UserRole::Customer, 'customer_id' => $rs->id]);

        Ingredient::query()->create([
            'name' => 'Ayam Dada/Paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 30,
            'standard_price' => 35500,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        // Customer ditolak 403 pada ERP exports & internal lookup
        $this->actingAs($customer)->get('/export/ingredients/csv')->assertForbidden();
        $this->actingAs($customer)->get('/lookup/ingredients')->assertForbidden();

        $headers = app(ExportService::class)->ingredientHeaders(false);
        $csvBody = $this->actingAs($gudang)->get('/export/ingredients/csv')->assertOk()->streamedContent();
        $pdfData = [];
        View::composer('exports.pdf', static function (ExportView $view) use (&$pdfData): void {
            $pdfData = $view->getData();
        });
        $this->get('/export/ingredients/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($headers, $pdfData['headers']);
        $this->assertCount(count($headers), $pdfData['rows'][0]);
        $print = $this->get('/export/ingredients/pdf?mode=print')->assertOk()->getContent();
        foreach ([$csvBody, $print, implode(' ', [...$headers, ...$pdfData['rows'][0]])] as $body) {
            $this->assertStringContainsString('Ayam Dada/Paha', $body);
            foreach (['Harga Beli Terakhir', 'Harga Jual Kontrak', 'Harga Beli Pasar', '35.500', '42.500', '35500', '42500'] as $secret) {
                $this->assertStringNotContainsString($secret, $body);
            }
        }

        // Gudang ditolak 403 saat mencoba set harga beli di store() atau import()
        $this->actingAs($gudang)->post(route('ingredients.store'), [
            'name' => 'Telur Ayam Baru',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'standard_price' => 29000,
            'is_active' => true,
        ])->assertForbidden();

        $csvFile = UploadedFile::fake()->createWithContent('import.csv', "name,unit,price_per_unit\nAyam Dada/Paha,kg,99999\n");
        $this->actingAs($gudang)->post(route('ingredients.import'), ['csv' => $csvFile])->assertForbidden();
    }

    public function test_critical_2_contract_price_is_strictly_locked_server_side_for_mapped_skus_on_approval(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $rs = Customer::query()->create(['name' => 'RS Pasuruan', 'email' => 'rs@p.test', 'is_active' => true]);
        $sawi = Ingredient::query()->create([
            'name' => 'sawi hijau',
            'category' => 'Sayur & Buah',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 25,
            'standard_price' => 18500,
            'selling_price' => 23500,
            'is_active' => true,
        ]);

        $this->publishTestPrices([$sawi->id => 23500]);
        $intake = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'pdf',
            'external_po_number' => 'PO-LOCK-01',
            'delivery_date' => '2026-12-20',
            'status' => 'needs_review',
            'parsed_payload' => ['items' => []],
        ]);

        // Bahkan jika request mengirim harga lama PO (16500) sebagai unit_sell_price, server wajib mengunci 23500
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'external_po_number' => 'PO-LOCK-01',
            'order_date' => '2026-12-19',
            'delivery_date' => '2026-12-20',
            'items' => [[
                'raw_name' => 'Sawi Hijau',
                'ingredient_id' => $sawi->id,
                'unit' => 'kg',
                'quantity' => 10,
                'po_unit_price' => 16500,
                'unit_sell_price' => 16500,
                'save_alias' => false,
            ]],
        ])->assertRedirect();

        $order = SupplyOrder::with('items')->findOrFail($intake->fresh()->supply_order_id);
        $line = $order->items->first();
        $this->assertEquals(23500.0, (float) $line->unit_sell_price);
        $this->assertEquals(235000.0, (float) $order->total_sell_amount);
        $this->assertTrue((bool) $line->has_price_discrepancy);

        // Intake yang sudah approved tidak bisa ditolak kembali
        $this->actingAs($admin)->post(route('order-intakes.reject', $intake))->assertSessionHas('warning');
        $this->assertSame('approved', $intake->fresh()->status);
    }

    public function test_critical_3_fulfill_prevents_double_stock_deduction_revert_and_post_invoice_mutation(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $rs = Customer::query()->create(['name' => 'RS Malang', 'email' => 'rs2@m.test', 'is_active' => true]);
        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 100,
            'standard_price' => 35000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-DEDUP-01',
            'nota_number' => 'NT-DEDUP-01',
            'customer_id' => $rs->id,
            'source_type' => 'pdf',
            'order_date' => '2026-12-15',
            'delivery_date' => '2026-12-16',
            'status' => 'confirmed',
        ]);
        $item = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'ayam dada/paha',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 42500,
            'unit_cost_price' => 35000,
            'subtotal_sell' => 425000,
            'subtotal_cost' => 350000,
        ]);
        $order->recalculateTotals();

        // Kirim pertama -> stok berkurang 10 (100 -> 90), 1 transaksi stok keluar
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $item->id, 'delivered_quantity' => 10]],
        ])->assertRedirect();

        $this->assertEquals(90.0, (float) $ayam->fresh()->current_stock);
        $this->assertSame(1, IngredientStockTransaction::query()->where('reference_type', 'supply_order')->where('reference_id', $order->id)->count());

        // Tidak boleh balik dari delivered -> preparing
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'status' => 'preparing',
            'items' => [['id' => $item->id, 'delivered_quantity' => 10]],
        ])->assertForbidden();
        $this->assertSame('delivered', $order->fresh()->status);

        // Setelah masuk MonthlyInvoice, fulfill tidak boleh ubah qty/total lagi
        $invoice = app(MonthlyInvoiceService::class)->generateForCustomerPeriod($rs->id, '2026-12', $admin);
        $this->assertNotNull($invoice);

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $item->id, 'delivered_quantity' => 25]],
        ])->assertSessionHas('error');

        $this->assertEquals(10.0, (float) $item->fresh()->delivered_quantity);
        $this->assertEquals(90.0, (float) $ayam->fresh()->current_stock);
    }

    public function test_critical_4_customer_api_login_token_works_with_idempotency_and_blocks_internal_endpoints(): void
    {
        $rs = Customer::query()->create(['name' => 'RS API', 'email' => 'api@rs.test', 'is_active' => true]);
        $customerUser = User::factory()->create([
            'email' => 'api-cust@rs.test',
            'password' => 'secret123',
            'role' => UserRole::Customer,
            'customer_id' => $rs->id,
        ]);
        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 50,
            'standard_price' => 35000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $this->publishTestPrices([$ayam->id => 42500]);
        // Login API resmi untuk role customer
        $loginRes = $this->postJson('/api/v1/login', [
            'email' => 'api-cust@rs.test',
            'password' => 'secret123',
        ])->assertOk();
        $token = (string) $loginRes->json('token');

        // Endpoint katering lama sudah dihapus (404), dan token customer tidak boleh membaca endpoint internal ingredients (403)
        $this->withToken($token)->getJson('/api/v1/catering-orders')->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/ingredients')->assertForbidden();

        // Token customer BISA membuat supply order + dilindungi Idempotency-Key
        $payload = [
            'external_po_number' => 'API-IDEM-01',
            'delivery_date' => '2026-12-22',
            'items' => [['ingredient_id' => $ayam->id, 'quantity' => 5.5]],
        ];

        $first = $this->withToken($token)
            ->withHeader('Idempotency-Key', 'idem-rs-001')
            ->postJson('/api/v1/supply-orders', $payload)
            ->assertCreated();

        $second = $this->withToken($token)
            ->withHeader('Idempotency-Key', 'idem-rs-001')
            ->postJson('/api/v1/supply-orders', $payload)
            ->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, SupplyOrder::query()->where('external_po_number', 'API-IDEM-01')->count());
    }

    public function test_critical_5_last_day_of_month_orders_and_expenses_are_included_in_sqlite_invoice_and_margin(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $rs = Customer::query()->create(['name' => 'RS Akhir Bulan', 'email' => 'eom@rs.test', 'is_active' => true]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-EOM-01',
            'nota_number' => 'NT-EOM-01',
            'customer_id' => $rs->id,
            'source_type' => 'pdf',
            'order_date' => '2026-12-30',
            'delivery_date' => '2026-12-31',
            'status' => 'delivered',
            'total_sell_amount' => 500000,
            'total_cost_amount' => 400000,
        ]);

        OperationalExpense::query()->create([
            'expense_date' => '2026-12-31',
            'category' => 'transport',
            'description' => 'Kirim malam tahun baru',
            'amount' => 20000,
            'created_by' => $admin->id,
        ]);

        $invoice = app(MonthlyInvoiceService::class)->generateForCustomerPeriod($rs->id, '2026-12', $admin);
        $this->assertNotNull($invoice);
        $this->assertEquals(500000.0, (float) $invoice->total_amount);
        $this->assertSame($invoice->id, $order->fresh()->monthly_invoice_id);

        $margin = app(MarginAnalyticsService::class)->summary('2026-12');
        $this->assertEquals(500000.0, (float) $margin['summary']['total_revenue']);
        $this->assertEquals(20000.0, (float) $margin['summary']['total_expenses']);
        $this->assertEquals(80000.0, (float) $margin['summary']['net_profit']);
    }

    public function test_important_fixes_multi_unit_alias_guard_text_parser_edge_cases_and_pending_nota_guard(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $rs = Customer::query()->create(['name' => 'RS Malang', 'email' => 'm3@rs.test', 'is_active' => true]);

        $slaIkat = Ingredient::query()->create(['name' => 'sla keriting', 'unit' => 'ikat', 'minimum_stock' => 5, 'current_stock' => 20, 'standard_price' => 11000, 'selling_price' => 13500, 'is_active' => true]);
        $slaKg = Ingredient::query()->create(['name' => 'sla keriting', 'unit' => 'kg', 'minimum_stock' => 5, 'current_stock' => 20, 'standard_price' => 15500, 'selling_price' => 18500, 'is_active' => true]);

        CustomerItemAlias::query()->create([
            'customer_id' => $rs->id,
            'alias_name' => 'Selada Keriting',
            'normalized_alias' => CustomerItemAlias::normalize('Selada Keriting'),
            'unit_hint' => 'ikat',
            'ingredient_id' => $slaIkat->id,
        ]);

        // Important #1: RS pesan "Selada Keriting 5 kg" TIDAK boleh terjebak alias ikat (Rp 13.500)!
        $matched = app(OrderItemMatcherService::class)->matchItems($rs->id, [
            ['raw_name' => 'Selada Keriting', 'quantity' => 5.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null],
        ]);
        $this->assertNotSame('exact_alias', $matched[0]['match_status']);
        $this->assertSame($slaKg->id, $matched[0]['ingredient_id']);

        // Important #2: Leading qty ("3 kg ayam dada", "1.5 kg bawang merah") & "@ price (harga lama)"
        $parsed = app(LocalTextOrderParser::class)->parse("31/02/2026\n3 kg ayam dada\n1.5 kg bawang merah\n- Sawi Hijau 10 kg @ Rp 16.500 (harga lama)");
        $this->assertNull($parsed['delivery_date']); // Tanggal tidak valid tidak melempar exception
        $this->assertCount(3, $parsed['items']);
        $this->assertEquals(3.0, $parsed['items'][0]['quantity']);
        $this->assertEquals(1.5, $parsed['items'][1]['quantity']);
        $this->assertEquals(16500.0, $parsed['items'][2]['po_unit_price']);

        // Important #6: GET notaPdf pada order pending tanpa nota_number tidak boleh mutasi DB -> 404
        $pending = SupplyOrder::query()->create([
            'order_number' => 'SO-PEND-01',
            'customer_id' => $rs->id,
            'source_type' => 'portal',
            'order_date' => '2026-12-18',
            'delivery_date' => '2026-12-19',
            'status' => 'pending',
        ]);
        $this->actingAs($admin)->get(route('supply-orders.nota-pdf', $pending))->assertNotFound();
        $this->assertNull($pending->fresh()->nota_number);

        // MonthlyInvoiceService hanya menarik order status 'delivered', bukan 'confirmed'
        $confirmedOnly = SupplyOrder::query()->create([
            'order_number' => 'SO-CONF-01',
            'nota_number' => 'NT-CONF-01',
            'customer_id' => $rs->id,
            'source_type' => 'pdf',
            'order_date' => '2026-12-18',
            'delivery_date' => '2026-12-19',
            'status' => 'confirmed',
            'total_sell_amount' => 100000,
        ]);
        $this->assertNull(app(MonthlyInvoiceService::class)->generateForCustomerPeriod($rs->id, '2026-12', $admin));
        $this->assertNull($confirmedOnly->fresh()->monthly_invoice_id);
    }
}
