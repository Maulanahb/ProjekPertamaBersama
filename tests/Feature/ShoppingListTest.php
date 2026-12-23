<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShoppingListTest extends TestCase
{
    use RefreshDatabase;

    public function test_reservations_are_shared_rechecked_and_released_after_revision(): void
    {
        $user = User::factory()->customer(Customer::factory()->create()->id)->create();
        $admin = User::factory()->admin()->create();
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
        $admin = User::factory()->admin()->create();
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
}
