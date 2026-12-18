<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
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

    public function test_po_confirms_to_nota_pdf_gudang_fulfills_without_seeing_cost_and_monthly_invoice_prevents_duplicates(): void
    {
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
}
