<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerItemAlias;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\OrderIntakeApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderIntakeFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_gemini_fills_a_manual_draft_only_once_and_keeps_admin_fields(): void
    {
        config([
            'services.ai.provider' => 'gemini',
            'services.gemini.api_key' => 'fake',
            'services.orcarouter.api_key' => '',
        ]);
        Http::fakeSequence()->push(['candidates' => []])->push(['candidates' => [['content' => ['parts' => [['text' => json_encode([
            'external_po_number' => 'PO-OTHER', 'order_date' => '2026-12-20', 'items' => [['raw_name' => 'Sawi', 'quantity' => 3, 'unit' => 'kg']],
        ])]]]]]]);
        $customer = Customer::factory()->create();
        $this->actingAs(User::factory()->admin()->create())->post(route('order-intakes.store'), [
            'customer_id' => $customer->id, 'source_type' => 'manual', 'external_po_number' => 'PO-123',
        ]);
        $draft = OrderIntake::sole();
        $url = route('order-intakes.gemini', $draft);
        $data = ['raw_text' => 'Sawi 3 kg'];
        $this->post($url, $data)->assertSessionHasErrors('raw_text');
        $this->assertNull($draft->refresh()->raw_text);
        $this->post($url, $data)->assertRedirect(route('order-intakes.review', $draft));
        $this->assertSame('PO-123', $draft->refresh()->external_po_number);
        $this->assertSame('Sawi 3 kg', $draft->raw_text);
        $this->assertSame('Sawi', $draft->parsed_payload['items'][0]['raw_name']);
        $this->assertSame('needs_review', $draft->status);
        $this->post($url, $data)->assertStatus(409);
        Http::assertSentCount(2);
        $this->assertDatabaseCount('supply_orders', 0);
    }

    public function test_manual_intake_uses_creation_date_but_still_requires_delivery_and_mapping(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $this->actingAs($admin)->post(route('order-intakes.store'), ['customer_id' => $customer->id, 'source_type' => 'manual'])->assertSessionHasNoErrors();
        $draft = OrderIntake::sole();
        $this->assertNull($draft->delivery_date);
        $this->travel(1)->day();
        $this->get(route('order-intakes.review', $draft))->assertInertia(fn ($page) => $page->where('intake.order_date', $draft->created_at->toDateString()));
        $this->post(route('order-intakes.approve', $draft), ['delivery_date' => '2027-01-02', 'items' => [['raw_name' => 'Ayam', 'quantity' => 2, 'unit' => 'kg']]])->assertSessionDoesntHaveErrors('order_date')->assertSessionHasErrors('items.0.ingredient_id');
        $this->assertDatabaseCount('supply_orders', 0);
    }

    public function test_admin_can_intake_csv_detect_duplicates_learn_alias_and_approve_into_unified_supply_order(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $rs = Customer::query()->create([
            'name' => 'RSUD Bangil Pasuruan',
            'email' => 'logistik@rspasuruan.test',
            'city' => 'Pasuruan',
            'is_active' => true,
        ]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 40,
            'standard_price' => 35500,
            'average_unit_cost' => 35500,
            'inventory_value' => 1420000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        $sawi = Ingredient::query()->create([
            'name' => 'sawi hijau',
            'category' => 'Sayur & Buah',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 20,
            'standard_price' => 18500,
            'average_unit_cost' => 18500,
            'inventory_value' => 370000,
            'selling_price' => 23500,
            'is_active' => true,
        ]);

        $this->publishTestPrices([$ayam->id => 42500, $sawi->id => 23500]);
        $csvContent = "Nama Barang,Qty,Satuan,Harga PO\nDaging Ayam Dada,12.5,KG,42500\nSawi Hijau,4,kg,16500\n";
        $file1 = UploadedFile::fake()->createWithContent('po-pasuruan.csv', $csvContent);

        // 1. Upload pertama -> masuk staging needs_review
        $response = $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'csv',
            'delivery_date' => now()->addDay()->toDateString(),
            'external_po_number' => 'PO/RSB/100',
            'file' => $file1,
        ]);

        $intake = OrderIntake::query()->latest('id')->first();
        $this->assertNotNull($intake);
        $response->assertRedirect(route('order-intakes.review', $intake));
        $this->assertSame('needs_review', $intake->status);
        $this->assertFalse($intake->is_duplicate);

        // 2. Upload file identik kedua -> terdeteksi is_duplicate = true
        $file2 = UploadedFile::fake()->createWithContent('po-pasuruan-copy.csv', $csvContent);
        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'csv',
            'delivery_date' => now()->addDay()->toDateString(),
            'external_po_number' => 'PO/RSB/100',
            'file' => $file2,
        ])->assertRedirect();

        $duplicateIntake = OrderIntake::query()->latest('id')->first();
        $this->assertNotNull($duplicateIntake);
        $this->assertTrue($duplicateIntake->is_duplicate);
        $this->get(route('order-intakes.review', $duplicateIntake))
            ->assertInertia(fn ($page) => $page->where('intake.previous_url', route('order-intakes.review', $intake)));
        $this->post(route('order-intakes.approve', $intake), [
            'order_date' => today()->toDateString(), 'delivery_date' => today()->toDateString(),
            'items' => [['ingredient_id' => $ayam->id, 'raw_name' => 'Ayam', 'quantity' => 5, 'unit' => 'liter']],
        ])->assertSessionHasErrors('items');
        $this->assertDatabaseCount('supply_orders', 0);

        // 3. Approve intake pertama + simpan alias "Daging Ayam Dada" -> ayam dada/paha
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'external_po_number' => 'PO/RSB/100',
            'delivery_date' => now()->addDay()->toDateString(),
            'order_date' => today()->toDateString(),
            'notes' => 'Disetujui dari layar review split-screen',
            'items' => [
                [
                    'raw_name' => 'Daging Ayam Dada',
                    'ingredient_id' => $ayam->id,
                    'unit' => 'kg',
                    'quantity' => 12.5,
                    'po_unit_price' => 42500,
                    'unit_sell_price' => 42500,
                    'save_alias' => true,
                    'notes' => null,
                ],
                [
                    'raw_name' => 'Sawi Hijau',
                    'ingredient_id' => $sawi->id,
                    'unit' => 'kg',
                    'quantity' => 4,
                    'po_unit_price' => 16500,
                    'unit_sell_price' => 23500,
                    'save_alias' => false,
                    'notes' => 'Selisih harga PO lama',
                ],
            ],
        ])->assertRedirect();

        $intake->refresh();
        $this->assertSame('approved', $intake->status);
        $this->assertNotNull($intake->supply_order_id);

        // Alias tersimpan permanen di kamus RS ini
        $this->assertDatabaseHas('customer_item_aliases', [
            'customer_id' => $rs->id,
            'normalized_alias' => CustomerItemAlias::normalize('Daging Ayam Dada'),
            'ingredient_id' => $ayam->id,
        ]);

        // Supply Order resmi terbentuk dengan qty desimal & dual-price snapshot
        $order = SupplyOrder::with('items')->findOrFail($intake->supply_order_id);
        $this->assertSame('confirmed', $order->status);
        $this->assertNotNull($order->nota_number);
        $this->assertEquals((12.5 * 42500) + (4 * 23500), (float) $order->total_sell_amount);
        $this->assertEquals((12.5 * 35500) + (4 * 18500), (float) $order->total_cost_amount);
        $this->assertTrue((bool) $order->items->firstWhere('ingredient_id', $sawi->id)->has_price_discrepancy);
    }

    public function test_approval_requires_positive_quantity_and_matching_catalog_and_contract_units(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 2));
        $admin = User::factory()->admin()->create();
        $intake = OrderIntake::query()->create([
            'customer_id' => Customer::factory()->create()->id,
            'source_type' => 'text', 'status' => 'needs_review',
        ]);
        $sawi = Ingredient::factory()->create(['name' => 'Sawi', 'unit' => 'ikat', 'is_active' => true]);
        $tahu = Ingredient::factory()->create(['name' => 'Tahu', 'unit' => 'pcs', 'is_active' => true]);
        $this->publishTestPrices([$sawi->id => 5000, $tahu->id => 1500]);
        $url = route('order-intakes.approve', $intake);
        $dates = ['order_date' => '2027-01-02', 'delivery_date' => '2027-01-03'];
        $row = ['ingredient_id' => $sawi->id, 'raw_name' => 'Sawi', 'quantity' => 1.035, 'unit' => 'ikat'];

        $this->actingAs($admin);
        foreach (['satuan-X', 'kg'] as $unit) {
            $this->post($url, $dates + ['items' => [['unit' => $unit] + $row]])->assertSessionHasErrors('items');
        }
        foreach ([0, -2] as $quantity) {
            $this->post($url, $dates + ['items' => [['quantity' => $quantity] + $row]])->assertSessionHasErrors('items.0.quantity');
        }
        $sawi->update(['unit' => 'kg']);
        $this->post($url, $dates + ['items' => [['unit' => 'kg'] + $row]])->assertSessionHasErrors('items');
        $sawi->update(['unit' => 'ikat']);
        try {
            app(OrderIntakeApprovalService::class)->approve($intake, $dates + ['items' => [
                ['ingredient_id' => $tahu->id, 'raw_name' => 'Tahu', 'unit' => '', 'quantity' => 2],
            ]], $admin);
            $this->fail('An empty unit cannot default to pcs during approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        $this->assertDatabaseCount('supply_orders', 0);
        $this->assertSame('needs_review', $intake->refresh()->status);

        $this->post($url, $dates + ['items' => [$row]])->assertRedirect()->assertSessionHasNoErrors();
        $order = SupplyOrder::sole();
        $this->assertSame('ikat', $order->items()->sole()->unit);
        $this->assertSame(5175.0, (float) $order->total_sell_amount);
    }

    public function test_approval_checks_the_persisted_status_even_if_the_intake_was_loaded_before_rejection(): void
    {
        $admin = User::factory()->admin()->create();
        $intake = OrderIntake::query()->create([
            'customer_id' => Customer::factory()->create()->id,
            'source_type' => 'text', 'status' => 'needs_review',
        ]);
        $this->actingAs($admin)->post(route('order-intakes.reject', $intake))->assertSessionHas('info');

        $this->expectException(ValidationException::class);
        app(OrderIntakeApprovalService::class)->approve($intake, [
            'delivery_date' => today()->toDateString(),
            'items' => [['raw_name' => 'Beras', 'unit' => 'kg', 'quantity' => 1]],
        ], $admin);
    }

    public function test_rejected_intake_cannot_be_approved_or_rejected_again(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $intake = OrderIntake::query()->create([
            'customer_id' => Customer::factory()->create()->id,
            'source_type' => 'text', 'status' => 'needs_review',
        ]);

        $this->post(route('order-intakes.reject', $intake), ['notes' => 'Duplikat'])->assertSessionHas('info');
        $this->post(route('order-intakes.reject', $intake), ['notes' => 'Ubah'])->assertSessionHas('warning');
        $this->post(route('order-intakes.approve', $intake), [
            'delivery_date' => now()->toDateString(),
            'items' => [['raw_name' => 'Beras', 'unit' => 'kg', 'quantity' => 1]],
        ])->assertSessionHasErrors('status');

        $this->assertSame('rejected', $intake->refresh()->status);
        $this->assertSame('Duplikat', $intake->notes);
        $this->assertDatabaseCount('supply_orders', 0);
    }

    public function test_demo_preset_is_hidden_and_blocked_when_flag_disabled(): void
    {
        config()->set('services.ptmas.demo_presets_enabled', false);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)
            ->get(route('order-intakes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderIntakes/Index')
                ->where('demoPresetsEnabled', false)
            );

        $this->actingAs($admin)
            ->post(route('order-intakes.demo-preset'), ['preset' => 'pdf_pasuruan'])
            ->assertForbidden();
    }

    public function test_admin_can_load_demo_preset_for_four_hospital_formats_without_api_key(): void
    {
        config()->set('services.gemini.api_key', '');
        config()->set('services.ptmas.demo_presets_enabled', true);
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Customer::query()->create(['name' => 'RSUD Bangil Pasuruan', 'email' => 'logistik@rspasuruan.test', 'city' => 'Pasuruan', 'is_active' => true]);
        Ingredient::query()->create(['name' => 'ayam dada/paha', 'category' => 'Hewani & Frozen', 'unit' => 'kg', 'minimum_stock' => 5, 'current_stock' => 20, 'standard_price' => 35000, 'selling_price' => 42500, 'is_active' => true]);

        $response = $this->actingAs($admin)->post(route('order-intakes.demo-preset'), [
            'preset' => 'pdf_pasuruan',
        ]);

        $intake = OrderIntake::query()->latest('id')->first();
        $this->assertNotNull($intake);
        $this->assertSame('pdf', $intake->source_type);
        $this->assertStringStartsWith('PO/RSB/', (string) $intake->external_po_number);
        $this->assertNotEmpty($intake->parsed_payload['items'] ?? []);
        $response->assertRedirect(route('order-intakes.review', $intake));

        // Preset untuk kota tanpa RS aktif harus ditolak, bukan dipasang ke RS kota lain
        $this->actingAs($admin)->post(route('order-intakes.demo-preset'), [
            'preset' => 'image_malang',
        ])->assertRedirect(route('order-intakes.index'))->assertSessionHas('error');
        $this->assertSame(1, OrderIntake::query()->count());
    }
}
