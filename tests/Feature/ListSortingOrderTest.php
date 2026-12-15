<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\ProductionPlanStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ListSortingOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_operational_lists_support_descending_and_ascending_sort(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $produksi = User::factory()->create(['role' => UserRole::Produksi]);
        $gudang = User::factory()->create(['role' => UserRole::Gudang]);

        $olderDate = now()->subDays(5)->toDateString();
        $newerDate = now()->toDateString();

        $customer = Customer::factory()->create();
        $supplier = Supplier::factory()->create();

        // 1. Rencana Produksi & Realisasi Masak
        ProductionPlan::create([
            'plan_number' => 'PLN-SORT-OLD',
            'plan_date' => $olderDate,
            'production_date' => $olderDate,
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $produksi->id,
        ]);
        ProductionPlan::create([
            'plan_number' => 'PLN-SORT-NEW',
            'plan_date' => $newerDate,
            'production_date' => $newerDate,
            'status' => ProductionPlanStatus::InProgress,
            'created_by' => $produksi->id,
        ]);

        $this->actingAs($produksi)
            ->get(route('production-plans.index', ['sort' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['PLN-SORT-NEW', 'PLN-SORT-OLD']);

        $this->actingAs($produksi)
            ->get(route('production-plans.index', ['sort' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['PLN-SORT-OLD', 'PLN-SORT-NEW']);

        $this->actingAs($produksi)
            ->get(route('productions.index', ['status' => 'in_progress', 'sort' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['PLN-SORT-OLD', 'PLN-SORT-NEW']);

        // 2. Pesanan Katering
        CateringOrder::create([
            'order_number' => 'ORD-SORT-OLD',
            'customer_id' => $customer->id,
            'order_date' => $olderDate,
            'delivery_date' => $olderDate,
            'status' => 'confirmed',
            'total_amount' => 100000,
            'created_by' => $admin->id,
        ]);
        CateringOrder::create([
            'order_number' => 'ORD-SORT-NEW',
            'customer_id' => $customer->id,
            'order_date' => $newerDate,
            'delivery_date' => $newerDate,
            'status' => 'confirmed',
            'total_amount' => 200000,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('catering-orders.index', ['sort' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['ORD-SORT-OLD', 'ORD-SORT-NEW']);

        $this->actingAs($admin)
            ->get(route('catering-orders.index', ['sort' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['ORD-SORT-NEW', 'ORD-SORT-OLD']);

        // 3. Material Request
        $mrOld = MaterialRequest::create([
            'request_date' => $olderDate,
            'status' => 'pending',
            'requested_by' => $produksi->id,
        ]);
        $mrNew = MaterialRequest::create([
            'request_date' => $newerDate,
            'status' => 'pending',
            'requested_by' => $produksi->id,
        ]);

        $mrOldCode = '#MR-'.str_pad((string) $mrOld->id, 4, '0', STR_PAD_LEFT);
        $mrNewCode = '#MR-'.str_pad((string) $mrNew->id, 4, '0', STR_PAD_LEFT);

        $this->actingAs($gudang)
            ->get(route('material-requests.index', ['status' => 'pending', 'sort' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder([$mrOldCode, $mrNewCode]);

        // 4. Purchase Order
        PurchaseOrder::create([
            'order_number' => 'PO-SORT-OLD',
            'vendor_id' => $supplier->id,
            'order_date' => $olderDate,
            'expected_date' => $olderDate,
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $gudang->id,
        ]);
        PurchaseOrder::create([
            'order_number' => 'PO-SORT-NEW',
            'vendor_id' => $supplier->id,
            'order_date' => $newerDate,
            'expected_date' => $newerDate,
            'status' => PurchaseOrderStatus::Ordered,
            'created_by' => $gudang->id,
        ]);

        $this->actingAs($gudang)
            ->get(route('purchase-orders.index', ['sort' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['PO-SORT-OLD', 'PO-SORT-NEW']);

        // 5. Penerimaan Bahan
        MaterialReceipt::create([
            'receipt_number' => 'RC-SORT-OLD',
            'supplier_id' => $supplier->id,
            'receipt_date' => $olderDate,
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id,
        ]);
        MaterialReceipt::create([
            'receipt_number' => 'RC-SORT-NEW',
            'supplier_id' => $supplier->id,
            'receipt_date' => $newerDate,
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($gudang)
            ->get(route('material-receipts.index', ['status' => 'confirmed', 'sort' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['RC-SORT-OLD', 'RC-SORT-NEW']);
    }
}
