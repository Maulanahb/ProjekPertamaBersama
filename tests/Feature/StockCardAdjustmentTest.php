<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\SupplyOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockCardAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $gudang;

    private User $customerUser;

    private Ingredient $ingredient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->customerUser = User::factory()->create(['role' => UserRole::Customer]);

        $this->ingredient = Ingredient::factory()->create([
            'name' => 'Garam Beryodium Halus',
            'unit' => 'kg',
            'current_stock' => 50.0,
            'is_active' => true,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('stock-cards.index'))->assertRedirect(route('login'));
        $this->get(route('stock-adjustments.create'))->assertRedirect(route('login'));
    }

    public function test_admin_and_gudang_can_view_stock_cards_index(): void
    {
        IngredientStockTransaction::create([
            'ingredient_id' => $this->ingredient->id,
            'transaction_type' => 'in',
            'quantity' => 50.0,
            'transaction_date' => now()->format('Y-m-d'),
            'reference_type' => 'initial_stock',
            'notes' => 'Saldo awal stok',
            'created_by' => $this->admin->id,
        ]);

        foreach ([$this->admin, $this->gudang] as $user) {
            $this->actingAs($user)
                ->get(route('stock-cards.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('StockCards/Index')
                    ->where('transactions.data.0.ingredient_name', $this->ingredient->name)
                    ->where('transactions.data.0.source.label', 'Saldo Awal')
                    ->where('transactions.data.0.balance_after', 50)
                    ->missing('transactions.data.0.creator')
                );
        }
    }

    public function test_stock_balances_follow_chronology_even_when_filtered_or_sorted(): void
    {
        foreach (['in' => 60, 'out' => 8, 'adjustment' => -2] as $type => $quantity) {
            IngredientStockTransaction::create([
                'ingredient_id' => $this->ingredient->id,
                'transaction_type' => $type,
                'quantity' => $quantity,
                'transaction_date' => '2026-10-27',
                'reference_type' => $type === 'adjustment' ? 'adjustment' : 'initial_stock',
                'created_by' => $this->gudang->id,
            ]);
        }

        $this->actingAs($this->gudang)->get(route('stock-cards.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('transactions.data.0.balance_after', 50)
                ->where('transactions.data.1.balance_after', 52)
                ->where('transactions.data.2.balance_after', 60)
            );
        $this->get(route('stock-cards.index', ['sort' => 'transaction_date', 'dir' => 'asc']))
            ->assertInertia(fn (Assert $page): Assert => $page->where('transactions.data.0.balance_after', 60));
        $this->get(route('stock-cards.index', ['transaction_type' => 'out', 'sort' => 'unknown']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->has('transactions.data', 1)
                ->where('filters.sort', 'transaction_date')
                ->where('transactions.data.0.balance_after', 52)
            );
    }

    public function test_customer_cannot_access_stock_cards_index(): void
    {
        $this->actingAs($this->customerUser)
            ->get(route('stock-cards.index'))
            ->assertForbidden();
    }

    public function test_sorting_by_ingredient_keeps_each_materials_own_balance(): void
    {
        $second = Ingredient::factory()->create(['name' => 'Beras', 'current_stock' => 12.5, 'is_active' => true]);
        foreach ([$second, $this->ingredient] as $ingredient) {
            IngredientStockTransaction::create([
                'ingredient_id' => $ingredient->id,
                'transaction_type' => 'in',
                'quantity' => $ingredient->current_stock,
                'transaction_date' => '2026-10-28',
                'reference_type' => 'initial_stock',
                'created_by' => $this->admin->id,
            ]);
        }

        $this->actingAs($this->admin)->get(route('stock-cards.index', ['sort' => 'ingredient_name', 'dir' => 'asc']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('transactions.data.0.ingredient_name', 'Beras')
                ->where('transactions.data.0.balance_after', 12.5)
                ->where('transactions.data.1.balance_after', 50)
            );
    }

    public function test_admin_and_gudang_can_access_adjustment_form(): void
    {
        $this->actingAs($this->gudang)
            ->get(route('stock-adjustments.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('StockCards/Adjustment')
                ->where('selectedIngredientId', $this->ingredient->id)
                ->where('ingredients.0.current_stock', 50)
            );

        $this->actingAs($this->admin)
            ->get(route('stock-adjustments.create'))
            ->assertOk();

        $this->get(route('gudang.dashboard'))->assertOk();
    }

    public function test_adjustment_preselects_requested_active_ingredient_and_falls_back_for_inactive_ingredient(): void
    {
        $ingredient = Ingredient::factory()->create(['name' => 'Tepung', 'is_active' => true]);
        $url = route('stock-adjustments.create', ['ingredient_id' => $ingredient->id]);

        $this->actingAs($this->gudang)->get($url)
            ->assertInertia(fn (Assert $page): Assert => $page->where('selectedIngredientId', $ingredient->id));

        $ingredient->update(['is_active' => false]);
        $this->get($url)
            ->assertInertia(fn (Assert $page): Assert => $page->where('selectedIngredientId', $this->ingredient->id));
    }

    public function test_customer_cannot_access_adjustment_form(): void
    {
        $this->actingAs($this->customerUser)
            ->get(route('stock-adjustments.create'))
            ->assertForbidden();
    }

    public function test_gudang_can_perform_stock_adjustment_when_stock_shrinks(): void
    {
        $payload = [
            'ingredient_id' => $this->ingredient->id,
            'physical_count' => 48.5, // Saldo sistem 50 -> fisik 48.5 (selisih -1.5 kg)
            'adjustment_date' => now()->format('Y-m-d'),
            'notes' => 'Susut akibat kemasan lembap saat opname fisik',
        ];

        $response = $this->actingAs($this->gudang)
            ->post(route('stock-adjustments.store'), $payload);

        $response->assertRedirect(route('stock-cards.index', ['ingredient_id' => $this->ingredient->id]));

        // Transaksi mutasi tipe 'adjustment' tercatat
        $this->assertDatabaseHas('ingredient_stock_transactions', [
            'ingredient_id' => $this->ingredient->id,
            'transaction_type' => 'adjustment',
            'quantity' => -1.5,
            'created_by' => $this->gudang->id,
        ]);

        // Saldo stok diupdate menjadi nilai fisik
        $this->assertEquals(48.5, (float) $this->ingredient->fresh()->current_stock);
    }

    public function test_notes_reason_is_mandatory_for_stock_adjustment(): void
    {
        $payload = [
            'ingredient_id' => $this->ingredient->id,
            'physical_count' => 45.0,
            'adjustment_date' => now()->format('Y-m-d'),
            'notes' => '', // Kosong -> harus gagal validasi (FR-26)
        ];

        $response = $this->actingAs($this->gudang)
            ->post(route('stock-adjustments.store'), $payload);

        $response->assertSessionHasErrors('notes');
        $this->assertEquals(50.0, (float) $this->ingredient->fresh()->current_stock);
    }

    public function test_stock_card_links_supply_order_waste_entries_to_supply_order(): void
    {
        $customer = Customer::factory()->create(['name' => 'RS Kartu Stok']);
        $order = SupplyOrder::create([
            'order_number' => 'SO-WASTE-001',
            'customer_id' => $customer->id,
            'source_type' => 'manual',
            'order_date' => today()->toDateString(),
            'delivery_date' => today()->toDateString(),
            'status' => 'delivered',
        ]);

        IngredientStockTransaction::create([
            'ingredient_id' => $this->ingredient->id,
            'transaction_type' => 'out',
            'quantity' => 0.5,
            'transaction_date' => today()->toDateString(),
            'reference_type' => 'supply_order_waste',
            'reference_id' => $order->id,
            'notes' => 'Sisa non-stok packing SO-WASTE-001',
            'created_by' => $this->gudang->id,
        ]);

        $this->actingAs($this->gudang)
            ->get(route('stock-cards.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('transactions.data.0.source.label', 'Susut Packing SO-WASTE-001')
                ->where('transactions.data.0.source.href', route('supply-orders.show', $order))
                ->where('transactions.data.0.source.route_name', 'supply-orders.show')
            );
    }
}
