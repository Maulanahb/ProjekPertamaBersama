<?php

namespace Tests\Feature;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardR4Test extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<int, float>  $prices
     */
    private function insertPeriod(User $admin, ?int $customerId, string $startsOn, string $endsOn, array $prices, bool $published = true): int
    {
        $map = [];
        foreach ($prices as $id => $price) {
            $ing = Ingredient::findOrFail($id);
            $map[$id] = ['name' => $ing->name, 'unit' => $ing->unit, 'price' => $price];
        }

        return DB::table('price_periods')->insertGetId([
            'customer_id' => $customerId,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'prices' => json_encode($map, JSON_THROW_ON_ERROR),
            'published_at' => $published ? now() : null,
            'created_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_contract_comparison_isolates_hospitals_ignores_draft_and_future_periods_and_preserves_historical_revenue(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $admin = User::factory()->superAdmin()->create();
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alpha', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Beta', 'is_active' => true]);
        $rsC = Customer::factory()->create(['name' => 'RS Charlie', 'is_active' => true]);
        $customerUser = User::factory()->customer($rsA->id)->create();

        // Gudang & Customer ditolak 403 di /admin/dashboard dan /admin/margin
        $this->actingAs($gudang)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.margin.index'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.margin.index'))->assertForbidden();

        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'current_stock' => 20, 'is_active' => true]);

        // Pembelian aktual Rp 30.000/kg
        $rc = MaterialReceipt::create([
            'receipt_number' => 'RC-R4-01', 'receipt_date' => '2026-12-10', 'purchase_date' => '2026-12-10',
            'status' => MaterialReceiptStatus::Confirmed, 'created_by' => $admin->id,
            'confirmed_by' => $gudang->id, 'confirmed_at' => '2026-12-10 08:00:00',
        ]);
        MaterialReceiptDetail::create([
            'material_receipt_id' => $rc->id, 'ingredient_id' => $ayam->id,
            'quantity' => 10, 'unit' => 'kg', 'unit_price' => 30000, 'condition' => MaterialCondition::Baik,
        ]);

        // RS A: Rp 25.000 (loss vs beli Rp 30.000); RS B: Rp 35.000 (spread positif +5.000)
        // RS C: tanpa kontrak khusus & tanpa global -> unavailable (tidak mencuri kontrak RS A/B)
        $periodA = $this->insertPeriod($admin, $rsA->id, '2026-12-01', '2026-12-31', [$ayam->id => 25000]);
        $this->insertPeriod($admin, $rsB->id, '2026-12-01', '2026-12-31', [$ayam->id => 35000]);
        // Draft & periode masa depan wajib diabaikan
        $this->insertPeriod($admin, $rsA->id, '2026-12-01', '2026-12-31', [$ayam->id => 99000], published: false);
        $this->insertPeriod($admin, $rsA->id, '2027-01-01', '2027-01-31', [$ayam->id => 88000], published: true);

        // 2 nota terkirim dari RS A = 1 RS bertransaksi (RS B & RS C aktif tanpa transaksi)
        foreach ([1, 2] as $idx) {
            $order = SupplyOrder::create([
                'order_number' => "SO-R4-{$idx}", 'nota_number' => "NT-R4-{$idx}", 'customer_id' => $rsA->id,
                'source_type' => 'manual', 'order_date' => '2026-12-10', 'delivery_date' => '2026-12-11',
                'delivered_at' => '2026-12-11 10:00:00', 'status' => 'delivered',
                'total_sell_amount' => 100000, 'total_cost_amount' => 60000, 'created_by' => $admin->id,
            ]);
            SupplyOrderItem::create([
                'supply_order_id' => $order->id, 'ingredient_id' => $ayam->id, 'raw_item_name' => 'Ayam Fillet',
                'unit' => 'kg', 'quantity' => 2, 'delivered_quantity' => 2, 'unit_sell_price' => 50000,
                'unit_cost_price' => 30000, 'unit_cost_snapshot' => 30000, 'subtotal_sell' => 100000,
                'subtotal_cost' => 60000, 'is_cost_complete' => true,
            ]);
        }

        // Draft portal kemarin disubmit hari ini -> masuk new_intakes_today
        $submittedToday = OrderIntake::create([
            'customer_id' => $rsA->id, 'source_type' => 'text', 'status' => 'needs_review',
            'delivery_date' => '2026-12-16', 'nota_category' => 'Pasien',
            'parsed_payload' => ['po_number' => 'PO-TODAY-01', 'submitted_at' => '2026-12-15T08:00:00+07:00'],
        ]);
        $submittedToday->forceFill(['created_at' => now()->subDay()])->save();

        // Antrean bulan lalu masih needs_review -> tetap tampil di reviewQueue
        $oldOverdue = OrderIntake::create([
            'customer_id' => $rsB->id, 'source_type' => 'text', 'status' => 'needs_review',
            'delivery_date' => '2026-11-28', 'nota_category' => 'Dokter',
            'parsed_payload' => ['po_number' => 'PO-OLD-01'],
        ]);
        $oldOverdue->forceFill(['created_at' => now()->subDays(20)])->save();

        // 1) RS A -> loss (beli 30k vs jual 25k) + prioritas reviewQueue (overdue dulu lalu baru hari ini)
        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'comparison_customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 200000)
                ->where('summary.total_cogs', 120000)
                ->where('summary.gross_profit', 80000)
                ->where('summary.active_customers_count', 3)
                ->where('summary.transacting_customers_count', 1)
                ->where('summary.new_intakes_today', 1)
                ->where('summary.overdue_intakes_count', 1)
                ->where('summary.pending_intakes', 2)
                ->where('contractComparison.source', 'customer')
                ->where('contractComparison.period_id', $periodA)
                ->where('contractComparison.is_fallback', false)
                ->where('purchasePriceAnalytics.items.0.active_sell_price', 25000)
                ->where('purchasePriceAnalytics.items.0.indicator_code', 'loss')
                ->where('marketTrendAnalytics.0.contract_price', 25000)
                ->has('reviewQueue', 2)
                ->where('reviewQueue.0.id', $oldOverdue->id)
                ->where('reviewQueue.1.id', $submittedToday->id)
                ->where('reviewQueue.1.is_new', true)
                ->missing('reviewQueue.0.parsed_payload'));

        // 1b) Ganti bulan laporan ke bulan sebelumnya: omzet periode jadi 0, tetapi antrean operasional & terlambat tetap live
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-11']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('period', '2026-11')
                ->where('summary.total_revenue', 0)
                ->where('summary.transacting_customers_count', 0)
                ->where('summary.active_customers_count', 3)
                ->where('summary.pending_intakes', 2)
                ->where('summary.overdue_intakes_count', 1)
                ->has('reviewQueue', 2)
            );

        // 2) RS B -> spread positif +5.000, sementara omzet/HPP/margin historis TIDAK berubah
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12', 'comparison_customer_id' => $rsB->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.total_revenue', 200000)
                ->where('summary.total_cogs', 120000)
                ->where('summary.gross_profit', 80000)
                ->where('contractComparison.source', 'customer')
                ->where('purchasePriceAnalytics.items.0.active_sell_price', 35000)
                ->where('purchasePriceAnalytics.items.0.spread_rp', 5000)
                ->where('marketTrendAnalytics.0.contract_price', 35000));

        // 3) RS C tanpa kontrak & tanpa global -> unavailable (tidak mencuri kontrak RS A/B)
        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12', 'comparison_customer_id' => $rsC->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contractComparison.source', 'unavailable')
                ->where('contractComparison.period_id', null)
                ->where('contractComparison.is_fallback', false)
                ->where('purchasePriceAnalytics.items.0.active_sell_price', null)
                ->where('marketTrendAnalytics.0.contract_price', null));

        // 4) Setelah periode global terbit: RS C fallback ke global, sedangkan RS A tetap pakai kontrak RS sendiri
        $globalId = $this->insertPeriod($admin, null, '2026-12-01', '2026-12-31', [$ayam->id => 33000]);

        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12', 'comparison_customer_id' => $rsC->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contractComparison.source', 'global')
                ->where('contractComparison.period_id', $globalId)
                ->where('contractComparison.is_fallback', true)
                ->where('purchasePriceAnalytics.items.0.active_sell_price', 33000));

        $this->actingAs($admin)
            ->get(route('admin.margin.index', ['period' => '2026-12', 'comparison_customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('contractComparison.source', 'customer')
                ->where('contractComparison.period_id', $periodA)
                ->where('purchasePriceAnalytics.items.0.active_sell_price', 25000));
    }

    public function test_hospital_drilldown_includes_invoice_corrections_and_operational_overdue_orders(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        $admin = User::factory()->superAdmin()->create();
        $rs = Customer::factory()->create(['name' => 'RS Koreksi', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Potong', 'unit' => 'kg', 'is_active' => true]);

        $order = SupplyOrder::create([
            'order_number' => 'SO-CORR-01',
            'nota_number' => 'NT-CORR-01',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-10',
            'delivery_date' => '2026-12-11',
            'delivered_at' => '2026-12-11 09:00:00',
            'status' => 'delivered',
            'total_sell_amount' => 500000,
            'total_cost_amount' => 350000,
            'created_by' => $admin->id,
        ]);
        SupplyOrderItem::create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ayam->id,
            'raw_item_name' => 'Ayam Potong',
            'unit' => 'kg',
            'quantity' => 10,
            'delivered_quantity' => 10,
            'unit_sell_price' => 50000,
            'unit_cost_price' => 35000,
            'unit_cost_snapshot' => 35000,
            'subtotal_sell' => 500000,
            'subtotal_cost' => 350000,
            'is_cost_complete' => true,
        ]);

        // 1 overdue confirmed order & 1 today confirmed order for live operational metrics
        SupplyOrder::create([
            'order_number' => 'SO-LATE-01',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-12',
            'delivery_date' => '2026-12-13',
            'status' => 'confirmed',
            'created_by' => $admin->id,
        ]);
        SupplyOrder::create([
            'order_number' => 'SO-TODAY-01',
            'customer_id' => $rs->id,
            'source_type' => 'manual',
            'order_date' => '2026-12-14',
            'delivery_date' => '2026-12-15',
            'status' => 'preparing',
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('monthly-invoices.generate'), [
            'customer_id' => $rs->id,
            'billing_period' => '2026-12',
        ])->assertRedirect();

        $invoice = MonthlyInvoice::sole();
        $this->actingAs($admin)->post(route('monthly-invoices.issue', $invoice), [
            'issue_date' => '2026-12-15',
        ])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('monthly-invoices.corrections.store', $invoice), [
            'delta_amount' => -25000,
            'reason' => 'Potongan klaim kualitas',
            'operation_id' => 'dash-corr-1',
        ])->assertSessionHas('success');

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.overdue_orders_count', 1)
                ->where('summary.today_shopping_orders_count', 1)
                ->where('summary.active_fulfillment_count', 2)
                ->where('ownerReport.by_hospital.0.invoice_adjustment', -25000)
                ->has('ownerReport.by_hospital.0.invoice_corrections', 1)
                ->where('ownerReport.by_hospital.0.invoice_corrections.0.invoice_number', $invoice->invoice_number)
                ->where('ownerReport.by_hospital.0.invoice_corrections.0.adjustment_amount', -25000)
                ->where('ownerReport.by_hospital.0.invoice_corrections.0.invoice_url', route('monthly-invoices.show', $invoice))
                ->where('ownerReport.by_hospital.0.invoice_corrections.0.entries.0.reason', 'Potongan klaim kualitas')
            );
    }
}
