<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MonthlyInvoice;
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
}
