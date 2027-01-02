<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UnifiedOperationalFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createPublishedCustomerPeriod(
        User $admin,
        Customer $customer,
        string $startsOn,
        string $endsOn,
        array $prices,
    ): int {
        return DB::table('price_periods')->insertGetId([
            'customer_id' => $customer->id,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'prices' => json_encode($prices, JSON_THROW_ON_ERROR),
            'created_by' => $admin->id,
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_missing_contract_price_supports_po_only_save_to_contract_cross_period_guard_and_conflict(): void
    {
        $adminA = User::factory()->superAdmin()->create(['name' => 'Admin Satu']);
        $adminB = User::factory()->superAdmin()->create(['name' => 'Admin Dua']);
        $rs1 = Customer::factory()->create(['name' => 'RS Hermina Pasuruan', 'nota_code' => 'HPSN', 'is_active' => true]);
        $rs2 = Customer::factory()->create(['name' => 'RS Saiful Anwar', 'nota_code' => 'RSSA', 'is_active' => true]);

        $daging = Ingredient::factory()->create(['name' => 'Daging sapi', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $brokoli = Ingredient::factory()->create(['name' => 'Brokoli', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);

        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $today = today()->toDateString();

        // Dua RS dengan harga kontrak berbeda pada SKU yang sama, Brokoli belum ada di kontrak RS 1.
        $periodRs1Id = $this->createPublishedCustomerPeriod($adminA, $rs1, $monthStart, $monthEnd, [
            $daging->id => ['name' => $daging->name, 'unit' => 'kg', 'price' => 40000],
        ]);
        $this->createPublishedCustomerPeriod($adminA, $rs2, $monthStart, $monthEnd, [
            $daging->id => ['name' => $daging->name, 'unit' => 'kg', 'price' => 43000],
            $brokoli->id => ['name' => $brokoli->name, 'unit' => 'kg', 'price' => 26000],
        ]);

        // 1. PO 1 RS1: Brokoli diisi manual khusus PO ini saja (save_to_contract = false)
        $intake1 = OrderIntake::create([
            'customer_id' => $rs1->id,
            'uploaded_by' => $adminA->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => OrderIntake::poNumber($rs1, true),
                'input_date' => $today,
                'order_date' => $today,
                'items' => [],
            ],
        ]);

        $this->actingAs($adminA)
            ->post(route('order-intakes.approve', $intake1), [
                'delivery_date' => $today,
                'nota_category' => 'Pasien',
                'next_step' => 'shopping',
                'items' => [
                    [
                        'raw_name' => 'Brokoli',
                        'ingredient_id' => $brokoli->id,
                        'unit' => 'kg',
                        'quantity' => 2.5,
                        'manual_price' => 25000,
                        'save_to_contract' => false,
                    ],
                ],
            ])
            ->assertRedirectContains('/shopping-list')
            ->assertRedirectContains("customer_id={$rs1->id}");

        $order1 = SupplyOrder::query()->where('intake_id', $intake1->id)->firstOrFail();
        $this->assertEquals(62500.0, (float) $order1->total_sell_amount);
        // Kontrak RS1 belum berubah
        $pricesAfterPo1 = json_decode((string) DB::table('price_periods')->where('id', $periodRs1Id)->value('prices'), true);
        $this->assertArrayNotHasKey($brokoli->id, $pricesAfterPo1);

        // 2. PO 2 RS1 pada hari yang sama (peruntukan Dokter): Simpan juga ke kontrak RS bulan ini (save_to_contract = true)
        $intake2 = OrderIntake::create([
            'customer_id' => $rs1->id,
            'uploaded_by' => $adminA->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => OrderIntake::poNumber($rs1, true),
                'input_date' => $today,
                'order_date' => $today,
                'items' => [],
            ],
        ]);

        $this->actingAs($adminA)
            ->post(route('order-intakes.approve', $intake2), [
                'delivery_date' => $today,
                'nota_category' => 'Dokter',
                'items' => [
                    [
                        'raw_name' => 'Brokoli',
                        'ingredient_id' => $brokoli->id,
                        'unit' => 'kg',
                        'quantity' => 2,
                        'manual_price' => 28000,
                        'save_to_contract' => true,
                    ],
                ],
            ])
            ->assertRedirect();

        $pricesAfterPo2 = json_decode((string) DB::table('price_periods')->where('id', $periodRs1Id)->value('prices'), true);
        $this->assertSame(28000.0, (float) ($pricesAfterPo2[$brokoli->id]['price'] ?? 0));
        $this->assertDatabaseHas('ingredient_price_logs', [
            'ingredient_id' => $brokoli->id,
            'price_type' => 'sell_contract',
            'new_price' => 28000,
            'changed_by' => $adminA->id,
        ]);
        // Transaksi PO 1 historis tetap Rp62.500 (tidak berubah!)
        $this->assertEquals(62500.0, (float) $order1->refresh()->total_sell_amount);

        // 3. Konflik 2 Admin: Brokoli kini sudah punya harga kontrak Rp28.000; PO 3 Admin B tidak bisa menimpa
        $intake3 = OrderIntake::create([
            'customer_id' => $rs1->id,
            'uploaded_by' => $adminB->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => OrderIntake::poNumber($rs1, true),
                'input_date' => $today,
                'order_date' => $today,
                'items' => [],
            ],
        ]);

        $this->actingAs($adminB)
            ->post(route('order-intakes.approve', $intake3), [
                'delivery_date' => $today,
                'items' => [
                    [
                        'raw_name' => 'Brokoli',
                        'ingredient_id' => $brokoli->id,
                        'unit' => 'kg',
                        'quantity' => 1,
                        'manual_price' => 30000,
                        'save_to_contract' => true,
                    ],
                ],
            ])
            ->assertRedirect();

        // Harga kontrak tetap Rp28.000 (tidak tertimpa 30000) dan PO 3 memakai kontrak Rp28.000
        $order3 = SupplyOrder::query()->where('intake_id', $intake3->id)->firstOrFail();
        $this->assertEquals(28000.0, (float) $order3->total_sell_amount);

        // 4. Kontrak lintas bulan (periode bulan lalu): save_to_contract wajib ditolak
        $prevStart = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $prevEnd = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $rsOld = Customer::factory()->create(['name' => 'RS Lintas Bulan', 'nota_code' => 'RSLB', 'is_active' => true]);
        $this->createPublishedCustomerPeriod($adminA, $rsOld, $prevStart, $prevEnd, [
            $daging->id => ['name' => $daging->name, 'unit' => 'kg', 'price' => 39000],
        ]);

        $intakeCross = OrderIntake::create([
            'customer_id' => $rsOld->id,
            'uploaded_by' => $adminA->id,
            'source_type' => 'manual',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => OrderIntake::poNumber($rsOld, true),
                'document_order_date' => $prevStart,
                'input_date' => $today,
                'order_date' => $prevStart,
                'order_date_corrected_from' => $today,
                'order_date_correction_reason' => 'Uji kontrak lintas bulan',
                'order_date_corrected_by' => $adminA->id,
                'order_date_corrected_at' => now()->toIso8601String(),
                'items' => [],
            ],
        ]);

        $this->actingAs($adminA)
            ->post(route('order-intakes.approve', $intakeCross), [
                'delivery_date' => $today,
                'items' => [
                    [
                        'raw_name' => 'Brokoli',
                        'ingredient_id' => $brokoli->id,
                        'unit' => 'kg',
                        'quantity' => 2,
                        'manual_price' => 24000,
                        'save_to_contract' => true,
                    ],
                ],
            ])
            ->assertSessionHasErrors('items');
    }

    public function test_unified_belanja_packing_multi_nota_stock_waste_draft_idempotency_and_gudang_isolation(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Hermina Pasuruan', 'nota_code' => 'HPSN', 'is_active' => true]);

        $daging = Ingredient::factory()->create(['name' => 'Daging sapi', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $kentang = Ingredient::factory()->create(['name' => 'Kentang', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);

        $today = today()->toDateString();
        $yesterday = today()->subDay()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'PO-011226-HPSN',
            'nota_number' => '011226-HPSN',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
            'confirmed_by' => $admin->id,
            'confirmed_at' => now(),
        ]);

        $dagingLine = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $daging->id,
            'raw_item_name' => 'Daging sapi',
            'unit' => 'kg',
            'quantity' => 20,
            'unit_sell_price' => 40000,
            'subtotal_sell' => 800000,
        ]);

        $kentangLine = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $kentang->id,
            'raw_item_name' => 'Kentang',
            'unit' => 'kg',
            'quantity' => 5,
            'unit_sell_price' => 20000,
            'subtotal_sell' => 100000,
        ]);

        // 0. Role isolation Gudang: /shopping-list bebas harga jual/beli, boleh input harga pasar (complete-packing)
        $this->actingAs($gudang)
            ->get('/shopping-list')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('admin', false)
                ->where('canInputMarketPrice', true)
                ->missing('rows.0.lines.0.unit_sell_price')
                ->missing('rows.0.lines.0.standard_price')
                ->where('sources', [])
            );

        $this->actingAs($gudang)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'draft',
                'version' => 1,
                'items' => [
                    ['id' => $dagingLine->id, 'delivered_quantity' => 20],
                    ['id' => $kentangLine->id, 'delivered_quantity' => 5],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $order->update(['status' => 'confirmed']);
        $order->items()->update(['delivered_quantity' => null]);

        // 1. Draf tidak memotong stok dan tidak membuat penerimaan
        $this->actingAs($admin)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'draft',
                'version' => 1,
                'items' => [
                    ['id' => $dagingLine->id, 'bought_quantity' => 21, 'delivered_quantity' => 20.1, 'unit_buy_price' => 35000],
                    ['id' => $kentangLine->id, 'bought_quantity' => 5, 'delivered_quantity' => 5, 'unit_buy_price' => 15000],
                ],
            ])
            ->assertSessionHas('success');

        $this->assertSame('preparing', $order->refresh()->status);
        $this->assertEquals(0.0, (float) $daging->refresh()->current_stock);
        $this->assertDatabaseCount('material_receipts', 0);

        // 2. Uji parser teks nota lokal (fallback saat AI tidak dikonfigurasi)
        config(['services.gemini.api_key' => '']);
        $this->actingAs($admin)
            ->postJson(route('material-receipts.interpret'), [
                'raw_text' => "Daging sapi 10 kg @Rp35.000/kg\nKentang 5 kg @Rp15.000/kg",
            ])
            ->assertOk()
            ->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.bought', 10)
            ->assertJsonPath('items.0.price', 35000);

        // 3. Finalisasi multi-nota dengan 2 harga berbeda (10×35.000 + 11×37.000 = 21 kg, Rp757.000),
        //    belanja beda hari ($yesterday), sisa 0,9 kg ke stok!
        $payload = [
            'mode' => 'finalize',
            'version' => 1,
            'submission_id' => 'uniq-packing-001',
            'purchase_date' => $yesterday,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [
                [
                    'id' => $dagingLine->id,
                    'bought_quantity' => 21,
                    'delivered_quantity' => 20.1,
                    'unit_buy_price' => 35000, // Referensi pilihan tidak mengubah rincian nota asli Rp757.000
                    'remainder_action' => 'stock',
                ],
                [
                    'id' => $kentangLine->id,
                    'bought_quantity' => 5,
                    'delivered_quantity' => 5,
                    'unit_buy_price' => 15000,
                    'remainder_action' => 'stock',
                ],
            ],
            'receipts' => [
                [
                    'label' => 'Nota 1',
                    'shop' => 'Pasar Besar',
                    'purchase_date' => $yesterday,
                    'items' => [
                        ['ingredient_id' => $daging->id, 'unit' => 'kg', 'quantity' => 10, 'unit_price' => 35000],
                        ['ingredient_id' => $kentang->id, 'unit' => 'kg', 'quantity' => 5, 'unit_price' => 15000],
                    ],
                ],
                [
                    'label' => 'Nota 2',
                    'shop' => 'Pasar Gadang',
                    'purchase_date' => $today,
                    'items' => [
                        ['ingredient_id' => $daging->id, 'unit' => 'kg', 'quantity' => 11, 'unit_price' => 37000],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin)
            ->post(route('shopping-list.complete-packing', $order), $payload)
            ->assertRedirect(route('supply-orders.show', ['supplyOrder' => $order->id, 'from_packing' => 1]));

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        // Tagihan jual: 20,1 * 40.000 + 5 * 20.000 = 804.000 + 100.000 = 904.000
        $this->assertEquals(904000.0, (float) $order->total_sell_amount);
        // 2 nota pembelian terpisah tercipta, masing-masing menjaga harga asli Rp35.000 & Rp37.000 (total daging Rp757.000)
        $this->assertDatabaseCount('material_receipts', 2);
        $dagingReceiptTotal = (float) DB::table('material_receipt_details')
            ->where('ingredient_id', $daging->id)
            ->selectRaw('SUM(quantity * unit_price) as total')
            ->value('total');
        $this->assertEquals(757000.0, $dagingReceiptTotal);
        // Sisa 0,9 kg daging tetap masuk stok (21 - 20,1 = 0,9 kg)
        $this->assertEquals(0.9, (float) $daging->refresh()->current_stock);
        $this->assertEquals(0.0, (float) $kentang->refresh()->current_stock);

        // 4. Klik ganda dengan submission_id sama dicegah secara idempoten (stok & nota tidak dobel)
        $this->actingAs($admin)
            ->post(route('shopping-list.complete-packing', $order), $payload)
            ->assertRedirect(route('supply-orders.show', $order))
            ->assertSessionHas('info');

        $this->assertDatabaseCount('material_receipts', 2);
        $this->assertEquals(0.9, (float) $daging->refresh()->current_stock);
    }

    public function test_remainder_waste_and_insufficient_stock_and_three_decimal_notas_to_invoice_and_history(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Utama']);
        $superAdmin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Wava Husada', 'nota_code' => 'WHKP', 'is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create();
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        // 1. Uji sisa "Susut" (dibeli 2 kg, dikirim 1,03 kg -> susut 0,97 kg, sisa stok 0)
        $orderA = SupplyOrder::create([
            'order_number' => 'PO-011226-WHKP',
            'nota_number' => '011226-WHKP',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $lineA = SupplyOrderItem::create([
            'supply_order_id' => $orderA->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 1,
            'unit_sell_price' => 40000,
            'subtotal_sell' => 40000,
        ]);

        // Cek penolakan stok kurang (dikirim 5 kg saat dibeli 0 dan stok 0)
        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $orderA), [
                'mode' => 'finalize',
                'version' => 1,
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [
                    ['id' => $lineA->id, 'bought_quantity' => 0, 'delivered_quantity' => 5, 'unit_buy_price' => 0, 'remainder_action' => 'stock'],
                ],
            ])
            ->assertSessionHasErrors('packing');
        $this->assertSame('confirmed', $orderA->refresh()->status);

        // Finalisasi Nota 1: 1,03 kg * Rp40.000 = Rp41.200 (sisa 0,97 kg susut)
        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $orderA), [
                'mode' => 'finalize',
                'version' => 1,
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [
                    ['id' => $lineA->id, 'bought_quantity' => 2, 'delivered_quantity' => 1.03, 'unit_buy_price' => 32000, 'remainder_action' => 'waste'],
                ],
            ])
            ->assertRedirect();

        $this->assertEquals(41200.0, (float) $orderA->refresh()->total_sell_amount);
        $this->assertEquals(0.0, (float) $ayam->refresh()->current_stock);
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $ayam->id,
            'condition' => 'rusak',
            'quantity' => 0.97,
        ]);

        // Nota 2 (1,2 kg -> Rp48.000) dan Nota 3 (1,4 kg -> Rp56.000) -> Total 3 nota = Rp145.200
        foreach ([['PO-021226-WHKP', '021226-WHKP', 1.2, 48000.0], ['PO-031226-WHKP', '031226-WHKP', 1.4, 56000.0]] as [$poNum, $ntNum, $qty, $expectedTotal]) {
            $ord = SupplyOrder::create([
                'order_number' => $poNum,
                'nota_number' => $ntNum,
                'nota_category' => 'Pasien',
                'customer_id' => $rs->id,
                'source_type' => 'manual',
                'order_date' => $today,
                'delivery_date' => $today,
                'status' => 'confirmed',
                'created_by' => $admin->id,
            ]);
            $ln = SupplyOrderItem::create([
                'supply_order_id' => $ord->id,
                'ingredient_id' => $ayam->id,
                'raw_item_name' => 'Ayam Fillet',
                'unit' => 'kg',
                'quantity' => $qty,
                'unit_sell_price' => 40000,
                'subtotal_sell' => round($qty * 40000, 2),
            ]);
            $this->actingAs($superAdmin)->post(route('shopping-list.complete-packing', $ord), [
                'mode' => 'finalize',
                'version' => 1,
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [
                    ['id' => $ln->id, 'bought_quantity' => $qty, 'delivered_quantity' => $qty, 'unit_buy_price' => 32000, 'remainder_action' => 'stock'],
                ],
            ])->assertRedirect();

            $this->assertEquals($expectedTotal, (float) $ord->refresh()->total_sell_amount);
        }

        // Rekap Invoice Bulanan: 3 nota = Rp145.200, rekap ulang anti-duplikat
        $period = now()->format('Y-m');
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id,
            'billing_period' => $period,
        ])->assertRedirect();

        $invoice = MonthlyInvoice::query()->firstOrFail();
        $this->assertSame(3, $invoice->nota_count);
        $this->assertEquals(145200.0, (float) $invoice->total_amount);

        // Rekap ulang tidak membuat invoice kedua
        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id,
            'billing_period' => $period,
        ])->assertSessionHas('warning');
        $this->assertDatabaseCount('monthly_invoices', 1);

        // Biaya Lain dengan 3 field sederhana (khusus Super Admin; admin operasional ditolak 403)
        $this->actingAs($admin)->post(route('admin.expenses.store'), [
            'expense_date' => $today,
            'description' => 'Bensin dan kemasan kirim RS',
            'amount' => 45000,
        ])->assertForbidden();
        $this->actingAs($superAdmin)->post(route('admin.expenses.store'), [
            'expense_date' => $today,
            'description' => 'Bensin dan kemasan kirim RS',
            'amount' => 45000,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('operational_expenses', [
            'category' => 'other',
            'description' => 'Bensin dan kemasan kirim RS',
            'amount' => 45000,
        ]);

        // Riwayat Transaksi: Super Admin bisa akses & filter; Admin Operasional, Gudang & Customer ditolak (403)
        $this->actingAs($admin)->get(route('transaction-history.index'))->assertForbidden();
        $this->actingAs($superAdmin)
            ->get(route('transaction-history.index', ['customer_id' => $rs->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('TransactionHistory/Index')
                ->where('filters.customer_id', (string) $rs->id)
                ->has('entries', 4) // 3 SupplyOrder + 1 MonthlyInvoice
            );

        $this->actingAs($gudang)->get(route('transaction-history.index'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('transaction-history.index'))->assertForbidden();
    }

    public function test_gudang_can_and_customer_cannot_interpret_purchase_receipts(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $operationalAdmin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $customerUser = User::factory()->customer()->create(['customer_id' => $rs->id]);

        $this->actingAs($gudang)
            ->postJson(route('material-receipts.interpret'), ['raw_text' => 'Daging sapi 2 kg @Rp35.000/kg = Rp80.000'])
            ->assertOk()
            ->assertJsonPath('items.0.bought', 2)
            ->assertJsonPath('items.0.price', 35000)
            ->assertJsonPath('items.0.written', 80000);

        $this->actingAs($operationalAdmin)
            ->postJson(route('material-receipts.interpret'), ['raw_text' => 'Daging sapi 2 kg @Rp35.000/kg = Rp80.000'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson(route('material-receipts.interpret'), ['raw_text' => 'Daging sapi 2 kg @Rp35.000/kg = Rp80.000'])
            ->assertOk()
            ->assertJsonPath('items.0.price', 35000)
            ->assertJsonPath('items.0.written', 80000);

        $payload = ['raw_text' => 'Daging sapi 5 kg @Rp35.000/kg'];

        $this->actingAs($gudang)
            ->postJson(route('material-receipts.interpret'), $payload)
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Daging sapi');

        $this->actingAs($customerUser)
            ->postJson(route('material-receipts.interpret'), $payload)
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson(route('material-receipts.interpret'), $payload)
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Daging sapi');
    }

    public function test_complete_packing_allocates_duplicate_sku_lines_and_handles_three_decimal_waste(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Duplikat SKU', 'nota_code' => 'DSKU', 'is_active' => true]);
        $wortel = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'PO-011226-DSKU',
            'nota_number' => '011226-DSKU',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);

        $line1 = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $wortel->id,
            'raw_item_name' => 'Wortel potong dadu',
            'unit' => 'kg',
            'quantity' => 2.0,
            'unit_sell_price' => 15000,
            'subtotal_sell' => 30000,
        ]);

        $line2 = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $wortel->id,
            'raw_item_name' => 'Wortel potong korek',
            'unit' => 'kg',
            'quantity' => 1.0,
            'unit_sell_price' => 15000,
            'subtotal_sell' => 15000,
        ]);

        $this->actingAs($admin)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'finalize',
                'version' => 1,
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [
                    [
                        'id' => $line1->id,
                        'bought_quantity' => 2.005,
                        'delivered_quantity' => 2.0,
                        'unit_buy_price' => 11000,
                        'remainder_action' => 'waste',
                    ],
                    [
                        'id' => $line2->id,
                        'bought_quantity' => 1.0,
                        'delivered_quantity' => 1.0,
                        'unit_buy_price' => 11000,
                        'remainder_action' => 'stock',
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('delivered', $order->refresh()->status);
        $this->assertEquals(2.0, (float) $line1->refresh()->reserved_quantity);
        $this->assertEquals(1.0, (float) $line2->refresh()->reserved_quantity);
        $this->assertEquals(2.0, (float) DB::table('receipt_allocations')->where('supply_order_item_id', $line1->id)->sum('quantity'));
        $this->assertEquals(1.0, (float) DB::table('receipt_allocations')->where('supply_order_item_id', $line2->id)->sum('quantity'));
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $wortel->id,
            'condition' => 'rusak',
            'quantity' => 0.005,
        ]);
    }

    private function seedHistoryIntakes(bool $approvedToday = false): int
    {
        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin);
        $base = [
            'customer_id' => Customer::factory()->create()->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'manual',
        ];
        $id = DB::table('order_intakes')->insertGetId($base + [
            'external_po_number' => 'PO-UNIK-123',
            'status' => 'approved',
            'approved_at' => $approvedToday ? now() : now()->subDays(2),
            'created_at' => now()->subDays(3),
        ]);
        DB::table('order_intakes')->insert(array_fill(0, 105, $base + [
            'status' => 'needs_review',
            'created_at' => now()->subDay(),
        ]));

        return $id;
    }

    public function test_transaction_history_orders_by_approval_before_limiting_intakes(): void
    {
        $id = $this->seedHistoryIntakes(approvedToday: true);
        $this->get(route('transaction-history.index', ['type' => 'po']))
            ->assertOk()->assertInertia(fn ($page) => $page->has('entries', 100)->where('entries.0.id', "po-{$id}"));
    }

    public function test_transaction_history_applies_status_before_limiting_intakes(): void
    {
        $id = $this->seedHistoryIntakes();
        $this->get(route('transaction-history.index', ['status' => 'approved']))
            ->assertOk()->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.id', "po-{$id}"));
    }

    public function test_transaction_history_searches_references_and_labels_before_limiting_intakes(): void
    {
        $id = $this->seedHistoryIntakes();
        foreach (['po-unik-123', 'disetujui', 'po masuk disetujui'] as $search) {
            $this->get(route('transaction-history.index', ['search' => $search]))
                ->assertOk()->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.id', "po-{$id}"));
        }
    }

    public function test_history_search_matches_literal_wildcards_in_parsed_po_after_unrelated_notes(): void
    {
        $id = $this->seedHistoryIntakes();
        $reference = 'PO-50%_\\A';
        DB::table('order_intakes')->where('id', $id)->update([
            'parsed_payload' => json_encode(['po_number' => $reference], JSON_THROW_ON_ERROR),
        ]);
        DB::table('order_intakes')->where('id', '!=', $id)->update(['notes' => $reference]);

        $this->get(route('transaction-history.index', ['search' => $reference]))
            ->assertOk()->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.reference', $reference));
    }

    public function test_transaction_history_filters_historical_dates_beyond_latest_hundred_rows(): void
    {
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Riwayat Lama', 'nota_code' => 'RRLM', 'is_active' => true]);

        $oldTimestamp = '2026-10-15 09:30:00';
        $oldOrderId = DB::table('supply_orders')->insertGetId([
            'order_number' => 'PO-151026-RRLM',
            'nota_number' => '151026-RRLM',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-10-15',
            'delivery_date' => '2026-10-15',
            'status' => 'delivered',
            'total_sell_amount' => 120000,
            'created_by' => $admin->id,
            'delivered_by' => $admin->id,
            'delivered_at' => $oldTimestamp,
            'created_at' => $oldTimestamp,
            'updated_at' => $oldTimestamp,
        ]);

        $nowStr = now()->format('Y-m-d H:i:s');
        $todayStr = today()->toDateString();
        $bulkRows = [];
        for ($i = 1; $i <= 105; $i++) {
            $bulkRows[] = [
                'order_number' => sprintf('PO-NEW-%03d', $i),
                'nota_number' => sprintf('NT-NEW-%03d', $i),
                'customer_id' => $rs->id,
                'source_type' => 'manual',
                'order_date' => $todayStr,
                'delivery_date' => $todayStr,
                'status' => 'delivered',
                'total_sell_amount' => 50000,
                'created_by' => $admin->id,
                'delivered_by' => $admin->id,
                'delivered_at' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }
        DB::table('supply_orders')->insert($bulkRows);

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(route('transaction-history.index', [
                'type' => 'delivery',
                'from' => '2026-10-15',
                'to' => '2026-10-15',
            ]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('TransactionHistory/Index')
                ->has('entries', 1)
                ->where('entries.0.id', "so-{$oldOrderId}")
                ->where('entries.0.reference', '151026-RRLM')
            );
    }

    public function test_complete_packing_blocks_receipt_subtotal_discrepancy_until_checked_difference_confirmed(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Selisih Nota', 'nota_code' => 'SLSH', 'is_active' => true]);
        $daging = Ingredient::factory()->create(['name' => 'Daging sapi', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'PO-011226-SLSH',
            'nota_number' => '011226-SLSH',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $superAdmin->id,
        ]);

        $line = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $daging->id,
            'raw_item_name' => 'Daging sapi',
            'unit' => 'kg',
            'quantity' => 2.0,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 90000,
        ]);

        $basePayload = [
            'mode' => 'finalize',
            'version' => 1,
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [
                [
                    'id' => $line->id,
                    'bought_quantity' => 2.0,
                    'delivered_quantity' => 2.0,
                    'unit_buy_price' => 35000,
                    'remainder_action' => 'stock',
                ],
            ],
            'receipts' => [
                [
                    'label' => 'Nota 1',
                    'shop' => 'Pasar Induk',
                    'purchase_date' => $today,
                    'checked_difference' => false,
                    'items' => [
                        [
                            'ingredient_id' => $daging->id,
                            'unit' => 'kg',
                            'quantity' => 2.0,
                            'unit_price' => 35000,
                            'written' => 80000,
                        ],
                    ],
                ],
            ],
        ];

        // Tanpa konfirmasi selisih -> ditolak untuk Gudang maupun Super Admin, tidak ada nota/penerimaan tersimpan
        $this->actingAs($gudang)
            ->post(route('shopping-list.complete-packing', $order), $basePayload)
            ->assertSessionHasErrors('invoice_total');

        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertDatabaseCount('material_receipts', 0);

        // Setelah konfirmasi selisih -> diterima dan finalisasi berhasil
        $basePayload['receipts'][0]['checked_difference'] = true;

        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $order), $basePayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('delivered', $order->refresh()->status);
        $this->assertDatabaseCount('material_receipts', 1);
    }

    public function test_r5_approval_blocks_unknown_unit_empty_unit_ikat_vs_kg_mismatch_and_non_positive_qty(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS R5 Unit', 'nota_code' => 'R5UN', 'is_active' => true]);
        $wortelKg = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'current_stock' => 10, 'is_active' => true]);
        $sawiIkat = Ingredient::factory()->create(['name' => 'Sawi Ikat', 'unit' => 'ikat', 'current_stock' => 10, 'is_active' => true]);
        $tahuPcs = Ingredient::factory()->create(['name' => 'Tahu', 'unit' => 'pcs', 'current_stock' => 10, 'is_active' => true]);

        $today = today()->toDateString();
        $this->createPublishedCustomerPeriod($superAdmin, $rs, now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString(), [
            $wortelKg->id => ['name' => $wortelKg->name, 'unit' => 'kg', 'price' => 22000],
            $sawiIkat->id => ['name' => $sawiIkat->name, 'unit' => 'ikat', 'price' => 5000],
            $tahuPcs->id => ['name' => $tahuPcs->name, 'unit' => 'pcs', 'price' => 1500],
        ]);

        $makeIntake = fn () => OrderIntake::create([
            'customer_id' => $rs->id,
            'uploaded_by' => $superAdmin->id,
            'source_type' => 'text',
            'status' => 'needs_review',
            'parsed_payload' => [
                'po_number' => OrderIntake::poNumber($rs, true),
                'input_date' => $today,
                'order_date' => $today,
                'items' => [],
            ],
        ]);

        // 1. Satuan tak dikenal (satuan-X) ditolak
        $this->actingAs($superAdmin)->post(route('order-intakes.approve', $makeIntake()), [
            'delivery_date' => $today,
            'items' => [[
                'raw_name' => 'Wortel',
                'ingredient_id' => $wortelKg->id,
                'unit' => 'satuan-X',
                'quantity' => 2,
            ]],
        ])->assertSessionHasErrors('items');

        // 2. Pesanan ikat untuk SKU kg ditolak (tidak ada konversi otomatis ikat -> kg)
        $this->actingAs($superAdmin)->post(route('order-intakes.approve', $makeIntake()), [
            'delivery_date' => $today,
            'items' => [[
                'raw_name' => 'Wortel',
                'ingredient_id' => $wortelKg->id,
                'unit' => 'ikat',
                'quantity' => 2,
            ]],
        ])->assertSessionHasErrors('items');

        // 3. Satuan kosong pada SKU pcs ditolak (UnitNormalizer('') tidak boleh lolos jadi 'pcs')
        $this->actingAs($superAdmin)->post(route('order-intakes.approve', $makeIntake()), [
            'delivery_date' => $today,
            'items' => [[
                'raw_name' => 'Tahu',
                'ingredient_id' => $tahuPcs->id,
                'unit' => '',
                'quantity' => 5,
            ]],
        ])->assertSessionHasErrors();

        // 4. Qty 0 dan negatif ditolak
        $this->actingAs($superAdmin)->post(route('order-intakes.approve', $makeIntake()), [
            'delivery_date' => $today,
            'items' => [[
                'raw_name' => 'Sawi Ikat',
                'ingredient_id' => $sawiIkat->id,
                'unit' => 'ikat',
                'quantity' => 0,
            ]],
        ])->assertSessionHasErrors();

        // 5. Kontrak ikat dengan pesanan ikat lolos bersih sesuai kontrak (2 ikat × Rp5.000 = Rp10.000)
        $validIntake = $makeIntake();
        $this->actingAs($superAdmin)->post(route('order-intakes.approve', $validIntake), [
            'delivery_date' => $today,
            'items' => [[
                'raw_name' => 'Sawi Ikat',
                'ingredient_id' => $sawiIkat->id,
                'unit' => 'ikat',
                'quantity' => 2,
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $createdOrder = SupplyOrder::query()->where('intake_id', $validIntake->id)->firstOrFail();
        $this->assertEquals(10000.0, (float) $createdOrder->total_sell_amount);
        $this->assertSame('ikat', $createdOrder->items()->firstOrFail()->unit);
    }

    public function test_bug_v2_013_wortel_1_035_kg_text_extraction_review_and_approve_subtotal(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Desimal Presisi', 'nota_code' => 'RSDP', 'is_active' => true]);
        $wortel = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'current_stock' => 5, 'is_active' => true]);
        $today = today()->toDateString();

        $this->createPublishedCustomerPeriod($superAdmin, $rs, now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString(), [
            $wortel->id => ['name' => 'Wortel', 'unit' => 'kg', 'price' => 22000],
        ]);

        // Ekstraksi teks "Wortel 1,035 kg" menghasilkan quantity 1.035 (bukan 1035)
        $this->actingAs($superAdmin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'text',
            'delivery_date' => $today,
            'raw_text' => 'Wortel 1,035 kg',
        ])->assertRedirect();

        $intake = OrderIntake::query()->where('customer_id', $rs->id)->latest('id')->firstOrFail();

        $this->actingAs($superAdmin)
            ->get(route('order-intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('matchedItems.0.quantity', 1.035)
                ->where('matchedItems.0.ingredient_id', $wortel->id));

        // Simpan draf dengan 1.035 lalu approve -> subtotal Rp22.770 (bukan Rp22.770.000)
        $this->actingAs($superAdmin)->post(route('order-intakes.approve', $intake), [
            'review_version' => 1,
            'delivery_date' => $today,
            'items' => [[
                'raw_name' => 'Wortel',
                'ingredient_id' => $wortel->id,
                'unit' => 'kg',
                'quantity' => 1.035,
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $order = SupplyOrder::query()->where('intake_id', $intake->id)->firstOrFail();
        $this->assertEquals(22770.0, (float) $order->total_sell_amount);
        $this->assertEquals(1.035, (float) $order->items()->firstOrFail()->quantity);
    }

    public function test_bug_v2_007_packing_rejects_unconfirmed_receipt_subtotal_difference_atomically(): void
    {
        $gudang = User::factory()->gudang()->create();
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Selisih Nota', 'nota_code' => 'RSSN', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'PO-091226-RSSN',
            'nota_number' => '091226-RSSN',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'created_by' => $admin->id,
            'confirmed_by' => $admin->id,
            'confirmed_at' => now(),
        ]);

        $line = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 2,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 90000,
        ]);

        $basePayload = [
            'mode' => 'finalize',
            'version' => 1,
            'purchase_date' => $today,
            'realization_date' => $today,
            'weight_confirmed' => true,
            'items' => [[
                'id' => $line->id,
                'use_stock' => false,
                'selected_stock_quantity' => 0,
                'bought_quantity' => 2,
                'delivered_quantity' => 2,
                'unit_buy_price' => 35000,
                'remainder_action' => 'stock',
            ]],
            'receipts' => [[
                'label' => 'Nota Pasar',
                'purchase_date' => $today,
                'invoice_total' => 80000,
                'checked_difference' => false,
                'items' => [[
                    'ingredient_id' => $ayam->id,
                    'unit' => 'kg',
                    'quantity' => 2,
                    'unit_price' => 35000,
                ]],
            ]],
        ];

        // Ditolak server-side & rollback atomik ketika checked_difference = false (80.000 vs 70.000)
        $this->actingAs($gudang)
            ->post(route('shopping-list.complete-packing', $order), $basePayload)
            ->assertSessionHasErrors('invoice_total');

        $this->assertDatabaseCount('material_receipts', 0);
        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertEquals(0.0, (float) $ayam->refresh()->current_stock);

        // Berhasil ketika selisih dikonfirmasi (checked_difference = true)
        $basePayload['receipts'][0]['checked_difference'] = true;
        $this->actingAs($gudang)
            ->post(route('shopping-list.complete-packing', $order), $basePayload)
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('material_receipts', 1);
        $this->assertSame('delivered', $order->refresh()->status);
    }

    public function test_bug_v2_010_gudang_shopping_list_sanitizes_packing_draft_against_price_leak(): void
    {
        $gudang = User::factory()->gudang()->create();
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Isolasi Draft', 'nota_code' => 'RSID', 'is_active' => true]);
        $tomat = Ingredient::factory()->create(['name' => 'Tomat', 'unit' => 'kg', 'current_stock' => 5, 'standard_price' => 12345, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'PO-101226-RSID',
            'nota_number' => '101226-RSID',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'total_sell_amount' => 987654,
            'packing_draft' => [
                'purchase_date' => $today,
                'realization_date' => $today,
                'saved_by' => $admin->id,
                'saved_at' => now()->toIso8601String(),
                'total_sell_amount' => 987654,
                'average_unit_cost' => 11111,
                'items' => [[
                    'id' => 1,
                    'use_stock' => true,
                    'selected_stock_quantity' => 1,
                    'bought_quantity' => 2,
                    'delivered_quantity' => 3,
                    'unit_buy_price' => 12000,
                    'remainder_action' => 'stock',
                    'unit_sell_price' => 25000,
                    'selling_price' => 26000,
                    'standard_price' => 12345,
                    'average_unit_cost' => 11111,
                    'total_sell_amount' => 75000,
                ]],
            ],
            'created_by' => $admin->id,
            'confirmed_by' => $admin->id,
            'confirmed_at' => now(),
        ]);

        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $tomat->id,
            'raw_item_name' => 'Tomat',
            'unit' => 'kg',
            'quantity' => 3,
            'unit_sell_price' => 25000,
            'subtotal_sell' => 75000,
        ]);

        $response = $this->actingAs($gudang)->get(route('shopping-list.index', ['all' => 1]));
        $response->assertOk();

        $json = json_encode($response->viewData('page')['props']['rows'] ?? [], JSON_THROW_ON_ERROR);
        foreach (['unit_sell_price', 'selling_price', 'standard_price', 'average_unit_cost', 'total_sell_amount'] as $forbiddenKey) {
            $this->assertStringNotContainsString('"'.$forbiddenKey.'"', $json, "Key sensitif {$forbiddenKey} bocor ke payload Gudang!");
        }
    }
}
