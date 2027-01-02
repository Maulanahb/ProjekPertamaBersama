<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Models\Customer;
use App\Models\DailyOperationalSnapshot;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\DailySnapshotService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BiFinanceDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function createDeliveredOrder(
        User $actor,
        Customer $customer,
        Ingredient $ingredient,
        string $orderNumber,
        string $deliveredDate,
        float $qty,
        float $sellPrice,
        ?float $costPrice,
        bool $isCostComplete = true,
        ?int $monthlyInvoiceId = null,
    ): SupplyOrder {
        $subtotalSell = round($qty * $sellPrice, 2);
        $subtotalCost = ($isCostComplete && $costPrice !== null) ? round($qty * $costPrice, 2) : 0.0;

        $order = SupplyOrder::query()->create([
            'order_number' => $orderNumber,
            'nota_number' => 'NT-'.$orderNumber,
            'customer_id' => $customer->id,
            'monthly_invoice_id' => $monthlyInvoiceId,
            'source_type' => 'manual',
            'order_date' => $deliveredDate,
            'delivery_date' => $deliveredDate,
            'delivered_at' => $deliveredDate.' 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => $subtotalSell,
            'total_cost_amount' => $subtotalCost,
            'created_by' => $actor->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => $ingredient->unit,
            'quantity' => $qty,
            'delivered_quantity' => $qty,
            'unit_sell_price' => $sellPrice,
            'unit_cost_price' => $isCostComplete && $costPrice !== null ? $costPrice : 0,
            'unit_cost_snapshot' => $isCostComplete ? $costPrice : null,
            'subtotal_sell' => $subtotalSell,
            'subtotal_cost' => $subtotalCost,
            'is_cost_complete' => $isCostComplete,
        ]);

        return $order;
    }

    public function test_hero_metrics_and_bi_finance_reconcile_across_all_rs_single_rs_and_owner_report_with_gross_profit(): void
    {
        $this->travelTo('2026-12-20 10:30:00');

        $owner = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alpha BI', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Beta BI', 'is_active' => true]);
        $rsIdle = Customer::factory()->create(['name' => 'RS Idle BI', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'is_active' => true]);

        // RS Alpha: bruto 500.000, HPP 350.000, koreksi invoice final -15.000 -> omzet bersih 485.000, laba kotor 135.000
        $invA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-BI-A',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-18',
            'due_date' => '2027-01-17',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'adjustment_amount' => -15000,
            'total_amount' => 485000,
            'nota_count' => 2,
            'issued_at' => '2026-12-18 08:00:00',
            'created_by' => $owner->id,
        ]);
        $this->createDeliveredOrder($owner, $rsA, $ayam, 'SO-BI-A1', '2026-12-05', 5, 50000, 35000, true, $invA->id);
        $this->createDeliveredOrder($owner, $rsA, $ayam, 'SO-BI-A2', '2026-12-12', 5, 50000, 35000, true, $invA->id);

        // RS Alpha juga punya 1 invoice bulan lalu yang lunas di 2026-12 (kas masuk 200.000)
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202611-BI-A',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-28',
            'due_date' => '2026-12-28',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_PAID,
            'total_amount' => 200000,
            'paid_amount' => 200000,
            'paid_date' => '2026-12-08',
            'paid_at' => '2026-12-08 11:00:00',
            'nota_count' => 1,
            'issued_at' => '2026-11-28 08:00:00',
            'created_by' => $owner->id,
        ]);

        // RS Beta: bruto 300.000, HPP 210.000, invoice DRAF dengan koreksi -20.000 (WAJIB diabaikan)
        $draftInvB = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-BI-BDRAFT',
            'customer_id' => $rsB->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-19',
            'due_date' => '2027-01-18',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_DRAFT,
            'adjustment_amount' => -20000,
            'total_amount' => 280000,
            'nota_count' => 1,
            'created_by' => $owner->id,
        ]);
        $this->createDeliveredOrder($owner, $rsB, $ayam, 'SO-BI-B1', '2026-12-10', 6, 50000, 35000, true, $draftInvB->id);

        // RS Beta punya piutang final bulan lalu Rp 120.000 (terbit 2026-11-10 -> umur 40 hari per 2026-12-20)
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202611-BI-B',
            'customer_id' => $rsB->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-10',
            'due_date' => '2026-12-10',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_SENT,
            'total_amount' => 120000,
            'nota_count' => 1,
            'issued_at' => '2026-11-10 08:00:00',
            'created_by' => $owner->id,
        ]);

        // RS Idle: 0 nota di 2026-12, tetapi masih punya piutang lama Rp 50.000 (terbit 2026-10-01 -> umur 80 hari)
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202609-BI-IDLE',
            'customer_id' => $rsIdle->id,
            'billing_period' => '2026-09',
            'issue_date' => '2026-10-01',
            'due_date' => '2026-10-31',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 50000,
            'nota_count' => 1,
            'issued_at' => '2026-10-01 08:00:00',
            'created_by' => $owner->id,
        ]);

        // Beban operasional Rp 40.000 -> hanya mengurangi laba operasional di laporan usaha, BUKAN heroMetrics.profit (laba kotor)
        OperationalExpense::query()->create([
            'expense_date' => '2026-12-14',
            'category' => 'shipping',
            'description' => 'BBM pengiriman Desember',
            'amount' => 40000,
            'created_by' => $owner->id,
        ]);

        // 1. Semua RS (dashboard & analytics harus identik)
        // Omzet bersih = 485.000 + 300.000 = 785.000; HPP = 350.000 + 210.000 = 560.000; Laba kotor = 225.000; Laba operasional = 185.000
        // Margin kotor = round(225000 / 785000 * 100, 2) = 28.66%
        // Piutang akhir per 2026-12-20 = 485.000 (0-30h) + 120.000 (31-60h) + 50.000 (>60h) = 655.000 (3 invoice)
        // DSO = round((655000 / 785000) * 20, 1) = 16.7 hari
        foreach ([route('admin.dashboard', ['period' => '2026-12']), route('admin.analytics', ['period' => '2026-12'])] as $url) {
            $this->actingAs($owner)
                ->get($url)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('heroMetrics.revenue', 785000)
                    ->where('heroMetrics.profit', 225000)
                    ->where('heroMetrics.receivables_total', 655000)
                    ->where('heroMetrics.receivables_count', 3)
                    ->where('heroMetrics.cash_in_total', 200000)
                    ->where('heroMetrics.orders_count', 3)
                    ->where('summary.total_revenue', 785000)
                    ->where('summary.gross_profit', 225000)
                    ->where('summary.operating_profit', 185000)
                    ->where('ownerReport.business.total_revenue', 785000)
                    ->where('ownerReport.business.estimated_gross_profit', 225000)
                    ->where('ownerReport.business.estimated_operating_profit', 185000)
                    ->where('biFinance.previous_period', '2026-11')
                    ->where('biFinance.aging.days_0_30', 485000)
                    ->where('biFinance.aging.days_31_60', 120000)
                    ->where('biFinance.aging.days_over_60', 50000)
                    ->where('biFinance.dso_days', 16.7)
                    ->where('biFinance.as_of', '2026-12-20T10:30:00+07:00')
                    ->where('biFinance.incomplete_lines_count', 0)
                    ->where('biFinance.margin_percent', 28.66)
                );
        }

        // 2. Filter RS Alpha -> omzet bersih 485.000 (termasuk koreksi -15.000), laba kotor 135.000, piutang 485.000, kas masuk 200.000
        // Margin kotor = round(135000 / 485000 * 100, 2) = 27.84%; DSO = round((485000 / 485000) * 20, 1) = 20.0
        $resA = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 485000)
                ->where('heroMetrics.profit', 135000)
                ->where('heroMetrics.receivables_total', 485000)
                ->where('heroMetrics.receivables_count', 1)
                ->where('heroMetrics.cash_in_total', 200000)
                ->where('heroMetrics.orders_count', 2)
                ->where('biFinance.aging.days_0_30', 485000)
                ->where('biFinance.aging.days_31_60', 0)
                ->where('biFinance.aging.days_over_60', 0)
                ->where('biFinance.dso_days', 20)
                ->where('biFinance.incomplete_lines_count', 0)
                ->where('biFinance.margin_percent', 27.84)
            );

        // 3. Filter RS Beta -> omzet 300.000 (draf diabaikan), laba kotor 90.000, piutang 120.000, kas masuk 0
        // Margin kotor = 30.0%; DSO = round((120000 / 300000) * 20, 1) = 8.0
        $resB = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsB->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 300000)
                ->where('heroMetrics.profit', 90000)
                ->where('heroMetrics.receivables_total', 120000)
                ->where('heroMetrics.receivables_count', 1)
                ->where('heroMetrics.cash_in_total', 0)
                ->where('heroMetrics.orders_count', 1)
                ->where('biFinance.aging.days_0_30', 0)
                ->where('biFinance.aging.days_31_60', 120000)
                ->where('biFinance.aging.days_over_60', 0)
                ->where('biFinance.dso_days', 8)
                ->where('biFinance.incomplete_lines_count', 0)
                ->where('biFinance.margin_percent', 30)
            );

        // 4. Filter RS Idle (tanpa nota di 2026-12, namun masih punya piutang lama Rp 50.000)
        $resIdle = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsIdle->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 0)
                ->where('heroMetrics.profit', 0)
                ->where('heroMetrics.receivables_total', 50000)
                ->where('heroMetrics.receivables_count', 1)
                ->where('heroMetrics.cash_in_total', 0)
                ->where('heroMetrics.orders_count', 0)
                ->where('biFinance.aging.days_0_30', 0)
                ->where('biFinance.aging.days_31_60', 0)
                ->where('biFinance.aging.days_over_60', 50000)
                ->where('biFinance.dso_days', null)
                ->where('biFinance.margin_percent', null)
            );

        // 5. Rekonsiliasi aditif: jumlah semua RS == total global
        $propsA = $resA->viewData('page')['props'];
        $propsB = $resB->viewData('page')['props'];
        $propsIdle = $resIdle->viewData('page')['props'];
        $this->assertSame(785000.0, (float) $propsA['heroMetrics']['revenue'] + (float) $propsB['heroMetrics']['revenue'] + (float) $propsIdle['heroMetrics']['revenue']);
        $this->assertSame(225000.0, (float) $propsA['heroMetrics']['profit'] + (float) $propsB['heroMetrics']['profit'] + (float) $propsIdle['heroMetrics']['profit']);
        $this->assertSame(655000.0, (float) $propsA['heroMetrics']['receivables_total'] + (float) $propsB['heroMetrics']['receivables_total'] + (float) $propsIdle['heroMetrics']['receivables_total']);
    }

    public function test_incomplete_hpp_returns_null_profit_and_margin_consistently_per_scope(): void
    {
        $this->travelTo('2026-12-15 09:00:00');

        $owner = User::factory()->superAdmin()->create();
        $rsIncomplete = Customer::factory()->create(['name' => 'RS Belum Lengkap', 'is_active' => true]);
        $rsComplete = Customer::factory()->create(['name' => 'RS Lengkap', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Potong', 'unit' => 'kg', 'is_active' => true]);

        $orderInc = $this->createDeliveredOrder($owner, $rsIncomplete, $ayam, 'SO-INC-1', '2026-12-10', 2, 40000, 30000, true);
        SupplyOrderItem::query()->create([
            'supply_order_id' => $orderInc->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Potong',
            'unit' => 'kg',
            'quantity' => 1,
            'delivered_quantity' => 1,
            'unit_sell_price' => 40000,
            'unit_cost_price' => 0,
            'unit_cost_snapshot' => null,
            'subtotal_sell' => 40000,
            'subtotal_cost' => 0,
            'is_cost_complete' => false,
        ]);
        $orderInc->recalculateTotals();

        $this->createDeliveredOrder($owner, $rsComplete, $ayam, 'SO-COMP-1', '2026-12-11', 1, 45000, 30000, true);

        // Semua RS -> profit & margin null, incomplete_lines_count = 1
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 165000)
                ->where('heroMetrics.profit', null)
                ->where('biFinance.incomplete_lines_count', 1)
                ->where('biFinance.margin_percent', null)
            );

        // Filter RS Belum Lengkap -> profit & margin null, incomplete_lines_count = 1
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsIncomplete->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 120000)
                ->where('heroMetrics.profit', null)
                ->where('biFinance.incomplete_lines_count', 1)
                ->where('biFinance.margin_percent', null)
            );

        // Filter RS Lengkap -> profit & margin tetap tampil akurat
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsComplete->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 45000)
                ->where('heroMetrics.profit', 15000)
                ->where('biFinance.incomplete_lines_count', 0)
                ->where('biFinance.margin_percent', 33.33)
            );
    }

    public function test_previous_period_delta_matches_opening_previous_month_directly_including_year_rollover(): void
    {
        $this->travelTo('2026-01-15 11:00:00');

        $owner = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Rollover A', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Rollover B', 'is_active' => true]);
        $beras = Ingredient::factory()->create(['name' => 'Beras', 'unit' => 'kg', 'is_active' => true]);

        // Desember 2025 (tahun sebelumnya): RS A jual 200k - adj 10k = 190k, HPP 140k -> laba kotor 50k; invoice lunas di Jan 2026
        $invDecA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202512-A',
            'customer_id' => $rsA->id,
            'billing_period' => '2025-12',
            'issue_date' => '2025-12-28',
            'due_date' => '2026-01-27',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_PAID,
            'adjustment_amount' => -10000,
            'total_amount' => 190000,
            'paid_amount' => 190000,
            'paid_date' => '2026-01-10',
            'paid_at' => '2026-01-10 09:00:00',
            'nota_count' => 1,
            'issued_at' => '2025-12-28 08:00:00',
            'created_by' => $owner->id,
        ]);
        $this->createDeliveredOrder($owner, $rsA, $beras, 'SO-DEC25-A', '2025-12-20', 10, 20000, 14000, true, $invDecA->id);

        // Desember 2025: RS B jual 100k dengan HPP belum lengkap + 1 invoice Nov lunas di Des 2025 (kas masuk Des = 80k)
        $this->createDeliveredOrder($owner, $rsB, $beras, 'SO-DEC25-B', '2025-12-22', 5, 20000, null, false);
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202511-B',
            'customer_id' => $rsB->id,
            'billing_period' => '2025-11',
            'issue_date' => '2025-11-28',
            'due_date' => '2025-12-28',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_PAID,
            'total_amount' => 80000,
            'paid_amount' => 80000,
            'paid_date' => '2025-12-12',
            'paid_at' => '2025-12-12 09:00:00',
            'nota_count' => 1,
            'issued_at' => '2025-11-28 08:00:00',
            'created_by' => $owner->id,
        ]);

        // Januari 2026: RS A jual 300k, HPP 210k -> laba kotor 90k
        $this->createDeliveredOrder($owner, $rsA, $beras, 'SO-JAN26-A', '2026-01-08', 15, 20000, 14000, true);

        // 1. Semua RS di 2026-01: previous_period = 2025-12, previous.profit = null (karena RS B tidak lengkap di Des 2025)
        $janAll = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('biFinance.previous_period', '2025-12')
                ->where('biFinance.previous.revenue', 290000)
                ->where('biFinance.previous.profit', null)
                ->where('biFinance.previous.cash_in_total', 80000)
                ->where('biFinance.previous.receivables_total', 190000)
                ->where('heroMetrics.revenue', 300000)
                ->where('heroMetrics.profit', 90000)
                ->where('heroMetrics.cash_in_total', 190000)
                ->where('heroMetrics.receivables_total', 0)
            )
            ->viewData('page')['props'];

        $decAll = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2025-12']))
            ->assertOk()
            ->viewData('page')['props'];

        // biFinance.previous pada 2026-01 WAJIB sama persis dengan heroMetrics ketika membuka 2025-12 langsung
        $this->assertSame($decAll['heroMetrics']['revenue'], $janAll['biFinance']['previous']['revenue']);
        $this->assertSame($decAll['heroMetrics']['profit'], $janAll['biFinance']['previous']['profit']);
        $this->assertSame($decAll['heroMetrics']['cash_in_total'], $janAll['biFinance']['previous']['cash_in_total']);
        $this->assertSame($decAll['heroMetrics']['receivables_total'], $janAll['biFinance']['previous']['receivables_total']);

        // 2. Filter RS A di 2026-01: previous.profit = 50.000 (lengkap untuk RS A) dan sama persis dengan heroMetrics RS A di 2025-12
        $janA = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-01', 'customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('biFinance.previous_period', '2025-12')
                ->where('biFinance.previous.revenue', 190000)
                ->where('biFinance.previous.profit', 50000)
                ->where('biFinance.previous.cash_in_total', 0)
                ->where('biFinance.previous.receivables_total', 190000)
            )
            ->viewData('page')['props'];

        $decA = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2025-12', 'customer_id' => $rsA->id]))
            ->assertOk()
            ->viewData('page')['props'];

        $this->assertSame($decA['heroMetrics']['revenue'], $janA['biFinance']['previous']['revenue']);
        $this->assertSame($decA['heroMetrics']['profit'], $janA['biFinance']['previous']['profit']);
        $this->assertSame($decA['heroMetrics']['cash_in_total'], $janA['biFinance']['previous']['cash_in_total']);
        $this->assertSame($decA['heroMetrics']['receivables_total'], $janA['biFinance']['previous']['receivables_total']);
    }

    public function test_aging_boundaries_historical_cutoff_and_dso_for_current_past_and_future_periods(): void
    {
        $this->travelTo('2026-12-15 10:00:00');

        $owner = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Aging', 'is_active' => true]);
        $item = Ingredient::factory()->create(['name' => 'Telur', 'unit' => 'kg', 'is_active' => true]);

        // Penjualan bersih: Des 2026 = 1.500.000 (15 hari berjalan), Nov 2026 = 2.000.000 (30 hari penuh)
        $this->createDeliveredOrder($owner, $rs, $item, 'SO-AGE-DEC', '2026-12-10', 50, 30000, 20000, true);
        $this->createDeliveredOrder($owner, $rs, $item, 'SO-AGE-NOV', '2026-11-15', 100, 20000, 15000, true);

        // Batas aging tepat relatif ke cutoff 2026-12-15:
        // 0 hari (15 Des): 100k -> days_0_30
        // 30 hari (15 Nov): 200k -> days_0_30
        // 31 hari (14 Nov): 300k -> days_31_60
        // 60 hari (16 Okt): 400k -> days_31_60
        // 61 hari (15 Okt): 500k -> days_over_60
        foreach ([
            ['INV-AGE-00', '2026-12-15', '2026-12', 100000],
            ['INV-AGE-30', '2026-11-15', '2026-11', 200000],
            ['INV-AGE-31', '2026-11-14', '2026-11', 300000],
            ['INV-AGE-60', '2026-10-16', '2026-10', 400000],
            ['INV-AGE-61', '2026-10-15', '2026-10', 500000],
        ] as [$num, $issueDate, $period, $amount]) {
            MonthlyInvoice::query()->create([
                'invoice_number' => $num,
                'customer_id' => $rs->id,
                'billing_period' => $period,
                'issue_date' => $issueDate,
                'due_date' => $issueDate,
                'payment_term_days' => 30,
                'status' => MonthlyInvoice::STATUS_ISSUED,
                'total_amount' => $amount,
                'nota_count' => 1,
                'issued_at' => $issueDate.' 08:00:00',
                'created_by' => $owner->id,
            ]);
        }

        // Invoice DRAF (WAJIB diabaikan) & invoice pasca-cutoff 2026-12-20 (WAJIB diabaikan per 15 Des)
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-AGE-DRAFT',
            'customer_id' => $rs->id,
            'billing_period' => '2026-09',
            'issue_date' => '2026-09-01',
            'due_date' => '2026-10-01',
            'status' => MonthlyInvoice::STATUS_DRAFT,
            'total_amount' => 999000,
            'nota_count' => 1,
            'created_by' => $owner->id,
        ]);
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-AGE-FUTURE',
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-20',
            'due_date' => '2027-01-19',
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 777000,
            'nota_count' => 1,
            'issued_at' => '2026-12-20 08:00:00',
            'created_by' => $owner->id,
        ]);

        // Invoice terbit 2026-11-20 senilai awal 300k, dikoreksi -50k pada 2026-12-03 (total kini 250k), lunas 2026-12-05
        // -> Pada cutoff 2026-11-30: masih piutang historis Rp 300k (umur 10 hari -> days_0_30)
        // -> Pada cutoff 2026-12-15: sudah lunas -> kas masuk Des 250k, bukan piutang
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-AGE-HIST',
            'customer_id' => $rs->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-20',
            'due_date' => '2026-12-20',
            'status' => MonthlyInvoice::STATUS_PAID,
            'adjustment_amount' => -50000,
            'total_amount' => 250000,
            'paid_amount' => 250000,
            'paid_date' => '2026-12-05',
            'paid_at' => '2026-12-05 10:00:00',
            'nota_count' => 1,
            'issued_at' => '2026-11-20 08:00:00',
            'audit_trail' => [
                ['type' => 'issued', 'at' => '2026-11-20T08:00:00+07:00'],
                ['type' => 'correction', 'at' => '2026-12-03T09:00:00+07:00', 'delta_amount' => -50000],
            ],
            'created_by' => $owner->id,
        ]);

        // 1. Bulan berjalan 2026-12 (cutoff 2026-12-15, hari berjalan = 15)
        // aging: 0-30 = 100k+200k = 300k; 31-60 = 300k+400k = 700k; >60 = 500k; total = 1.500k
        // DSO = (1.500k / 1.500k) * 15 = 15.0
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.receivables_total', 1500000)
                ->where('heroMetrics.receivables_count', 5)
                ->where('heroMetrics.cash_in_total', 250000)
                ->where('biFinance.aging.days_0_30', 300000)
                ->where('biFinance.aging.days_31_60', 700000)
                ->where('biFinance.aging.days_over_60', 500000)
                ->where('biFinance.dso_days', 15)
                ->where('biFinance.as_of', '2026-12-15T10:00:00+07:00')
            );

        // 2. Bulan lampau 2026-11 (cutoff 2026-11-30, hari penuh = 30)
        // Umur per 2026-11-30: 20 Nov (10h, 300k hist), 15 Nov (15h, 200k), 14 Nov (16h, 300k) => 0-30 = 800k
        // 16 Okt (45h, 400k), 15 Okt (46h, 500k) => 31-60 = 900k; >60 = 0; total = 1.700k
        // DSO = round((1.700k / 2.000k) * 30, 1) = 25.5
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-11']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.receivables_total', 1700000)
                ->where('heroMetrics.receivables_count', 5)
                ->where('heroMetrics.cash_in_total', 0)
                ->where('biFinance.aging.days_0_30', 800000)
                ->where('biFinance.aging.days_31_60', 900000)
                ->where('biFinance.aging.days_over_60', 0)
                ->where('biFinance.dso_days', 25.5)
                ->where('biFinance.as_of', '2026-11-30T23:59:59+07:00')
            );

        // 3. Bulan masa depan 2027-01 -> DSO null, kas masuk 0, dailyTrend kosong (tanpa nol masa depan)
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2027-01']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.cash_in_total', 0)
                ->where('biFinance.dso_days', null)
                ->where('biFinance.as_of', '2026-12-15T10:00:00+07:00')
                ->where('dailyTrend.points', [])
            );

        // 4. Bulan tanpa penjualan (2026-10) -> DSO null, margin_percent null
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-10']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 0)
                ->where('biFinance.dso_days', null)
                ->where('biFinance.margin_percent', null)
            );
    }

    public function test_daily_trend_rejects_stale_snapshots_future_zeros_and_handles_month_end_rollover(): void
    {
        $this->travelTo('2026-12-15 18:00:00');

        $owner = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Trend', 'is_active' => true]);
        $item = Ingredient::factory()->create(['name' => 'Daging', 'unit' => 'kg', 'is_active' => true]);

        // Hari 10: order 500k (HPP 350k), snapshot direkam & tetap segar
        $this->createDeliveredOrder($owner, $rs, $item, 'SO-TR-10', '2026-12-10', 10, 50000, 35000, true);
        // Hari 12: order 300k (HPP 200k), snapshot direkam LALU ditambah order kedua 200k (snapshot jadi BASI)
        $this->createDeliveredOrder($owner, $rs, $item, 'SO-TR-12A', '2026-12-12', 6, 50000, 33333.33, true);

        $snapshotService = app(DailySnapshotService::class);
        $snapshotService->captureForDate('2026-12-10');
        $snapshotService->captureForDate('2026-12-12');

        // Mutasi setelah snapshot hari 12 -> snapshot hari 12 basi
        $this->createDeliveredOrder($owner, $rs, $item, 'SO-TR-12B', '2026-12-12', 4, 50000, 35000, true);

        // Hari 14: HPP belum lengkap -> cogs/gross_profit/net_profit wajib null (tidak fabrikasi laba 100%)
        $this->createDeliveredOrder($owner, $rs, $item, 'SO-TR-14', '2026-12-14', 2, 50000, null, false);

        // Snapshot nyasar di tanggal masa depan (2026-12-20) -> WAJIB tidak muncul
        DailyOperationalSnapshot::query()->create([
            'snapshot_date' => '2026-12-20',
            'scope_key' => 'global',
            'customer_id' => null,
            'po_incoming_count' => 3,
            'nota_final_count' => 2,
            'revenue_amount' => 999000,
            'cogs_amount' => 500000,
            'gross_profit_amount' => 499000,
            'other_expense_amount' => 0,
            'estimated_net_profit' => 499000,
            'inventory_value' => 0,
            'low_stock_sku_count' => 0,
            'is_cost_complete' => true,
            'captured_at' => now(),
        ]);

        $res = $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12']))
            ->assertOk();

        $trend = $res->viewData('page')['props']['dailyTrend'];
        $pointsByDate = collect($trend['points'])->keyBy('date');

        // Hanya 1..15 Des (tanpa titik nol masa depan 16..31 Des dan tanpa snapshot nyasar 20 Des)
        $this->assertCount(15, $trend['points']);
        $this->assertSame('2026-12-01', $trend['points'][0]['date']);
        $this->assertSame('2026-12-15', $trend['points'][14]['date']);
        $this->assertFalse($pointsByDate->has('2026-12-16'));
        $this->assertFalse($pointsByDate->has('2026-12-20'));

        // Hanya hari 10 yang valid sebagai snapshot; hari 12 basi otomatis jatuh ke live
        $this->assertSame(1, $trend['snapshot_days_count']);
        $this->assertSame(14, $trend['live_days_count']);

        $this->assertSame('snapshot', $pointsByDate['2026-12-10']['source']);
        $this->assertSame(500000.0, (float) $pointsByDate['2026-12-10']['revenue']);
        $this->assertSame(150000.0, (float) $pointsByDate['2026-12-10']['gross_profit']);

        $this->assertSame('live', $pointsByDate['2026-12-12']['source']);
        $this->assertSame(500000.0, (float) $pointsByDate['2026-12-12']['revenue']);
        $this->assertSame(2, $pointsByDate['2026-12-12']['nota_final_count']);

        $this->assertSame('live', $pointsByDate['2026-12-14']['source']);
        $this->assertSame(100000.0, (float) $pointsByDate['2026-12-14']['revenue']);
        $this->assertNull($pointsByDate['2026-12-14']['cogs']);
        $this->assertNull($pointsByDate['2026-12-14']['gross_profit']);
        $this->assertNull($pointsByDate['2026-12-14']['net_profit']);
        $this->assertFalse($pointsByDate['2026-12-14']['is_cost_complete']);

        // Uji rollover akhir bulan (31 Maret membaca Februari -> wajib 28 hari Feb, bukan Maret)
        $this->travelTo('2026-03-31 12:00:00');
        $febTrend = $snapshotService->dailyTrendForPeriod('2026-02');
        $this->assertCount(28, $febTrend['points']);
        $this->assertSame('2026-02-01', $febTrend['points'][0]['date']);
        $this->assertSame('2026-02-28', $febTrend['points'][27]['date']);
    }

    public function test_ops_admin_isolation_omits_sensitive_bi_finance_and_trend_keys_while_gudang_and_customer_unchanged(): void
    {
        $this->travelTo('2026-12-15 10:00:00');

        $owner = User::factory()->superAdmin()->create();
        $ops = User::factory()->admin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Ops A', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Ops B', 'is_active' => true]);
        $customerUser = User::factory()->customer($rsA->id)->create();
        $item = Ingredient::factory()->create(['name' => 'Ikan', 'unit' => 'kg', 'is_active' => true]);

        $this->createDeliveredOrder($owner, $rsA, $item, 'SO-OPS-A-NOV', '2026-11-15', 4, 50000, 30000, true);
        $this->createDeliveredOrder($owner, $rsA, $item, 'SO-OPS-A-DEC', '2026-12-10', 10, 50000, 30000, true);
        $this->createDeliveredOrder($owner, $rsB, $item, 'SO-OPS-B-DEC', '2026-12-11', 2, 50000, null, false);

        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-OPS-A',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-12',
            'due_date' => '2027-01-11',
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 500000,
            'nota_count' => 1,
            'issued_at' => '2026-12-12 08:00:00',
            'created_by' => $owner->id,
        ]);

        OperationalExpense::query()->create([
            'expense_date' => '2026-12-12',
            'category' => 'transport',
            'description' => 'Bensin kurir',
            'amount' => 50000,
            'created_by' => $owner->id,
        ]);

        // 1. Admin Ops (semua RS & filter RS A): bebas profit/biaya/margin/HPP di biFinance, previous, dailyTrend, summary, revenueByHospital
        $opsAll = $this->actingAs($ops)
            ->get(route('admin.dashboard', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewProfit', false)
                ->where('heroMetrics.revenue', 600000)
                ->where('heroMetrics.profit', null)
                ->where('heroMetrics.receivables_total', 500000)
                ->where('heroMetrics.receivables_count', 1)
                ->where('heroMetrics.cash_in_total', 0)
                ->where('biFinance.previous_period', '2026-11')
                ->where('biFinance.previous.revenue', 200000)
                ->where('biFinance.previous.cash_in_total', 0)
                ->where('biFinance.previous.receivables_total', 0)
                ->where('biFinance.aging.days_0_30', 500000)
                ->where('biFinance.aging.days_31_60', 0)
                ->where('biFinance.aging.days_over_60', 0)
                ->where('biFinance.dso_days', 12.5)
                ->where('biFinance.as_of', '2026-12-15T10:00:00+07:00')
                ->missing('biFinance.previous.profit')
                ->missing('biFinance.margin_percent')
                ->missing('biFinance.incomplete_lines_count')
                ->where('revenueByHospital.0.revenue', 500000)
                ->missing('revenueByHospital.0.cogs')
                ->missing('revenueByHospital.0.margin')
                ->missing('revenueByHospital.0.margin_pct')
                ->missing('revenueByHospital.0.is_cost_complete')
                ->missing('dailyTrend.points.0.cogs')
                ->missing('dailyTrend.points.0.gross_profit')
                ->missing('dailyTrend.points.0.net_profit')
                ->missing('dailyTrend.points.0.other_expense')
                ->missing('dailyTrend.points.0.is_cost_complete')
            )
            ->viewData('page')['props'];

        $forbiddenOpsKeys = [
            'gross_profit', 'net_profit', 'operating_profit', 'total_cogs', 'known_cogs',
            'cogs', 'margin', 'margin_pct', 'margin_percent', 'total_expenses',
            'other_expense', 'is_cost_complete', 'incomplete_lines_count', 'incomplete_revenue',
        ];
        foreach (['biFinance', 'dailyTrend', 'summary', 'timeReconciliation', 'revenueByHospital'] as $bucket) {
            $this->assertNoForbiddenKeys((array) ($opsAll[$bucket] ?? []), $forbiddenOpsKeys, $bucket);
        }
        $this->assertArrayNotHasKey('profit', $opsAll['biFinance']['previous']);

        // Filter RS A untuk Ops: tetap terisolasi dan sesuai scope RS A
        $this->actingAs($ops)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('heroMetrics.revenue', 500000)
                ->where('heroMetrics.profit', null)
                ->where('heroMetrics.receivables_total', 500000)
                ->where('biFinance.previous.revenue', 200000)
                ->missing('biFinance.previous.profit')
                ->missing('biFinance.margin_percent')
                ->missing('biFinance.incomplete_lines_count')
            );

        // 2. Gudang & Customer tetap terisolasi dan dashboard mereka tidak berubah
        $this->actingAs($gudang)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.analytics'))->assertForbidden();
        $this->actingAs($gudang)
            ->get(route('gudang.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboards/PtMasGudang')
                ->missing('biFinance')
                ->missing('heroMetrics')
            );

        $this->actingAs($customerUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.analytics'))->assertForbidden();
        $this->actingAs($customerUser)
            ->get(route('portal.dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('biFinance')
                ->missing('heroMetrics')
            );
    }

    public function test_admin_dashboard_query_budget_stays_within_limit_with_current_and_previous_month_data(): void
    {
        $this->travelTo('2026-12-15 10:00:00');

        $owner = User::factory()->superAdmin()->create();
        $ops = User::factory()->admin()->create();
        $supplier = Supplier::factory()->create(['is_active' => true]);
        $rs1 = Customer::factory()->create(['name' => 'RS Budget 1', 'is_active' => true]);
        $rs2 = Customer::factory()->create(['name' => 'RS Budget 2', 'is_active' => true]);
        $ing = Ingredient::factory()->create(['name' => 'Wortel', 'unit' => 'kg', 'standard_price' => 10000, 'is_active' => true]);

        $prevInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202611-BUDG',
            'customer_id' => $rs1->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-28',
            'due_date' => '2026-12-28',
            'status' => MonthlyInvoice::STATUS_PAID,
            'total_amount' => 150000,
            'paid_amount' => 150000,
            'paid_date' => '2026-12-05',
            'issued_at' => '2026-11-28 08:00:00',
            'created_by' => $owner->id,
        ]);
        $this->createDeliveredOrder($owner, $rs1, $ing, 'SO-BUDG-NOV', '2026-11-20', 10, 15000, 10000, true, $prevInv->id);
        $this->createDeliveredOrder($owner, $rs1, $ing, 'SO-BUDG-DEC1', '2026-12-10', 10, 15000, 10000, true);
        $this->createDeliveredOrder($owner, $rs2, $ing, 'SO-BUDG-DEC2', '2026-12-12', 8, 15000, 10000, true);

        OrderIntake::query()->create([
            'customer_id' => $rs1->id,
            'uploaded_by' => $owner->id,
            'source_type' => 'text',
            'status' => 'needs_review',
            'delivery_date' => '2026-12-16',
        ]);

        OperationalExpense::query()->create([
            'expense_date' => '2026-12-11',
            'category' => 'transport',
            'description' => 'Ongkir',
            'amount' => 25000,
            'created_by' => $owner->id,
        ]);

        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-BUDG-01',
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-12-10',
            'receipt_date' => '2026-12-10',
            'status' => MaterialReceiptStatus::Confirmed,
            'created_by' => $owner->id,
            'confirmed_by' => $owner->id,
            'confirmed_at' => '2026-12-10 08:00:00',
        ]);
        $receipt->details()->create([
            'ingredient_id' => $ing->id,
            'ingredient_name_snapshot' => $ing->name,
            'quantity' => 20,
            'unit' => 'kg',
            'unit_price' => 10000,
            'condition' => MaterialCondition::Baik->value,
        ]);

        app(DailySnapshotService::class)->captureForDate('2026-12-10');

        foreach ([[$ops, 20, 'Admin Ops'], [$owner, 24, 'Super Admin']] as [$actor, $maxQueries, $label]) {
            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->actingAs($actor)
                ->get(route('admin.dashboard', ['period' => '2026-12']))
                ->assertOk();

            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            $this->assertLessThanOrEqual(
                $maxQueries,
                count($queries),
                "{$label} dashboard melebihi budget query (maks {$maxQueries}, aktual ".count($queries).').',
            );
        }
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeys(array $data, array $forbiddenKeys, string $path): void
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $forbiddenKeys, true)) {
                $this->fail("Kunci sensitif '{$key}' masih bocor di {$path}.{$key}");
            }
            if (is_array($value)) {
                $this->assertNoForbiddenKeys($value, $forbiddenKeys, "{$path}.{$key}");
            }
        }
    }
}
