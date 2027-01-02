<?php

namespace Tests\Feature;

use App\Enums\MaterialReceiptStatus;
use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\MaterialReceipt;
use App\Models\MonthlyInvoice;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Tighten\Ziggy\Ziggy;

class AdminQueryPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_material_receipts_index_uses_single_group_by_query_for_status_counts(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'status' => 'aktif']);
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
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'status' => 'aktif']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Termasuk kueri tren snapshot harian & daftar PO aktif tanpa N+1.
        $this->assertLessThanOrEqual(20, count($queries), 'Dashboard Admin PT MAS harus berjalan dalam <= 20 query tanpa N+1 (aktual: '.count($queries).').');

        foreach ($queries as $entry) {
            $sql = strtolower((string) ($entry['query'] ?? ''));
            $this->assertStringNotContainsString('date(delivery_date)', $sql);
            $this->assertStringNotContainsString('date(receipt_date)', $sql);
        }
    }

    public function test_admin_dashboard_stays_within_query_budget_with_populated_transactions(): void
    {
        $admin = User::factory()->create(['role' => UserRole::SuperAdmin, 'status' => 'aktif']);
        $supplier = Supplier::factory()->create(['is_active' => true]);
        $rs1 = Customer::factory()->create(['name' => 'RS Perf 1']);
        $rs2 = Customer::factory()->create(['name' => 'RS Perf 2']);
        $ing = Ingredient::factory()->create(['name' => 'Ayam Perf', 'unit' => 'kg', 'standard_price' => 30000, 'average_unit_cost' => 30000, 'inventory_value' => 300000, 'is_active' => true]);

        $period = now()->format('Y-m');
        $today = now()->toDateString();

        $inv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-PERF-0001', 'customer_id' => $rs1->id, 'billing_period' => $period,
            'issue_date' => $today, 'due_date' => now()->addDays(14)->toDateString(), 'payment_term_days' => 14,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'total_amount' => 380000, 'adjustment_amount' => -20000,
            'nota_count' => 2, 'issued_at' => now(), 'created_by' => $admin->id,
        ]);

        foreach ([[$rs1, $inv->id, 'SO-P1'], [$rs1, $inv->id, 'SO-P2'], [$rs2, null, 'SO-P3']] as [$rs, $invId, $num]) {
            $order = SupplyOrder::query()->create([
                'order_number' => $num, 'nota_number' => 'NT-'.$num, 'customer_id' => $rs->id,
                'monthly_invoice_id' => $invId, 'order_date' => $today, 'delivery_date' => $today,
                'delivered_at' => now(), 'status' => 'delivered', 'total_sell_amount' => 200000, 'total_cost_amount' => 150000,
                'created_by' => $admin->id,
            ]);
            SupplyOrderItem::query()->create([
                'supply_order_id' => $order->id, 'ingredient_id' => $ing->id, 'raw_item_name' => $ing->name,
                'unit' => 'kg', 'quantity' => 5, 'delivered_quantity' => 5, 'unit_sell_price' => 40000,
                'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 200000, 'subtotal_cost' => 150000,
                'is_cost_complete' => true,
            ]);
        }

        $receipt = MaterialReceipt::create([
            'receipt_number' => 'RC-PERF-POP', 'supplier_id' => $supplier->id, 'purchase_date' => $today,
            'receipt_date' => $today, 'status' => MaterialReceiptStatus::Confirmed->value,
            'created_by' => $admin->id, 'confirmed_by' => $admin->id, 'confirmed_at' => now(),
        ]);
        $receipt->details()->create([
            'ingredient_id' => $ing->id, 'ingredient_name_snapshot' => $ing->name,
            'quantity' => 10, 'unit' => 'kg', 'unit_price' => 30000, 'condition' => 'baik',
        ]);

        IngredientPriceLog::query()->create([
            'ingredient_id' => $ing->id, 'price_type' => 'buy_market', 'old_price' => 28000, 'new_price' => 30000,
            'changed_by' => $admin->id, 'reason' => 'Perf log', 'recorded_at' => now(),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($admin)->get(route('admin.dashboard', ['period' => $period]))->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Termasuk kueri tren snapshot harian & daftar PO aktif tanpa N+1.
        $this->assertLessThanOrEqual(20, count($queries), 'Dashboard Admin PT MAS dengan data transaksi harus berjalan dalam <= 20 query (aktual: '.count($queries).').');
    }

    public function test_runtime_performance_defaults_disable_inertia_devtools_and_trim_non_spa_ziggy_routes(): void
    {
        $this->assertFalse(config('inertia.devtools.enabled'));
        $this->assertSame('WAL', config('database.connections.sqlite.journal_mode'));
        $this->assertSame('NORMAL', config('database.connections.sqlite.synchronous'));
        $this->assertGreaterThanOrEqual(5000, (int) config('database.connections.sqlite.busy_timeout'));

        Ziggy::clearRoutes();
        $ziggyRoutes = array_keys((new Ziggy)->toArray()['routes']);

        $this->assertContains('login', $ziggyRoutes);
        $this->assertContains('admin.dashboard', $ziggyRoutes);
        $this->assertNotContains('up', $ziggyRoutes);

        foreach ($ziggyRoutes as $routeName) {
            $this->assertStringStartsNotWith('api.', $routeName);
            $this->assertStringStartsNotWith('boost.', $routeName);
            $this->assertStringStartsNotWith('sanctum.', $routeName);
        }
    }
}
