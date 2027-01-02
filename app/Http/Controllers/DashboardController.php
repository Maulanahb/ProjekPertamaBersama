<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\ActionQueueService;
use App\Services\PtMas\BiFinanceService;
use App\Services\PtMas\DailySnapshotService;
use App\Services\PtMas\MarginAnalyticsService;
use App\Services\PtMas\OrderFunnelService;
use App\Services\PtMas\UnitNormalizer;
use App\Services\UnitConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
        OrderFunnelService $funnel,
        BiFinanceService $biFinance,
        ActionQueueService $actionQueue,
    ): InertiaResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validate([
            'period' => ['nullable', 'string'],
            'comparison_customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);
        $period = is_string($validated['period'] ?? null) ? $validated['period'] : null;
        $selectedCustomerId = isset($validated['customer_id']) ? (int) $validated['customer_id'] : null;
        $hasComparisonParam = array_key_exists('comparison_customer_id', $validated);
        $comparisonCustomerId = $hasComparisonParam
            ? ($validated['comparison_customer_id'] !== null ? (int) $validated['comparison_customer_id'] : null)
            : $selectedCustomerId;

        return Inertia::render(
            'Dashboards/PtMasAdmin',
            $this->buildAdminPayload(
                user: $user,
                period: $period,
                selectedCustomerId: $selectedCustomerId,
                analytics: $analytics,
                snapshots: $snapshots,
                comparisonCustomerId: $comparisonCustomerId,
                useExplicitComparisonCustomer: $hasComparisonParam,
                analyticsMode: $request->routeIs('admin.analytics', 'admin.margin.index'),
                funnel: $funnel,
                biFinance: $biFinance,
                actionQueue: $actionQueue,
            ),
        );
    }

    /**
     * Susun payload terpadu untuk /admin/dashboard, /admin/analytics, dan /admin/margin
     * agar metrik hero, BI finance, action queue, funnel PO, tren harian, antrean aktif,
     * dan pembatasan peran tetap satu sumber kebenaran.
     *
     * @return array<string, mixed>
     */
    public function buildAdminPayload(
        User $user,
        ?string $period,
        ?int $selectedCustomerId,
        MarginAnalyticsService $analytics,
        DailySnapshotService $snapshots,
        ?int $comparisonCustomerId = null,
        bool $useExplicitComparisonCustomer = false,
        bool $analyticsMode = false,
        ?OrderFunnelService $funnel = null,
        ?BiFinanceService $biFinance = null,
        ?ActionQueueService $actionQueue = null,
    ): array {
        $canViewProfit = $user->canViewProfitAndMargin();
        $resolvedComparisonCustomerId = $useExplicitComparisonCustomer
            ? $comparisonCustomerId
            : $selectedCustomerId;

        $funnel ??= app(OrderFunnelService::class);
        $biFinance ??= app(BiFinanceService::class);
        $actionQueue ??= app(ActionQueueService::class);

        $summaryBundle = $analytics->summaryWithContext(
            $period,
            $resolvedComparisonCustomerId,
            includeProfit: $canViewProfit,
            scopeCustomerId: $selectedCustomerId,
            includeRevisions: $analyticsMode,
            scopeHospitalReport: $analyticsMode,
        );
        $data = $summaryBundle['props'];
        $context = $summaryBundle['context'];
        $resolvedPeriod = (string) ($data['period'] ?? now((string) config('app.timezone', 'Asia/Jakarta'))->format('Y-m'));

        $dailyTrend = $snapshots->dailyTrendForPeriod(
            $resolvedPeriod,
            $selectedCustomerId,
            includeProfit: $canViewProfit,
            prefetchedOrders: $context['orders'],
            prefetchedExpenses: $canViewProfit ? $context['expenses'] : null,
        );

        $finance = $biFinance->buildForDashboard(
            $resolvedPeriod,
            $selectedCustomerId,
            canViewProfit: $canViewProfit,
            currentPeriodOrders: $context['orders'],
            relevantFinalInvoices: $context['final_invoices'],
            now: $context['now'],
        );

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

        $heroMetrics = $finance['heroMetrics'];
        $heroMetrics['pending_intakes_count'] = (int) ($data['summary']['pending_intakes'] ?? 0);
        $heroMetrics['unbilled_notas_count'] = (int) ($data['summary']['unbilled_notas'] ?? 0);

        if (! $analyticsMode && $selectedCustomerId !== null) {
            $data['summary']['total_revenue'] = $heroMetrics['revenue'];
        }

        $data['canViewProfit'] = $canViewProfit;
        $data['selectedCustomerId'] = $selectedCustomerId;
        $data['activeOrders'] = $activeOrders;
        $data['heroMetrics'] = $heroMetrics;
        $data['biFinance'] = $finance['biFinance'];
        $data['kpiBreakdowns'] = $finance['kpiBreakdowns'];

        $incompleteLinesCount = $canViewProfit
            ? (int) ($finance['biFinance']['incomplete_lines_count'] ?? 0)
            : 0;
        $data['actionQueue'] = $actionQueue->forAdminDashboard(
            reviewQueue: $data['reviewQueue'] ?? [],
            activeOrders: $activeOrders,
            finalInvoices: $context['final_invoices'],
            selectedCustomerId: $selectedCustomerId,
            period: $resolvedPeriod,
            today: (string) ($data['today'] ?? today()->toDateString()),
            canViewProfit: $canViewProfit,
            canAccessWarehouse: $user->canAccessWarehouse(),
            unbilledNotas: (int) ($data['summary']['unbilled_notas'] ?? 0),
            incompleteLinesCount: $incompleteLinesCount,
        );

        if (! $canViewProfit) {
            unset($data['kpiBreakdowns']['profit']);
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
                    'revenue' => round((float) ($row['revenue'] ?? $row['total_revenue'] ?? 0), 2),
                    'total_revenue' => round((float) ($row['revenue'] ?? $row['total_revenue'] ?? 0), 2),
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
        $data['analyticsMode'] = $analyticsMode;
        $data['biFunnel'] = $funnel->forPeriod($resolvedPeriod, $selectedCustomerId);

        if ($canViewProfit && $selectedCustomerId === null) {
            $targets = DB::table('monthly_targets')->where('period', $resolvedPeriod)->first();
            $data['monthlyTargets'] = [
                'revenue' => isset($targets->revenue) ? (float) $targets->revenue : null,
                'margin_percent' => isset($targets->margin_percent) ? (float) $targets->margin_percent : null,
                'cash_in' => isset($targets->cash_in) ? (float) $targets->cash_in : null,
            ];
        }

        return $data;
    }

    public function gudang(Request $request, ActionQueueService $actionQueue): InertiaResponse
    {
        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);
        $selectedCustomerId = isset($validated['customer_id']) ? (int) $validated['customer_id'] : null;

        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::now($tz);
        $todayDate = $today->toDateString();
        $tomorrowDate = $today->copy()->addDay()->toDateString();
        $monthStart = $today->copy()->startOfMonth()->toDateString();
        $monthEnd = $today->copy()->endOfMonth()->toDateString();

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

        $poShortfalls = $this->computePoShortfalls($selectedCustomerId, $todayDate);

        $deliveredMonthOrders = SupplyOrder::query()
            ->where('status', 'delivered')
            ->realizedInPeriod($monthStart, $monthEnd)
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->get(['id', 'delivery_date', 'delivered_at']);

        $totalDelivered = $deliveredMonthOrders->count();
        $onTimeCount = 0;
        $lateCount = 0;
        $deliveredOrderIds = [];

        foreach ($deliveredMonthOrders as $deliveredOrder) {
            $deliveredOrderIds[] = $deliveredOrder->id;
            $realizedDate = $deliveredOrder->delivered_at
                ? $deliveredOrder->delivered_at->copy()->timezone($tz)->toDateString()
                : $deliveredOrder->delivery_date->toDateString();
            if ($realizedDate <= $deliveredOrder->delivery_date->toDateString()) {
                $onTimeCount++;
            } else {
                $lateCount++;
            }
        }

        $exactCount = 0;
        $shortCount = 0;
        $overCount = 0;
        $totalLines = 0;

        if ($deliveredOrderIds !== []) {
            $deliveredLines = SupplyOrderItem::query()
                ->whereIn('supply_order_id', $deliveredOrderIds)
                ->get(['quantity', 'delivered_quantity']);

            foreach ($deliveredLines as $line) {
                if ($line->delivered_quantity === null) {
                    continue;
                }
                $totalLines++;
                $ordered = (float) $line->quantity;
                $delivered = (float) $line->delivered_quantity;
                if ($delivered < $ordered - 0.001) {
                    $shortCount++;
                } elseif ($delivered > $ordered + 0.001) {
                    $overCount++;
                } else {
                    $exactCount++;
                }
            }
        }

        $deliveryQuality = [
            'period_label' => $today->copy()->locale('id')->translatedFormat('M Y'),
            'total_delivered' => $totalDelivered,
            'on_time_count' => $onTimeCount,
            'late_count' => $lateCount,
            'on_time_rate_pct' => $totalDelivered > 0 ? round(($onTimeCount / $totalDelivered) * 100, 1) : null,
            'total_lines' => $totalLines,
            'exact_count' => $exactCount,
            'short_count' => $shortCount,
            'over_count' => $overCount,
            'exact_rate_pct' => $totalLines > 0 ? round(($exactCount / $totalLines) * 100, 1) : null,
        ];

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
            'actionQueue' => $actionQueue->forGudangDashboard(
                fulfillmentQueue: $fulfillmentQueue,
                lowStockItems: $lowStockItems,
                pendingReceipts: $pendingReceipts,
                today: $todayDate,
                selectedCustomerId: $selectedCustomerId,
                poShortfalls: $poShortfalls,
            ),
            'poShortfalls' => $poShortfalls,
            'deliveryQuality' => $deliveryQuality,
            'fulfillmentQueue' => $fulfillmentQueue,
            'pendingReceipts' => $pendingReceipts,
            'lowStockItems' => $lowStockItems,
        ]);
    }

    /**
     * Hitung agregat kekurangan stok bahan baku terhadap PO aktif yang jatuh tempo hari ini atau terlambat.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     unit: string,
     *     available: float,
     *     needed: float,
     *     shortfall: float,
     *     order_count: int,
     *     order_url: string
     * }>
     */
    private function computePoShortfalls(?int $selectedCustomerId, string $todayDate): array
    {
        $converter = app(UnitConverter::class);
        $activeDueOrders = SupplyOrder::query()
            ->with(['items.ingredient:id,name,unit,current_stock,is_active'])
            ->whereIn('status', ['confirmed', 'preparing'])
            ->whereDate('delivery_date', '<=', $todayDate)
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get(['id', 'customer_id', 'delivery_date']);

        /** @var array<int, array{id: int, name: string, unit: string, available: float, needed: float, order_ids: array<int, bool>, first_customer_id: ?int, first_order_id: int}> $byIngredient */
        $byIngredient = [];

        foreach ($activeDueOrders as $order) {
            foreach ($order->items as $item) {
                $ingredient = $item->ingredient;
                if (! $ingredient instanceof Ingredient || ! $ingredient->is_active) {
                    continue;
                }

                $qty = (float) $item->quantity;
                if ($qty <= 0.0001) {
                    continue;
                }

                $converted = $converter->convert($qty, (string) $item->unit, (string) $ingredient->unit);
                if ($converted === null) {
                    if (UnitNormalizer::normalize((string) $item->unit) !== UnitNormalizer::normalize((string) $ingredient->unit)) {
                        continue;
                    }
                    $converted = $qty;
                }

                $ingId = (int) $ingredient->id;
                if (! isset($byIngredient[$ingId])) {
                    $byIngredient[$ingId] = [
                        'id' => $ingId,
                        'name' => (string) $ingredient->name,
                        'unit' => (string) $ingredient->unit,
                        'available' => max(0.0, round((float) $ingredient->current_stock, 3)),
                        'needed' => 0.0,
                        'order_ids' => [],
                        'first_customer_id' => $order->customer_id,
                        'first_order_id' => (int) $order->id,
                    ];
                }

                $byIngredient[$ingId]['needed'] = round($byIngredient[$ingId]['needed'] + $converted, 3);
                $byIngredient[$ingId]['order_ids'][(int) $order->id] = true;
            }
        }

        $shortfalls = [];
        foreach ($byIngredient as $entry) {
            $shortfall = round($entry['needed'] - $entry['available'], 3);
            if ($shortfall <= 0.001) {
                continue;
            }
            $shortfalls[] = [
                'id' => $entry['id'],
                'name' => $entry['name'],
                'unit' => $entry['unit'],
                'available' => $entry['available'],
                'needed' => $entry['needed'],
                'shortfall' => $shortfall,
                'order_count' => count($entry['order_ids']),
                'order_url' => route('shopping-list.index', array_filter([
                    'customer_id' => $entry['first_customer_id'],
                    'order_id' => $entry['first_order_id'],
                ])),
            ];
        }

        usort($shortfalls, static fn (array $a, array $b): int => [$b['shortfall'], strtolower($a['name'])] <=> [$a['shortfall'], strtolower($b['name'])]);

        return array_slice($shortfalls, 0, 15);
    }
}
