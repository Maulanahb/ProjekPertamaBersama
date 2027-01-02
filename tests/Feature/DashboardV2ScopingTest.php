<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardV2ScopingTest extends TestCase
{
    use RefreshDatabase;

    public function test_hero_metrics_scope_receivables_and_cash_in_by_selected_hospital_for_super_admin_and_admin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alpha', 'nota_code' => 'ALPH', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Beta', 'nota_code' => 'BETA', 'is_active' => true]);

        $orderA = SupplyOrder::create([
            'order_number' => 'SO-ALPH-1',
            'nota_number' => 'NT-ALPH-1',
            'customer_id' => $rsA->id,
            'order_date' => '2026-12-05',
            'delivery_date' => '2026-12-06',
            'realized_date' => '2026-12-06',
            'delivered_at' => '2026-12-06 08:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 500000,
            'created_by' => $superAdmin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderA->id,
            'raw_item_name' => 'Beras',
            'quantity' => 50,
            'delivered_quantity' => 50,
            'unit' => 'kg',
            'unit_sell_price' => 10000,
            'subtotal_sell' => 500000,
        ]);

        $orderB = SupplyOrder::create([
            'order_number' => 'SO-BETA-1',
            'nota_number' => 'NT-BETA-1',
            'customer_id' => $rsB->id,
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'realized_date' => '2026-12-11',
            'delivered_at' => '2026-12-11 08:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 300000,
            'created_by' => $superAdmin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderB->id,
            'raw_item_name' => 'Minyak',
            'quantity' => 15,
            'delivered_quantity' => 15,
            'unit' => 'liter',
            'unit_sell_price' => 20000,
            'subtotal_sell' => 300000,
        ]);

        // RS Alpha: 1 sent receivable (500k) + 1 paid in period (200k)
        MonthlyInvoice::create([
            'invoice_number' => 'INV-ALPH-OPEN',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-15',
            'due_date' => '2027-01-14',
            'status' => MonthlyInvoice::STATUS_SENT,
            'nota_count' => 1,
            'adjustment_amount' => 0,
            'total_amount' => 500000,
            'created_by' => $superAdmin->id,
        ]);
        MonthlyInvoice::create([
            'invoice_number' => 'INV-ALPH-PAID',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-28',
            'due_date' => '2026-12-28',
            'status' => MonthlyInvoice::STATUS_PAID,
            'paid_date' => '2026-12-12',
            'paid_amount' => 200000,
            'nota_count' => 1,
            'adjustment_amount' => 0,
            'total_amount' => 200000,
            'created_by' => $superAdmin->id,
        ]);

        // RS Beta: 1 paid AFTER period end (still receivable at 2026-12-31 = 300k) + 1 paid IN period (120k)
        MonthlyInvoice::create([
            'invoice_number' => 'INV-BETA-LATEPAID',
            'customer_id' => $rsB->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-20',
            'due_date' => '2027-01-19',
            'status' => MonthlyInvoice::STATUS_PAID,
            'paid_date' => '2027-01-05',
            'paid_amount' => 300000,
            'nota_count' => 1,
            'adjustment_amount' => 0,
            'total_amount' => 300000,
            'created_by' => $superAdmin->id,
        ]);
        MonthlyInvoice::create([
            'invoice_number' => 'INV-BETA-PAID',
            'customer_id' => $rsB->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-25',
            'due_date' => '2026-12-25',
            'status' => MonthlyInvoice::STATUS_PAID,
            'paid_date' => '2026-12-18',
            'paid_amount' => 120000,
            'nota_count' => 1,
            'adjustment_amount' => 0,
            'total_amount' => 120000,
            'created_by' => $superAdmin->id,
        ]);

        // Super Admin scoped to RS Beta
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsB->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedCustomerId', $rsB->id)
                ->where('heroMetrics.revenue', 300000)
                ->where('heroMetrics.receivables_total', 300000)
                ->where('heroMetrics.receivables_count', 1)
                ->where('heroMetrics.cash_in_total', 120000)
                ->where('heroMetrics.cash_in_count', 1)
                // Business-wide timeReconciliation stays untouched
                ->where('timeReconciliation.period_end_receivables_total', 800000)
                ->where('timeReconciliation.period_end_receivables_count', 2)
                ->where('timeReconciliation.cash_in_total', 320000)
                ->where('timeReconciliation.cash_in_count', 2)
            );

        // Admin Operasional scoped to RS Beta — zero profit/COGS leakage
        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsB->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewProfit', false)
                ->where('selectedCustomerId', $rsB->id)
                ->where('heroMetrics.revenue', 300000)
                ->where('heroMetrics.profit', null)
                ->where('heroMetrics.receivables_total', 300000)
                ->where('heroMetrics.receivables_count', 1)
                ->where('heroMetrics.cash_in_total', 120000)
                ->where('heroMetrics.cash_in_count', 1)
                ->where('ownerReport', null)
                ->missing('summary.total_cogs')
                ->missing('summary.net_profit')
                ->where('revenueByHospital.0.customer_id', $rsA->id)
                ->where('revenueByHospital.0.total_revenue', 500000)
                ->where('revenueByHospital.1.customer_id', $rsB->id)
                ->where('revenueByHospital.1.total_revenue', 300000)
            );
    }

    public function test_gudang_dashboard_orders_low_stock_items_by_most_critical_ratio_and_hides_prices(): void
    {
        $gudang = User::factory()->gudang()->create();

        $critical = Ingredient::factory()->create([
            'name' => 'Minyak Goreng',
            'unit' => 'liter',
            'current_stock' => 2,
            'minimum_stock' => 10,
            'standard_price' => 12000,
            'selling_price' => 15000,
            'is_active' => true,
        ]);
        $warning = Ingredient::factory()->create([
            'name' => 'Beras',
            'unit' => 'kg',
            'current_stock' => 8,
            'minimum_stock' => 10,
            'standard_price' => 13000,
            'selling_price' => 16000,
            'is_active' => true,
        ]);

        $this->actingAs($gudang)
            ->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasGudang')
                ->where('lowStockItems.0.id', $critical->id)
                ->where('lowStockItems.1.id', $warning->id)
                ->missing('lowStockItems.0.standard_price')
                ->missing('lowStockItems.0.selling_price')
            );
    }

    public function test_admin_margin_page_returns_unified_hero_daily_trend_and_enforces_super_admin_only(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rs = Customer::factory()->create(['name' => 'RS Gamma', 'nota_code' => 'GMMA', 'is_active' => true]);
        $customer = User::factory()->customer($rs->id)->create();

        $this->actingAs($admin)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.margin.index'))->assertForbidden();

        $this->actingAs($superAdmin)
            ->get(route('admin.margin.index', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasAdmin')
                ->where('canViewProfit', true)
                ->has('heroMetrics.revenue')
                ->has('heroMetrics.receivables_total')
                ->has('heroMetrics.receivables_count')
                ->has('heroMetrics.cash_in_total')
                ->has('heroMetrics.cash_in_count')
                ->has('dailyTrend.points')
                ->has('activeOrders')
                ->has('ownerReport')
            );
    }

    public function test_rs_filtered_hero_metrics_use_owner_report_cost_completeness_adjustments_and_issued_at(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $rsComplete = Customer::factory()->create(['name' => 'RS Lengkap', 'nota_code' => 'LNGK', 'is_active' => true]);
        $rsIncomplete = Customer::factory()->create(['name' => 'RS Kurang', 'nota_code' => 'KRNG', 'is_active' => true]);
        $vendor = Supplier::create(['name' => 'Vendor Test', 'is_active' => true]);
        $ingredient = Ingredient::factory()->create(['name' => 'Ayam Kampung', 'unit' => 'kg']);

        // Verified purchase receipt @ 6.000/kg for RS Lengkap
        $receipt = MaterialReceipt::create([
            'receipt_number' => 'RCV-LNGK-1',
            'supplier_id' => $vendor->id,
            'receipt_date' => '2026-12-05',
            'purchase_date' => '2026-12-05',
            'status' => 'confirmed',
            'confirmed_at' => '2026-12-05 07:00:00',
            'received_by' => $superAdmin->id,
            'confirmed_by' => $superAdmin->id,
        ]);
        MaterialReceiptDetail::create([
            'material_receipt_id' => $receipt->id,
            'ingredient_id' => $ingredient->id,
            'ingredient_name_snapshot' => 'Ayam Kampung',
            'quantity' => 10,
            'unit' => 'kg',
            'unit_price' => 6000,
            'condition' => 'baik',
        ]);

        // Invoice with -10.000 adjustment for RS Lengkap AND issued_at fallback guard
        $invComplete = MonthlyInvoice::create([
            'invoice_number' => 'INV-LNGK-1',
            'customer_id' => $rsComplete->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-20',
            'due_date' => '2027-01-19',
            'issued_at' => '2027-01-03 10:00:00',
            'status' => MonthlyInvoice::STATUS_SENT,
            'nota_count' => 1,
            'adjustment_amount' => -10000,
            'total_amount' => 90000,
            'audit_trail' => [
                ['type' => 'correction', 'delta_amount' => -10000, 'at' => '2027-01-02 10:00:00', 'reason' => 'Pre-issue koreksi'],
            ],
            'created_by' => $superAdmin->id,
        ]);

        // RS Lengkap: 10kg * 10.000 = 100.000 bruto - 10.000 adj = 90.000 net, COGS 60.000, gross profit 30.000 (33.33%)
        $orderComplete = SupplyOrder::create([
            'order_number' => 'SO-LNGK-1',
            'nota_number' => 'NT-LNGK-1',
            'customer_id' => $rsComplete->id,
            'monthly_invoice_id' => $invComplete->id,
            'order_date' => '2026-12-06',
            'delivery_date' => '2026-12-06',
            'realized_date' => '2026-12-06',
            'delivered_at' => '2026-12-06 08:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 100000,
            'created_by' => $superAdmin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderComplete->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => 'Ayam Kampung',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit' => 'kg',
            'unit_sell_price' => 10000,
            'subtotal_sell' => 100000,
            'unit_cost_price' => 6000,
            'subtotal_cost' => 60000,
            'is_cost_complete' => true,
        ]);

        // RS Kurang: unlinked ingredient without purchase cost -> incomplete cost line
        $orderIncomplete = SupplyOrder::create([
            'order_number' => 'SO-KRNG-1',
            'nota_number' => 'NT-KRNG-1',
            'customer_id' => $rsIncomplete->id,
            'order_date' => '2026-12-07',
            'delivery_date' => '2026-12-07',
            'realized_date' => '2026-12-07',
            'delivered_at' => '2026-12-07 08:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 300000,
            'created_by' => $superAdmin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $orderIncomplete->id,
            'raw_item_name' => 'Ikan Langka',
            'quantity' => 3,
            'delivered_quantity' => 3,
            'unit' => 'kg',
            'unit_sell_price' => 100000,
            'subtotal_sell' => 300000,
            'is_cost_complete' => false,
        ]);

        // Unbilled delivered nota + pending intake for RS Lengkap only
        OrderIntake::create([
            'customer_id' => $rsComplete->id,
            'external_po_number' => 'PO-LNGK-PENDING',
            'source_type' => 'manual',
            'status' => 'needs_review',
            'raw_text' => 'Beras 1 kg',
            'uploaded_by' => $superAdmin->id,
        ]);
        OrderIntake::create([
            'customer_id' => $rsIncomplete->id,
            'external_po_number' => 'PO-KRNG-PENDING',
            'source_type' => 'manual',
            'status' => 'needs_review',
            'raw_text' => 'Gula 1 kg',
            'uploaded_by' => $superAdmin->id,
        ]);

        // Super Admin scoped to RS Lengkap: complete cost, adjusted revenue, exact RS COGS & issued_at receivable
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsComplete->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 90000)
                ->where('heroMetrics.cogs', 60000)
                ->where('heroMetrics.profit', 30000)
                ->where('heroMetrics.margin_pct', 33.33)
                ->where('heroMetrics.is_cost_complete', true)
                ->where('heroMetrics.orders_count', 1)
                ->where('heroMetrics.receivables_total', 90000)
                ->where('heroMetrics.pending_intakes_count', 1)
                ->where('heroMetrics.unbilled_notas_count', 0)
            );

        // Super Admin scoped to RS Kurang: strictly incomplete cost, 1 unbilled nota, 1 pending intake
        $this->actingAs($superAdmin)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsIncomplete->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 300000)
                ->where('heroMetrics.cogs', null)
                ->where('heroMetrics.profit', null)
                ->where('heroMetrics.margin_pct', null)
                ->where('heroMetrics.is_cost_complete', false)
                ->where('heroMetrics.orders_count', 1)
                ->where('heroMetrics.pending_intakes_count', 1)
                ->where('heroMetrics.unbilled_notas_count', 1)
            );

        // Admin Operasional scoped to RS Lengkap: RS-scoped queue counts, zero cost/margin leakage
        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsComplete->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 90000)
                ->where('heroMetrics.profit', null)
                ->where('heroMetrics.pending_intakes_count', 1)
                ->where('heroMetrics.unbilled_notas_count', 0)
                ->missing('heroMetrics.cogs')
                ->missing('heroMetrics.margin_pct')
            );
    }
}
