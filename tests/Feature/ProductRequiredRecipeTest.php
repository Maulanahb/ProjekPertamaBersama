<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductRequiredRecipeTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_create_shows_warning_and_disables_submit_when_no_active_ingredients_exist(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);

        $this->actingAs($produksi)
            ->get(route('products.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Create')
                ->has('availableIngredients', 0)
            );

        $createSource = file_get_contents(resource_path('js/Pages/Products/Create.tsx'));
        $this->assertStringContainsString('Belum Ada Bahan Baku Aktif', $createSource);
        $this->assertStringContainsString('Bahan Baku Belum Tersedia', $createSource);
    }

    public function test_creating_menu_without_ingredients_is_rejected_by_backend(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);

        $this->actingAs($produksi)
            ->post(route('products.store'), [
                'name' => 'Menu Tanpa Bahan Uji',
                'unit' => 'porsi',
                'selling_price' => 25000,
                'calories' => 500,
                'protein' => 20,
                'fat' => 15,
                'carbohydrates' => 60,
                'is_active' => 1,
            ])
            ->assertSessionHasErrors('items');

        $this->assertDatabaseMissing('products', ['name' => 'Menu Tanpa Bahan Uji']);
    }

    public function test_creating_menu_with_ingredients_saves_recipe_and_calculates_hpp(): void
    {
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);

        $beras = Ingredient::factory()->create([
            'name' => 'Beras Putih',
            'unit' => 'kg',
            'standard_price' => 15000,
            'is_active' => true,
        ]);
        $ayam = Ingredient::factory()->create([
            'name' => 'Dada Ayam',
            'unit' => 'kg',
            'standard_price' => 40000,
            'is_active' => true,
        ]);

        $this->actingAs($produksi)
            ->post(route('products.store'), [
                'name' => 'Nasi Ayam Komposisi Uji',
                'unit' => 'porsi',
                'selling_price' => 25000,
                'calories' => 620,
                'protein' => 30,
                'fat' => 14,
                'carbohydrates' => 75,
                'dietary_fiber' => 6,
                'is_active' => 1,
                'items' => [
                    [
                        'ingredient_id' => $beras->id,
                        'quantity_per_unit' => 0.15,
                        'unit' => 'kg',
                    ],
                    [
                        'ingredient_id' => $ayam->id,
                        'quantity_per_unit' => 0.1,
                        'unit' => 'kg',
                    ],
                ],
            ])
            ->assertRedirect(route('products.index'));

        $product = Product::where('name', 'Nasi Ayam Komposisi Uji')->firstOrFail();
        $this->assertCount(2, $product->recipeItems);

        // HPP: (0.15 * 15.000 = 2.250) + (0.10 * 40.000 = 4.000) = 6.250
        $hpp = $product->calculateHppBreakdown();
        $this->assertEquals(6250.0, (float) $hpp['hpp']);
    }
}
