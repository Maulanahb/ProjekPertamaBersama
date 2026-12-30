<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\GeminiOrderParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Tests\TestCase;

class PoDateSeparationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, float>  $janPrices
     * @param  array<int, float>  $febPrices
     */
    private function publishJanFebPeriods(User $admin, int $customerId, array $janPrices, array $febPrices): array
    {
        $janId = DB::table('price_periods')->insertGetId([
            'customer_id' => $customerId,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-31',
            'prices' => json_encode(
                collect($janPrices)->mapWithKeys(fn (float $price, int $id) => [
                    $id => ['name' => Ingredient::findOrFail($id)->name, 'unit' => Ingredient::findOrFail($id)->unit, 'price' => $price],
                ])->all(),
                JSON_THROW_ON_ERROR,
            ),
            'published_at' => now(),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $febId = DB::table('price_periods')->insertGetId([
            'customer_id' => $customerId,
            'starts_on' => '2026-02-01',
            'ends_on' => '2026-02-28',
            'prices' => json_encode(
                collect($febPrices)->mapWithKeys(fn (float $price, int $id) => [
                    $id => ['name' => Ingredient::findOrFail($id)->name, 'unit' => Ingredient::findOrFail($id)->unit, 'price' => $price],
                ])->all(),
                JSON_THROW_ON_ERROR,
            ),
            'published_at' => now(),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$janId, $febId];
    }

    public function test_admin_po_dated_jan_31_entered_feb_1_uses_feb_price_and_realization_in_feb_bills_in_feb(): void
    {
        $this->travelTo('2026-02-01 09:00:00');
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HJAN', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 50, 'is_active' => true]);
        [$janPeriodId, $febPeriodId] = $this->publishJanFebPeriods($admin, $rs->id, [$ayam->id => 40000], [$ayam->id => 50000]);

        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'text',
            'document_order_date' => '2026-01-31',
            'delivery_date' => '2026-02-02',
            'raw_text' => "Tgl PO: 31/01/2026\nAyam Fillet 3 kg",
        ])->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();
        $this->assertSame('2026-01-31', $intake->documentOrderDate());
        $this->assertSame('2026-02-01', $intake->inputDate());
        $this->assertSame('2026-02-01', $intake->effectiveOrderDate());

        // Kirim pada 2026-02-02 tidak mengubah tanggal acuan harga draf (2026-02-01); manipulasi order_date biasa diabaikan
        $this->travelTo('2026-02-02 09:00:00');
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'order_date' => '2026-01-31',
            'delivery_date' => '2026-02-02',
            'items' => [
                ['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 3],
            ],
        ])->assertSessionHasNoErrors();

        $order = SupplyOrder::sole()->load('items');
        $this->assertSame('2026-02-01', $order->order_date->toDateString());
        $this->assertSame($febPeriodId, (int) $order->items->first()->price_period_id);
        $this->assertNotSame($janPeriodId, (int) $order->items->first()->price_period_id);
        $this->assertEquals(50000.0, (float) $order->items->first()->unit_sell_price);

        // Realisasi di Feb -> omzet & invoice masuk Feb 2026
        $this->actingAs($admin)->post(route('supply-orders.fulfill', $order), [
            'status' => 'delivered',
            'version' => 1,
            'weight_confirmed' => true,
            'realization_date' => '2026-02-01',
            'items' => [['id' => $order->items->first()->id, 'delivered_quantity' => 3]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id,
            'billing_period' => '2026-01',
        ]);
        $this->assertDatabaseCount('monthly_invoices', 0);

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id,
            'billing_period' => '2026-02',
        ])->assertSessionHasNoErrors();
        $invoice = MonthlyInvoice::sole();
        $this->assertSame('2026-02', $invoice->billing_period);
        $this->assertEquals(150000.0, (float) $invoice->total_amount);

        // PDF Invoice tetap menampilkan Tgl PO dokumen asli 31/01/2026
        $html = view('pdf.ptmas-invoice', [
            'invoice' => $invoice->fresh(['customer', 'supplyOrders.items', 'supplyOrders.intake']),
            'printedAt' => now(),
        ])->render();
        $this->assertStringContainsString('31/01/2026', $html);

        // Koreksi tanggal setelah approved ditolak / di-redirect tanpa mengubah order_date
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'corrected_order_date' => '2026-01-31',
            'order_date_correction_reason' => 'Coba ubah pasca approve',
            'delivery_date' => '2026-02-02',
            'items' => [['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 3]],
        ])->assertRedirect(route('supply-orders.show', $order));
        $this->assertSame('2026-02-01', $order->fresh()->order_date->toDateString());
    }

    public function test_portal_po_dated_jan_31_entered_feb_1_uses_feb_price_and_ignores_customer_date_correction(): void
    {
        $this->travelTo('2026-02-01 09:00:00');
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HPRT', 'is_active' => true]);
        $rsUser = User::factory()->customer($rs->id)->create();
        $sawi = Ingredient::factory()->create(['name' => 'Sawi Hijau', 'unit' => 'kg', 'current_stock' => 50, 'is_active' => true]);
        [$janId, $febId] = $this->publishJanFebPeriods($admin, $rs->id, [$sawi->id => 15000], [$sawi->id => 20000]);

        $this->actingAs($rsUser)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'document_order_date' => '2026-01-31',
            'input_date' => '2026-01-10', // klien mencoba spoof input_date -> wajib diabaikan
            'delivery_date' => '2026-02-02',
            'raw_text' => 'Sawi Hijau 5 kg',
        ])->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();
        $this->assertSame('2026-01-31', $intake->documentOrderDate());
        $this->assertSame('2026-02-01', $intake->inputDate());
        $this->assertSame('2026-02-01', $intake->effectiveOrderDate());

        // Customer mengirim corrected_order_date saat submit -> diabaikan total
        $this->actingAs($rsUser)->post(route('portal.intakes.submit', $intake), [
            'delivery_date' => '2026-02-02',
            'order_date' => '2026-01-31',
            'corrected_order_date' => '2026-01-31',
            'order_date_correction_reason' => 'Percobaan manipulasi RS',
            'items' => [['raw_name' => 'Sawi Hijau', 'ingredient_id' => $sawi->id, 'unit' => 'kg', 'quantity' => 5]],
        ])->assertSessionHasNoErrors();

        $intake->refresh();
        $this->assertSame('2026-02-01', $intake->effectiveOrderDate());
        $this->assertArrayNotHasKey('order_date_corrected_at', $intake->parsed_payload);

        // Portal reviewIntake tidak mengirim audit koreksi internal Admin
        $this->actingAs($rsUser)->get(route('portal.intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.document_order_date', '2026-01-31')
                ->where('intake.input_date', '2026-02-01')
                ->where('intake.order_date', '2026-02-01')
                ->missing('intake.order_date_correction'));

        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'delivery_date' => '2026-02-02',
            'items' => [['raw_name' => 'Sawi Hijau', 'ingredient_id' => $sawi->id, 'unit' => 'kg', 'quantity' => 5]],
        ])->assertSessionHasNoErrors();

        $order = SupplyOrder::sole()->load('items');
        $this->assertSame($febId, (int) $order->items->first()->price_period_id);
        $this->assertNotSame($janId, (int) $order->items->first()->price_period_id);
        $this->assertEquals(20000.0, (float) $order->items->first()->unit_sell_price);
    }

    public function test_manual_po_without_doc_date_uses_input_date_and_admin_correction_requires_reason(): void
    {
        $this->travelTo('2026-02-01 09:00:00');
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HMAN', 'is_active' => true]);
        $item = Ingredient::factory()->create(['name' => 'Bawang Merah', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);
        [$janId, $febId] = $this->publishJanFebPeriods($admin, $rs->id, [$item->id => 25000], [$item->id => 32000]);

        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'delivery_date' => '2026-02-03',
        ])->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();
        $this->assertNull($intake->documentOrderDate());
        $this->assertSame('2026-02-01', $intake->inputDate());
        $this->assertSame('2026-02-01', $intake->effectiveOrderDate());

        // Koreksi tanpa alasan ditolak
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'corrected_order_date' => '2026-01-31',
            'order_date_correction_reason' => '   ',
            'delivery_date' => '2026-02-03',
            'items' => [['raw_name' => 'Bawang Merah', 'ingredient_id' => $item->id, 'unit' => 'kg', 'quantity' => 2]],
        ])->assertSessionHasErrors('order_date_correction_reason');
        $this->assertDatabaseCount('supply_orders', 0);

        // Koreksi dengan alasan sukses + audit lengkap + harga mengikuti Jan
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'corrected_order_date' => '2026-01-31',
            'order_date_correction_reason' => 'Tanggal pada surat asli RS 31 Jan',
            'delivery_date' => '2026-02-03',
            'items' => [['raw_name' => 'Bawang Merah', 'ingredient_id' => $item->id, 'unit' => 'kg', 'quantity' => 2]],
        ])->assertSessionHasNoErrors();

        $intake->refresh();
        $this->assertNull($intake->documentOrderDate());
        $this->assertSame('2026-02-01', $intake->parsed_payload['order_date_corrected_from']);
        $this->assertSame('Tanggal pada surat asli RS 31 Jan', $intake->parsed_payload['order_date_correction_reason']);
        $this->assertSame($admin->id, $intake->parsed_payload['order_date_corrected_by']);
        $this->assertNotEmpty($intake->parsed_payload['order_date_corrected_at']);

        $order = SupplyOrder::sole()->load('items');
        $this->assertSame($janId, (int) $order->items->first()->price_period_id);
        $this->assertNotSame($febId, (int) $order->items->first()->price_period_id);
        $this->assertEquals(25000.0, (float) $order->items->first()->unit_sell_price);
    }

    public function test_mixed_split_po_cross_month_unpublished_period_fallback_and_gemini_preserves_doc_date(): void
    {
        $this->travelTo('2026-02-01 09:00:00');
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HMIX', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);

        // Belum ada harga terbit -> approve gagal atomik
        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'document_order_date' => '2026-01-31',
            'delivery_date' => '2026-02-05',
        ])->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();

        $number = $intake->parsed_payload['po_number'];
        $this->travelTo('2026-02-02 09:00:00');

        // Gemini fill TIDAK boleh menimpa document_order_date yang sudah ada
        $geminiMock = Mockery::mock(GeminiOrderParser::class);
        $geminiMock->shouldReceive('parse')->once()->andReturn([
            'customer_name' => $rs->name,
            'order_date' => '2026-02-01',
            'external_po_number' => 'PO-GEM-01',
            'input_date' => '2026-01-15',
            'po_number' => 'AI-INVALID',
            'delivery_date' => '2026-02-05',
            'items' => [['raw_name' => 'Ayam', 'quantity' => 2.0, 'unit' => 'kg', 'po_unit_price' => null, 'notes' => null]],
            'parser_engine' => 'gemini_flash',
            'warnings' => [],
        ]);
        $this->app->instance(GeminiOrderParser::class, $geminiMock);

        $this->actingAs($admin)->post(route('order-intakes.gemini', $intake), [
            'raw_text' => 'Ayam 2 kg',
        ])->assertRedirect(route('order-intakes.review', $intake));

        $intake->refresh();
        $this->assertSame('2026-02-01', $intake->inputDate());
        $this->assertSame($number, $intake->parsed_payload['po_number']);
        $this->assertSame('2026-01-31', $intake->documentOrderDate());
        $this->assertSame('2026-02-01', $intake->effectiveOrderDate());

        // Tanpa harga terbit -> gagal atomik
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'delivery_date' => '2026-02-05',
            'items' => [
                ['raw_name' => 'Ayam', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1, 'nota_category' => 'Pasien'],
                ['raw_name' => 'Ayam', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1, 'nota_category' => 'Dokter'],
                ['raw_name' => 'Ayam', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1, 'nota_category' => 'Karyawan'],
            ],
        ])->assertSessionHasErrors('order_date');
        $this->assertDatabaseCount('supply_orders', 0);

        // Terbitkan periode lama 2026-01-01 s.d. 2026-01-20 (gap -> butuh confirmed_price_source)
        $gapPeriodId = DB::table('price_periods')->insertGetId([
            'customer_id' => $rs->id,
            'starts_on' => '2026-01-01',
            'ends_on' => '2026-01-20',
            'prices' => json_encode([$ayam->id => ['name' => 'Ayam', 'unit' => 'kg', 'price' => 38000]], JSON_THROW_ON_ERROR),
            'published_at' => now(),
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Tanpa confirmed_price_source -> ditolak
        $payload = [
            'delivery_date' => '2026-02-05',
            'items' => [
                ['raw_name' => 'Ayam', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1, 'nota_category' => 'Pasien'],
                ['raw_name' => 'Ayam', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1, 'nota_category' => 'Dokter'],
                ['raw_name' => 'Ayam', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1, 'nota_category' => 'Karyawan'],
            ],
        ];
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), $payload)
            ->assertSessionHasErrors('confirmed_price_source');

        // Dengan confirmed_price_source -> 3 nota split berbagi price_period_id & tanggal acuan draf (2026-02-01)
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), $payload + ['confirmed_price_source' => "period-{$gapPeriodId}"])
            ->assertSessionHasNoErrors();

        $orders = SupplyOrder::query()->where('intake_id', $intake->id)->with('items')->orderBy('id')->get();
        $this->assertCount(3, $orders);
        foreach ($orders as $order) {
            $this->assertSame('2026-02-01', $order->order_date->toDateString());
            $this->assertSame($gapPeriodId, (int) $order->items->first()->price_period_id);
        }
    }

    public function test_bug_v2_008_doc_nov_30_draft_dec_29_submit_dec_30_uses_dec_draft_price(): void
    {
        $this->travelTo('2026-12-29 09:00:00');
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HB08', 'is_active' => true]);
        $rsUser = User::factory()->customer($rs->id)->create();
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 50, 'is_active' => true]);

        DB::table('price_periods')->insert([
            [
                'customer_id' => $rs->id,
                'starts_on' => '2026-11-01',
                'ends_on' => '2026-11-30',
                'prices' => json_encode([$ayam->id => ['name' => 'Ayam Fillet', 'unit' => 'kg', 'price' => 40000]], JSON_THROW_ON_ERROR),
                'published_at' => now(),
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $rs->id,
                'starts_on' => '2026-12-01',
                'ends_on' => '2026-12-29',
                'prices' => json_encode([$ayam->id => ['name' => 'Ayam Fillet', 'unit' => 'kg', 'price' => 45000]], JSON_THROW_ON_ERROR),
                'published_at' => now(),
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'customer_id' => $rs->id,
                'starts_on' => '2026-12-30',
                'ends_on' => '2026-12-31',
                'prices' => json_encode([$ayam->id => ['name' => 'Ayam Fillet', 'unit' => 'kg', 'price' => 48000]], JSON_THROW_ON_ERROR),
                'published_at' => now(),
                'created_by' => $admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Draf dibuat 2026-12-29 dengan tanggal dokumen 2026-11-30
        $this->actingAs($rsUser)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'document_order_date' => '2026-11-30',
            'delivery_date' => '2026-12-31',
            'raw_text' => 'Ayam Fillet 4 kg',
        ])->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();
        $this->assertSame('2026-11-30', $intake->documentOrderDate());
        $this->assertSame('2026-12-29', $intake->inputDate());
        $this->assertSame('2026-12-29', $intake->effectiveOrderDate());

        // Kirim & setujui pada 2026-12-30 -> harga tetap mengacu tanggal draf 2026-12-29 (Rp 45.000), bukan Nov (40.000) atau 30 Des (48.000)
        $this->travelTo('2026-12-30 10:00:00');
        $this->actingAs($rsUser)->post(route('portal.intakes.submit', $intake), [
            'delivery_date' => '2026-12-31',
            'items' => [['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 4]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->get(route('order-intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.document_order_date', '2026-11-30')
                ->where('intake.input_date', '2026-12-29')
                ->where('intake.order_date', '2026-12-29')
                ->where('matchedItems.0.contract_price', 45000));

        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'delivery_date' => '2026-12-31',
            'items' => [['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 4]],
        ])->assertSessionHasNoErrors();

        $order = SupplyOrder::sole()->load('items');
        $this->assertSame('2026-12-29', $order->order_date->toDateString());
        $this->assertSame('2026-11-30', $order->intake?->documentOrderDate());
        $this->assertEquals(45000.0, (float) $order->items->first()->unit_sell_price);
        $this->assertEquals(180000.0, (float) $order->total_sell_amount);
    }
}
