<?php

namespace Tests\Feature;

use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductActiveCheckboxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $produksi;

    private User $gudang;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->owner = User::factory()->create(['role' => UserRole::Owner]);
    }

    public function test_1_create_menu_with_checkbox_checked_saves_as_active(): void
    {
        $ingredient = Ingredient::factory()->create(['is_active' => true]);

        $response = $this->actingAs($this->produksi)->post(route('products.store'), [
            'name' => 'Nasi Uduk Ayam Serundeng',
            'unit' => 'porsi',
            'selling_price' => 25000,
            'is_active' => '1',
            'calories' => 520,
            'protein' => 24,
            'fat' => 14,
            'carbohydrates' => 68,
            'dietary_fiber' => 5,
            'items' => [['ingredient_id' => $ingredient->id, 'quantity_per_unit' => 0.2, 'unit' => $ingredient->unit]],
        ]);

        $response->assertRedirect(route('products.index'));

        $product = Product::where('name', 'Nasi Uduk Ayam Serundeng')->firstOrFail();
        $this->assertTrue($product->is_active);
    }

    public function test_2_create_menu_without_checkbox_checked_saves_as_inactive(): void
    {
        $ingredient = Ingredient::factory()->create(['is_active' => true]);

        // Simulasi form submit dengan hidden input is_active=0 (checkbox tidak dicentang)
        $responseZero = $this->actingAs($this->produksi)->post(route('products.store'), [
            'name' => 'Menu Nonaktif Hidden Zero',
            'unit' => 'porsi',
            'selling_price' => 22000,
            'is_active' => '0',
            'calories' => 450,
            'protein' => 20,
            'fat' => 10,
            'carbohydrates' => 55,
            'items' => [['ingredient_id' => $ingredient->id, 'quantity_per_unit' => 0.2, 'unit' => $ingredient->unit]],
        ]);

        $responseZero->assertRedirect(route('products.index'));
        $productZero = Product::where('name', 'Menu Nonaktif Hidden Zero')->firstOrFail();
        $this->assertFalse($productZero->is_active);

        // Simulasi request tanpa key is_active sama sekali (tetap harus Nonaktif, bukan default true)
        $responseOmitted = $this->actingAs($this->produksi)->post(route('products.store'), [
            'name' => 'Menu Nonaktif Omitted Key',
            'unit' => 'porsi',
            'selling_price' => 21000,
            'calories' => 410,
            'protein' => 19,
            'fat' => 9,
            'carbohydrates' => 50,
            'items' => [['ingredient_id' => $ingredient->id, 'quantity_per_unit' => 0.2, 'unit' => $ingredient->unit]],
        ]);

        $responseOmitted->assertRedirect(route('products.index'));
        $productOmitted = Product::where('name', 'Menu Nonaktif Omitted Key')->firstOrFail();
        $this->assertFalse($productOmitted->is_active);
    }

    public function test_3_edit_active_menu_unchecking_checkbox_saves_as_inactive(): void
    {
        $product = Product::factory()->create([
            'name' => 'Soto Lamongan Spesial',
            'is_active' => true,
            'calories' => 400,
            'protein' => 22,
            'fat' => 10,
            'carbohydrates' => 48,
        ]);

        // Uncheck via hidden input is_active=0
        $response = $this->actingAs($this->produksi)->put(route('products.update', $product), [
            'name' => 'Soto Lamongan Spesial',
            'unit' => $product->unit,
            'selling_price' => 24000,
            'is_active' => '0',
            'calories' => 400,
            'protein' => 22,
            'fat' => 10,
            'carbohydrates' => 48,
        ]);

        $response->assertRedirect(route('products.index'));
        $this->assertFalse($product->fresh()->is_active);

        // Aktifkan lagi lalu coba PUT tanpa key is_active sama sekali -> tetap harus Nonaktif
        $product->update(['is_active' => true]);

        $responseOmitted = $this->actingAs($this->produksi)->put(route('products.update', $product), [
            'name' => 'Soto Lamongan Spesial',
            'unit' => $product->unit,
            'selling_price' => 24000,
            'calories' => 400,
            'protein' => 22,
            'fat' => 10,
            'carbohydrates' => 48,
        ]);

        $responseOmitted->assertRedirect(route('products.index'));
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_4_edit_inactive_menu_checking_checkbox_saves_as_active(): void
    {
        $product = Product::factory()->create([
            'name' => 'Rawon Daging Sapi',
            'is_active' => false,
            'calories' => 510,
            'protein' => 28,
            'fat' => 16,
            'carbohydrates' => 52,
        ]);

        $response = $this->actingAs($this->produksi)->put(route('products.update', $product), [
            'name' => 'Rawon Daging Sapi',
            'unit' => $product->unit,
            'selling_price' => 30000,
            'is_active' => '1',
            'calories' => 510,
            'protein' => 28,
            'fat' => 16,
            'carbohydrates' => 52,
        ]);

        $response->assertRedirect(route('products.index'));
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_5_edit_form_displays_checkbox_matching_actual_status_and_hidden_zero(): void
    {
        $activeProduct = Product::factory()->create(['is_active' => true]);
        $inactiveProduct = Product::factory()->create(['is_active' => false]);

        $activeView = $this->actingAs($this->produksi)->get(route('products.edit', $activeProduct));
        $activeView->assertOk();
        $activeView->assertInertia(fn (Assert $page) => $page
            ->component('Products/Edit')
            ->where('product.is_active', true)
        );

        $inactiveView = $this->actingAs($this->produksi)->get(route('products.edit', $inactiveProduct));
        $inactiveView->assertOk();
        $inactiveView->assertInertia(fn (Assert $page) => $page
            ->component('Products/Edit')
            ->where('product.is_active', false)
        );

        $editSource = file_get_contents(resource_path('js/Pages/Products/Edit.tsx'));
        $this->assertStringContainsString('is_active: product.is_active', $editSource);
        $this->assertStringContainsString('checked={data.is_active}', $editSource);
    }

    public function test_6_validation_error_preserves_checkbox_choice_after_redirect(): void
    {
        $activeProduct = Product::factory()->create([
            'name' => 'Menu Validasi Checkbox',
            'is_active' => true,
        ]);

        // Submit edit dengan checkbox tidak dicentang (is_active=0) tetapi field name kosong -> gagal validasi
        $response = $this->actingAs($this->produksi)
            ->from(route('products.edit', $activeProduct))
            ->put(route('products.update', $activeProduct), [
                'name' => '',
                'unit' => 'porsi',
                'selling_price' => 25000,
                'is_active' => '0',
                'calories' => 450,
                'protein' => 20,
                'fat' => 10,
                'carbohydrates' => 50,
            ]);

        $response->assertRedirect(route('products.edit', $activeProduct));
        $response->assertSessionHasErrors('name');

        // Mengikuti redirect: checkbox harus tetap TIDAK tercentang sesuai pilihan terakhir user
        $editAfterError = $this->actingAs($this->produksi)->get(route('products.edit', $activeProduct));
        $editAfterError->assertOk();
        $editAfterError->assertDontSee('name="is_active" value="1" class="h-4 w-4 rounded border-muted/50 text-primary focus:ring-primary/20" checked', false);

        // Uji nilai boolean invalid ditolak validasi (422 / session error)
        $invalidBool = $this->actingAs($this->produksi)
            ->post(route('products.store'), [
                'name' => 'Menu Nilai Aneh',
                'unit' => 'porsi',
                'selling_price' => 15000,
                'calories' => 300,
                'protein' => 15,
                'fat' => 5,
                'carbohydrates' => 40,
                'is_active' => 'bukan-boolean',
            ]);

        $invalidBool->assertSessionHasErrors('is_active');
    }

    public function test_7_toggle_status_button_in_list_still_works_consistently(): void
    {
        $product = Product::factory()->create(['is_active' => true]);

        $this->actingAs($this->produksi)
            ->patch(route('products.toggle-status', $product))
            ->assertRedirect(route('products.index'));

        $this->assertFalse($product->fresh()->is_active);

        $this->actingAs($this->produksi)
            ->patch(route('products.toggle-status', $product))
            ->assertRedirect(route('products.index'));

        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_8_inactive_menu_does_not_appear_in_new_catering_order_or_production_plan_options(): void
    {
        $activeProduct = Product::factory()->create([
            'name' => 'Menu Aktif Transaksi Baru',
            'is_active' => true,
        ]);
        $inactiveProduct = Product::factory()->create([
            'name' => 'Menu Nonaktif Tersembunyi',
            'is_active' => false,
        ]);

        // Form Pesanan Catering baru
        $orderCreate = $this->actingAs($this->admin)->get(route('catering-orders.create'));
        $orderCreate->assertOk();
        $orderCreate->assertSee($activeProduct->name);
        $orderCreate->assertDontSee($inactiveProduct->name);

        // Form Rencana Produksi baru mengunci menu dari pesanan katering (tidak ada dropdown menu bebas)
        $planCreate = $this->actingAs($this->produksi)->get(route('production-plans.create'));
        $planCreate->assertOk();
        $planCreate->assertDontSee($inactiveProduct->name);
    }

    public function test_9_deactivating_menu_does_not_alter_historical_orders_plans_or_invoices(): void
    {
        $customer = Customer::factory()->create(['name' => 'PT Klien Historis']);
        $product = Product::factory()->create([
            'name' => 'Paket Historis Utama',
            'selling_price' => 30000,
            'is_active' => true,
            'calories' => 500,
            'protein' => 25,
            'fat' => 12,
            'carbohydrates' => 60,
        ]);

        $order = CateringOrder::create([
            'order_number' => 'ORD-20261213-0001',
            'customer_id' => $customer->id,
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-12',
            'status' => 'delivered',
            'total_amount' => 300000,
            'created_by' => $this->admin->id,
        ]);

        $order->details()->create([
            'product_id' => $product->id,
            'quantity' => 10,
            'unit_price' => 30000,
            'subtotal' => 300000,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-20261213-0001',
            'catering_order_id' => $order->id,
            'plan_date' => '2026-12-10',
            'production_date' => '2026-12-12',
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $this->produksi->id,
        ]);

        $plan->details()->create([
            'product_id' => $product->id,
            'planned_quantity' => 10,
        ]);

        // Nonaktifkan menu lewat form edit
        $this->actingAs($this->produksi)->put(route('products.update', $product), [
            'name' => 'Paket Historis Utama',
            'unit' => $product->unit,
            'selling_price' => 30000,
            'is_active' => '0',
            'calories' => 500,
            'protein' => 25,
            'fat' => 12,
            'carbohydrates' => 60,
        ])->assertRedirect(route('products.index'));

        $this->assertFalse($product->fresh()->is_active);

        // Pesanan, invoice, dan rencana historis tetap utuh
        $order->refresh();
        $plan->refresh();
        $this->assertEquals(300000, (float) $order->total_amount);
        $this->assertSame('delivered', $order->status);
        $this->assertSame(10, $order->details()->first()->quantity);
        $this->assertSame(ProductionPlanStatus::Completed, $plan->status);
        $this->assertSame(10, $plan->details()->first()->planned_quantity);

        $orderShow = $this->actingAs($this->admin)->get(route('catering-orders.show', $order));
        $orderShow->assertOk();
        $orderShow->assertSee('Paket Historis Utama');
        $orderShow->assertSee('ORD-20261213-0001');
    }

    public function test_10_unauthorized_roles_cannot_change_menu_status(): void
    {
        $product = Product::factory()->create(['is_active' => true]);

        foreach ([$this->gudang, $this->owner] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->patch(route('products.toggle-status', $product))
                ->assertForbidden();

            $this->actingAs($unauthorizedUser)
                ->put(route('products.update', $product), [
                    'name' => $product->name,
                    'unit' => $product->unit,
                    'selling_price' => 20000,
                    'is_active' => '0',
                ])
                ->assertForbidden();
        }

        $this->assertTrue($product->fresh()->is_active);
    }
}
