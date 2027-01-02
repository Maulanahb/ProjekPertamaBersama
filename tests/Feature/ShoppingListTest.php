<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\SupplyOrderFulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShoppingListTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservations_are_shared_rechecked_and_released_after_revision(): void
    {
        $user = User::factory()->customer(Customer::factory()->create()->id)->create();
        $admin = User::factory()->superAdmin()->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true, 'current_stock' => 5]);
        $this->publishTestPrices([$rice->id => 12000]);
        $this->actingAs($user)->get('/shopping-list')->assertForbidden();
        foreach ([today(), today()->addDay()] as $date) {
            $this->createPendingOrder($user, $rice, 20, $date->toDateString());
        }
        [$first,$second] = SupplyOrder::orderBy('id')->get();
        $this->actingAs($admin)->get('/shopping-list?all=1')->assertInertia(fn ($p) => $p->has('rows', 0));
        $first->update(['status' => 'confirmed']);
        $second->update(['status' => 'preparing']);
        $this->actingAs(User::factory()->gudang()->create())->get('/shopping-list')->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.lines.0.free', 5)->missing('rows.0.lines.0.standard_price'));
        $data = ['line' => $first->items->first()->id, 'quantity' => 4, 'free' => 5, 'reserved' => 0, 'needed' => 20, 'checked' => true];
        $this->post("/shopping-list/{$first->id}/reserve", $data)->assertSessionHasNoErrors();
        $this->post("/shopping-list/{$second->id}/reserve", array_replace($data, ['line' => $second->items->first()->id]))->assertSessionHasErrors('stock');
        $this->assertEquals(5, $rice->refresh()->current_stock);
        $url = "/supply-orders/{$first->id}/revisions";
        $this->actingAs($admin)->post($url, ['version' => 1, 'message' => 'Jadi 2 kg', 'changes' => [['line' => $data['line'], 'action' => 'set', 'quantity' => 2]]])->assertSessionHasNoErrors();
        $revisionId = DB::table('order_revisions')->where('supply_order_id', $first->id)->sole()->id;
        $this->post("$url/$revisionId/approve")->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/shopping-list?all=1')->assertInertia(fn ($p) => $p->has('rows', 2)->where('rows.0.lines.0.reserved', 2)->where('rows.1.lines.0.free', 3)->where('rows.0.changes.0.delta', -18));
        $payload = ['version' => 1, 'status' => 'delivered', 'weight_confirmed' => true, 'realization_date' => today()->toDateString(), 'items' => [['id' => $second->items->first()->id, 'delivered_quantity' => 4]]];
        $this->post("/supply-orders/{$second->id}/fulfill", $payload)->assertSessionHas('error');
        $this->assertEquals(5, $rice->refresh()->current_stock);
        $payload['items'][0]['delivered_quantity'] = 3;
        $this->post("/supply-orders/{$second->id}/fulfill", $payload)->assertSessionHas('success');
        $this->assertEquals(2, $rice->refresh()->current_stock);
        $this->assertSame($admin->id, $second->refresh()->delivered_by);
        $this->assertSame(today()->toDateString(), $second->realizationDate()->toDateString());
        $this->post("/supply-orders/{$second->id}/cancel", ['reason' => 'Terlambat'])->assertSessionHas('error');
        $this->post("/supply-orders/{$first->id}/cancel", ['reason' => 'RS membatalkan'])->assertSessionHas('success');
        $this->assertEquals(0, $first->items()->sole()->reserved_quantity);
        $this->assertSame('cancelled', $first->refresh()->status);
        $this->assertEquals(2, $rice->refresh()->current_stock);
    }

    public function test_admin_shopping_list_handles_500_active_skus_across_multiple_orders(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $warehouse = User::factory()->gudang()->create();
        $rsAlpha = Customer::factory()->create(['name' => 'RS Alpha Sehat']);
        $rsBeta = Customer::factory()->create(['name' => 'RS Beta Medika']);
        $today = today()->toDateString();
        $yesterday = today()->subDay()->toDateString();
        $tomorrow = today()->addDay()->toDateString();
        $now = now()->toDateTimeString();

        $ingredientRows = [];
        for ($i = 1; $i <= 500; $i++) {
            $ingredientRows[] = [
                'name' => sprintf('SKU Uji %03d', $i),
                'category' => 'Bahan Pokok',
                'unit' => 'kg',
                'minimum_stock' => 5,
                'current_stock' => 25,
                'standard_price' => 10000,
                'selling_price' => 12000,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($ingredientRows, 100) as $chunk) {
            DB::table('ingredients')->insert($chunk);
        }
        $ingredientIds = DB::table('ingredients')->orderBy('id')->pluck('id')->all();
        $this->assertCount(500, $ingredientIds);

        $orderSeeds = [
            ['order_number' => 'SO-NFR04-0001', 'nota_number' => 'NT-NFR04-0001', 'customer_id' => $rsAlpha->id, 'delivery_date' => $today, 'status' => 'confirmed', 'external_po_number' => 'PO-ALPHA-01'],
            ['order_number' => 'SO-NFR04-0002', 'nota_number' => 'NT-NFR04-0002', 'customer_id' => $rsBeta->id, 'delivery_date' => $today, 'status' => 'preparing', 'external_po_number' => 'PO-BETA-01'],
            ['order_number' => 'SO-NFR04-0003', 'nota_number' => 'NT-NFR04-0003', 'customer_id' => $rsAlpha->id, 'delivery_date' => $yesterday, 'status' => 'confirmed', 'external_po_number' => 'PO-ALPHA-PREV'],
            ['order_number' => 'SO-NFR04-0004', 'nota_number' => 'NT-NFR04-0004', 'customer_id' => $rsBeta->id, 'delivery_date' => $tomorrow, 'status' => 'confirmed', 'external_po_number' => 'PO-BETA-NEXT'],
        ];
        $orderIds = [];
        foreach ($orderSeeds as $seed) {
            $orderIds[$seed['order_number']] = DB::table('supply_orders')->insertGetId($seed + [
                'source_type' => 'portal',
                'order_date' => $today,
                'total_sell_amount' => 0,
                'total_cost_amount' => 0,
                'created_by' => $admin->id,
                'confirmed_by' => $admin->id,
                'confirmed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $itemRows = [];
        foreach ([
            ['SO-NFR04-0001', 0, 300, 10, 4],
            ['SO-NFR04-0002', 200, 300, 8, 3],
            ['SO-NFR04-0003', 0, 50, 5, 0],
            ['SO-NFR04-0004', 400, 100, 6, 2],
        ] as [$number, $offset, $size, $quantity, $reserved]) {
            foreach (array_slice($ingredientIds, $offset, $size) as $idx => $ingredientId) {
                $itemRows[] = [
                    'supply_order_id' => $orderIds[$number],
                    'ingredient_id' => $ingredientId,
                    'raw_item_name' => sprintf('SKU Uji %03d', $offset + $idx + 1),
                    'unit' => 'kg',
                    'quantity' => $quantity,
                    'reserved_quantity' => $idx < 100 ? $reserved : 0,
                    'unit_sell_price' => 12000,
                    'unit_cost_price' => 10000,
                    'subtotal_sell' => 12000 * $quantity,
                    'subtotal_cost' => 10000 * $quantity,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($itemRows, 100) as $chunk) {
            DB::table('supply_order_items')->insert($chunk);
        }

        $firstOrderItemId = (int) DB::table('supply_order_items')
            ->where('supply_order_id', $orderIds['SO-NFR04-0001'])
            ->where('ingredient_id', $ingredientIds[0])
            ->value('id');
        DB::table('order_revisions')->insert([
            'supply_order_id' => $orderIds['SO-NFR04-0001'],
            'version' => 1,
            'status' => 'approved',
            'source' => 'wa',
            'message' => 'Revisi uji NFR-04',
            'changes' => json_encode([['name' => 'SKU Uji 001', 'delta' => 2, 'unit' => 'kg']], JSON_THROW_ON_ERROR),
            'requested_by' => $admin->id,
            'decided_by' => $admin->id,
            'decided_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $receiptId = DB::table('material_receipts')->insertGetId([
            'received_by' => $warehouse->id,
            'created_by' => $admin->id,
            'confirmed_by' => $warehouse->id,
            'confirmed_at' => $now,
            'supplier_name_snapshot' => 'Pasar Induk Uji',
            'receipt_number' => 'RC-NFR04-0001',
            'receipt_date' => $today,
            'purchase_date' => $today,
            'status' => 'confirmed',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $receiptDetailRows = [];
        $stockTxRows = [];
        foreach ($ingredientIds as $idx => $ingredientId) {
            $receiptDetailRows[] = [
                'material_receipt_id' => $receiptId,
                'ingredient_id' => $ingredientId,
                'ingredient_name_snapshot' => sprintf('SKU Uji %03d', $idx + 1),
                'quantity' => 12,
                'unit' => 'kg',
                'unit_price' => 10000,
                'condition' => 'baik',
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $stockTxRows[] = [
                'ingredient_id' => $ingredientId,
                'transaction_type' => 'in',
                'quantity' => 25,
                'transaction_date' => $today,
                'reference_type' => 'material_receipt',
                'reference_id' => $receiptId,
                'created_by' => $warehouse->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($receiptDetailRows, 100) as $chunk) {
            DB::table('material_receipt_details')->insert($chunk);
        }
        foreach (array_chunk($stockTxRows, 100) as $chunk) {
            DB::table('ingredient_stock_transactions')->insert($chunk);
        }

        $firstDetailId = (int) DB::table('material_receipt_details')
            ->where('material_receipt_id', $receiptId)
            ->where('ingredient_id', $ingredientIds[0])
            ->value('id');
        DB::table('receipt_allocations')->insert([
            'material_receipt_detail_id' => $firstDetailId,
            'supply_order_item_id' => $firstOrderItemId,
            'quantity' => 4,
            'created_by' => $admin->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($admin);

        for ($i = 0; $i < 3; $i++) {
            $this->get('/shopping-list')->assertOk();
        }

        $samplesMs = [];
        for ($i = 0; $i < 25; $i++) {
            $startedAt = hrtime(true);
            $lastResponse = $this->get('/shopping-list');
            $samplesMs[] = (hrtime(true) - $startedAt) / 1_000_000;
            $lastResponse->assertOk();
        }

        // Measure SQL query count outside the timed loop to avoid query-log overhead.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $lastResponse = $this->get("/shopping-list?from={$today}&to={$today}")->assertOk();
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $lastResponse->assertInertia(function ($page) use ($ingredientIds, $today): void {
            $page->component('ShoppingList/Index')
                ->where('admin', true)
                ->where('all', false)
                ->has('rows', 2)
                ->has('rows.0.lines', 300)
                ->has('rows.1.lines', 300)
                ->where('rows.0.rs', 'RS Alpha Sehat')
                ->where('rows.1.rs', 'RS Beta Medika')
                ->where('rows.0.changes.0.delta', 2)
                ->where('rows.0.lines.0.free', 21)
                ->where('rows.0.lines.0.reserved', 4)
                ->where('rows.0.lines.0.incoming', $today)
                ->where('rows.0.lines.200.free', 22)
                ->where('rows.1.lines.0.free', 22)
                ->has('sources', 500);

            $props = $page->toArray()['props'];
            $uniqueSkus = collect($props['rows'])
                ->flatMap(fn (array $row): array => $row['lines'])
                ->pluck('sku')
                ->unique()
                ->values()
                ->all();
            $this->assertCount(500, $uniqueSkus);
            $this->assertEqualsCanonicalizing($ingredientIds, $uniqueSkus);

            $firstSource = collect($props['sources'])->firstWhere('sku', $ingredientIds[0]);
            $this->assertNotNull($firstSource);
            $this->assertTrue($firstSource['earlier']);
            $this->assertEquals(8, $firstSource['remaining']);
            $this->assertCount(1, $firstSource['destinations']);

            $latestSource = collect($props['sources'])->firstWhere('sku', $ingredientIds[499]);
            $this->assertNotNull($latestSource);
            $this->assertFalse($latestSource['earlier']);
            $this->assertEquals(12, $latestSource['remaining']);
        });

        $this->assertLessThanOrEqual(20, $queryCount);

        sort($samplesMs);
        $p95Index = (int) ceil(count($samplesMs) * 0.95) - 1;
        $this->assertLessThanOrEqual(3000, $samplesMs[$p95Index]);
        $p50Index = (int) floor((count($samplesMs) - 1) * 0.5);
        fwrite(STDERR, sprintf(
            "\n[NFR-04] n=%d min=%.2fms p50=%.2fms p95=%.2fms max=%.2fms queries=%d payload_bytes=%d\n",
            count($samplesMs),
            $samplesMs[0],
            $samplesMs[$p50Index],
            $samplesMs[$p95Index],
            $samplesMs[count($samplesMs) - 1],
            $queryCount,
            strlen((string) $lastResponse->getContent()),
        ));
    }

    public function test_per_hospital_shopping_list_matches_combined_totals_for_two_hospitals_with_same_sku(): void
    {
        $today = today()->toDateString();
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsAlpha = Customer::factory()->create(['name' => 'RS Alpha Malang']);
        $rsBeta = Customer::factory()->create(['name' => 'RS Beta Pasuruan']);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 10, 'is_active' => true]);

        $orderA = SupplyOrder::create([
            'order_number' => 'SO-A-01',
            'external_po_number' => 'PO-ALPHA-1',
            'nota_category' => 'Pasien',
            'customer_id' => $rsAlpha->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $itemA = SupplyOrderItem::create([
            'supply_order_id' => $orderA->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 12,
            'unit_sell_price' => 42000,
            'subtotal_sell' => 504000,
        ]);
        $itemA->forceFill(['reserved_quantity' => 4])->save();

        $orderB = SupplyOrder::create([
            'order_number' => 'SO-B-01',
            'external_po_number' => 'PO-BETA-1',
            'nota_category' => 'Dokter',
            'customer_id' => $rsBeta->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'preparing',
        ]);
        $itemB = SupplyOrderItem::create([
            'supply_order_id' => $orderB->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 8,
            'unit_sell_price' => 45000,
            'subtotal_sell' => 360000,
        ]);
        $itemB->forceFill(['reserved_quantity' => 2])->save();

        $url = route('material-receipts.create', ['shopping' => $orderA->id.','.$orderB->id]);
        $this->actingAs($gudang)->get($url)->assertOk();
        $this->actingAs($admin)->get($url)->assertInertia(fn ($page) => $page
            ->has('shoppingItems', 1)
            ->where('shoppingItems.0.ingredient_id', (string) $ayam->id)
            ->where('shoppingItems.0.bought', 14)
            ->where('shoppingItems.0.unit_price', '')
            ->where('today', $today));

        $this->actingAs($gudang)
            ->get('/shopping-list')
            ->assertOk()
            ->assertInertia(function ($page) use ($rsAlpha, $rsBeta, $ayam): void {
                $page->component('ShoppingList/Index')
                    ->has('byHospital', 2)
                    ->where('byHospital.0.customer_id', $rsAlpha->id)
                    ->where('byHospital.0.customer_name', 'RS Alpha Malang')
                    ->where('byHospital.0.orders.0.nota_category', 'Pasien')
                    ->where('byHospital.0.items.0.need', 12)
                    ->where('byHospital.0.items.0.reserved', 4)
                    ->where('byHospital.0.items.0.remaining', 8)
                    ->where('byHospital.1.customer_id', $rsBeta->id)
                    ->where('byHospital.1.customer_name', 'RS Beta Pasuruan')
                    ->where('byHospital.1.orders.0.nota_category', 'Dokter')
                    ->where('byHospital.1.items.0.need', 8)
                    ->where('byHospital.1.items.0.reserved', 2)
                    ->where('byHospital.1.items.0.remaining', 6)
                    ->has('combinedTotals', 1)
                    ->where('combinedTotals.0.sku', $ayam->id)
                    ->where('combinedTotals.0.need', 20)
                    ->where('combinedTotals.0.reserved', 6)
                    ->where('combinedTotals.0.remaining', 14)
                    ->missing('byHospital.0.items.0.standard_price')
                    ->missing('byHospital.0.items.0.unit_price');
            });

        // Pastikan total per RS tetap sama dengan gabungan setelah perubahan cadangan
        $this->actingAs($admin)->post("/shopping-list/{$orderA->id}/reserve", [
            'line' => $itemA->id,
            'quantity' => 6,
            'free' => 4,
            'reserved' => 4,
            'needed' => 12,
            'checked' => true,
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)
            ->get('/shopping-list')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('byHospital.0.items.0.remaining', 6)
                ->where('byHospital.1.items.0.remaining', 6)
                ->where('combinedTotals.0.remaining', 12));
    }

    public function test_shopping_list_separates_dates_same_name_different_skus_decimals_split_orders_and_blocks_warehouse_prices_recursively(): void
    {
        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alpha', 'nota_code' => 'ALPH']);
        $rsB = Customer::factory()->create(['name' => 'RS Beta', 'nota_code' => 'BETA']);

        $ayamA = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 2.5, 'standard_price' => 30000, 'is_active' => true]);
        $ayamB = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 1.0, 'standard_price' => 32000, 'is_active' => true]);

        // 2 anak split dari PO induk yang sama (hari ini) di RS A
        $intake = OrderIntake::create([
            'customer_id' => $rsA->id, 'source_type' => 'manual', 'status' => 'approved',
            'external_po_number' => 'PO-SPLIT-1',
        ]);
        $o1 = SupplyOrder::create([
            'order_number' => 'SO-SP-1', 'nota_number' => '011226-ALPH', 'nota_category' => 'Pasien',
            'customer_id' => $rsA->id, 'intake_id' => $intake->id, 'external_po_number' => 'PO-SPLIT-1',
            'source_type' => 'manual', 'order_date' => $today, 'delivery_date' => $today, 'status' => 'confirmed',
        ]);
        $i1 = SupplyOrderItem::create([
            'supply_order_id' => $o1->id, 'ingredient_id' => $ayamA->id, 'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg', 'quantity' => 0.1, 'unit_sell_price' => 42000, 'subtotal_sell' => 4200,
        ]);
        $i1->forceFill(['reserved_quantity' => 0.05])->save();

        $o2 = SupplyOrder::create([
            'order_number' => 'SO-SP-2', 'nota_number' => '021226-ALPH', 'nota_category' => 'Dokter',
            'customer_id' => $rsA->id, 'intake_id' => $intake->id, 'external_po_number' => 'PO-SPLIT-1',
            'source_type' => 'manual', 'order_date' => $today, 'delivery_date' => $today, 'status' => 'confirmed',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $o2->id, 'ingredient_id' => $ayamA->id, 'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg', 'quantity' => 0.2, 'unit_sell_price' => 42000, 'subtotal_sell' => 8400,
        ]);

        // SKU berbeda namun nama & satuan sama pada RS A (hari ini) -> tidak boleh tergabung
        SupplyOrderItem::create([
            'supply_order_id' => $o2->id, 'ingredient_id' => $ayamB->id, 'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg', 'quantity' => 1.25, 'unit_sell_price' => 44000, 'subtotal_sell' => 55000,
        ]);

        // RS B hari ini & RS A besok dengan SKU ayamA
        $o3 = SupplyOrder::create([
            'order_number' => 'SO-B-TODAY', 'nota_number' => '011226-BETA',
            'customer_id' => $rsB->id, 'external_po_number' => 'PO-BETA-TODAY',
            'source_type' => 'manual', 'order_date' => $today, 'delivery_date' => $today, 'status' => 'confirmed',
        ]);
        $i3 = SupplyOrderItem::create([
            'supply_order_id' => $o3->id, 'ingredient_id' => $ayamA->id, 'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg', 'quantity' => 0.3, 'unit_sell_price' => 43000, 'subtotal_sell' => 12900,
        ]);
        $i3->forceFill(['reserved_quantity' => 0.1])->save();

        $o4 = SupplyOrder::create([
            'order_number' => 'SO-A-TMW', 'nota_number' => '031226-ALPH',
            'customer_id' => $rsA->id, 'external_po_number' => 'PO-ALPHA-TMW',
            'source_type' => 'manual', 'order_date' => $today, 'delivery_date' => $tomorrow, 'status' => 'confirmed',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $o4->id, 'ingredient_id' => $ayamA->id, 'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg', 'quantity' => 5.0, 'unit_sell_price' => 42000, 'subtotal_sell' => 210000,
        ]);

        // Seleksi subset pada filter hari ini tidak merusak pilihan di luar scope (besok)
        $o4->forceFill(['shopping_selected' => true])->save();
        $this->actingAs($admin)
            ->post('/shopping-list/selection', ['scope' => [$o1->id, $o2->id], 'selected' => [$o1->id]])
            ->assertSessionHasNoErrors();
        $this->assertFalse((bool) $o2->fresh()->shopping_selected);
        $this->assertTrue((bool) $o4->fresh()->shopping_selected);
        // Pulihkan agar semua ikut diuji gabungan
        $this->actingAs($admin)
            ->post('/shopping-list/selection', ['scope' => [$o2->id], 'selected' => [$o2->id]])
            ->assertSessionHasNoErrors();

        // Filter all=1 untuk Gudang + assertion rekursif tanpa field harga di seluruh props
        $res = $this->actingAs($gudang)->get('/shopping-list?all=1')->assertOk();
        $props = $res->viewData('page')['props'];

        $forbidden = ['standard_price', 'unit_price', 'unit_cost_price', 'unit_cost_snapshot', 'cost_price', 'subtotal_cost', 'total_cost_amount', 'average_unit_cost', 'margin_amount', 'gross_margin_pct'];
        $check = function (array $node, string $path) use (&$check, $forbidden): void {
            foreach ($node as $key => $val) {
                if (is_string($key) && in_array($key, $forbidden, true)) {
                    $this->fail("Field harga '{$key}' bocor ke Gudang pada {$path}.{$key}");
                }
                if (is_array($val)) {
                    $check($val, "{$path}.{$key}");
                }
            }
        };
        $check($props, 'props');

        $combined = collect($props['combinedTotals'])->keyBy('key');
        // Hari ini ayamA: RS A (0.1+0.2=0.3, res 0.05) + RS B (0.3, res 0.1) = 0.6 need, 0.15 res, 0.45 rem
        $keyTodayA = "{$today}:{$ayamA->id}:kg";
        $keyTodayB = "{$today}:{$ayamB->id}:kg";
        $keyTmwA = "{$tomorrow}:{$ayamA->id}:kg";
        $this->assertCount(3, $combined);
        $this->assertSame(0.6, $combined[$keyTodayA]['need']);
        $this->assertSame(0.15, $combined[$keyTodayA]['reserved']);
        $this->assertSame(0.45, $combined[$keyTodayA]['remaining']);
        $this->assertSame(1.25, $combined[$keyTodayB]['need']);
        $this->assertEquals(5.0, $combined[$keyTmwA]['need']);

        // Filter besok hanya memuat o4
        $this->actingAs($gudang)
            ->get("/shopping-list?from={$tomorrow}&to={$tomorrow}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('rows', 1)
                ->where('rows.0.id', $o4->id)
                ->has('combinedTotals', 1)
                ->where('combinedTotals.0.need', 5));

        // Filter rentang hari ini s.d. besok memuat seluruh 4 PO
        $this->actingAs($admin)
            ->get("/shopping-list?from={$today}&to={$tomorrow}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('rows', 4));

        // Pelepasan cadangan pada o1 langsung menurunkan reserved gabungan menjadi 0.1
        $this->actingAs($admin)->post("/shopping-list/{$o1->id}/reserve", [
            'line' => $i1->id, 'quantity' => 0, 'free' => 2.35, 'reserved' => 0.05, 'needed' => 0.1, 'checked' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('/shopping-list?all=1')->assertInertia(fn ($page) => $page
            ->where('combinedTotals', function ($list) use ($keyTodayA): bool {
                $row = collect($list)->firstWhere('key', $keyTodayA);

                return $row !== null && $row['reserved'] == 0.1 && $row['remaining'] == 0.5;
            }));
    }

    public function test_shopping_list_net_buy_origins_selection_toggle_two_categories_different_units_and_ordering(): void
    {
        $today = today()->toDateString();
        $tomorrow = today()->addDay()->toDateString();
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();

        // Sengaja buat RS B lebih dulu di DB untuk menguji urutan tanggal -> RS -> PO -> barang
        $rsBeta = Customer::factory()->create(['name' => 'RS Beta Malang']);
        $rsAlpha = Customer::factory()->create(['name' => 'RS Alpha Malang']);

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);
        $sawiIkat = Ingredient::factory()->create(['name' => 'Sawi Hijau', 'unit' => 'ikat', 'current_stock' => 10, 'is_active' => true]);
        $sawiKg = Ingredient::factory()->create(['name' => 'Sawi Hijau', 'unit' => 'kg', 'current_stock' => 10, 'is_active' => true]);

        // RS Beta pesan 5 kg Ayam Fillet (hari ini)
        $orderBeta = SupplyOrder::create([
            'order_number' => 'SO-R4-BETA',
            'external_po_number' => 'PO-BETA-01',
            'nota_category' => 'Pasien',
            'customer_id' => $rsBeta->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderBeta->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 5,
            'unit_sell_price' => 42000,
            'subtotal_sell' => 210000,
        ]);

        // RS Alpha pesan 10 kg Ayam Fillet (cadangan 3 kg -> sisa beli 7 kg) + Sawi Hijau kg (Peruntukan Pasien)
        $orderAlphaPasien = SupplyOrder::create([
            'order_number' => 'SO-R4-A1',
            'external_po_number' => 'PO-ALPHA-01',
            'nota_category' => 'Pasien',
            'customer_id' => $rsAlpha->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $itemAlphaAyam = SupplyOrderItem::create([
            'supply_order_id' => $orderAlphaPasien->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 42000,
            'subtotal_sell' => 420000,
        ]);
        $itemAlphaAyam->forceFill(['reserved_quantity' => 3])->save();
        SupplyOrderItem::create([
            'supply_order_id' => $orderAlphaPasien->id,
            'ingredient_id' => $sawiKg->id,
            'raw_item_name' => 'Sawi Hijau',
            'unit' => 'kg',
            'quantity' => 4,
            'unit_sell_price' => 18000,
            'subtotal_sell' => 72000,
        ]);

        // RS Alpha peruntukan kedua (Dokter) dengan Sawi Hijau satuan ikat (tidak boleh bergabung dengan kg)
        $orderAlphaDokter = SupplyOrder::create([
            'order_number' => 'SO-R4-A2',
            'external_po_number' => 'PO-ALPHA-02',
            'nota_category' => 'Dokter',
            'customer_id' => $rsAlpha->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'preparing',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderAlphaDokter->id,
            'ingredient_id' => $sawiIkat->id,
            'raw_item_name' => 'Sawi Hijau',
            'unit' => 'ikat',
            'quantity' => 6,
            'unit_sell_price' => 12000,
            'subtotal_sell' => 72000,
        ]);

        // Pesanan besok -> tidak masuk default hari ini
        $orderTomorrow = SupplyOrder::create([
            'order_number' => 'SO-R4-TMW',
            'external_po_number' => 'PO-ALPHA-TMW',
            'nota_category' => 'Karyawan',
            'customer_id' => $rsAlpha->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $tomorrow,
            'status' => 'confirmed',
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderTomorrow->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 8,
            'unit_sell_price' => 42000,
            'subtotal_sell' => 336000,
        ]);

        // Skenario 1: Kedua RS terpilih -> sisa beli 7 dan 5 kg = gabungan 12 kg; urutan tanggal -> RS -> PO -> barang; satuan berbeda terpisah
        $this->actingAs($gudang)->get('/shopping-list')
            ->assertOk()
            ->assertInertia(function ($page) use ($today, $ayam, $sawiKg, $sawiIkat): void {
                $page->component('ShoppingList/Index')
                    ->has('rows', 3)
                    ->where('rows.0.rs', 'RS Alpha Malang')
                    ->where('rows.0.po', 'PO-ALPHA-01')
                    ->where('rows.0.nota_category', 'Pasien')
                    ->where('rows.0.lines.0.name', 'Ayam Fillet')
                    ->where('rows.0.lines.0.remaining', 7)
                    ->where('rows.0.lines.1.name', 'Sawi Hijau')
                    ->where('rows.1.rs', 'RS Alpha Malang')
                    ->where('rows.1.po', 'PO-ALPHA-02')
                    ->where('rows.1.nota_category', 'Dokter')
                    ->where('rows.2.rs', 'RS Beta Malang')
                    ->where('rows.2.po', 'PO-BETA-01')
                    ->where('rows.2.lines.0.remaining', 5)
                    ->has('byHospital', 2)
                    ->where('byHospital.0.orders_count', 2)
                    ->has('combinedTotals', 3);

                $combined = collect($page->toArray()['props']['combinedTotals'])->keyBy('key');
                $ayamRow = $combined["{$today}:{$ayam->id}:kg"];
                $this->assertEquals(15, $ayamRow['need']);
                $this->assertEquals(3, $ayamRow['reserved']);
                $this->assertEquals(12, $ayamRow['remaining']);
                $this->assertCount(2, $ayamRow['origins']);
                $this->assertSame('RS Alpha Malang', $ayamRow['origins'][0]['rs']);
                $this->assertSame('PO-ALPHA-01', $ayamRow['origins'][0]['po']);
                $this->assertSame('Pasien', $ayamRow['origins'][0]['nota_category']);
                $this->assertEquals(7, $ayamRow['origins'][0]['remaining']);
                $this->assertSame('RS Beta Malang', $ayamRow['origins'][1]['rs']);
                $this->assertSame('PO-BETA-01', $ayamRow['origins'][1]['po']);
                $this->assertEquals(5, $ayamRow['origins'][1]['remaining']);

                // Satuan berbeda (kg vs ikat) tetap menjadi 2 baris terpisah
                $this->assertTrue($combined->has("{$today}:{$sawiKg->id}:kg"));
                $this->assertTrue($combined->has("{$today}:{$sawiIkat->id}:ikat"));
                $this->assertEquals(4, $combined["{$today}:{$sawiKg->id}:kg"]['remaining']);
                $this->assertEquals(6, $combined["{$today}:{$sawiIkat->id}:ikat"]['remaining']);
            });

        // Skenario 2: Keluarkan PO kedua (RS Beta) -> sisa beli gabungan Ayam Fillet langsung berubah 12 -> 7 kg
        $this->actingAs($admin)->post('/shopping-list/selection', [
            'scope' => [$orderAlphaPasien->id, $orderAlphaDokter->id, $orderBeta->id],
            'selected' => [$orderAlphaPasien->id, $orderAlphaDokter->id],
        ])->assertSessionHasNoErrors();

        $this->actingAs($gudang)->get('/shopping-list')
            ->assertOk()
            ->assertInertia(function ($page) use ($today, $ayam): void {
                $combined = collect($page->toArray()['props']['combinedTotals'])->keyBy('key');
                $ayamRow = $combined["{$today}:{$ayam->id}:kg"];
                $this->assertEquals(10, $ayamRow['need']);
                $this->assertEquals(3, $ayamRow['reserved']);
                $this->assertEquals(7, $ayamRow['remaining']);
                $this->assertCount(1, $ayamRow['origins']);
                $this->assertSame('PO-ALPHA-01', $ayamRow['origins'][0]['po']);
            });

        // Stok bebas tidak berkurang hanya karena buka halaman atau ganti pilihan PO
        $this->assertEquals(20.0, (float) $ayam->refresh()->current_stock);
    }

    public function test_complete_packing_persists_uploaded_receipt_evidence_and_creates_stock_transactions(): void
    {
        Storage::fake('local');

        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Bukti OCR', 'nota_code' => 'BOCR', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Kampung', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'SO-EV-01',
            'nota_number' => '010127-BOCR',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $line = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Kampung',
            'unit' => 'kg',
            'quantity' => 5,
            'unit_sell_price' => 55000,
            'subtotal_sell' => 275000,
        ]);

        $evidenceFile = UploadedFile::fake()->image('nota-pasar.jpg');

        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'finalize',
                'version' => 1,
                'submission_id' => 'ev-pack-001',
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [[
                    'id' => $line->id,
                    'bought_quantity' => 6,
                    'delivered_quantity' => 5,
                    'unit_buy_price' => 40000,
                    'remainder_action' => 'stock',
                ]],
                'receipts' => [[
                    'label' => 'Nota 1',
                    'shop' => 'Pasar Induk',
                    'purchase_date' => $today,
                    'evidence' => $evidenceFile,
                    'items' => [[
                        'ingredient_id' => $ayam->id,
                        'unit' => 'kg',
                        'quantity' => 6,
                        'unit_price' => 40000,
                    ]],
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $receipt = DB::table('material_receipts')->first();
        $this->assertNotNull($receipt);
        $this->assertSame('confirmed', $receipt->status);

        $evidence = DB::table('operational_evidence')
            ->where('kind', 'receipt')
            ->where('record_id', $receipt->id)
            ->first();
        $this->assertNotNull($evidence);
        Storage::disk('local')->assertExists($evidence->path);

        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $ayam->id,
            'transaction_type' => 'in',
            'reference_type' => 'material_receipt',
            'reference_id' => $receipt->id,
        ]);
        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $ayam->id,
            'transaction_type' => 'out',
            'reference_type' => 'supply_order',
            'reference_id' => $order->id,
        ]);
        $this->assertEquals(1.0, (float) $ayam->refresh()->current_stock);
    }

    public function test_complete_packing_rejects_mismatched_multi_receipt_quantity_vs_bought_quantity(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Rekonsiliasi', 'nota_code' => 'REKO', 'is_active' => true]);
        $daging = Ingredient::factory()->create(['name' => 'Daging Sapi', 'unit' => 'kg', 'current_stock' => 2, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'SO-REC-01',
            'nota_number' => '010127-REKO',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $line = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $daging->id,
            'raw_item_name' => 'Daging Sapi',
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 120000,
            'subtotal_sell' => 1200000,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'finalize',
                'version' => 1,
                'submission_id' => 'rec-mismatch-001',
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [[
                    'id' => $line->id,
                    'bought_quantity' => 10,
                    'delivered_quantity' => 10,
                    'unit_buy_price' => 95000,
                    'remainder_action' => 'stock',
                ]],
                'receipts' => [[
                    'label' => 'Nota 1',
                    'purchase_date' => $today,
                    'items' => [[
                        'ingredient_id' => $daging->id,
                        'unit' => 'kg',
                        'quantity' => 6,
                        'unit_price' => 95000,
                    ]],
                ]],
            ])
            ->assertSessionHasErrors('receipts');

        $this->assertDatabaseCount('material_receipts', 0);
        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertEquals(2.0, (float) $daging->refresh()->current_stock);
    }

    public function test_complete_packing_rejects_receipt_unit_mismatch_against_ingredient_master_unit(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Satuan Nota', 'nota_code' => 'SATN', 'is_active' => true]);
        $daging = Ingredient::factory()->create(['name' => 'Daging Has Dalam', 'unit' => 'kg', 'current_stock' => 1, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'SO-UNIT-01',
            'nota_number' => '010127-SATN',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $line = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $daging->id,
            'raw_item_name' => 'Daging Has Dalam',
            'unit' => 'kg',
            'quantity' => 1,
            'unit_sell_price' => 120000,
            'subtotal_sell' => 120000,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'finalize',
                'version' => 1,
                'submission_id' => 'unit-mismatch-001',
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [[
                    'id' => $line->id,
                    'bought_quantity' => 1,
                    'delivered_quantity' => 1,
                    'unit_buy_price' => 95000,
                    'remainder_action' => 'stock',
                ]],
                'receipts' => [[
                    'label' => 'Nota Gram',
                    'purchase_date' => $today,
                    'items' => [[
                        'ingredient_id' => $daging->id,
                        'unit' => 'gram',
                        'quantity' => 1000,
                        'unit_price' => 95,
                    ]],
                ]],
            ])
            ->assertSessionHasErrors('receipts');

        $this->assertDatabaseCount('material_receipts', 0);
        $this->assertEquals(1.0, (float) $daging->refresh()->current_stock);
    }

    public function test_complete_packing_persists_two_distinct_receipt_evidences_and_manual_evidence(): void
    {
        Storage::fake('local');

        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Multi Bukti', 'nota_code' => 'MBEV', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Potong', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        // (a) Dua berkas bukti terpisah pada multi-nota
        $orderMulti = SupplyOrder::create([
            'order_number' => 'SO-EV-MULTI',
            'nota_number' => '020127-MBEV',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $lineMulti = SupplyOrderItem::create([
            'supply_order_id' => $orderMulti->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Potong',
            'unit' => 'kg',
            'quantity' => 6,
            'unit_sell_price' => 50000,
            'subtotal_sell' => 300000,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $orderMulti), [
                'mode' => 'finalize',
                'version' => 1,
                'submission_id' => 'multi-ev-001',
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [[
                    'id' => $lineMulti->id,
                    'bought_quantity' => 6,
                    'delivered_quantity' => 6,
                    'unit_buy_price' => 36000,
                    'remainder_action' => 'stock',
                ]],
                'receipts' => [
                    [
                        'label' => 'Nota 1',
                        'purchase_date' => $today,
                        'evidence' => UploadedFile::fake()->image('nota-1.jpg'),
                        'items' => [[
                            'ingredient_id' => $ayam->id,
                            'unit' => 'kg',
                            'quantity' => 2,
                            'unit_price' => 35000,
                        ]],
                    ],
                    [
                        'label' => 'Nota 2',
                        'purchase_date' => $today,
                        'evidence' => UploadedFile::fake()->image('nota-2.jpg'),
                        'items' => [[
                            'ingredient_id' => $ayam->id,
                            'unit' => 'kg',
                            'quantity' => 4,
                            'unit_price' => 36500,
                        ]],
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $multiEvidences = DB::table('operational_evidence')->where('kind', 'receipt')->get();
        $this->assertCount(2, $multiEvidences);
        foreach ($multiEvidences as $ev) {
            Storage::disk('local')->assertExists($ev->path);
        }

        // (b) Bukti manual tanpa OCR receipts
        $orderManual = SupplyOrder::create([
            'order_number' => 'SO-EV-MANUAL',
            'nota_number' => '030127-MBEV',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $lineManual = SupplyOrderItem::create([
            'supply_order_id' => $orderManual->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Potong',
            'unit' => 'kg',
            'quantity' => 3,
            'unit_sell_price' => 50000,
            'subtotal_sell' => 150000,
        ]);

        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $orderManual), [
                'mode' => 'finalize',
                'version' => 1,
                'submission_id' => 'manual-ev-001',
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'evidence' => UploadedFile::fake()->image('nota-manual.jpg'),
                'items' => [[
                    'id' => $lineManual->id,
                    'bought_quantity' => 3,
                    'delivered_quantity' => 3,
                    'unit_buy_price' => 37000,
                    'remainder_action' => 'stock',
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $allEvidences = DB::table('operational_evidence')->where('kind', 'receipt')->get();
        $this->assertCount(3, $allEvidences);
        foreach ($allEvidences as $ev) {
            Storage::disk('local')->assertExists($ev->path);
        }
    }

    public function test_complete_packing_deletes_uploaded_evidence_file_when_transaction_rolls_back(): void
    {
        Storage::fake('local');

        $superAdmin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Rollback Bukti', 'nota_code' => 'RBEV', 'is_active' => true]);
        $daging = Ingredient::factory()->create(['name' => 'Daging Rollback', 'unit' => 'kg', 'current_stock' => 0, 'is_active' => true]);
        $today = today()->toDateString();

        $order = SupplyOrder::create([
            'order_number' => 'SO-EV-RB',
            'nota_number' => '040127-RBEV',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
        ]);
        $line = SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $daging->id,
            'raw_item_name' => 'Daging Rollback',
            'unit' => 'kg',
            'quantity' => 2,
            'unit_sell_price' => 100000,
            'subtotal_sell' => 200000,
        ]);

        $this->mock(SupplyOrderFulfillmentService::class)
            ->shouldReceive('execute')
            ->once()
            ->andReturn('Simulasi gagal setelah nota dibuat');

        $this->actingAs($superAdmin)
            ->post(route('shopping-list.complete-packing', $order), [
                'mode' => 'finalize',
                'version' => 1,
                'submission_id' => 'rb-ev-001',
                'purchase_date' => $today,
                'realization_date' => $today,
                'weight_confirmed' => true,
                'items' => [[
                    'id' => $line->id,
                    'bought_quantity' => 2,
                    'delivered_quantity' => 2,
                    'unit_buy_price' => 80000,
                    'remainder_action' => 'stock',
                ]],
                'receipts' => [[
                    'label' => 'Nota Rollback',
                    'purchase_date' => $today,
                    'evidence' => UploadedFile::fake()->image('nota-rb.jpg'),
                    'items' => [[
                        'ingredient_id' => $daging->id,
                        'unit' => 'kg',
                        'quantity' => 2,
                        'unit_price' => 80000,
                    ]],
                ]],
            ])
            ->assertSessionHasErrors('packing');

        $this->assertDatabaseCount('material_receipts', 0);
        $this->assertDatabaseCount('operational_evidence', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('evidence'));
    }
}
