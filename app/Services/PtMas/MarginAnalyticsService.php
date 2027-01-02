<?php

namespace App\Services\PtMas;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\MarketPriceNote;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Services\UnitConverter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MarginAnalyticsService
{
    /** @var array<string, int> */
    private const RISK_ORDER = [
        'loss' => 0,
        'zero_sell_price' => 1,
        'zero_margin' => 2,
        'alert' => 3,
        'caution' => 4,
        'unit_mismatch' => 5,
        'missing_sell_price' => 6,
        'missing_buy_data' => 7,
        'ambiguous_price' => 8,
        'safe' => 9,
    ];

    /**
     * Susun ringkasan omzet kontrak, HPP, biaya operasional, rekonsiliasi waktu,
     * laporan 3 tingkat (Usaha, RS, Barang), riwayat & indikator risiko harga beli, serta 4 grafik BI.
     *
     * @return array<string, mixed>
     */
    public function summary(?string $period = null, ?int $comparisonCustomerId = null): array
    {
        return $this->summaryWithContext($period, $comparisonCustomerId, includeProfit: true)['props'];
    }

    /**
     * Susun ringkasan beserta konteks model yang sudah dimuat agar tren harian & BI keuangan
     * dapat berbagi data tanpa mengulang kueri DB.
     *
     * @return array{
     *     props: array<string, mixed>,
     *     context: array{
     *         orders: Collection<int, SupplyOrder>,
     *         expenses: Collection<int, OperationalExpense>,
     *         final_invoices: Collection<int, MonthlyInvoice>,
     *         now: Carbon,
     *     }
     * }
     */
    public function summaryWithContext(
        ?string $period = null,
        ?int $comparisonCustomerId = null,
        bool $includeProfit = true,
        ?int $scopeCustomerId = null,
        bool $includeRevisions = true,
        bool $scopeHospitalReport = true,
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $nowTz = now($tz);
        $todayTz = $nowTz->toDateString();
        $tomorrowTz = $nowTz->copy()->addDay()->toDateString();

        $resolvedPeriod = ($period && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period))
            ? $period
            : $nowTz->format('Y-m');

        $periodDate = Carbon::createFromFormat('!Y-m', $resolvedPeriod, $tz)->startOfMonth();
        $start = $periodDate->copy()->startOfMonth()->toDateString();
        $end = $periodDate->copy()->endOfMonth()->toDateString();
        $endExclusive = $periodDate->copy()->addMonth()->startOfMonth()->toDateString();
        $previousMonthStart = $periodDate->copy()->subMonth()->startOfMonth()->toDateString();
        $previousMonthEnd = $periodDate->copy()->subMonth()->endOfMonth()->toDateString();
        $invoicePaidWindowStart = min($previousMonthStart, min($todayTz, $previousMonthEnd));
        $activePriceAsOf = min($todayTz, $end);

        $activeCustomers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        $selectedCustomerId = ($scopeCustomerId !== null && $activeCustomers->contains('id', $scopeCustomerId))
            ? $scopeCustomerId
            : null;

        $ordersQuery = SupplyOrder::query()
            ->select('supply_orders.*')
            ->addSelect([
                'mi.id as final_invoice_id',
                'mi.adjustment_amount as final_invoice_adjustment',
            ])
            ->leftJoin('monthly_invoices as mi', static function (JoinClause $join) use ($resolvedPeriod): void {
                $join->on('mi.id', '=', 'supply_orders.monthly_invoice_id')
                    ->on('mi.customer_id', '=', 'supply_orders.customer_id')
                    ->where('mi.billing_period', '=', $resolvedPeriod)
                    ->whereIn('mi.status', MonthlyInvoice::FINAL_STATUSES);
            })
            ->with(['customer:id,name,city', 'items'])
            ->where('supply_orders.status', 'delivered')
            ->realizedInPeriod($start, $end);

        if ($selectedCustomerId !== null && $scopeHospitalReport) {
            $ordersQuery->where('supply_orders.customer_id', $selectedCustomerId);
        }

        $orders = $ordersQuery
            ->orderBy('supply_orders.delivery_date')
            ->orderBy('supply_orders.id')
            ->get();

        $orderStats = SupplyOrder::query()
            ->when($selectedCustomerId !== null, fn ($query) => $query->where('customer_id', $selectedCustomerId))
            ->selectRaw(
                "SUM(CASE WHEN status IN ('pending', 'confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ? THEN 1 ELSE 0 END) AS pipeline_order_count,
                COALESCE(SUM(CASE WHEN status IN ('pending', 'confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ? THEN total_sell_amount ELSE 0 END), 0) AS pipeline_revenue,
                SUM(CASE WHEN status IN ('confirmed', 'preparing') AND delivery_date < ? THEN 1 ELSE 0 END) AS overdue_orders_count,
                SUM(CASE WHEN status IN ('confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ? THEN 1 ELSE 0 END) AS today_shopping_orders_count,
                SUM(CASE WHEN status IN ('confirmed', 'preparing') THEN 1 ELSE 0 END) AS active_fulfillment_count",
                [$start, $endExclusive, $start, $endExclusive, $todayTz, $todayTz, $tomorrowTz]
            )
            ->selectSub(
                SupplyOrder::query()->readyForBilling($start, $end)
                    ->when($selectedCustomerId !== null, fn ($query) => $query->where('customer_id', $selectedCustomerId))
                    ->selectRaw('COUNT(*)'),
                'unbilled_notas'
            )
            ->first();

        $pipelineOrderCount = (int) ($orderStats?->pipeline_order_count ?? 0);
        $pipelineRevenue = round((float) ($orderStats?->pipeline_revenue ?? 0), 2);
        $overdueOrdersCount = (int) ($orderStats?->overdue_orders_count ?? 0);
        $todayShoppingOrdersCount = (int) ($orderStats?->today_shopping_orders_count ?? 0);
        $activeFulfillmentCount = (int) ($orderStats?->active_fulfillment_count ?? 0);
        $unbilledNotas = (int) ($orderStats?->unbilled_notas ?? 0);

        $expenses = $includeProfit
            ? OperationalExpense::query()
                ->leftJoin('users as u', 'u.id', '=', 'operational_expenses.created_by')
                ->select(['operational_expenses.*', 'u.name as creator_name'])
                ->where('operational_expenses.expense_date', '>=', $start)
                ->where('operational_expenses.expense_date', '<', $endExclusive)
                ->latest('operational_expenses.expense_date')
                ->latest('operational_expenses.id')
                ->get()
            : collect();

        $totalExpenses = $includeProfit ? round((float) $expenses->sum('amount'), 2) : 0.0;
        $expensesByCategory = $includeProfit
            ? $expenses
                ->groupBy('category')
                ->map(static fn (Collection $group, string $cat): array => [
                    'category' => $cat,
                    'count' => $group->count(),
                    'total' => round((float) $group->sum('amount'), 2),
                ])
                ->values()
                ->all()
            : [];

        $comparisonCustomer = $comparisonCustomerId !== null
            ? ($activeCustomers->firstWhere('id', $comparisonCustomerId) ?? Customer::query()->find($comparisonCustomerId, ['id', 'name']))
            : null;
        $resolvedComparisonCustomerId = $comparisonCustomer?->id;

        $activePricePeriod = null;
        $comparisonSource = 'unavailable';
        $isComparisonFallback = false;

        if ($resolvedComparisonCustomerId !== null) {
            $activePricePeriod = DB::table('price_periods')
                ->whereNotNull('published_at')
                ->where('customer_id', $resolvedComparisonCustomerId)
                ->where('starts_on', '<=', $activePriceAsOf)
                ->orderByDesc('starts_on')
                ->orderByDesc('id')
                ->first(['id', 'starts_on', 'ends_on', 'prices']);

            if ($activePricePeriod !== null) {
                $comparisonSource = 'customer';
            } else {
                $activePricePeriod = DB::table('price_periods')
                    ->whereNotNull('published_at')
                    ->whereNull('customer_id')
                    ->where('starts_on', '<=', $activePriceAsOf)
                    ->orderByDesc('starts_on')
                    ->orderByDesc('id')
                    ->first(['id', 'starts_on', 'ends_on', 'prices']);
                if ($activePricePeriod !== null) {
                    $comparisonSource = 'global';
                    $isComparisonFallback = true;
                }
            }
        } else {
            $activePricePeriod = DB::table('price_periods')
                ->whereNotNull('published_at')
                ->whereNull('customer_id')
                ->where('starts_on', '<=', $activePriceAsOf)
                ->orderByDesc('starts_on')
                ->orderByDesc('id')
                ->first(['id', 'starts_on', 'ends_on', 'prices']);
            if ($activePricePeriod !== null) {
                $comparisonSource = 'global';
            }
        }

        $prices = $activePricePeriod
            ? json_decode((string) $activePricePeriod->prices, true, 512, JSON_THROW_ON_ERROR)
            : [];
        $activePricePeriodLabel = $activePricePeriod
            ? "{$activePricePeriod->starts_on} s.d. {$activePricePeriod->ends_on}"
            : null;

        $comparisonCustomers = $activeCustomers
            ->map(static fn (Customer $c): array => ['id' => (int) $c->id, 'name' => $c->name])
            ->values()
            ->all();

        $activeCustomersCount = count($comparisonCustomers);
        $transactingCustomersCount = $orders->pluck('customer_id')->filter()->unique()->count();

        $needsReviewIntakes = OrderIntake::query()
            ->leftJoin('customers as oi_c', static function (JoinClause $join): void {
                $join->on('oi_c.id', '=', 'order_intakes.customer_id')
                    ->whereNull('oi_c.deleted_at');
            })
            ->where('order_intakes.status', 'needs_review')
            ->when($scopeCustomerId !== null, fn ($query) => $query->where('order_intakes.customer_id', $scopeCustomerId))
            ->get([
                'order_intakes.id',
                'order_intakes.customer_id',
                'order_intakes.external_po_number',
                'order_intakes.nota_category',
                'order_intakes.delivery_date',
                'order_intakes.submitted_at',
                'order_intakes.parsed_payload',
                'order_intakes.created_at',
                'oi_c.name as joined_customer_name',
            ]);

        $queueEntries = $needsReviewIntakes->map(static function (OrderIntake $intake) use ($nowTz, $todayTz, $tz): array {
            $isNew = $intake->isNewIntakeToday($nowTz);
            $deliveryDate = $intake->delivery_date?->toDateString();
            $priority = match (true) {
                $deliveryDate !== null && $deliveryDate < $todayTz => 0,
                $deliveryDate === $todayTz => 1,
                $isNew => 2,
                $deliveryDate !== null && $deliveryDate > $todayTz => 3,
                default => 4,
            };

            return [
                'priority' => $priority,
                'sort_date' => $deliveryDate ?? '9999-12-31',
                'id' => $intake->id,
                'po_number' => ($intake->parsed_payload['po_number'] ?? null)
                    ?: $intake->external_po_number
                    ?: sprintf('PO-%06d', $intake->id),
                'external_po_number' => $intake->external_po_number,
                'customer_name' => (string) ($intake->getAttribute('joined_customer_name') ?? '-'),
                'nota_category' => $intake->nota_category,
                'created_at' => $intake->created_at?->copy()->timezone($tz)->toIso8601String(),
                'delivery_date' => $deliveryDate,
                'is_new' => $isNew,
                'review_url' => route('order-intakes.review', $intake),
            ];
        });

        $newIntakesToday = $queueEntries->where('is_new', true)->count();
        $overdueIntakesCount = $queueEntries
            ->filter(static fn (array $entry): bool => $entry['delivery_date'] !== null && $entry['delivery_date'] < $todayTz)
            ->count();
        $todayIntakesCount = $queueEntries
            ->filter(static fn (array $entry): bool => $entry['delivery_date'] === $todayTz)
            ->count();
        $pendingIntakesCount = $queueEntries->count();
        $reviewQueue = $queueEntries
            ->sort(static fn (array $a, array $b): int => [$a['priority'], $a['sort_date'], $a['id']] <=> [$b['priority'], $b['sort_date'], $b['id']])
            ->take(10)
            ->map(static function (array $entry): array {
                unset($entry['priority'], $entry['sort_date']);

                return $entry;
            })
            ->values()
            ->all();

        $allConfirmedReceiptDetails = $includeProfit
            ? $this->loadConfirmedReceiptDetailsUpTo($endExclusive)
            : collect();
        $purchaseReceiptDetails = $includeProfit
            ? $allConfirmedReceiptDetails
                ->filter(fn (MaterialReceiptDetail $detail): bool => $this->detailEffectivePurchaseDate($detail) <= $end)
                ->values()
            : collect();
        $physicalReceiptDetails = $includeProfit
            ? $allConfirmedReceiptDetails
                ->filter(function (MaterialReceiptDetail $detail) use ($end): bool {
                    $receiptDate = $this->detailReceiptDate($detail);

                    return $detail->condition instanceof MaterialCondition
                        && $detail->condition->isAccepted()
                        && $receiptDate !== null
                        && $receiptDate <= $end;
                })
                ->values()
            : collect();

        $pricedPurchaseDetails = $includeProfit
            ? $purchaseReceiptDetails
                ->filter(static fn (MaterialReceiptDetail $detail): bool => $detail->unit_price !== null)
                ->values()
            : collect();
        $marketNotesUpToEnd = $includeProfit
            ? $this->loadActiveMarketPriceNotesUpTo($end)
            : [];

        $latestActivityByIngredient = [];
        if ($includeProfit) {
            foreach ($pricedPurchaseDetails as $detail) {
                $ingId = (int) $detail->ingredient_id;
                if ($ingId <= 0) {
                    continue;
                }
                $key = [
                    $this->detailEffectivePurchaseDate($detail),
                    $this->detailConfirmedAtIso($detail) ?? '',
                    (int) $detail->id,
                ];
                if (! isset($latestActivityByIngredient[$ingId]) || $key > $latestActivityByIngredient[$ingId]) {
                    $latestActivityByIngredient[$ingId] = $key;
                }
            }
            foreach ($marketNotesUpToEnd as $ingId => $notes) {
                $latestNote = $notes[array_key_last($notes)] ?? null;
                if ($latestNote === null) {
                    continue;
                }
                $key = [
                    (string) $latestNote['date'],
                    (string) $latestNote['recorded_at'],
                    (int) $latestNote['id'],
                ];
                if (! isset($latestActivityByIngredient[$ingId]) || $key > $latestActivityByIngredient[$ingId]) {
                    $latestActivityByIngredient[$ingId] = $key;
                }
            }
            arsort($latestActivityByIngredient);
        }

        $watchedIds = $includeProfit
            ? array_keys($latestActivityByIngredient)
            : [];

        $recentPriceLogRows = $includeProfit
            ? IngredientPriceLog::query()
                ->leftJoin('users as u', 'u.id', '=', 'ingredient_price_logs.changed_by')
                ->select(['ingredient_price_logs.*', 'u.name as changer_name'])
                ->latest('ingredient_price_logs.recorded_at')
                ->latest('ingredient_price_logs.id')
                ->limit(15)
                ->get()
            : collect();

        $referencedIngredientIds = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($item->ingredient_id !== null) {
                    $referencedIngredientIds[(int) $item->ingredient_id] = true;
                }
            }
        }
        foreach ($allConfirmedReceiptDetails as $detail) {
            if ($detail->ingredient_id !== null) {
                $referencedIngredientIds[(int) $detail->ingredient_id] = true;
            }
        }
        foreach (array_keys($prices) as $priceIngredientId) {
            $referencedIngredientIds[(int) $priceIngredientId] = true;
        }
        foreach ($watchedIds as $watchedId) {
            $referencedIngredientIds[(int) $watchedId] = true;
        }
        foreach (array_keys($marketNotesUpToEnd) as $noteIngredientId) {
            $referencedIngredientIds[(int) $noteIngredientId] = true;
        }
        foreach ($recentPriceLogRows as $logRow) {
            if ($logRow->ingredient_id !== null) {
                $referencedIngredientIds[(int) $logRow->ingredient_id] = true;
            }
        }
        $referencedIdsList = array_keys($referencedIngredientIds);

        $allIngredients = Ingredient::query()
            ->where(static function (Builder $q) use ($referencedIdsList): void {
                $q->where('is_active', true);
                if ($referencedIdsList !== []) {
                    $q->orWhereIn('id', $referencedIdsList);
                }
            })
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'standard_price', 'is_active']);
        $ingredientsById = $allIngredients->keyBy('id');

        $linkedInvoiceIds = $orders
            ->pluck('monthly_invoice_id')
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $finalInvoices = MonthlyInvoice::query()
            ->leftJoin('customers as inv_c', 'inv_c.id', '=', 'monthly_invoices.customer_id')
            ->select([
                'monthly_invoices.id',
                'monthly_invoices.invoice_number',
                'monthly_invoices.status',
                'monthly_invoices.billing_period',
                'monthly_invoices.period_start',
                'monthly_invoices.period_end',
                'monthly_invoices.customer_id',
                'monthly_invoices.adjustment_amount',
                'monthly_invoices.issue_date',
                'monthly_invoices.due_date',
                'monthly_invoices.paid_date',
                'monthly_invoices.paid_at',
                'monthly_invoices.paid_amount',
                'monthly_invoices.total_amount',
                'monthly_invoices.issued_at',
                'monthly_invoices.audit_trail',
                'inv_c.name as customer_name',
                'inv_c.city as customer_city',
            ])
            ->withExists(['supplyOrders as has_delivered_nota' => static function (Builder $query): void {
                $query->where('supply_orders.status', 'delivered')
                    ->whereColumn('supply_orders.customer_id', 'monthly_invoices.customer_id');
            }])
            ->when($selectedCustomerId !== null && $scopeHospitalReport, fn (Builder $q) => $q->where('monthly_invoices.customer_id', $selectedCustomerId))
            ->whereIn('monthly_invoices.status', MonthlyInvoice::FINAL_STATUSES)
            ->where(static function (Builder $query) use ($invoicePaidWindowStart, $endExclusive, $resolvedPeriod, $linkedInvoiceIds): void {
                $query->where(static function (Builder $paidInPeriod) use ($invoicePaidWindowStart, $endExclusive): void {
                    $paidInPeriod->where('monthly_invoices.status', MonthlyInvoice::STATUS_PAID)
                        ->where(static function (Builder $date) use ($invoicePaidWindowStart, $endExclusive): void {
                            $date->where(static function (Builder $byPaidDate) use ($invoicePaidWindowStart, $endExclusive): void {
                                $byPaidDate->whereNotNull('monthly_invoices.paid_date')
                                    ->where('monthly_invoices.paid_date', '>=', $invoicePaidWindowStart)
                                    ->where('monthly_invoices.paid_date', '<', $endExclusive);
                            })->orWhere(static function (Builder $fallback) use ($invoicePaidWindowStart, $endExclusive): void {
                                $fallback->whereNull('monthly_invoices.paid_date')
                                    ->where('monthly_invoices.paid_at', '>=', $invoicePaidWindowStart)
                                    ->where('monthly_invoices.paid_at', '<', $endExclusive);
                            });
                        });
                })->orWhere(static function (Builder $receivable) use ($endExclusive): void {
                    $receivable->where('monthly_invoices.issue_date', '<', $endExclusive)
                        ->where(static function (Builder $unpaidAtEnd) use ($endExclusive): void {
                            $unpaidAtEnd->whereIn('monthly_invoices.status', MonthlyInvoice::RECEIVABLE_STATUSES)
                                ->orWhere(static function (Builder $paidAfter) use ($endExclusive): void {
                                    $paidAfter->where('monthly_invoices.status', MonthlyInvoice::STATUS_PAID)
                                        ->where(static function (Builder $date) use ($endExclusive): void {
                                            $date->where(static function (Builder $byPaidDate) use ($endExclusive): void {
                                                $byPaidDate->whereNotNull('monthly_invoices.paid_date')
                                                    ->where('monthly_invoices.paid_date', '>=', $endExclusive);
                                            })->orWhere(static function (Builder $fallback) use ($endExclusive): void {
                                                $fallback->whereNull('monthly_invoices.paid_date')
                                                    ->where('monthly_invoices.paid_at', '>=', $endExclusive);
                                            });
                                        });
                                });
                        });
                })->orWhere(static function (Builder $unlinkedPeriod) use ($resolvedPeriod): void {
                    $unlinkedPeriod->where('monthly_invoices.billing_period', '=', $resolvedPeriod)
                        ->whereRaw('ABS(COALESCE(monthly_invoices.adjustment_amount, 0)) >= 0.01');
                });

                if ($linkedInvoiceIds !== []) {
                    $query->orWhereIntegerInRaw('monthly_invoices.id', $linkedInvoiceIds);
                }
            })
            ->orderBy('monthly_invoices.id')
            ->get()
            ->keyBy('id');

        $ownerReport = $this->buildOwnerReport($orders, $totalExpenses, $physicalReceiptDetails, $ingredientsById, $resolvedPeriod, $finalInvoices, $expensesByCategory);
        $business = $ownerReport['business'];
        $timeReconciliation = $this->buildTimeReconciliation(
            $resolvedPeriod,
            $start,
            $end,
            $endExclusive,
            (float) $business['total_revenue'],
            $orders->count(),
            $totalExpenses,
            $expenses->count(),
            $purchaseReceiptDetails,
            $finalInvoices,
        );
        $purchasePriceAnalytics = $includeProfit
            ? $this->buildPurchasePriceAnalytics(
                $start,
                $end,
                $activePriceAsOf,
                $activePricePeriodLabel,
                $prices,
                $orders,
                $purchaseReceiptDetails,
                $allIngredients,
                $marketNotesUpToEnd,
            )
            : null;

        $revenueByHospital = array_map(static fn (array $row): array => [
            'customer_id' => $row['customer_id'],
            'customer_name' => $row['customer_name'],
            'city' => $row['city'],
            'orders_count' => $row['orders_count'],
            'gross_revenue' => $row['gross_revenue'],
            'invoice_adjustment' => $row['invoice_adjustment'],
            'revenue' => $row['revenue'],
            'cogs' => $row['is_cost_complete'] ? (float) $row['estimated_cogs'] : null,
            'known_cogs' => (float) $row['known_cogs'],
            'margin' => $row['is_cost_complete'] ? (float) $row['estimated_gross_profit'] : null,
            'margin_pct' => ($row['is_cost_complete'] && $row['estimated_gross_margin_pct'] !== null)
                ? (float) $row['estimated_gross_margin_pct']
                : null,
            'is_cost_complete' => $row['is_cost_complete'],
        ], $ownerReport['by_hospital']);

        $watchedRank = array_flip($watchedIds);
        $watchedItems = $includeProfit
            ? $allIngredients
                ->filter(static fn (Ingredient $i): bool => isset($watchedRank[$i->id]))
                ->sortBy(static fn (Ingredient $i): int => $watchedRank[$i->id])
                ->values()
            : collect();

        $revenueByIngredient = [];
        foreach ($ownerReport['by_item'] as $itemRow) {
            if ($itemRow['ingredient_id'] !== null) {
                $ingId = (int) $itemRow['ingredient_id'];
                $revenueByIngredient[$ingId] = ($revenueByIngredient[$ingId] ?? 0.0) + (float) $itemRow['revenue'];
            }
        }

        $marketTrendAnalytics = $includeProfit
            ? $this->buildMarketTrendAnalytics(
                $watchedItems->all(),
                $prices,
                $pricedPurchaseDetails->groupBy('ingredient_id'),
                $start,
                $marketNotesUpToEnd,
                $revenueByIngredient,
            )
            : [];

        $priceComparisonChart = $includeProfit
            ? [
                'labels' => array_map(static fn (array $series): string => "{$series['name']} ({$series['unit']})", $marketTrendAnalytics),
                'sellPrices' => array_column($marketTrendAnalytics, 'contract_price'),
                'buyPrices' => array_column($marketTrendAnalytics, 'current_buy_price'),
                'sources' => array_column($marketTrendAnalytics, 'price_source_label'),
                'dates' => array_column($marketTrendAnalytics, 'latest_price_date'),
                'isCarryOver' => array_column($marketTrendAnalytics, 'is_carry_over'),
            ]
            : [];

        // BI #3: Top 8 Item Terlaris (dihitung terpisah per metrik sebelum dipotong top 8)
        $topItemsByMetric = $includeProfit
            ? $this->buildTopItemsByMetric($orders->all(), $ingredientsById)
            : ['revenue' => [], 'margin' => [], 'qty' => []];
        $topItems = $topItemsByMetric['revenue'];

        // BI #4: Analisis Rasio Retur, Revisi Pesanan & Akurasi Timbang Pengiriman
        $fulfillmentAnalytics = $this->buildFulfillmentReturnAnalytics(
            $orders->all(),
            $ingredientsById,
            $start,
            $endExclusive,
            $selectedCustomerId,
            $pipelineOrderCount,
            $includeRevisions,
        );

        $recentPriceLogs = $recentPriceLogRows
            ->map(static function (IngredientPriceLog $log) use ($ingredientsById): array {
                /** @var Ingredient|null $ing */
                $ing = $log->ingredient_id !== null ? $ingredientsById->get($log->ingredient_id) : null;

                return [
                    'id' => $log->id,
                    'ingredient_name' => $ing?->name ?? '-',
                    'unit' => $ing?->unit ?? '',
                    'price_type' => $log->price_type,
                    'old_price' => (float) $log->old_price,
                    'new_price' => (float) $log->new_price,
                    'delta' => round((float) $log->new_price - (float) $log->old_price, 2),
                    'changed_by' => (string) ($log->getAttribute('changer_name') ?: 'Sistem'),
                    'reason' => $log->reason ?? '-',
                    'recorded_at' => $log->recorded_at?->locale('id')->translatedFormat('d M Y H:i') ?? '-',
                ];
            })
            ->values()
            ->all();

        $expensesList = $expenses->map(static fn (OperationalExpense $e): array => [
            'id' => $e->id,
            'expense_date' => $e->expense_date->toDateString(),
            'category' => $e->category,
            'description' => $e->description,
            'amount' => (float) $e->amount,
            'created_by_name' => (string) ($e->getAttribute('creator_name') ?: 'Sistem'),
        ])->values()->all();

        $volatileOptions = $allIngredients
            ->filter(static fn (Ingredient $i): bool => (bool) $i->is_active)
            ->map(fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'standard_price' => (float) ($i->standard_price ?? 0),
                'selling_price' => $this->extractSellPrice($prices[$i->id] ?? null),
            ])
            ->values()
            ->all();

        $totalRevenue = (float) $business['total_revenue'];
        $grossProfit = $business['estimated_gross_profit'];
        $grossMarginPct = $business['estimated_gross_margin_pct'];
        $operatingProfit = $business['estimated_operating_profit'];
        $operatingMarginPct = $business['estimated_operating_margin_pct'];

        $props = [
            'period' => $resolvedPeriod,
            'today' => $todayTz,
            'selectedCustomerId' => $selectedCustomerId,
            'customers' => $activeCustomers->map(static fn (Customer $c): array => [
                'id' => (int) $c->id,
                'name' => $c->name,
                'city' => $c->city,
            ])->values()->all(),
            'expensesByCategory' => $expensesByCategory,
            'summary' => [
                'gross_revenue' => (float) $business['gross_revenue'],
                'invoice_adjustment' => (float) $business['invoice_adjustment'],
                'total_revenue' => $totalRevenue,
                'total_cogs' => $business['is_cost_complete'] ? (float) $business['estimated_cogs'] : null,
                'known_cogs' => (float) $business['known_cogs'],
                'gross_profit' => $grossProfit,
                'gross_margin_pct' => $grossMarginPct,
                'total_expenses' => $totalExpenses,
                'net_profit' => $operatingProfit,
                'net_margin_pct' => $operatingMarginPct,
                'operating_profit' => $operatingProfit,
                'operating_margin_pct' => $operatingMarginPct,
                'is_cost_complete' => (bool) $business['is_cost_complete'],
                'incomplete_lines_count' => (int) $business['incomplete_lines_count'],
                'incomplete_revenue' => (float) $business['incomplete_revenue'],
                'order_count' => $orders->count(),
                'active_customers_count' => $activeCustomersCount,
                'transacting_customers_count' => $transactingCustomersCount,
                'new_intakes_today' => $newIntakesToday,
                'overdue_intakes_count' => $overdueIntakesCount,
                'today_intakes_count' => $todayIntakesCount,
                'overdue_orders_count' => $overdueOrdersCount,
                'today_shopping_orders_count' => $todayShoppingOrdersCount,
                'active_fulfillment_count' => $activeFulfillmentCount,
                'pipeline_order_count' => $pipelineOrderCount,
                'pipeline_revenue' => $pipelineRevenue,
                'pending_intakes' => $pendingIntakesCount,
                'unbilled_notas' => $unbilledNotas,
                'cash_in_total' => $timeReconciliation['cash_in_total'],
                'cash_in_count' => $timeReconciliation['cash_in_count'],
                'period_end_receivables_total' => $timeReconciliation['period_end_receivables_total'],
                'period_end_receivables_count' => $timeReconciliation['period_end_receivables_count'],
                'period_purchases_total' => $timeReconciliation['period_purchases_total'],
                'period_purchases_count' => $timeReconciliation['period_purchases_count'],
                'purchases_missing_price_count' => $timeReconciliation['purchases_missing_price_count'],
                'purchases_fallback_receipt_date_count' => $timeReconciliation['purchases_fallback_receipt_date_count'],
            ],
            'contractComparison' => [
                'customer_id' => $comparisonCustomer?->id,
                'customer_name' => $comparisonCustomer?->name,
                'source' => $comparisonSource,
                'period_id' => $activePricePeriod !== null ? (int) $activePricePeriod->id : null,
                'starts_on' => $activePricePeriod?->starts_on,
                'ends_on' => $activePricePeriod?->ends_on,
                'as_of' => $activePriceAsOf,
                'is_fallback' => $isComparisonFallback,
            ],
            'comparisonCustomers' => $comparisonCustomers,
            'reviewQueue' => $reviewQueue,
            'timeReconciliation' => $timeReconciliation,
            'ownerReport' => $ownerReport,
            'purchasePriceAnalytics' => $purchasePriceAnalytics,
            'revenueByHospital' => $revenueByHospital,
            'priceComparisonChart' => $priceComparisonChart,
            'marketTrendAnalytics' => $marketTrendAnalytics,
            'topItems' => $topItems,
            'topItemsByMetric' => $topItemsByMetric,
            'fulfillmentAnalytics' => $fulfillmentAnalytics,
            'recentPriceLogs' => $recentPriceLogs,
            'expenses' => $expensesList,
            'volatileOptions' => $volatileOptions,
        ];

        return [
            'props' => $props,
            'context' => [
                'orders' => $orders,
                'expenses' => $expenses,
                'final_invoices' => $finalInvoices,
                'now' => $nowTz,
            ],
        ];
    }

    /**
     * Susun referensi harga beli terverifikasi (baca-saja) untuk bulan kalender sebelum tanggal mulai draf kontrak,
     * atau untuk rentang tanggal kustom inklusif bila referenceStart & referenceEnd diisi.
     *
     * @param  list<int>  $ingredientIds
     * @return array<string, mixed>
     */
    public function purchasePriceReferenceForPreviousMonth(
        string $draftStartsOn,
        array $ingredientIds,
        ?string $referenceStart = null,
        ?string $referenceEnd = null,
    ): array {
        $uniqueIds = array_values(array_unique(array_map('intval', $ingredientIds)));
        $isCustomRange = $referenceStart !== null && $referenceEnd !== null;

        if ($isCustomRange) {
            $startDate = Carbon::createFromFormat('!Y-m-d', $referenceStart);
            $endDate = Carbon::createFromFormat('!Y-m-d', $referenceEnd);
            $refMonth = $startDate->copy()->startOfMonth();
            $start = $startDate->toDateString();
            $end = $endDate->toDateString();
            $endExclusive = $endDate->copy()->addDay()->toDateString();
            $referencePeriodLabel = $start === $end
                ? $startDate->copy()->locale('id')->translatedFormat('j F Y')
                : $startDate->copy()->locale('id')->translatedFormat('j M Y').' – '.$endDate->copy()->locale('id')->translatedFormat('j M Y');
        } else {
            $refMonth = Carbon::createFromFormat('!Y-m-d', $draftStartsOn)->startOfMonth()->subMonth();
            $start = $refMonth->copy()->startOfMonth()->toDateString();
            $end = $refMonth->copy()->endOfMonth()->toDateString();
            $endExclusive = $refMonth->copy()->addMonth()->startOfMonth()->toDateString();
            $referencePeriodLabel = $refMonth->copy()->locale('id')->translatedFormat('F Y');
        }

        $referencePeriod = $refMonth->format('Y-m');

        $ingredients = $uniqueIds === []
            ? collect()
            : Ingredient::query()
                ->where('is_active', true)
                ->whereIntegerInRaw('id', $uniqueIds)
                ->orderBy('name')
                ->get(['id', 'name', 'unit']);

        $resolvedIds = $ingredients->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
        $detailsByIngredient = [];

        if ($resolvedIds !== []) {
            $details = $this->loadConfirmedReceiptDetailsUpTo($endExclusive, $resolvedIds, $start);
            foreach ($details as $detail) {
                if ($detail->unit_price === null) {
                    continue;
                }
                $purchaseDate = $this->detailEffectivePurchaseDate($detail);
                if ($purchaseDate < $start || $purchaseDate > $end) {
                    continue;
                }
                $detailsByIngredient[(int) $detail->ingredient_id][] = $detail;
            }
        }

        $marketNotesByIngredient = $this->loadMarketPriceNotes($resolvedIds, $start, $end);
        $converter = app(UnitConverter::class);
        $items = [];

        foreach ($ingredients as $ingredient) {
            $ingId = (int) $ingredient->id;
            $targetUnit = (string) $ingredient->unit;
            $history = $this->summarizeIngredientPurchaseHistory(
                $detailsByIngredient[$ingId] ?? [],
                $targetUnit,
                $start,
                $end,
                $converter,
            );

            $items[] = [
                'ingredient_id' => $ingId,
                'name' => $ingredient->name,
                'unit' => $targetUnit,
                'min_buy_price' => $history['min_buy_price'],
                'max_buy_price' => $history['max_buy_price'],
                'weighted_avg_buy_price' => $history['weighted_avg_buy_price'],
                'period_transaction_count' => $history['period_transaction_count'],
                'comparable_lines_count' => $history['comparable_lines_count'],
                'incompatible_lines_count' => $history['incompatible_lines_count'],
                'same_day_order_ambiguous' => $history['same_day_order_ambiguous'],
                'same_day_order_note' => $history['same_day_order_note'],
                'multi_price_dates' => $history['multi_price_dates'],
                'daily_trend' => $history['daily_trend'],
                'transactions' => $history['transactions'],
                'market_notes' => $marketNotesByIngredient[$ingId] ?? [],
            ];
        }

        return [
            'draft_starts_on' => $draftStartsOn,
            'reference_period' => $referencePeriod,
            'reference_start' => $start,
            'reference_end' => $end,
            'reference_period_label' => $referencePeriodLabel,
            'is_read_only' => true,
            'items' => $items,
        ];
    }

    /**
     * Catatan harga pasar manual dalam rentang tanggal, terbaru lebih dahulu (termasuk riwayat koreksi).
     *
     * @param  list<int>  $ingredientIds
     * @return array<int, list<array{id: int, date: string, price: float, reason: string|null, changed_by: string, recorded_at: string, unit: string}>>
     */
    private function loadMarketPriceNotes(array $ingredientIds, string $start, string $end): array
    {
        if ($ingredientIds === []) {
            return [];
        }

        return MarketPriceNote::query()
            ->with('changer:id,name')
            ->whereIntegerInRaw('ingredient_id', $ingredientIds)
            ->whereBetween('date', [$start, $end])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('ingredient_id')
            ->map(static fn (Collection $notes): array => $notes->map->toAuditPayload()->all())
            ->all();
    }

    /**
     * Muat rincian penerimaan terkonfirmasi sampai akhir periode dalam satu kueri gabungan.
     *
     * @param  list<int>|null  $ingredientIds
     * @return Collection<int, MaterialReceiptDetail>
     */
    private function loadConfirmedReceiptDetailsUpTo(
        string $endExclusive,
        ?array $ingredientIds = null,
        ?string $start = null,
    ): Collection {
        if ($ingredientIds !== null && $ingredientIds === []) {
            return collect();
        }

        $query = MaterialReceiptDetail::query()
            ->select([
                'material_receipt_details.id',
                'material_receipt_details.material_receipt_id',
                'material_receipt_details.ingredient_id',
                'material_receipt_details.quantity',
                'material_receipt_details.unit',
                'material_receipt_details.unit_price',
                'material_receipt_details.condition',
                'mr.receipt_number as receipt_number',
                'mr.receipt_date as receipt_date',
                'mr.purchase_date as receipt_purchase_date',
                'mr.confirmed_at as receipt_confirmed_at',
                'mr.supplier_name_snapshot as receipt_supplier_name_snapshot',
                'direct_v.name as direct_supplier_name',
                'po.order_date as po_order_date',
                'po_v.name as po_vendor_name',
            ])
            ->join('material_receipts as mr', static function (JoinClause $join): void {
                $join->on('mr.id', '=', 'material_receipt_details.material_receipt_id')
                    ->whereNull('mr.deleted_at');
            })
            ->leftJoin('vendors as direct_v', static function (JoinClause $join): void {
                $join->on('direct_v.id', '=', 'mr.supplier_id')
                    ->whereNull('direct_v.deleted_at');
            })
            ->leftJoin('purchase_orders as po', static function (JoinClause $join): void {
                $join->on('po.id', '=', 'mr.purchase_order_id')
                    ->whereNull('po.deleted_at');
            })
            ->leftJoin('vendors as po_v', static function (JoinClause $join): void {
                $join->on('po_v.id', '=', 'po.vendor_id')
                    ->whereNull('po_v.deleted_at');
            })
            ->whereIn('mr.status', MaterialReceiptStatus::confirmedValues())
            ->where('material_receipt_details.quantity', '>', 0);

        if ($ingredientIds !== null) {
            $query->whereIntegerInRaw('material_receipt_details.ingredient_id', $ingredientIds);
        }

        if ($start !== null) {
            return $query
                ->where(static function (Builder $effectiveWindow) use ($start, $endExclusive): void {
                    $effectiveWindow
                        ->where(static function (Builder $byPurchase) use ($start, $endExclusive): void {
                            $byPurchase->whereNotNull('mr.purchase_date')
                                ->where('mr.purchase_date', '>=', $start)
                                ->where('mr.purchase_date', '<', $endExclusive);
                        })
                        ->orWhere(static function (Builder $byPo) use ($start, $endExclusive): void {
                            $byPo->whereNull('mr.purchase_date')
                                ->whereNotNull('po.order_date')
                                ->where('po.order_date', '>=', $start)
                                ->where('po.order_date', '<', $endExclusive);
                        })
                        ->orWhere(static function (Builder $byReceipt) use ($start, $endExclusive): void {
                            $byReceipt->whereNull('mr.purchase_date')
                                ->whereNull('po.order_date')
                                ->where('mr.receipt_date', '>=', $start)
                                ->where('mr.receipt_date', '<', $endExclusive);
                        });
                })
                ->get();
        }

        return $query
            ->where(static function (Builder $dateScope) use ($endExclusive): void {
                $dateScope
                    ->where('mr.receipt_date', '<', $endExclusive)
                    ->orWhere(static function (Builder $byPurchase) use ($endExclusive): void {
                        $byPurchase->whereNotNull('mr.purchase_date')
                            ->where('mr.purchase_date', '<', $endExclusive);
                    })
                    ->orWhere(static function (Builder $byPo) use ($endExclusive): void {
                        $byPo->whereNull('mr.purchase_date')
                            ->whereNotNull('po.order_date')
                            ->where('po.order_date', '<', $endExclusive);
                    });
            })
            ->get();
    }

    private function detailReceiptDate(MaterialReceiptDetail $detail): ?string
    {
        $raw = $detail->getAttribute('receipt_date');

        return $raw !== null && $raw !== '' ? Carbon::parse((string) $raw)->toDateString() : null;
    }

    private function detailEffectivePurchaseDate(MaterialReceiptDetail $detail): string
    {
        $purchaseDate = $detail->getAttribute('receipt_purchase_date');
        if ($purchaseDate !== null && $purchaseDate !== '') {
            return Carbon::parse((string) $purchaseDate)->toDateString();
        }

        $poOrderDate = $detail->getAttribute('po_order_date');
        if ($poOrderDate !== null && $poOrderDate !== '') {
            return Carbon::parse((string) $poOrderDate)->toDateString();
        }

        return $this->detailReceiptDate($detail) ?? Carbon::today()->toDateString();
    }

    private function detailUsesReceiptDateFallback(MaterialReceiptDetail $detail): bool
    {
        $purchaseDate = $detail->getAttribute('receipt_purchase_date');
        $poOrderDate = $detail->getAttribute('po_order_date');

        return ($purchaseDate === null || $purchaseDate === '')
            && ($poOrderDate === null || $poOrderDate === '');
    }

    private function detailSupplierName(MaterialReceiptDetail $detail): string
    {
        $snapshot = (string) ($detail->getAttribute('receipt_supplier_name_snapshot') ?? '');
        if ($snapshot !== '') {
            return $snapshot;
        }

        $direct = (string) ($detail->getAttribute('direct_supplier_name') ?? '');
        if ($direct !== '') {
            return $direct;
        }

        $poVendor = (string) ($detail->getAttribute('po_vendor_name') ?? '');
        if ($poVendor !== '') {
            return $poVendor;
        }

        return 'Pembelian Pasar Langsung';
    }

    private function isMarketNoteNewerThanReceipt(
        string $noteDate,
        ?string $noteRecordedAt,
        ?string $latestReceiptDate,
        ?string $latestReceiptConfirmedAt,
    ): bool {
        if ($latestReceiptDate === null || $noteDate > $latestReceiptDate) {
            return true;
        }
        if ($noteDate < $latestReceiptDate) {
            return false;
        }
        if ($noteRecordedAt === null || $noteRecordedAt === '' || $latestReceiptConfirmedAt === null || $latestReceiptConfirmedAt === '') {
            return false;
        }

        return Carbon::parse($noteRecordedAt)->getTimestamp() > Carbon::parse($latestReceiptConfirmedAt)->getTimestamp();
    }

    private function detailConfirmedAtIso(MaterialReceiptDetail $detail): ?string
    {
        $raw = $detail->getAttribute('receipt_confirmed_at');

        return $raw !== null && $raw !== '' ? Carbon::parse((string) $raw)->toIso8601String() : null;
    }

    private function extractSellPrice(mixed $sellRow): ?float
    {
        if (! is_array($sellRow) || ! isset($sellRow['price']) || ! is_numeric($sellRow['price'])) {
            return null;
        }

        return round((float) $sellRow['price'], 2);
    }

    /**
     * Klasifikasi risiko margin harga beli terhadap harga jual aktif (ambang PRD 15% / 10% / 0%)
     * memakai nilai mentah sebelum pembulatan agar batas ambang tidak meleset.
     *
     * @return array{code: string, label: string, variant: string, spread_rp: ?float, risk_margin_pct: ?float}
     */
    private function classifyPriceRisk(
        ?float $sellPrice,
        ?float $buyPrice,
        bool $hasBuyData = true,
        bool $comparable = true,
        bool $ambiguous = false,
    ): array {
        if ($ambiguous) {
            return [
                'code' => 'ambiguous_price',
                'label' => 'Urutan harga beli belum pasti',
                'variant' => 'warning',
                'spread_rp' => null,
                'risk_margin_pct' => null,
            ];
        }

        if ($sellPrice === null) {
            return [
                'code' => 'missing_sell_price',
                'label' => 'Harga jual belum tersedia',
                'variant' => 'info',
                'spread_rp' => null,
                'risk_margin_pct' => null,
            ];
        }

        if ($sellPrice <= 0.0001) {
            return [
                'code' => 'zero_sell_price',
                'label' => 'Harga jual nol',
                'variant' => 'warning',
                'spread_rp' => null,
                'risk_margin_pct' => null,
            ];
        }

        if (! $hasBuyData) {
            return [
                'code' => 'missing_buy_data',
                'label' => 'Belum ada data',
                'variant' => 'neutral',
                'spread_rp' => null,
                'risk_margin_pct' => null,
            ];
        }

        if (! $comparable) {
            return [
                'code' => 'unit_mismatch',
                'label' => 'Satuan tidak sebanding',
                'variant' => 'warning',
                'spread_rp' => null,
                'risk_margin_pct' => null,
            ];
        }

        if ($buyPrice === null) {
            return [
                'code' => 'missing_buy_data',
                'label' => 'Belum ada data',
                'variant' => 'neutral',
                'spread_rp' => null,
                'risk_margin_pct' => null,
            ];
        }

        $rawSpread = $sellPrice - $buyPrice;
        $rawMarginPct = ($rawSpread / $sellPrice) * 100;

        if ($rawSpread < -0.000001) {
            $code = 'loss';
            $label = 'Merugi';
            $variant = 'danger';
        } elseif (abs($rawSpread) <= 0.000001) {
            $code = 'zero_margin';
            $label = 'Waspada (Margin 0%)';
            $variant = 'warning';
        } elseif ($rawMarginPct < 10.0 - 1e-9) {
            $code = 'alert';
            $label = 'Waspada';
            $variant = 'danger';
        } elseif ($rawMarginPct < 15.0 - 1e-9) {
            $code = 'caution';
            $label = 'Perhatian';
            $variant = 'warning';
        } else {
            $code = 'safe';
            $label = 'Aman';
            $variant = 'success';
        }

        $spreadRp = round($rawSpread, 2);
        if (abs($spreadRp) < 0.000001) {
            $spreadRp = 0.0;
        }

        $riskMarginPct = round($rawMarginPct, 2);
        if (abs($riskMarginPct) < 0.000001) {
            $riskMarginPct = 0.0;
        }

        return [
            'code' => $code,
            'label' => $label,
            'variant' => $variant,
            'spread_rp' => $spreadRp,
            'risk_margin_pct' => $riskMarginPct,
        ];
    }

    /** @return array<string, mixed> */
    private function emptyHospital(int $customerId, string $customerName, ?string $customerCity): array
    {
        return [
            'customer_id' => $customerId,
            'customer_name' => $customerName,
            'city' => $customerCity ?? '-',
            'order_ids' => [],
            'revenue' => 0.0,
            'invoice_adjustment' => 0.0,
            'known_cogs' => 0.0,
            'incomplete_lines_count' => 0,
            'items' => [],
            'notas' => [],
            'invoice_corrections' => [],
        ];
    }

    /**
     * @param  Collection<int, SupplyOrder>  $orders
     * @param  Collection<int, MaterialReceiptDetail>  $confirmedReceiptDetails
     * @param  Collection<int, Ingredient>  $ingredientsById
     * @param  Collection<int, MonthlyInvoice>  $relevantFinalInvoices
     * @param  list<array{category: string, count: int, total: float}>  $expensesByCategory
     * @return array<string, mixed>
     */
    private function buildOwnerReport(
        Collection $orders,
        float $totalExpenses,
        Collection $confirmedReceiptDetails,
        Collection $ingredientsById,
        string $resolvedPeriod,
        Collection $relevantFinalInvoices,
        array $expensesByCategory = [],
    ): array {
        $sortedDetails = $confirmedReceiptDetails
            ->filter(static fn (MaterialReceiptDetail $detail): bool => $detail->condition instanceof MaterialCondition && $detail->condition->isAccepted())
            ->sortByDesc(function (MaterialReceiptDetail $detail): string {
                $date = $this->detailReceiptDate($detail) ?? '0000-01-01';
                $confirmed = $this->detailConfirmedAtIso($detail) ?? '';

                return "{$date}|{$confirmed}|".str_pad((string) $detail->material_receipt_id, 10, '0', STR_PAD_LEFT).'|'.str_pad((string) $detail->id, 10, '0', STR_PAD_LEFT);
            })
            ->values();

        $grossRevenue = 0.0;
        $totalInvoiceAdjustment = 0.0;
        $seenInvoiceIds = [];
        $invoiceDiscrepancyMap = [];
        $headerOnlyOrders = [];
        $knownCogs = 0.0;
        $incompleteLines = 0;
        $incompleteRevenue = 0.0;

        $hospitals = [];
        $items = [];
        $latestRealizationByIngredient = [];
        $latestRealizationByHospitalIngredient = [];
        $hospitalIngredientName = [];
        $orderLines = [];

        foreach ($orders as $order) {
            $customerId = (int) $order->customer_id;
            $customerName = $order->customer?->name ?? '-';
            $customerCity = $order->customer?->city ?? '-';
            $notaLabel = $order->nota_number ?? $order->order_number;
            $realizationDate = $order->realizationDate()->toDateString();
            $orderDate = $order->order_date->toDateString();
            $orderUrl = route('supply-orders.show', $order);
            $notaPdfUrl = $order->nota_number ? route('supply-orders.nota-pdf', $order) : null;
            $intakeUrl = $order->intake_id !== null ? route('order-intakes.review', $order->intake_id) : null;

            $hospitals[$customerId] ??= $this->emptyHospital($customerId, $customerName, $customerCity);

            if ($order->monthly_invoice_id !== null) {
                $linkedInvoice = $relevantFinalInvoices->get((int) $order->monthly_invoice_id);
                if ($linkedInvoice !== null) {
                    $periodMismatch = $linkedInvoice->isCustomPeriod()
                        ? $realizationDate < $linkedInvoice->period_start->toDateString() || $realizationDate > $linkedInvoice->period_end->toDateString()
                        : $linkedInvoice->billing_period !== $resolvedPeriod;
                    $customerMismatch = (int) $linkedInvoice->customer_id !== $customerId;
                    if ($periodMismatch || $customerMismatch) {
                        $discInvId = (int) $linkedInvoice->id;
                        if (! isset($invoiceDiscrepancyMap[$discInvId])) {
                            $invoiceDiscrepancyMap[$discInvId] = [
                                'invoice' => $linkedInvoice,
                                'period_mismatch' => false,
                                'customer_mismatch' => false,
                                'orders' => [],
                            ];
                        }
                        $invoiceDiscrepancyMap[$discInvId]['period_mismatch'] = $invoiceDiscrepancyMap[$discInvId]['period_mismatch'] || $periodMismatch;
                        $invoiceDiscrepancyMap[$discInvId]['customer_mismatch'] = $invoiceDiscrepancyMap[$discInvId]['customer_mismatch'] || $customerMismatch;
                        $invoiceDiscrepancyMap[$discInvId]['orders'][] = [
                            'order_id' => (int) $order->id,
                            'order_number' => (string) $order->order_number,
                            'nota_number' => $notaLabel,
                            'order_customer_id' => $customerId,
                            'order_customer_name' => $customerName,
                            'realization_date' => $realizationDate,
                            'order_url' => $orderUrl,
                        ];
                    }
                }
            }

            $finalInvoiceId = $order->getAttribute('final_invoice_id');
            if ($finalInvoiceId !== null) {
                $seenInvoiceIds[(int) $finalInvoiceId] = true;
            }

            $hospitals[$customerId]['order_ids'][$order->id] = true;
            $orderRevenue = 0.0;
            $orderKnownCogs = 0.0;
            $orderComplete = true;

            if ($order->items->isEmpty()) {
                $orderRevenue = round((float) $order->total_sell_amount, 2);
                $headerCost = round((float) $order->total_cost_amount, 2);
                $orderComplete = $orderRevenue <= 0.001 || $headerCost > 0.001;
                $orderKnownCogs = $orderComplete ? $headerCost : 0.0;

                $grossRevenue += $orderRevenue;
                $hospitals[$customerId]['revenue'] += $orderRevenue;

                if ($orderComplete) {
                    $knownCogs += $orderKnownCogs;
                    $hospitals[$customerId]['known_cogs'] += $orderKnownCogs;
                } else {
                    $incompleteLines++;
                    $incompleteRevenue += $orderRevenue;
                    $hospitals[$customerId]['incomplete_lines_count']++;
                }

                $headerOnlyOrders[] = [
                    'order_id' => (int) $order->id,
                    'order_number' => (string) $order->order_number,
                    'nota_number' => $notaLabel,
                    'customer_id' => $customerId,
                    'customer_name' => $customerName,
                    'realization_date' => $realizationDate,
                    'revenue' => $orderRevenue,
                    'estimated_cogs' => $orderComplete ? $orderKnownCogs : null,
                    'is_cost_complete' => $orderComplete,
                    'order_url' => $orderUrl,
                ];
            } else {
                foreach ($order->items as $item) {
                    /** @var SupplyOrderItem $item */
                    /** @var Ingredient|null $mappedIngredient */
                    $mappedIngredient = $item->ingredient_id !== null ? $ingredientsById->get($item->ingredient_id) : null;
                    $itemName = $mappedIngredient?->name ?? $item->raw_item_name;
                    $itemUnit = (string) $item->unit;
                    $itemKey = ($item->ingredient_id !== null ? 'id:'.$item->ingredient_id : 'raw:'.strtolower($itemName)).'|'.$itemUnit;
                    $effQty = round($item->effectiveQuantity(), 3);
                    $sell = round((float) $item->subtotal_sell, 2);
                    $isComplete = $item->hasCompleteCost();
                    $cost = $isComplete ? round((float) $item->subtotal_cost, 2) : null;

                    $grossRevenue += $sell;
                    $orderRevenue += $sell;
                    $hospitals[$customerId]['revenue'] += $sell;

                    if ($isComplete && $cost !== null) {
                        $knownCogs += $cost;
                        $orderKnownCogs += $cost;
                        $hospitals[$customerId]['known_cogs'] += $cost;
                    } else {
                        $orderComplete = false;
                        $incompleteLines++;
                        $incompleteRevenue += $sell;
                        $hospitals[$customerId]['incomplete_lines_count']++;
                    }

                    if (! isset($hospitals[$customerId]['items'][$itemKey])) {
                        $hospitals[$customerId]['items'][$itemKey] = [
                            'item_key' => $itemKey,
                            'ingredient_id' => $item->ingredient_id,
                            'name' => $itemName,
                            'unit' => $itemUnit,
                            'qty' => 0.0,
                            'revenue' => 0.0,
                            'known_cogs' => 0.0,
                            'incomplete_lines_count' => 0,
                        ];
                    }
                    $hospitals[$customerId]['items'][$itemKey]['qty'] += $effQty;
                    $hospitals[$customerId]['items'][$itemKey]['revenue'] += $sell;
                    if ($isComplete && $cost !== null) {
                        $hospitals[$customerId]['items'][$itemKey]['known_cogs'] += $cost;
                    } else {
                        $hospitals[$customerId]['items'][$itemKey]['incomplete_lines_count']++;
                    }

                    if (! isset($items[$itemKey])) {
                        $items[$itemKey] = [
                            'item_key' => $itemKey,
                            'ingredient_id' => $item->ingredient_id,
                            'name' => $itemName,
                            'unit' => $itemUnit,
                            'qty' => 0.0,
                            'order_ids' => [],
                            'revenue' => 0.0,
                            'known_cogs' => 0.0,
                            'incomplete_lines_count' => 0,
                            'hospitals' => [],
                            'notas' => [],
                        ];
                    }
                    $items[$itemKey]['qty'] += $effQty;
                    $items[$itemKey]['order_ids'][$order->id] = true;
                    $items[$itemKey]['revenue'] += $sell;
                    if ($isComplete && $cost !== null) {
                        $items[$itemKey]['known_cogs'] += $cost;
                    } else {
                        $items[$itemKey]['incomplete_lines_count']++;
                    }

                    if (! isset($items[$itemKey]['hospitals'][$customerId])) {
                        $items[$itemKey]['hospitals'][$customerId] = [
                            'customer_id' => $customerId,
                            'customer_name' => $customerName,
                            'city' => $customerCity,
                            'order_ids' => [],
                            'qty' => 0.0,
                            'revenue' => 0.0,
                            'known_cogs' => 0.0,
                            'incomplete_lines_count' => 0,
                        ];
                    }
                    $items[$itemKey]['hospitals'][$customerId]['order_ids'][$order->id] = true;
                    $items[$itemKey]['hospitals'][$customerId]['qty'] += $effQty;
                    $items[$itemKey]['hospitals'][$customerId]['revenue'] += $sell;
                    if ($isComplete && $cost !== null) {
                        $items[$itemKey]['hospitals'][$customerId]['known_cogs'] += $cost;
                    } else {
                        $items[$itemKey]['hospitals'][$customerId]['incomplete_lines_count']++;
                    }

                    if ($item->ingredient_id !== null) {
                        $ingId = (int) $item->ingredient_id;
                        if (! isset($latestRealizationByIngredient[$ingId]) || $realizationDate > $latestRealizationByIngredient[$ingId]) {
                            $latestRealizationByIngredient[$ingId] = $realizationDate;
                        }
                        if (! isset($latestRealizationByHospitalIngredient[$customerId][$ingId]) || $realizationDate > $latestRealizationByHospitalIngredient[$customerId][$ingId]) {
                            $latestRealizationByHospitalIngredient[$customerId][$ingId] = $realizationDate;
                        }
                        $hospitalIngredientName[$customerId][$ingId] ??= $itemName;
                    }

                    $orderLines[$item->id] = ['qty' => $effQty, 'key' => $itemKey, 'order' => $order, 'ingredient_id' => $item->ingredient_id];

                    $items[$itemKey]['notas'][] = [
                        'order_id' => $order->id,
                        'nota_number' => $notaLabel,
                        'order_number' => $order->order_number,
                        'external_po_number' => $order->external_po_number,
                        'realization_date' => $realizationDate,
                        'order_date' => $orderDate,
                        'qty' => $effQty,
                        'unit' => $itemUnit,
                        'customer_name' => $customerName,
                        'revenue' => $sell,
                        'estimated_cogs' => $isComplete ? $cost : null,
                        'estimated_gross_profit' => ($isComplete && $cost !== null) ? round($sell - $cost, 2) : null,
                        'is_cost_complete' => $isComplete,
                        'order_url' => $orderUrl,
                        'nota_pdf_url' => $notaPdfUrl,
                        'intake_url' => $intakeUrl,
                    ];
                }
            }

            $orderRevenueRounded = round($orderRevenue, 2);
            $orderCogsRounded = round($orderKnownCogs, 2);
            $hospitals[$customerId]['notas'][] = [
                'order_id' => $order->id,
                'nota_number' => $notaLabel,
                'order_number' => $order->order_number,
                'external_po_number' => $order->external_po_number,
                'realization_date' => $realizationDate,
                'order_date' => $orderDate,
                'revenue' => $orderRevenueRounded,
                'estimated_cogs' => $orderComplete ? $orderCogsRounded : null,
                'estimated_gross_profit' => $orderComplete ? round($orderRevenueRounded - $orderCogsRounded, 2) : null,
                'is_cost_complete' => $orderComplete,
                'order_url' => $orderUrl,
                'nota_pdf_url' => $notaPdfUrl,
                'intake_url' => $intakeUrl,
            ];
        }

        foreach ($relevantFinalInvoices as $matchedInv) {
            $invKey = (int) $matchedInv->id;
            $adj = round((float) $matchedInv->adjustment_amount, 2);
            if ($adj === 0.0 || $matchedInv->billing_period !== $resolvedPeriod) {
                continue;
            }

            // A cross-month invoice can have its first delivery after its billing month.
            if (! isset($seenInvoiceIds[$invKey])) {
                if (! $matchedInv->isCustomPeriod() || ! $matchedInv->has_delivered_nota
                    || $matchedInv->period_end->format('Y-m') === $resolvedPeriod || isset($invoiceDiscrepancyMap[$invKey])) {
                    continue;
                }
                $seenInvoiceIds[$invKey] = true;
            }

            $customerId = (int) $matchedInv->customer_id;
            $hospitals[$customerId] ??= $this->emptyHospital($customerId, $matchedInv->customer_name ?? '-', $matchedInv->customer_city ?? '-');
            $totalInvoiceAdjustment += $adj;
            $hospitals[$customerId]['invoice_adjustment'] += $adj;
            $correctionEntries = collect(is_array($matchedInv->audit_trail) ? $matchedInv->audit_trail : [])
                ->filter(static fn (mixed $e): bool => is_array($e) && ($e['type'] ?? null) === 'correction')
                ->map(static fn (array $e): array => [
                    'at' => (string) ($e['at'] ?? ''),
                    'actor_name' => (string) ($e['actor_name'] ?? 'Sistem'),
                    'delta_amount' => isset($e['delta_amount']) ? round((float) $e['delta_amount'], 2) : null,
                    'reason' => (string) ($e['reason'] ?? ($e['detail'] ?? '')),
                ])
                ->values()
                ->all();

            $hospitals[$customerId]['invoice_corrections'][] = [
                'invoice_id' => $invKey,
                'invoice_number' => (string) $matchedInv->invoice_number,
                'invoice_status' => (string) $matchedInv->status,
                'billing_period' => (string) $matchedInv->billing_period,
                'adjustment_amount' => $adj,
                'invoice_url' => route('monthly-invoices.show', $invKey),
                'entries' => $correctionEntries,
            ];
        }

        $grossRevenue = round($grossRevenue, 2);
        $totalInvoiceAdjustment = round($totalInvoiceAdjustment, 2);
        $totalRevenue = round($grossRevenue + $totalInvoiceAdjustment, 2);
        $knownCogs = round($knownCogs, 2);
        $businessComplete = $incompleteLines === 0;
        $businessGrossProfit = $businessComplete ? round($totalRevenue - $knownCogs, 2) : null;
        $businessGrossMarginPct = ($businessComplete && $totalRevenue > 0)
            ? round(($businessGrossProfit / $totalRevenue) * 100, 2)
            : null;
        $operatingProfit = $businessComplete ? round((float) $businessGrossProfit - $totalExpenses, 2) : null;
        $operatingMarginPct = ($businessComplete && $totalRevenue > 0)
            ? round(($operatingProfit / $totalRevenue) * 100, 2)
            : null;

        $purchaseSourcesByIngredient = [];
        $hospitalIngSources = [];
        $hospitalsByIngredient = [];
        foreach ($latestRealizationByHospitalIngredient as $custId => $ingDates) {
            foreach ($ingDates as $ingId => $latestDate) {
                $hospitalsByIngredient[$ingId][$custId] = $latestDate;
            }
        }
        foreach ($sortedDetails as $detail) {
            $ingId = (int) $detail->ingredient_id;
            if ($ingId <= 0) {
                continue;
            }
            $receiptDate = $this->detailReceiptDate($detail);
            if ($receiptDate === null) {
                continue;
            }

            $latestDate = $latestRealizationByIngredient[$ingId] ?? null;
            if ($latestDate !== null && $receiptDate <= $latestDate && (! isset($purchaseSourcesByIngredient[$ingId]) || count($purchaseSourcesByIngredient[$ingId]) < 8)) {
                $purchaseSourcesByIngredient[$ingId][] = $this->receiptSource($detail, (float) $detail->quantity);
            }

            foreach ($hospitalsByIngredient[$ingId] ?? [] as $custId => $hospLatestDate) {
                if ($receiptDate > $hospLatestDate || count($hospitalIngSources[$custId][$ingId] ?? []) >= 5) {
                    continue;
                }
                $source = $this->receiptSource($detail, (float) $detail->quantity);
                $source['ingredient_id'] = $ingId;
                $source['item_name'] = $hospitalIngredientName[$custId][$ingId];
                $hospitalIngSources[$custId][$ingId][] = $source;
            }
        }

        $purchaseSourcesByHospital = [];
        foreach ($hospitalIngSources as $custId => $sourcesByIng) {
            $selected = [];
            for ($slot = 0; $slot < 5 && count($selected) < 25; $slot++) {
                foreach ($sourcesByIng as $ingSources) {
                    if (! isset($ingSources[$slot])) {
                        continue;
                    }
                    $selected[] = $ingSources[$slot];
                    if (count($selected) >= 25) {
                        break;
                    }
                }
            }
            usort($selected, static fn (array $a, array $b): int => [$b['receipt_date'], $b['receipt_id']] <=> [$a['receipt_date'], $a['receipt_id']]);
            $purchaseSourcesByHospital[$custId] = $selected;
        }

        $byHospital = [];
        foreach ($hospitals as $h) {
            $hGrossRev = round($h['revenue'], 2);
            $hAdj = round($h['invoice_adjustment'], 2);
            $rev = round($hGrossRev + $hAdj, 2);
            $hKnownCogs = round($h['known_cogs'], 2);
            $complete = $h['incomplete_lines_count'] === 0;
            $gross = $complete ? round($rev - $hKnownCogs, 2) : null;
            $marginPct = ($complete && $rev > 0) ? round(($gross / $rev) * 100, 2) : null;

            $hospitalItems = [];
            foreach ($h['items'] as $hi) {
                $iRev = round($hi['revenue'], 2);
                $iCogs = round($hi['known_cogs'], 2);
                $iComplete = $hi['incomplete_lines_count'] === 0;
                $iGross = $iComplete ? round($iRev - $iCogs, 2) : null;
                $hospitalItems[] = [
                    'item_key' => $hi['item_key'],
                    'ingredient_id' => $hi['ingredient_id'],
                    'name' => $hi['name'],
                    'unit' => $hi['unit'],
                    'qty' => round($hi['qty'], 3),
                    'revenue' => $iRev,
                    'estimated_cogs' => $iComplete ? $iCogs : null,
                    'estimated_gross_profit' => $iGross,
                    'estimated_gross_margin_pct' => ($iComplete && $iRev > 0) ? round(($iGross / $iRev) * 100, 2) : null,
                    'is_cost_complete' => $iComplete,
                    'incomplete_lines_count' => $hi['incomplete_lines_count'],
                ];
            }
            usort($hospitalItems, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

            $byHospital[] = [
                'customer_id' => $h['customer_id'],
                'customer_name' => $h['customer_name'],
                'city' => $h['city'],
                'orders_count' => count($h['order_ids']),
                'gross_revenue' => $hGrossRev,
                'invoice_adjustment' => $hAdj,
                'revenue' => $rev,
                'estimated_cogs' => $complete ? $hKnownCogs : null,
                'known_cogs' => $hKnownCogs,
                'estimated_gross_profit' => $gross,
                'estimated_gross_margin_pct' => $marginPct,
                'is_cost_complete' => $complete,
                'incomplete_lines_count' => $h['incomplete_lines_count'],
                'items' => $hospitalItems,
                'notas' => $h['notas'],
                'invoice_corrections' => $h['invoice_corrections'],
                'purchase_sources' => $purchaseSourcesByHospital[$h['customer_id']] ?? [],
            ];
        }
        usort($byHospital, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        $invoiceDiscrepancies = [];
        foreach ($invoiceDiscrepancyMap as $entry) {
            /** @var MonthlyInvoice $inv */
            $inv = $entry['invoice'];
            $invId = (int) $inv->id;
            $invCustomerName = (string) ($inv->getAttribute('customer_name') ?? '-');
            $orderCustomers = implode(', ', array_values(array_unique(array_column($entry['orders'], 'order_customer_name'))));
            $isAdjustmentApplied = isset($seenInvoiceIds[$invId]);

            if ($entry['period_mismatch'] && $entry['customer_mismatch']) {
                $reasonCode = 'period_and_customer_mismatch';
                $reasonLabel = "Periode invoice ({$inv->billing_period}) berbeda dari periode laporan ({$resolvedPeriod}) dan RS invoice ({$invCustomerName}) berbeda dari RS nota ({$orderCustomers}). Koreksi tidak dimasukkan ke omzet periode ini.";
            } elseif ($entry['period_mismatch']) {
                $reasonCode = 'period_mismatch';
                $reasonLabel = "Periode invoice ({$inv->billing_period}) berbeda dari periode laporan ({$resolvedPeriod}). Koreksi tidak dimasukkan ke omzet periode ini.";
            } else {
                $reasonCode = 'customer_mismatch';
                $reasonLabel = $isAdjustmentApplied
                    ? "RS invoice ({$invCustomerName}) berbeda dari RS nota ({$orderCustomers}), namun koreksi invoice sudah dihitung sekali pada omzet {$invCustomerName} melalui nota lain yang cocok. Periksa tautan nota yang tidak sesuai."
                    : "RS invoice ({$invCustomerName}) berbeda dari RS nota ({$orderCustomers}). Koreksi tidak dimasukkan ke omzet periode ini.";
            }

            $invoiceDiscrepancies[] = [
                'invoice_id' => $invId,
                'invoice_number' => (string) $inv->invoice_number,
                'invoice_status' => (string) $inv->status,
                'invoice_billing_period' => (string) $inv->billing_period,
                'invoice_customer_id' => (int) $inv->customer_id,
                'invoice_customer_name' => $invCustomerName,
                'adjustment_amount' => round((float) ($inv->adjustment_amount ?? 0), 2),
                'total_amount' => round((float) ($inv->total_amount ?? 0), 2),
                'is_adjustment_applied' => $isAdjustmentApplied,
                'reason_code' => $reasonCode,
                'reason_label' => $reasonLabel,
                'invoice_url' => route('monthly-invoices.show', $invId),
                'orders' => $entry['orders'],
            ];
        }

        foreach ($relevantFinalInvoices as $inv) {
            $invId = (int) $inv->id;
            if (
                isset($seenInvoiceIds[$invId])
                || isset($invoiceDiscrepancyMap[$invId])
                || $inv->billing_period !== $resolvedPeriod
                || abs((float) ($inv->adjustment_amount ?? 0)) < 0.01
            ) {
                continue;
            }

            $invoiceDiscrepancies[] = [
                'invoice_id' => $invId,
                'invoice_number' => (string) $inv->invoice_number,
                'invoice_status' => (string) $inv->status,
                'invoice_billing_period' => (string) $inv->billing_period,
                'invoice_customer_id' => (int) $inv->customer_id,
                'invoice_customer_name' => (string) ($inv->getAttribute('customer_name') ?? '-'),
                'adjustment_amount' => round((float) ($inv->adjustment_amount ?? 0), 2),
                'total_amount' => round((float) ($inv->total_amount ?? 0), 2),
                'is_adjustment_applied' => false,
                'reason_code' => 'unlinked_period_invoice',
                'reason_label' => "Invoice final periode {$resolvedPeriod} memiliki koreksi tetapi tidak terhubung ke nota terkirim pada periode ini.",
                'invoice_url' => route('monthly-invoices.show', $invId),
                'orders' => [],
            ];
        }
        usort($invoiceDiscrepancies, static fn (array $a, array $b): int => $a['invoice_id'] <=> $b['invoice_id']);

        $allocationsByItemKey = $this->loadPhysicalAllocationsByItemKey($orderLines, $sortedDetails);
        $converter = app(UnitConverter::class);

        $byItem = [];
        foreach ($items as $it) {
            $rev = round($it['revenue'], 2);
            $itKnownCogs = round($it['known_cogs'], 2);
            $complete = $it['incomplete_lines_count'] === 0;
            $gross = $complete ? round($rev - $itKnownCogs, 2) : null;
            $marginPct = ($complete && $rev > 0) ? round(($gross / $rev) * 100, 2) : null;

            $itemHospitals = [];
            foreach ($it['hospitals'] as $ih) {
                $ihRev = round($ih['revenue'], 2);
                $ihCogs = round($ih['known_cogs'], 2);
                $ihComplete = $ih['incomplete_lines_count'] === 0;
                $ihGross = $ihComplete ? round($ihRev - $ihCogs, 2) : null;
                $itemHospitals[] = [
                    'customer_id' => $ih['customer_id'],
                    'customer_name' => $ih['customer_name'],
                    'city' => $ih['city'],
                    'orders_count' => count($ih['order_ids']),
                    'qty' => round($ih['qty'], 3),
                    'revenue' => $ihRev,
                    'estimated_cogs' => $ihComplete ? $ihCogs : null,
                    'estimated_gross_profit' => $ihGross,
                    'estimated_gross_margin_pct' => ($ihComplete && $ihRev > 0) ? round(($ihGross / $ihRev) * 100, 2) : null,
                    'is_cost_complete' => $ihComplete,
                    'incomplete_lines_count' => $ih['incomplete_lines_count'],
                ];
            }
            usort($itemHospitals, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

            $soldQty = round((float) $it['qty'], 3);
            $physicalAllocations = $allocationsByItemKey[$it['item_key']] ?? [];
            $normItemUnit = UnitNormalizer::normalize((string) $it['unit']);
            $allocatedByLine = [];
            $hasUnitMismatchAllocation = false;
            $hasExcessAllocation = false;
            foreach ($physicalAllocations as $alloc) {
                $quantity = UnitNormalizer::normalize((string) $alloc['unit']) === $normItemUnit
                    ? (float) $alloc['quantity']
                    : $converter->convert((float) $alloc['quantity'], (string) $alloc['unit'], (string) $it['unit']);
                if ($quantity === null) {
                    $hasUnitMismatchAllocation = true;

                    continue;
                }
                $lineId = $alloc['supply_order_item_id'];
                $allocatedByLine[$lineId] = ($allocatedByLine[$lineId] ?? 0) + $quantity;
                if (round($allocatedByLine[$lineId], 3) > $orderLines[$lineId]['qty']) {
                    $hasExcessAllocation = true;
                }
            }
            $allocatedQty = round(array_sum($allocatedByLine), 3);
            $unallocatedQty = $hasUnitMismatchAllocation || $hasExcessAllocation ? null : max(0.0, round($soldQty - $allocatedQty, 3));
            $hasPhysicalAllocations = $physicalAllocations !== [];
            $allocationStatus = match (true) {
                ! $hasPhysicalAllocations => 'none',
                $hasExcessAllocation => 'excess',
                $unallocatedQty === 0.0 => 'complete',
                default => 'partial',
            };
            $fmtQty = static fn (float $val): string => rtrim(rtrim(number_format($val, 3, ',', '.'), '0'), ',') ?: '0';
            $allocationNote = match ($allocationStatus) {
                'excess' => 'Alokasi penerimaan melebihi jumlah terkirim pada salah satu baris pesanan. Periksa rincian alokasi.',
                'complete' => "Seluruh {$fmtQty($allocatedQty)} {$it['unit']} sudah terhubung ke penerimaan. HPP tetap mengikuti biaya saat pengiriman.",
                'partial' => $unallocatedQty !== null
                    ? "{$fmtQty($allocatedQty)} dari {$fmtQty($soldQty)} {$it['unit']} sudah terhubung ke penerimaan. Sisa {$fmtQty($unallocatedQty)} {$it['unit']} belum dialokasikan."
                    : 'Satuan penerimaan dan penjualan berbeda. Periksa jumlah pada setiap alokasi.',
                default => 'Riwayat penerimaan di bawah hanya sebagai referensi. Belum ada penerimaan yang terhubung ke pesanan barang ini.',
            };

            $ingId = $it['ingredient_id'] !== null ? (int) $it['ingredient_id'] : 0;
            $byItem[] = [
                'item_key' => $it['item_key'],
                'ingredient_id' => $it['ingredient_id'],
                'name' => $it['name'],
                'unit' => $it['unit'],
                'qty' => $soldQty,
                'orders_count' => count($it['order_ids']),
                'revenue' => $rev,
                'estimated_cogs' => $complete ? $itKnownCogs : null,
                'known_cogs' => $itKnownCogs,
                'estimated_gross_profit' => $gross,
                'estimated_gross_margin_pct' => $marginPct,
                'is_cost_complete' => $complete,
                'incomplete_lines_count' => $it['incomplete_lines_count'],
                'hospitals' => $itemHospitals,
                'notas' => $it['notas'],
                'physical_allocation_available' => $hasPhysicalAllocations,
                'physical_allocation_status' => $allocationStatus,
                'physical_allocated_qty' => $allocatedQty,
                'physical_unallocated_qty' => $unallocatedQty,
                'physical_allocation_note' => $allocationNote,
                'physical_allocations' => $physicalAllocations,
                'purchase_sources' => $ingId > 0 ? ($purchaseSourcesByIngredient[$ingId] ?? []) : [],
            ];
        }
        usort($byItem, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return [
            'hpp_method_label' => 'Rata-rata tertimbang bergerak berdasarkan penerimaan bahan aktual',
            'unallocated_invoice_adjustment' => $totalInvoiceAdjustment,
            'business' => [
                'gross_revenue' => $grossRevenue,
                'invoice_adjustment' => $totalInvoiceAdjustment,
                'total_revenue' => $totalRevenue,
                'estimated_cogs' => $businessComplete ? $knownCogs : null,
                'known_cogs' => $knownCogs,
                'estimated_gross_profit' => $businessGrossProfit,
                'estimated_gross_margin_pct' => $businessGrossMarginPct,
                'operational_expenses' => $totalExpenses,
                'expenses_by_category' => $expensesByCategory,
                'estimated_operating_profit' => $operatingProfit,
                'estimated_operating_margin_pct' => $operatingMarginPct,
                'is_cost_complete' => $businessComplete,
                'incomplete_lines_count' => $incompleteLines,
                'incomplete_revenue' => round($incompleteRevenue, 2),
                'orders_count' => $orders->count(),
            ],
            'by_hospital' => $byHospital,
            'by_item' => $byItem,
            'invoice_discrepancies' => $invoiceDiscrepancies,
            'header_only_orders' => $headerOnlyOrders,
        ];
    }

    /**
     * Hitung kas masuk dan piutang akhir periode khusus satu rumah sakit tanpa mengubah
     * rekonsiliasi tingkat usaha.
     *
     * @return array{cash_in_total: float, cash_in_count: int, receivables_total: float, receivables_count: int}
     */
    public function scopedCashMetricsForPeriod(string $period, int $customerId): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $resolvedPeriod = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)
            ? $period
            : now($tz)->format('Y-m');
        $periodDate = Carbon::createFromFormat('!Y-m', $resolvedPeriod);
        $start = $periodDate->copy()->startOfMonth()->toDateString();
        $end = $periodDate->copy()->endOfMonth()->toDateString();
        $endExclusive = $periodDate->copy()->addMonth()->startOfMonth()->toDateString();

        $invoices = MonthlyInvoice::query()
            ->select([
                'id',
                'status',
                'customer_id',
                'billing_period',
                'issue_date',
                'issued_at',
                'paid_date',
                'paid_at',
                'paid_amount',
                'total_amount',
                'adjustment_amount',
                'audit_trail',
            ])
            ->where('customer_id', $customerId)
            ->whereIn('status', MonthlyInvoice::FINAL_STATUSES)
            ->where(static function (Builder $query) use ($start, $endExclusive): void {
                $query->where(static function (Builder $paidInPeriod) use ($start, $endExclusive): void {
                    $paidInPeriod->where('status', MonthlyInvoice::STATUS_PAID)
                        ->where(static function (Builder $date) use ($start, $endExclusive): void {
                            $date->where(static function (Builder $byPaidDate) use ($start, $endExclusive): void {
                                $byPaidDate->whereNotNull('paid_date')
                                    ->where('paid_date', '>=', $start)
                                    ->where('paid_date', '<', $endExclusive);
                            })->orWhere(static function (Builder $fallback) use ($start, $endExclusive): void {
                                $fallback->whereNull('paid_date')
                                    ->where('paid_at', '>=', $start)
                                    ->where('paid_at', '<', $endExclusive);
                            });
                        });
                })->orWhere(static function (Builder $receivable) use ($endExclusive): void {
                    $receivable->where('issue_date', '<', $endExclusive)
                        ->where(static function (Builder $unpaidAtEnd) use ($endExclusive): void {
                            $unpaidAtEnd->whereIn('status', MonthlyInvoice::RECEIVABLE_STATUSES)
                                ->orWhere(static function (Builder $paidAfter) use ($endExclusive): void {
                                    $paidAfter->where('status', MonthlyInvoice::STATUS_PAID)
                                        ->where(static function (Builder $date) use ($endExclusive): void {
                                            $date->where(static function (Builder $byPaidDate) use ($endExclusive): void {
                                                $byPaidDate->whereNotNull('paid_date')
                                                    ->where('paid_date', '>=', $endExclusive);
                                            })->orWhere(static function (Builder $fallback) use ($endExclusive): void {
                                                $fallback->whereNull('paid_date')
                                                    ->where('paid_at', '>=', $endExclusive);
                                            });
                                        });
                                });
                        });
                });
            })
            ->get();

        return $this->aggregateInvoiceCashMetrics($invoices, $start, $end);
    }

    /**
     * @param  Collection<int, MonthlyInvoice>  $invoices
     * @return array{cash_in_total: float, cash_in_count: int, receivables_total: float, receivables_count: int}
     */
    private function aggregateInvoiceCashMetrics(Collection $invoices, string $start, string $end): array
    {
        $cashInTotal = 0.0;
        $cashInCount = 0;
        $receivablesTotal = 0.0;
        $receivablesCount = 0;

        foreach ($invoices as $inv) {
            $effectivePaidDate = $inv->paid_date?->toDateString() ?? $inv->paid_at?->toDateString();
            if ($inv->status === MonthlyInvoice::STATUS_PAID && $effectivePaidDate !== null && $effectivePaidDate >= $start && $effectivePaidDate <= $end) {
                $cashInTotal += (float) ($inv->paid_amount ?? $inv->total_amount);
                $cashInCount++;
            }

            $issueDate = $inv->issue_date?->toDateString();
            $isUnpaidAtEnd = in_array($inv->status, MonthlyInvoice::RECEIVABLE_STATUSES, true)
                || ($inv->status === MonthlyInvoice::STATUS_PAID && $effectivePaidDate !== null && $effectivePaidDate > $end);

            if ($issueDate !== null && $issueDate <= $end && $isUnpaidAtEnd) {
                $receivablesTotal += $inv->historicalTotalAsOf($end);
                $receivablesCount++;
            }
        }

        return [
            'cash_in_total' => round($cashInTotal, 2),
            'cash_in_count' => $cashInCount,
            'receivables_total' => round($receivablesTotal, 2),
            'receivables_count' => $receivablesCount,
        ];
    }

    /**
     * Rekonsiliasi waktu: omzet (realisasi kirim + koreksi invoice final), pembelian (tanggal beli efektif),
     * kas masuk (tanggal bayar), piutang akhir periode (invoice final historis belum lunas), dan beban operasional.
     *
     * @param  Collection<int, MaterialReceiptDetail>  $purchaseReceiptDetails
     * @param  Collection<int, MonthlyInvoice>  $invoices
     * @return array<string, mixed>
     */
    private function buildTimeReconciliation(
        string $period,
        string $start,
        string $end,
        string $endExclusive,
        float $realizedRevenue,
        int $realizedOrdersCount,
        float $expensesTotal,
        int $expensesCount,
        Collection $purchaseReceiptDetails,
        Collection $invoices,
    ): array {
        $invoiceMetrics = $this->aggregateInvoiceCashMetrics($invoices, $start, $end);
        $cashInTotal = $invoiceMetrics['cash_in_total'];
        $cashInCount = $invoiceMetrics['cash_in_count'];
        $receivablesTotal = $invoiceMetrics['receivables_total'];
        $receivablesCount = $invoiceMetrics['receivables_count'];

        $receivedTotal = 0.0;
        $receivedByReceipt = [];
        $missingPriceByReceipt = [];
        $purchasesMissingPriceCount = 0;
        $periodReceiptIds = [];
        $fallbackReceiptIds = [];

        foreach ($purchaseReceiptDetails as $detail) {
            $purchaseDate = $this->detailEffectivePurchaseDate($detail);
            if ($purchaseDate < $start || $purchaseDate > $end) {
                continue;
            }

            $receiptId = (int) $detail->material_receipt_id;
            $periodReceiptIds[$receiptId] = true;
            if ($this->detailUsesReceiptDateFallback($detail)) {
                $fallbackReceiptIds[$receiptId] = true;
            }

            $qty = (float) $detail->quantity;
            if ($qty <= 0) {
                continue;
            }
            if ($detail->unit_price === null) {
                $purchasesMissingPriceCount++;
                $missingPriceByReceipt[$receiptId] = true;

                continue;
            }
            $value = round($qty * (float) $detail->unit_price, 2);
            $receivedTotal += $value;
            $receivedByReceipt[$receiptId] = ($receivedByReceipt[$receiptId] ?? 0) + $value;
        }

        $purchaseDifference = 0.0;
        $reviewedReceipts = MaterialReceipt::query()
            ->whereIntegerInRaw('id', array_keys($periodReceiptIds))
            ->whereNotNull('purchase_review')
            ->get(['id', 'purchase_review']);
        foreach ($reviewedReceipts as $receipt) {
            $rows = collect($receipt->purchase_review['rows'] ?? []);
            if (! $rows->contains(fn (array $row): bool => ($row['short'] ?? 0) > 0)) {
                continue;
            }

            // Harga fisik yang hilang atau berubah tidak boleh dihitung sebagai kekurangan barang.
            $expectedShortage = 0.0;
            foreach ($rows as $row) {
                $short = (float) ($row['short'] ?? 0);
                $bought = (float) ($row['bought'] ?? 0);
                if ($short > 0 && $bought > 0 && isset($row['subtotal'])) {
                    $expectedShortage += round($short * (float) $row['subtotal'] / $bought, 2);
                }
            }

            $difference = round($rows->sum('subtotal') - ($receivedByReceipt[$receipt->id] ?? 0), 2);
            // Satu baris nota dapat terpecah menjadi barang baik dan rusak yang dibulatkan terpisah.
            if (! isset($missingPriceByReceipt[$receipt->id])
                && $rows->every(fn (array $row): bool => ($row['subtotal'] ?? 0) > 0)
                && $difference >= 0 && round(abs($difference - $expectedShortage), 2) <= 0.02 * $rows->count()) {
                $purchaseDifference += $difference;
            } else {
                $purchaseDifference += $expectedShortage;
            }
        }

        $purchasesFallbackCount = count($fallbackReceiptIds);
        $dateBasisNote = $purchasesFallbackCount > 0
            ? "{$purchasesFallbackCount} penerimaan langsung belum memiliki tanggal beli sehingga sementara memakai tanggal penerimaan fisik."
            : null;

        return [
            'period' => $period,
            'period_start' => $start,
            'period_end' => $end,
            'realized_revenue' => round($realizedRevenue, 2),
            'realized_orders_count' => $realizedOrdersCount,
            'cash_in_total' => round($cashInTotal, 2),
            'cash_in_count' => $cashInCount,
            'period_end_receivables_total' => round($receivablesTotal, 2),
            'period_end_receivables_count' => $receivablesCount,
            'period_purchases_total' => round($receivedTotal + $purchaseDifference, 2),
            'period_received_total' => round($receivedTotal, 2),
            'period_purchase_difference' => round($purchaseDifference, 2),
            'period_purchases_count' => count($periodReceiptIds),
            'purchases_missing_price_count' => $purchasesMissingPriceCount,
            'purchases_fallback_receipt_date_count' => $purchasesFallbackCount,
            'purchases_date_basis_note' => $dateBasisNote,
            'operational_expenses_total' => round($expensesTotal, 2),
            'operational_expenses_count' => $expensesCount,
        ];
    }

    /**
     * Riwayat harga pembelian aktual terverifikasi & catatan harga beli harian terhadap harga kontrak aktif.
     *
     * @param  array<int|string, array{name?: string, unit?: string, price?: float|int|string|null}>  $prices
     * @param  Collection<int, SupplyOrder>  $orders
     * @param  Collection<int, MaterialReceiptDetail>  $confirmedReceiptDetails
     * @param  Collection<int, Ingredient>  $allIngredients
     * @param  array<int, list<array{id: int, date: string, unit: string, price: float, reason: string|null, recorded_at: string}>>  $marketNotesByIngredient
     * @return array<string, mixed>
     */
    private function buildPurchasePriceAnalytics(
        string $start,
        string $end,
        string $activePriceAsOf,
        ?string $activePricePeriodLabel,
        array $prices,
        Collection $orders,
        Collection $confirmedReceiptDetails,
        Collection $allIngredients,
        array $marketNotesByIngredient = [],
    ): array {
        $pricedDetailsByIngredient = [];
        foreach ($confirmedReceiptDetails as $detail) {
            if ($detail->unit_price === null) {
                continue;
            }
            $ingId = (int) $detail->ingredient_id;
            $pricedDetailsByIngredient[$ingId][] = $detail;
        }

        $orderedIds = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($item->ingredient_id !== null) {
                    $orderedIds[] = (int) $item->ingredient_id;
                }
            }
        }

        $relevantIdSet = array_fill_keys(array_values(array_unique(array_merge(
            array_keys($pricedDetailsByIngredient),
            array_keys($marketNotesByIngredient),
            $orderedIds,
            array_map('intval', array_keys($prices)),
        ))), true);

        $ingredients = $relevantIdSet === []
            ? collect()
            : $allIngredients->filter(static fn (Ingredient $i): bool => isset($relevantIdSet[$i->id]))->values();

        $converter = app(UnitConverter::class);
        $analyticsItems = [];

        foreach ($ingredients as $ingredient) {
            $ingId = (int) $ingredient->id;
            $sellRow = is_array($prices[$ingId] ?? null) ? $prices[$ingId] : null;
            $activeSellPrice = $this->extractSellPrice($sellRow);
            $activeSellUnit = $sellRow !== null && isset($sellRow['unit']) ? (string) $sellRow['unit'] : null;
            $targetUnit = $activeSellUnit ?: (string) $ingredient->unit;
            $normTargetUnit = UnitNormalizer::normalize($targetUnit);

            /** @var list<MaterialReceiptDetail> $rawDetails */
            $rawDetails = $pricedDetailsByIngredient[$ingId] ?? [];
            $history = $this->summarizeIngredientPurchaseHistory($rawDetails, $targetUnit, $start, $end, $converter);
            $latestTx = $history['latest_tx'];

            $notesForIng = array_reverse($marketNotesByIngredient[$ingId] ?? []);
            $marketNotes = array_map(static function (array $note) use ($normTargetUnit, $targetUnit, $converter): array {
                $sameNoteUnit = UnitNormalizer::normalize((string) $note['unit']) === $normTargetUnit;
                $noteFactor = $sameNoteUnit ? 1.0 : $converter->convert(1.0, (string) $note['unit'], $targetUnit);

                return [
                    'id' => $note['id'],
                    'date' => $note['date'],
                    'unit' => $note['unit'],
                    'price' => $note['price'],
                    'comparable' => $sameNoteUnit || ($noteFactor !== null && $noteFactor > 0),
                    'normalized_unit_price' => ($noteFactor !== null && $noteFactor > 0) ? round((float) $note['price'] / $noteFactor, 2) : null,
                    'reason' => $note['reason'] ?? null,
                ];
            }, $notesForIng);

            $latestNote = null;
            foreach ($notesForIng as $note) {
                $sameNoteUnit = UnitNormalizer::normalize($note['unit']) === $normTargetUnit;
                $noteFactor = $sameNoteUnit ? 1.0 : $converter->convert(1.0, $note['unit'], $targetUnit);
                if ($noteFactor === null || $noteFactor <= 0) {
                    continue;
                }
                $latestNote = [
                    'date' => $note['date'],
                    'recorded_at' => $note['recorded_at'],
                    'reason' => $note['reason'] ?? null,
                    'norm_price' => (float) $note['price'] / $noteFactor,
                ];
                break;
            }

            $latestReceiptConfirmedAt = $history['transactions'][0]['confirmed_at'] ?? null;
            $useMarketNote = $latestNote !== null
                && $this->isMarketNoteNewerThanReceipt(
                    $latestNote['date'],
                    $latestNote['recorded_at'],
                    $history['latest_date'],
                    $latestReceiptConfirmedAt,
                );

            if ($useMarketNote && $latestNote !== null) {
                $latestBuyPrice = round($latestNote['norm_price'], 2);
                $latestBuyDate = $latestNote['date'];
                $priceSource = 'market_note';
                $priceSourceLabel = 'Catatan pasar';
                $sameDayAmbiguous = false;
                $sameDayNote = null;
                $risk = $this->classifyPriceRisk($activeSellPrice, $latestNote['norm_price'], true, true, false);
                $latestReceiptId = null;
                $latestReceiptNumber = null;
                $latestSupplierName = $latestNote['reason'] ?: 'Harga beli harian';
                $latestReceiptUrl = route('admin.purchase-prices.index', ['ingredient_id' => $ingId]);
            } else {
                $refBuy = ($latestTx !== null && $latestTx['comparable'])
                    ? (float) ($latestTx['_norm_price'] ?? $latestTx['unit_price'])
                    : null;
                $latestBuyPrice = $latestTx !== null ? ($latestTx['comparable'] ? $latestTx['normalized_unit_price'] : $latestTx['unit_price']) : null;
                $latestBuyDate = $history['latest_date'];
                $priceSource = $history['has_raw_transactions'] ? 'purchase_receipt' : 'none';
                $priceSourceLabel = $history['has_raw_transactions'] ? 'Harga beli nota' : null;
                $sameDayAmbiguous = $history['same_day_order_ambiguous'];
                $sameDayNote = $history['same_day_order_note'];
                $risk = $this->classifyPriceRisk(
                    $activeSellPrice,
                    $refBuy,
                    $history['has_raw_transactions'],
                    $latestTx === null || (bool) $latestTx['comparable'],
                    $sameDayAmbiguous,
                );
                $latestReceiptId = $latestTx['receipt_id'] ?? null;
                $latestReceiptNumber = $latestTx['receipt_number'] ?? null;
                $latestSupplierName = $latestTx['supplier_name'] ?? null;
                $latestReceiptUrl = $latestTx['receipt_url'] ?? null;
            }

            $analyticsItems[] = [
                'ingredient_id' => $ingId,
                'name' => $ingredient->name,
                'unit' => $targetUnit,
                'active_sell_price' => $activeSellPrice,
                'active_sell_unit' => $activeSellUnit,
                'active_price_period_label' => $activeSellPrice !== null ? $activePricePeriodLabel : null,
                'latest_buy_price' => $latestBuyPrice,
                'latest_buy_date' => $latestBuyDate,
                'latest_buy_source' => $priceSource,
                'price_source' => $priceSource,
                'price_source_label' => $priceSourceLabel,
                'latest_receipt_id' => $latestReceiptId,
                'latest_receipt_number' => $latestReceiptNumber,
                'latest_supplier_name' => $latestSupplierName,
                'latest_receipt_url' => $latestReceiptUrl,
                'min_buy_price' => $history['min_buy_price'],
                'max_buy_price' => $history['max_buy_price'],
                'weighted_avg_buy_price' => $history['weighted_avg_buy_price'],
                'period_transaction_count' => $history['period_transaction_count'],
                'total_transaction_count' => $history['total_transaction_count'],
                'same_day_order_ambiguous' => $sameDayAmbiguous,
                'same_day_order_note' => $sameDayNote,
                'spread_rp' => $risk['spread_rp'],
                'risk_margin_pct' => $risk['risk_margin_pct'],
                'indicator_code' => $risk['code'],
                'indicator_label' => $risk['label'],
                'indicator_variant' => $risk['variant'],
                'transactions' => $history['transactions'],
                'market_notes' => $marketNotes,
            ];
        }

        usort($analyticsItems, static function (array $a, array $b): int {
            $dateCmp = strcmp((string) ($b['latest_buy_date'] ?? ''), (string) ($a['latest_buy_date'] ?? ''));
            if ($dateCmp !== 0) {
                return $dateCmp;
            }

            $cmp = (self::RISK_ORDER[$a['indicator_code']] ?? 99) <=> (self::RISK_ORDER[$b['indicator_code']] ?? 99);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp(strtolower($a['name']), strtolower($b['name']));
        });

        return [
            'active_price_as_of' => $activePriceAsOf,
            'active_price_period_label' => $activePricePeriodLabel,
            'items' => $analyticsItems,
        ];
    }

    /**
     * Muat catatan harga pasar aktif (versi koreksi terbaru per bahan+tanggal+satuan) hingga tanggal akhir.
     *
     * @return array<int, list<array{id: int, date: string, unit: string, price: float, reason: string|null, recorded_at: string}>>
     */
    private function loadActiveMarketPriceNotesUpTo(string $end): array
    {
        $rows = MarketPriceNote::query()
            ->whereDate('date', '<=', $end)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get(['id', 'ingredient_id', 'unit', 'date', 'price', 'reason', 'recorded_at']);

        $activeByIngredient = [];
        $seenSlots = [];

        foreach ($rows as $row) {
            $ingId = (int) $row->ingredient_id;
            $date = Carbon::parse((string) $row->date)->toDateString();
            $normUnit = UnitNormalizer::normalize((string) $row->unit);
            $slotKey = "{$ingId}|{$date}|{$normUnit}";
            if (isset($seenSlots[$slotKey])) {
                continue;
            }
            $seenSlots[$slotKey] = true;
            $activeByIngredient[$ingId][] = [
                'id' => (int) $row->id,
                'date' => $date,
                'unit' => (string) $row->unit,
                'price' => round((float) $row->price, 2),
                'reason' => $row->reason,
                'recorded_at' => $row->recorded_at?->toIso8601String() ?? '',
            ];
        }

        foreach ($activeByIngredient as &$notes) {
            usort($notes, static fn (array $a, array $b): int => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
        }
        unset($notes);

        return $activeByIngredient;
    }

    /**
     * Normalisasi, urutkan, dan rangkum riwayat transaksi pembelian terverifikasi satu SKU.
     *
     * @param  list<MaterialReceiptDetail>  $rawDetails
     * @return array{
     *     transactions: list<array<string, mixed>>,
     *     latest_tx: ?array<string, mixed>,
     *     latest_date: ?string,
     *     min_buy_price: ?float,
     *     max_buy_price: ?float,
     *     weighted_avg_buy_price: ?float,
     *     period_transaction_count: int,
     *     total_transaction_count: int,
     *     comparable_lines_count: int,
     *     incompatible_lines_count: int,
     *     same_day_order_ambiguous: bool,
     *     same_day_order_note: ?string,
     *     multi_price_dates: list<string>,
     *     daily_trend: list<array{
     *         date: string,
     *         min_buy_price: float,
     *         max_buy_price: float,
     *         weighted_avg_buy_price: ?float,
     *         total_quantity: float,
     *         total_value: float,
     *         line_count: int,
     *         is_multi_price: bool,
     *     }>,
     *     has_raw_transactions: bool,
     * }
     */
    private function summarizeIngredientPurchaseHistory(
        array $rawDetails,
        string $targetUnit,
        string $start,
        string $end,
        UnitConverter $converter,
    ): array {
        $normalizedTargetUnit = UnitNormalizer::normalize($targetUnit);

        usort($rawDetails, function (MaterialReceiptDetail $a, MaterialReceiptDetail $b): int {
            $dateCmp = strcmp($this->detailEffectivePurchaseDate($b), $this->detailEffectivePurchaseDate($a));
            if ($dateCmp !== 0) {
                return $dateCmp;
            }
            $confCmp = strcmp($this->detailConfirmedAtIso($b) ?? '', $this->detailConfirmedAtIso($a) ?? '');
            if ($confCmp !== 0) {
                return $confCmp;
            }

            return $b->id <=> $a->id;
        });

        $transactions = [];
        $periodComparable = [];
        $periodComparableByDate = [];
        $periodIncompatibleCount = 0;
        $periodReceiptIds = [];
        $totalReceiptIds = [];

        foreach ($rawDetails as $detail) {
            $purchaseDate = $this->detailEffectivePurchaseDate($detail);
            $rDate = $this->detailReceiptDate($detail) ?? '-';
            $qty = (float) $detail->quantity;
            $unitPrice = round((float) $detail->unit_price, 2);
            $sameUnit = UnitNormalizer::normalize((string) $detail->unit) === $normalizedTargetUnit;
            $factor = $sameUnit ? 1.0 : $converter->convert(1.0, (string) $detail->unit, $targetUnit);
            $comparable = $factor !== null && $factor > 0;
            $normalizedUnitPrice = $comparable ? ($unitPrice / $factor) : null;
            $normalizedQty = $comparable ? ($qty * $factor) : null;
            $receiptId = (int) $detail->material_receipt_id;

            $tx = [
                'receipt_id' => $receiptId,
                'receipt_number' => (string) ($detail->getAttribute('receipt_number') ?? ''),
                'purchase_date' => $purchaseDate,
                'receipt_date' => $rDate,
                'confirmed_at' => $this->detailConfirmedAtIso($detail),
                'supplier_name' => $this->detailSupplierName($detail),
                'quantity' => round($qty, 3),
                'unit' => (string) $detail->unit,
                'unit_price' => $unitPrice,
                'comparable' => $comparable,
                'normalized_unit_price' => $normalizedUnitPrice !== null ? round($normalizedUnitPrice, 2) : null,
                'normalized_quantity' => $normalizedQty !== null ? round($normalizedQty, 3) : null,
                'total_value' => round($qty * $unitPrice, 2),
                'receipt_url' => route('material-receipts.show', $receiptId),
                '_norm_qty' => $normalizedQty,
                '_norm_price' => $normalizedUnitPrice,
            ];

            $transactions[] = $tx;
            $totalReceiptIds[$receiptId] = true;
            if ($purchaseDate >= $start && $purchaseDate <= $end) {
                $periodReceiptIds[$receiptId] = true;
                if ($comparable) {
                    $periodComparable[] = $tx;
                    $periodComparableByDate[$purchaseDate][] = $tx;
                } else {
                    $periodIncompatibleCount++;
                }
            }
        }

        $multiPriceDates = [];
        $dailyTrend = [];
        if ($periodComparableByDate !== []) {
            ksort($periodComparableByDate);
            foreach ($periodComparableByDate as $date => $dayTxs) {
                $distinctPrices = array_unique(array_map(
                    static fn (array $tx): string => number_format((float) $tx['_norm_price'], 6, '.', ''),
                    $dayTxs,
                ));
                $isMultiPrice = count($distinctPrices) > 1;
                if ($isMultiPrice) {
                    $multiPriceDates[] = $date;
                }

                $dayNormPrices = array_column($dayTxs, '_norm_price');
                $daySumQty = 0.0;
                $daySumValue = 0.0;
                foreach ($dayTxs as $dtx) {
                    $daySumQty += (float) $dtx['_norm_qty'];
                    $daySumValue += (float) $dtx['_norm_qty'] * (float) $dtx['_norm_price'];
                }

                $dailyTrend[] = [
                    'date' => $date,
                    'min_buy_price' => round((float) min($dayNormPrices), 2),
                    'max_buy_price' => round((float) max($dayNormPrices), 2),
                    'weighted_avg_buy_price' => $daySumQty > 0 ? round($daySumValue / $daySumQty, 2) : null,
                    'total_quantity' => round($daySumQty, 3),
                    'total_value' => round($daySumValue, 2),
                    'line_count' => count($dayTxs),
                    'is_multi_price' => $isMultiPrice,
                ];
            }
        }

        $latestTx = $transactions[0] ?? null;
        $latestDate = $latestTx['purchase_date'] ?? null;
        $sameDayTransactions = $latestDate !== null
            ? array_values(array_filter($transactions, static fn (array $tx): bool => $tx['purchase_date'] === $latestDate))
            : [];
        $distinctSameDayPrices = array_unique(array_map(
            static fn (array $tx): string => $tx['_norm_price'] !== null
                ? number_format((float) $tx['_norm_price'], 6, '.', '')
                : number_format((float) $tx['unit_price'], 4, '.', ''),
            $sameDayTransactions,
        ));
        $sameDayAmbiguous = count($sameDayTransactions) > 1 && count($distinctSameDayPrices) > 1;
        if ($sameDayAmbiguous) {
            $latestTx = null;
        }
        $sameDayNote = $sameDayAmbiguous
            ? 'Terdapat beberapa pembelian berbeda harga pada tanggal beli yang sama tanpa urutan waktu pembelian pasti; seluruh transaksi ditampilkan pada rincian.'
            : null;

        $minBuy = null;
        $maxBuy = null;
        $weightedAvgBuy = null;
        if ($periodComparable !== []) {
            $normPrices = array_column($periodComparable, '_norm_price');
            $minBuy = round((float) min($normPrices), 2);
            $maxBuy = round((float) max($normPrices), 2);
            $sumQty = 0.0;
            $sumValue = 0.0;
            foreach ($periodComparable as $ptx) {
                $sumQty += (float) $ptx['_norm_qty'];
                $sumValue += (float) $ptx['_norm_qty'] * (float) $ptx['_norm_price'];
            }
            $weightedAvgBuy = $sumQty > 0 ? round($sumValue / $sumQty, 2) : null;
        }

        $cleanTransactions = array_map(static function (array $tx): array {
            unset($tx['_norm_qty'], $tx['_norm_price']);

            return $tx;
        }, $transactions);

        return [
            'transactions' => $cleanTransactions,
            'latest_tx' => $latestTx,
            'latest_date' => $latestDate,
            'min_buy_price' => $minBuy,
            'max_buy_price' => $maxBuy,
            'weighted_avg_buy_price' => $weightedAvgBuy,
            'period_transaction_count' => count($periodReceiptIds),
            'total_transaction_count' => count($totalReceiptIds),
            'comparable_lines_count' => count($periodComparable),
            'incompatible_lines_count' => $periodIncompatibleCount,
            'same_day_order_ambiguous' => $sameDayAmbiguous,
            'same_day_order_note' => $sameDayNote,
            'multi_price_dates' => $multiPriceDates,
            'daily_trend' => $dailyTrend,
            'has_raw_transactions' => $transactions !== [],
        ];
    }

    /** @return array<string, mixed> */
    private function receiptSource(MaterialReceiptDetail $detail, float $quantity): array
    {
        return [
            'receipt_id' => (int) $detail->material_receipt_id,
            'receipt_number' => (string) ($detail->getAttribute('receipt_number') ?? ''),
            'purchase_date' => $this->detailEffectivePurchaseDate($detail),
            'receipt_date' => $this->detailReceiptDate($detail),
            'supplier_name' => $this->detailSupplierName($detail),
            'quantity' => round($quantity, 3),
            'unit' => (string) $detail->unit,
            'unit_price' => $detail->unit_price !== null ? round((float) $detail->unit_price, 2) : null,
            'receipt_url' => route('material-receipts.show', $detail->material_receipt_id),
        ];
    }

    /**
     * @param  array<int, array{qty: float, key: string, order: SupplyOrder, ingredient_id: int|null}>  $orderLines
     * @param  Collection<int, MaterialReceiptDetail>  $confirmedDetails
     * @return array<string, list<array<string, mixed>>>
     */
    private function loadPhysicalAllocationsByItemKey(array $orderLines, Collection $confirmedDetails): array
    {
        if ($orderLines === [] || $confirmedDetails->isEmpty()) {
            return [];
        }

        $details = $confirmedDetails->keyBy('id');
        $allocations = DB::table('receipt_allocations')
            ->whereIntegerInRaw('supply_order_item_id', array_keys($orderLines))
            ->where('quantity', '>', 0)
            ->orderBy('id')
            ->get(['id', 'supply_order_item_id', 'material_receipt_detail_id', 'quantity']);

        $grouped = [];
        foreach ($allocations as $allocation) {
            $line = $orderLines[$allocation->supply_order_item_id];
            $detail = $details->get($allocation->material_receipt_detail_id);
            if (! $detail || $detail->ingredient_id !== $line['ingredient_id']) {
                continue;
            }

            $order = $line['order'];
            $grouped[$line['key']][] = [
                ...$this->receiptSource($detail, (float) $allocation->quantity),
                'allocation_id' => (int) $allocation->id,
                'supply_order_item_id' => (int) $allocation->supply_order_item_id,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'nota_number' => $order->nota_number ?? $order->order_number,
                'external_po_number' => $order->external_po_number,
                'customer_name' => $order->customer?->name ?? '-',
                'order_url' => route('supply-orders.show', $order),
            ];
        }

        return $grouped;
    }

    /**
     * Susun kurva tren kronologis harga beli pasar / nota pembelian vs harga kontrak RS sesuai bulan terpilih.
     *
     * @param  list<Ingredient>  $watchedItems
     * @param  array<int|string, array{name?: string, unit?: string, price?: float|int|string|null}>  $prices
     * @param  Collection<int, Collection<int, MaterialReceiptDetail>>  $receiptDetailsByIngredient
     * @param  array<int, list<array{id: int, date: string, unit: string, price: float, reason: string|null, recorded_at: string}>>  $marketNotesByIngredient
     * @param  array<int, float>  $revenueByIngredient
     * @return list<array<string, mixed>>
     */
    private function buildMarketTrendAnalytics(
        array $watchedItems,
        array $prices,
        Collection $receiptDetailsByIngredient,
        string $start,
        array $marketNotesByIngredient = [],
        array $revenueByIngredient = [],
    ): array {
        if ($watchedItems === []) {
            return [];
        }

        $converter = app(UnitConverter::class);
        $periodYear = (int) substr($start, 0, 4);
        $formatLabel = static function (Carbon $date) use ($periodYear): string {
            $pattern = $date->year === $periodYear ? 'd M' : 'd M Y';

            return $date->locale('id')->translatedFormat($pattern);
        };
        $series = [];

        foreach ($watchedItems as $ing) {
            $sellRow = is_array($prices[$ing->id] ?? null) ? $prices[$ing->id] : null;
            $contractPrice = $this->extractSellPrice($sellRow);
            $sellUnit = ($sellRow !== null && isset($sellRow['unit']) && trim((string) $sellRow['unit']) !== '')
                ? (string) $sellRow['unit']
                : (string) $ing->unit;
            $normIngUnit = UnitNormalizer::normalize((string) $ing->unit);
            $sameUnit = $normIngUnit === UnitNormalizer::normalize($sellUnit);
            $factor = $sameUnit ? 1.0 : $converter->convert(1.0, (string) $ing->unit, $sellUnit);
            $comparable = $factor !== null && $factor > 0;
            $chartContract = $comparable && $contractPrice !== null ? $contractPrice * $factor : null;
            $displayContract = $chartContract !== null ? round($chartContract, 2) : null;

            $receiptEntries = [];
            $receiptDates = [];
            foreach ($receiptDetailsByIngredient->get($ing->id, collect()) as $detail) {
                $purchaseDate = $this->detailEffectivePurchaseDate($detail);
                $sameDetailUnit = UnitNormalizer::normalize((string) $detail->unit) === $normIngUnit;
                $detailFactor = $sameDetailUnit ? 1.0 : $converter->convert(1.0, (string) $detail->unit, (string) $ing->unit);
                if ($detailFactor === null || $detailFactor <= 0) {
                    continue;
                }
                $receiptDates[$purchaseDate] = true;
                $receiptEntries[] = [
                    'date' => $purchaseDate,
                    'confirmed_at' => $this->detailConfirmedAtIso($detail) ?? '',
                    'id' => (int) $detail->id,
                    'buy_price' => (float) $detail->unit_price / $detailFactor,
                    'receipt_number' => $detail->getAttribute('receipt_number'),
                    'source' => 'purchase_receipt',
                    'source_label' => 'Harga beli nota',
                ];
            }

            usort($receiptEntries, static fn (array $a, array $b): int => [$a['date'], $a['confirmed_at'], $a['id']] <=> [$b['date'], $b['confirmed_at'], $b['id']]);

            $latestReceiptEntry = $receiptEntries[array_key_last($receiptEntries)] ?? null;
            $latestReceiptDate = $latestReceiptEntry['date'] ?? null;
            $latestReceiptConfirmedAt = $latestReceiptEntry['confirmed_at'] ?? null;

            $entries = $receiptEntries;
            foreach ($marketNotesByIngredient[$ing->id] ?? [] as $note) {
                $isNewerThanLatestReceipt = $this->isMarketNoteNewerThanReceipt(
                    $note['date'],
                    $note['recorded_at'],
                    $latestReceiptDate,
                    $latestReceiptConfirmedAt,
                );
                if (isset($receiptDates[$note['date']]) && ! $isNewerThanLatestReceipt) {
                    continue;
                }
                $sameNoteUnit = UnitNormalizer::normalize((string) $note['unit']) === $normIngUnit;
                $noteFactor = $sameNoteUnit ? 1.0 : $converter->convert(1.0, (string) $note['unit'], (string) $ing->unit);
                if ($noteFactor === null || $noteFactor <= 0) {
                    continue;
                }
                $entries[] = [
                    'date' => $note['date'],
                    'confirmed_at' => $note['recorded_at'],
                    'id' => (int) $note['id'],
                    'buy_price' => (float) $note['price'] / $noteFactor,
                    'receipt_number' => null,
                    'source' => 'market_note',
                    'source_label' => 'Catatan pasar',
                ];
            }

            usort($entries, static fn (array $a, array $b): int => [$a['date'], $a['confirmed_at'], $a['id']] <=> [$b['date'], $b['confirmed_at'], $b['id']]);

            $ambiguousDates = [];
            $firstReceiptPriceByDate = [];
            foreach ($entries as $entry) {
                if ($entry['source'] !== 'purchase_receipt') {
                    continue;
                }
                $date = $entry['date'];
                $price = round($entry['buy_price'], 6);
                $firstReceiptPriceByDate[$date] ??= $price;
                if ($firstReceiptPriceByDate[$date] !== $price) {
                    $ambiguousDates[$date] = true;
                }
            }

            $points = [];
            $historyPoints = [];
            $startBuy = null;
            foreach ($entries as $index => $entry) {
                $prior = $entry['date'] < $start;
                $pointItem = [
                    'label' => $formatLabel(Carbon::createFromFormat('!Y-m-d', $entry['date'])),
                    'date' => $entry['date'],
                    'buy_price' => round($entry['buy_price'], 2),
                    'contract_price' => $displayContract,
                    'source' => $entry['source'],
                    'source_label' => $entry['source_label'],
                    'receipt_number' => $entry['receipt_number'] ?? null,
                    'is_carry_over' => $prior,
                ];
                $historyPoints[] = $pointItem;

                if ($prior && ($entries[$index + 1]['date'] ?? $start) < $start) {
                    continue;
                }
                if ($points === [] && ! isset($ambiguousDates[$entry['date']])) {
                    $startBuy = $entry['buy_price'];
                }
                $points[] = $pointItem;
            }
            if (count($historyPoints) > 60) {
                $historyPoints = array_slice($historyPoints, -60);
            }

            $lastEntry = $entries !== [] ? $entries[array_key_last($entries)] : null;
            $lastPoint = $points[array_key_last($points)] ?? null;
            $priceSource = $lastEntry['source'] ?? 'none';
            $priceSourceLabel = $lastEntry['source_label'] ?? 'Belum ada sumber harga';
            $latestDate = $lastEntry['date'] ?? null;
            $ambiguous = $latestDate !== null && isset($ambiguousDates[$latestDate]) && $priceSource === 'purchase_receipt';
            $latestBuy = $ambiguous ? null : ($lastEntry['buy_price'] ?? null);

            $buyChangePct = $startBuy > 0 && $latestBuy !== null ? round((($latestBuy - $startBuy) / $startBuy) * 100, 1) : null;
            $risk = $this->classifyPriceRisk($comparable ? $chartContract : $contractPrice, $latestBuy, $latestBuy !== null, $comparable, $ambiguous);

            $series[] = [
                'ingredient_id' => $ing->id,
                'name' => $ing->name,
                'unit' => $ing->unit,
                'contract_price' => $displayContract,
                'start_buy_price' => $startBuy !== null ? round($startBuy, 2) : null,
                'current_buy_price' => $latestBuy !== null ? round($latestBuy, 2) : null,
                'buy_change_pct' => $buyChangePct,
                'spread_rp' => $risk['spread_rp'],
                'spread_pct' => $risk['risk_margin_pct'],
                'margin_alert' => $risk['code'],
                'price_source' => $priceSource,
                'price_source_label' => $priceSourceLabel,
                'latest_price_date' => $lastPoint['date'] ?? null,
                'is_carry_over' => $lastPoint['is_carry_over'] ?? false,
                'revenue' => round($revenueByIngredient[$ing->id] ?? 0.0, 2),
                'points' => $points,
                'history_points' => $historyPoints,
            ];
        }

        return $series;
    }

    /**
     * Agregasi top 8 komoditas terpisah per metrik (omzet kontrak, margin kotor, dan volume kirim).
     *
     * @param  list<SupplyOrder>  $orders
     * @param  Collection<int, Ingredient>  $ingredientsById
     * @return array{revenue: list<array<string, mixed>>, margin: list<array<string, mixed>>, qty: list<array<string, mixed>>}
     */
    private function buildTopItemsByMetric(array $orders, Collection $ingredientsById): array
    {
        $buckets = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                /** @var SupplyOrderItem $item */
                /** @var Ingredient|null $mappedIngredient */
                $mappedIngredient = $item->ingredient_id !== null ? $ingredientsById->get($item->ingredient_id) : null;
                $name = $mappedIngredient?->name ?? $item->raw_item_name;
                $unit = $item->unit;
                $key = ($item->ingredient_id !== null ? 'id:'.$item->ingredient_id : 'raw:'.strtolower($name)).'|'.$unit;

                if (! isset($buckets[$key])) {
                    $buckets[$key] = [
                        'name' => $name,
                        'unit' => $unit,
                        'total_qty' => 0.0,
                        'total_revenue' => 0.0,
                        'known_cost' => 0.0,
                        'incomplete_lines_count' => 0,
                        'order_ids' => [],
                    ];
                }

                $effQty = $item->effectiveQuantity();
                $buckets[$key]['total_qty'] += $effQty;
                $buckets[$key]['total_revenue'] += (float) $item->subtotal_sell;
                if ($item->hasCompleteCost()) {
                    $buckets[$key]['known_cost'] += (float) $item->subtotal_cost;
                } else {
                    $buckets[$key]['incomplete_lines_count']++;
                }
                $buckets[$key]['order_ids'][$order->id] = true;
            }
        }

        $rows = [];
        foreach ($buckets as $b) {
            $rev = round($b['total_revenue'], 2);
            $knownCost = round($b['known_cost'], 2);
            $complete = $b['incomplete_lines_count'] === 0;
            $margin = $complete ? round($rev - $knownCost, 2) : null;

            $rows[] = [
                'name' => $b['name'],
                'unit' => $b['unit'],
                'total_qty' => round($b['total_qty'], 2),
                'total_revenue' => $rev,
                'total_cost' => $complete ? $knownCost : null,
                'known_cost' => $knownCost,
                'total_margin' => $margin,
                'margin_pct' => ($complete && $rev > 0) ? round(($margin / $rev) * 100, 1) : null,
                'is_cost_complete' => $complete,
                'orders_count' => count($b['order_ids']),
            ];
        }

        $byRevenue = $rows;
        usort($byRevenue, static fn (array $a, array $b): int => $b['total_revenue'] <=> $a['total_revenue']);

        $byMargin = array_values(array_filter($rows, static fn (array $row): bool => $row['is_cost_complete'] === true));
        usort($byMargin, static fn (array $a, array $b): int => ($b['total_margin'] ?? 0) <=> ($a['total_margin'] ?? 0));

        $byQty = $rows;
        usort($byQty, static fn (array $a, array $b): int => $b['total_qty'] <=> $a['total_qty']);

        return [
            'revenue' => array_slice($byRevenue, 0, 8),
            'margin' => array_slice($byMargin, 0, 8),
            'qty' => array_slice($byQty, 0, 8),
        ];
    }

    /**
     * Hitung rasio retur / kurang kirim, akurasi timbang aktual vs PO, dan ringkasan revisi pesanan.
     *
     * @param  list<SupplyOrder>  $orders
     * @param  Collection<int, Ingredient>  $ingredientsById
     * @return array<string, mixed>
     */
    private function buildFulfillmentReturnAnalytics(
        array $orders,
        Collection $ingredientsById,
        string $start,
        string $endExclusive,
        ?int $selectedCustomerId = null,
        int $pipelineOrderCount = 0,
        bool $includeRevisions = true,
    ): array {
        $exactCount = 0;
        $shortReturnCount = 0;
        $overCount = 0;
        $totalOrderedQty = 0.0;
        $totalDeliveredQty = 0.0;
        $totalShortQty = 0.0;
        $shortValueRp = 0.0;
        $discrepancies = [];
        $deliveredOrderIds = [];

        foreach ($orders as $order) {
            if ($order->status !== 'delivered') {
                continue;
            }
            $deliveredOrderIds[] = (int) $order->id;

            foreach ($order->items as $item) {
                /** @var SupplyOrderItem $item */
                /** @var Ingredient|null $mappedIngredient */
                $mappedIngredient = $item->ingredient_id !== null ? $ingredientsById->get($item->ingredient_id) : null;
                $itemName = $mappedIngredient?->name ?? $item->raw_item_name;
                $ordered = round((float) $item->quantity, 3);
                $delivered = $item->delivered_quantity !== null
                    ? round((float) $item->delivered_quantity, 3)
                    : $ordered;

                $totalOrderedQty += $ordered;
                $totalDeliveredQty += $delivered;

                $diff = round($delivered - $ordered, 3);

                if (abs($diff) <= 0.001) {
                    $exactCount++;
                } elseif ($diff < -0.001) {
                    $shortReturnCount++;
                    $shortQty = abs($diff);
                    $totalShortQty += $shortQty;
                    $impactRp = round($shortQty * (float) $item->unit_sell_price, 2);
                    $shortValueRp += $impactRp;

                    $discrepancies[] = [
                        'order_id' => $order->id,
                        'nota_number' => $order->nota_number ?? $order->order_number,
                        'customer_name' => $order->customer?->name ?? '-',
                        'delivery_date' => $order->delivery_date->toDateString(),
                        'item_name' => $itemName,
                        'unit' => $item->unit,
                        'ordered_qty' => $ordered,
                        'delivered_qty' => $delivered,
                        'diff_qty' => $diff,
                        'type' => 'short_return',
                        'impact_rp' => $impactRp,
                        'notes' => $item->notes,
                    ];
                } else {
                    $overCount++;
                    $impactRp = round($diff * (float) $item->unit_sell_price, 2);

                    $discrepancies[] = [
                        'order_id' => $order->id,
                        'nota_number' => $order->nota_number ?? $order->order_number,
                        'customer_name' => $order->customer?->name ?? '-',
                        'delivery_date' => $order->delivery_date->toDateString(),
                        'item_name' => $itemName,
                        'unit' => $item->unit,
                        'ordered_qty' => $ordered,
                        'delivered_qty' => $delivered,
                        'diff_qty' => $diff,
                        'type' => 'over_weight',
                        'impact_rp' => $impactRp,
                        'notes' => $item->notes,
                    ];
                }
            }
        }

        $totalDeliveredLines = $exactCount + $shortReturnCount + $overCount;
        $fulfillmentAccuracyPct = $totalDeliveredLines > 0
            ? round((($exactCount + $overCount) / $totalDeliveredLines) * 100, 1)
            : null;
        $returnLineRatePct = $totalDeliveredLines > 0
            ? round(($shortReturnCount / $totalDeliveredLines) * 100, 1)
            : null;
        $returnVolumeRatePct = $totalOrderedQty > 0
            ? round(($totalShortQty / $totalOrderedQty) * 100, 2)
            : null;

        usort($discrepancies, static function (array $a, array $b): int {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'short_return' ? -1 : 1;
            }

            return $b['impact_rp'] <=> $a['impact_rp'];
        });

        $revisionsCount = 0;
        $approvedRevisionsCount = 0;
        $pendingRevisionsCount = 0;
        $rejectedRevisionsCount = 0;
        $revisedOrderIds = [];
        $revisedLinesCount = 0;
        $revisionNetValueRp = 0.0;
        $revisionEntries = [];

        if ($includeRevisions && ($deliveredOrderIds !== [] || $pipelineOrderCount > 0)) {
            $revQuery = DB::table('order_revisions as r')
                ->join('supply_orders as so', static function (JoinClause $join): void {
                    $join->on('so.id', '=', 'r.supply_order_id')
                        ->whereNull('so.deleted_at');
                })
                ->leftJoin('customers as c', 'c.id', '=', 'so.customer_id')
                ->where(static function ($q) use ($deliveredOrderIds, $start, $endExclusive): void {
                    if ($deliveredOrderIds !== []) {
                        $q->whereIn('r.supply_order_id', $deliveredOrderIds)
                            ->orWhere(static function ($inner) use ($start, $endExclusive): void {
                                $inner->where('so.delivery_date', '>=', $start)
                                    ->where('so.delivery_date', '<', $endExclusive);
                            });
                    } else {
                        $q->where('so.delivery_date', '>=', $start)
                            ->where('so.delivery_date', '<', $endExclusive);
                    }
                });

            if ($selectedCustomerId !== null) {
                $revQuery->where('so.customer_id', $selectedCustomerId);
            }

            $revisionRows = $revQuery
                ->orderByDesc('r.id')
                ->get([
                    'r.id',
                    'r.supply_order_id',
                    'r.version',
                    'r.status',
                    'r.source',
                    'r.message',
                    'r.reason',
                    'r.changes',
                    'r.created_at',
                    'so.order_number',
                    'so.nota_number',
                    'so.delivery_date',
                    'c.name as customer_name',
                ]);

            foreach ($revisionRows as $rev) {
                $revisionsCount++;
                $revisedOrderIds[(int) $rev->supply_order_id] = true;
                $status = (string) $rev->status;
                if ($status === 'approved') {
                    $approvedRevisionsCount++;
                } elseif ($status === 'pending') {
                    $pendingRevisionsCount++;
                } elseif ($status === 'rejected') {
                    $rejectedRevisionsCount++;
                }

                $decodedChanges = json_decode((string) $rev->changes, true);
                $changesList = is_array($decodedChanges) ? $decodedChanges : [];
                $netDiff = 0.0;
                $summaryChanges = [];
                foreach ($changesList as $ch) {
                    if (! is_array($ch)) {
                        continue;
                    }
                    $diffRp = round((float) ($ch['difference'] ?? 0), 2);
                    $netDiff += $diffRp;
                    $summaryChanges[] = [
                        'name' => (string) ($ch['name'] ?? '-'),
                        'unit' => (string) ($ch['unit'] ?? ''),
                        'action' => (string) ($ch['action'] ?? 'set'),
                        'old' => round((float) ($ch['old'] ?? 0), 3),
                        'after' => round((float) ($ch['after'] ?? 0), 3),
                        'delta' => round((float) ($ch['delta'] ?? 0), 3),
                        'difference' => $diffRp,
                    ];
                }
                if ($status === 'approved') {
                    $revisedLinesCount += count($summaryChanges);
                    $revisionNetValueRp += $netDiff;
                }

                if (count($revisionEntries) < 8) {
                    $revisionEntries[] = [
                        'id' => (int) $rev->id,
                        'order_id' => (int) $rev->supply_order_id,
                        'order_number' => (string) $rev->order_number,
                        'nota_number' => (string) ($rev->nota_number ?: $rev->order_number),
                        'customer_name' => (string) ($rev->customer_name ?: '-'),
                        'delivery_date' => $rev->delivery_date ? Carbon::parse((string) $rev->delivery_date)->toDateString() : '-',
                        'version' => (int) $rev->version,
                        'status' => $status,
                        'source' => (string) $rev->source,
                        'message' => (string) $rev->message,
                        'reason' => $rev->reason !== null ? (string) $rev->reason : null,
                        'changes_count' => count($summaryChanges),
                        'net_difference_rp' => round($netDiff, 2),
                        'created_at' => $rev->created_at ? Carbon::parse((string) $rev->created_at)->locale('id')->translatedFormat('d M Y H:i') : '-',
                        'changes' => $summaryChanges,
                    ];
                }
            }
        }

        return [
            'delivered_lines_count' => $totalDeliveredLines,
            'exact_count' => $exactCount,
            'short_return_count' => $shortReturnCount,
            'over_count' => $overCount,
            'fulfillment_accuracy_pct' => $fulfillmentAccuracyPct,
            'return_line_rate_pct' => $returnLineRatePct,
            'return_volume_rate_pct' => $returnVolumeRatePct,
            'total_short_qty' => round($totalShortQty, 3),
            'short_value_rp' => round($shortValueRp, 2),
            'discrepancies' => array_slice($discrepancies, 0, 8),
            'revisions_count' => $revisionsCount,
            'approved_revisions_count' => $approvedRevisionsCount,
            'pending_revisions_count' => $pendingRevisionsCount,
            'rejected_revisions_count' => $rejectedRevisionsCount,
            'revised_orders_count' => count($revisedOrderIds),
            'revised_lines_count' => $revisedLinesCount,
            'revision_net_value_rp' => round($revisionNetValueRp, 2),
            'revision_entries' => $revisionEntries,
        ];
    }
}
