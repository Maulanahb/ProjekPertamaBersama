<?php

namespace Tests\Feature;

use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\CateringOrderDetail;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestDetail;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Commit6CapacityAndNumericValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $produksi;

    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mitra.daily_production_capacity' => 500]);

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
    }

    public function test_daily_capacity_rejects_5000_portions_and_exact_overflow_and_cancel_frees_capacity(): void
    {
        $customer = Customer::factory()->create(['name' => 'PT Kapasitas Fiktif', 'is_active' => true]);
        $product = Product::factory()->create(['name' => 'Paket Kapasitas', 'selling_price' => 25000, 'is_active' => true]);

        $targetCarbon = now()->addDays(2);
        $targetDate = $targetCarbon->toDateString();
        $targetDateLabel = $targetCarbon->copy()->locale('id')->translatedFormat('d F Y');
        $today = now()->toDateString();

        // 1. Pesanan 5.000 porsi pada kapasitas 500 -> Draft tersimpan dengan warning, tetapi Konfirmasi ditolak!
        $this->actingAs($this->admin)
            ->post(route('catering-orders.store'), [
                'customer_id' => $customer->id,
                'order_date' => $today,
                'delivery_date' => $targetDate,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 5000],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $giantOrder = CateringOrder::latest('id')->firstOrFail();
        $this->assertSame('pending', $giantOrder->status);

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $giantOrder), ['status' => 'confirmed'])
            ->assertSessionHasErrors([
                'capacity' => "Kapasitas produksi {$targetDateLabel} penuh. Terpakai 0 dari 500 porsi, pesanan ini membutuhkan 5.000 porsi.",
            ]);
        $this->assertSame('pending', $giantOrder->fresh()->status);

        // 2. Pesanan pertama 480 porsi dikonfirmasi -> berhasil (terpakai 480/500)
        $order480 = CateringOrder::create([
            'order_number' => 'ORD-CAP-0480',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $targetDate,
            'status' => 'pending',
            'total_amount' => 12000000,
            'created_by' => $this->admin->id,
        ]);
        CateringOrderDetail::create([
            'catering_order_id' => $order480->id,
            'product_id' => $product->id,
            'quantity' => 480,
            'unit_price' => 25000,
            'subtotal' => 12000000,
        ]);

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order480), ['status' => 'confirmed'])
            ->assertSessionHas('success');
        $this->assertSame('confirmed', $order480->fresh()->status);

        // 3. Pesanan kedua 100 porsi -> ditolak dengan pesan eksak (terpakai 480 dari 500, butuh 100)
        $order100 = CateringOrder::create([
            'order_number' => 'ORD-CAP-0100',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $targetDate,
            'status' => 'pending',
            'total_amount' => 2500000,
            'created_by' => $this->admin->id,
        ]);
        CateringOrderDetail::create([
            'catering_order_id' => $order100->id,
            'product_id' => $product->id,
            'quantity' => 100,
            'unit_price' => 25000,
            'subtotal' => 2500000,
        ]);

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order100), ['status' => 'confirmed'])
            ->assertSessionHasErrors([
                'capacity' => "Kapasitas produksi {$targetDateLabel} penuh. Terpakai 480 dari 500 porsi, pesanan ini membutuhkan 100 porsi.",
            ]);
        $this->assertSame('pending', $order100->fresh()->status);

        // 4. Pembatalan pesanan 480 membebaskan kuota kapasitas -> pesanan 100 kini bisa dikonfirmasi!
        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order480), ['status' => 'cancelled'])
            ->assertSessionHas('success');
        $this->assertSame('cancelled', $order480->fresh()->status);

        $this->actingAs($this->admin)
            ->patch(route('catering-orders.update-status', $order100), ['status' => 'confirmed'])
            ->assertSessionHas('success');
        $this->assertSame('confirmed', $order100->fresh()->status);
    }

    public function test_backdate_delivery_date_requires_explicit_reason(): void
    {
        $customer = Customer::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['is_active' => true]);
        $yesterday = now()->subDay()->toDateString();

        // Tanpa backdate_reason -> ditolak
        $this->actingAs($this->admin)
            ->post(route('catering-orders.store'), [
                'customer_id' => $customer->id,
                'order_date' => $yesterday,
                'delivery_date' => $yesterday,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 10],
                ],
            ])
            ->assertSessionHasErrors('backdate_reason');

        // Dengan backdate_reason -> diterima & tersimpan
        $this->actingAs($this->admin)
            ->post(route('catering-orders.store'), [
                'customer_id' => $customer->id,
                'order_date' => $yesterday,
                'delivery_date' => $yesterday,
                'backdate_reason' => 'Input susulan transaksi darurat kemarin.',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 10],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('catering_orders', [
            'backdate_reason' => 'Input susulan transaksi darurat kemarin.',
        ]);
    }

    public function test_negative_zero_and_receipt_damaged_exceeding_total_are_rejected(): void
    {
        $supplier = Supplier::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['unit' => 'kg', 'current_stock' => 10, 'is_active' => true]);
        $product = Product::factory()->create(['is_active' => true]);
        $customer = Customer::factory()->create(['is_active' => true]);

        // Pesanan porsi 0 & harga negatif ditolak
        $this->actingAs($this->admin)
            ->post(route('catering-orders.store'), [
                'customer_id' => $customer->id,
                'order_date' => now()->toDateString(),
                'delivery_date' => now()->addDay()->toDateString(),
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 0, 'unit_price' => -500],
                ],
            ])
            ->assertSessionHasErrors(['items.0.quantity', 'items.0.unit_price']);

        // Resep takaran <= 0 ditolak
        $this->actingAs($this->produksi)
            ->put(route('products.recipe.update', $product), [
                'items' => [
                    ['ingredient_id' => $ingredient->id, 'quantity_per_unit' => 0, 'unit' => 'kg'],
                ],
            ])
            ->assertSessionHasErrors('items.0.quantity_per_unit');

        // PO jumlah 0 / harga negatif ditolak
        $this->actingAs($this->gudang)
            ->post(route('purchase-orders.store'), [
                'vendor_id' => $supplier->id,
                'order_date' => now()->toDateString(),
                'expected_date' => now()->addDay()->toDateString(),
                'items' => [
                    ['ingredient_id' => $ingredient->id, 'quantity' => 0, 'price' => -1000],
                ],
            ])
            ->assertSessionHasErrors(['items.0.quantity', 'items.0.price']);

        // Penerimaan barang rusak melebihi total_received ditolak
        $this->actingAs($this->admin)
            ->post(route('material-receipts.store'), [
                'supplier_id' => $supplier->id,
                'receipt_date' => now()->toDateString(),
                'items' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'good_quantity' => 2,
                        'damaged_quantity' => 10,
                        'total_received' => 5,
                        'unit' => 'kg',
                    ],
                ],
            ])
            ->assertSessionHasErrors('items.0.damaged_quantity');
    }

    public function test_realization_over_target_and_usage_over_issued_require_confirmation_and_notes(): void
    {
        $ingredient = Ingredient::factory()->create(['name' => 'Garam Uji', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);
        $product = Product::factory()->create(['name' => 'Sayur Asem Uji', 'is_active' => true]);
        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.1,
            'unit' => 'kg',
        ]);

        $today = now()->toDateString();
        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-VAL-001',
            'plan_date' => $today,
            'production_date' => $today,
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $this->produksi->id,
        ]);
        $detail = ProductionPlanDetail::create(array_merge([
            'production_plan_id' => $plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 50,
        ], ProductionPlanDetail::buildSnapshotAttributes($product, 50)));

        $mr = MaterialRequest::create([
            'production_plan_id' => $plan->id,
            'requested_by' => $this->produksi->id,
            'verified_by' => $this->gudang->id,
            'request_date' => $today,
            'status' => MaterialRequestStatus::Fulfilled->value,
        ]);
        MaterialRequestDetail::create([
            'material_request_id' => $mr->id,
            'ingredient_id' => $ingredient->id,
            'requested_quantity' => 5.0,
            'issued_quantity' => 5.0,
            'unit' => 'kg',
        ]);

        // 1. Realisasi 60 > target 50 tanpa konfirmasi & catatan -> ditolak
        $this->actingAs($this->produksi)
            ->post(route('production-plans.realization.store', $plan), [
                'production_date' => $today,
                'items' => [
                    ['detail_id' => $detail->id, 'actual_quantity' => 60],
                ],
            ])
            ->assertSessionHasErrors(['items.0.confirm_over_target', 'items.0.notes']);

        // 2. Pemakaian bahan 6.5 kg > dikeluarkan Gudang (5.0 kg) tanpa catatan -> ditolak
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $plan), [
                'items' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'planned_quantity' => 5.0,
                        'actual_quantity' => 6.5,
                        'unit' => 'kg',
                        'notes' => '',
                    ],
                ],
            ])
            ->assertSessionHasErrors('items.0.notes');

        // 3. Dengan catatan penjelasan -> tersimpan & ditandai needs_review = true!
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $plan), [
                'items' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'planned_quantity' => 5.0,
                        'actual_quantity' => 6.5,
                        'unit' => 'kg',
                        'notes' => 'Tambahan dari stok cadangan dapur karena porsi ekstra.',
                    ],
                ],
            ])
            ->assertRedirect(route('production-plans.material-usages.show', $plan));

        $this->assertDatabaseHas('production_material_usages', [
            'production_plan_id' => $plan->id,
            'ingredient_id' => $ingredient->id,
            'actual_quantity' => 6.5,
            'needs_review' => true,
        ]);
    }
}
