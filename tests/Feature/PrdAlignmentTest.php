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
        $admin = User::factory()->admin()->create();
        $warehouse = User::factory()->gudang()->create();
        $customer = User::factory()->customer(Customer::factory()->create()->id)->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true, 'current_stock' => 50]);
        $this->publishTestPrices([$rice->id => 12000]);
        $this->actingAs($customer)->post(route('portal.orders.store-catalog'), ['delivery_date' => today()->toDateString(), 'items' => [['ingredient_id' => $rice->id, 'quantity' => 20]]])->assertSessionHasNoErrors();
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
        $this->post('/shopping-list/selection')->assertForbidden();
        $url = "/supply-orders/{$order->id}/fulfill";
        $payload = ['status' => 'delivered', 'items' => [['id' => $line->id, 'delivered_quantity' => 21]]];
        $this->post($url, $payload)->assertSessionHas('error');
        $this->assertEquals(50, $rice->refresh()->current_stock);
        $payload['items'][0]['delivered_quantity'] = 20;
        $this->post($url, $payload)->assertSessionHas('success');
        $payload['items'][0]['delivered_quantity'] = 19;
        $this->post($url, $payload)->assertForbidden();
        $this->actingAs($admin)->post($url, $payload)->assertSessionHas('error');
        $this->post($url, $payload + ['reason' => 'Timbang ulang'])->assertSessionHas('success');
        $this->assertDatabaseHas('delivery_corrections', ['actor_id' => $admin->id, 'reason' => 'Timbang ulang']);
        $this->assertEquals(31, $rice->refresh()->current_stock);
    }
}
