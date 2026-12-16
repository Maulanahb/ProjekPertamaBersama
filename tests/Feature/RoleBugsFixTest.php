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
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoleBugsFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_gudang_login_ignores_admin_intended_url_and_redirects_to_gudang_dashboard(): void
    {
        $gudang = User::factory()->create([
            'role' => UserRole::Gudang,
            'password' => Hash::make('Password123'),
        ]);

        $response = $this
            ->withSession(['url.intended' => url('/admin/dashboard')])
            ->post(route('login'), [
                'email' => $gudang->email,
                'password' => 'Password123',
            ]);

        $this->assertAuthenticatedAs($gudang);
        $response->assertRedirect(route('gudang.dashboard'));
    }

    public function test_gudang_login_preserves_valid_same_role_intended_url(): void
    {
        $gudang = User::factory()->create([
            'role' => UserRole::Gudang,
            'password' => Hash::make('Password123'),
        ]);

        $intended = route('ingredients.index');

        $response = $this
            ->withSession(['url.intended' => $intended])
            ->post(route('login'), [
                'email' => $gudang->email,
                'password' => 'Password123',
            ]);

        $this->assertAuthenticatedAs($gudang);
        $response->assertRedirect($intended);
    }

    public function test_owner_logout_invalidates_session_clears_intended_url_and_uses_form_post(): void
    {
        $owner = User::factory()->create([
            'role' => UserRole::Owner,
        ]);

        $dashboard = $this->actingAs($owner)->get(route('owner.dashboard'));
        $dashboard->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('Dashboards/Owner'));

        $logoutDialogSource = (string) file_get_contents(resource_path('js/Components/Feedback/LogoutDialog.tsx'));
        $navigationSource = (string) file_get_contents(resource_path('js/lib/navigation.ts'));
        $this->assertStringContainsString('performSafeLogout', $logoutDialogSource);
        $this->assertStringContainsString("form.method = 'POST'", $navigationSource);
        $this->assertStringNotContainsString('res.status === 419', $navigationSource);

        $logoutResponse = $this
            ->actingAs($owner)
            ->withSession(['url.intended' => url('/owner/dashboard')])
            ->post(route('logout'));

        $this->assertGuest();
        $logoutResponse->assertRedirect('/');
        $this->assertFalse(session()->has('url.intended'));

        $this->get(route('owner.dashboard'))->assertRedirect(route('login'));
    }

    public function test_production_plan_edit_cannot_jump_to_completed_without_realization(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::factory()->create(['is_active' => true]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-20261212-9001',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDay()->toDateString(),
            'status' => ProductionPlanStatus::Draft,
            'created_by' => $admin->id,
        ]);

        $plan->details()->create([
            'product_id' => $product->id,
            'planned_quantity' => 20,
        ]);

        $editResponse = $this->actingAs($admin)->get(route('production-plans.edit', $plan));
        $editResponse->assertOk();
        $editResponse->assertDontSee('value="completed"', false);

        $updateResponse = $this->actingAs($admin)->put(route('production-plans.update', $plan), [
            'plan_date' => now()->toDateString(),
            'production_date' => now()->addDay()->toDateString(),
            'status' => ProductionPlanStatus::Completed->value,
            'items' => [
                [
                    'product_id' => $product->id,
                    'planned_quantity' => 20,
                ],
            ],
        ]);

        $updateResponse->assertSessionHasErrors('status');
        $this->assertSame(ProductionPlanStatus::Draft, $plan->fresh()->status);
    }

    public function test_material_receipt_create_form_defaults_new_row_to_empty_ingredient(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Ingredient::factory()->create(['name' => 'Bawang Merah', 'unit' => 'kg']);

        $response = $this->actingAs($admin)->get(route('material-receipts.create'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('MaterialReceipts/Create'));

        $formSource = (string) file_get_contents(resource_path('js/Pages/MaterialReceipts/ReceiptForm.tsx'));
        $this->assertStringContainsString('-- Pilih Bahan Baku --', $formSource);
        $this->assertStringContainsString("ingredient_id: ''", $formSource);
    }

    public function test_product_show_and_recipe_display_warning_when_hpp_exceeds_selling_price(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Daging Sapi Premium',
            'unit' => 'kg',
            'standard_price' => 150000,
        ]);

        $product = Product::factory()->create([
            'name' => 'Rendang Hemat',
            'unit' => 'porsi',
            'selling_price' => 20000,
        ]);

        $product->recipeItems()->create([
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $showResponse = $this->actingAs($admin)->get(route('products.show', $product));
        $showResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Show')
                ->where('hppBreakdown.hpp', fn ($v): bool => (float) $v === 30000.0)
                ->where('hppBreakdown.margin', fn ($v): bool => (float) $v === -10000.0)
                ->where('hppBreakdown.has_selling_price', true)
            );

        $showSource = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/Products/Show.tsx')));
        $this->assertStringContainsString('Peringatan: Estimasi HPP bahan melebihi harga jual', (string) $showSource);

        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $recipeResponse = $this->actingAs($produksi)->get(route('products.recipe.edit', $product));
        $recipeResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Recipe')
                ->where('product.selling_price', fn ($v): bool => (float) $v === 20000.0)
            );

        $recipeSource = (string) file_get_contents(resource_path('js/Pages/Products/Recipe.tsx'));
        $this->assertStringContainsString('sellingPrice > 0 && totalHpp > sellingPrice', $recipeSource);
    }

    public function test_supplier_print_report_uses_mitra_address_not_malang(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $response = $this->actingAs($owner)->get(route('owner.reports.suppliers'));

        $response->assertOk();
        $response->assertSee(config('mitra.address'));
        $response->assertDontSee('Jl. Soekarno Hatta No. 9, Malang');
    }

    public function test_catering_order_create_total_portions_ignores_empty_rows(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)->get(route('catering-orders.create'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->component('CateringOrders/Create'));

        $source = preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/Pages/CateringOrders/Create.tsx')));
        $this->assertStringContainsString('item.product_id ? parseInt(item.quantity, 10) || 0 : 0', (string) $source);
    }

    public function test_completed_production_plan_is_locked_and_cannot_be_reverted_to_draft(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::factory()->create(['is_active' => true]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-20261212-9002',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Completed,
            'created_by' => $admin->id,
        ]);

        $plan->details()->create([
            'product_id' => $product->id,
            'planned_quantity' => 15,
        ]);

        $showResponse = $this->actingAs($admin)->get(route('production-plans.show', $plan));
        $showResponse->assertOk();
        $showResponse->assertDontSee('Edit Rencana');

        $editResponse = $this->actingAs($admin)->get(route('production-plans.edit', $plan));
        $editResponse->assertRedirect(route('production-plans.show', $plan));
        $editResponse->assertSessionHas('error');

        $updateResponse = $this->actingAs($admin)->put(route('production-plans.update', $plan), [
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Draft->value,
            'items' => [
                [
                    'product_id' => $product->id,
                    'planned_quantity' => 15,
                ],
            ],
        ]);

        $updateResponse->assertRedirect(route('production-plans.show', $plan));
        $updateResponse->assertSessionHas('error');
        $this->assertSame(ProductionPlanStatus::Completed, $plan->fresh()->status);
    }

    public function test_catering_orders_status_counts_reflect_active_search_and_date_filters(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $customerA = Customer::factory()->create(['name' => 'PT Alpha Kediri']);
        $customerB = Customer::factory()->create(['name' => 'CV Beta Nusantara']);

        CateringOrder::create([
            'order_number' => 'ORD-20261212-7001',
            'customer_id' => $customerA->id,
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-12',
            'status' => 'confirmed',
            'total_amount' => 100000,
            'created_by' => $admin->id,
        ]);

        CateringOrder::create([
            'order_number' => 'ORD-20261212-7002',
            'customer_id' => $customerB->id,
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-15',
            'status' => 'pending',
            'total_amount' => 200000,
            'created_by' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get(route('catering-orders.index', ['search' => 'Alpha']));
        $response->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Index')
                ->where('statusCounts.all', 1)
                ->where('statusCounts.confirmed', 1)
                ->where('statusCounts.pending', 0)
            );
    }

    public function test_production_and_inventory_print_reports_display_mitra_address(): void
    {
        $owner = User::factory()->create(['role' => UserRole::Owner]);

        $prodReport = $this->actingAs($owner)->get(route('owner.reports.production'));
        $prodReport->assertOk();
        $prodReport->assertSee(config('mitra.address'));

        $invReport = $this->actingAs($owner)->get(route('owner.reports.inventory'));
        $invReport->assertOk();
        $invReport->assertSee(config('mitra.address'));
    }

    public function test_product_edit_form_passes_estimated_hpp_and_renders_below_hpp_warning(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Ikan Salmon Fillet',
            'unit' => 'kg',
            'standard_price' => 200000,
        ]);

        $product = Product::factory()->create([
            'name' => 'Salmon Teriyaki',
            'unit' => 'porsi',
            'selling_price' => 25000,
        ]);

        $product->recipeItems()->create([
            'ingredient_id' => $ingredient->id,
            'quantity_per_unit' => 0.2,
            'unit' => 'kg',
        ]);

        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $response = $this->actingAs($produksi)->get(route('products.edit', $product));
        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Products/Edit')
                ->where('hppBreakdown.hpp', fn ($v): bool => (float) $v === 40000.0)
            );

        $editSource = (string) file_get_contents(resource_path('js/Pages/Products/Edit.tsx'));
        $this->assertStringContainsString('Estimasi HPP bahan saat ini:', $editSource);
        $this->assertStringContainsString('isBelowHpp', $editSource);
    }
}
