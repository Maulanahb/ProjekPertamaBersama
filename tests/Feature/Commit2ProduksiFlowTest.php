<?php

namespace Tests\Feature;

use App\Enums\MaterialRequestStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\CateringOrderDetail;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\User;
use App\Services\ProductionIngredientCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Commit2ProduksiFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $produksi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->produksi = User::factory()->create([
            'role' => UserRole::Produksi,
            'status' => 'aktif',
        ]);
    }

    public function test_produksi_can_manage_products_and_recipes(): void
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Uji Produksi',
            'unit' => 'kg',
            'current_stock' => 20,
            'minimum_stock' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($this->produksi)
            ->post(route('products.store'), [
                'name' => 'Paket Sehat Uji Produksi',
                'category' => 'Paket Utama',
                'selling_price' => 30000,
                'unit' => 'porsi',
                'is_active' => '1',
                'calories' => 550,
                'protein' => 28,
                'carbohydrates' => 65,
                'fat' => 15,
                'items' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'quantity_per_unit' => 0.25,
                        'unit' => 'kg',
                    ],
                ],
            ])
            ->assertRedirect();

        $product = Product::where('name', 'Paket Sehat Uji Produksi')->firstOrFail();

        $this->actingAs($this->produksi)
            ->put(route('products.recipe.update', $product), [
                'items' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'quantity_per_unit' => 0.25,
                        'unit' => 'kg',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('product_ingredients', [
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
        ]);
    }

    public function test_calendar_displays_confirmed_orders_with_stock_alert_and_create_plan_link(): void
    {
        $customer = Customer::factory()->create(['name' => 'Kantor Nusantara Fiktif']);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Daging Ayam Fiktif',
            'unit' => 'kg',
            'current_stock' => 5,
            'minimum_stock' => 3,
            'is_active' => true,
        ]);
        $product = Product::factory()->create(['name' => 'Nasi Box Nusantara', 'is_active' => true]);
        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $deliveryDate = now()->format('Y-m-d');
        $order = CateringOrder::create([
            'order_number' => 'ORD-CAL-0001',
            'customer_id' => $customer->id,
            'order_date' => $deliveryDate,
            'delivery_date' => $deliveryDate,
            'status' => 'confirmed',
            'total_amount' => 1500000,
            'created_by' => $this->produksi->id,
        ]);
        CateringOrderDetail::create([
            'catering_order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 50, // butuh 10 kg, stok cuma 5 kg -> Stok Kurang!
            'unit_price' => 30000,
            'subtotal' => 1500000,
        ]);

        $this->actingAs($this->produksi)
            ->get(route('production-plans.calendar', ['month' => now()->month, 'year' => now()->year]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Calendar')
                ->where('monthOrders.0.order_number', 'ORD-CAL-0001')
                ->where('monthOrders.0.customer_name', 'Kantor Nusantara Fiktif')
                ->where('monthOrders.0.total_portions', 50)
                ->where('monthOrders.0.has_shortage', true)
                ->where('monthOrders.0.id', $order->id)
                ->where('auth.permissions', fn ($p): bool => ($p['production-plans.manage'] ?? false) === true)
            );

        $calendarTsx = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/ProductionPlans/Calendar.tsx')));
        $this->assertStringContainsString('Stok Kurang', (string) $calendarTsx);
        $this->assertStringContainsString('production-plans.create', (string) $calendarTsx);

        // Buka halaman create dari klik pesanan -> ID pesanan & tanggal otomatis terisi
        $this->actingAs($this->produksi)
            ->get(route('production-plans.create', ['catering_order_id' => $order->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Create')
                ->where('selectedOrderId', $order->id)
                ->where('defaultProductionDate', $deliveryDate)
            );
    }

    public function test_bom_snapshot_and_suggested_request_formula_are_accurate_and_immutable(): void
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Pandan Fiktif',
            'unit' => 'kg',
            'current_stock' => 12.0,
            'minimum_stock' => 5.0,
            'standard_price' => 15000,
            'is_active' => true,
        ]);
        $product = Product::factory()->create([
            'name' => 'Menu BOM Fiktif',
            'selling_price' => 25000,
            'is_active' => true,
        ]);
        $recipe = ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $today = now()->format('Y-m-d');
        $customer = Customer::factory()->create(['is_active' => true]);
        $order = CateringOrder::create([
            'order_number' => 'ORD-BOM-001',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'confirmed',
            'total_amount' => 1250000,
            'created_by' => $this->produksi->id,
        ]);
        $order->details()->create([
            'product_id' => $product->id,
            'quantity' => 50,
            'unit_price' => 25000,
            'subtotal' => 1250000,
        ]);

        $this->actingAs($this->produksi)
            ->post(route('production-plans.store'), [
                'catering_order_id' => $order->id,
                'plan_date' => $today,
                'production_date' => $today,
                'items' => [
                    ['product_id' => $product->id, 'planned_quantity' => 50], // butuh 10 kg
                ],
            ])
            ->assertRedirect();

        $plan = ProductionPlan::latest('id')->firstOrFail();
        $this->assertEquals(ProductionPlanStatus::Draft, $plan->status);

        // Rumus saran permintaan: max(0, kebutuhan(10) + min(5) - tersedia(12)) = 3 kg
        $calc = app(ProductionIngredientCalculator::class)->calculateForPlan($plan);
        $this->assertCount(1, $calc['items']);
        $this->assertEquals(10.0, $calc['items'][0]['required_quantity']);
        $this->assertEquals(0.0, $calc['items'][0]['production_shortage']);
        $this->assertEquals(3.0, $calc['items'][0]['suggested_request_quantity']);

        // Ubah resep & harga master setelah rencana dibuat -> BOM snapshot lama TIDAK berubah
        $recipe->update(['quantity_per_unit' => 0.5]);
        $product->update(['selling_price' => 40000]);

        $plan->refresh();
        $calcAfter = app(ProductionIngredientCalculator::class)->calculateForPlan($plan);
        $this->assertEquals(10.0, $calcAfter['items'][0]['required_quantity']);
        $this->assertEquals(25000.0, $plan->details->first()->resolvedSellingPrice());

        // Ajukan MR dari rencana -> status rencana tetap Draft (belum Dijadwalkan sebelum Gudang kirim penuh)
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-requests.store', $plan))
            ->assertRedirect();

        $plan->refresh();
        $this->assertEquals(ProductionPlanStatus::Draft, $plan->status);

        $mr = MaterialRequest::where('production_plan_id', $plan->id)->firstOrFail();
        $this->assertEquals(MaterialRequestStatus::Pending, $mr->resolvedStatus());
    }

    public function test_realization_records_usage_remaining_waste_never_deducts_stock_and_completes_plan_and_order(): void
    {
        $customer = Customer::factory()->create(['name' => 'PT Maju Fiktif']);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Wortel Fiktif',
            'unit' => 'kg',
            'current_stock' => 25.0,
            'minimum_stock' => 5.0,
            'is_active' => true,
        ]);
        $product = Product::factory()->create(['name' => 'Capcay Sehat Fiktif', 'is_active' => true]);
        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.1,
            'unit' => 'kg',
        ]);

        $today = now()->format('Y-m-d');
        $order = CateringOrder::create([
            'order_number' => 'ORD-REAL-0001',
            'customer_id' => $customer->id,
            'order_date' => $today,
            'delivery_date' => $today,
            'status' => 'processing',
            'total_amount' => 1000000,
            'created_by' => $this->produksi->id,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-REAL-0001',
            'catering_order_id' => $order->id,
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

        $stockBefore = (float) $ingredient->current_stock;
        $txCountBefore = IngredientStockTransaction::count();

        // 1. Realisasi parsial (30 dari 50) -> status tetap in_progress, order tetap processing
        $this->actingAs($this->produksi)
            ->post(route('production-plans.realization.store', $plan), [
                'production_date' => $today,
                'items' => [
                    ['detail_id' => $detail->id, 'actual_quantity' => 30, 'notes' => 'Batch 1'],
                ],
                'material_usages' => [
                    [
                        'ingredient_id' => $ingredient->id,
                        'planned_quantity' => 5.0,
                        'actual_quantity' => 3.0,
                        'remaining_quantity' => 1.5,
                        'waste_quantity' => 0.5,
                        'unit' => 'kg',
                        'notes' => 'Sisa 1.5 kg layak simpan',
                    ],
                ],
            ])
            ->assertRedirect(route('productions.index'));

        $plan->refresh();
        $order->refresh();
        $ingredient->refresh();

        $this->assertEquals(ProductionPlanStatus::InProgress, $plan->status);
        $this->assertSame('processing', $order->status);
        // Realisasi TIDAK mengurangi stok lagi!
        $this->assertEquals($stockBefore, (float) $ingredient->current_stock);
        $this->assertSame($txCountBefore, IngredientStockTransaction::count());

        $this->assertDatabaseHas('production_material_usages', [
            'production_plan_id' => $plan->id,
            'ingredient_id' => $ingredient->id,
            'actual_quantity' => 3.0,
            'remaining_quantity' => 1.5,
            'waste_quantity' => 0.5,
            'return_status' => 'pending_return',
        ]);

        // 2. Realisasi memenuhi target (50 dari 50) -> Rencana Selesai & Pesanan Selesai (delivered)
        $this->actingAs($this->produksi)
            ->post(route('production-plans.realization.store', $plan), [
                'production_date' => $today,
                'items' => [
                    ['detail_id' => $detail->id, 'actual_quantity' => 50, 'notes' => 'Selesai penuh'],
                ],
            ])
            ->assertRedirect(route('productions.index'));

        $plan->refresh();
        $order->refresh();
        $ingredient->refresh();

        $this->assertEquals(ProductionPlanStatus::Completed, $plan->status);
        $this->assertSame('delivered', $order->status);
        $this->assertEquals($stockBefore, (float) $ingredient->current_stock);
        $this->assertSame($txCountBefore, IngredientStockTransaction::count());
    }
}
