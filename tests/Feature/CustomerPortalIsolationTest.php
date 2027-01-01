<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Customer;
use App\Models\CustomerItemPrice;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPortalIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_defaults_to_current_month_and_only_shows_published_prices_for_selected_month(): void
    {
        $this->travelTo('2027-01-01 09:00:00');
        $customer = Customer::factory()->create();
        $this->actingAs(User::factory()->customer($customer->id)->create());
        $item = Ingredient::factory()->create(['is_active' => true]);
        DB::table('price_periods')->insert([
            'customer_id' => $customer->id, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31',
            'published_at' => now(), 'prices' => json_encode([$item->id => ['price' => 12500]], JSON_THROW_ON_ERROR),
        ]);

        $this->get(route('portal.catalog'))->assertInertia(fn (Assert $page) => $page
            ->where('period', '2027-01')->where('priceSource.fallback', true)
            ->where('priceSource.start', '2026-12-01')->where('items.data.0.contract_price', 12500));
        $this->get(route('portal.catalog', ['period' => '2026-12']))->assertInertia(fn (Assert $page) => $page
            ->where('period', '2026-12')->where('priceSource.fallback', false)->where('items.data.0.contract_price', 12500));
    }

    public function test_dashboard_limits_recent_orders_and_pending_documents_to_the_current_hospital(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAs(User::factory()->customer($customer->id)->create());

        foreach (range(1, 12) as $index) {
            $customerId = $index === 12 ? Customer::factory()->create()->id : $customer->id;
            SupplyOrder::query()->create([
                'customer_id' => $customerId, 'order_number' => 'SO-'.$index,
                'order_date' => today()->subDays($index), 'delivery_date' => today()->addDays($index), 'status' => 'pending',
            ]);
            OrderIntake::query()->create([
                'customer_id' => $customerId, 'source_type' => 'text', 'status' => 'needs_review',
                'external_po_number' => 'PO-'.$index,
            ]);
            OrderIntake::query()->create([
                'customer_id' => $customerId, 'source_type' => 'text', 'status' => 'customer_draft',
                'external_po_number' => 'DRAFT-'.$index,
            ])->forceFill(['created_at' => now()->subMinutes($index)])->save();
        }

        $this->get(route('portal.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->has('recentOrders', 5)->where('recentOrders.0.order_number', 'SO-1')
            ->where('recentOrders.4.order_number', 'SO-5')
            ->has('pendingIntakes', 5)->where('pendingIntakes.0.external_po_number', 'PO-11')
            ->where('pendingIntakes.4.external_po_number', 'PO-7')
            ->missing('draftIntakes')
            ->component('CustomerPortal/Dashboard'));

        $this->get(route('portal.orders.create'))->assertInertia(fn (Assert $page) => $page
            ->has('draftIntakes', 5)->where('draftIntakes.0.external_po_number', 'DRAFT-1')
            ->where('draftIntakes.4.external_po_number', 'DRAFT-5'));

        $this->get(route('portal.orders.index'))->assertInertia(fn (Assert $page) => $page
            ->missing('draftIntakes')
            ->has('pendingIntakes', 5)->where('pendingIntakes.0.external_po_number', 'PO-11')
            ->where('pendingIntakes.4.external_po_number', 'PO-7')
            ->has('orders', 11)->where('orders.0.order_number', 'SO-1'));
    }

    public function test_matching_po_only_warns_for_the_same_delivery_date(): void
    {
        config(['services.gemini.api_key' => '']);
        $customer = Customer::factory()->create();
        $this->actingAs(User::factory()->customer($customer->id)->create());
        foreach ([0, 1, 0] as $index => $offset) {
            $date = today()->addDays($offset)->toDateString();
            $this->post(route('portal.orders.store-intake'), [
                'source_type' => 'text', 'raw_text' => '1. Ayam 10 kg', 'delivery_date' => $date,
            ])->assertSessionHasNoErrors();
            $draft = OrderIntake::latest('id')->firstOrFail();
            $this->assertSame($index === 2, (bool) $draft->is_duplicate);
            $this->post(route('portal.intakes.submit', $draft), [
                'delivery_date' => $date,
                'items' => [['raw_name' => 'Ayam', 'quantity' => 10, 'unit' => 'kg']],
            ])->assertSessionHasNoErrors();
            $this->assertSame($index === 2, (bool) $draft->refresh()->is_duplicate);
        }
    }

    public function test_missing_unit_requires_customer_input_but_mapping_can_wait_for_admin(): void
    {
        config(['services.gemini.api_key' => '']);
        $customer = Customer::factory()->create();
        $this->actingAs(User::factory()->customer($customer->id)->create());
        Ingredient::factory()->create(['name' => 'Ayam', 'unit' => 'kg', 'is_active' => true]);
        $this->post(route('portal.orders.store-intake'), [
            'source_type' => 'text', 'raw_text' => "1. Ayam 10\n2. Kiwi 3 kg", 'delivery_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
        $draft = OrderIntake::sole();
        $this->get(route('portal.intakes.review', $draft))->assertInertia(fn (Assert $page) => $page
            ->where('matchedItems.0.quantity', 10)->where('matchedItems.0.unit', '')
            ->where('matchedItems.1.unit', 'kg'));
        $data = ['delivery_date' => today()->toDateString(), 'items' => [
            ['raw_name' => 'Ayam', 'quantity' => 10, 'unit' => ' '],
            ['raw_name' => 'Kiwi', 'quantity' => 3, 'unit' => 'kg', 'ingredient_id' => null],
        ]];
        $url = route('portal.intakes.submit', $draft);
        $this->post($url, $data)->assertSessionHasErrors('items.0.unit');
        $this->assertSame('customer_draft', $draft->refresh()->status);
        $data['items'][0]['unit'] = 'ekor';
        $this->post($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('needs_review', $draft->refresh()->status);
        $this->assertSame('ekor', $draft->parsed_payload['items'][0]['unit']);
        $this->assertNull($draft->parsed_payload['verified_items'][1]['ingredient_id']);
    }

    public function test_portal_review_keeps_quantities_and_quotes_published_prices_only_for_the_po_date(): void
    {
        $customer = Customer::factory()->create();
        $rice = Ingredient::factory()->create(['name' => 'Beras', 'unit' => 'kg', 'is_active' => true]);
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->post('/admin/price-periods', ['starts_on' => '2026-12-21', 'ends_on' => '2026-12-24', 'prices' => [$rice->id => 12500]])->assertSessionHasNoErrors();
        $this->post('/admin/price-periods/1/publish')->assertSessionHasNoErrors();
        $this->actingAs(User::factory()->customer($customer->id)->create());
        $draft = OrderIntake::create(['customer_id' => $customer->id, 'source_type' => 'text', 'status' => 'customer_draft',
            'parsed_payload' => ['items' => [['raw_name' => 'Beras', 'unit' => 'kg', 'quantity' => 100]]]]);
        $this->get(route('portal.intakes.review', $draft))->assertInertia(fn (Assert $page) => $page
            ->where('matchedItems.0.quantity', 100)->has('intake.po_number'));
        $this->getJson('/portal/orders/intake-prices?date=2026-12-21')
            ->assertExactJson([$rice->id => ['name' => 'Beras', 'unit' => 'kg', 'price' => 12500]]);
        $this->getJson('/portal/orders/intake-prices?date=2026-12-20')->assertUnprocessable();
        $this->getJson('/portal/orders/intake-prices?date=2026-12-25')->assertHeader('X-Price-Source', 'period-1')->assertJsonPath("{$rice->id}.price", 12500);
    }

    public function test_review_and_submit_keep_original_po_prices_after_removing_a_row(): void
    {
        $this->travelTo(Carbon::parse('2026-01-30 10:00'));
        $customer = Customer::factory()->create();
        $this->actingAs(User::factory()->customer($customer->id)->create());
        $ingredient = Ingredient::factory()->create(['name' => 'Beras', 'unit' => 'kg', 'selling_price' => 12500]);
        foreach (['2026-01' => 11000, '2026-03' => 15000] as $period => $price) {
            CustomerItemPrice::query()->create([
                'customer_id' => $customer->id, 'ingredient_id' => $ingredient->id,
                'effective_period' => $period, 'contract_price' => $price, 'is_active' => true,
            ]);
        }
        $this->publishTestPrices([$ingredient->id => 11000]);
        $line = ['raw_name' => 'Beras', 'unit' => 'kg', 'quantity' => 1];
        $draft = OrderIntake::query()->create([
            'customer_id' => $customer->id, 'source_type' => 'text', 'status' => 'customer_draft',
            'delivery_date' => '2026-02-01',
            'parsed_payload' => ['items' => [
                $line + ['po_unit_price' => 11001],
                $line + ['po_unit_price' => 9000],
                $line + ['po_unit_price' => 10000],
            ]],
        ]);
        $this->get(route('portal.intakes.review', $draft))->assertInertia(fn (Assert $page) => $page
            ->where('catalog.0.contract_price', 11000)
            ->where('matchedItems.2.po_unit_price', 10000)
            ->missing('matchedItems.2.cost_price'));

        $this->travel(1)->day();
        $line['ingredient_id'] = $ingredient->id;
        $this->post(route('portal.intakes.submit', $draft), [
            'delivery_date' => '2026-02-01',
            'order_date' => '2026-01-15',
            'items' => [
                $line + ['source_index' => 0, 'po_unit_price' => 11001],
                $line + ['source_index' => 2, 'po_unit_price' => 11000],
                $line + ['source_index' => null],
            ],
        ])->assertRedirect(route('portal.intakes.review', $draft));
        $payload = $draft->refresh()->parsed_payload;
        $this->assertSame('2026-01-30', $payload['order_date']);
        $this->assertFalse($payload['verified_items'][0]['price_discrepancy']);
        $this->assertSame(10000, $payload['items'][1]['po_unit_price']);
        $this->assertSame(10000, $payload['verified_items'][1]['po_unit_price']);
        $this->assertTrue($payload['verified_items'][1]['price_discrepancy']);
        $this->assertNull($payload['verified_items'][2]['po_unit_price']);
        $this->assertFalse($payload['verified_items'][2]['price_discrepancy']);
        $this->get(route('portal.intakes.review', $draft))->assertInertia(fn (Assert $page) => $page
            ->where('matchedItems.1.price_discrepancy', true));
    }

    public function test_inactive_hospital_cannot_use_portal_or_obtain_a_token(): void
    {
        $user = User::factory()->customer(Customer::factory()->inactive()->create()->id)->create();
        $this->postJson(route('api.v1.login'), ['email' => $user->email, 'password' => 'password'])->assertForbidden();
        $this->actingAs($user)->get(route('portal.dashboard'))->assertForbidden();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_api_refuses_inactive_users_even_with_valid_ability(): void
    {
        $users = [
            User::factory()->customer(Customer::factory()->create()->id)->inactive()->create(),
            User::factory()->admin()->inactive()->create(),
        ];
        foreach ($users as $user) {
            Sanctum::actingAs($user, ['ingredients:read']);
            $this->getJson('/api/v1/ingredients')->assertForbidden();
        }

        $inactiveHospital = Customer::factory()->inactive()->create();
        $hospitalUser = User::factory()->customer($inactiveHospital->id)->create();
        $this->postJson(route('api.v1.login'), ['email' => $hospitalUser->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_user_updates_revoke_tokens_when_only_role_or_status_changes(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $user = User::factory()->gudang()->create();
        $data = ['name' => $user->name, 'email' => $user->email, 'role' => UserRole::Admin->value];

        foreach ([UserStatus::Aktif, UserStatus::TidakAktif] as $status) {
            $user->createToken('old');
            $this->put(route('admin.users.update', $user), $data + ['status' => $status->value])->assertSessionHasNoErrors();
            $this->assertSame(0, $user->tokens()->count());
        }
    }

    public function test_reassignment_deactivation_and_archive_revoke_user_access(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $user = User::factory()->customer(Customer::factory()->create()->id)->create();
        $user->createToken('portal');
        $user->createToken('mobile');
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $data = [
            'name' => 'Staf RS', 'email' => $user->email, 'role' => $user->role->value,
            'customer_id' => $user->customer_id, 'status' => $user->status->value,
        ];
        $this->put(route('admin.users.update', $user), $data)->assertSessionHasNoErrors();
        $this->assertSame(2, $user->tokens()->count());
        $data['customer_id'] = Customer::factory()->create()->id;
        $this->put(route('admin.users.update', $user), $data)->assertSessionHasNoErrors();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'old']);
        $this->assertNull($user->refresh()->remember_token);

        $user->createToken('new');
        $this->patch(route('admin.users.toggle-status', $user))->assertSessionHasNoErrors();
        $this->assertSame(0, $user->tokens()->count());
        $user->createToken('legacy');
        $this->delete(route('admin.users.archive', $user))->assertSessionHasNoErrors();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_customer_cannot_order_from_catalog_upload_wa_text_and_cannot_access_other_hospital_data(): void
    {
        $rsA = Customer::query()->create(['name' => 'RS Malang', 'email' => 'a@rs.test', 'city' => 'Malang', 'is_active' => true]);
        $rsB = Customer::query()->create(['name' => 'RS Pasuruan', 'email' => 'b@rs.test', 'city' => 'Pasuruan', 'is_active' => true]);

        $userA = User::factory()->create(['role' => UserRole::Customer, 'customer_id' => $rsA->id]);
        $userB = User::factory()->create(['role' => UserRole::Customer, 'customer_id' => $rsB->id]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 50,
            'standard_price' => 35000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        // Kontrak khusus RS A = 41.000
        CustomerItemPrice::query()->create([
            'customer_id' => $rsA->id,
            'ingredient_id' => $ayam->id,
            'contract_price' => 41000,
            'effective_period' => now()->format('Y-m'),
            'is_active' => true,
        ]);

        $this->publishTestPrices([$ayam->id => 41000]);
        // 1. RS A akses dashboard & katalog -> 200 & harga kontrak 41.000 (tanpa bocorkan harga beli modal)
        $this->actingAs($userA)->get(route('portal.dashboard'))->assertOk();
        $catalogRes = $this->actingAs($userA)->get(route('portal.catalog'))->assertOk();
        $catalogRes->assertDontSee('35000');

        // 2. Tolak pemesanan langsung melalui URL lama
        $this->actingAs($userA)->post('/portal/orders/catalog', [
            'delivery_date' => now()->addDay()->toDateString(),
            'external_po_number' => 'PO-RSA-77',
            'notes' => 'Kirim jam 05.30',
            'items' => [
                ['ingredient_id' => $ayam->id, 'quantity' => 12.5, 'notes' => 'potong dadu'],
            ],
        ])->assertStatus(405);
        $this->assertDatabaseCount('supply_orders', 0);
        $this->createPendingOrder($userA, $ayam, 12.5, now()->addDay()->toDateString());

        $orderA = SupplyOrder::query()->where('customer_id', $rsA->id)->first();
        $this->assertNotNull($orderA);
        $this->assertEquals(12.5 * 41000, (float) $orderA->total_sell_amount);

        // 3. RS A kirim teks WA lewat portal -> masuk customer_draft dulu agar bisa crosscheck tabel
        $this->actingAs($userA)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text', 'raw_text' => 'Beras 100',
        ])->assertSessionHasErrors('delivery_date');
        $this->get(route('portal.orders.create'))->assertInertia(fn (Assert $page) => $page->has('poNumber')->missing('catalog')->missing('repeatItems'));
        $intakeResponse = $this->actingAs($userA)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'delivery_date' => now()->addDay()->toDateString(),
            'raw_text' => "PO-RSA-78\n- ayam dada/paha 8,5 kg",
        ]);

        $intakeA = OrderIntake::query()->where('customer_id', $rsA->id)->firstOrFail();
        $this->assertStringStartsWith('PO-', $intakeA->parsed_payload['po_number']);
        $intakeResponse->assertRedirect(route('portal.intakes.review', $intakeA));

        $this->assertDatabaseHas('order_intakes', [
            'id' => $intakeA->id,
            'customer_id' => $rsA->id,
            'source_type' => 'text',
            'status' => 'customer_draft',
        ]);

        // 4. Isolasi ketat: RS B mencoba membuka order RS A, draft crosscheck RS A, lampiran RS A, dan invoice RS A -> semua 403!
        $this->actingAs($userB)->get(route('portal.orders.show', $orderA))->assertForbidden();
        $this->actingAs($userB)->get(route('portal.intakes.review', $intakeA))->assertForbidden();
        $this->actingAs($userB)->post(route('portal.intakes.submit', $intakeA), [
            'delivery_date' => now()->addDay()->toDateString(),
            'items' => [
                ['raw_name' => 'ayam dada/paha', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 5],
            ],
        ])->assertForbidden();
        $this->actingAs($userB)->delete(route('portal.intakes.destroy', $intakeA))->assertForbidden();

        $invoiceA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-TEST-0001',
            'customer_id' => $rsA->id,
            'billing_period' => now()->format('Y-m'),
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'status' => 'issued',
            'total_amount' => 512500,
            'nota_count' => 1,
        ]);
        $this->actingAs($userB)->get(route('monthly-invoices.pdf', $invoiceA))->assertForbidden();
        $this->actingAs($userB)->get(route('order-intakes.file', $intakeA))->assertForbidden();
    }

    public function test_customer_can_crosscheck_revise_submit_and_delete_intake_draft_with_admin_gate(): void
    {
        $rsA = Customer::query()->create(['name' => 'RS Malang', 'email' => 'a2@rs.test', 'city' => 'Malang', 'is_active' => true]);
        $userA = User::factory()->create(['role' => UserRole::Customer, 'customer_id' => $rsA->id]);
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 10,
            'current_stock' => 50,
            'standard_price' => 35000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        CustomerItemPrice::query()->create([
            'customer_id' => $rsA->id,
            'ingredient_id' => $ayam->id,
            'contract_price' => 41000,
            'effective_period' => now()->format('Y-m'),
            'is_active' => true,
        ]);

        // 1. RS A kirim teks WA -> jadi customer_draft & diarahkan ke halaman tabel crosscheck
        $deliveryDate = now()->addDay()->toDateString();
        $this->publishTestPrices([$ayam->id => 41000]);
        $postRes = $this->actingAs($userA)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'delivery_date' => $deliveryDate,
            'external_po_number' => 'PO-REV-01',
            'raw_text' => '- ayam dada/paha 8,5 kg',
        ]);

        $draft = OrderIntake::query()->where('customer_id', $rsA->id)->firstOrFail();
        $postRes->assertRedirect(route('portal.intakes.review', $draft));
        $this->assertSame('customer_draft', $draft->status);

        // 2. Selama masih customer_draft, Admin TIDAK melihatnya di index dan mendapat 404 di review/approve/reject
        $this->actingAs($admin)
            ->get(route('order-intakes.index'))
            ->assertOk()
            ->assertDontSee('PO-REV-01');
        $this->actingAs($admin)->get(route('order-intakes.review', $draft))->assertNotFound();
        $this->actingAs($admin)->post(route('order-intakes.approve', $draft), [
            'delivery_date' => $deliveryDate,
            'items' => [
                ['raw_name' => 'ayam dada/paha', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 8.5],
            ],
        ])->assertNotFound();
        $this->actingAs($admin)->post(route('order-intakes.reject', $draft))->assertNotFound();

        // 3. RS A buka halaman tabel review -> 200 & tidak pernah membocorkan harga beli modal (35000)
        $reviewRes = $this->actingAs($userA)
            ->get(route('portal.intakes.review', $draft))
            ->assertOk();
        $reviewRes->assertDontSee('35000');

        // 4. RS A merevisi qty (8.5 -> 11.5) dan konfirmasi kirim ke PT MAS -> redirect ke halaman status PO baru
        $this->actingAs($userA)->post(route('portal.intakes.submit', $draft), [
            'delivery_date' => $deliveryDate,
            'notes' => 'Sudah saya revisi jumlah ayam dari 8,5 jadi 11,5 kg',
            'items' => [
                [
                    'raw_name' => 'ayam dada/paha',
                    'ingredient_id' => $ayam->id,
                    'unit' => 'kg',
                    'quantity' => 11.5,
                    'notes' => 'potong dadu',
                ],
            ],
        ])->assertRedirect(route('portal.intakes.review', $draft));

        $draft->refresh();
        $this->assertSame('needs_review', $draft->status);
        $this->assertSame('PO-REV-01', $draft->external_po_number);
        $verifiedItems = $draft->parsed_payload['verified_items'] ?? [];
        $this->assertCount(1, $verifiedItems);
        $this->assertEquals(11.5, $verifiedItems[0]['quantity']);
        $this->assertEquals(41000.0, $verifiedItems[0]['contract_price']);

        // 5. Setelah dikirim RS A, Admin bisa membuka halaman review & melihat qty hasil revisi 11.5
        $adminReview = $this->actingAs($admin)
            ->get(route('order-intakes.review', $draft))
            ->assertOk();
        $adminReview->assertSee('PO-REV-01');
        $adminReview->assertSee('11.5');

        // 6. PO yang sudah dikirim tidak bisa dihapus atau di-submit ulang oleh RS A
        $this->actingAs($userA)
            ->delete(route('portal.intakes.destroy', $draft))
            ->assertRedirect(route('portal.intakes.review', $draft));
        $this->assertDatabaseHas('order_intakes', ['id' => $draft->id, 'status' => 'needs_review']);

        // 7. Draft baru yang belum dikirim BISA dibatalkan/dihapus oleh RS A
        $this->actingAs($userA)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'delivery_date' => $deliveryDate,
            'external_po_number' => 'PO-BATAL-02',
            'raw_text' => '- ayam dada/paha 2 kg',
        ]);
        $secondDraft = OrderIntake::query()->where('external_po_number', 'PO-BATAL-02')->firstOrFail();

        $this->actingAs($userA)
            ->delete(route('portal.intakes.destroy', $secondDraft))
            ->assertRedirect(route('portal.orders.create'));
        $this->assertDatabaseMissing('order_intakes', ['id' => $secondDraft->id]);
    }

    public function test_hospital_supply_order_api_endpoint_is_no_longer_available(): void
    {
        $rs = Customer::query()->create(['name' => 'RS API Bali', 'email' => 'api@rsbali.test', 'city' => 'Denpasar', 'is_active' => true]);
        $apiUser = User::factory()->create(['role' => UserRole::Customer, 'customer_id' => $rs->id]);

        Sanctum::actingAs($apiUser);

        $this->postJson('/api/v1/supply-orders', [
            'external_po_number' => 'RS-BALI-901',
            'delivery_date' => now()->addDay()->toDateString(),
            'items' => [],
        ])->assertNotFound();

        $this->assertDatabaseCount('supply_orders', 0);
    }

    public function test_inactive_rs_cannot_download_own_order_intake_file_and_valid_file_sets_security_headers(): void
    {
        Storage::fake('local');
        $rs = Customer::factory()->create(['name' => 'RS File Guard', 'is_active' => true]);
        $customerUser = User::factory()->customer($rs->id)->create(['status' => 'aktif']);

        $pdfPath = 'order-intakes/po-guard.pdf';
        Storage::disk('local')->put($pdfPath, "%PDF-1.4\n%%EOF");
        $pdfIntake = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $customerUser->id,
            'source_type' => 'pdf',
            'file_path' => $pdfPath,
            'original_filename' => 'po-guard.pdf',
            'file_hash' => hash('sha256', "%PDF-1.4\n%%EOF"),
            'status' => 'needs_review',
        ]);

        $xlsxPath = 'order-intakes/po-guard.csv';
        Storage::disk('local')->put($xlsxPath, "item,qty\nAyam,10\n");
        $csvIntake = OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $customerUser->id,
            'source_type' => 'excel',
            'file_path' => $xlsxPath,
            'original_filename' => 'po-guard.csv',
            'file_hash' => hash('sha256', "item,qty\nAyam,10\n"),
            'status' => 'needs_review',
        ]);

        // RS aktif mendapat 200 beserta header keamanan (PDF inline iframe-safe, non-gambar/non-PDF attachment)
        $pdfRes = $this->actingAs($customerUser)->get(route('order-intakes.file', $pdfIntake));
        $pdfRes->assertOk();
        $this->assertSame('nosniff', $pdfRes->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $pdfRes->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith('inline;', strtolower((string) $pdfRes->headers->get('Content-Disposition')));
        $this->assertStringContainsString('application/pdf', strtolower((string) $pdfRes->headers->get('Content-Type')));

        $csvRes = $this->actingAs($customerUser)->get(route('order-intakes.file', $csvIntake));
        $csvRes->assertOk();
        $this->assertSame('nosniff', $csvRes->headers->get('X-Content-Type-Options'));
        $this->assertSame("default-src 'none'; sandbox", $csvRes->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith('attachment;', strtolower((string) $csvRes->headers->get('Content-Disposition')));

        // RS dinonaktifkan -> 403 pada lampiran PO miliknya sendiri, dan RS lain tidak mendapat bocoran status nonaktif RS ini
        $otherRs = Customer::factory()->create(['name' => 'RS Lain Aktif', 'is_active' => true]);
        $otherCustomer = User::factory()->customer($otherRs->id)->create(['status' => 'aktif']);
        $rs->update(['is_active' => false]);
        $this->actingAs($customerUser)->get(route('order-intakes.file', $pdfIntake))->assertForbidden();
        $crossTenantRes = $this->actingAs($otherCustomer)->get(route('order-intakes.file', $pdfIntake));
        $crossTenantRes->assertForbidden();
        $this->assertStringNotContainsString('sedang nonaktif', (string) $crossTenantRes->getContent());

        // Akun customer dinonaktifkan -> ditolak middleware active
        $rs->update(['is_active' => true]);
        $customerUser->update(['status' => UserStatus::TidakAktif]);
        $this->actingAs($customerUser)->get(route('order-intakes.file', $pdfIntake))->assertRedirect(route('login'));
    }

    public function test_portal_submit_redirects_to_intake_status_ignores_open_redirect_and_isolates_history_and_badges(): void
    {
        $rsA = Customer::factory()->create(['name' => 'RS Alur A', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Alur B', 'is_active' => true]);
        $userA = User::factory()->customer($rsA->id)->create();
        $userB = User::factory()->customer($rsB->id)->create();
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Alur', 'unit' => 'kg', 'standard_price' => 31000, 'selling_price' => 42000, 'is_active' => true]);
        $this->publishTestPrices([$ayam->id => 42000]);

        $deliveryDate = now()->addDay()->toDateString();
        $draftA = OrderIntake::query()->create([
            'customer_id' => $rsA->id,
            'uploaded_by' => $userA->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-ALUR-A1',
            'delivery_date' => $deliveryDate,
            'status' => 'customer_draft',
            'parsed_payload' => [
                'po_number' => 'PO-ALUR-A1',
                'items' => [['raw_name' => 'Ayam Alur', 'quantity' => 5, 'unit' => 'kg']],
            ],
        ]);
        $draftB = OrderIntake::query()->create([
            'customer_id' => $rsB->id,
            'uploaded_by' => $userB->id,
            'source_type' => 'text',
            'external_po_number' => 'PO-ALUR-B1',
            'delivery_date' => $deliveryDate,
            'status' => 'customer_draft',
            'parsed_payload' => [
                'po_number' => 'PO-ALUR-B1',
                'items' => [['raw_name' => 'Ayam Alur', 'quantity' => 3, 'unit' => 'kg']],
            ],
        ]);
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-ALUR-A1',
            'customer_id' => $rsA->id,
            'billing_period' => now()->format('Y-m'),
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 210000,
            'nota_count' => 1,
        ]);

        // Saat masih customer_draft: menu Kirim Pesanan aktif, badge hanya milik RS A
        $this->actingAs($userA)
            ->get(route('portal.intakes.review', $draftA))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.status', 'customer_draft')
                ->where('navigation.groups.0.items.1.label', 'Kirim Pesanan')
                ->where('navigation.groups.0.items.1.active', true)
                ->where('navigation.groups.0.items.2.active', false)
                ->where('navBadges', [
                    'portal.orders.create' => 1,
                    'portal.invoices.index' => 1,
                ])
            );

        // Submit dengan parameter open-redirect berbahaya -> tetap redirect ketat ke status PO milik sendiri
        $this->actingAs($userA)
            ->post(route('portal.intakes.submit', $draftA), [
                'delivery_date' => $deliveryDate,
                'return' => 'https://evil.example/phish',
                'redirect' => '//evil.example/phish',
                'next' => 'https://evil.example/phish',
                'items' => [
                    ['raw_name' => 'Ayam Alur', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 5],
                ],
            ])
            ->assertRedirect(route('portal.intakes.review', $draftA));

        // Halaman status PO pasca-submit: status needs_review, submitted_at tersedia, Beranda aktif, bebas cost_price
        $this->actingAs($userA)
            ->get(route('portal.intakes.review', $draftA))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.status', 'needs_review')
                ->where('intake.po_number', 'PO-ALUR-A1')
                ->where('intake.submitted_at', fn ($val): bool => is_string($val) && $val !== '')
                ->missing('matchedItems.0.cost_price')
                ->where('navigation.groups.0.items.1.active', false)
                ->where('navigation.groups.0.items.0.label', 'Dashboard')
                ->where('navigation.groups.0.items.0.active', true)
                ->where('navBadges', ['portal.invoices.index' => 1])
            );

        // Riwayat & Nota menampilkan PO baru RS A yang menunggu verifikasi, terisolasi dari RS B
        $this->actingAs($userA)
            ->get(route('portal.orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('pendingIntakes', 1)
                ->where('pendingIntakes.0.id', $draftA->id)
                ->where('pendingIntakes.0.external_po_number', 'PO-ALUR-A1')
                ->missing('draftIntakes')
            );

        $this->actingAs($userA)
            ->get(route('portal.orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('draftIntakes', 0)
            );

        $this->actingAs($userB)
            ->get(route('portal.orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('pendingIntakes', 0)
                ->missing('draftIntakes')
                ->where('navBadges', ['portal.orders.create' => 1])
            );

        $this->actingAs($userB)
            ->get(route('portal.orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('draftIntakes', 1)
                ->where('draftIntakes.0.id', $draftB->id)
                ->where('navBadges', ['portal.orders.create' => 1])
            );

        $this->actingAs($userB)->get(route('portal.intakes.review', $draftA))->assertForbidden();
    }

    public function test_customer_draft_autosaves_to_database_and_persists_after_relogin(): void
    {
        $customerA = Customer::factory()->create(['name' => 'RS Draft A', 'is_active' => true]);
        $customerB = Customer::factory()->create(['name' => 'RS Draft B', 'is_active' => true]);
        $userA = User::factory()->customer($customerA->id)->create();
        $userB = User::factory()->customer($customerB->id)->create();

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Draft', 'unit' => 'kg', 'standard_price' => 29000, 'selling_price' => 40000, 'is_active' => true]);
        $wortel = Ingredient::factory()->create(['name' => 'Wortel Draft', 'unit' => 'kg', 'standard_price' => 9000, 'selling_price' => 14000, 'is_active' => true]);
        $this->publishTestPrices([$ayam->id => 40000, $wortel->id => 14000], $customerA->id);

        $deliveryDate = today()->addDays(2)->toDateString();
        $draft = OrderIntake::query()->create([
            'customer_id' => $customerA->id,
            'uploaded_by' => $userA->id,
            'source_type' => 'text',
            'status' => 'customer_draft',
            'delivery_date' => $deliveryDate,
            'parsed_payload' => [
                'po_number' => 'PO-AUTOSAVE-A1',
                'items' => [
                    ['raw_name' => 'Ayam PO', 'unit' => 'kg', 'quantity' => 5, 'po_unit_price' => 38000],
                    ['raw_name' => 'Barang Hapus', 'unit' => 'pcs', 'quantity' => 2, 'po_unit_price' => 15000],
                ],
            ],
        ]);

        // Tamu dan RS lain tidak dapat mengubah draf RS A
        $this->patchJson(route('portal.intakes.save-draft', $draft), ['items' => []])->assertUnauthorized();
        $this->actingAs($userB)
            ->patchJson(route('portal.intakes.save-draft', $draft), ['items' => []])
            ->assertForbidden();

        // RS A menghapus baris 1, mengubah qty baris 0, mengosongkan satuan (WIP), menambah baris baru, dan mencoba spoof harga
        $this->actingAs($userA)
            ->patchJson(route('portal.intakes.save-draft', $draft), [
                'delivery_date' => $deliveryDate,
                'notes' => 'Kirim jam 7 pagi',
                'items' => [
                    [
                        'source_index' => 0,
                        'raw_name' => 'Ayam Fillet Revisi',
                        'ingredient_id' => $ayam->id,
                        'unit' => '',
                        'quantity' => 7.5,
                        'po_unit_price' => 1,
                        'contract_price' => 1,
                        'notes' => 'Potong dadu',
                    ],
                    [
                        'source_index' => null,
                        'raw_name' => 'Wortel Tambahan',
                        'ingredient_id' => $wortel->id,
                        'unit' => 'kg',
                        'quantity' => 3,
                        'po_unit_price' => 999,
                        'notes' => null,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('items_count', 2);

        // Simulasi logout lalu login ulang: koreksi harus tetap ada dari database & harga tidak ter-spoof
        $this->post(route('logout'));
        $this->actingAs($userA)
            ->get(route('portal.orders.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('draftIntakes', 1)
                ->where('draftIntakes.0.id', $draft->id)
                ->where('draftIntakes.0.items_count', 2)
            );

        $this->actingAs($userA)
            ->get(route('portal.intakes.review', $draft))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('intake.notes', 'Kirim jam 7 pagi')
                ->where('matchedItems.0.source_index', 0)
                ->where('matchedItems.0.raw_name', 'Ayam Fillet Revisi')
                ->where('matchedItems.0.unit', '')
                ->where('matchedItems.0.quantity', 7.5)
                ->where('matchedItems.0.po_unit_price', 38000)
                ->where('matchedItems.0.contract_price', 40000)
                ->where('matchedItems.0.notes', 'Potong dadu')
                ->where('matchedItems.1.source_index', null)
                ->where('matchedItems.1.po_unit_price', null)
                ->where('matchedItems.1.ingredient_id', $wortel->id)
                ->missing('matchedItems.0.cost_price')
            );

        // Lengkapi satuan & kirim; setelah terkirim autosave wajib ditolak 409 Conflict
        $this->actingAs($userA)
            ->post(route('portal.intakes.submit', $draft), [
                'delivery_date' => $deliveryDate,
                'notes' => 'Kirim jam 7 pagi',
                'items' => [
                    ['source_index' => 0, 'raw_name' => 'Ayam Fillet Revisi', 'ingredient_id' => $ayam->id, 'unit' => 'kg', 'quantity' => 7.5, 'notes' => 'Potong dadu'],
                    ['source_index' => null, 'raw_name' => 'Wortel Tambahan', 'ingredient_id' => $wortel->id, 'unit' => 'kg', 'quantity' => 3],
                ],
            ])
            ->assertRedirect(route('portal.intakes.review', $draft));

        $this->actingAs($userA)
            ->patchJson(route('portal.intakes.save-draft', $draft), ['items' => []])
            ->assertStatus(409);
    }

    public function test_portal_invoices_page_exposes_official_payment_guide_contact(): void
    {
        $customer = Customer::factory()->create(['name' => 'RS Kontak Resmi', 'is_active' => true]);
        $user = User::factory()->customer($customer->id)->create();

        $this->actingAs($user)
            ->get('/portal/invoices')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('paymentGuide.phone_display', '+62 81 25 25 5334')
                ->where('paymentGuide.hours_label', fn ($value): bool => $value !== null && trim((string) $value) !== '')
            );
    }
}
