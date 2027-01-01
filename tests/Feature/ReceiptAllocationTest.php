<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\MaterialReceiptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiptAllocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_drafts_guard_retries_identical_files_and_distinct_manual_purchases(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $item = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $data = ['submission_id' => str_repeat('a', 32), 'receipt_date' => today()->toDateString(),
            'items' => [['ingredient_id' => $item->id, 'unit' => 'kg', 'good_quantity' => 2, 'unit_price' => 10000]]];
        $this->actingAs($admin)->post('/material-receipts', $data)->assertSessionHasNoErrors();
        $this->post('/material-receipts', $data)->assertSessionHasErrors('submission_id');
        $data['submission_id'] = str_repeat('b', 32);
        $this->actingAs(User::factory()->superAdmin()->create())->post('/material-receipts', $data)->assertSessionHasErrors('separate_purchase');
        $this->assertDatabaseCount('material_receipts', 1);
        $this->post('/material-receipts', $data + ['separate_purchase' => true])->assertSessionHasNoErrors();
        $data['submission_id'] = str_repeat('c', 32);
        $this->post('/material-receipts', $data + ['evidence' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();
        $data['submission_id'] = str_repeat('d', 32);
        $this->post('/material-receipts', $data + ['evidence' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')])->assertSessionHasErrors('evidence');
        $this->assertDatabaseCount('material_receipts', 3);
        $this->assertDatabaseCount('operational_evidence', 1);
    }

    public function test_manual_receipt_requires_explicit_difference_review_and_keeps_purchase_prices_private(): void
    {
        Storage::fake('local');
        $admin = User::factory()->superAdmin()->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true]);
        $payload = ['shop' => 'Pasar A', 'purchase_date' => today()->toDateString(), 'receipt_date' => today()->toDateString(), 'invoice_total' => 19000, 'items' => [['ingredient_id' => $rice->id, 'unit' => 'kg', 'bought' => 2, 'good_quantity' => 2, 'unit_price' => 10000, 'written' => 20000]]];
        $this->actingAs($admin)->post('/material-receipts', $payload)->assertSessionHasErrors('invoice_total');
        $this->assertDatabaseCount('material_receipts', 0);
        $this->post('/material-receipts', $payload + ['checked_difference' => true, 'evidence' => UploadedFile::fake()->create('nota.pdf', 30, 'application/pdf')])->assertSessionHasNoErrors();
        $receipt = MaterialReceipt::sole();
        $proof = DB::table('operational_evidence')->where('kind', 'receipt')->sole();
        $this->assertEquals($receipt->id, $proof->record_id);
        $this->get(route('operational-evidence.download', $proof->id))->assertDownload();
        $this->assertTrue($receipt->purchase_review['difference']);
        $this->assertEquals(10000, $receipt->details()->sole()->unit_price);
        $this->actingAs(User::factory()->gudang()->create())->get(route('material-receipts.show', $receipt))->assertInertia(fn ($p) => $p->where('purchaseReview', null));
    }

    public function test_receipt_extraction_is_admin_only_and_never_writes_stock(): void
    {
        config(['services.gemini.api_key' => 'test']);
        $file = UploadedFile::fake()->create('nota.pdf', 30, 'application/pdf');
        $url = '/material-receipts/interpret';
        $this->actingAs(User::factory()->admin()->create())->postJson($url, ['document' => $file])->assertForbidden();
        $this->actingAs(User::factory()->customer()->create())->postJson($url, ['document' => $file])->assertForbidden();
        $draft = ['total' => 150000, 'items' => [['name' => 'Beras', 'bought' => 10, 'price' => 15000, 'written' => 150000, 'unit' => 'kg']]];
        Http::fakeSequence()
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($draft)]]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($draft)]]]]]])
            ->push([], 503);
        $this->actingAs(User::factory()->superAdmin()->create())->postJson($url, ['document' => $file])
            ->assertOk()
            ->assertJsonPath('total', 150000)
            ->assertJsonPath('items.0.price', 15000);

        $gudangRes = $this->actingAs(User::factory()->gudang()->create())->postJson($url, ['document' => $file])
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Beras')
            ->assertJsonPath('items.0.bought', 10);
        $this->assertArrayNotHasKey('total', $gudangRes->json());
        $this->assertArrayNotHasKey('price', $gudangRes->json('items.0'));
        $this->assertArrayNotHasKey('written', $gudangRes->json('items.0'));

        $this->actingAs(User::factory()->superAdmin()->create())->postJson($url, ['document' => $file])->assertUnprocessable();
        $this->assertDatabaseCount('material_receipts', 0);
    }

    public function test_confirmed_receipt_can_only_cover_open_lines_once_and_never_duplicates_stock(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $warehouse = User::factory()->gudang()->create();
        $customer = User::factory()->customer(Customer::factory()->create()->id)->create();
        $rice = Ingredient::factory()->create(['unit' => 'kg', 'is_active' => true, 'current_stock' => 0]);
        $this->publishTestPrices([$rice->id => 12000]);
        foreach ([today(), today()->addDay()] as $day) {
            $this->createPendingOrder($customer, $rice, 8, $day->toDateString());
        }
        SupplyOrder::query()->update(['status' => 'confirmed']);
        $service = app(MaterialReceiptService::class);
        $receipt = $service->createDraft(['receipt_date' => today()->toDateString(), 'shop' => 'Pasar A', 'items' => [['ingredient_id' => $rice->id, 'unit' => 'kg', 'bought' => 12, 'good_quantity' => 10, 'damaged_quantity' => 1, 'unit_price' => 9000]]], $admin);
        $this->assertEquals(1, $receipt->purchase_review['rows'][0]['short']);
        $this->assertSame('Pasar A', $receipt->supplier_name_snapshot);
        $service->confirmReceipt($receipt, $warehouse);
        $this->actingAs($warehouse)->get('/shopping-list')->assertInertia(fn ($page) => $page->has('sources', 0));
        $this->post('/shopping-list/allocate')->assertForbidden();
        $this->actingAs($admin)->get('/shopping-list?all=1')->assertInertia(fn ($page) => $page->has('sources', 1)->where('sources.0.remaining', 10));
        [$one,$two] = SupplyOrder::orderBy('id')->get();
        $payload = ['detail' => $receipt->details()->where('condition', 'baik')->sole()->id, 'remaining' => 10, 'rows' => [
            ['order' => $one->id, 'id' => $one->items()->sole()->id, 'open' => 8, 'qty' => 2],
            ['order' => $two->id, 'id' => $two->items()->sole()->id, 'open' => 8, 'qty' => 8],
        ]];
        $this->post('/shopping-list/allocate', $payload)->assertSessionHasErrors('allocation');
        $this->assertDatabaseCount('receipt_allocations', 0);
        $payload['rows'][0]['qty'] = 8;
        $payload['rows'][1]['qty'] = 2;
        $this->post('/shopping-list/allocate', $payload)->assertSessionHasNoErrors();
        $this->post('/shopping-list/allocate', $payload)->assertSessionHasErrors('allocation');
        $this->assertEquals(10, $rice->refresh()->current_stock);
        $this->assertEquals(2, $two->items()->sole()->reserved_quantity);
        $this->post("/supply-orders/{$one->id}/cancel", ['reason' => 'RS batal'])->assertSessionHas('success');
        $this->get('/shopping-list?all=1')->assertInertia(fn ($page) => $page->where('sources.0.remaining', 8));
    }
}
