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

        // 3. RS A kirim teks WA lewat portal -> masuk order_intakes milik RS A
        $this->actingAs($userA)->post(route('portal.orders.store-intake'), [
            'source_type' => 'text',
            'delivery_date' => now()->addDay()->toDateString(),
            'raw_text' => "PO-RSA-78\n- ayam dada/paha 8,5 kg",
        ])->assertRedirect();

        $this->assertDatabaseHas('order_intakes', [
            'customer_id' => $rsA->id,
            'source_type' => 'text',
            'status' => 'needs_review',
        ]);

        // 4. Isolasi ketat: RS B mencoba membuka order RS A, lampiran RS A, dan invoice RS A -> semua 403!
        $this->actingAs($userB)->get(route('portal.orders.show', $orderA))->assertForbidden();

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

        $intakeA = OrderIntake::query()->where('customer_id', $rsA->id)->firstOrFail();
        $this->actingAs($userB)->get(route('order-intakes.file', $intakeA))->assertForbidden();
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
