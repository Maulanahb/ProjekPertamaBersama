<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\CustomerItemPrice;
use App\Models\Ingredient;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPortalIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_order_from_catalog_upload_wa_text_and_cannot_access_other_hospital_data(): void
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

        // 1. RS A akses dashboard & katalog -> 200 & harga kontrak 41.000 (tanpa bocorkan harga beli modal)
        $this->actingAs($userA)->get(route('portal.dashboard'))->assertOk();
        $catalogRes = $this->actingAs($userA)->get(route('portal.catalog'))->assertOk();
        $catalogRes->assertDontSee('35000');

        // 2. RS A kirim order langsung dari katalog dengan qty desimal 12.5 kg
        $this->actingAs($userA)->post(route('portal.orders.store-catalog'), [
            'delivery_date' => now()->addDay()->toDateString(),
            'external_po_number' => 'PO-RSA-77',
            'notes' => 'Kirim jam 05.30',
            'items' => [
                ['ingredient_id' => $ayam->id, 'quantity' => 12.5, 'notes' => 'potong dadu'],
            ],
        ])->assertRedirect();

        $orderA = SupplyOrder::query()->where('customer_id', $rsA->id)->first();
        $this->assertNotNull($orderA);
        $this->assertEquals(12.5 * 41000, (float) $orderA->total_sell_amount);

        // 3. RS A kirim teks WA lewat portal -> masuk customer_draft dulu agar bisa crosscheck tabel
        $intakeResponse = $this->actingAs($userA)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'delivery_date' => now()->addDay()->toDateString(),
            'raw_text' => "PO-RSA-78\n- ayam dada/paha 8,5 kg",
        ]);

        $intakeA = OrderIntake::query()->where('customer_id', $rsA->id)->firstOrFail();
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

        // 4. RS A merevisi qty (8.5 -> 11.5) dan konfirmasi kirim ke PT MAS
        $this->actingAs($userA)->post(route('portal.intakes.submit', $draft), [
            'external_po_number' => 'PO-REV-01-FIX',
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
        ])->assertRedirect(route('portal.dashboard'));

        $draft->refresh();
        $this->assertSame('needs_review', $draft->status);
        $this->assertSame('PO-REV-01-FIX', $draft->external_po_number);
        $verifiedItems = $draft->parsed_payload['verified_items'] ?? [];
        $this->assertCount(1, $verifiedItems);
        $this->assertEquals(11.5, $verifiedItems[0]['quantity']);
        $this->assertEquals(41000.0, $verifiedItems[0]['contract_price']);

        // 5. Setelah dikirim RS A, Admin bisa membuka halaman review & melihat qty hasil revisi 11.5
        $adminReview = $this->actingAs($admin)
            ->get(route('order-intakes.review', $draft))
            ->assertOk();
        $adminReview->assertSee('PO-REV-01-FIX');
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

    public function test_hospital_api_endpoint_creates_supply_order_scoped_to_authenticated_customer(): void
    {
        $rs = Customer::query()->create(['name' => 'RS API Bali', 'email' => 'api@rsbali.test', 'city' => 'Denpasar', 'is_active' => true]);
        $apiUser = User::factory()->create(['role' => UserRole::Customer, 'customer_id' => $rs->id]);

        $ayam = Ingredient::query()->create([
            'name' => 'ayam dada/paha',
            'category' => 'Hewani & Frozen',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'current_stock' => 50,
            'standard_price' => 35000,
            'selling_price' => 42500,
            'is_active' => true,
        ]);

        Sanctum::actingAs($apiUser, ['supply-orders:create']);

        $response = $this->withHeader('Idempotency-Key', 'simrs-bali-901')
            ->postJson('/api/v1/supply-orders', [
                'external_po_number' => 'SIMRS-BALI-901',
                'delivery_date' => now()->addDay()->toDateString(),
                'items' => [
                    ['ingredient_id' => $ayam->id, 'quantity' => 10.5, 'notes' => 'beku'],
                ],
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.customer_id', $rs->id)
            ->assertJsonPath('data.external_po_number', 'SIMRS-BALI-901');

        $this->assertDatabaseHas('supply_orders', [
            'customer_id' => $rs->id,
            'external_po_number' => 'SIMRS-BALI-901',
            'source_type' => 'api',
        ]);
    }
}
