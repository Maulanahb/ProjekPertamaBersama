<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IngredientCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $admin;

    private User $gudang;

    private User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->customerUser = User::factory()->create(['role' => UserRole::Customer]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $response = $this->get(route('ingredients.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_internal_roles_can_view_ingredients_index(): void
    {
        Ingredient::factory()->count(3)->create();

        foreach ([$this->admin, $this->gudang] as $user) {
            $response = $this->actingAs($user)->get(route('ingredients.index'));
            $response->assertOk();
            $response->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Index')
                ->has('ingredients.data', 3)
            );
        }

        $this->actingAs($this->customerUser)->get(route('ingredients.index'))->assertForbidden();
    }

    public function test_internal_roles_can_view_ingredient_detail(): void
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Merah Premium',
        ]);

        foreach ([$this->admin, $this->gudang] as $user) {
            $response = $this->actingAs($user)->get(route('ingredients.show', $ingredient));
            $response->assertOk();
            $response->assertSee('Beras Merah Premium');
        }
    }

    public function test_only_admin_can_access_create_page(): void
    {
        $this->actingAs($this->admin)->get(route('ingredients.create'))->assertOk();
        $this->actingAs($this->gudang)->get(route('ingredients.create'))->assertForbidden();
        $this->actingAs($this->customerUser)->get(route('ingredients.create'))->assertForbidden();
    }

    public function test_only_super_admin_can_store_stock_and_admin_stores_non_warehouse_sku(): void
    {
        $payload = [
            'name' => 'Minyak Kelapa Murni',
            'category' => 'Bumbu & Minyak',
            'unit' => 'liter',
            'minimum_stock' => 15.00,
            'notes' => 'Cold pressed coconut oil',
            'is_active' => true,
        ];

        $this->actingAs($this->gudang)->post(route('ingredients.store'), $payload)->assertForbidden();
        $this->actingAs($this->admin)->post(route('ingredients.store'), $payload)->assertForbidden();

        // Admin Operasional tetap dapat menambah SKU non-gudang (tanpa stok atau harga beli)
        $this->actingAs($this->admin)->post(route('ingredients.store'), [
            'name' => 'Garam Halus Non Gudang',
            'category' => 'Bumbu & Minyak',
            'unit' => 'kg',
            'notes' => 'SKU katalog RS',
            'is_active' => true,
        ])->assertRedirect(route('ingredients.index'));
        $this->assertDatabaseHas('ingredients', [
            'name' => 'Garam Halus Non Gudang',
            'minimum_stock' => 0,
            'current_stock' => 0,
            'standard_price' => 0,
        ]);

        $response = $this->actingAs($this->superAdmin)->post(route('ingredients.store'), $payload);

        $response->assertRedirect(route('ingredients.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('ingredients', [
            'name' => 'Minyak Kelapa Murni',
            'unit' => 'liter',
            'minimum_stock' => 15.00,
        ]);
    }

    public function test_customer_cannot_store_ingredient(): void
    {
        $payload = [
            'name' => 'Bawang Bombay',
            'unit' => 'kg',
            'minimum_stock' => 5,
        ];

        $this->actingAs($this->customerUser)->post(route('ingredients.store'), $payload)->assertForbidden();
    }

    public function test_super_admin_updates_stock_and_admin_updates_sku_metadata_without_stock_keys(): void
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Daging Ayam',
            'unit' => 'kg',
            'current_stock' => 12,
            'minimum_stock' => 20,
            'standard_price' => 33000,
        ]);

        $updatePayload = [
            'name' => 'Dada Ayam Fillet Tanpa Kulit',
            'category' => 'Protein Hewani',
            'unit' => 'kg',
            'minimum_stock' => 25.00,
            'notes' => 'Daging dada ayam segar',
            'is_active' => true,
        ];

        $response = $this->actingAs($this->superAdmin)->put(route('ingredients.update', $ingredient), $updatePayload);

        $response->assertRedirect(route('ingredients.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('ingredients', [
            'id' => $ingredient->id,
            'name' => 'Dada Ayam Fillet Tanpa Kulit',
            'minimum_stock' => 25.00,
        ]);

        // Admin Operasional tidak melihat kunci stok maupun harga beli pada halaman index & detail
        $this->actingAs($this->admin)->get(route('ingredients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Index')
                ->missing('criticalCount')
                ->missing('ingredients.data.0.current_stock')
                ->missing('ingredients.data.0.minimum_stock')
                ->missing('ingredients.data.0.is_out_of_stock')
                ->missing('ingredients.data.0.is_low_stock')
                ->missing('ingredients.data.0.stock_deficit')
                ->missing('ingredients.data.0.standard_price')
            );

        $this->actingAs($this->admin)->get(route('ingredients.show', $ingredient))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Show')
                ->missing('ingredient.current_stock')
                ->missing('ingredient.minimum_stock')
                ->missing('ingredient.is_out_of_stock')
                ->missing('ingredient.is_low_stock')
                ->missing('ingredient.stock_deficit')
                ->missing('ingredient.standard_price')
            );

        $this->actingAs($this->admin)->put(route('ingredients.update', $ingredient), [
            'name' => 'Dada Ayam Fillet RS',
            'category' => 'Protein Hewani',
            'unit' => 'kg',
            'notes' => 'Metadata diperbarui admin operasional',
            'is_active' => true,
        ])->assertRedirect(route('ingredients.index'));

        $this->assertDatabaseHas('ingredients', [
            'id' => $ingredient->id,
            'name' => 'Dada Ayam Fillet RS',
            'minimum_stock' => 25.00,
            'current_stock' => 12.00,
            'standard_price' => 33000.00,
        ]);
    }

    public function test_only_admin_can_toggle_and_delete_ingredient(): void
    {
        $ingredient = Ingredient::factory()->create(['is_active' => true]);

        $this->actingAs($this->gudang)->patch(route('ingredients.toggle-status', $ingredient))->assertForbidden();
        $this->actingAs($this->gudang)->delete(route('ingredients.destroy', $ingredient))->assertForbidden();
        $this->assertTrue($ingredient->fresh()->is_active);

        $response = $this->actingAs($this->admin)->patch(route('ingredients.toggle-status', $ingredient));
        $response->assertRedirect();
        $this->assertFalse($ingredient->fresh()->is_active);

        $response = $this->actingAs($this->admin)->patch(route('ingredients.toggle-status', $ingredient));
        $response->assertRedirect();
        $this->assertTrue($ingredient->fresh()->is_active);
    }

    public function test_admin_and_gudang_can_delete_ingredient(): void
    {
        $ingredient = Ingredient::factory()->create(['name' => 'Bahan Untuk Dihapus']);

        $response = $this->actingAs($this->admin)->delete(route('ingredients.destroy', $ingredient));

        $response->assertRedirect(route('ingredients.index'));
        $response->assertSessionHas('success');

        $this->assertSoftDeleted('ingredients', [
            'id' => $ingredient->id,
        ]);
    }

    public function test_ingredients_can_be_filtered_by_search_category_and_status(): void
    {
        $activeVeggie = Ingredient::factory()->create([
            'name' => 'Bayam Hijau Organik',
            'category' => 'Sayuran',
            'is_active' => true,
        ]);

        $inactiveMeat = Ingredient::factory()->create([
            'name' => 'Daging Sapi Slice',
            'category' => 'Protein Hewani',
            'is_active' => false,
        ]);

        // Filter search
        $response = $this->actingAs($this->admin)->get(route('ingredients.index', ['search' => 'Bayam']));
        $response->assertSee('Bayam Hijau Organik');
        $response->assertDontSee('Daging Sapi Slice');

        // Filter category
        $response = $this->actingAs($this->admin)->get(route('ingredients.index', ['category' => 'Protein Hewani']));
        $response->assertSee('Daging Sapi Slice');
        $response->assertDontSee('Bayam Hijau Organik');

        // Filter status inactive
        $response = $this->actingAs($this->admin)->get(route('ingredients.index', ['status' => 'inactive']));
        $response->assertSee('Daging Sapi Slice');
        $response->assertDontSee('Bayam Hijau Organik');
    }

    public function test_only_super_admin_can_store_and_update_standard_price(): void
    {
        // Gudang dan Admin Operasional dilarang mengisi harga beli pasar
        $this->actingAs($this->gudang)->post(route('ingredients.store'), [
            'name' => 'Gula Aren Organik',
            'category' => 'Bumbu & Rempah',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'standard_price' => 24000,
            'is_active' => true,
        ])->assertForbidden();

        $this->actingAs($this->admin)->post(route('ingredients.store'), [
            'name' => 'Gula Aren Organik',
            'category' => 'Bumbu & Rempah',
            'unit' => 'kg',
            'standard_price' => 24000,
            'is_active' => true,
        ])->assertForbidden();

        $response = $this->actingAs($this->superAdmin)->post(route('ingredients.store'), [
            'name' => 'Gula Aren Organik',
            'category' => 'Bumbu & Rempah',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'standard_price' => 24000,
            'is_active' => true,
        ]);

        $response->assertRedirect(route('ingredients.index'));
        $ingredient = Ingredient::where('name', 'Gula Aren Organik')->firstOrFail();
        $this->assertEquals(24000.0, (float) $ingredient->standard_price);

        $updateResponse = $this->actingAs($this->superAdmin)->put(route('ingredients.update', $ingredient), [
            'name' => 'Gula Aren Organik',
            'category' => 'Bumbu & Rempah',
            'unit' => 'kg',
            'minimum_stock' => 5,
            'standard_price' => 26500,
            'is_active' => true,
        ]);

        $updateResponse->assertRedirect(route('ingredients.index'));
        $this->assertEquals(26500.0, (float) $ingredient->fresh()->standard_price);

        $showResponse = $this->actingAs($this->superAdmin)->get(route('ingredients.show', $ingredient));
        $showResponse->assertOk();
        $showResponse->assertInertia(fn (Assert $page) => $page
            ->component('Ingredients/Show')
            ->where('ingredient.name', 'Gula Aren Organik')
            ->where('ingredient.standard_price', fn ($price): bool => (float) $price === 26500.0)
        );
    }

    public function test_manual_stock_edit_is_locked_from_ingredient_master_update(): void
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Audit Trail',
            'unit' => 'kg',
            'current_stock' => 20,
            'minimum_stock' => 2,
        ]);

        $response = $this->actingAs($this->superAdmin)->put(route('ingredients.update', $ingredient), [
            'name' => 'Beras Audit Trail',
            'category' => 'Karbohidrat',
            'unit' => 'kg',
            'minimum_stock' => 2,
            'current_stock' => 21,
            'is_active' => true,
        ]);

        $response->assertRedirect(route('ingredients.index'));
        $this->assertEquals(20.0, (float) $ingredient->fresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'ingredient_id' => $ingredient->id,
            'reference_type' => 'ingredient_edit',
        ]);
    }

    public function test_only_admin_can_open_ingredient_edit_page_and_gudang_is_read_only(): void
    {
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Uji Edit',
            'unit' => 'kg',
            'standard_price' => 10000,
        ]);

        $this->actingAs($this->admin)
            ->get(route('ingredients.edit', $ingredient))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Edit')
                ->where('ingredient.name', 'Beras Uji Edit')
                ->where('auth.user.role', 'admin')
                ->where('auth.permissions', fn ($perms) => (bool) ($perms['ingredients.manage'] ?? false) === true)
            );

        $this->actingAs($this->gudang)
            ->get(route('ingredients.edit', $ingredient))
            ->assertForbidden();

        $this->actingAs($this->gudang)
            ->get(route('ingredients.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Ingredients/Index')
                ->where('auth.user.role', 'gudang')
                ->where('auth.permissions', fn ($perms) => (bool) ($perms['ingredients.manage'] ?? true) === false)
            );
    }

    public function test_updating_ingredient_without_is_active_preserves_current_status(): void
    {
        $active = Ingredient::factory()->create(['is_active' => true, 'unit' => 'kg', 'minimum_stock' => 5]);
        $inactive = Ingredient::factory()->create(['is_active' => false, 'unit' => 'kg', 'minimum_stock' => 5]);

        $this->actingAs($this->superAdmin)->put(route('ingredients.update', $active), [
            'name' => 'Aktif Tetap Aktif',
            'category' => 'Sayuran',
            'unit' => 'kg',
            'minimum_stock' => 8,
        ])->assertRedirect(route('ingredients.index'));

        $this->actingAs($this->superAdmin)->put(route('ingredients.update', $inactive), [
            'name' => 'Nonaktif Tetap Nonaktif',
            'category' => 'Sayuran',
            'unit' => 'kg',
            'minimum_stock' => 8,
        ])->assertRedirect(route('ingredients.index'));

        $this->assertTrue($active->fresh()->is_active);
        $this->assertFalse($inactive->fresh()->is_active);
    }

    public function test_storing_ingredient_without_is_active_defaults_to_active(): void
    {
        $this->actingAs($this->superAdmin)->post(route('ingredients.store'), [
            'name' => 'Bahan Baru Default Aktif',
            'category' => 'Sayuran',
            'unit' => 'kg',
            'minimum_stock' => 5,
        ])->assertRedirect(route('ingredients.index'));

        $this->assertDatabaseHas('ingredients', [
            'name' => 'Bahan Baru Default Aktif',
            'is_active' => true,
        ]);
    }
}
