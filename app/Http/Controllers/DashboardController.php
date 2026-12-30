<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\DailySnapshotService;
use App\Services\PtMas\MarginAnalyticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    /**
     * Redirect generic dashboard ke dashboard sesuai role pengguna.
     */
    public function index(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return redirect()->route($user->getDashboardRoute());
    }

    public function admin(
        Request $request,
        MarginAnalyticsService $analytics,
        DailySnapshotService $snapshots,
    ): InertiaResponse {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'period' => ['nullable', 'string'],
            'comparison_customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);
        $period = is_string($validated['period'] ?? null) ? $validated['period'] : null;
        $selectedCustomerId = isset($validated['customer_id'])
            ? (int) $validated['customer_id']
            : (isset($validated['comparison_customer_id']) ? (int) $validated['comparison_customer_id'] : null);

        return Inertia::render(
            'Dashboards/PtMasAdmin',
            $this->buildAdminPayload($user, $period, $selectedCustomerId, $analytics, $snapshots),
        );
    }

    /**
     * Susun payload terpadu untuk /admin/dashboard dan /admin/margin agar metrik hero,
     * tren harian, antrean aktif, dan pembatasan peran tetap satu sumber kebenaran.
     *
     * @return array<string, mixed>
     */
    public function buildAdminPayload(
        User $user,
        ?string $period,
        ?int $selectedCustomerId,
        MarginAnalyticsService $analytics,
        DailySnapshotService $snapshots,
    ): array {
        $canViewProfit = $user->canViewProfitAndMargin();

        $data = $analytics->summary($period, $selectedCustomerId);
        $resolvedPeriod = (string) ($data['period'] ?? now((string) config('app.timezone', 'Asia/Jakarta'))->format('Y-m'));

        $dailyTrend = $snapshots->dailyTrendForPeriod($resolvedPeriod, $selectedCustomerId, includeProfit: $canViewProfit);

        // Daftar PO & pekerjaan aktif operasional (ringkas di bawah hero card)
        $activeOrders = SupplyOrder::query()
            ->leftJoin('customers', static function ($join): void {
                $join->on('customers.id', '=', 'supply_orders.customer_id')
                    ->whereNull('customers.deleted_at');
            })
            ->select([
                'supply_orders.id',
                'supply_orders.customer_id',
                'supply_orders.order_number',
                'supply_orders.external_po_number',
                'supply_orders.nota_number',
                'supply_orders.nota_category',
                'supply_orders.delivery_date',
                'supply_orders.status',
                'supply_orders.total_sell_amount',
                'customers.name as joined_customer_name',
            ])
            ->withCount('items')
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('supply_orders.customer_id', $selectedCustomerId))
            ->where(static function ($q) use ($data): void {
                $today = (string) ($data['today'] ?? today()->toDateString());
                $q->whereIn('supply_orders.status', ['confirmed', 'preparing'])
                    ->orWhere(static function ($deliveredToday) use ($today): void {
                        $deliveredToday->where('supply_orders.status', 'delivered')
                            ->realizedInPeriod($today, $today);
                    });
            })
            ->orderByRaw("CASE WHEN supply_orders.status IN ('confirmed', 'preparing') THEN 0 ELSE 1 END ASC")
            ->orderBy('supply_orders.delivery_date')
            ->orderByDesc('supply_orders.id')
            ->limit(10)
            ->get()
            ->map(static function (SupplyOrder $o) use ($canViewProfit): array {
                $row = [
                    'id' => $o->id,
                    'customer_id' => $o->customer_id,
                    'customer_name' => (string) ($o->getAttribute('joined_customer_name') ?? '-'),
                    'order_number' => $o->order_number,
                    'external_po_number' => $o->external_po_number,
                    'nota_number' => $o->nota_number,
                    'nota_category' => $o->nota_category,
                    'delivery_date' => $o->delivery_date->toDateString(),
                    'status' => $o->status,
                    'items_count' => (int) $o->items_count,
                    'total_sell_amount' => round((float) $o->total_sell_amount, 2),
                    'nota_url' => route('supply-orders.show', $o),
                ];

                if ($canViewProfit) {
                    $row['shopping_url'] = route('shopping-list.index', ['customer_id' => $o->customer_id, 'order_id' => $o->id]);
                }

                return $row;
            })
            ->values()
            ->all();

        $selectedHospitalRow = $selectedCustomerId !== null
            ? collect($data['ownerReport']['by_hospital'] ?? [])->firstWhere('customer_id', $selectedCustomerId)
            : null;

        if ($selectedCustomerId !== null) {
            $periodStart = (string) ($data['timeReconciliation']['period_start'] ?? Carbon::createFromFormat('!Y-m', $resolvedPeriod)->startOfMonth()->toDateString());
            $periodEnd = (string) ($data['timeReconciliation']['period_end'] ?? Carbon::createFromFormat('!Y-m', $resolvedPeriod)->endOfMonth()->toDateString());
            $selectedRevenue = round((float) ($selectedHospitalRow['revenue'] ?? 0), 2);
            $selectedOrdersCount = (int) ($selectedHospitalRow['orders_count'] ?? 0);
            $selectedIsCostComplete = (bool) ($selectedHospitalRow['is_cost_complete'] ?? true);
            $selectedCogs = $selectedIsCostComplete ? round((float) ($selectedHospitalRow['estimated_cogs'] ?? 0), 2) : null;
            $selectedProfit = $selectedIsCostComplete
                ? ($selectedHospitalRow !== null ? round((float) ($selectedHospitalRow['estimated_gross_profit'] ?? 0), 2) : 0.0)
                : null;
            $selectedMarginPct = ($selectedIsCostComplete && $selectedHospitalRow !== null && $selectedHospitalRow['estimated_gross_margin_pct'] !== null)
                ? round((float) $selectedHospitalRow['estimated_gross_margin_pct'], 2)
                : null;
            $scopedPendingIntakes = OrderIntake::query()
                ->where('customer_id', $selectedCustomerId)
                ->where('status', 'needs_review')
                ->count();
            $scopedUnbilledNotas = SupplyOrder::query()
                ->where('customer_id', $selectedCustomerId)
                ->readyForBilling($periodStart, $periodEnd)
                ->count();
        } else {
            $selectedRevenue = round((float) ($data['summary']['total_revenue'] ?? 0), 2);
            $selectedOrdersCount = (int) ($data['summary']['order_count'] ?? 0);
            $selectedIsCostComplete = (bool) ($data['summary']['is_cost_complete'] ?? true);
            $selectedCogs = $selectedIsCostComplete && $data['summary']['total_cogs'] !== null
                ? round((float) $data['summary']['total_cogs'], 2)
                : null;
            $selectedProfit = $data['summary']['net_profit'] ?? null;
            $selectedMarginPct = $data['summary']['operating_margin_pct'] ?? $data['summary']['net_margin_pct'] ?? null;
            $scopedPendingIntakes = (int) ($data['summary']['pending_intakes'] ?? 0);
            $scopedUnbilledNotas = (int) ($data['summary']['unbilled_notas'] ?? 0);
        }

        $heroCashMetrics = $selectedCustomerId !== null
            ? $analytics->scopedCashMetricsForPeriod($resolvedPeriod, $selectedCustomerId)
            : [
                'receivables_total' => (float) ($data['summary']['period_end_receivables_total'] ?? 0),
                'receivables_count' => (int) ($data['summary']['period_end_receivables_count'] ?? 0),
                'cash_in_total' => (float) ($data['summary']['cash_in_total'] ?? 0),
                'cash_in_count' => (int) ($data['summary']['cash_in_count'] ?? 0),
            ];

        $data['canViewProfit'] = $canViewProfit;
        $data['selectedCustomerId'] = $selectedCustomerId;
        $data['activeOrders'] = $activeOrders;
        $heroMetrics = [
            'revenue' => $selectedRevenue,
            'orders_count' => $selectedOrdersCount,
            'profit' => $canViewProfit ? $selectedProfit : null,
            'receivables_total' => $heroCashMetrics['receivables_total'],
            'receivables_count' => $heroCashMetrics['receivables_count'],
            'cash_in_total' => $heroCashMetrics['cash_in_total'],
            'cash_in_count' => $heroCashMetrics['cash_in_count'],
            'pending_intakes_count' => $scopedPendingIntakes,
            'unbilled_notas_count' => $scopedUnbilledNotas,
        ];
        if ($canViewProfit) {
            $heroMetrics['cogs'] = $selectedCogs;
            $heroMetrics['margin_pct'] = $selectedMarginPct;
            $heroMetrics['is_cost_complete'] = $selectedIsCostComplete;
        }
        $data['heroMetrics'] = $heroMetrics;

        if (! $canViewProfit) {
            // Admin Operasional tidak boleh menerima data laba, HPP, margin, biaya lain, atau antrean/laporan gudang di props Inertia
            $cashFields = ['cash_in_total', 'cash_in_count', 'period_end_receivables_total', 'period_end_receivables_count'];
            $data['summary'] = Arr::only($data['summary'], [
                'gross_revenue', 'invoice_adjustment', 'total_revenue', 'order_count',
                'active_customers_count', 'transacting_customers_count', 'new_intakes_today',
                'overdue_intakes_count', 'today_intakes_count', 'pipeline_order_count',
                'pipeline_revenue', 'pending_intakes', 'unbilled_notas', ...$cashFields,
            ]);
            $data['fulfillmentAnalytics'] = null;
            $data['timeReconciliation'] = Arr::only($data['timeReconciliation'], [
                'period_start', 'period_end', ...$cashFields,
            ]);

            $dailyTrend['points'] = array_map(
                static fn (array $pt): array => [
                    'date' => $pt['date'],
                    'label' => $pt['label'],
                    'revenue' => $pt['revenue'],
                    'nota_final_count' => $pt['nota_final_count'],
                    'po_incoming_count' => $pt['po_incoming_count'],
                    'source' => $pt['source'],
                ],
                $dailyTrend['points'],
            );

            $data['revenueByHospital'] = array_map(
                static fn (array $row): array => [
                    'customer_id' => $row['customer_id'] ?? null,
                    'customer_name' => $row['customer_name'] ?? '-',
                    'orders_count' => $row['orders_count'] ?? 0,
                    'total_revenue' => $row['revenue'] ?? 0,
                ],
                (array) ($data['revenueByHospital'] ?? []),
            );

            $data['ownerReport'] = null;
            $data['expenses'] = [];
            $data['purchasePriceAnalytics'] = null;
            $data['priceComparisonChart'] = [];
            $data['marketTrendAnalytics'] = [];
            $data['topItems'] = [];
            $data['topItemsByMetric'] = ['revenue' => [], 'margin' => [], 'qty' => []];
            $data['recentPriceLogs'] = [];
            $data['volatileOptions'] = [];
        }

        $data['dailyTrend'] = $dailyTrend;

        return $data;
    }

    public function gudang(Request $request): InertiaResponse
    {
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);
        $selectedCustomerId = isset($validated['customer_id']) ? (int) $validated['customer_id'] : null;

        $today = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $todayDate = $today->toDateString();
        $tomorrowDate = $today->copy()->addDay()->toDateString();

        $fulfillmentQueue = SupplyOrder::query()
            ->with('customer:id,name,city')
            ->withCount('items')
            ->whereIn('status', ['confirmed', 'preparing'])
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->limit(25)
            ->get()
            ->map(static fn (SupplyOrder $o): array => [
                'id' => $o->id,
                'customer_id' => $o->customer_id,
                'order_number' => $o->order_number,
                'external_po_number' => $o->external_po_number,
                'nota_number' => $o->nota_number,
                'nota_category' => $o->nota_category,
                'customer_name' => $o->customer?->name ?? '-',
                'customer_city' => $o->customer?->city,
                'delivery_date' => $o->delivery_date->toDateString(),
                'status' => $o->status,
                'items_count' => (int) $o->items_count,
                'shopping_url' => route('shopping-list.index', ['customer_id' => $o->customer_id, 'order_id' => $o->id]),
            ])
            ->values()
            ->all();

        $queueCounts = SupplyOrder::query()
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->selectRaw(
                "SUM(CASE WHEN status IN ('confirmed', 'preparing') THEN 1 ELSE 0 END) AS ready_to_fulfill,
                SUM(CASE WHEN status IN ('confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ? THEN 1 ELSE 0 END) AS shopping_today_count,
                SUM(CASE WHEN status IN ('confirmed', 'preparing') AND delivery_date < ? THEN 1 ELSE 0 END) AS overdue_fulfillment_count",
                [$todayDate, $tomorrowDate, $todayDate],
            )
            ->first();

        $deliveredToday = SupplyOrder::query()
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->where('status', 'delivered')
            ->realizedInPeriod($todayDate, $todayDate)
            ->count();

        $pendingReceiptCount = MaterialReceipt::query()->pendingConfirmation()->count();

        $pendingReceipts = MaterialReceipt::query()
            ->with(['purchaseOrder:id,order_number,vendor_id', 'purchaseOrder.vendor:id,name', 'supplier:id,name'])
            ->pendingConfirmation()
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(static fn (MaterialReceipt $rc): array => [
                'id' => $rc->id,
                'receipt_number' => $rc->receipt_number,
                'po_number' => $rc->resolvedPoNumber(),
                'supplier_name' => $rc->resolvedSupplierName() ?? 'Pembelian Pasar Langsung',
                'receipt_date' => $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-',
            ])
            ->values()
            ->all();

        $lowStockItems = Ingredient::query()
            ->active()
            ->lowStock()
            ->orderByRaw('CASE WHEN minimum_stock > 0 THEN (current_stock * 1.0) / minimum_stock ELSE 0 END ASC')
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'unit', 'current_stock', 'minimum_stock'])
            ->map(static fn (Ingredient $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'current_stock' => (float) $item->current_stock,
                'minimum_stock' => (float) $item->minimum_stock,
            ])
            ->values()
            ->all();

        $lowStockCount = Ingredient::query()->active()->lowStock()->count();

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        return Inertia::render('Dashboards/PtMasGudang', [
            'today' => $todayDate,
            'todayFormatted' => $today->locale('id')->translatedFormat('d M Y'),
            'customers' => $customers,
            'selectedCustomerId' => $selectedCustomerId !== null ? (string) $selectedCustomerId : '',
            'stats' => [
                'ready_to_fulfill' => (int) ($queueCounts?->ready_to_fulfill ?? 0),
                'shopping_today_count' => (int) ($queueCounts?->shopping_today_count ?? 0),
                'overdue_fulfillment_count' => (int) ($queueCounts?->overdue_fulfillment_count ?? 0),
                'delivered_today' => $deliveredToday,
                'pending_receipts' => $pendingReceiptCount,
                'low_stock_count' => $lowStockCount,
            ],
            'fulfillmentQueue' => $fulfillmentQueue,
            'pendingReceipts' => $pendingReceipts,
            'lowStockItems' => $lowStockItems,
        ]);
    }
}
