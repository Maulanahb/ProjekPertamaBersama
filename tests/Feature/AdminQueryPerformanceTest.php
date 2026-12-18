<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_receipts_index_uses_single_group_by_query_for_status_counts(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $supplier = Supplier::factory()->create(['is_active' => true]);
        $ingredient = Ingredient::factory()->create(['is_active' => true]);

        foreach (range(1, 12) as $i) {
            $status = match ($i % 3) {
                0 => MaterialReceiptStatus::Confirmed->value,
                1 => MaterialReceiptStatus::PendingConfirmation->value,
                default => MaterialReceiptStatus::Rejected->value,
            };

            $receipt = MaterialReceipt::create([
                'receipt_number' => sprintf('RC-PERF-%04d', $i),
                'supplier_id' => $supplier->id,
                'supplier_name_snapshot' => $supplier->name,
                'received_by' => $admin->id,
                'receipt_date' => now()->toDateString(),
                'status' => $status,
            ]);

            $receipt->details()->create([
                'ingredient_id' => $ingredient->id,
                'ingredient_name_snapshot' => $ingredient->name,
                'quantity' => 5,
                'unit' => $ingredient->unit,
                'unit_price' => 10000,
                'condition' => 'baik',
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($admin)->get(route('material-receipts.index'));
        $response->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $hasGroupBy = collect($queries)->contains(
            fn (array $q): bool => str_contains(strtolower((string) ($q['query'] ?? '')), 'group by')
        );
        $this->assertTrue($hasGroupBy, 'MaterialReceiptController::index harus menggabungkan hitungan status dalam 1 query GROUP BY.');
        $this->assertLessThanOrEqual(12, count($queries), 'Jumlah query daftar penerimaan bahan harus tetap rendah (tidak N+1).');
    }

    public function test_admin_dashboard_executes_minimal_sargable_queries(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(15, count($queries), 'Dashboard Admin PT MAS harus berjalan dalam <= 15 query tanpa N+1.');

        foreach ($queries as $entry) {
            $sql = strtolower((string) ($entry['query'] ?? ''));
            $this->assertStringNotContainsString('date(delivery_date)', $sql);
            $this->assertStringNotContainsString('date(receipt_date)', $sql);
        }
    }
}
