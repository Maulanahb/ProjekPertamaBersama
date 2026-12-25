<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HospitalSupplyCycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_csv_orders_keep_contract_prices_and_reconcile_stock_invoices_and_later_payments(): void
    {
        Storage::fake('local');
        $this->travelTo('2027-01-08 08:00:00');
        $admin = User::factory()->admin()->create();
        $warehouse = User::factory()->gudang()->create();
        $chicken = Ingredient::factory()->create([
            'name' => 'Ayam', 'unit' => 'kg', 'is_active' => true,
            'current_stock' => 0, 'inventory_value' => 0, 'standard_price' => 33000,
        ]);

        $this->actingAs($admin);
        foreach ([['01', '07', 42500], ['08', '31', 44000]] as [$start, $end, $price]) {
            $this->post('/admin/price-periods', [
                'starts_on' => '2027-01-'.$start, 'ends_on' => '2027-01-'.$end, 'prices' => [$chicken->id => $price],
            ])->assertSessionHasNoErrors();
            $periodId = DB::table('price_periods')->where('starts_on', '2027-01-'.$start)->sole()->id;
            $this->post("/admin/price-periods/{$periodId}/publish")->assertSessionHasNoErrors();
        }

        $orders = [];
        foreach ([['A', '07', 20, 42500], ['B', '08', 12, 44000]] as [$code, $day, $qty, $price]) {
            $this->travelTo('2027-01-'.$day.' 08:00:00');
            $hospital = Customer::factory()->create(['name' => 'RS '.$code, 'is_active' => true]);
            $csv = "Nama Barang,Qty,Satuan,Harga PO\nAyam,{$qty},kg,{$price}\n";
            $this->post(route('order-intakes.store'), [
                'customer_id' => $hospital->id, 'source_type' => 'csv', 'delivery_date' => '2027-01-09',
                'external_po_number' => 'PO-'.$code, 'file' => UploadedFile::fake()->createWithContent("po-{$code}.csv", $csv),
            ])->assertSessionHasNoErrors();
            $intake = OrderIntake::where('customer_id', $hospital->id)->sole();
            $this->travelTo('2027-01-08 09:00:00');
            $this->assertSame($csv, Storage::disk('local')->get($intake->file_path));
            $parsed = $intake->parsed_payload['items'][0];
            $this->assertSame('Ayam', $parsed['raw_name']);
            $this->assertEquals($qty, $parsed['quantity']);
            $this->assertEquals($price, $parsed['po_unit_price']);
            $this->post(route('order-intakes.approve', $intake), [
                'order_date' => '2027-01-08', 'delivery_date' => '2027-01-09', 'external_po_number' => 'PO-'.$code,
                'items' => [['ingredient_id' => $chicken->id] + $parsed],
            ])->assertSessionHasNoErrors();
            $orders[$code] = SupplyOrder::where('intake_id', $intake->id)->sole();
            $this->assertEquals($price, $orders[$code]->items()->sole()->unit_sell_price);
        }

        $second = $orders['B'];
        $path = "/supply-orders/{$second->id}/revisions";
        $this->post($path, [
            'version' => 1, 'message' => 'Kurangi ayam menjadi 10 kg',
            'changes' => [['line' => $second->items()->sole()->id, 'action' => 'set', 'quantity' => 10]],
        ])->assertSessionHasNoErrors();
        $revisionId = DB::table('order_revisions')->where('supply_order_id', $second->id)->sole()->id;
        $this->post("$path/$revisionId/approve")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(440000, $second->refresh()->total_sell_amount);
        $this->get(route('order-intakes.review', $second->intake_id))->assertInertia(fn (Assert $page) => $page
            ->where('matchedItems.0.ingredient_id', $chicken->id)
            ->where('matchedItems.0.quantity', 10)
            ->where('matchedItems.0.contract_price', 44000)
            ->where('periodPricing', false)
            ->missing('matchedItems.0.unit_cost_price'));

        $this->travelTo('2027-01-09 09:00:00');
        $this->actingAs($warehouse)->post(route('supply-orders.fulfill', $second), [
            'version' => 2, 'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $second->items()->sole()->id, 'delivered_quantity' => 10]],
        ])->assertSessionHas('error');
        $this->assertSame('confirmed', $second->refresh()->status);
        $this->assertEquals(0, $chicken->refresh()->current_stock);
        $this->actingAs($admin);
        $this->post(route('material-receipts.store'), [
            'shop' => 'Pasar', 'purchase_date' => '2027-01-09', 'receipt_date' => '2027-01-09',
            'invoice_total' => 1120000, 'items' => [[
                'ingredient_id' => $chicken->id, 'unit' => 'kg', 'bought' => 32,
                'good_quantity' => 30, 'damaged_quantity' => 1, 'unit_price' => 35000,
            ]],
        ])->assertSessionHasNoErrors();
        $receipt = MaterialReceipt::sole();
        $this->actingAs($warehouse)->post(route('material-receipts.confirm', $receipt))->assertSessionHasNoErrors();
        $this->assertEquals(30, $chicken->refresh()->current_stock);
        $allocation = ['detail' => $receipt->details()->where('condition', 'baik')->sole()->id, 'remaining' => 30];
        foreach ($orders as $order) {
            $line = $order->items()->sole();
            $allocation['rows'][] = ['order' => $order->id, 'id' => $line->id, 'open' => $line->quantity, 'qty' => $line->quantity];
        }
        $this->actingAs($admin)->post(route('shopping-list.allocate'), $allocation)->assertSessionHasNoErrors();
        $this->post(route('shopping-list.allocate'), $allocation)->assertSessionHasErrors('allocation');

        foreach ($orders as $order) {
            $line = $order->items()->sole();
            $this->actingAs($warehouse)->post(route('supply-orders.fulfill', $order), [
                'version' => $order->is($second) ? 2 : 1,
                'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $line->id, 'delivered_quantity' => $line->quantity]],
            ])->assertSessionHasNoErrors();
            $this->assertSame('delivered', $order->refresh()->status);
            $this->assertNotNull($order->nota_number);
        }
        $this->assertEquals(0, $chicken->refresh()->current_stock);
        $this->assertEquals(0, $chicken->inventory_value);

        $this->travelTo('2027-01-31 10:00:00');
        $this->actingAs($admin);
        foreach (['A' => 850000, 'B' => 440000] as $code => $amount) {
            $order = $orders[$code];
            $this->post(route('monthly-invoices.generate'), [
                'customer_id' => $order->customer_id, 'billing_period' => '2027-01',
            ])->assertSessionHasNoErrors();
            $invoice = MonthlyInvoice::where('customer_id', $order->customer_id)->sole();
            $this->post(route('monthly-invoices.refresh-draft', $invoice))->assertSessionHasNoErrors();
            $this->post(route('monthly-invoices.issue', $invoice), ['issue_date' => '2027-01-31'])->assertSessionHasNoErrors();
            $this->assertSame($invoice->id, $order->refresh()->monthly_invoice_id);
            $this->assertEquals($amount, $invoice->refresh()->total_amount);
            $this->assertSame(1, $invoice->nota_count);
            $this->post(route('monthly-invoices.mark-sent', $invoice))->assertSessionHas('success');
        }

        $this->travelTo('2027-02-12 12:00:00');
        foreach (MonthlyInvoice::all() as $invoice) {
            $this->post(route('monthly-invoices.mark-paid', $invoice), [
                'paid_date' => '2027-02-12', 'paid_amount' => $invoice->total_amount,
                'payment_reference' => 'TRF-'.$invoice->id, 'payment_proof' => UploadedFile::fake()->image('bukti.png'),
            ])->assertSessionHas('success');
            $this->assertSame(MonthlyInvoice::STATUS_PAID, $invoice->refresh()->status);
            Storage::disk('local')->assertExists($invoice->payment_proof_path);
        }

        $this->get('/admin/margin?period=2027-01')->assertInertia(fn (Assert $page) => $page
            ->where('timeReconciliation.period_purchases_total', 1120000)
            ->where('timeReconciliation.period_received_total', 1085000)
            ->where('timeReconciliation.period_purchase_difference', 35000)
            ->where('timeReconciliation.realized_revenue', 1290000)
            ->where('timeReconciliation.cash_in_total', 0)
            ->where('timeReconciliation.period_end_receivables_total', 1290000)
            ->where('ownerReport.business.estimated_cogs', 1050000)
            ->where('ownerReport.business.estimated_gross_profit', 240000)
            ->has('ownerReport.by_hospital', 2)
            ->has('ownerReport.by_item.0.physical_allocations', 2));
        $this->get('/admin/margin?period=2027-02')->assertInertia(fn (Assert $page) => $page
            ->where('timeReconciliation.realized_revenue', 0)
            ->where('timeReconciliation.cash_in_total', 1290000)
            ->where('timeReconciliation.period_end_receivables_total', 0));

        $chicken->update(['is_active' => false]);
        $this->get(route('order-intakes.review', $second->intake_id))->assertInertia(fn (Assert $page) => $page
            ->where('matchedItems.0.matched_name', $chicken->name)
            ->where('matchedItems.0.match_status', 'exact_master')
            ->where('catalog', fn ($catalog) => ! collect($catalog)->contains('id', $chicken->id)));
    }

    public function test_admin_sidebar_does_not_mark_delivered_orders_as_pending_and_nota_pdf_supports_download_mode(): void
    {
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $hospital = Customer::factory()->create(['phone' => '081234567890']);
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);

        $order = SupplyOrder::create([
            'order_number' => 'SO-SHARE-0001',
            'nota_number' => 'NT-SHARE-0001',
            'customer_id' => $hospital->id,
            'source_type' => 'manual',
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->toDateString(),
            'delivered_at' => now(),
            'status' => 'delivered',
            'total_sell_amount' => 425000,
            'total_cost_amount' => 340000,
            'created_by' => $admin->id,
        ]);
        $order->items()->create([
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 42500,
            'unit_cost_price' => 34000,
            'subtotal_sell' => 425000,
            'subtotal_cost' => 340000,
        ]);

        $this->actingAs($admin)
            ->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('navigation.isDropdownRole', true)
                ->where('navigation.groups', function ($groups): bool {
                    $allDropdown = collect($groups)->every(fn ($g) => (bool) ($g['isDropdown'] ?? false));
                    $labels = collect($groups)->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->values()->all();
                    $activeLabels = collect($groups)
                        ->flatMap(fn ($g) => $g['items'])
                        ->where('active', true)
                        ->pluck('label')
                        ->values()
                        ->all();

                    return $allDropdown && $labels === [
                        'Beranda & Margin',
                        'Beranda Gudang',
                        'PO Masuk',
                        'Daftar Belanja',
                        'Pembelian Vendor',
                        'Pembelian & Penerimaan',
                        'Kartu Stok',
                        'Pemasok',
                        'Antrean Timbang',
                        'Nota Harian',
                        'Invoice',
                        'Rumah Sakit (Klien)',
                        'Katalog Bahan (SKU)',
                        'Harga Jual',
                        'Kelola Akun',
                        'Pengajuan Akun',
                        'Reset Kata Sandi',
                        'Cetak Laporan',
                    ] && $activeLabels === ['Nota Harian'];
                })
                ->where('order.customer_phone', '081234567890')
            );

        $this->actingAs($gudang)
            ->get(route('supply-orders.show', $order))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewFinancials', false)
                ->where('order.customer_phone', '081234567890')
                ->missing('order.total_sell_amount')
            );

        $downloadResponse = $this->actingAs($admin)
            ->get(route('supply-orders.nota-pdf', ['supplyOrder' => $order, 'download' => 1]));
        $downloadResponse->assertOk();
        $this->assertStringContainsString('attachment;', (string) $downloadResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('NT-SHARE-0001.pdf', (string) $downloadResponse->headers->get('Content-Disposition'));

        $inlineResponse = $this->actingAs($admin)
            ->get(route('supply-orders.nota-pdf', $order));
        $inlineResponse->assertOk();
        $this->assertStringContainsString('inline;', (string) $inlineResponse->headers->get('Content-Disposition'));
    }
}
