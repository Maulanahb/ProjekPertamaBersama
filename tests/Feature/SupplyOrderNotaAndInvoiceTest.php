<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SupplyOrderNotaAndInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_fulfillment_requires_confirmation_and_each_order_item_exactly_once(): void
    {
        $this->actingAs(User::factory()->admin()->create());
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
            $this->post($fulfill, ['status' => 'delivered', 'items' => [$first, $second]])->assertSessionHas('error');
            $this->assertSame($status, $order->refresh()->status);
        }
        $this->post($confirm)->assertSessionHas('warning');
        $this->assertNull($order->refresh()->nota_number);
        $order->update(['status' => 'pending']);
        $this->post($confirm)->assertSessionHas('success');
        $this->post($confirm)->assertSessionHas('warning');
        $this->post($fulfill, ['status' => 'delivered', 'items' => [$first, $first]])->assertSessionHasErrors('items.0.id');
        foreach ([[$first], [$first, ['id' => 9999, 'delivered_quantity' => 1]]] as $items) {
            $this->post($fulfill, ['status' => 'delivered', 'items' => $items])->assertSessionHas('error');
        }

        $this->assertSame('confirmed', $order->refresh()->status);
        $this->assertSame(0, $order->items()->whereNotNull('delivered_quantity')->count());
        $this->assertEquals(50, $ingredient->refresh()->current_stock);
        $this->post($fulfill, ['status' => 'delivered', 'items' => [$second, $first]])->assertSessionHas('success');
        $this->assertEquals(45, $ingredient->refresh()->current_stock);
    }

    public function test_invoice_rejects_invalid_months_and_preserves_first_payment_time(): void
    {
        $this->actingAs(User::factory()->admin()->create());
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

        // 2. Gudang melihat halaman detail order: TIDAK boleh ada unit_cost_price / total_cost_amount / margin
        $this->actingAs($gudang)
            ->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SupplyOrders/Show')
                ->where('canViewFinancials', false)
                ->missing('order.total_cost_amount')
                ->missing('order.items.0.unit_cost_price')
            );

        $this->actingAs($admin)->post(route('revisions.store', $order), ['message' => 'RS menyetujui tambahan 0,2 kg', 'version' => 1, 'changes' => [['line' => $item->id, 'action' => 'add', 'quantity' => 0.2]]])->assertSessionHasNoErrors();
        $this->post("/supply-orders/{$order->id}/revisions/1/approve")->assertSessionHasNoErrors();

        // 3. Gudang input timbang aktual (10.2 kg) & tandai terkirim -> subtotal ikut qty aktual
        $this->actingAs($gudang)
            ->post(route('supply-orders.fulfill', $order), [
                'status' => 'delivered',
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
        $admin = User::factory()->admin()->create();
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

        $this->actingAs($gudang)
            ->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SupplyOrders/Show')
                ->where('canViewFinancials', false)
                ->missing('order.monthly_invoice_id')
                ->missing('order.invoice_number')
                ->missing('order.items.0.po_unit_price')
                ->missing('order.items.0.has_price_discrepancy')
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
                ->where('receipt.details.0.unit_price', null)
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
}
