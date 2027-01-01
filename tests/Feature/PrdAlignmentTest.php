<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrdAlignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_selection_evidence_and_delivery_controls(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $warehouse = User::factory()->gudang()->create();
        $customer = User::factory()->customer(Customer::factory()->create()->id)->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true, 'current_stock' => 50]);
        $this->publishTestPrices([$rice->id => 12000]);
        $this->createPendingOrder($customer, $rice, 20, today()->toDateString());
        $order = SupplyOrder::sole();
        $line = $order->items()->sole();
        $order->update(['status' => 'confirmed']);
        $this->post("/supply-orders/{$order->id}/revisions", ['version' => 1, 'message' => 'Kurangi 2 kg', 'changes' => [['line' => $line->id, 'action' => 'subtract', 'quantity' => 2]], 'evidence' => UploadedFile::fake()->create('revisi.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $proof = DB::table('operational_evidence')->sole();
        Storage::disk('local')->assertExists($proof->path);
        $url = "/operational-evidence/{$proof->id}";
        $this->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertDownload();
        $this->post("/supply-orders/{$order->id}/revisions/1/reject", ['reason' => 'RS membatalkan revisi'])->assertSessionHasNoErrors();
        $this->post('/shopping-list/selection', ['scope' => [$order->id], 'selected' => []])->assertSessionHasNoErrors();
        $this->actingAs($warehouse)->get('/shopping-list')->assertInertia(fn ($p) => $p->where('rows.0.selected', false));
        $this->get($url)->assertForbidden();
        $operationalAdmin = User::factory()->admin()->create();
        $this->actingAs($operationalAdmin)->post('/shopping-list/selection', ['scope' => [$order->id], 'selected' => []])->assertForbidden();
        $this->actingAs($warehouse);
        $url = "/supply-orders/{$order->id}/fulfill";
        // Stok tidak cukup (>50) tetap ditolak
        $payload = ['version' => 1, 'status' => 'delivered', 'weight_confirmed' => true, 'items' => [['id' => $line->id, 'delivered_quantity' => 55]]];
        $this->post($url, $payload)->assertSessionHas('error');
        $this->assertEquals(50, $rice->refresh()->current_stock);
        // Penyesuaian tambah di atas PO (20 -> 21.5 kg) diperbolehkan selama stok cukup & dihitung proporsional
        $payload['items'][0]['delivered_quantity'] = 21.5;
        $this->post($url, $payload)->assertSessionHas('success');
        $this->assertEquals(28.5, $rice->refresh()->current_stock);
        $this->assertEquals(258000.0, (float) $line->refresh()->subtotal_sell);
        // Koreksi pasca delivered tetap khusus Admin dengan alasan & mendukung desimal 0.5 (setengah harga)
        $payload['items'][0]['delivered_quantity'] = 0.5;
        $this->post($url, $payload)->assertForbidden();
        $this->actingAs($admin)->post($url, $payload)->assertSessionHas('error');
        $this->post($url, $payload + ['reason' => 'Timbang ulang 0,5 kg'])->assertSessionHas('success');
        $this->assertDatabaseHas('delivery_corrections', ['actor_id' => $admin->id, 'reason' => 'Timbang ulang 0,5 kg']);
        $this->assertEquals(49.5, $rice->refresh()->current_stock);
        $this->assertEquals(6000.0, (float) $line->refresh()->subtotal_sell);
        $this->assertEquals(6000.0, (float) $order->refresh()->total_sell_amount);

        // Laporan Pengiriman & Nota RS: Admin melihat subtotal proporsional, Gudang bebas harga
        $this->actingAs($admin)->get(route('reports.supply-orders'))->assertOk()->assertSee('Rp 6.000');
        $this->actingAs($warehouse)->get(route('reports.supply-orders'))->assertOk()->assertDontSee('Rp 6.000');
    }
}
