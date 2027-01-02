<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MonthlyInvoice;
use App\Models\OrderIntake;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardActionQueueAndRoleAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderWithItem(
        User $actor,
        Customer $customer,
        Ingredient $ingredient,
        string $orderNumber,
        string $deliveryDate,
        string $status,
        float $orderedQty,
        ?float $deliveredQty,
        float $sellPrice,
        ?float $costPrice,
        bool $isCostComplete = true,
        ?string $deliveredAt = null,
        ?int $monthlyInvoiceId = null,
    ): SupplyOrder {
        $effectiveQty = $deliveredQty ?? $orderedQty;
        $subtotalSell = round($effectiveQty * $sellPrice, 2);
        $subtotalCost = ($isCostComplete && $costPrice !== null) ? round($effectiveQty * $costPrice, 2) : 0.0;

        $order = SupplyOrder::query()->create([
            'order_number' => $orderNumber,
            'nota_number' => 'NT-'.$orderNumber,
            'customer_id' => $customer->id,
            'monthly_invoice_id' => $monthlyInvoiceId,
            'source_type' => 'manual',
            'order_date' => $deliveryDate,
            'delivery_date' => $deliveryDate,
            'delivered_at' => $deliveredAt,
            'status' => $status,
            'total_sell_amount' => $subtotalSell,
            'total_cost_amount' => $subtotalCost,
            'created_by' => $actor->id,
        ]);

        SupplyOrderItem::query()->create([
            'supply_order_id' => $order->id,
            'ingredient_id' => $ingredient->id,
            'raw_item_name' => $ingredient->name,
            'unit' => $ingredient->unit,
            'quantity' => $orderedQty,
            'delivered_quantity' => $deliveredQty,
            'unit_sell_price' => $sellPrice,
            'unit_cost_price' => $isCostComplete && $costPrice !== null ? $costPrice : 0,
            'unit_cost_snapshot' => $isCostComplete ? $costPrice : null,
            'subtotal_sell' => $subtotalSell,
            'subtotal_cost' => $subtotalCost,
            'is_cost_complete' => $isCostComplete,
        ]);

        return $order;
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $forbiddenKeys
     */
    private function assertNoForbiddenKeys(array $data, array $forbiddenKeys, string $path = ''): void
    {
        foreach ($data as $key => $value) {
            $currentPath = $path === '' ? (string) $key : "{$path}.{$key}";
            if (is_string($key)) {
                $this->assertNotContains(
                    $key,
                    $forbiddenKeys,
                    "Kunci terlarang '{$key}' ditemukan di '{$currentPath}'.",
                );
            }
            if (is_array($value)) {
                $this->assertNoForbiddenKeys($value, $forbiddenKeys, $currentPath);
            }
        }
    }

    public function test_owner_action_queue_orders_by_urgency_caps_at_five_and_builds_kpi_breakdowns(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $owner = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Alpha', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Beta', 'is_active' => true]);
        $ayam = Ingredient::factory()->create(['name' => 'Ayam Fillet', 'unit' => 'kg', 'category' => 'Protein']);
        $beras = Ingredient::factory()->create(['name' => 'Beras Ramos', 'unit' => 'kg', 'category' => 'Bahan Kering']);

        $overdueIntake = OrderIntake::query()->create([
            'customer_id' => $rsA->id,
            'uploaded_by' => $owner->id,
            'source_type' => 'text',
            'status' => 'needs_review',
            'external_po_number' => 'PO-OVERDUE-1',
            'delivery_date' => '2026-12-17',
            'parsed_payload' => ['po_number' => 'PO-OVERDUE-1', 'items' => []],
        ]);

        // Order overdue (critical #2)
        $overdueOrder = $this->createOrderWithItem(
            $owner, $rsA, $ayam, 'SO-OVERDUE-1', '2026-12-18', 'confirmed', 5, null, 40000, 30000,
        );

        // Invoice overdue (critical #3)
        $overdueInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202611-OVERDUE',
            'customer_id' => $rsB->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-01',
            'due_date' => '2026-12-05',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_SENT,
            'total_amount' => 300000,
            'nota_count' => 1,
            'issued_at' => '2026-11-01 08:00:00',
            'created_by' => $owner->id,
        ]);

        // Paid invoice in Dec 2026 (cash_in breakdown)
        $paidInv = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-202612-PAID',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-02',
            'due_date' => '2027-01-01',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_PAID,
            'total_amount' => 500000,
            'paid_amount' => 500000,
            'paid_date' => '2026-12-10',
            'paid_at' => '2026-12-10 10:00:00',
            'nota_count' => 1,
            'issued_at' => '2026-12-02 08:00:00',
            'created_by' => $owner->id,
        ]);

        // Delivered order RS A (complete cost -> unbilled #5)
        $this->createOrderWithItem(
            $owner, $rsA, $ayam, 'SO-DEC-A1', '2026-12-12', 'delivered', 10, 10, 50000, 35000, true, '2026-12-12 09:00:00',
        );
        // Delivered order RS B (incomplete cost -> warning #4 + unbilled)
        $this->createOrderWithItem(
            $owner, $rsB, $beras, 'SO-DEC-B1', '2026-12-14', 'delivered', 20, 20, 15000, null, false, '2026-12-14 09:00:00',
        );

        // Extra new PO so >5 candidates exist (must cap at 5)
        OrderIntake::query()->create([
            'customer_id' => $rsB->id,
            'uploaded_by' => $owner->id,
            'source_type' => 'text',
            'status' => 'needs_review',
            'external_po_number' => 'PO-EXTRA-NEW',
            'delivery_date' => '2026-12-22',
            'parsed_payload' => ['po_number' => 'PO-EXTRA-NEW', 'items' => []],
        ]);

        // All RS scope
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('actionQueue', 5)
                ->where('actionQueue.0.id', "po-overdue-{$overdueIntake->id}")
                ->where('actionQueue.0.severity', 'critical')
                ->where('actionQueue.0.owner_label', 'Admin')
                ->where('actionQueue.0.age_label', 'Lewat 3 hari')
                ->where('actionQueue.0.href', route('order-intakes.review', $overdueIntake))
                ->where('actionQueue.1.id', "order-overdue-{$overdueOrder->id}")
                ->where('actionQueue.1.severity', 'critical')
                ->where('actionQueue.1.owner_label', 'Gudang')
                ->where('actionQueue.1.route_name', 'shopping-list.index')
                ->where('actionQueue.2.id', "invoice-overdue-{$overdueInv->id}")
                ->where('actionQueue.2.severity', 'critical')
                ->where('actionQueue.2.owner_label', 'Pemilik')
                ->where('actionQueue.2.href', route('monthly-invoices.show', $overdueInv->id))
                ->where('actionQueue.3.id', 'hpp-incomplete')
                ->where('actionQueue.3.severity', 'warning')
                ->where('actionQueue.3.owner_label', 'Pemilik')
                ->where('actionQueue.3.href', route('admin.analytics', ['period' => '2026-12']))
                ->has('kpiBreakdowns.revenue', 2)
                ->where('kpiBreakdowns.revenue.0.label', 'RS Alpha')
                ->where('kpiBreakdowns.revenue.0.value', 500000)
                ->where('kpiBreakdowns.revenue.1.label', 'RS Beta')
                ->where('kpiBreakdowns.revenue.1.value', 300000)
                ->has('kpiBreakdowns.profit', 2)
                ->where('kpiBreakdowns.profit.0.label', 'RS Alpha')
                ->where('kpiBreakdowns.profit.0.value', 150000)
                ->where('kpiBreakdowns.profit.1.label', 'RS Beta')
                ->where('kpiBreakdowns.profit.1.value', null)
                ->where('kpiBreakdowns.profit.1.note', 'HPP belum lengkap')
                ->where('kpiBreakdowns.receivables.0.id', $overdueInv->id)
                ->where('kpiBreakdowns.receivables.0.is_overdue', true)
                ->where('kpiBreakdowns.cash_in.0.id', $paidInv->id)
                ->where('kpiBreakdowns.cash_in.0.value', 500000)
            );

        // Single RS scope: revenue & profit breakdown group by item and include customer_id in actionQueue links
        $this->actingAs($owner)
            ->get(route('admin.dashboard', ['period' => '2026-12', 'customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('kpiBreakdowns.revenue.0.label', 'Ayam Fillet')
                ->where('kpiBreakdowns.revenue.0.value', 500000)
                ->where('kpiBreakdowns.revenue.0.href', route('supply-orders.index', [
                    'status' => 'delivered',
                    'period' => '2026-12',
                    'customer_id' => $rsA->id,
                ]))
                ->where('kpiBreakdowns.profit.0.label', 'Ayam Fillet')
                ->where('kpiBreakdowns.profit.0.value', 150000)
                ->has('kpiBreakdowns.receivables', 0)
                ->where('kpiBreakdowns.cash_in.0.id', $paidInv->id)
            );
    }

    public function test_operational_admin_excludes_profit_hpp_analytics_and_warehouse_links(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $ops = User::factory()->create(['role' => UserRole::Admin, 'status' => 'aktif']);
        $rs = Customer::factory()->create(['name' => 'RS Ops', 'is_active' => true]);
        $ing = Ingredient::factory()->create(['name' => 'Kentang', 'unit' => 'kg']);

        // Overdue warehouse order & incomplete HPP order
        $this->createOrderWithItem($ops, $rs, $ing, 'SO-OPS-OD', '2026-12-18', 'confirmed', 5, null, 20000, 12000);
        $this->createOrderWithItem($ops, $rs, $ing, 'SO-OPS-INC', '2026-12-15', 'delivered', 5, 5, 20000, null, false, '2026-12-15 10:00:00');

        OrderIntake::query()->create([
            'customer_id' => $rs->id,
            'uploaded_by' => $ops->id,
            'source_type' => 'text',
            'status' => 'needs_review',
            'delivery_date' => '2026-12-18',
            'parsed_payload' => ['po_number' => 'PO-OPS-OD', 'items' => []],
        ]);

        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-OPS-OD',
            'customer_id' => $rs->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-01',
            'due_date' => '2026-12-05',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 150000,
            'nota_count' => 1,
            'issued_at' => '2026-11-01 09:00:00',
            'created_by' => $ops->id,
        ]);

        $response = $this->actingAs($ops)->get(route('admin.dashboard', ['period' => '2026-12']));
        $response->assertOk();

        $response->assertInertia(function (Assert $page): void {
            $page->missing('kpiBreakdowns.profit');
            $props = $page->toArray()['props'];
            $queueJson = json_encode($props['actionQueue'] ?? [], JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('/shopping-list', $queueJson);
            $this->assertStringNotContainsString('admin.analytics', $queueJson);
            $this->assertStringNotContainsString('Analitik', $queueJson);
            $this->assertStringNotContainsString('Estimasi Laba', $queueJson);
            $this->assertStringNotContainsString('HPP', $queueJson);
        });
    }

    public function test_gudang_dashboard_returns_action_queue_and_delivery_quality_without_financial_fields(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $gudang = User::factory()->gudang()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Gudang A', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Gudang B', 'is_active' => true]);
        $supplier = Supplier::factory()->create(['name' => 'Pasar Induk', 'is_active' => true]);
        $wortel = Ingredient::factory()->create([
            'name' => 'Wortel', 'unit' => 'kg', 'current_stock' => 0, 'minimum_stock' => 10, 'is_active' => true,
            'standard_price' => 12000, 'selling_price' => 18000,
        ]);

        // Overdue fulfillment order
        $this->createOrderWithItem($gudang, $rsA, $wortel, 'SO-GD-OD', '2026-12-18', 'confirmed', 5, null, 18000, 12000);

        // Pending receipt
        $receipt = MaterialReceipt::query()->create([
            'receipt_number' => 'RC-GD-001',
            'supplier_id' => $supplier->id,
            'supplier_name_snapshot' => $supplier->name,
            'received_by' => $gudang->id,
            'receipt_date' => '2026-12-20',
            'status' => 'pending_confirmation',
        ]);

        // Delivered orders for RS A: 1 on-time exact, 1 late with short + over lines
        $this->createOrderWithItem(
            $gudang, $rsA, $wortel, 'SO-GD-ONTIME', '2026-12-15', 'delivered', 10, 10, 18000, 12000, true, '2026-12-15 11:00:00',
        );
        $lateOrder = $this->createOrderWithItem(
            $gudang, $rsA, $wortel, 'SO-GD-LATE', '2026-12-10', 'delivered', 10, 9.5, 18000, 12000, true, '2026-12-12 08:00:00',
        );
        SupplyOrderItem::query()->create([
            'supply_order_id' => $lateOrder->id,
            'ingredient_id' => $wortel->id,
            'raw_item_name' => 'Wortel Over',
            'unit' => 'kg',
            'quantity' => 5,
            'delivered_quantity' => 5.5,
            'unit_sell_price' => 18000,
            'unit_cost_price' => 12000,
            'subtotal_sell' => 99000,
            'subtotal_cost' => 66000,
        ]);

        $response = $this->actingAs($gudang)->get(route('gudang.dashboard', ['customer_id' => $rsA->id]));
        $response->assertOk()->assertInertia(function (Assert $page) use ($receipt, $rsA): void {
            $page->where('deliveryQuality.total_delivered', 2)
                ->where('deliveryQuality.on_time_count', 1)
                ->where('deliveryQuality.late_count', 1)
                ->where('deliveryQuality.on_time_rate_pct', 50)
                ->where('deliveryQuality.total_lines', 3)
                ->where('deliveryQuality.exact_count', 1)
                ->where('deliveryQuality.short_count', 1)
                ->where('deliveryQuality.over_count', 1)
                ->where('deliveryQuality.exact_rate_pct', 33.3)
                ->where('actionQueue.0.severity', 'critical')
                ->where('actionQueue.0.owner_label', 'Gudang')
                ->where('actionQueue.0.id', fn (string $id): bool => str_starts_with($id, 'gudang-po-shortfall-'))
                ->where('actionQueue.1.id', fn (string $id): bool => str_starts_with($id, 'gudang-overdue-'))
                ->where('actionQueue.2.id', fn (string $id): bool => str_starts_with($id, 'gudang-stock-'))
                ->where('actionQueue.3.href', route('material-receipts.show', [
                    'materialReceipt' => $receipt->id,
                    'from' => 'gudang-dashboard',
                    'gd_customer_id' => $rsA->id,
                ]));

            $props = $page->toArray()['props'];
            $forbidden = [
                'unit_sell_price', 'selling_price', 'standard_price', 'subtotal_sell',
                'total_sell_amount', 'unit_cost_price', 'margin', 'invoice_number', 'profit',
            ];
            $this->assertNoForbiddenKeys($props['actionQueue'] ?? [], $forbidden);
            $this->assertNoForbiddenKeys($props['deliveryQuality'] ?? [], $forbidden);
        });

        // Hospital with 0 delivered orders returns null rates honestly
        $this->actingAs($gudang)
            ->get(route('gudang.dashboard', ['customer_id' => $rsB->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('deliveryQuality.total_delivered', 0)
                ->where('deliveryQuality.on_time_rate_pct', null)
                ->where('deliveryQuality.exact_rate_pct', null)
            );
    }

    public function test_customer_portal_dashboard_isolates_action_queue_and_spend_analytics(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $rsA = Customer::factory()->create(['name' => 'RS Portal A', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Portal B', 'is_active' => true]);
        $userA = User::factory()->customer($rsA->id)->create();
        $sayur = Ingredient::factory()->create(['name' => 'Bayam', 'unit' => 'ikat', 'category' => 'Sayuran']);
        $protein = Ingredient::factory()->create(['name' => 'Ayam', 'unit' => 'kg', 'category' => 'Protein']);

        // Previous month & current month delivered orders for RS A
        $this->createOrderWithItem($userA, $rsA, $sayur, 'SO-CA-NOV', '2026-11-15', 'delivered', 10, 10, 10000, 6000, true, '2026-11-15 09:00:00');
        $invA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-CA-DEC',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-12',
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-24',
            'payment_term_days' => 23,
            'status' => MonthlyInvoice::STATUS_SENT,
            'adjustment_amount' => -20000,
            'total_amount' => 180000,
            'nota_count' => 1,
            'issued_at' => '2026-12-01 08:00:00',
            'created_by' => $userA->id,
        ]);
        $this->createOrderWithItem($userA, $rsA, $protein, 'SO-CA-DEC', '2026-12-10', 'delivered', 4, 4, 50000, 32000, true, '2026-12-10 09:00:00', $invA->id);

        // RS A overdue invoice
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-CA-OD',
            'customer_id' => $rsA->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-01',
            'due_date' => '2026-12-15',
            'payment_term_days' => 44,
            'status' => MonthlyInvoice::STATUS_ISSUED,
            'total_amount' => 100000,
            'nota_count' => 1,
            'issued_at' => '2026-11-01 08:00:00',
            'created_by' => $userA->id,
        ]);

        // RS B data must NEVER leak
        $this->createOrderWithItem($userA, $rsB, $sayur, 'SO-CB-DEC', '2026-12-10', 'delivered', 50, 50, 99000, 50000, true, '2026-12-10 09:00:00');
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-CB-SECRET',
            'customer_id' => $rsB->id,
            'billing_period' => '2026-11',
            'issue_date' => '2026-11-01',
            'due_date' => '2026-12-01',
            'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_SENT,
            'total_amount' => 9999999,
            'nota_count' => 1,
            'issued_at' => '2026-11-01 08:00:00',
            'created_by' => $userA->id,
        ]);

        $response = $this->actingAs($userA)->get(route('portal.dashboard'));
        $response->assertOk()->assertInertia(function (Assert $page): void {
            $page->where('spendAnalytics.current_spend', 180000)
                ->where('spendAnalytics.previous_spend', 100000)
                ->where('spendAnalytics.mom_change_pct', 80)
                ->where('spendAnalytics.overdue_count', 1)
                ->where('spendAnalytics.overdue_total', 100000)
                ->where('spendAnalytics.due_soon_count', 1)
                ->where('spendAnalytics.due_soon_total', 180000)
                ->where('spendAnalytics.top_categories.0.category', 'Protein')
                ->where('spendAnalytics.top_categories.0.total_spend', 200000)
                ->where('actionQueue.0.severity', 'critical')
                ->where('actionQueue.0.title', 'Invoice lewat jatuh tempo: INV-CA-OD');

            $props = $page->toArray()['props'];
            $serialized = json_encode([$props['actionQueue'], $props['spendAnalytics']], JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('INV-CB-SECRET', $serialized);
            $this->assertStringNotContainsString('RS Portal B', $serialized);
            $forbidden = ['unit_cost_price', 'unit_cost_snapshot', 'subtotal_cost', 'cost_price', 'margin', 'standard_price'];
            $this->assertNoForbiddenKeys($props['actionQueue'] ?? [], $forbidden);
            $this->assertNoForbiddenKeys($props['spendAnalytics'] ?? [], $forbidden);
        });
    }

    public function test_drilldown_filters_for_supply_orders_period_and_monthly_invoices_unpaid_customer(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $owner = User::factory()->superAdmin()->create();
        $rsA = Customer::factory()->create(['name' => 'RS Drill A', 'is_active' => true]);
        $rsB = Customer::factory()->create(['name' => 'RS Drill B', 'is_active' => true]);
        $ing = Ingredient::factory()->create(['name' => 'Tahu', 'unit' => 'pcs']);

        $decOrderA = $this->createOrderWithItem($owner, $rsA, $ing, 'SO-DRILL-DEC-A', '2026-12-05', 'delivered', 10, 10, 2000, 1000, true, '2026-12-05 09:00:00');
        $this->createOrderWithItem($owner, $rsA, $ing, 'SO-DRILL-NOV-A', '2026-11-20', 'delivered', 10, 10, 2000, 1000, true, '2026-11-20 09:00:00');
        $this->createOrderWithItem($owner, $rsB, $ing, 'SO-DRILL-DEC-B', '2026-12-05', 'delivered', 10, 10, 2000, 1000, true, '2026-12-05 09:00:00');

        // Period overrides tab=nota and filters delivered orders strictly for month + RS
        $this->actingAs($owner)
            ->get(route('supply-orders.index', [
                'tab' => 'nota',
                'status' => 'delivered',
                'period' => '2026-12',
                'customer_id' => $rsA->id,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.period', '2026-12')
                ->where('filters.tab', '')
                ->has('orders', 1)
                ->where('orders.0.id', $decOrderA->id)
            );

        $invUnpaidA = MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-DRILL-UA', 'customer_id' => $rsA->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_ISSUED, 'total_amount' => 20000, 'nota_count' => 1, 'created_by' => $owner->id,
        ]);
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-DRILL-PA', 'customer_id' => $rsA->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_PAID, 'total_amount' => 20000, 'nota_count' => 1, 'created_by' => $owner->id,
        ]);
        MonthlyInvoice::query()->create([
            'invoice_number' => 'INV-DRILL-UB', 'customer_id' => $rsB->id, 'billing_period' => '2026-12',
            'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'payment_term_days' => 30,
            'status' => MonthlyInvoice::STATUS_SENT, 'total_amount' => 30000, 'nota_count' => 1, 'created_by' => $owner->id,
        ]);

        // Filtered unpaid + customer
        $this->actingAs($owner)
            ->get(route('monthly-invoices.index', [
                'status' => 'unpaid',
                'customer_id' => $rsA->id,
                'filter_customer' => 1,
            ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.filter_customer', true)
                ->has('invoices', 1)
                ->where('invoices.0.id', $invUnpaidA->id)
            );

        // Default unfiltered keeps all 3 invoices
        $this->actingAs($owner)
            ->get(route('monthly-invoices.index', ['customer_id' => $rsA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.filter_customer', false)
                ->has('invoices', 3)
            );
    }
}
