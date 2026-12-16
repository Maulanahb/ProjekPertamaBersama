<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductRecipeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gudang;

    private User $produksi;

    private User $owner;

    private Product $product;

    private Ingredient $ingredient1;

    private Ingredient $ingredient2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $this->owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->product = Product::factory()->create([
            'name' => 'Paket Nasi Kuning Cakalang',
            'unit' => 'porsi',
            'selling_price' => 28000,
        ]);

        $this->ingredient1 = Ingredient::factory()->create([
            'name' => 'Beras Organik',
            'unit' => 'kg',
        ]);

        $this->ingredient2 = Ingredient::factory()->create([
            'name' => 'Ikan Cakalang Segar',
            'unit' => 'kg',
        ]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $response = $this->get(route('products.recipe.edit', $this->product));
        $response->assertRedirect(route('login'));
    }

    public function test_only_produksi_can_view_recipe_builder_page_and_admin_is_forbidden(): void
    {
        $response = $this->actingAs($this->produksi)->get(route('products.recipe.edit', $this->product));
        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Products/Recipe')
            ->where('product.name', 'Paket Nasi Kuning Cakalang')
            ->where('availableIngredients', fn ($ingredients): bool => collect($ingredients)->contains('name', 'Beras Organik'))
        );

        $this->actingAs($this->admin)
            ->get(route('products.recipe.edit', $this->product))
            ->assertForbidden();
    }

    public function test_gudang_and_owner_cannot_access_recipe_builder_page(): void
    {
        foreach ([$this->gudang, $this->owner] as $user) {
            $response = $this->actingAs($user)->get(route('products.recipe.edit', $this->product));
            $response->assertForbidden();
        }
    }

    public function test_admin_and_produksi_can_save_recipe_composition(): void
    {
        $payload = [
            'items' => [
                [
                    'ingredient_id' => $this->ingredient1->id,
                    'quantity_per_unit' => 0.120,
                    'unit' => 'kg',
                ],
                [
                    'ingredient_id' => $this->ingredient2->id,
                    'quantity_per_unit' => 0.150,
                    'unit' => 'kg',
                ],
            ],
        ];

        $response = $this->actingAs($this->produksi)->put(route('products.recipe.update', $this->product), $payload);

        $response->assertRedirect(route('products.show', $this->product));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('product_ingredients', [
            'product_id' => $this->product->id,
            'ingredient_id' => $this->ingredient1->id,
            'quantity_per_unit' => 0.120,
            'unit' => 'kg',
        ]);

        $this->assertDatabaseHas('product_ingredients', [
            'product_id' => $this->product->id,
            'ingredient_id' => $this->ingredient2->id,
            'quantity_per_unit' => 0.150,
            'unit' => 'kg',
        ]);

        $this->assertEquals(2, $this->product->recipeItems()->count());
    }

    public function test_duplicate_ingredients_in_same_recipe_are_rejected(): void
    {
        $payload = [
            'items' => [
                [
                    'ingredient_id' => $this->ingredient1->id,
                    'quantity_per_unit' => 0.100,
                    'unit' => 'kg',
                ],
                [
                    'ingredient_id' => $this->ingredient1->id, // Duplikat bahan yang sama
                    'quantity_per_unit' => 0.050,
                    'unit' => 'kg',
                ],
            ],
        ];

        $response = $this->actingAs($this->produksi)->put(route('products.recipe.update', $this->product), $payload);

        $response->assertSessionHasErrors(['items.0.ingredient_id', 'items.1.ingredient_id']);
    }

    public function test_quantity_per_unit_must_be_greater_than_zero(): void
    {
        $payload = [
            'items' => [
                [
                    'ingredient_id' => $this->ingredient1->id,
                    'quantity_per_unit' => 0, // Tidak boleh <= 0
                    'unit' => 'kg',
                ],
            ],
        ];

        $response = $this->actingAs($this->produksi)->put(route('products.recipe.update', $this->product), $payload);

        $response->assertSessionHasErrors(['items.0.quantity_per_unit']);
    }

    public function test_all_four_roles_can_view_recipe_table_on_product_show(): void
    {
        // Pasang resep terlebih dahulu
        $this->product->ingredients()->attach($this->ingredient1->id, [
            'quantity_per_unit' => 0.200,
            'unit' => 'kg',
        ]);

        foreach ([$this->admin, $this->gudang, $this->produksi, $this->owner] as $user) {
            $response = $this->actingAs($user)->get(route('products.show', $this->product));
            $response->assertOk();
            $response->assertInertia(fn (Assert $page) => $page
                ->component('Products/Show')
                ->where('product.recipe_items.0.ingredient.name', 'Beras Organik')
                ->where('product.recipe_items.0.quantity_per_unit', fn ($q): bool => (float) $q === 0.2)
            );
        }

        $this->assertStringContainsString(
            'Komposisi Resep Bahan Baku',
            file_get_contents(resource_path('js/Pages/Products/Show.tsx'))
        );
    }

    public function test_recipe_can_be_updated_and_cleared(): void
    {
        // 1. Pasang resep awal
        $this->product->ingredients()->attach($this->ingredient1->id, [
            'quantity_per_unit' => 0.100,
            'unit' => 'kg',
        ]);
        $this->assertEquals(1, $this->product->recipeItems()->count());

        // 2. Update dengan bahan baru
        $response = $this->actingAs($this->produksi)->put(route('products.recipe.update', $this->product), [
            'items' => [
                [
                    'ingredient_id' => $this->ingredient2->id,
                    'quantity_per_unit' => 0.250,
                    'unit' => 'kg',
                ],
            ],
        ]);
        $response->assertRedirect(route('products.show', $this->product));
        $this->assertEquals(1, $this->product->fresh()->recipeItems()->count());
        $this->assertEquals($this->ingredient2->id, $this->product->fresh()->recipeItems()->first()->ingredient_id);

        // 3. Kosongkan resep
        $response = $this->actingAs($this->produksi)->put(route('products.recipe.update', $this->product), [
            'items' => [],
        ]);
        $response->assertRedirect(route('products.show', $this->product));
        $this->assertEquals(0, $this->product->fresh()->recipeItems()->count());
    }

    public function test_product_with_recipe_items_is_soft_deactivated_when_delete_attempted(): void
    {
        // Pasang resep
        $this->product->ingredients()->attach($this->ingredient1->id, [
            'quantity_per_unit' => 0.100,
            'unit' => 'kg',
        ]);

        // Coba hapus menu yang sudah ada resepnya
        $response = $this->actingAs($this->produksi)->delete(route('products.destroy', $this->product));

        $response->assertRedirect(route('products.index'));
        $response->assertSessionHas('warning');

        // Pastikan tidak dihapus permanen, melainkan dinonaktifkan
        $this->assertDatabaseHas('products', [
            'id' => $this->product->id,
            'is_active' => false,
        ]);
    }

    public function test_recipe_edit_form_renders_clean_decimal_without_float_artifact(): void
    {
        $this->product->ingredients()->attach($this->ingredient1->id, [
            'quantity_per_unit' => 0.1,
            'unit' => 'kg',
        ]);

        $response = $this->actingAs($this->produksi)->get(route('products.recipe.edit', $this->product));

        $response->assertOk();
        $response->assertDontSee('0.1000000');
        $response->assertSee('0.1');
    }

    public function test_product_detail_and_recipe_builder_display_accurate_hpp_and_gross_margin(): void
    {
        $this->ingredient1->update(['unit' => 'kg', 'standard_price' => 20000]);
        $this->ingredient2->update(['unit' => 'kg', 'standard_price' => 0]);

        $this->product->ingredients()->attach([
            $this->ingredient1->id => [
                'quantity_per_unit' => 200,
                'unit' => 'gram',
            ],
            $this->ingredient2->id => [
                'quantity_per_unit' => 0.1,
                'unit' => 'kg',
            ],
        ]);

        // 200 gram (= 0.2 kg) x Rp 20.000 = Rp 4.000 HPP; Harga jual Rp 28.000 => Margin Rp 24.000
        $show = $this->actingAs($this->admin)->get(route('products.show', $this->product));
        $show->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Show')
                ->where('hppBreakdown.hpp', fn ($v): bool => (float) $v === 4000.0)
                ->where('hppBreakdown.margin', fn ($v): bool => (float) $v === 24000.0)
                ->where('hppBreakdown.missing_price_count', 1)
            );

        $showSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Products/Show.tsx')));
        $this->assertStringContainsString('Estimasi HPP', (string) $showSource);
        $this->assertStringContainsString('Estimasi Margin Kotor Bahan', (string) $showSource);
        $this->assertStringContainsString('Harga belum diatur', (string) $showSource);

        $recipe = $this->actingAs($this->produksi)->get(route('products.recipe.edit', $this->product));
        $recipe->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Recipe')
                ->where('availableIngredients', function ($ingredients): bool {
                    $first = collect($ingredients)->firstWhere('id', $this->ingredient1->id);

                    return $first !== null && (float) ($first['unit_cost'] ?? 0) === 20000.0;
                })
            );

        $this->assertStringContainsString(
            'Estimasi HPP Bahan',
            file_get_contents(resource_path('js/Pages/Products/Recipe.tsx'))
        );
    }

    public function test_hpp_only_uses_latest_received_po_with_compatible_unit_and_guards_zero_selling_price(): void
    {
        $supplier = Supplier::factory()->create();
        $ingredient = Ingredient::factory()->create([
            'name' => 'Gula Pasir HPP',
            'unit' => 'kg',
            'standard_price' => 0,
            'is_active' => true,
        ]);

        // 1. PO diterima lama (10 Des): Rp 12.000 / kg
        $oldReceivedPo = PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-HPP-0001',
            'order_date' => '2026-12-08',
            'status' => PurchaseOrderStatus::Received,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $oldReceivedPo->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 5,
            'unit' => 'kg',
            'price' => 12000,
            'subtotal' => 60000,
        ]);
        MaterialReceipt::create([
            'purchase_order_id' => $oldReceivedPo->id,
            'received_by' => $this->admin->id,
            'status' => MaterialReceiptStatus::Confirmed->value,
            'receipt_number' => 'RC-HPP-0001',
            'receipt_date' => '2026-12-10',
        ]);

        // 2. PO diterima terbaru (11 Des) dengan satuan gram (Rp 15 / gram = Rp 15.000 / kg)
        $latestReceivedPo = PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-HPP-0002',
            'order_date' => '2026-12-09',
            'status' => PurchaseOrderStatus::Received,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $latestReceivedPo->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 1000,
            'unit' => 'gram',
            'price' => 15,
            'subtotal' => 15000,
        ]);
        MaterialReceipt::create([
            'purchase_order_id' => $latestReceivedPo->id,
            'received_by' => $this->admin->id,
            'status' => MaterialReceiptStatus::Confirmed->value,
            'receipt_number' => 'RC-HPP-0002',
            'receipt_date' => '2026-12-11',
        ]);

        // 3. PO diterima lebih baru (12 Des) tapi satuan TIDAK kompatibel (pcs vs kg) -> wajib diabaikan
        $incompatiblePo = PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-HPP-0003',
            'order_date' => '2026-12-12',
            'status' => PurchaseOrderStatus::Received,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $incompatiblePo->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 10,
            'unit' => 'pcs',
            'price' => 99999,
            'subtotal' => 999990,
        ]);
        MaterialReceipt::create([
            'purchase_order_id' => $incompatiblePo->id,
            'received_by' => $this->admin->id,
            'status' => MaterialReceiptStatus::Confirmed->value,
            'receipt_number' => 'RC-HPP-0003',
            'receipt_date' => '2026-12-12',
        ]);

        // 4. PO draft lebih baru dengan harga Rp 88.888 -> wajib diabaikan
        $draftPo = PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-HPP-0004',
            'order_date' => '2026-12-12',
            'status' => PurchaseOrderStatus::Draft,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $draftPo->id,
            'ingredient_id' => $ingredient->id,
            'quantity' => 5,
            'unit' => 'kg',
            'price' => 88888,
            'subtotal' => 444440,
        ]);

        $zeroPriceProduct = Product::factory()->create([
            'name' => 'Menu Harga Nol',
            'selling_price' => 0,
            'is_active' => true,
        ]);
        $zeroPriceProduct->ingredients()->attach($ingredient->id, [
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $breakdown = $zeroPriceProduct->calculateHppBreakdown();
        // 0.2 kg x Rp 15.000/kg = Rp 3.000
        $this->assertSame(3000.0, $breakdown['hpp']);
        $this->assertFalse($breakdown['has_selling_price']);
        $this->assertNull($breakdown['margin_percent']);

        $show = $this->actingAs($this->admin)->get(route('products.show', $zeroPriceProduct));
        $show->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Show')
                ->where('hppBreakdown.hpp', fn ($v): bool => (float) $v === 3000.0)
                ->where('hppBreakdown.has_selling_price', false)
            );
        $this->assertStringContainsString(
            'Harga jual belum diatur',
            file_get_contents(resource_path('js/Pages/Products/Show.tsx'))
        );
    }
}
