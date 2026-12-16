<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Commit4OwnerReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create(['role' => UserRole::Owner, 'status' => 'aktif']);
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
    }

    public function test_owner_can_monitor_all_operational_dashboards_lists_and_export_pdfs(): void
    {
        $customer = Customer::factory()->create(['name' => 'Klien Owner Monitor']);
        $supplier = Supplier::factory()->create(['name' => 'Supplier Owner Monitor', 'is_active' => true]);
        $ingredient = Ingredient::factory()->create(['name' => 'Beras Owner Monitor', 'is_active' => true]);
        $product = Product::factory()->create(['name' => 'Menu Owner Monitor', 'is_active' => true]);

        $order = CateringOrder::create([
            'order_number' => 'ORD-OWN-001',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->toDateString(),
            'status' => 'confirmed',
            'total_amount' => 500000,
            'created_by' => $this->admin->id,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-OWN-001',
            'catering_order_id' => $order->id,
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Scheduled,
            'created_by' => $this->admin->id,
        ]);

        $mr = MaterialRequest::create([
            'production_plan_id' => $plan->id,
            'requested_by' => $this->admin->id,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $po = PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-OWN-001',
            'order_date' => now()->toDateString(),
            'expected_date' => now()->toDateString(),
            'status' => PurchaseOrderStatus::Ordered,
        ]);

        $receipt = MaterialReceipt::create([
            'receipt_number' => 'RC-OWN-001',
            'supplier_id' => $supplier->id,
            'supplier_name_snapshot' => $supplier->name,
            'received_by' => $this->admin->id,
            'receipt_date' => now()->toDateString(),
            'status' => MaterialReceiptStatus::PendingConfirmation->value,
        ]);

        $readRoutes = [
            route('owner.dashboard'),
            route('owner.production-monitoring.index'),
            route('owner.reports.index'),
            route('owner.nutrition.index'),
            route('catering-orders.index'),
            route('catering-orders.show', $order),
            route('production-plans.index'),
            route('production-plans.calendar'),
            route('production-plans.show', $plan),
            route('production-plans.ingredients', $plan),
            route('productions.index'),
            route('production-plans.material-usages.show', $plan),
            route('material-requests.index'),
            route('material-requests.show', $mr),
            route('purchase-orders.index'),
            route('purchase-orders.show', $po),
            route('material-receipts.index'),
            route('material-receipts.show', $receipt),
            route('stock-cards.index'),
            route('ingredients.index'),
            route('ingredients.show', $ingredient),
            route('suppliers.index'),
            route('suppliers.show', $supplier),
            route('products.index'),
            route('products.show', $product),
        ];

        foreach ($readRoutes as $url) {
            $this->actingAs($this->owner)->get($url)->assertOk();
        }

        // Halaman cetak laporan resmi Owner (Produksi, Persediaan, Supplier)
        foreach ([
            route('owner.reports.production'),
            route('owner.reports.inventory'),
            route('owner.reports.suppliers'),
        ] as $reportUrl) {
            $this->actingAs($this->owner)->get($reportUrl)->assertOk();
        }

        // Ekspor PDF langsung (DomPDF) modul operasional untuk Owner
        foreach ([
            route('export.data', ['module' => 'catering-orders', 'format' => 'pdf']),
            route('export.data', ['module' => 'ingredients', 'format' => 'pdf']),
            route('export.data', ['module' => 'suppliers', 'format' => 'pdf']),
            route('export.data', ['module' => 'products', 'format' => 'pdf']),
        ] as $pdfUrl) {
            $resp = $this->actingAs($this->owner)->get($pdfUrl);
            $resp->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('content-type'));
        }

        // UI tidak menampilkan tombol aksi tulis untuk Owner pada halaman monitoring
        $this->actingAs($this->owner)->get(route('production-plans.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ProductionPlans/Index')
                ->where('auth.permissions', fn ($p): bool => ($p['production-plans.manage'] ?? true) === false)
            );
        $this->actingAs($this->owner)->get(route('catering-orders.show', $order))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('CateringOrders/Show')
                ->where('auth.permissions', fn ($p): bool => ($p['catering-orders.manage'] ?? true) === false)
            );
        $this->actingAs($this->owner)->get(route('stock-cards.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('StockCards/Index')
                ->where('auth.permissions', fn ($p): bool => ($p['stock-adjustments.create'] ?? true) === false)
            );
    }

    public function test_owner_is_forbidden_from_every_write_and_status_mutation_endpoint(): void
    {
        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['is_active' => true]);

        $order = CateringOrder::create([
            'order_number' => 'ORD-OWN-403',
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'delivery_date' => now()->toDateString(),
            'status' => 'pending',
            'total_amount' => 100000,
            'created_by' => $this->admin->id,
        ]);

        $plan = ProductionPlan::create([
            'plan_number' => 'PLN-OWN-403',
            'catering_order_id' => $order->id,
            'plan_date' => now()->toDateString(),
            'production_date' => now()->toDateString(),
            'status' => ProductionPlanStatus::Draft,
            'created_by' => $this->admin->id,
        ]);

        $mr = MaterialRequest::create([
            'production_plan_id' => $plan->id,
            'requested_by' => $this->admin->id,
            'request_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $po = PurchaseOrder::create([
            'vendor_id' => $supplier->id,
            'created_by' => $this->admin->id,
            'order_number' => 'PO-OWN-403',
            'order_date' => now()->toDateString(),
            'expected_date' => now()->toDateString(),
            'status' => PurchaseOrderStatus::Draft,
        ]);

        $receipt = MaterialReceipt::create([
            'receipt_number' => 'RC-OWN-403',
            'supplier_id' => $supplier->id,
            'supplier_name_snapshot' => $supplier->name,
            'received_by' => $this->admin->id,
            'receipt_date' => now()->toDateString(),
            'status' => MaterialReceiptStatus::PendingConfirmation->value,
        ]);

        $usage = ProductionMaterialUsage::create([
            'production_plan_id' => $plan->id,
            'ingredient_id' => $ingredient->id,
            'planned_quantity' => 5,
            'actual_quantity' => 4,
            'difference_quantity' => -1,
            'remaining_quantity' => 1,
            'return_status' => 'pending_return',
            'unit' => 'kg',
            'recorded_by' => $this->admin->id,
        ]);

        $forbiddenCalls = [
            // Admin & Staff management
            ['get', route('admin.users.index')],
            ['post', route('admin.users.store')],
            ['get', route('admin.account-requests.index')],
            ['get', route('admin.password-resets.index')],
            // Customers (Admin-only)
            ['get', route('customers.index')],
            ['post', route('customers.store')],
            ['get', route('export.data', ['module' => 'customers', 'format' => 'pdf'])],
            // Suppliers write
            ['post', route('suppliers.store')],
            ['put', route('suppliers.update', $supplier)],
            ['delete', route('suppliers.destroy', $supplier)],
            // Ingredients write
            ['post', route('ingredients.store')],
            ['put', route('ingredients.update', $ingredient)],
            ['delete', route('ingredients.destroy', $ingredient)],
            // Products & Recipe write
            ['post', route('products.store')],
            ['put', route('products.update', $product)],
            ['put', route('products.recipe.update', $product)],
            ['delete', route('products.destroy', $product)],
            // Catering Orders write & status
            ['post', route('catering-orders.store')],
            ['patch', route('catering-orders.update', $order)],
            ['patch', route('catering-orders.update-status', $order), ['status' => 'confirmed']],
            // Production Plans write
            ['post', route('production-plans.store')],
            ['put', route('production-plans.update', $plan)],
            ['delete', route('production-plans.destroy', $plan)],
            // Material Requests write, approve, verify, reject
            ['post', route('material-requests.store')],
            ['post', route('production-plans.material-requests.store', $plan)],
            ['post', route('material-requests.approve', $mr)],
            ['post', route('material-requests.verify', $mr)],
            ['post', route('material-requests.reject', $mr)],
            // Purchase Orders write & status
            ['post', route('purchase-orders.store')],
            ['patch', route('purchase-orders.update-status', $po), ['status' => 'ordered']],
            // Material Receipts write, confirm, reject, cancel
            ['post', route('material-receipts.store')],
            ['put', route('material-receipts.update', $receipt)],
            ['patch', route('material-receipts.cancel', $receipt)],
            ['post', route('material-receipts.confirm', $receipt)],
            ['post', route('material-receipts.reject', $receipt)],
            // Realizations & Material Usages
            ['post', route('production-plans.realization.store', $plan)],
            ['post', route('production-plans.material-usages.store', $plan)],
            // Stock Adjustments
            ['get', route('stock-adjustments.create')],
            ['post', route('stock-adjustments.store')],
        ];

        foreach ($forbiddenCalls as $call) {
            $method = $call[0];
            $url = $call[1];
            $payload = $call[2] ?? [];

            $this->actingAs($this->owner)
                ->{$method}($url, $payload)
                ->assertForbidden();
        }
    }
}
