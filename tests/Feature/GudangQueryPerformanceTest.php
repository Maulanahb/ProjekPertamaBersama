<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\MaterialRequestStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GudangQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_requests_index_uses_single_group_by_status_count(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
        $produksi = User::factory()->create(['role' => UserRole::Produksi, 'status' => 'aktif']);

        $statuses = [
            MaterialRequestStatus::Pending->value,
            MaterialRequestStatus::ApprovedWaitingDelivery->value,
            MaterialRequestStatus::PartiallyFulfilled->value,
            MaterialRequestStatus::Fulfilled->value,
            MaterialRequestStatus::Rejected->value,
        ];

        foreach (range(1, 15) as $i) {
            MaterialRequest::create([
                'requested_by' => $produksi->id,
                'request_date' => now()->toDateString(),
                'status' => $statuses[$i % count($statuses)],
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($gudang)->get(route('material-requests.index', ['status' => 'all']))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $hasGroupBy = collect($queries)->contains(
            fn (array $q): bool => str_contains(strtolower((string) ($q['query'] ?? '')), 'group by')
        );
        $this->assertTrue($hasGroupBy, 'MaterialRequestController::index harus memakai 1 query GROUP BY status.');
        $this->assertLessThanOrEqual(9, count($queries), 'Daftar Material Request tidak boleh memiliki N+1 query.');
    }

    public function test_gudang_dashboard_avoids_n_plus_1_and_non_sargable_date_functions(): void
    {
        $gudang = User::factory()->create(['role' => UserRole::Gudang, 'status' => 'aktif']);
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $supplier = Supplier::factory()->create(['is_active' => true]);
        Ingredient::factory()->create(['current_stock' => 1, 'minimum_stock' => 5, 'is_active' => true]);

        foreach (range(1, 5) as $i) {
            MaterialRequest::create([
                'requested_by' => $admin->id,
                'request_date' => now()->toDateString(),
                'status' => MaterialRequestStatus::Pending->value,
            ]);
            PurchaseOrder::create([
                'vendor_id' => $supplier->id,
                'created_by' => $gudang->id,
                'order_number' => sprintf('PO-GPERF-%04d', $i),
                'order_date' => now()->toDateString(),
                'expected_date' => now()->addDay()->toDateString(),
                'status' => PurchaseOrderStatus::Ordered,
            ]);
            MaterialReceipt::create([
                'receipt_number' => sprintf('RC-GPERF-%04d', $i),
                'supplier_id' => $supplier->id,
                'supplier_name_snapshot' => $supplier->name,
                'received_by' => $admin->id,
                'receipt_date' => now()->toDateString(),
                'status' => MaterialReceiptStatus::PendingConfirmation->value,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($gudang)->get(route('gudang.dashboard'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(15, count($queries), 'Dashboard Gudang tidak boleh memicu N+1 query (ditemukan '.count($queries).' query).');

        foreach ($queries as $entry) {
            $sql = strtolower((string) ($entry['query'] ?? ''));
            $this->assertStringNotContainsString('date(receipt_date)', $sql);
        }
    }
}
