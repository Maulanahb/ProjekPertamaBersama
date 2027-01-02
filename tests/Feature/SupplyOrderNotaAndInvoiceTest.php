<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupplyOrderNotaAndInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_fulfillment_requires_confirmation_and_each_order_item_exactly_once(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $ingredient = Ingredient::factory()->sufficientStock()->create();
        $order = SupplyOrder::query()->create([
            'customer_id' => Customer::factory()->create()->id, 'order_number' => 'SO-CHECK',
            'order_date' => today(), 'delivery_date' => today(), 'status' => 'pending',
        ]);
        $line = ['ingredient_id' => $ingredient->id, 'raw_item_name' => $ingredient->name, 'unit' => 'kg', 'quantity' => 2];
        $first = ['id' => $order->items()->create($line)->id, 'delivered_quantity' => 2];
        $second = ['id' => $order->items()->create(array_replace($line, ['quantity' => 3]))->id, 'delivered_quantity' => 3];
        $fulfill = route('supply-orders.fulfill', $order);
        $confirm = route('supply-orders.confirm', $order);

        foreach (['pending', 'cancelled'] as $status) {
            $order->update(['status' => $status]);
            $this->post($fulfill, ['version' => 1, 'status' => 'delivered', 'weight_confirmed' => true, 'items' => [$first, $second]])->assertSessionHas('error');
            $this->assertSame($status, $order->refresh()->status);
        }
        $this->post($confirm)->assertSessionHas('warning');
        $this->assertNull($order->refresh()->nota_number);
        $order->update(['status' => 'pending']);
        $this->post($confirm)->assertSessionHas('success');
        $this->post($confirm)->assertSessionHas('warning');
        $this->post($fulfill, ['version' => 1, 'status' => 'delivered', 'weight_confirmed' => true, 'items' => [$first, $first]])->assertSessionHasErrors('items.0.id');
        foreach ([[$first], [$first, ['id' => 9999, 'delivered_quantity' => 1]]] as $items) {
            $this->post($fulfill, ['version' => 1, 'status' => 'delivered', 'weight_confirmed' => true, 'items' => $items])->assertSessionHas('error');
        }

        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertSame(0, $order->items()->whereNotNull('delivered_quantity')->count());
        $this->assertEquals(50, $ingredient->refresh()->current_stock);
        $this->post($fulfill, ['version' => 1, 'status' => 'delivered', 'weight_confirmed' => true, 'items' => [$second, $first]])->assertSessionHas('success');
        $this->assertEquals(45, $ingredient->refresh()->current_stock);
    }

    public function test_invoice_rejects_invalid_months_and_preserves_first_payment_time(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $customer = Customer::factory()->create();
        foreach (['2026-00', '2026-13'] as $invalidPeriod) {
            $this->post(route('monthly-invoices.generate'), [
                'customer_id' => $customer->id, 'billing_period' => $invalidPeriod,
            ])->assertSessionHasErrors('billing_period');
        }

        $this->travelTo(now()->setDate(2026, 3, 31));
        SupplyOrder::query()->create([
            'customer_id' => $customer->id, 'order_number' => 'SO-FEB', 'status' => 'delivered',
            'order_date' => '2026-02-01', 'delivery_date' => '2026-02-28', 'total_sell_amount' => 150000,
        ]);
        $this->post(route('monthly-invoices.generate'), [
            'customer_id' => $customer->id, 'billing_period' => '2026-02',
        ])->assertSessionHas('success');
        $invoice = MonthlyInvoice::query()->sole();
        $pay = route('monthly-invoices.mark-paid', $invoice);
        $paymentPayload = ['paid_date' => '2026-03-31', 'paid_amount' => 150000];
        $this->post($pay, $paymentPayload)->assertSessionHasErrors('invoice');
        $this->assertSame(MonthlyInvoice::STATUS_DRAFT, $invoice->refresh()->status);
        $this->post(route('monthly-invoices.issue', $invoice))->assertSessionHas('success');
        $this->assertSame(MonthlyInvoice::STATUS_ISSUED, $invoice->refresh()->status);
        $this->post($pay, $paymentPayload)->assertSessionHasErrors('invoice');
        $this->assertSame(MonthlyInvoice::STATUS_ISSUED, $invoice->refresh()->status);
        $this->post(route('monthly-invoices.mark-sent', $invoice))->assertSessionHas('success');
        $this->assertSame(MonthlyInvoice::STATUS_SENT, $invoice->refresh()->status);
        $this->post($pay, $paymentPayload)->assertSessionHas('success');
        $firstPayment = $invoice->refresh()->paid_at;
        $this->travel(1)->day();
        $this->post($pay, $paymentPayload)->assertSessionHas('info');
        $this->assertTrue($firstPayment->equalTo($invoice->refresh()->paid_at));
    }

    public function test_po_confirms_to_nota_pdf_gudang_fulfills_without_seeing_cost_and_monthly_invoice_prevents_duplicates(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 16)->startOfDay());

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $rs = Customer::query()->create([
            'name' => 'RSUD Bangil Pasuruan',
            'email' => 'logistik@rspasuruan.test',
            'city' => 'Pasuruan',
            'payment_term_days' => 45,
            'is_active' => true,
        ]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 100,
            'standard_price' => 35000,
            'average_unit_cost' => 35000,
            'inventory_value' => 3500000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-TEST-0001',
            'customer_id' => $rs->id,
            'external_po_number' => 'PO/RSB/555',
            'source_type' => 'pdf',
            'order_date' => '2026-12-15',
            'delivery_date' => '2026-12-16',
            'status' => 'pending',
            'created_by' => $admin->id,
        ]);

        $item = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'ayam dada/paha',
            'unit' => 'kg',
            'quantity' => 10.0,
            'unit_sell_price' => 42500,
            'unit_cost_price' => 35000,
            'subtotal_sell' => 425000,
            'subtotal_cost' => 350000,
        ]);
        $order->recalculateTotals();

        // 1. Admin konfirmasi order -> nota_number otomatis terbit & PDF Nota 200
        $this->actingAs($admin)
            ->post(route('supply-orders.confirm', $order))
            ->assertRedirect();

        $order->refresh();
        $this->assertSame('confirmed', $order->status);
        $this->assertNotNull($order->nota_number);

        $notaRes = $this->actingAs($admin)->get(route('supply-orders.nota-pdf', $order));
        $notaRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $notaRes->headers->get('content-type'));

        // 2. Gudang melihat halaman detail order: TIDAK boleh ada unit_sell_price / unit_cost_price / total_cost_amount / margin
        $this->actingAs($gudang)
            ->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SupplyOrders/Show')
                ->where('canViewFinancials', false)
                ->where('order.version', 1)
                ->missing('order.total_cost_amount')
                ->missing('order.items.0.unit_sell_price')
                ->missing('order.items.0.subtotal_cost')
                ->missing('order.items.0.unit_cost_price')
            );

        $this->actingAs($admin)->post(route('revisions.store', $order), ['message' => 'RS menyetujui tambahan 0,2 kg', 'version' => 1, 'changes' => [['line' => $item->id, 'action' => 'add', 'quantity' => 0.2]]])->assertSessionHasNoErrors();
        $this->post("/supply-orders/{$order->id}/revisions/1/approve")->assertSessionHasNoErrors();

        // 3. Gudang input timbang aktual (10.2 kg) & tandai terkirim -> subtotal ikut qty aktual
        $this->actingAs($gudang)
            ->post(route('supply-orders.fulfill', $order), [
                'version' => 2,
                'status' => 'delivered',
                'weight_confirmed' => true,
                'items' => [
                    ['id' => $item->id, 'delivered_quantity' => 10.2],
                ],
            ])
            ->assertRedirect();

        $order->refresh();
        $item->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertEquals(10.2, (float) $item->delivered_quantity);
        $this->assertEquals(round(10.2 * 42500, 2), (float) $order->total_sell_amount);
        $this->assertEquals(round(10.2 * 35000, 2), (float) $order->total_cost_amount);

        // 4. Generate Invoice Bulanan periode 2026-12 -> tarik Nota dan kunci monthly_invoice_id
        $this->actingAs($admin)
            ->post(route('monthly-invoices.generate'), [
                'customer_id' => $rs->id,
                'billing_period' => '2026-12',
            ])
            ->assertRedirect();

        $invoice = MonthlyInvoice::query()->first();
        $this->assertNotNull($invoice);
        $this->assertSame(1, $invoice->nota_count);
        $this->assertEquals(round(10.2 * 42500, 2), (float) $invoice->total_amount);
        $this->assertSame($invoice->id, $order->fresh()->monthly_invoice_id);
        $this->post(route('supply-orders.confirm', $order))->assertSessionHas('warning');
        $this->assertSame('delivered', $order->refresh()->status);

        // 5. Generate kedua pada periode sama -> TIDAK boleh membuat invoice duplikat untuk Nota yang sama!
        $this->actingAs($admin)
            ->post(route('monthly-invoices.generate'), [
                'customer_id' => $rs->id,
                'billing_period' => '2026-12',
            ])
            ->assertSessionHas('warning');

        $this->assertSame(1, MonthlyInvoice::query()->count());

        // 6. Cetak PDF Invoice Bulanan -> 200 application/pdf
        $invPdf = $this->actingAs($admin)->get(route('monthly-invoices.pdf', $invoice));
        $invPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $invPdf->headers->get('content-type'));
    }

    public function test_gudang_supply_orders_and_receipts_hide_billing_and_admin_price_notes(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Isolasi Gudang', 'is_active' => true]);
        $ing = Ingredient::factory()->create(['name' => 'Sawi Hijau', 'unit' => 'kg']);

        $invoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-9999',
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-20',
            'due_date' => '2027-01-19',
            'payment_term_days' => 30,
            'status' => 'issued',
            'nota_count' => 1,
            'total_amount' => 250000,
            'created_by' => $admin->id,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-ISO-01',
            'nota_number' => 'NT-ISO-01',
            'customer_id' => $rs->id,
            'monthly_invoice_id' => $invoice->id,
            'source_type' => 'portal',
            'order_date' => '2026-12-18',
            'delivery_date' => '2026-12-19',
            'status' => 'delivered',
            'created_by' => $admin->id,
        ]);

        $order->items()->create([
            'ingredient_id' => $ing->id,
            'raw_item_name' => $ing->name,
            'unit' => 'kg',
            'quantity' => 5,
            'delivered_quantity' => 5,
            'unit_sell_price' => 20000,
            'unit_cost_price' => 24000,
            'po_unit_price' => 18000,
            'has_price_discrepancy' => true,
        ]);

        $this->actingAs($gudang)
            ->get(route('supply-orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SupplyOrders/Index')
                ->where('canViewFinancials', false)
                ->missing('stats.unbilled_nota')
                ->missing('orders.0.monthly_invoice_id')
                ->missing('orders.0.invoice_number')
            );

        $this->actingAs($gudang)
            ->get(route('supply-orders.index', ['search' => 'SO-ISO-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('orders', 1)
                ->where('orders.0.order_number', 'SO-ISO-01')
            );

        $gudangTabNota = $this->actingAs($gudang)
            ->get(route('supply-orders.index', ['tab' => 'nota']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SupplyOrders/Index')
                ->where('canViewFinancials', false)
                ->where('filters.tab', 'nota')
                ->missing('stats.unbilled_nota')
                ->missing('orders.0.monthly_invoice_id')
                ->missing('orders.0.invoice_number')
                ->missing('orders.0.total_sell_amount')
                ->missing('orders.0.total_cost_amount')
                ->missing('orders.0.margin_amount')
            );
        $this->assertStringNotContainsString('margin_amount', json_encode($gudangTabNota->viewData('page')['props'], JSON_THROW_ON_ERROR));

        $this->actingAs($gudang)
            ->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SupplyOrders/Show')
                ->where('canViewFinancials', false)
                ->missing('order.items.0.unit_sell_price')
                ->missing('order.monthly_invoice_id')
                ->missing('order.invoice_number')
                ->missing('order.total_sell_amount')
                ->missing('order.total_cost_amount')
                ->missing('order.margin_amount')
                ->missing('order.items.0.po_unit_price')
                ->missing('order.items.0.has_price_discrepancy')
                ->missing('order.items.0.subtotal_sell')
                ->missing('order.items.0.unit_cost_price')
                ->missing('order.items.0.subtotal_cost')
            );

        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-ISO-01',
            'receipt_date' => '2026-12-18',
            'status' => MaterialReceiptStatus::Confirmed->value,
            'notes' => 'Rahasia margin sawi melebihi harga jual',
            'confirmation_notes' => 'Barang diterima segar',
            'created_by' => $admin->id,
            'received_by' => $gudang->id,
            'confirmed_by' => $gudang->id,
        ]);

        MaterialReceiptDetail::query()->create([
            'material_receipt_id' => $receipt->id,
            'ingredient_id' => $ing->id,
            'ingredient_name_snapshot' => $ing->name,
            'quantity' => 10,
            'unit' => 'kg',
            'unit_price' => 24500,
            'condition' => MaterialCondition::Baik,
            'notes' => 'Harga pasar naik 20% di atas harga jual RS',
        ]);

        $this->actingAs($gudang)
            ->get(route('material-receipts.show', $receipt))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MaterialReceipts/Show')
                ->where('canViewPrices', false)
                ->where('receipt.notes', null)
                ->where('receipt.confirmation_notes', 'Barang diterima segar')
                ->where('receipt.details.0.notes', null)
                ->missing('receipt.details.0.unit_price')
            );

        $this->actingAs($gudang)
            ->get(route('material-receipts.index', ['search' => 'melebihi harga jual']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('receipts.data', 0));

        $this->actingAs($admin)
            ->get(route('material-receipts.show', $receipt))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MaterialReceipts/Show')
                ->where('receipt.notes', 'Rahasia margin sawi melebihi harga jual')
                ->where('receipt.details.0.notes', 'Harga pasar naik 20% di atas harga jual RS')
            );
    }

    public function test_fulfillment_requires_weight_confirmation_and_preserves_ordered_totals_for_preparing_drafts(): void
    {
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $ayam = Ingredient::query()->create([
            'name' => 'Ayam Timbang',
            'unit' => 'kg',
            'minimum_stock' => 1,
            'current_stock' => 20,
            'standard_price' => 30000,
            'average_unit_cost' => 30000,
            'inventory_value' => 600000,
            'selling_price' => 40000,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-WT-01',
            'nota_number' => 'NT-WT-01',
            'customer_id' => $rs->id,
            'order_date' => '2026-12-15',
            'delivery_date' => '2026-12-16',
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $item = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => $ayam->name,
            'unit' => 'kg',
            'quantity' => 1,
            'unit_sell_price' => 40000,
            'unit_cost_price' => 30000,
            'unit_cost_snapshot' => 30000,
            'subtotal_sell' => 40000,
            'subtotal_cost' => 30000,
            'is_cost_complete' => true,
        ]);
        $order->recalculateTotals();
        $fulfillUrl = route('supply-orders.fulfill', $order);

        foreach ([null, false, 0] as $invalidConfirmation) {
            $payload = [
                'version' => 1,
                'status' => 'delivered',
                'items' => [['id' => $item->id, 'delivered_quantity' => 1.8]],
            ];
            if ($invalidConfirmation !== null) {
                $payload['weight_confirmed'] = $invalidConfirmation;
            }
            $this->actingAs($gudang)->post($fulfillUrl, $payload)->assertSessionHasErrors('weight_confirmed');
        }
        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertNull($item->refresh()->delivered_quantity);
        $this->assertEquals(20.0, (float) $ayam->refresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order',
            'reference_id' => $order->id,
        ]);

        foreach ([[1.5, null], [0, false]] as [$draftQty, $confirmation]) {
            $payload = [
                'version' => 1,
                'status' => 'preparing',
                'items' => [['id' => $item->id, 'delivered_quantity' => $draftQty]],
            ];
            if ($confirmation !== null) {
                $payload['weight_confirmed'] = $confirmation;
            }
            $this->actingAs($gudang)->post($fulfillUrl, $payload)->assertSessionHas('success');

            $order->refresh();
            $item->refresh();
            $this->assertSame('preparing', $order->status);
            $this->assertNull($order->delivered_at);
            $this->assertNull($order->delivered_by);
            $this->assertEquals($draftQty, (float) $item->delivered_quantity);
            $this->assertEquals(40000.0, (float) $item->subtotal_sell);
            $this->assertEquals(30000.0, (float) $item->subtotal_cost);
            $this->assertEquals(30000.0, (float) $item->unit_cost_price);
            $this->assertEquals(30000.0, (float) $item->unit_cost_snapshot);
            $this->assertTrue($item->is_cost_complete);
            $this->assertEquals(40000.0, (float) $order->total_sell_amount);
            $this->assertEquals(30000.0, (float) $order->total_cost_amount);
            $this->assertEquals(20.0, (float) $ayam->refresh()->current_stock);
        }

        $this->actingAs($gudang)->post($fulfillUrl, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $item->id, 'delivered_quantity' => 1.8]],
        ])->assertSessionHas('success');

        $order->refresh();
        $item->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertEquals(1.8, (float) $item->delivered_quantity);
        $this->assertEquals(72000.0, (float) $item->subtotal_sell);
        $this->assertEquals(54000.0, (float) $item->subtotal_cost);
        $this->assertEquals(72000.0, (float) $order->total_sell_amount);
        $this->assertEquals(54000.0, (float) $order->total_cost_amount);
        $this->assertEquals(18.2, (float) $ayam->refresh()->current_stock);

        $this->actingAs($superAdmin)->post($fulfillUrl, [
            'version' => 1,
            'status' => 'delivered',
            'reason' => 'Timbang ulang',
            'items' => [['id' => $item->id, 'delivered_quantity' => 1.5]],
        ])->assertSessionHasErrors('weight_confirmed');
        $this->actingAs($superAdmin)->post($fulfillUrl, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => false,
            'reason' => 'Timbang ulang',
            'items' => [['id' => $item->id, 'delivered_quantity' => 1.5]],
        ])->assertSessionHasErrors('weight_confirmed');
        $this->assertEquals(1.8, (float) $item->refresh()->delivered_quantity);
        $this->assertDatabaseCount('delivery_corrections', 0);

        $this->actingAs($admin)->post($fulfillUrl, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => '0',
            'items' => [['id' => $item->id, 'delivered_quantity' => 1.5]],
        ])->assertForbidden();
        $this->actingAs($superAdmin)->post($fulfillUrl, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => '0',
            'items' => [['id' => $item->id, 'delivered_quantity' => 1.5]],
        ])->assertSessionHas('success');
        $this->assertEquals(1.5, (float) $item->refresh()->delivered_quantity);
        $this->assertEquals(40000, $item->orderedSubtotal());
        $this->assertEquals(60000, $order->refresh()->total_sell_amount);
        $this->assertEquals(18.5, (float) $ayam->refresh()->current_stock);
        $this->assertDatabaseHas('delivery_corrections', ['supply_order_id' => $order->id, 'reason' => '0']);

        $ayam->stockTransactions()->where('reference_type', 'supply_order')->where('reference_id', $order->id)->delete();
        $this->actingAs($superAdmin)->post($fulfillUrl, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Periksa nota lama',
            'items' => [['id' => $item->id, 'delivered_quantity' => 1.2]],
        ])->assertSessionHas('error');
        $this->assertEquals(18.5, (float) $ayam->refresh()->current_stock);
        $this->assertEquals(60000, $order->refresh()->total_sell_amount);
    }

    public function test_fulfillment_blocks_unmapped_items_on_finalization_but_allows_preparing_draft(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $mapped = Ingredient::query()->create([
            'name' => 'Wortel Segar',
            'unit' => 'kg',
            'minimum_stock' => 1,
            'current_stock' => 10,
            'standard_price' => 12000,
            'average_unit_cost' => 12000,
            'inventory_value' => 120000,
            'selling_price' => 18000,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-UNMAP-01',
            'nota_number' => 'NT-UNMAP-01',
            'customer_id' => $rs->id,
            'order_date' => '2026-12-15',
            'delivery_date' => '2026-12-16',
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $mappedItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $mapped->id,
            'raw_item_name' => $mapped->name,
            'unit' => 'kg',
            'quantity' => 2,
            'unit_sell_price' => 18000,
            'unit_cost_price' => 12000,
            'unit_cost_snapshot' => 12000,
            'subtotal_sell' => 36000,
            'subtotal_cost' => 24000,
            'is_cost_complete' => true,
        ]);
        $unmappedItem = SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => null,
            'raw_item_name' => 'Bumbu Belum Map',
            'unit' => 'pcs',
            'quantity' => 3,
            'unit_sell_price' => 5000,
            'unit_cost_price' => 0,
            'subtotal_sell' => 15000,
            'subtotal_cost' => 0,
            'is_cost_complete' => false,
        ]);
        $order->recalculateTotals();
        $fulfillUrl = route('supply-orders.fulfill', $order);

        $this->actingAs($gudang)->post($fulfillUrl, [
            'version' => 1,
            'status' => 'preparing',
            'items' => [
                ['id' => $mappedItem->id, 'delivered_quantity' => 2],
                ['id' => $unmappedItem->id, 'delivered_quantity' => 0],
            ],
        ])->assertSessionHas('success');
        $this->assertSame('preparing', $order->refresh()->status);
        $this->assertEquals(51000.0, (float) $order->total_sell_amount);
        $this->actingAs($admin)->get(route('supply-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewMargin', false)
                ->missing('order.is_cost_complete')
                ->missing('order.margin_amount'));
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin)->get(route('supply-orders.show', $order))
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewMargin', true)
                ->where('order.is_cost_complete', false)
                ->where('order.margin_amount', null));
        $this->assertEquals(10.0, (float) $mapped->refresh()->current_stock);

        foreach ([2.5, 0] as $unmappedQty) {
            $this->actingAs($gudang)->post($fulfillUrl, [
                'version' => 1,
                'status' => 'delivered',
                'weight_confirmed' => true,
                'items' => [
                    ['id' => $mappedItem->id, 'delivered_quantity' => 2],
                    ['id' => $unmappedItem->id, 'delivered_quantity' => $unmappedQty],
                ],
            ])->assertSessionHas('error');
        }

        $this->assertSame('preparing', $order->refresh()->status);
        $this->assertNull($order->delivered_at);
        $this->assertEquals(10.0, (float) $mapped->refresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order',
            'reference_id' => $order->id,
        ]);
    }

    public function test_fractional_deliveries_bill_145200_from_stock_5_block_invoiced_correction_and_guard_1_5_kg_shortfall(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->startOfDay());

        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Pecahan', 'is_active' => true]);
        $item = Ingredient::query()->create([
            'name' => 'Fillet Ayam Pecahan',
            'unit' => 'kg',
            'minimum_stock' => 0,
            'current_stock' => 5,
            'standard_price' => 35000,
            'average_unit_cost' => 35000,
            'inventory_value' => 175000,
            'selling_price' => 40000,
            'is_active' => true,
        ]);

        $orders = [];
        $lines = [];
        foreach ([1.03, 1.20, 1.40] as $idx => $actualQty) {
            $num = $idx + 1;
            $order = SupplyOrder::query()->create([
                'order_number' => "SO-FRAC-0{$num}",
                'nota_number' => "NT-FRAC-0{$num}",
                'customer_id' => $rs->id,
                'order_date' => '2026-12-19',
                'delivery_date' => '2026-12-20',
                'status' => 'confirmed',
                'created_by' => $admin->id,
            ]);
            $line = SupplyOrderItem::query()->create([
                'supply_order_id' => $order->id,
                'ingredient_id' => $item->id,
                'raw_item_name' => $item->name,
                'unit' => 'kg',
                'quantity' => 1,
                'unit_sell_price' => 40000,
                'unit_cost_price' => 35000,
                'unit_cost_snapshot' => 35000,
                'subtotal_sell' => 40000,
                'subtotal_cost' => 35000,
                'is_cost_complete' => true,
            ]);
            $order->recalculateTotals();

            $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
                'version' => 1,
                'status' => 'delivered',
                'weight_confirmed' => true,
                'items' => [['id' => $line->id, 'delivered_quantity' => $actualQty]],
            ])->assertSessionHas('success');

            $this->assertEquals(40000, $line->refresh()->orderedSubtotal());
            $this->assertEquals([3.97, 2.77, 1.37][$idx], $item->refresh()->current_stock);
            $this->actingAs($gudang)->post(route('supply-orders.fulfill', $order), [
                'version' => 1,
                'status' => 'delivered',
                'weight_confirmed' => true,
                'items' => [['id' => $line->id, 'delivered_quantity' => $actualQty]],
            ])->assertForbidden();
            $this->view('pdf.ptmas-nota', [
                'draft' => false, 'version' => null, 'internal' => true,
                'order' => $order->refresh()->load('customer', 'items.ingredient'),
                'showPrices' => true, 'printedAt' => now(),
            ])->assertSee(['Rp 41.200', 'Rp 48.000', 'Rp 56.000'][$idx]);
            $orders[] = $order->fresh();
            $lines[] = $line->fresh();
        }

        $this->assertEquals(41200.0, (float) $lines[0]->subtotal_sell);
        $this->assertEquals(48000.0, (float) $lines[1]->subtotal_sell);
        $this->assertEquals(56000.0, (float) $lines[2]->subtotal_sell);
        $this->assertEquals(1.37, (float) $item->refresh()->current_stock);
        $this->assertEquals(47950.0, (float) $item->inventory_value);
        $this->assertEquals(35000.0, (float) $item->average_unit_cost);

        $this->actingAs($admin)
            ->post(route('monthly-invoices.generate'), [
                'customer_id' => $rs->id,
                'billing_period' => '2026-12',
            ])
            ->assertSessionHas('success');

        $invoice = MonthlyInvoice::query()->sole();
        $this->assertSame(3, $invoice->nota_count);
        $this->assertEquals(145200.0, (float) $invoice->total_amount);

        $this->actingAs($admin)->post(route('supply-orders.fulfill', $orders[0]), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Koreksi salah timbang',
            'items' => [['id' => $lines[0]->id, 'delivered_quantity' => 1.5]],
        ])->assertSessionHas('error');

        $this->assertEquals(1.03, (float) $lines[0]->refresh()->delivered_quantity);
        $this->assertEquals(41200.0, (float) $orders[0]->refresh()->total_sell_amount);
        $this->assertEquals(145200.0, (float) $invoice->refresh()->total_amount);
        $this->assertEquals(1.37, (float) $item->refresh()->current_stock);
        $this->assertDatabaseCount('delivery_corrections', 0);

        $fourthOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-FRAC-04',
            'nota_number' => 'NT-FRAC-04',
            'customer_id' => $rs->id,
            'order_date' => '2026-12-19',
            'delivery_date' => '2026-12-20',
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $fourthLine = SupplyOrderItem::query()->create([
            'supply_order_id' => $fourthOrder->id,
            'ingredient_id' => $item->id,
            'raw_item_name' => $item->name,
            'unit' => 'kg',
            'quantity' => 1,
            'unit_sell_price' => 40000,
            'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000,
            'subtotal_sell' => 40000,
            'subtotal_cost' => 35000,
            'is_cost_complete' => true,
        ]);

        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $fourthOrder), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $fourthLine->id, 'delivered_quantity' => 1.5]],
        ])->assertSessionHas('error');

        $this->assertSame('confirmed', $fourthOrder->refresh()->status);
        $this->assertEquals(1.37, (float) $item->refresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order',
            'reference_id' => $fourthOrder->id,
        ]);
    }

    public function test_correction_guard_requires_non_deleted_out_transaction_per_previously_delivered_sku(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);

        $ingA = Ingredient::factory()->create(['name' => 'Ayam Guard', 'unit' => 'kg', 'current_stock' => 20, 'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 600000]);
        $ingB = Ingredient::factory()->create(['name' => 'Wortel Guard', 'unit' => 'kg', 'current_stock' => 20, 'standard_price' => 12000, 'average_unit_cost' => 12000, 'inventory_value' => 240000]);
        $ingC = Ingredient::factory()->create(['name' => 'Tomat Guard', 'unit' => 'kg', 'current_stock' => 20, 'standard_price' => 15000, 'average_unit_cost' => 15000, 'inventory_value' => 300000]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-OUT-GUARD',
            'nota_number' => 'NT-OUT-GUARD',
            'customer_id' => $rs->id,
            'order_date' => today(),
            'delivery_date' => today(),
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $makeLine = static fn (Ingredient $ing, float $qty, float $sell, float $cost): SupplyOrderItem => $order->items()->create([
            'ingredient_id' => $ing->id,
            'raw_item_name' => $ing->name,
            'unit' => 'kg',
            'quantity' => $qty,
            'unit_sell_price' => $sell,
            'unit_cost_price' => $cost,
            'unit_cost_snapshot' => $cost,
            'subtotal_sell' => $qty * $sell,
            'subtotal_cost' => $qty * $cost,
            'is_cost_complete' => true,
        ]);
        $itemA = $makeLine($ingA, 5, 40000, 30000);
        $itemB = $makeLine($ingB, 3, 20000, 12000);
        $itemC = $makeLine($ingC, 2, 22000, 15000);
        $itemA2 = $makeLine($ingA, 1, 40000, 30000);
        $order->recalculateTotals();
        $url = route('supply-orders.fulfill', $order);

        // Pengiriman pertama: A=5, B=3, C=0, A2=0
        $this->actingAs($gudang)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 3],
                ['id' => $itemC->id, 'delivered_quantity' => 0],
                ['id' => $itemA2->id, 'delivered_quantity' => 0],
            ],
        ])->assertSessionHas('success');
        $this->assertEquals(15.0, (float) $ingA->refresh()->current_stock);
        $this->assertEquals(17.0, (float) $ingB->refresh()->current_stock);
        $this->assertEquals(20.0, (float) $ingC->refresh()->current_stock);

        // Koreksi B 3->2 menghasilkan transaksi 'in' untuk B (khusus Super Admin)
        $this->actingAs($admin)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Retur sebagian wortel',
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 2],
                ['id' => $itemC->id, 'delivered_quantity' => 0],
                ['id' => $itemA2->id, 'delivered_quantity' => 0],
            ],
        ])->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Retur sebagian wortel',
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 2],
                ['id' => $itemC->id, 'delivered_quantity' => 0],
                ['id' => $itemA2->id, 'delivered_quantity' => 0],
            ],
        ])->assertSessionHas('success');
        $this->assertEquals(18.0, (float) $ingB->refresh()->current_stock);

        $outTxB = IngredientStockTransaction::query()
            ->where('reference_type', 'supply_order')
            ->where('reference_id', $order->id)
            ->where('ingredient_id', $ingB->id)
            ->where('transaction_type', 'out')
            ->sole();
        $outTxA = IngredientStockTransaction::query()
            ->where('reference_type', 'supply_order')
            ->where('reference_id', $order->id)
            ->where('ingredient_id', $ingA->id)
            ->where('transaction_type', 'out')
            ->sole();

        // Riwayat parsial + in-only untuk SKU B (out B terhapus, in B & out A masih ada) -> wajib ditolak
        $outTxB->delete();
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($superAdmin)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Uji out B hilang',
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 2],
                ['id' => $itemC->id, 'delivered_quantity' => 1],
                ['id' => $itemA2->id, 'delivered_quantity' => 0],
            ],
        ])->assertSessionHas('error');
        $this->assertEquals(15.0, (float) $ingA->refresh()->current_stock);
        $this->assertEquals(18.0, (float) $ingB->refresh()->current_stock);
        $this->assertEquals(20.0, (float) $ingC->refresh()->current_stock);

        // Pulihkan B, hapus out A (parsial SKU A hilang, out B masih ada) -> wajib ditolak
        $outTxB->restore();
        $outTxA->delete();
        $this->actingAs($superAdmin)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Uji out A hilang',
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 2],
                ['id' => $itemC->id, 'delivered_quantity' => 1],
                ['id' => $itemA2->id, 'delivered_quantity' => 0],
            ],
        ])->assertSessionHas('error');
        $this->assertEquals(15.0, (float) $ingA->refresh()->current_stock);
        $this->assertEquals(18.0, (float) $ingB->refresh()->current_stock);
        $this->assertEquals(20.0, (float) $ingC->refresh()->current_stock);

        // Pulihkan A: koreksi 0->positif pada C dan duplikat SKU A2 tanpa mutasi ganda pada A & B
        $outTxA->restore();
        $this->actingAs($superAdmin)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Kirim susulan C dan baris kedua A',
            'items' => [
                ['id' => $itemA->id, 'delivered_quantity' => 5],
                ['id' => $itemB->id, 'delivered_quantity' => 2],
                ['id' => $itemC->id, 'delivered_quantity' => 2],
                ['id' => $itemA2->id, 'delivered_quantity' => 1],
            ],
        ])->assertSessionHas('success');
        $this->assertEquals(14.0, (float) $ingA->refresh()->current_stock);
        $this->assertEquals(18.0, (float) $ingB->refresh()->current_stock);
        $this->assertEquals(18.0, (float) $ingC->refresh()->current_stock);
        $this->assertEquals(5.0, (float) $itemA->refresh()->delivered_quantity);
        $this->assertEquals(1.0, (float) $itemA2->refresh()->delivered_quantity);
        $this->assertEquals(2.0, (float) $itemC->refresh()->delivered_quantity);
        $this->assertSame(2, IngredientStockTransaction::query()->where('reference_type', 'supply_order')->where('reference_id', $order->id)->where('ingredient_id', $ingA->id)->where('transaction_type', 'out')->count());
        $this->assertSame(1, IngredientStockTransaction::query()->where('reference_type', 'supply_order')->where('reference_id', $order->id)->where('ingredient_id', $ingB->id)->where('transaction_type', 'out')->count());
        $this->assertSame(1, IngredientStockTransaction::query()->where('reference_type', 'supply_order')->where('reference_id', $order->id)->where('ingredient_id', $ingC->id)->where('transaction_type', 'out')->count());

        // Pengiriman pertama dari draft preparing tetap memotong penuh meski ada baris 'in' saja tanpa 'out'
        $firstOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-FIRST-IN-ONLY',
            'nota_number' => 'NT-FIRST-IN-ONLY',
            'customer_id' => $rs->id,
            'order_date' => today(),
            'delivery_date' => today(),
            'status' => 'preparing',
            'created_by' => $admin->id,
        ]);
        $firstLine = $firstOrder->items()->create([
            'ingredient_id' => $ingC->id,
            'raw_item_name' => $ingC->name,
            'unit' => 'kg',
            'quantity' => 2.5,
            'delivered_quantity' => 2.5,
            'unit_sell_price' => 22000,
            'unit_cost_price' => 15000,
            'unit_cost_snapshot' => 15000,
            'subtotal_sell' => 55000,
            'subtotal_cost' => 37500,
            'is_cost_complete' => true,
        ]);
        IngredientStockTransaction::create([
            'ingredient_id' => $ingC->id,
            'transaction_type' => 'in',
            'quantity' => 1,
            'transaction_date' => today()->toDateString(),
            'reference_type' => 'supply_order',
            'reference_id' => $firstOrder->id,
            'notes' => 'Transaksi in non-pengiriman',
            'created_by' => $admin->id,
        ]);
        $this->actingAs($gudang)->post(route('supply-orders.fulfill', $firstOrder), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $firstLine->id, 'delivered_quantity' => 2.5]],
        ])->assertSessionHas('success');
        $this->assertEquals(15.5, (float) $ingC->refresh()->current_stock);
    }

    public function test_fulfillment_exposes_order_version_for_admin_and_gudang_and_rejects_missing_or_stale_version(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $rice = Ingredient::factory()->create([
            'name' => 'Beras Versi',
            'unit' => 'kg',
            'current_stock' => 30,
            'standard_price' => 10000,
            'average_unit_cost' => 10000,
            'inventory_value' => 300000,
            'is_active' => true,
        ]);
        $this->publishTestPrices([$rice->id => 15000]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-VER-01',
            'nota_number' => 'NT-VER-01',
            'customer_id' => $rs->id,
            'order_date' => today(),
            'delivery_date' => today(),
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $line = $order->items()->create([
            'ingredient_id' => $rice->id,
            'raw_item_name' => $rice->name,
            'unit' => 'kg',
            'quantity' => 10,
            'unit_sell_price' => 15000,
            'unit_cost_price' => 10000,
            'unit_cost_snapshot' => 10000,
            'subtotal_sell' => 150000,
            'subtotal_cost' => 100000,
            'is_cost_complete' => true,
        ]);
        $url = route('supply-orders.fulfill', $order);

        foreach ([$admin, $gudang] as $actor) {
            $this->actingAs($actor)->get(route('supply-orders.show', $order))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('order.version', 1));
        }

        foreach (['preparing', 'delivered'] as $targetStatus) {
            foreach ([null, 0, -1, '1.5', 'abc'] as $invalidVersion) {
                $payload = [
                    'status' => $targetStatus,
                    'weight_confirmed' => $targetStatus === 'delivered',
                    'items' => [['id' => $line->id, 'delivered_quantity' => 10]],
                ];
                if ($invalidVersion !== null) {
                    $payload['version'] = $invalidVersion;
                }
                $this->actingAs($gudang)->post($url, $payload)->assertSessionHasErrors('version');
            }
        }
        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertNull($line->refresh()->delivered_quantity);
        $this->assertEquals(30.0, (float) $rice->refresh()->current_stock);

        // Revisi #1 disetujui -> versi naik menjadi 2
        $this->actingAs($admin)->post(route('revisions.store', $order), [
            'version' => 1,
            'message' => 'Tambah 2 kg',
            'changes' => [['line' => $line->id, 'action' => 'add', 'quantity' => 2]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post("/supply-orders/{$order->id}/revisions/1/approve")->assertSessionHasNoErrors();

        foreach ([$admin, $gudang] as $actor) {
            $this->actingAs($actor)->get(route('supply-orders.show', $order))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('order.version', 2));
        }

        // Kirim draft dan final dengan versi lama (1) -> flash error muat ulang tanpa mutasi DB
        foreach (['preparing', 'delivered'] as $targetStatus) {
            $this->actingAs($gudang)->post($url, [
                'version' => 1,
                'status' => $targetStatus,
                'weight_confirmed' => $targetStatus === 'delivered',
                'items' => [['id' => $line->id, 'delivered_quantity' => 12]],
            ])->assertRedirect()->assertSessionHas('error');
            $this->assertStringContainsString('muat ulang', strtolower((string) session('error')));
        }
        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertNull($line->refresh()->delivered_quantity);
        $this->assertEquals(30.0, (float) $rice->refresh()->current_stock);

        // Versi 2 berhasil untuk draft lalu final
        $this->actingAs($gudang)->post($url, [
            'version' => 2,
            'status' => 'preparing',
            'items' => [['id' => $line->id, 'delivered_quantity' => 11.5]],
        ])->assertSessionHas('success');

        // Pengajuan revisi dengan versi basi (1 saat versi aktif 2) wajib ditolak saat disetujui
        $staleRevisionId = DB::table('order_revisions')->insertGetId([
            'supply_order_id' => $order->id,
            'version' => 1,
            'status' => 'pending',
            'source' => 'wa',
            'message' => 'Revisi basi dari versi 1',
            'changes' => json_encode([['line' => $line->id, 'action' => 'add', 'quantity' => 5]], JSON_THROW_ON_ERROR),
            'requested_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->actingAs($admin)->post("/supply-orders/{$order->id}/revisions/{$staleRevisionId}/approve")
            ->assertSessionHasErrors('revision');
        $this->assertEquals(12.0, (float) $line->refresh()->quantity);
        $this->assertSame('pending', DB::table('order_revisions')->find($staleRevisionId)->status);
        $this->actingAs($admin)->post("/supply-orders/{$order->id}/revisions/{$staleRevisionId}/reject", ['reason' => 'Versi sudah berubah'])
            ->assertSessionHasNoErrors();

        $this->actingAs($gudang)->post($url, [
            'version' => 2,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $line->id, 'delivered_quantity' => 12]],
        ])->assertSessionHas('success');
        $this->assertEquals(18.0, (float) $rice->refresh()->current_stock);

        // Koreksi pasca delivered dengan versi lama (1) tetap ditolak dengan flash error muat ulang (khusus Super Admin)
        $this->actingAs(User::factory()->superAdmin()->create())->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Koreksi versi basi',
            'items' => [['id' => $line->id, 'delivered_quantity' => 11]],
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertStringContainsString('muat ulang', strtolower((string) session('error')));
        $this->assertEquals(18.0, (float) $rice->refresh()->current_stock);
        $this->assertEquals(12.0, (float) $line->refresh()->delivered_quantity);

        // Persetujuan revisi dengan versi basi / dokumen sudah final wajib ditolak
        $this->actingAs($admin)->post(route('revisions.store', $order), [
            'version' => 2,
            'message' => 'Ubah setelah final',
            'changes' => [['line' => $line->id, 'action' => 'add', 'quantity' => 1]],
        ])->assertSessionHasErrors('revision');
    }

    public function test_fulfillment_validates_weight_decimal_precision_without_silent_rounding_and_keeps_delta_check(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $itemIng = Ingredient::factory()->create([
            'name' => 'Gula Presisi',
            'unit' => 'kg',
            'current_stock' => 20,
            'standard_price' => 14000,
            'average_unit_cost' => 14000,
            'inventory_value' => 280000,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-DEC-01',
            'nota_number' => 'NT-DEC-01',
            'customer_id' => $rs->id,
            'order_date' => today(),
            'delivery_date' => today(),
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $line = $order->items()->create([
            'ingredient_id' => $itemIng->id,
            'raw_item_name' => $itemIng->name,
            'unit' => 'kg',
            'quantity' => 2,
            'unit_sell_price' => 18000,
            'unit_cost_price' => 14000,
            'unit_cost_snapshot' => 14000,
            'subtotal_sell' => 36000,
            'subtotal_cost' => 28000,
            'is_cost_complete' => true,
        ]);
        $url = route('supply-orders.fulfill', $order);

        // Draft (preparing): izinkan non-negatif sampai 3 desimal (termasuk trailing zero)
        foreach ([[0, 0.0], ['1.234', 1.234], ['1.2340', 1.234], ['1.250', 1.25], ['0.001', 0.001]] as [$input, $expected]) {
            $this->actingAs($gudang)->post($url, [
                'version' => 1,
                'status' => 'preparing',
                'items' => [['id' => $line->id, 'delivered_quantity' => $input]],
            ])->assertSessionHas('success');
            $this->assertEquals($expected, (float) $line->refresh()->delivered_quantity);
        }
        $this->assertEquals(20.0, (float) $itemIng->refresh()->current_stock);

        // Draft menolak negatif, >3 desimal, tiny extra decimals, dan notasi ilmiah tanpa pembulatan diam-diam
        foreach ([-0.1, '1.2345', '1.0004', '1.0000000001', '1e-4', '1.'] as $invalidDraft) {
            $this->actingAs($gudang)->post($url, [
                'version' => 1,
                'status' => 'preparing',
                'items' => [['id' => $line->id, 'delivered_quantity' => $invalidDraft]],
            ])->assertSessionHasErrors('items.0.delivered_quantity');
        }
        $this->assertEquals(0.001, (float) $line->refresh()->delivered_quantity);

        // Final (delivered) menolak negatif, 3 desimal signifikan, tiny extra decimals, dan notasi ilmiah
        foreach ([-0.1, '0.001', '1.234', '1.2340', '1.0004', '1.0000000001', '1e-4', '1.'] as $invalidFinal) {
            $this->actingAs($gudang)->post($url, [
                'version' => 1,
                'status' => 'delivered',
                'weight_confirmed' => true,
                'items' => [['id' => $line->id, 'delivered_quantity' => $invalidFinal]],
            ])->assertSessionHasErrors('items.0.delivered_quantity');
        }
        $this->assertSame('preparing', $order->refresh()->status);
        $this->assertEquals(20.0, (float) $itemIng->refresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'supply_order',
            'reference_id' => $order->id,
        ]);

        // Final mengizinkan sampai 2 desimal dengan trailing zeroes
        $this->actingAs($gudang)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [['id' => $line->id, 'delivered_quantity' => '1.250']],
        ])->assertSessionHas('success');
        $this->assertEquals(1.25, (float) $line->refresh()->delivered_quantity);
        $this->assertEquals(18.75, (float) $itemIng->refresh()->current_stock);

        $superAdmin = User::factory()->superAdmin()->create();
        foreach ([['1.200', 1.2, 18.8], ['0.000', 0.0, 20.0]] as [$input, $expectedQty, $expectedStock]) {
            $this->actingAs($superAdmin)->post($url, [
                'version' => 1,
                'status' => 'delivered',
                'weight_confirmed' => true,
                'reason' => 'Timbang ulang dengan nol di belakang',
                'items' => [['id' => $line->id, 'delivered_quantity' => $input]],
            ])->assertSessionHas('success');
            $this->assertEquals($expectedQty, (float) $line->refresh()->delivered_quantity);
            $this->assertEquals($expectedStock, (float) $itemIng->refresh()->current_stock);
        }

        // Pemeriksaan delta tetap menolak selisih >2 desimal bila data historis punya 3 desimal
        $legacyOrder = SupplyOrder::query()->create([
            'order_number' => 'SO-DELTA-01',
            'nota_number' => 'NT-DELTA-01',
            'customer_id' => $rs->id,
            'order_date' => today(),
            'delivery_date' => today(),
            'delivered_at' => now(),
            'status' => 'delivered',
            'created_by' => $admin->id,
        ]);
        $legacyLine = $legacyOrder->items()->create([
            'ingredient_id' => $itemIng->id,
            'raw_item_name' => $itemIng->name,
            'unit' => 'kg',
            'quantity' => 1.005,
            'delivered_quantity' => 1.005,
            'unit_sell_price' => 18000,
            'unit_cost_price' => 14000,
            'unit_cost_snapshot' => 14000,
            'subtotal_sell' => 18090,
            'subtotal_cost' => 14070,
            'is_cost_complete' => true,
        ]);
        IngredientStockTransaction::create([
            'ingredient_id' => $itemIng->id,
            'transaction_type' => 'out',
            'quantity' => 1.005,
            'transaction_date' => today()->toDateString(),
            'reference_type' => 'supply_order',
            'reference_id' => $legacyOrder->id,
            'notes' => 'Data lama 3 desimal',
            'created_by' => $admin->id,
        ]);
        $this->actingAs($superAdmin)->post(route('supply-orders.fulfill', $legacyOrder), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Uji selisih delta',
            'items' => [['id' => $legacyLine->id, 'delivered_quantity' => '1.00']],
        ])->assertSessionHas('error');
        $this->assertEquals(1.005, (float) $legacyLine->refresh()->delivered_quantity);
        $this->assertEquals(20.0, (float) $itemIng->refresh()->current_stock);
    }

    public function test_supply_orders_pagination_reaches_all_61_orders_without_duplicates_and_preserves_tab_and_search(): void
    {
        $this->travelTo('2026-12-25 10:00:00');
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsAlpha = Customer::factory()->create(['name' => 'RS Alpha Paginasi', 'is_active' => true]);
        $rsBeta = Customer::factory()->create(['name' => 'RS Beta Paginasi', 'is_active' => true]);

        $today = today()->toDateString();
        $yesterday = today()->subDay()->toDateString();

        for ($i = 1; $i <= 61; $i++) {
            $seq = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            SupplyOrder::query()->create([
                'order_number' => "SO-PAG-{$seq}",
                'nota_number' => "NT-PAG-{$seq}",
                'customer_id' => $i <= 45 ? $rsAlpha->id : $rsBeta->id,
                'external_po_number' => "PO-PAG-{$seq}",
                'source_type' => 'manual',
                'order_date' => $today,
                'delivery_date' => $today,
                'status' => 'confirmed',
                'created_by' => $admin->id,
            ]);
        }

        // Semua 61 pesanan dapat dijangkau lintas halaman tanpa duplikasi
        $seenIds = [];
        $totalPages = 1;
        for ($pageNum = 1; $pageNum <= $totalPages; $pageNum++) {
            $res = $this->actingAs($admin)->get(route('supply-orders.index', [
                'tab' => 'timbang',
                'page' => $pageNum,
            ]))->assertOk();

            $props = $res->viewData('page')['props'];
            $totalPages = (int) $props['pagination']['last_page'];
            $this->assertSame(61, (int) $props['pagination']['total']);
            $this->assertSame('timbang', $props['filters']['tab']);
            $this->assertSame($pageNum, (int) $props['pagination']['current_page']);

            if ($pageNum < $totalPages) {
                $this->assertStringContainsString('tab=timbang', (string) $props['pagination']['next_page_url']);
            }

            foreach ($props['orders'] as $row) {
                $seenIds[] = $row['id'];
            }
        }

        $this->assertGreaterThan(1, $totalPages);
        $this->assertCount(61, $seenIds);
        $this->assertCount(61, array_unique($seenIds));

        // Pencarian pada tab=timbang tetap mempertahankan tab & paginasi untuk 45 pesanan RS Alpha
        $searchRes = $this->actingAs($gudang)->get(route('supply-orders.index', [
            'tab' => 'timbang',
            'search' => 'Alpha Paginasi',
            'page' => 2,
        ]))->assertOk();

        $searchProps = $searchRes->viewData('page')['props'];
        $this->assertSame('timbang', $searchProps['filters']['tab']);
        $this->assertSame('Alpha Paginasi', $searchProps['filters']['search']);
        $this->assertSame(45, (int) $searchProps['pagination']['total']);
        $this->assertSame(2, (int) $searchProps['pagination']['current_page']);
        $this->assertStringContainsString('tab=timbang', (string) $searchProps['pagination']['prev_page_url']);
        $this->assertStringContainsString('Alpha', (string) $searchProps['pagination']['prev_page_url']);
        // Pastikan Gudang tidak menerima field harga atau margin di halaman paginasi
        foreach ($searchProps['orders'] as $row) {
            $this->assertArrayNotHasKey('total_cost_amount', $row);
            $this->assertArrayNotHasKey('margin_amount', $row);
            $this->assertArrayNotHasKey('invoice_number', $row);
        }

        // Tambah nota terkirim hari ini dan kemarin untuk RS Alpha
        $deliveredToday = SupplyOrder::query()->create([
            'order_number' => 'SO-NOTA-TODAY',
            'nota_number' => 'NT-NOTA-TODAY',
            'customer_id' => $rsAlpha->id,
            'source_type' => 'manual',
            'order_date' => $today,
            'delivery_date' => $today,
            'delivered_at' => $today.' 09:00:00',
            'status' => 'delivered',
            'created_by' => $admin->id,
        ]);
        SupplyOrder::query()->create([
            'order_number' => 'SO-NOTA-YDAY',
            'nota_number' => 'NT-NOTA-YDAY',
            'customer_id' => $rsAlpha->id,
            'source_type' => 'manual',
            'order_date' => $yesterday,
            'delivery_date' => $yesterday,
            'delivered_at' => $yesterday.' 09:00:00',
            'status' => 'delivered',
            'created_by' => $admin->id,
        ]);

        // Pencarian RS di tab=nota HANYA mengembalikan nota terkirim hari ini, bukan confirmed atau nota kemarin
        $this->actingAs($admin)
            ->get(route('supply-orders.index', ['tab' => 'nota', 'search' => 'Alpha Paginasi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', 'nota')
                ->where('filters.search', 'Alpha Paginasi')
                ->where('stats.delivered_today', 1)
                ->where('pagination.total', 1)
                ->has('orders', 1)
                ->where('orders.0.id', $deliveredToday->id)
            );

        // Arsip eksplisit (status=delivered) mengembalikan nota kemarin dan hari ini
        $this->actingAs($admin)
            ->get(route('supply-orders.index', ['status' => 'delivered', 'search' => 'Alpha Paginasi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.tab', '')
                ->where('filters.status', 'delivered')
                ->where('pagination.total', 2)
                ->has('orders', 2)
            );

        // Membuka detail membawa backUrl aman yang menjaga tab, search, dan page
        $this->actingAs($admin)
            ->get(route('supply-orders.show', [
                'supplyOrder' => $deliveredToday,
                'tab' => 'nota',
                'search' => 'Alpha Paginasi',
                'page' => 2,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.has_draft_nota', false)
                ->where('backUrl', route('supply-orders.index', [
                    'tab' => 'nota',
                    'search' => 'Alpha Paginasi',
                    'page' => 2,
                ]))
            );
    }

    public function test_partial_weighing_draft_preserves_null_zero_and_three_decimals_and_legacy_correction_uses_effective_qty(): void
    {
        $this->travelTo('2026-12-25 08:00:00');
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Timbang Draf', 'is_active' => true]);

        $ayam = Ingredient::factory()->create([
            'name' => 'Ayam Draf',
            'unit' => 'kg',
            'current_stock' => 25,
            'standard_price' => 30000,
            'average_unit_cost' => 30000,
            'inventory_value' => 750000,
            'is_active' => true,
        ]);
        $tahu = Ingredient::factory()->create([
            'name' => 'Tahu Draf',
            'unit' => 'kg',
            'current_stock' => 25,
            'standard_price' => 10000,
            'average_unit_cost' => 10000,
            'inventory_value' => 250000,
            'is_active' => true,
        ]);
        $tempe = Ingredient::factory()->create([
            'name' => 'Tempe Draf',
            'unit' => 'kg',
            'current_stock' => 25,
            'standard_price' => 12000,
            'average_unit_cost' => 12000,
            'inventory_value' => 300000,
            'is_active' => true,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'SO-PARTIAL-01',
            'nota_number' => 'NT-PARTIAL-01',
            'nota_category' => 'Pasien',
            'customer_id' => $rs->id,
            'order_date' => today(),
            'delivery_date' => today(),
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        $lineAyam = $order->items()->create([
            'ingredient_id' => $ayam->id,
            'raw_item_name' => $ayam->name,
            'unit' => 'kg',
            'quantity' => 1,
            'unit_sell_price' => 40000,
            'unit_cost_price' => 30000,
            'unit_cost_snapshot' => 30000,
            'subtotal_sell' => 40000,
            'subtotal_cost' => 30000,
            'is_cost_complete' => true,
        ]);
        $lineTahu = $order->items()->create([
            'ingredient_id' => $tahu->id,
            'raw_item_name' => $tahu->name,
            'unit' => 'kg',
            'quantity' => 2,
            'unit_sell_price' => 15000,
            'unit_cost_price' => 10000,
            'unit_cost_snapshot' => 10000,
            'subtotal_sell' => 30000,
            'subtotal_cost' => 20000,
            'is_cost_complete' => true,
        ]);
        $lineTempe = $order->items()->create([
            'ingredient_id' => $tempe->id,
            'raw_item_name' => $tempe->name,
            'unit' => 'kg',
            'quantity' => 3,
            'unit_sell_price' => 18000,
            'unit_cost_price' => 12000,
            'unit_cost_snapshot' => 12000,
            'subtotal_sell' => 54000,
            'subtotal_cost' => 36000,
            'is_cost_complete' => true,
        ]);
        $order->recalculateTotals();
        $url = route('supply-orders.fulfill', $order);

        // Simpan draf parsial: 1.035 (3 desimal), null (belum diperiksa), dan 0 (tidak dikirim)
        $this->actingAs($gudang)->post($url, [
            'version' => 1,
            'status' => 'preparing',
            'items' => [
                ['id' => $lineAyam->id, 'delivered_quantity' => '1.035'],
                ['id' => $lineTahu->id, 'delivered_quantity' => null],
                ['id' => $lineTempe->id, 'delivered_quantity' => '0'],
            ],
        ])->assertSessionHas('success');

        $this->assertSame('preparing', $order->refresh()->status);
        $this->assertEquals(1.035, (float) $lineAyam->refresh()->delivered_quantity);
        $this->assertNull($lineTahu->refresh()->delivered_quantity);
        $this->assertNotNull($lineTempe->refresh()->delivered_quantity);
        $this->assertEquals(0.0, (float) $lineTempe->delivered_quantity);
        $this->assertEquals(25.0, (float) $ayam->refresh()->current_stock);

        $this->actingAs($gudang)->post($url, [
            'version' => 1,
            'status' => 'preparing',
            'items' => [
                ['id' => $lineAyam->id],
                ['id' => $lineTahu->id, 'delivered_quantity' => '2'],
                ['id' => $lineTempe->id, 'delivered_quantity' => '0'],
            ],
        ])->assertSessionHasErrors('items.0.delivered_quantity');
        $this->assertEquals(1.035, (float) $lineAyam->refresh()->delivered_quantity);
        $this->assertNull($lineTahu->refresh()->delivered_quantity);

        // Show mempertahankan has_draft_nota=true dan tidak mengisi null dengan qty PO
        $this->actingAs($gudang)->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.has_draft_nota', true)
                ->where('order.items.0.delivered_quantity', 1.035)
                ->where('order.items.1.delivered_quantity', null)
                ->where('order.items.2.delivered_quantity', 0)
            );

        // Finalisasi menolak baris null dan menolak 3 desimal (1.035) tanpa mengubah draf atau stok
        $this->actingAs($gudang)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [
                ['id' => $lineAyam->id, 'delivered_quantity' => '1.03'],
                ['id' => $lineTahu->id, 'delivered_quantity' => null],
                ['id' => $lineTempe->id, 'delivered_quantity' => '0'],
            ],
        ])->assertSessionHasErrors('items.1.delivered_quantity');

        $this->actingAs($gudang)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [
                ['id' => $lineAyam->id, 'delivered_quantity' => '1.035'],
                ['id' => $lineTahu->id, 'delivered_quantity' => '2'],
                ['id' => $lineTempe->id, 'delivered_quantity' => '0'],
            ],
        ])->assertSessionHasErrors('items.0.delivered_quantity');

        $this->assertSame('preparing', $order->refresh()->status);
        $this->assertEquals(1.035, (float) $lineAyam->refresh()->delivered_quantity);
        $this->assertEquals(25.0, (float) $ayam->refresh()->current_stock);

        // Finalisasi valid dengan 1.03, 2, dan 0 berhasil dan hanya memotong stok sesuai aktual
        $this->actingAs($gudang)->post($url, [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'items' => [
                ['id' => $lineAyam->id, 'delivered_quantity' => '1.03'],
                ['id' => $lineTahu->id, 'delivered_quantity' => '2'],
                ['id' => $lineTempe->id, 'delivered_quantity' => '0'],
            ],
        ])->assertSessionHas('success');

        $this->assertSame('delivered', $order->refresh()->status);
        $this->assertEquals(23.97, (float) $ayam->refresh()->current_stock);
        $this->assertEquals(23.0, (float) $tahu->refresh()->current_stock);
        $this->assertEquals(25.0, (float) $tempe->refresh()->current_stock);
        $this->assertEquals(41200.0, (float) $lineAyam->refresh()->subtotal_sell);
        $this->assertEquals(0.0, (float) $lineTempe->refresh()->subtotal_sell);

        // Koreksi lama: pesanan delivered historis dengan delivered_quantity = null memakai effectiveQuantity (quantity)
        $legacyDelivered = SupplyOrder::query()->create([
            'order_number' => 'SO-LEGACY-DEL',
            'nota_number' => 'NT-LEGACY-DEL',
            'customer_id' => $rs->id,
            'order_date' => today(),
            'delivery_date' => today(),
            'delivered_at' => now(),
            'status' => 'delivered',
            'created_by' => $admin->id,
        ]);
        $legacyLine = $legacyDelivered->items()->create([
            'ingredient_id' => $tahu->id,
            'raw_item_name' => $tahu->name,
            'unit' => 'kg',
            'quantity' => 5,
            'delivered_quantity' => null,
            'unit_sell_price' => 15000,
            'unit_cost_price' => 10000,
            'unit_cost_snapshot' => 10000,
            'subtotal_sell' => 75000,
            'subtotal_cost' => 50000,
            'is_cost_complete' => true,
        ]);
        IngredientStockTransaction::create([
            'ingredient_id' => $tahu->id,
            'transaction_type' => 'out',
            'quantity' => 5,
            'transaction_date' => today()->toDateString(),
            'reference_type' => 'supply_order',
            'reference_id' => $legacyDelivered->id,
            'notes' => 'Pengiriman historis',
            'created_by' => $admin->id,
        ]);
        $stockBeforeCorrection = (float) $tahu->refresh()->current_stock;

        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->post(route('supply-orders.fulfill', $legacyDelivered), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Koreksi nota lama dari 5 ke 4 kg',
            'items' => [['id' => $legacyLine->id, 'delivered_quantity' => '4']],
        ])->assertForbidden();
        $this->actingAs($superAdmin)->post(route('supply-orders.fulfill', $legacyDelivered), [
            'version' => 1,
            'status' => 'delivered',
            'weight_confirmed' => true,
            'reason' => 'Koreksi nota lama dari 5 ke 4 kg',
            'items' => [['id' => $legacyLine->id, 'delivered_quantity' => '4']],
        ])->assertSessionHas('success');

        // Delta harus -1 (stok bertambah +1), bukan +4 (potong ganda)
        $this->assertEquals(round($stockBeforeCorrection + 1, 2), (float) $tahu->refresh()->current_stock);
        $this->assertEquals(4.0, (float) $legacyLine->refresh()->delivered_quantity);
        $this->assertEquals(60000.0, (float) $legacyDelivered->refresh()->total_sell_amount);

        // Riwayat koreksi menyertakan nama aktor untuk Admin dan kosong untuk Gudang
        $this->actingAs($admin)->get(route('supply-orders.show', $legacyDelivered))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('corrections.0.actor_name', $superAdmin->name)
                ->where('corrections.0.reason', 'Koreksi nota lama dari 5 ke 4 kg')
            );
        $this->actingAs($gudang)->get(route('supply-orders.show', $legacyDelivered))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('corrections', 0));
    }
}
