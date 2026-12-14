<?php

namespace Tests\Feature;

use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaterialReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gudang;

    private User $produksi;

    private User $owner;

    private Supplier $vendor;

    private Ingredient $ingredient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $this->owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->vendor = Supplier::factory()->create([
            'name' => 'PT Agrikultur Nusantara',
            'is_active' => true,
        ]);

        $this->ingredient = Ingredient::factory()->create([
            'name' => 'Kentang Dieng Super',
            'unit' => 'kg',
            'current_stock' => 10,
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('material-receipts.index'))->assertRedirect(route('login'));
        $this->get(route('material-receipts.create'))->assertRedirect(route('login'));
    }

    public function test_only_admin_can_access_create_receipt_page_and_gudang_is_forbidden(): void
    {
        $this->actingAs($this->gudang)
            ->get(route('material-receipts.create'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('material-receipts.create'))
            ->assertOk()
            ->assertSee('Catat Penerimaan Bahan Baku');
    }

    public function test_produksi_and_owner_cannot_access_create_receipt_page(): void
    {
        $this->actingAs($this->produksi)
            ->get(route('material-receipts.create'))
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->get(route('material-receipts.create'))
            ->assertForbidden();
    }

    public function test_gudang_can_record_physical_receipt_with_conditions(): void
    {
        $po = PurchaseOrder::create([
            'vendor_id' => $this->vendor->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-20261027-0001',
            'order_date' => now()->format('Y-m-d'),
            'expected_date' => now()->addDays(2)->format('Y-m-d'),
            'status' => PurchaseOrderStatus::Ordered,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 12000,
            'subtotal' => 240000,
        ]);

        $payload = [
            'purchase_order_id' => $po->id,
            'receipt_date' => now()->format('Y-m-d'),
            'notes' => 'Diterima dari ekspedisi truk sayur',
            'items' => [
                [
                    'ingredient_id' => $this->ingredient->id,
                    'quantity' => 18,
                    'unit' => 'kg',
                    'condition' => 'baik',
                    'notes' => '18 kg mulus',
                ],
                [
                    'ingredient_id' => $this->ingredient->id,
                    'quantity' => 2,
                    'unit' => 'kg',
                    'condition' => 'rusak',
                    'notes' => '2 kg busuk di jalan',
                ],
            ],
        ];

        $response = $this->actingAs($this->admin)
            ->post(route('material-receipts.store'), $payload);

        $response->assertRedirect();
        $this->assertDatabaseHas('material_receipts', [
            'purchase_order_id' => $po->id,
            'created_by' => $this->admin->id,
            'status' => 'pending_confirmation',
        ]);

        $receipt = MaterialReceipt::where('purchase_order_id', $po->id)->firstOrFail();

        // Stok dan PO belum berubah sebelum konfirmasi Gudang
        $this->assertEquals(PurchaseOrderStatus::Ordered, $po->fresh()->status);

        // Gudang mengonfirmasi penerimaan
        $this->actingAs($this->gudang)
            ->post(route('material-receipts.confirm', $receipt))
            ->assertRedirect();

        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 18,
            'condition' => 'baik',
        ]);

        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 2,
            'condition' => 'rusak',
        ]);

        // PO status diperbarui menjadi Diterima Sebagian karena 2 kg rusak belum terpenuhi (P2-3)
        $this->assertEquals(PurchaseOrderStatus::PartiallyReceived, $po->fresh()->status);
    }

    public function test_backfill_command_creates_historical_receipt_without_modifying_current_stock(): void
    {
        $this->ingredient->update(['current_stock' => 50]);

        $po = PurchaseOrder::create([
            'vendor_id' => $this->vendor->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-20261130-0001',
            'order_date' => '2026-11-30',
            'expected_date' => '2026-12-01',
            'status' => PurchaseOrderStatus::Received,
            'total_amount' => 300000,
        ]);

        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 20,
            'unit' => 'kg',
            'price' => 15000,
            'subtotal' => 300000,
        ]);

        $this->assertDatabaseCount('material_receipts', 0);

        $this->artisan('purchase-orders:backfill-receipts')->assertSuccessful();

        $this->assertDatabaseCount('material_receipts', 1);
        $this->assertDatabaseHas('material_receipts', [
            'purchase_order_id' => $po->id,
        ]);
        $this->assertDatabaseHas('material_receipt_details', [
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 20,
            'condition' => 'baik',
        ]);

        // Saldo stok tidak digandakan
        $this->assertEquals(50.0, (float) $this->ingredient->fresh()->current_stock);

        // Idempoten saat dijalankan ulang
        $this->artisan('purchase-orders:backfill-receipts')->assertSuccessful();
        $this->assertDatabaseCount('material_receipts', 1);
    }

    public function test_admin_can_record_standalone_receipt_and_gudang_confirms_to_add_stock(): void
    {
        $this->ingredient->update(['current_stock' => 0]);

        $response = $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'purchase_order_id' => null,
            'receipt_date' => now()->format('Y-m-d'),
            'notes' => 'Pembelian langsung pasar tanpa PO',
            'items' => [
                [
                    'ingredient_id' => $this->ingredient->id,
                    'quantity' => 5,
                    'unit' => 'kg',
                    'condition' => 'baik',
                    'notes' => 'Segar',
                ],
            ],
        ]);

        $response->assertRedirect();
        $receipt = MaterialReceipt::whereNull('purchase_order_id')->latest('id')->firstOrFail();

        $this->assertDatabaseHas('material_receipts', [
            'id' => $receipt->id,
            'purchase_order_id' => null,
            'created_by' => $this->admin->id,
            'status' => 'pending_confirmation',
        ]);
        $this->assertEquals(0.0, (float) $this->ingredient->fresh()->current_stock);

        // Gudang mengonfirmasi penerimaan langsung -> stok baru bertambah
        $this->actingAs($this->gudang)
            ->post(route('material-receipts.confirm', $receipt))
            ->assertRedirect();

        $this->assertEquals(5.0, (float) $this->ingredient->fresh()->current_stock);
        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $this->ingredient->id,
            'transaction_type' => 'in',
            'quantity' => 5,
            'reference_type' => 'material_receipt',
            'reference_id' => $receipt->id,
        ]);
    }
}
