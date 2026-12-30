<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\OrderIntakeApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NotaCategorySplitTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private const FORBIDDEN_COST_KEYS = [
        'standard_price',
        'unit_price',
        'unit_cost_price',
        'unit_cost_snapshot',
        'cost_price',
        'subtotal_cost',
        'total_cost_amount',
        'average_unit_cost',
        'margin_amount',
        'gross_margin_pct',
    ];

    /**
     * @param  array<mixed>  $data
     */
    private function assertNoForbiddenKeys(array $data, array $forbidden = self::FORBIDDEN_COST_KEYS, string $path = 'props'): void
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $forbidden, true)) {
                $this->fail("Ditemukan field terlarang '{$key}' pada {$path}.{$key}");
            }
            if (is_array($value)) {
                $this->assertNoForbiddenKeys($value, $forbidden, "{$path}.{$key}");
            }
        }
    }

    public function test_portal_and_admin_split_mixed_po_into_separate_pasien_dokter_karyawan_notas_and_combine_into_one_monthly_invoice(): void
    {
        $this->travelTo('2026-12-23 09:00:00');

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create([
            'name' => 'RS Hermina Pasuruan',
            'nota_code' => 'HPSN',
            'nota_categories' => ['Pasien', 'Dokter', 'Karyawan'],
            'is_active' => true,
        ]);
        $otherRs = Customer::factory()->create(['is_active' => true]);
        $rsUser = User::factory()->customer($rs->id)->create();
        $otherRsUser = User::factory()->customer($otherRs->id)->create();

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 50, 'standard_price' => 31000, 'is_active' => true]);
        $ikan = Ingredient::factory()->create(['name' => 'Ikan Gurami', 'unit' => 'kg', 'current_stock' => 50, 'standard_price' => 39000, 'is_active' => true]);
        $tempe = Ingredient::factory()->create(['name' => 'Tempe Segar', 'unit' => 'kg', 'current_stock' => 50, 'standard_price' => 14000, 'is_active' => true]);

        $this->publishTestPrices([
            $ayam->id => 40000,
            $ikan->id => 50000,
            $tempe->id => 20000,
        ]);

        // Step 1: Portal RS membuat draft PO campuran
        $this->actingAs($rsUser)
            ->post(route('portal.orders.store-intake'), [
                'source_type' => 'text',
                'delivery_date' => '2026-12-23',
                'nota_category' => 'Pasien',
                'raw_text' => "Ayam Fillet 2 kg\nIkan Gurami 3 kg\nTempe Segar 4 kg",
            ])
            ->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();
        $this->assertSame('Pasien', $intake->nota_category);

        // Validasi >40 karakter ditolak
        $this->actingAs($rsUser)
            ->post(route('portal.intakes.submit', $intake), [
                'delivery_date' => '2026-12-23',
                'nota_category' => str_repeat('X', 41),
                'items' => [
                    ['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2],
                ],
            ])
            ->assertSessionHasErrors('nota_category');

        // Isolasi RS lain: RS B dilarang membuka/submit/hapus draft RS A
        $this->actingAs($otherRsUser)->get(route('portal.intakes.review', $intake))->assertForbidden();
        $this->actingAs($otherRsUser)->post(route('portal.intakes.submit', $intake), [
            'delivery_date' => '2026-12-23',
            'items' => [['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2]],
        ])->assertForbidden();
        $this->actingAs($otherRsUser)->delete(route('portal.intakes.destroy', $intake))->assertForbidden();

        // Step 2: Portal RS crosscheck & tandai peruntukan per baris lalu submit
        $this->actingAs($rsUser)
            ->post(route('portal.intakes.submit', $intake), [
                'delivery_date' => '2026-12-23',
                'nota_category' => 'Pasien',
                'items' => [
                    ['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2, 'nota_category' => 'Pasien'],
                    ['raw_name' => 'Ikan Gurami', 'ingredient_id' => $ikan->id, 'unit' => 'kg', 'quantity' => 3, 'nota_category' => 'Dokter'],
                    ['raw_name' => 'Tempe Segar', 'ingredient_id' => $tempe->id, 'unit' => 'kg', 'quantity' => 4, 'nota_category' => 'Karyawan'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $intake->refresh();
        $this->assertSame('needs_review', $intake->status);
        $this->assertNotEmpty($intake->parsed_payload['submitted_at'] ?? null);

        // Setelah submit, Portal tidak dapat menghapus draft lagi
        $this->actingAs($rsUser)
            ->delete(route('portal.intakes.destroy', $intake))
            ->assertRedirect(route('portal.intakes.review', $intake));
        $this->assertDatabaseHas('order_intakes', ['id' => $intake->id, 'status' => 'needs_review']);

        // Step 3: Admin menyetujui dengan edit kuantitas (ayam 2 -> 2.5) -> otomatis pecah 3 nota
        $this->actingAs($admin)
            ->post(route('order-intakes.approve', $intake), [
                'delivery_date' => '2026-12-23',
                'nota_category' => 'Pasien',
                'items' => [
                    ['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2.5, 'nota_category' => 'Pasien'],
                    ['raw_name' => 'Ikan Gurami', 'ingredient_id' => $ikan->id, 'unit' => 'kg', 'quantity' => 3, 'nota_category' => 'Dokter'],
                    ['raw_name' => 'Tempe Segar', 'ingredient_id' => $tempe->id, 'unit' => 'kg', 'quantity' => 4, 'nota_category' => 'Karyawan'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $intake->refresh();
        $this->assertSame('Campuran (3)', $intake->nota_category);

        $orders = SupplyOrder::query()->where('intake_id', $intake->id)->with('items')->orderBy('id')->get();
        $this->assertCount(3, $orders);
        $this->assertSame(['Pasien', 'Dokter', 'Karyawan'], $orders->pluck('nota_category')->all());
        $this->assertSame(['011226-HPSN-Pasien', '021226-HPSN-Dokter', '031226-HPSN-Karyawan'], $orders->pluck('nota_number')->all());
        $this->assertSame([$ayam->id], $orders[0]->items->pluck('ingredient_id')->all());
        $this->assertSame([$ikan->id], $orders[1]->items->pluck('ingredient_id')->all());
        $this->assertSame([$tempe->id], $orders[2]->items->pluck('ingredient_id')->all());

        // Approval ganda bersifat idempotent (tidak membuat nota duplikat)
        $this->actingAs($admin)
            ->post(route('order-intakes.approve', $intake), [
                'delivery_date' => '2026-12-23',
                'items' => [
                    ['raw_name' => 'Ayam Fillet', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2.5, 'nota_category' => 'Pasien'],
                ],
            ])
            ->assertRedirect(route('supply-orders.show', $orders[0]));
        $this->assertCount(3, SupplyOrder::query()->where('intake_id', $intake->id)->get());

        // OrderIntake index menandai split_orders_count = 3
        $this->actingAs($admin)
            ->get(route('order-intakes.index', ['status' => 'approved']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.status', 'approved')
                ->where('intakes.0.split_orders_count', 3)
                ->where('intakes.0.nota_category', 'Campuran (3)'));

        // Portal reviewIntake saat approved membaca item aktual (2.5 kg bukan 2 kg stale) tanpa cost_price
        $portalReviewRes = $this->actingAs($rsUser)
            ->get(route('portal.intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('intake.split_orders', 3)
                ->where('matchedItems.0.quantity', 2.5)
                ->where('matchedItems.0.nota_category', 'Pasien')
                ->where('matchedItems.1.nota_category', 'Dokter')
                ->where('matchedItems.2.nota_category', 'Karyawan'));
        $this->assertNoForbiddenKeys($portalReviewRes->viewData('page')['props']);

        // Portal ordersIndex & showOrder menyertakan nota_category & sibling_orders tanpa cost_price
        $portalOrdersRes = $this->actingAs($rsUser)
            ->get(route('portal.orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 3)
                ->where('orders.0.nota_category', 'Karyawan')
                ->where('orders.1.nota_category', 'Dokter')
                ->where('orders.2.nota_category', 'Pasien'));
        $this->assertNoForbiddenKeys($portalOrdersRes->viewData('page')['props']);

        $portalShowRes = $this->actingAs($rsUser)
            ->get(route('portal.orders.show', $orders[0]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.nota_category', 'Pasien')
                ->has('order.sibling_orders', 2));
        $this->assertNoForbiddenKeys($portalShowRes->viewData('page')['props']);

        // Customer RS lain 403 di pesanan RS ini
        $this->actingAs($otherRsUser)->get(route('portal.orders.show', $orders[0]))->assertForbidden();

        // Revisi pada satu nota anak (Pasien) tidak mengubah nota saudara (Dokter & Karyawan)
        $this->actingAs($admin)
            ->post("/supply-orders/{$orders[0]->id}/revisions", [
                'version' => 1,
                'message' => 'Revisi Ayam jadi 2 kg',
                'changes' => [['line' => $orders[0]->items->first()->id, 'action' => 'set', 'quantity' => 2]],
            ])
            ->assertSessionHasNoErrors();
        $revId = DB::table('order_revisions')->where('supply_order_id', $orders[0]->id)->sole()->id;
        $this->actingAs($admin)->post("/supply-orders/{$orders[0]->id}/revisions/{$revId}/approve")->assertRedirect();
        $this->assertEquals(2.0, (float) $orders[0]->items()->sole()->quantity);
        $this->assertEquals(3.0, (float) $orders[1]->items()->sole()->quantity);
        $this->assertEquals(4.0, (float) $orders[2]->items()->sole()->quantity);

        // Gudang nol field harga secara rekursif
        $gudangRes = $this->actingAs($gudang)
            ->get(route('supply-orders.show', $orders[0]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.nota_category', 'Pasien')
                ->has('order.sibling_orders', 2));
        $this->assertNoForbiddenKeys($gudangRes->viewData('page')['props']);

        // Tambah nota batal, nota belum terkirim, dan nota bersengketa pada RS sama -> wajib diabaikan invoice
        $cancelledOrder = SupplyOrder::create([
            'order_number' => 'SO-BATAL-1', 'nota_number' => '041226-HPSN', 'nota_category' => 'Batal',
            'customer_id' => $rs->id, 'source_type' => 'manual', 'order_date' => '2026-12-23',
            'delivery_date' => '2026-12-23', 'status' => 'cancelled', 'total_sell_amount' => 99999,
        ]);
        $undeliveredOrder = SupplyOrder::create([
            'order_number' => 'SO-BELUM-1', 'nota_number' => '051226-HPSN', 'nota_category' => 'Pasien',
            'customer_id' => $rs->id, 'source_type' => 'manual', 'order_date' => '2026-12-23',
            'delivery_date' => '2026-12-23', 'status' => 'confirmed', 'total_sell_amount' => 88888,
        ]);
        $disputedOrder = SupplyOrder::create([
            'order_number' => 'SO-SENGKETA-1', 'nota_number' => '061226-HPSN', 'nota_category' => 'Dokter',
            'customer_id' => $rs->id, 'source_type' => 'manual', 'order_date' => '2026-12-23',
            'delivery_date' => '2026-12-23', 'delivered_at' => '2026-12-23 10:00:00',
            'status' => 'delivered', 'total_sell_amount' => 77777, 'billing_dispute_reason' => 'Selisih berat',
        ]);

        // Realisasi 3 nota split
        foreach ($orders as $order) {
            $order->load('items');
            $item = $order->items->firstOrFail();
            $version = (int) DB::table('order_revisions')->where('supply_order_id', $order->id)->where('status', 'approved')->count() + 1;
            $this->actingAs($admin)
                ->post(route('supply-orders.fulfill', $order), [
                    'status' => 'delivered',
                    'version' => $version,
                    'weight_confirmed' => true,
                    'realization_date' => '2026-12-23',
                    'items' => [['id' => $item->id, 'delivered_quantity' => (float) $item->quantity]],
                ])
                ->assertSessionHasNoErrors();
        }

        // Uji isolasi HTML PDF view nota per order
        $notaHtml0 = view('pdf.ptmas-nota', [
            'draft' => false, 'version' => null, 'internal' => true,
            'order' => $orders[0]->fresh(['customer', 'items.ingredient']),
            'showPrices' => true, 'printedAt' => now(),
        ])->render();
        $this->assertStringContainsString('Pasien', $notaHtml0);
        $this->assertStringContainsString('Ayam Fillet', $notaHtml0);
        $this->assertStringNotContainsString('Ikan Gurami', $notaHtml0);
        $this->assertStringContainsString('Pak Iwan', $notaHtml0);
        $this->assertStringContainsString('Pihak Rumah Sakit', $notaHtml0);
        $this->assertStringContainsString($rs->name, $notaHtml0);

        // Gabung ke 1 Invoice Bulanan + generate/refresh berulang tidak menggandakan nilai
        $this->actingAs($admin)
            ->post(route('monthly-invoices.generate'), ['customer_id' => $rs->id, 'billing_period' => '2026-12'])
            ->assertSessionHasNoErrors();
        $invoice = MonthlyInvoice::sole();
        $this->assertSame(3, (int) $invoice->nota_count);
        // 2*40.000 + 3*50.000 + 4*20.000 = 310.000
        $this->assertEquals(310000.0, (float) $invoice->total_amount);

        // Pastikan nota batal/belum terkirim/bersengketa tidak masuk invoice
        $this->assertNull($cancelledOrder->fresh()->monthly_invoice_id);
        $this->assertNull($undeliveredOrder->fresh()->monthly_invoice_id);
        $this->assertNull($disputedOrder->fresh()->monthly_invoice_id);

        // Generate ulang & refreshDraft tidak menggandakan
        $this->actingAs($admin)
            ->post(route('monthly-invoices.generate'), ['customer_id' => $rs->id, 'billing_period' => '2026-12']);
        $this->actingAs($admin)
            ->post(route('monthly-invoices.refresh-draft', $invoice))
            ->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(3, (int) $invoice->nota_count);
        $this->assertEquals(310000.0, (float) $invoice->total_amount);

        // Uji HTML view PDF invoice memuat ketiga nota beserta peruntukannya
        $invoiceHtml = view('pdf.ptmas-invoice', [
            'invoice' => $invoice->fresh(['customer', 'supplyOrders.items', 'supplyOrders.intake']),
            'printedAt' => now(),
        ])->render();
        $this->assertStringContainsString('Peruntukan: Pasien', $invoiceHtml);
        $this->assertStringContainsString('Peruntukan: Dokter', $invoiceHtml);
        $this->assertStringContainsString('Peruntukan: Karyawan', $invoiceHtml);
        $this->assertStringContainsString('Pak Iwan', $invoiceHtml);
        $this->assertStringContainsString('Pihak Rumah Sakit', $invoiceHtml);
        $this->assertStringContainsString($rs->name, $invoiceHtml);
        $this->assertStringNotContainsString($cancelledOrder->nota_number, $invoiceHtml);
    }

    public function test_category_grouping_handles_case_insensitivity_literal_default_empty_same_sku_and_atomic_rollback(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['nota_code' => 'HTST', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'current_stock' => 100, 'is_active' => true]);
        $this->publishTestPrices([$ayam->id => 40000]);

        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'delivery_date' => '2026-12-24',
        ])->assertSessionHasNoErrors();

        $intake = OrderIntake::sole();

        // Rollback atomik jika grup ke-2 gagal validasi (satuan salah)
        try {
            app(OrderIntakeApprovalService::class)->approveMany($intake, [
                'order_date' => '2026-12-23',
                'delivery_date' => '2026-12-24',
                'items' => [
                    ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2, 'nota_category' => 'Pasien'],
                    ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'ikat', 'quantity' => 3, 'nota_category' => 'Dokter'],
                ],
            ], $admin);
            $this->fail('Seharusnya gagal validasi satuan pada grup ke-2.');
        } catch (ValidationException) {
            // diharapkan
        }
        $this->assertDatabaseCount('supply_orders', 0);
        $this->assertSame('needs_review', $intake->fresh()->status);

        // SKU sama pada variasi kapitalisasi pasien/Pasien, custom "__default__", kategori kosong, dan "0"
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'delivery_date' => '2026-12-24',
            'items' => [
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 1, 'nota_category' => 'pasien'],
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 2, 'nota_category' => 'Pasien'],
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 3, 'nota_category' => '__default__'],
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 4, 'nota_category' => null],
                ['raw_name' => 'Ayam Dada', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 5, 'nota_category' => 'Custom Unit'],
            ],
        ])->assertSessionHasNoErrors();

        $orders = SupplyOrder::query()->where('intake_id', $intake->id)->with('items')->orderBy('id')->get();
        // Harus menjadi 4 grup: pasien (1+2=3kg), __default__ (3kg), null (4kg), Custom Unit (5kg)
        $this->assertCount(4, $orders);
        $this->assertSame('Campuran (4)', $intake->fresh()->nota_category);
        $this->assertEquals(3.0, (float) $orders[0]->items->sum('quantity'));
        $this->assertSame('pasien', $orders[0]->nota_category);
        $this->assertSame('__default__', $orders[1]->nota_category);
        $this->assertNull($orders[2]->nota_category);
        $this->assertSame('Custom Unit', $orders[3]->nota_category);
    }

    public function test_non_active_admin_is_blocked_on_order_intakes_route(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $this->actingAs($inactiveAdmin)
            ->get(route('order-intakes.index'))
            ->assertRedirect(route('login'));
    }
}
