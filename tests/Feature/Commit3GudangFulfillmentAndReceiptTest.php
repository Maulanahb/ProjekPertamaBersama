<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Commit3GudangFulfillmentAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gudang;

    private User $produksi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);
    }

    public function test_gudang_cannot_create_or_edit_material_receipts_and_confirmation_is_single_shot(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Supplier Gudang Fiktif', 'is_active' => true]);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Gula Pasir Fiktif',
            'unit' => 'kg',
            'current_stock' => 10.0,
            'minimum_stock' => 2.0,
            'is_active' => true,
        ]);

        // Gudang ditolak 403 saat create/store penerimaan bahan
        $this->actingAs($this->gudang)->get(route('material-receipts.create'))->assertForbidden();
        $this->actingAs($this->gudang)->post(route('material-receipts.store'), [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'items' => [
                ['ingredient_id' => $ingredient->id, 'good_quantity' => 5, 'damaged_quantity' => 0, 'unit' => 'kg', 'unit_price' => 14000],
            ],
        ])->assertForbidden();

        // Admin membuat penerimaan langsung: 6 baik, 2 rusak -> stok belum berubah
        $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'items' => [
                [
                    'ingredient_id' => $ingredient->id,
                    'good_quantity' => 6,
                    'damaged_quantity' => 2,
                    'damaged_condition' => MaterialCondition::Rusak->value,
                    'unit' => 'kg',
                    'unit_price' => 14000,
                ],
            ],
        ])->assertRedirect();

        $receipt = MaterialReceipt::latest('id')->firstOrFail();
        $this->assertSame(MaterialReceiptStatus::PendingConfirmation->value, $receipt->status);
        $this->assertEquals(10.0, (float) $ingredient->fresh()->current_stock);

        // Gudang ditolak edit/update penerimaan
        $this->actingAs($this->gudang)->get(route('material-receipts.edit', $receipt))->assertForbidden();
        $this->actingAs($this->gudang)->put(route('material-receipts.update', $receipt), [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'items' => [
                ['ingredient_id' => $ingredient->id, 'good_quantity' => 6, 'damaged_quantity' => 0, 'unit' => 'kg', 'unit_price' => 14000],
            ],
        ])->assertForbidden();

        // Gudang konfirmasi penerimaan -> stok bertambah tepat +6 kg (barang rusak 2 kg tidak masuk stok)
        $this->actingAs($this->gudang)->post(route('material-receipts.confirm', $receipt))->assertRedirect();
        $this->assertSame(MaterialReceiptStatus::Confirmed->value, $receipt->fresh()->status);
        $this->assertEquals(16.0, (float) $ingredient->fresh()->current_stock);

        // Konfirmasi ganda ditolak & stok tidak bertambah dua kali
        $this->actingAs($this->gudang)->post(route('material-receipts.confirm', $receipt))
            ->assertRedirect()
            ->assertSessionHasErrors('status');
        $this->assertEquals(16.0, (float) $ingredient->fresh()->current_stock);
    }

    public function test_gudang_reject_receipt_requires_reason_does_not_change_stock_and_blocks_reconfirm(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Supplier Tolak Fiktif', 'is_active' => true]);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Tepung Terigu Fiktif',
            'unit' => 'kg',
            'current_stock' => 8.0,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'items' => [
                ['ingredient_id' => $ingredient->id, 'good_quantity' => 5, 'damaged_quantity' => 0, 'unit' => 'kg', 'unit_price' => 12000],
            ],
        ])->assertRedirect();

        $receipt = MaterialReceipt::latest('id')->firstOrFail();

        // Tolak tanpa alasan ditolak validasi
        $this->actingAs($this->gudang)->post(route('material-receipts.reject', $receipt), [
            'rejection_reason' => '',
        ])->assertSessionHasErrors('rejection_reason');

        // Tolak dengan alasan sah
        $this->actingAs($this->gudang)->post(route('material-receipts.reject', $receipt), [
            'rejection_reason' => 'Barang berjamur dan kemasan sobek saat tiba di gudang.',
        ])->assertRedirect();

        $receipt->refresh();
        $this->assertSame(MaterialReceiptStatus::Rejected->value, $receipt->status);
        $this->assertEquals(8.0, (float) $ingredient->fresh()->current_stock);

        // Tidak dapat dikonfirmasi ulang setelah ditolak
        $this->actingAs($this->gudang)->post(route('material-receipts.confirm', $receipt))
            ->assertRedirect()
            ->assertSessionHasErrors('status');
        $this->assertEquals(8.0, (float) $ingredient->fresh()->current_stock);
    }

    public function test_partial_stock_out_po_receipt_and_followup_stock_out_on_same_mr_reconciles_stock_card(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Supplier Beras Fiktif', 'is_active' => true]);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Rojolele Fiktif',
            'unit' => 'kg',
            'current_stock' => 4.0, // Kurang! Rencana butuh 10 kg
            'minimum_stock' => 2.0,
            'standard_price' => 15000,
            'is_active' => true,
        ]);
        // Catat saldo awal agar Kartu Stok 100% rekonsiliasi dari awal
        IngredientStockTransaction::create([
            'ingredient_id' => $ingredient->id,
            'transaction_type' => 'in',
            'quantity' => 4.0,
            'transaction_date' => now()->toDateString(),
            'reference_type' => 'initial_stock',
            'reference_id' => $ingredient->id,
            'notes' => 'Saldo Awal',
            'created_by' => $this->gudang->id,
        ]);

        $product = Product::factory()->create(['name' => 'Nasi Liwet Fiktif', 'is_active' => true]);
        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $today = now()->toDateString();
        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-GUDANG-001',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::Draft,
            'created_by' => $this->produksi->id,
        ]);
        ProductionPlanDetail::create(array_merge([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 50, // butuh 10 kg
        ], ProductionPlanDetail::buildSnapshotAttributes($product, 50)));

        // 1. Produksi ajukan MR (10 kg)
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-requests.store', $plan))
            ->assertRedirect();

        $mr = MaterialRequest::where('production_plan_id', $plan->id)->firstOrFail();
        $detail = $mr->details()->firstOrFail();
        $this->assertEquals(MaterialRequestStatus::Pending, $mr->resolvedStatus());
        $this->assertEquals(ProductionPlanStatus::Draft, $plan->fresh()->status);

        // 2. Gudang setujui dulu tanpa kirim -> status ApprovedWaitingDelivery, stok tidak berkurang
        $this->actingAs($this->gudang)
            ->post(route('material-requests.approve', $mr), ['notes' => 'Siap kirim bertahap'])
            ->assertRedirect(route('material-requests.show', $mr));
        $this->assertEquals(MaterialRequestStatus::ApprovedWaitingDelivery, $mr->fresh()->resolvedStatus());
        $this->assertEquals(4.0, (float) $ingredient->fresh()->current_stock);

        // 3. Gudang kirim sebagian (4 kg dari 10 kg) -> Terpenuhi Sebagian, rencana MASIH Draft
        $this->actingAs($this->gudang)
            ->post(route('material-requests.verify', $mr), [
                'items' => [
                    ['detail_id' => $detail->id, 'issued_quantity' => 4.0],
                ],
                'notes' => 'Kirim tahap 1',
            ])
            ->assertRedirect(route('material-requests.show', $mr));

        $mr->refresh();
        $detail->refresh();
        $this->assertEquals(MaterialRequestStatus::PartiallyFulfilled, $mr->resolvedStatus());
        $this->assertEquals(4.0, (float) $detail->issued_quantity);
        $this->assertEquals(6.0, $detail->remainingQuantity());
        $this->assertEquals(0.0, (float) $ingredient->fresh()->current_stock);
        $this->assertEquals(ProductionPlanStatus::Draft, $plan->fresh()->status);

        // Stok 0 -> mencoba kirim 1 kg lagi ditolak (anti stok negatif)
        $this->actingAs($this->gudang)
            ->post(route('material-requests.verify', $mr), [
                'items' => [
                    ['detail_id' => $detail->id, 'issued_quantity' => 1.0],
                ],
            ])
            ->assertSessionHasErrors("items.{$detail->id}.issued_quantity");
        $this->assertEquals(0.0, (float) $ingredient->fresh()->current_stock);

        // 4. Gudang buat PO dari sisa kekurangan MR (terhubung material_request_id)
        $this->actingAs($this->gudang)
            ->get(route('purchase-orders.create', ['material_request_id' => $mr->id]))
            ->assertOk()
            ->assertSee('#MR-');

        $this->actingAs($this->gudang)
            ->post(route('purchase-orders.store'), [
                'vendor_id' => $supplier->id,
                'material_request_id' => $mr->id,
                'order_date' => $today,
                'expected_date' => $today,
                'items' => [
                    ['ingredient_id' => $ingredient->id, 'quantity' => 10, 'price' => 15000],
                ],
            ])
            ->assertRedirect();

        $po = PurchaseOrder::latest('id')->firstOrFail();
        $this->assertSame($mr->id, $po->material_request_id);
        $po->update(['status' => PurchaseOrderStatus::Ordered]);

        // 5. Admin catat Penerimaan Bahan dari PO (10 kg baik) -> Gudang konfirmasi -> stok jadi 10 kg
        $this->actingAs($this->admin)
            ->post(route('material-receipts.store'), [
                'purchase_order_id' => $po->id,
                'supplier_id' => $supplier->id,
                'receipt_date' => $today,
                'items' => [
                    ['ingredient_id' => $ingredient->id, 'good_quantity' => 10, 'damaged_quantity' => 0, 'unit' => 'kg', 'unit_price' => 15000],
                ],
            ])
            ->assertRedirect();

        $receipt = MaterialReceipt::latest('id')->firstOrFail();
        $this->actingAs($this->gudang)->post(route('material-receipts.confirm', $receipt))->assertRedirect();
        $this->assertEquals(10.0, (float) $ingredient->fresh()->current_stock);

        // 6. Gudang "Kirim Sisa Bahan" (6 kg) pada MR YANG SAMA (tanpa buat MR baru!)
        $this->actingAs($this->gudang)
            ->post(route('material-requests.verify', $mr), [
                'items' => [
                    ['detail_id' => $detail->id, 'issued_quantity' => 6.0],
                ],
                'notes' => 'Kirim susulan tahap 2',
            ])
            ->assertRedirect(route('material-requests.show', $mr));

        $mr->refresh();
        $detail->refresh();
        $this->assertSame(1, MaterialRequest::where('production_plan_id', $plan->id)->count());
        $this->assertEquals(MaterialRequestStatus::Fulfilled, $mr->resolvedStatus());
        $this->assertEquals(10.0, (float) $detail->issued_quantity);
        $this->assertEquals(0.0, $detail->remainingQuantity());
        $this->assertEquals(4.0, (float) $ingredient->fresh()->current_stock);

        // Rencana otomatis berubah menjadi Dijadwalkan setelah MR Terpenuhi!
        $this->assertEquals(ProductionPlanStatus::Scheduled, $plan->fresh()->status);

        // Stock-out dobel setelah Terpenuhi ditolak
        $this->actingAs($this->gudang)
            ->post(route('material-requests.verify', $mr), [
                'items' => [
                    ['detail_id' => $detail->id, 'issued_quantity' => 1.0],
                ],
            ])
            ->assertSessionHasErrors('status');
        $this->assertEquals(4.0, (float) $ingredient->fresh()->current_stock);

        // Riwayat stock-out awal & susulan tercatat terpisah (2 baris OUT)
        $outTxs = IngredientStockTransaction::where('reference_type', 'material_request')
            ->where('reference_id', $mr->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $outTxs);
        $this->assertEquals(4.0, (float) $outTxs[0]->quantity);
        $this->assertEquals(6.0, (float) $outTxs[1]->quantity);

        // Rekonsiliasi Kartu Stok: total IN (4 + 10 = 14) - total OUT (4 + 6 = 10) == current_stock (4.0)
        $totalIn = (float) IngredientStockTransaction::where('ingredient_id', $ingredient->id)
            ->where('transaction_type', 'in')
            ->sum('quantity');
        $totalOut = (float) IngredientStockTransaction::where('ingredient_id', $ingredient->id)
            ->where('transaction_type', 'out')
            ->sum('quantity');
        $this->assertEquals(round($totalIn - $totalOut, 3), (float) $ingredient->fresh()->current_stock);
    }

    public function test_gudang_confirms_production_material_return_once_and_non_gudang_is_forbidden(): void
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Minyak Goreng Fiktif',
            'unit' => 'liter',
            'current_stock' => 5.0,
            'is_active' => true,
        ]);
        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-RET-001',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);
        $usage = ProductionMaterialUsage::create([
            'production_plan_id' => $plan->id,
            'ingredient_id' => $ingredient->id,
            'planned_quantity' => 3.0,
            'actual_quantity' => 2.0,
            'difference_quantity' => -1.0,
            'remaining_quantity' => 1.0,
            'waste_quantity' => 0.0,
            'return_status' => 'pending_return',
            'unit' => 'liter',
            'recorded_by' => $this->produksi->id,
        ]);

        // Admin & Produksi ditolak 403
        $this->actingAs($this->admin)->post(route('material-usages.confirm-return', $usage))->assertForbidden();
        $this->actingAs($this->produksi)->post(route('material-usages.confirm-return', $usage))->assertForbidden();

        // Gudang konfirmasi -> stok +1.0 L tepat sekali & Kartu Stok tercatat
        $this->actingAs($this->gudang)
            ->post(route('material-usages.confirm-return', $usage), ['return_notes' => 'Kemasan tersegel baik'])
            ->assertRedirect(route('production-plans.material-usages.show', $plan));

        $usage->refresh();
        $this->assertSame('returned', $usage->return_status);
        $this->assertEquals(6.0, (float) $ingredient->fresh()->current_stock);
        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $ingredient->id,
            'transaction_type' => 'in',
            'reference_type' => 'material_return',
            'reference_id' => $usage->id,
            'quantity' => 1.0,
        ]);

        // Konfirmasi ganda ditolak & stok tidak bertambah lagi
        $this->actingAs($this->gudang)
            ->post(route('material-usages.confirm-return', $usage))
            ->assertSessionHasErrors('return_status');
        $this->assertEquals(6.0, (float) $ingredient->fresh()->current_stock);
    }
}
