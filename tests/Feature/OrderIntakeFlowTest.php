<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerItemAlias;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Notifications\WorkflowHandoffNotification;
use App\Services\PtMas\OrderIntakeApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderIntakeFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_invalid_po_uploads_show_clear_messages_for_admin_and_customer(): void
    {
        $rs = Customer::factory()->create();
        foreach (['order-intakes.store' => User::factory()->admin()->create(), 'portal.orders.store-intake' => User::factory()->customer($rs->id)->create()] as $route => $user) {
            foreach (['empty.csv' => 'Berkas PO kosong.', 'wrong.docx' => 'Format berkas PO tidak didukung.'] as $name => $message) {
                $file = $name === 'empty.csv' ? UploadedFile::fake()->create($name, 0, 'text/csv') : UploadedFile::fake()->create($name, 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
                $this->actingAs($user)->post(route($route), [
                    'customer_id' => $rs->id, 'delivery_date' => today()->addDay()->toDateString(),
                    'source_type' => 'excel', 'file' => $file,
                ])->assertSessionHasErrors(['file' => $message]);
            }
        }
        $this->assertDatabaseCount('order_intakes', 0);
    }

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

    public function test_order_intakes_paginates_51_records_without_duplicates_and_preserves_filters(): void
    {
        $admin = User::factory()->admin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alpha', 'nota_code' => 'RSAL', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Beta', 'nota_code' => 'RSBT', 'is_active' => true]);

        $createdIds = [];
        for ($i = 1; $i <= 51; $i++) {
            $intake = OrderIntake::query()->create([
                'customer_id' => $i <= 30 ? $rsA->id : $rsB->id,
                'uploaded_by' => $admin->id,
                'source_type' => 'text',
                'external_po_number' => sprintf('PO-PAG-%03d', $i),
                'delivery_date' => now()->addDays($i % 7)->toDateString(),
                'status' => 'needs_review',
                'parsed_payload' => ['items' => [['raw_name' => 'Ayam', 'quantity' => 1, 'unit' => 'kg']]],
            ]);
            $createdIds[] = $intake->id;
        }

        // Pagination langsung 10 baris/halaman (tanpa mode preview 5 baris)
        $this->actingAs($admin)
            ->get(route('order-intakes.index', ['status' => 'needs_review']))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('OrderIntakes/Index')
                ->where('pagination.total', 51)
                ->where('pagination.per_page', 10)
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 6)
                ->has('intakes', 10)
            );

        // Parameter lama ?view=all dan ?view=invalid diabaikan tanpa error dan tetap 10 baris/halaman
        foreach (['all', 'invalid'] as $legacyView) {
            $this->actingAs($admin)
                ->get(route('order-intakes.index', ['status' => 'needs_review', 'view' => $legacyView]))
                ->assertOk()
                ->assertInertia(fn (Assert $inertia) => $inertia
                    ->where('pagination.per_page', 10)
                    ->where('pagination.last_page', 6)
                    ->has('intakes', 10)
                );
        }

        // URL lama ?page=2 tetap bekerja pada pagination 10 baris/halaman
        $legacyPage2 = $this->actingAs($admin)
            ->get(route('order-intakes.index', ['status' => 'needs_review', 'page' => 2]))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pagination.per_page', 10)
                ->where('pagination.current_page', 2)
                ->where('pagination.last_page', 6)
                ->has('intakes', 10)
            );
        $this->assertStringNotContainsString('view=all', (string) $legacyPage2->viewData('page')['props']['pagination']['next_page_url']);

        // Semua 51 PO dapat dicapai melalui paginasi langsung (6 halaman) tanpa duplikasi
        $seenIds = [];
        for ($page = 1; $page <= 6; $page++) {
            $res = $this->actingAs($admin)
                ->get(route('order-intakes.index', ['status' => 'needs_review', 'page' => $page]))
                ->assertOk()
                ->assertInertia(fn (Assert $inertia) => $inertia
                    ->component('OrderIntakes/Index')
                    ->where('pagination.total', 51)
                    ->where('pagination.per_page', 10)
                    ->where('pagination.last_page', 6)
                    ->where('pagination.current_page', $page)
                );

            $rows = $res->viewData('page')['props']['intakes'];
            foreach ($rows as $row) {
                $seenIds[] = $row['id'];
            }
        }

        $this->assertCount(51, $seenIds);
        $this->assertCount(51, array_unique($seenIds));
        $this->assertEqualsCanonicalizing($createdIds, $seenIds);

        // Filter RS + pencarian + urutan dipertahankan pada tautan paginasi dan tidak menggandakan baris
        $filteredPage1 = $this->actingAs($admin)
            ->get(route('order-intakes.index', [
                'status' => 'needs_review',
                'customer_id' => $rsA->id,
                'search' => 'PO-PAG-',
                'sort' => 'delivery_date',
                'dir' => 'asc',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pagination.total', 30)
                ->where('pagination.per_page', 10)
                ->where('pagination.last_page', 3)
                ->where('filters.customer_id', (string) $rsA->id)
                ->where('filters.search', 'PO-PAG-')
                ->where('filters.sort', 'delivery_date')
                ->where('filters.dir', 'asc')
                ->has('intakes', 10)
            );

        $nextUrl = (string) $filteredPage1->viewData('page')['props']['pagination']['next_page_url'];
        $this->assertStringNotContainsString('view=all', $nextUrl);
        $this->assertStringContainsString('customer_id='.$rsA->id, $nextUrl);
        $this->assertStringContainsString('search=PO-PAG-', $nextUrl);
        $this->assertStringContainsString('sort=delivery_date', $nextUrl);
        $this->assertStringContainsString('dir=asc', $nextUrl);
        $this->assertStringContainsString('status=needs_review', $nextUrl);

        $filteredPage2 = $this->actingAs($admin)
            ->get($nextUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pagination.current_page', 2)
                ->has('intakes', 10)
            );

        $page3Url = (string) $filteredPage2->viewData('page')['props']['pagination']['next_page_url'];
        $filteredPage3 = $this->actingAs($admin)
            ->get($page3Url)
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->where('pagination.current_page', 3)
                ->has('intakes', 10)
            );

        $filteredIds = array_merge(
            array_column($filteredPage1->viewData('page')['props']['intakes'], 'id'),
            array_column($filteredPage2->viewData('page')['props']['intakes'], 'id'),
            array_column($filteredPage3->viewData('page')['props']['intakes'], 'id'),
        );
        $this->assertCount(30, $filteredIds);
        $this->assertCount(30, array_unique($filteredIds));
    }

    public function test_older_customer_draft_submitted_later_appears_first_in_admin_queue_and_notifies_admins(): void
    {
        Notification::fake();

        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $softDeletedAdmin = User::factory()->admin()->create();
        $softDeletedAdmin->delete();
        $invalidEmailArchivedAdmin = User::factory()->admin()->create([
            'email' => 'archived-admin@example.invalid',
        ]);
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Kirim Terakhir', 'nota_code' => 'RSKT', 'is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create();
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Dada', 'unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$ayam->id => 42000]);

        $this->travelTo(now()->subHours(5));
        $draft = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $customerUser->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-DRAFT-LAMA',
            'file_hash' => hash('sha256', 'draft-lama'),
            'delivery_date' => now()->addDay()->toDateString(),
            'status' => 'customer_draft',
            'parsed_payload' => [
                'po_number' => 'PO-010127-RSKT',
                'items' => [['raw_name' => 'Ayam Dada', 'quantity' => 5, 'unit' => 'kg']],
            ],
        ]);

        $this->travelTo(now()->addHours(3));
        for ($i = 1; $i <= 12; $i++) {
            $submittedAt = now()->subMinutes(12 - $i);
            OrderIntake::query()->create([
                'customer_id' => $rs->id,
                'uploaded_by' => $admin->id,
                'source_type' => 'text',
                'external_po_number' => sprintf('PO-BARU-%02d', $i),
                'file_hash' => hash('sha256', 'po-baru-'.$i),
                'delivery_date' => now()->addDay()->toDateString(),
                'status' => 'needs_review',
                'submitted_at' => $submittedAt,
                'parsed_payload' => ['items' => [['raw_name' => 'Ayam Dada', 'quantity' => 1, 'unit' => 'kg']]],
            ]);
        }

        $this->travelTo(now()->addHours(2));
        $deliveryDate = today()->addDay()->toDateString();
        $this->actingAs($customerUser)
            ->post(route('portal.intakes.submit', $draft), [
                'delivery_date' => $deliveryDate,
                'items' => [[
                    'raw_name' => 'Ayam Dada',
                    'ingredient_id' => $ayam->id,
                    'unit' => 'kg',
                    'quantity' => 5,
                ]],
            ])
            ->assertRedirect(route('portal.intakes.review', $draft))
            ->assertSessionHas('success');

        $draft->refresh();
        $this->assertNotNull($draft->submitted_at);
        $this->assertSame('needs_review', $draft->status);

        $this->actingAs($admin)
            ->get(route('order-intakes.index', ['status' => 'needs_review']))
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('OrderIntakes/Index')
                ->where('pagination.per_page', 10)
                ->where('pagination.total', 13)
                ->where('intakes.0.id', $draft->id)
                ->where('intakes.0.external_po_number', 'PO-DRAFT-LAMA')
            );

        $expectedPath = route('order-intakes.review', $draft->id, false);
        foreach ([$superAdmin, $admin] as $recipient) {
            Notification::assertSentTo(
                $recipient,
                WorkflowHandoffNotification::class,
                static fn (WorkflowHandoffNotification $notification): bool => ($notification->payload['url'] ?? null) === $expectedPath
                    && str_contains((string) ($notification->payload['title'] ?? ''), 'Pesanan (PO) Masuk baru dari RS Kirim Terakhir')
                    && str_contains((string) ($notification->payload['message'] ?? ''), 'PO-DRAFT-LAMA')
                    && str_contains((string) ($notification->payload['message'] ?? ''), '1 baris')
            );
        }

        Notification::assertNotSentTo($inactiveAdmin, WorkflowHandoffNotification::class);
        Notification::assertNotSentTo($softDeletedAdmin, WorkflowHandoffNotification::class);
        Notification::assertNotSentTo($invalidEmailArchivedAdmin, WorkflowHandoffNotification::class);
        Notification::assertNotSentTo($gudang, WorkflowHandoffNotification::class);
        Notification::assertNotSentTo($customerUser, WorkflowHandoffNotification::class);
    }

    public function test_ambiguous_sawi_requires_manual_selection_and_supports_clarification_without_ai_auto_approval(): void
    {
        config([
            'services.ai.provider' => 'gemini',
            'services.gemini.api_key' => 'fake',
            'services.orcarouter.api_key' => '',
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'external_po_number' => 'PO-SAWI-01',
                        'items' => [['raw_name' => 'Sawi', 'quantity' => 5, 'unit' => 'kg']],
                    ])]]],
                ]],
            ], 200),
        ]);

        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $sawiHijau = Ingredient::factory()->create(['name' => 'Sawi Hijau', 'unit' => 'kg', 'is_active' => true]);
        $sawiPutih = Ingredient::factory()->create(['name' => 'Sawi Putih', 'unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$sawiHijau->id => 18000, $sawiPutih->id => 16000]);

        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'text',
            'delivery_date' => today()->addDay()->toDateString(),
            'raw_text' => 'Sawi 5 kg',
        ])->assertRedirect();

        // AI tidak pernah menyetujui PO secara otomatis
        $intake = OrderIntake::sole();
        $this->assertSame('needs_review', $intake->status);
        $this->assertDatabaseCount('supply_orders', 0);

        // Sawi tanpa jenis tetap berstatus fuzzy dengan 2 kandidat agar dapat ditandai klarifikasi
        $this->actingAs($admin)
            ->get(route('order-intakes.review', $intake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('matchedItems.0.raw_name', 'Sawi')
                ->where('matchedItems.0.match_status', 'fuzzy')
                ->has('matchedItems.0.candidates', 2)
            );

        // Baris yang ditandai klarifikasi tanpa pemilihan SKU tetap ditolak saat approve
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'delivery_date' => today()->addDay()->toDateString(),
            'items' => [[
                'raw_name' => 'Sawi',
                'ingredient_id' => null,
                'quantity' => 5,
                'unit' => 'kg',
                'notes' => '[Perlu klarifikasi RS] Belum jelas sawi hijau atau putih',
            ]],
        ])->assertSessionHasErrors('items.0.ingredient_id');
        $this->assertDatabaseCount('supply_orders', 0);

        // Setelah diklarifikasi dan dipilih SKU, persetujuan berhasil sambil menyimpan catatan klarifikasi
        $this->actingAs($admin)->post(route('order-intakes.approve', $intake), [
            'delivery_date' => today()->addDay()->toDateString(),
            'items' => [[
                'raw_name' => 'Sawi',
                'ingredient_id' => $sawiHijau->id,
                'quantity' => 5,
                'unit' => 'kg',
                'notes' => 'Terkonfirmasi RS: Sawi Hijau',
            ]],
        ])->assertSessionHasNoErrors();

        $order = SupplyOrder::sole();
        $this->assertSame($sawiHijau->id, $order->items()->sole()->ingredient_id);
        $this->assertSame('Terkonfirmasi RS: Sawi Hijau', $order->items()->sole()->notes);
    }

    public function test_gemini_failure_allows_manual_fallback_approval_without_losing_draft_fields(): void
    {
        config([
            'services.ai.provider' => 'gemini',
            'services.gemini.api_key' => 'fake',
            'services.orcarouter.api_key' => '',
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'upstream_unavailable']], 503),
        ]);

        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'is_active' => true]);
        $this->publishTestPrices([$ayam->id => 42000]);

        $this->actingAs($admin)->post(route('order-intakes.store'), [
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'external_po_number' => 'PO-MANUAL-KEEP',
            'delivery_date' => today()->addDay()->toDateString(),
        ])->assertRedirect();

        $draft = OrderIntake::sole();
        $this->actingAs($admin)->post(route('order-intakes.gemini', $draft), [
            'raw_text' => 'Ayam Fillet 4 kg',
        ])->assertSessionHasErrors('raw_text');

        $draft->refresh();
        $this->assertSame('manual', $draft->source_type);
        $this->assertSame('PO-MANUAL-KEEP', $draft->external_po_number);
        $this->assertSame('needs_review', $draft->status);
        $this->assertDatabaseCount('supply_orders', 0);

        // Admin tetap bisa menyelesaikan dengan input manual setelah AI gagal
        $this->actingAs($admin)->post(route('order-intakes.approve', $draft), [
            'external_po_number' => 'PO-MANUAL-KEEP',
            'delivery_date' => today()->addDay()->toDateString(),
            'items' => [[
                'raw_name' => 'Ayam Fillet',
                'ingredient_id' => $ayam->id,
                'quantity' => 4,
                'unit' => 'kg',
            ]],
        ])->assertSessionHasNoErrors();

        $order = SupplyOrder::sole();
        $this->assertSame('PO-MANUAL-KEEP', $order->external_po_number);
        $this->assertEquals(168000.0, (float) $order->total_sell_amount);
    }

    public function test_review_propagates_whitelisted_queue_query_and_rejects_external_or_unknown_params(): void
    {
        $admin = User::factory()->admin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Query A', 'nota_code' => 'RQA1', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Query B', 'nota_code' => 'RQB1', 'is_active' => true]);

        $targetIntake = null;
        for ($i = 1; $i <= 51; $i++) {
            $intake = OrderIntake::query()->create([
                'customer_id' => $i <= 30 ? $rsA->id : $rsB->id,
                'uploaded_by' => $admin->id,
                'source_type' => 'text',
                'external_po_number' => sprintf('TEST-R4-02-PO-%03d', $i),
                'delivery_date' => now()->addDays($i % 7)->toDateString(),
                'status' => 'needs_review',
                'parsed_payload' => ['items' => [['raw_name' => 'Ayam', 'quantity' => 1, 'unit' => 'kg']]],
            ]);
            if ($i === 7) {
                $targetIntake = $intake;
            }
        }
        $this->assertNotNull($targetIntake);

        $query = [
            'status' => 'needs_review',
            'search' => 'TEST-R4-02-PO-',
            'customer_id' => $rsA->id,
            'sort' => 'delivery_date',
            'dir' => 'asc',
            'page' => 2,
        ];
        $expectedBack = route('order-intakes.index', $query, false);

        // 1. Query valid dipropagasikan, parameter asing / view lama / URL eksternal dibuang
        $this->actingAs($admin)
            ->get(route('order-intakes.review', [
                'orderIntake' => $targetIntake,
                ...$query,
                'view' => 'all',
                'return' => 'https://evil.example/phish',
                'next' => '//evil.example/phish',
                'foo' => 'bar',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderIntakes/Review')
                ->where('backUrl', $expectedBack)
            );

        // 2. Simpan draf mempertahankan query pada redirect kembali ke antrean PO
        $draftUrl = route('order-intakes.draft', ['orderIntake' => $targetIntake, ...$query, 'return' => 'https://evil.example']);
        $this->actingAs($admin)
            ->post($draftUrl, [
                'review_version' => 1,
                'delivery_date' => $targetIntake->delivery_date?->toDateString(),
                'notes' => 'Catatan estafet R4-02',
                'items' => [['raw_name' => 'Ayam', 'ingredient_id' => null, 'unit' => 'kg', 'quantity' => 1]],
            ])
            ->assertRedirect(route('order-intakes.index', $query));

        // 3. Akses langsung tanpa query fallback ke /order-intakes polos
        $this->actingAs($admin)
            ->get(route('order-intakes.review', $targetIntake))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', '/order-intakes')
            );

        // 4. Nilai invalid / URL eksternal di parameter whitelist ditolak atau disanitasi ke /order-intakes
        $this->actingAs($admin)
            ->get(route('order-intakes.review', [
                'orderIntake' => $targetIntake,
                'status' => 'https://evil.example',
                'customer_id' => 'abc',
                'sort' => 'malicious',
                'dir' => 'sideways',
                'view' => 'invalid',
                'page' => 1,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('backUrl', '/order-intakes')
            );

        // 5. Pencarian + status sama (TEST-R4-02-PO-007) tetap terjaga saat tolak draf
        $singleQuery = ['status' => 'needs_review', 'search' => 'TEST-R4-02-PO-007'];
        $this->actingAs($admin)
            ->post(route('order-intakes.reject', ['orderIntake' => $targetIntake, ...$singleQuery]), [
                'review_version' => 2,
                'notes' => 'Tolak uji R4-02',
            ])
            ->assertRedirect(route('order-intakes.index', $singleQuery));
    }

    public function test_overdue_filter_filters_intakes_preserves_pagination_and_propagates_to_review(): void
    {
        $admin = User::factory()->admin()->create();
        $rs = Customer::factory()->create(['is_active' => true]);
        $today = now((string) config('app.timezone', 'Asia/Jakarta'));

        $overdueIds = [];
        $oldestOverdue = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-OVERDUE-OLDEST',
            'delivery_date' => $today->copy()->subDays(10)->toDateString(),
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Ayam', 'quantity' => 1, 'unit' => 'kg']]],
        ]);
        $overdueIds[] = $oldestOverdue->id;

        for ($i = 1; $i <= 25; $i++) {
            $intake = OrderIntake::query()->create([
                'customer_id' => $rs->id,
                'uploaded_by' => $admin->id,
                'source_type' => 'text',
                'external_po_number' => sprintf('PO-OVERDUE-%02d', $i),
                'delivery_date' => $today->copy()->subDays(1 + ($i % 5))->toDateString(),
                'status' => 'needs_review',
                'parsed_payload' => ['items' => [['raw_name' => 'Ayam', 'quantity' => 1, 'unit' => 'kg']]],
            ]);
            $overdueIds[] = $intake->id;
        }

        // Bukan overdue atau bukan needs_review: tidak boleh ikut tersaring
        OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-DUE-TODAY',
            'delivery_date' => $today->toDateString(),
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Sawi', 'quantity' => 1, 'unit' => 'kg']]],
        ]);
        OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-FUTURE',
            'delivery_date' => $today->copy()->addDays(2)->toDateString(),
            'status' => 'needs_review',
            'parsed_payload' => ['items' => [['raw_name' => 'Wortel', 'quantity' => 1, 'unit' => 'kg']]],
        ]);
        OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $admin->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-OVERDUE-APPROVED',
            'delivery_date' => $today->copy()->subDays(3)->toDateString(),
            'status' => 'approved',
            'parsed_payload' => ['items' => [['raw_name' => 'Tahu', 'quantity' => 1, 'unit' => 'kg']]],
        ]);

        $page1 = $this->actingAs($admin)
            ->get('/order-intakes?status=needs_review&overdue=1&view=all')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderIntakes/Index')
                ->where('filters.status', 'needs_review')
                ->where('filters.overdue', true)
                ->where('filters.sort', 'delivery_date')
                ->where('filters.dir', 'asc')
                ->where('pagination.total', 26)
                ->where('pagination.per_page', 10)
                ->where('pagination.last_page', 3)
                ->has('intakes', 10)
                ->where('intakes.0.id', $oldestOverdue->id)
            );

        $nextUrl = (string) $page1->viewData('page')['props']['pagination']['next_page_url'];
        $this->assertStringContainsString('overdue=1', $nextUrl);
        $this->assertStringContainsString('status=needs_review', $nextUrl);

        $page2 = $this->actingAs($admin)
            ->get($nextUrl)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.overdue', true)
                ->where('pagination.current_page', 2)
                ->has('intakes', 10)
            );

        $page3 = $this->actingAs($admin)
            ->get((string) $page2->viewData('page')['props']['pagination']['next_page_url'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.overdue', true)
                ->where('pagination.current_page', 3)
                ->has('intakes', 6)
            );

        $seenIds = array_merge(
            array_column($page1->viewData('page')['props']['intakes'], 'id'),
            array_column($page2->viewData('page')['props']['intakes'], 'id'),
            array_column($page3->viewData('page')['props']['intakes'], 'id'),
        );
        $this->assertEqualsCanonicalizing($overdueIds, $seenIds);

        $expectedBack = route('order-intakes.index', [
            'status' => 'needs_review',
            'overdue' => 1,
        ], false);
        $this->actingAs($admin)
            ->get(route('order-intakes.review', [
                'orderIntake' => $oldestOverdue,
                'status' => 'needs_review',
                'overdue' => 1,
                'view' => 'all',
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('OrderIntakes/Review')
                ->where('backUrl', $expectedBack)
            );
    }
}
