<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\Product;
use App\Models\ProductionPlan;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Commit1AdminRoleAndReceiptDraftTest extends TestCase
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

    public function test_admin_creating_or_renaming_customer_redirects_with_search_so_it_is_immediately_visible(): void
    {
        // Buat 15 pelanggan berawalan huruf A agar pelanggan huruf Z terlempar ke halaman 2 bila tanpa pencarian
        for ($i = 1; $i <= 15; $i++) {
            Customer::factory()->create(['name' => sprintf('Arunika Pelanggan %02d', $i)]);
        }

        $createResponse = $this->actingAs($this->admin)->post(route('customers.store'), [
            'name' => 'Zebra Katering Fiktif',
            'phone' => '081200009999',
            'email' => 'zebra@example.test',
            'address' => 'Jl. Fiktif No. 1',
            'is_active' => '1',
        ]);

        $createResponse->assertRedirect(route('customers.index', ['search' => 'Zebra Katering Fiktif']));

        $this->actingAs($this->admin)
            ->get(route('customers.index', ['search' => 'Zebra Katering Fiktif']))
            ->assertOk()
            ->assertSee('Zebra Katering Fiktif');

        $customer = Customer::where('name', 'Zebra Katering Fiktif')->firstOrFail();

        $updateResponse = $this->actingAs($this->admin)->put(route('customers.update', $customer), [
            'name' => 'Zeta Katering Fiktif Baru',
            'phone' => '081200009999',
            'email' => 'zebra@example.test',
            'address' => 'Jl. Fiktif No. 1',
            'is_active' => '1',
        ]);

        $updateResponse->assertRedirect(route('customers.index', ['search' => 'Zeta Katering Fiktif Baru']));
    }

    public function test_customers_routes_are_strictly_admin_only(): void
    {
        $customer = Customer::factory()->create();

        foreach ([$this->produksi, $this->gudang, $this->owner] as $user) {
            $this->actingAs($user)->get(route('customers.index'))->assertForbidden();
            $this->actingAs($user)->get(route('customers.show', $customer))->assertForbidden();
            $this->actingAs($user)->get(route('customers.create'))->assertForbidden();
            $this->actingAs($user)->post(route('customers.store'), ['name' => 'Ilegal'])->assertForbidden();
        }
    }

    public function test_admin_is_forbidden_from_writing_products_recipes_stock_cards_realizations_and_usages(): void
    {
        $product = Product::factory()->create();
        $ingredient = Ingredient::factory()->create(['current_stock' => 20]);
        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-20261214-8801',
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $this->produksi->id,
        ]);
        $detail = $plan->details()->create([
            'product_id' => $product->id,
            'planned_quantity' => 10,
        ]);

        // Menu & Nilai Gizi + Resep: hanya monitoring, tulis 403
        $this->actingAs($this->admin)->get(route('products.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('products.show', $product))->assertOk();
        $this->actingAs($this->admin)->get(route('products.create'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('products.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->admin)->get(route('products.edit', $product))->assertForbidden();
        $this->actingAs($this->admin)->put(route('products.update', $product), ['name' => 'X'])->assertForbidden();
        $this->actingAs($this->admin)->patch(route('products.toggle-status', $product))->assertForbidden();
        $this->actingAs($this->admin)->delete(route('products.destroy', $product))->assertForbidden();
        $this->actingAs($this->admin)->get(route('products.recipe.edit', $product))->assertForbidden();
        $this->actingAs($this->admin)->put(route('products.recipe.update', $product), ['items' => []])->assertForbidden();

        // Kartu Stok: hanya monitoring, opname/penyesuaian 403
        $this->actingAs($this->admin)->get(route('stock-cards.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('stock-adjustments.create'))->assertForbidden();
        $this->actingAs($this->admin)->post(route('stock-adjustments.store'), [
            'ingredient_id' => $ingredient->id,
            'physical_count' => 15,
            'notes' => 'Coba opname ilegal',
        ])->assertForbidden();

        // Realisasi & Pemakaian Bahan Riil: Admin monitoring 200, tulis 403
        $this->actingAs($this->admin)->get(route('productions.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('production-plans.material-usages.show', $plan))->assertOk();
        $this->actingAs($this->admin)->get(route('productions.create'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('production-plans.realization.create', $plan))->assertForbidden();
        $this->actingAs($this->admin)->post(route('production-plans.realization.store', $plan), [
            'items' => [['detail_id' => $detail->id, 'actual_quantity' => 10]],
        ])->assertForbidden();
        $this->actingAs($this->admin)->get(route('production-plans.material-usages.create', $plan))->assertForbidden();
        $this->actingAs($this->admin)->post(route('production-plans.material-usages.store', $plan), [
            'items' => [[
                'ingredient_id' => $ingredient->id,
                'planned_quantity' => 1,
                'actual_quantity' => 1,
                'unit' => $ingredient->unit,
            ]],
        ])->assertForbidden();
    }

    public function test_admin_standalone_receipt_starts_pending_does_not_alter_stock_and_is_searchable_by_langsung(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'UD Arunika Langsung']);
        $ingredient = Ingredient::factory()->create([
            'name' => 'Beras Pandan Fiktif',
            'unit' => 'kg',
            'current_stock' => 10,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->post(route('material-receipts.store'), [
            'purchase_order_id' => null,
            'supplier_id' => $supplier->id,
            'receipt_date' => now()->toDateString(),
            'notes' => 'Nota belanja pasar pagi',
            'items' => [
                [
                    'ingredient_id' => $ingredient->id,
                    'good_quantity' => 5,
                    'damaged_quantity' => 1,
                    'damaged_condition' => MaterialCondition::Rusak->value,
                    'unit' => 'kg',
                    'unit_price' => 14000,
                ],
            ],
        ]);

        $response->assertRedirect();

        /** @var MaterialReceipt $receipt */
        $receipt = MaterialReceipt::latest('id')->firstOrFail();
        $this->assertSame(MaterialReceiptStatus::PendingConfirmation->value, $receipt->status);
        $this->assertNull($receipt->purchase_order_id);

        // Stok dan Kartu Stok BELUM berubah sebelum dikonfirmasi Gudang
        $this->assertEquals(10.0, (float) $ingredient->fresh()->current_stock);
        $this->assertDatabaseMissing('ingredient_stock_transactions', [
            'reference_type' => 'material_receipt',
            'reference_id' => $receipt->id,
        ]);

        // Muncul di daftar Gudang dan bisa dicari dengan kata "Langsung", nama bahan, supplier, dan catatan
        foreach (['Langsung', 'Beras Pandan Fiktif', 'UD Arunika Langsung', 'belanja pasar', $receipt->receipt_number] as $keyword) {
            $this->actingAs($this->gudang)
                ->get(route('material-receipts.index', ['status' => 'pending_confirmation', 'search' => $keyword]))
                ->assertOk()
                ->assertSee($receipt->receipt_number);
        }

        // Muncul juga di Dashboard Gudang
        $this->actingAs($this->gudang)
            ->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertSee($receipt->receipt_number);
    }
}
