<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EndToEndCateringFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $produksi;

    private User $gudang;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mitra.daily_production_capacity' => 500]);

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
        $this->owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);
    }

    public function test_scenario_1_sufficient_stock_end_to_end_flow(): void
    {
        $beras = Ingredient::factory()->create([
            'name' => 'Beras E2E Cukup',
            'unit' => 'kg',
            'current_stock' => 25.0,
            'minimum_stock' => 5.0,
            'standard_price' => 15000,
            'is_active' => true,
        ]);
        IngredientStockTransaction::create([
            'ingredient_id' => $beras->id,
            'transaction_type' => 'in',
            'quantity' => 25.0,
            'transaction_date' => now()->toDateString(),
            'reference_type' => 'initial_stock',
            'reference_id' => $beras->id,
            'notes' => 'Saldo Awal E2E',
            'created_by' => $this->gudang->id,
        ]);

        // 1. Produksi buat Menu & Resep
        $this->actingAs($this->produksi)->post(route('products.store'), [
            'name' => 'Nasi Box E2E Cukup',
            'category' => 'Paket Utama',
            'selling_price' => 30000,
            'unit' => 'porsi',
            'is_active' => '1',
            'calories' => 540,
            'protein' => 26,
            'carbohydrates' => 64,
            'fat' => 14,
            'items' => [['ingredient_id' => $beras->id, 'quantity_per_unit' => 0.2, 'unit' => 'kg']],
        ])->assertRedirect();
        $product = Product::where('name', 'Nasi Box E2E Cukup')->firstOrFail();

        $this->actingAs($this->produksi)->put(route('products.recipe.update', $product), [
            'items' => [['ingredient_id' => $beras->id, 'quantity_per_unit' => 0.2, 'unit' => 'kg']],
        ])->assertRedirect();

        // 2. Admin buat Pelanggan (langsung terlihat) & Pesanan (50 porsi -> butuh 10 kg) -> Konfirmasi
        $this->actingAs($this->admin)->post(route('customers.store'), [
            'name' => 'Yayasan E2E Sejahtera',
            'phone' => '081234567890',
            'email' => 'yayasan@example.test',
            'address' => 'Jl. Fiktif Merdeka No. 10',
            'is_active' => '1',
        ])->assertRedirect(route('customers.index', ['search' => 'Yayasan E2E Sejahtera']));
        $customer = Customer::where('name', 'Yayasan E2E Sejahtera')->firstOrFail();

        $deliveryDate = now()->addDays(2)->toDateString();
        $this->actingAs($this->admin)->post(route('catering-orders.store'), [
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => $deliveryDate,
            'items' => [['product_id' => $product->id, 'quantity' => 50]],
        ])->assertRedirect();
        $order = CateringOrder::latest('id')->firstOrFail();
        $this->assertSame('pending', $order->status);

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'confirmed'])
            ->assertSessionHas('success');
        $this->assertSame('confirmed', $order->fresh()->status);

        // 3. Produksi lihat di Kalender & buat Rencana -> Ajukan MR
        $this->actingAs($this->produksi)
            ->get(route('production-plans.calendar', ['month' => now()->addDays(2)->month, 'year' => now()->addDays(2)->year]))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($this->produksi)->post(route('production-plans.store'), [
            'catering_order_id' => $order->id,
            'plan_date' => now()->toDateString(),
            'production_date' => $deliveryDate,
            'items' => [['product_id' => $product->id, 'planned_quantity' => 50]],
        ])->assertRedirect();
        $plan = ProductionPlan::latest('id')->firstOrFail();
        $planDetail = $plan->details()->firstOrFail();

        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-requests.store', $plan))
            ->assertRedirect();
        $mr = MaterialRequest::where('production_plan_id', $plan->id)->firstOrFail();
        $mrDetail = $mr->details()->firstOrFail();
        $this->assertEquals(ProductionPlanStatus::Draft, $plan->fresh()->status);

        // 4. Gudang kirim bahan penuh (10 kg) -> MR Terpenuhi, Rencana Dijadwalkan, stok 25 -> 15
        $this->actingAs($this->gudang)->post(route('material-requests.verify', $mr), [
            'items' => [['detail_id' => $mrDetail->id, 'issued_quantity' => 10.0]],
        ])->assertRedirect();
        $this->assertEquals(MaterialRequestStatus::Fulfilled, $mr->fresh()->resolvedStatus());
        $this->assertEquals(ProductionPlanStatus::Scheduled, $plan->fresh()->status);
        $this->assertEquals(15.0, (float) $beras->fresh()->current_stock);

        // 5. Admin ubah Pesanan ke Diproses -> Rencana otomatis Sedang Dimasak
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertSessionHas('success');
        $this->assertSame('processing', $order->fresh()->status);
        $this->assertEquals(ProductionPlanStatus::InProgress, $plan->fresh()->status);

        // 6. Produksi isi Realisasi penuh -> stok tetap 15 (tidak berkurang lagi), Rencana & Pesanan Selesai
        $this->actingAs($this->produksi)->post(route('production-plans.realization.store', $plan), [
            'production_date' => $deliveryDate,
            'items' => [['detail_id' => $planDetail->id, 'actual_quantity' => 50]],
            'material_usages' => [
                [
                    'ingredient_id' => $beras->id,
                    'planned_quantity' => 10.0,
                    'actual_quantity' => 9.8,
                    'remaining_quantity' => 0.0,
                    'waste_quantity' => 0.2,
                    'unit' => 'kg',
                    'notes' => 'Selesai tepat waktu',
                ],
            ],
        ])->assertRedirect(route('productions.index'));

        $this->assertEquals(ProductionPlanStatus::Completed, $plan->fresh()->status);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertEquals(15.0, (float) $beras->fresh()->current_stock);

        // 7. Owner monitoring & ekspor PDF
        $this->actingAs($this->owner)->get(route('owner.production-monitoring.index'))->assertOk();
        $pdfResp = $this->actingAs($this->owner)->get(route('export.data', ['module' => 'catering-orders', 'format' => 'pdf']));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
    }

    public function test_scenario_2_shortage_partial_stock_out_po_receipt_followup_return_and_stock_card_reconcile(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'CV Sumber Pangan Fiktif', 'is_active' => true]);
        $customer = Customer::factory()->create(['name' => 'Komunitas Fiktif Barat', 'is_active' => true]);
        $beras = Ingredient::factory()->create([
            'name' => 'Beras E2E Kurang',
            'unit' => 'kg',
            'current_stock' => 4.0, // Kurang dari kebutuhan 10 kg
            'minimum_stock' => 2.0,
            'standard_price' => 15000,
            'is_active' => true,
        ]);
        IngredientStockTransaction::create([
            'ingredient_id' => $beras->id,
            'transaction_type' => 'in',
            'quantity' => 4.0,
            'transaction_date' => now()->toDateString(),
            'reference_type' => 'initial_stock',
            'reference_id' => $beras->id,
            'notes' => 'Saldo Awal',
            'created_by' => $this->gudang->id,
        ]);

        $product = Product::factory()->create(['name' => 'Paket E2E Kurang', 'selling_price' => 28000, 'is_active' => true]);
        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $beras->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $today = now()->toDateString();
        $deliveryDate = now()->addDays(3)->toDateString();

        // 1. Order dikonfirmasi + Plan + MR (10 kg)
        $this->actingAs($this->admin)->post(route('catering-orders.store'), [
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $deliveryDate,
            'items' => [['product_id' => $product->id, 'quantity' => 50]],
        ])->assertRedirect();
        $order = CateringOrder::latest('id')->firstOrFail();
        $this->actingAs($this->admin)->patch(route('catering-orders.update-status', $order), ['status' => 'confirmed']);

        $this->actingAs($this->produksi)->post(route('production-plans.store'), [
            'catering_order_id' => $order->id,
            'plan_date' => $today,
            'production_date' => $deliveryDate,
            'items' => [['product_id' => $product->id, 'planned_quantity' => 50]],
        ])->assertRedirect();
        $plan = ProductionPlan::latest('id')->firstOrFail();
        $planDetail = $plan->details()->firstOrFail();

        $this->actingAs($this->produksi)->post(route('production-plans.material-requests.store', $plan))->assertRedirect();
        $mr = MaterialRequest::where('production_plan_id', $plan->id)->firstOrFail();
        $mrDetail = $mr->details()->firstOrFail();

        // 2. Gudang stock-out sebagian 4 kg -> Terpenuhi Sebagian, Plan tetap Draft
        $this->actingAs($this->gudang)->post(route('material-requests.verify', $mr), [
            'items' => [['detail_id' => $mrDetail->id, 'issued_quantity' => 4.0]],
        ])->assertRedirect();
        $this->assertEquals(MaterialRequestStatus::PartiallyFulfilled, $mr->fresh()->resolvedStatus());
        $this->assertEquals(0.0, (float) $beras->fresh()->current_stock);

        // Skenario 3: Admin coba Diproses saat bahan kurang 6 kg -> ditolak UI & backend!
        $this->actingAs($this->admin)->get(route('catering-orders.show', $order))
            ->assertOk()
            ->assertSee('Belum dapat diproses. Kekurangan: Beras E2E Kurang 6 kg.');
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertSessionHasErrors([
                'status' => 'Belum dapat diproses. Kekurangan: Beras E2E Kurang 6 kg.',
            ]);
        $this->assertSame('confirmed', $order->fresh()->status);

        // 3. Gudang buat PO terhubung MR -> Admin buat draft Penerimaan -> Gudang konfirmasi Penerimaan
        $this->actingAs($this->gudang)->post(route('purchase-orders.store'), [
            'vendor_id' => $supplier->id,
            'material_request_id' => $mr->id,
            'order_date' => $today,
            'expected_date' => $deliveryDate,
            'items' => [['ingredient_id' => $beras->id, 'quantity' => 10, 'price' => 15000]],
        ])->assertRedirect();
        $po = PurchaseOrder::latest('id')->firstOrFail();
        $po->update(['status' => PurchaseOrderStatus::Ordered]);

        $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'receipt_date' => $today,
            'items' => [['ingredient_id' => $beras->id, 'good_quantity' => 10, 'damaged_quantity' => 0, 'unit' => 'kg', 'unit_price' => 15000]],
        ])->assertRedirect();
        $receipt = MaterialReceipt::latest('id')->firstOrFail();
        $this->assertSame(MaterialReceiptStatus::PendingConfirmation->value, $receipt->status);
        $this->assertEquals(0.0, (float) $beras->fresh()->current_stock);

        $this->actingAs($this->gudang)->post(route('material-receipts.confirm', $receipt))->assertRedirect();
        $this->assertEquals(10.0, (float) $beras->fresh()->current_stock);

        // 4. Gudang kirim sisa bahan 6 kg pada MR yang sama -> MR Terpenuhi & Plan Dijadwalkan
        $this->actingAs($this->gudang)->post(route('material-requests.verify', $mr), [
            'items' => [['detail_id' => $mrDetail->id, 'issued_quantity' => 6.0]],
        ])->assertRedirect();
        $this->assertSame(1, MaterialRequest::where('production_plan_id', $plan->id)->count());
        $this->assertEquals(MaterialRequestStatus::Fulfilled, $mr->fresh()->resolvedStatus());
        $this->assertEquals(ProductionPlanStatus::Scheduled, $plan->fresh()->status);
        $this->assertEquals(4.0, (float) $beras->fresh()->current_stock);

        // 5. Admin ubah Pesanan ke Diproses -> Plan Sedang Dimasak
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order), ['status' => 'processing'])
            ->assertSessionHas('success');
        $this->assertEquals(ProductionPlanStatus::InProgress, $plan->fresh()->status);

        // 6. Produksi isi Realisasi penuh + sisa layak pakai 1 kg -> Gudang konfirmasi pengembalian (+1 kg -> 5.0 kg)
        $this->actingAs($this->produksi)->post(route('production-plans.realization.store', $plan), [
            'production_date' => $deliveryDate,
            'items' => [['detail_id' => $planDetail->id, 'actual_quantity' => 50]],
            'material_usages' => [
                [
                    'ingredient_id' => $beras->id,
                    'planned_quantity' => 10.0,
                    'actual_quantity' => 9.0,
                    'remaining_quantity' => 1.0,
                    'waste_quantity' => 0.0,
                    'unit' => 'kg',
                    'notes' => 'Sisa 1 kg masih tersegel rapi',
                ],
            ],
        ])->assertRedirect(route('productions.index'));

        $this->assertEquals(ProductionPlanStatus::Completed, $plan->fresh()->status);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertEquals(4.0, (float) $beras->fresh()->current_stock);

        $usage = ProductionMaterialUsage::where('production_plan_id', $plan->id)->firstOrFail();
        $this->assertEquals(1.0, (float) $usage->remaining_quantity);

        // Gudang memantau catatan sisa bahan secara read-only (stok gudang tidak berubah)
        $this->actingAs($this->gudang)->get(route('material-returns.index'))->assertOk()->assertSee($plan->plan_number);
        $this->assertEquals(4.0, (float) $beras->fresh()->current_stock);

        // 7. Rekonsiliasi Kartu Stok: IN (4 + 10 = 14) - OUT (4 + 6 = 10) == 4.0!
        $totalIn = (float) IngredientStockTransaction::where('ingredient_id', $beras->id)->where('transaction_type', 'in')->sum('quantity');
        $totalOut = (float) IngredientStockTransaction::where('ingredient_id', $beras->id)->where('transaction_type', 'out')->sum('quantity');
        $this->assertEquals(14.0, $totalIn);
        $this->assertEquals(10.0, $totalOut);
        $this->assertEquals(round($totalIn - $totalOut, 3), (float) $beras->fresh()->current_stock);
    }

    public function test_scenario_4_daily_capacity_full_and_scenario_5_cross_role_matrix(): void
    {
        $customer = Customer::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['is_active' => true]);
        $targetDate = now()->addDays(5)->toDateString();

        // Skenario 4: Kapasitas penuh (450 + 100 > 500)
        $this->actingAs($this->admin)->post(route('catering-orders.store'), [
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => $targetDate,
            'items' => [['product_id' => $product->id, 'quantity' => 450]],
        ])->assertRedirect();
        $orderA = CateringOrder::latest('id')->firstOrFail();
        $this->actingAs($this->admin)->patch(route('catering-orders.update-status', $orderA), ['status' => 'confirmed'])->assertSessionHas('success');

        $this->actingAs($this->admin)->post(route('catering-orders.store'), [
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => $targetDate,
            'items' => [['product_id' => $product->id, 'quantity' => 100]],
        ])->assertRedirect()->assertSessionHas('warning');
        $orderB = CateringOrder::latest('id')->firstOrFail();

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $orderB), ['status' => 'confirmed'])
            ->assertSessionHasErrors('capacity');

        // Batalkan A -> B bisa dikonfirmasi
        $this->actingAs($this->admin)->patch(route('catering-orders.update-status', $orderA), ['status' => 'cancelled'])->assertSessionHas('success');
        $this->actingAs($this->admin)->patch(route('catering-orders.update-status', $orderB), ['status' => 'confirmed'])->assertSessionHas('success');

        // Skenario 5: Matriks lintas role
        $this->actingAs($this->admin)->get(route('products.create'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('stock-adjustments.create'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('productions.create'))->assertForbidden();

        $this->actingAs($this->gudang)->get(route('customers.index'))->assertForbidden();
        $this->actingAs($this->gudang)->get(route('material-receipts.create'))->assertForbidden();
        $this->actingAs($this->gudang)->get(route('products.create'))->assertForbidden();

        $this->actingAs($this->produksi)->get(route('customers.index'))->assertForbidden();
        $this->actingAs($this->produksi)->get(route('stock-adjustments.create'))->assertForbidden();
        $this->actingAs($this->produksi)->get(route('material-receipts.create'))->assertForbidden();

        $this->actingAs($this->owner)->get(route('customers.index'))->assertForbidden();
        $this->actingAs($this->owner)->post(route('catering-orders.store'))->assertForbidden();
        $this->actingAs($this->owner)->post(route('products.store'))->assertForbidden();
        $this->actingAs($this->owner)->post(route('stock-adjustments.store'))->assertForbidden();
    }
}
