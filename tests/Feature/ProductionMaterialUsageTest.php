<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\Product;
use App\Models\ProductIngredient;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProductionMaterialUsageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $produksi;

    private User $gudang;

    private User $owner;

    private ProductionPlan $plan;

    private Ingredient $ingredient;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $this->gudang = User::factory()->create(['role' => UserRole::Gudang]);
        $this->owner = User::factory()->create(['role' => UserRole::Owner]);

        $this->ingredient = Ingredient::factory()->create([
            'name' => 'Bawang Putih Kating',
            'unit' => 'kg',
            'current_stock' => 15,
            'is_active' => true,
        ]);

        $product = Product::factory()->create([
            'name' => 'Sup Ayam Jamur Sehat',
            'is_active' => true,
        ]);

        ProductIngredient::create([
            'product_id' => $product->id,
            'ingredient_id' => $this->ingredient->id,
            'quantity_per_unit' => 0.05,
            'unit' => 'kg',
        ]);

        $this->plan = ProductionPlan::create([
            'created_by' => $this->admin->id,
            'plan_number' => 'PLN-20261027-0001',
            'plan_date' => now()->format('Y-m-d'),
            'production_date' => now()->format('Y-m-d'),
            'status' => 'in_progress',
        ]);

        ProductionPlanDetail::create([
            'production_plan_id' => $this->plan->id,
            'product_id' => $product->id,
            'planned_quantity' => 100,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('production-plans.material-usages.create', $this->plan))
            ->assertRedirect(route('login'));
    }

    public function test_only_produksi_can_access_create_form_and_admin_is_forbidden(): void
    {
        $this->actingAs($this->produksi)
            ->get(route('production-plans.material-usages.create', $this->plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/MaterialUsages/Create')
                ->where('items.0.ingredient_name', 'Bawang Putih Kating')
                ->where('items.0.planned_quantity', 5)
            );

        $this->actingAs($this->admin)
            ->get(route('production-plans.material-usages.create', $this->plan))
            ->assertForbidden();
    }

    public function test_gudang_and_owner_cannot_access_create_form(): void
    {
        $this->actingAs($this->gudang)
            ->get(route('production-plans.material-usages.create', $this->plan))
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->get(route('production-plans.material-usages.create', $this->plan))
            ->assertForbidden();
    }

    public function test_all_roles_can_view_material_usages_evaluation_page(): void
    {
        foreach ([$this->admin, $this->produksi, $this->gudang, $this->owner] as $user) {
            $this->actingAs($user)
                ->get(route('production-plans.material-usages.show', $this->plan))
                ->assertOk()
                ->assertInertia(fn (Assert $page): Assert => $page
                    ->component('ProductionPlans/MaterialUsages/Show')
                    ->where('plan.id', $this->plan->id)
                    ->has('usages', 0)
                );
        }
    }

    public function test_produksi_can_save_actual_material_usages_and_calculate_difference(): void
    {
        $payload = [
            'items' => [
                [
                    'ingredient_id' => $this->ingredient->id,
                    'planned_quantity' => 5.0, // 100 porsi x 0.05 kg = 5 kg
                    'actual_quantity' => 5.25, // Dapur memakai 5.25 kg (+0.25 kg lebih)
                    'unit' => 'kg',
                    'notes' => 'Tumpah 250gr saat proses blender bumbu',
                ],
            ],
        ];

        $response = $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $this->plan), $payload);

        $response->assertRedirect(route('production-plans.material-usages.show', $this->plan));

        $this->assertDatabaseHas('production_material_usages', [
            'production_plan_id' => $this->plan->id,
            'ingredient_id' => $this->ingredient->id,
            'planned_quantity' => 5.0,
            'actual_quantity' => 5.25,
            'difference_quantity' => 0.25,
            'notes' => 'Tumpah 250gr saat proses blender bumbu',
            'recorded_by' => $this->produksi->id,
        ]);
    }

    public function test_gudang_monitors_usable_leftovers_without_changing_stock(): void
    {
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $this->plan), [
                'items' => [[
                    'ingredient_id' => $this->ingredient->id,
                    'planned_quantity' => 5,
                    'actual_quantity' => 4.25,
                    'remaining_quantity' => 0.75,
                    'unit' => 'kg',
                ]],
            ])->assertSessionHasNoErrors();

        $this->actingAs($this->gudang)
            ->get(route('material-returns.index', ['sort' => 'remaining_quantity', 'dir' => 'asc']))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('MaterialReturns/Index')
                ->where('filters.sort', 'remaining_quantity')
                ->where('filters.dir', 'asc')
                ->where('returns.data.0.plan_number', $this->plan->plan_number)
                ->where('returns.data.0.remaining_quantity', 0.75)
                ->where('returns.data.0.recorder_name', $this->produksi->name)
            );
        $this->assertEquals(15, $this->ingredient->fresh()->current_stock);
    }

    public function test_master_price_changes_do_not_alter_historical_material_usage_or_order_costs(): void
    {
        $this->ingredient->update(['standard_price' => 10000]);

        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $this->plan), [
                'items' => [
                    [
                        'ingredient_id' => $this->ingredient->id,
                        'planned_quantity' => 5.0,
                        'actual_quantity' => 6.0,
                        'unit' => 'kg',
                    ],
                ],
            ])
            ->assertRedirect(route('production-plans.material-usages.show', $this->plan));

        $this->assertDatabaseHas('production_material_usages', [
            'production_plan_id' => $this->plan->id,
            'ingredient_id' => $this->ingredient->id,
            'unit_cost' => 10000.00,
        ]);

        // Catat juga pesanan katering saat harga jual produk Rp 20.000
        $customer = Customer::factory()->create();
        $menu = Product::factory()->create(['selling_price' => 20000]);
        $order = CateringOrder::create([
            'customer_id' => $customer->id,
            'created_by' => $this->admin->id,
            'order_date' => now()->format('Y-m-d'),
            'delivery_date' => now()->addDay()->format('Y-m-d'),
            'status' => 'confirmed',
            'total_amount' => 200000,
        ]);
        $order->details()->create([
            'product_id' => $menu->id,
            'quantity' => 10,
            'unit_price' => 20000,
            'subtotal' => 200000,
        ]);

        // Ubah harga master bahan baku & harga jual menu ke nilai baru
        $this->ingredient->update(['standard_price' => 25000]);
        $menu->update(['selling_price' => 35000]);

        // Riwayat biaya pemakaian bahan harus tetap mengunci harga Rp 10.000 -> 50.000 & 60.000
        $usageView = $this->actingAs($this->owner)->get(route('production-plans.material-usages.show', $this->plan));
        $usageView->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/MaterialUsages/Show')
                ->where('usages.0.display_unit_cost', 10000)
                ->where('usages.0.planned_cost', 50000)
                ->where('usages.0.actual_cost', 60000)
                ->where('totalPlannedCost', 50000)
                ->where('totalActualCost', 60000)
                ->where('costVariance', 10000)
            );

        // Riwayat pesanan katering tetap mengunci harga Rp 20.000 / subtotal Rp 200.000
        $orderView = $this->actingAs($this->admin)->get(route('catering-orders.show', $order));
        $orderView->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('order.details.0.unit_price', fn ($v): bool => (float) $v === 20000.0)
                ->where('order.details.0.subtotal', fn ($v): bool => (float) $v === 200000.0)
            );
    }

    public function test_missing_price_stores_null_snapshot_and_backfill_command_fills_from_received_po(): void
    {
        $this->ingredient->update(['standard_price' => 0]);

        // Simpan pemakaian saat bahan belum punya harga -> unit_cost harus NULL (bukan 0.00 terkunci)
        $this->actingAs($this->produksi)
            ->post(route('production-plans.material-usages.store', $this->plan), [
                'items' => [
                    [
                        'ingredient_id' => $this->ingredient->id,
                        'planned_quantity' => 3.0,
                        'actual_quantity' => 3.0,
                        'unit' => 'kg',
                    ],
                ],
            ])
            ->assertRedirect(route('production-plans.material-usages.show', $this->plan));

        $usage = ProductionMaterialUsage::where('production_plan_id', $this->plan->id)
            ->where('ingredient_id', $this->ingredient->id)
            ->firstOrFail();
        $this->assertNull($usage->unit_cost);

        $this->actingAs($this->owner)
            ->get(route('production-plans.material-usages.show', $this->plan))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/MaterialUsages/Show')
                ->where('usages.0.display_unit_cost', null)
            );

        // Buat PO diterima dengan harga valid
        $supplier = Supplier::factory()->create();
        $po = PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-BF-0001',
            'order_date' => now()->toDateString(),
            'status' => PurchaseOrderStatus::Received,
        ]);
        PurchaseOrderDetail::create([
            'purchase_order_id' => $po->id,
            'ingredient_id' => $this->ingredient->id,
            'quantity' => 10,
            'unit' => 'kg',
            'price' => 18000,
            'subtotal' => 180000,
        ]);
        MaterialReceipt::create([
            'purchase_order_id' => $po->id,
            'received_by' => $this->admin->id,
            'status' => MaterialReceiptStatus::Confirmed->value,
            'receipt_number' => 'RC-BF-0001',
            'receipt_date' => now()->toDateString(),
        ]);

        // Dry-run tidak mengubah DB
        $this->artisan('production:backfill-usage-costs --dry-run')->assertSuccessful();
        $this->assertNull($usage->fresh()->unit_cost);

        // Eksekusi backfill mengisi unit_cost yang NULL dari PO diterima
        $this->artisan('production:backfill-usage-costs')->assertSuccessful();
        $this->assertEquals(18000.00, (float) $usage->fresh()->unit_cost);
    }

    public function test_unit_cost_migration_rolls_back_and_reapplies_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_11_000001_add_unit_cost_to_production_material_usages_table.php');

        $this->assertTrue(Schema::hasColumn('production_material_usages', 'unit_cost'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('production_material_usages', 'unit_cost'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('production_material_usages', 'unit_cost'));
    }
}
