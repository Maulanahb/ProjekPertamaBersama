<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentWebSignaturePrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_nota_harian_web_print_renders_interactive_signature_canvas_and_enforces_role_isolation(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();

        $rsA = Customer::factory()->create(['name' => 'RS Hermina Pasuruan', 'nota_code' => 'HPSN', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Hermina Badung Bali', 'nota_code' => 'HBBD', 'is_active' => true]);
        $custA = User::factory()->customer($rsA->id)->create();
        $custB = User::factory()->customer($rsB->id)->create();

        $ingredient = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'is_active' => true]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'PO-011226-HPSN',
            'nota_number' => '011226-HPSN',
            'customer_id' => $rsA->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-20',
            'delivery_date' => '2026-12-21',
            'delivered_at' => '2026-12-21 08:30:00',
            'status' => 'delivered',
            'total_sell_amount' => 425000,
            'total_cost_amount' => 340000,
            'notes' => 'CATATAN INTERNAL PENGIRIMAN',
            'created_by' => $superAdmin->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => 'Ayam Fillet',
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 42500,
            'subtotal_sell' => 425000,
            'unit_cost_snapshot' => 34000,
            'subtotal_cost' => 340000,
            'notes' => 'CATATAN BARIS INTERNAL',
        ]);

        // Guest dialihkan ke login
        $this->get(route('supply-orders.nota-print', $order))->assertRedirect(route('login'));

        // Super Admin & Admin melihat harga, kanvas tanda tangan Pak Iwan + RS
        foreach ([$superAdmin, $admin] as $actor) {
            $res = $this->actingAs($actor)->get(route('supply-orders.nota-print', $order));
            $res->assertOk();
            $res->assertSee('digitalSignatureApp', false);
            $res->assertSee('signatureCanvas', false);
            $res->assertSee('Pak Iwan');
            $res->assertSee('RS Hermina Pasuruan');
            $res->assertSee('Ttd Pak Iwan');
            $res->assertSee('Ttd Rumah Sakit');
            $res->assertSee('Rp 425.000');
            $res->assertSee('CATATAN INTERNAL PENGIRIMAN');
        }

        // Gudang: boleh cetak Surat Jalan interaktif tetapi 100% bebas harga jual/kontrak
        $gudangRes = $this->actingAs($gudang)->get(route('supply-orders.nota-print', $order));
        $gudangRes->assertOk();
        $gudangRes->assertSee('SURAT JALAN / PACKING LIST GUDANG');
        $gudangRes->assertSee('signatureCanvas', false);
        $gudangRes->assertDontSee('Harga Kontrak');
        $gudangRes->assertDontSee('TOTAL NOTA');
        $gudangRes->assertDontSee('42.500');
        $gudangRes->assertDontSee('425.000');

        // Customer pemilik RS melihat nota tanpa catatan internal; Customer RS lain ditolak 403
        $custARes = $this->actingAs($custA)->get(route('supply-orders.nota-print', $order));
        $custARes->assertOk();
        $custARes->assertSee('Pak Iwan');
        $custARes->assertSee('RS Hermina Pasuruan');
        $custARes->assertDontSee('CATATAN INTERNAL PENGIRIMAN');
        $custARes->assertDontSee('CATATAN BARIS INTERNAL');

        $this->actingAs($custB)->get(route('supply-orders.nota-print', $order))->assertForbidden();
    }

    public function test_invoice_bulanan_web_print_renders_interactive_signature_canvas_and_enforces_role_isolation(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();

        $rsA = Customer::factory()->create(['name' => 'RS Hermina Kepanjen Malang', 'nota_code' => 'HKPN', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Hermina Badung Bali', 'nota_code' => 'HBBD', 'is_active' => true]);
        $custA = User::factory()->customer($rsA->id)->create();
        $custB = User::factory()->customer($rsB->id)->create();

        $ingredient = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'is_active' => true]);

        $issuedInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0099',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-28',
            'due_date' => '2027-01-27',
            'payment_term_days' => 30,
            'nota_count' => 1,
            'total_amount' => 220000,
            'adjustment_amount' => 0,
            'status' => 'issued',
            'notes' => 'CATATAN RAHASIA ADMIN INVOICE',
            'created_by' => $superAdmin->id,
        ]);

        $draftInvoice = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-0100',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-29',
            'due_date' => '2027-01-28',
            'payment_term_days' => 30,
            'nota_count' => 0,
            'total_amount' => 0,
            'adjustment_amount' => 0,
            'status' => 'draft',
            'created_by' => $superAdmin->id,
        ]);

        $order = SupplyOrder::query()->create([
            'order_number' => 'PO-021226-HKPN',
            'nota_number' => '021226-HKPN',
            'customer_id' => $rsA->id,
            'monthly_invoice_id' => $issuedInvoice->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-20',
            'delivery_date' => '2026-12-21',
            'delivered_at' => '2026-12-21 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 220000,
            'total_cost_amount' => 180000,
            'created_by' => $superAdmin->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => 'Wortel',
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 22000,
            'subtotal_sell' => 220000,
            'unit_cost_snapshot' => 18000,
            'subtotal_cost' => 180000,
        ]);

        // Guest dialihkan ke login
        $this->get(route('monthly-invoices.print', $issuedInvoice))->assertRedirect(route('login'));
        $this->get(route('monthly-invoices.export.invoice-print', ['customer_id' => $rsA->id, 'billing_period' => '2026-12']))
            ->assertRedirect(route('login'));

        // Super Admin & Admin dapat membuka cetak web interaktif single & periode
        foreach ([$superAdmin, $admin] as $actor) {
            $single = $this->actingAs($actor)->get(route('monthly-invoices.print', $issuedInvoice));
            $single->assertOk();
            $single->assertSee('digitalSignatureApp', false);
            $single->assertSee('signatureCanvas', false);
            $single->assertSee('Pak Iwan');
            $single->assertSee('RS Hermina Kepanjen Malang');
            $single->assertSee('220.000,00');
            $single->assertDontSee('CATATAN RAHASIA ADMIN INVOICE');

            $period = $this->actingAs($actor)->get(route('monthly-invoices.export.invoice-print', [
                'customer_id' => $rsA->id,
                'billing_period' => '2026-12',
            ]));
            $period->assertOk();
            $period->assertSee('digitalSignatureApp', false);
            $period->assertSee('signatureCanvas', false);
            $period->assertSee('Pak Iwan');
            $period->assertSee('RS Hermina Kepanjen Malang');
            $period->assertSee('021226-HKPN');
            $period->assertDontSee('CATATAN RAHASIA ADMIN INVOICE');
        }

        // Gudang dilarang mengakses cetak invoice bulanan
        $this->actingAs($gudang)->get(route('monthly-invoices.print', $issuedInvoice))->assertForbidden();
        $this->actingAs($gudang)->get(route('monthly-invoices.export.invoice-print', [
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
        ]))->assertForbidden();

        // Customer hanya boleh cetak invoice final miliknya sendiri
        $this->actingAs($custA)->get(route('monthly-invoices.print', $issuedInvoice))
            ->assertOk()
            ->assertSee('Pak Iwan')
            ->assertSee('RS Hermina Kepanjen Malang');
        $this->actingAs($custA)->get(route('monthly-invoices.print', $draftInvoice))->assertForbidden();
        $this->actingAs($custB)->get(route('monthly-invoices.print', $issuedInvoice))->assertForbidden();
        $this->actingAs($custA)->get(route('monthly-invoices.export.invoice-print', [
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
        ]))->assertForbidden();
    }
}
