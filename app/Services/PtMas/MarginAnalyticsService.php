<?php

namespace App\Services\PtMas;

use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use Illuminate\Support\Carbon;

class MarginAnalyticsService
{
    /**
     * Susun ringkasan omzet kontrak, modal beli pasar, beban operasional, laba bersih,
     * serta 4 panel BI visual (tren harga pasar vs kontrak, margin per RS, top item, & rasio retur).
     *
     * @return array<string, mixed>
     */
    public function summary(?string $period = null): array
    {
        $resolvedPeriod = ($period && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period))
            ? $period
            : now()->format('Y-m');

        $periodDate = Carbon::createFromFormat('!Y-m', $resolvedPeriod);
        $start = $periodDate->copy()->startOfMonth()->toDateString();
        $end = $periodDate->copy()->endOfMonth()->toDateString();

        $allActiveOrders = SupplyOrder::query()
            ->with(['customer:id,name,city', 'items.ingredient:id,name,unit'])
            ->where('status', '!=', 'cancelled')
            ->whereDate('delivery_date', '>=', $start)
            ->whereDate('delivery_date', '<=', $end)
            ->get();

        // Pisahkan realisasi keuangan (delivered) dari order pipeline (pending/confirmed/preparing) agar konsisten dengan Invoice Bulanan
        $orders = $allActiveOrders->where('status', 'delivered')->values();
        $pipelineOrders = $allActiveOrders->whereIn('status', ['pending', 'confirmed', 'preparing'])->values();

        $totalRevenue = round((float) $orders->sum('total_sell_amount'), 2);
        $totalCogs = round((float) $orders->sum('total_cost_amount'), 2);
        $grossProfit = round($totalRevenue - $totalCogs, 2);
        $pipelineRevenue = round((float) $pipelineOrders->sum('total_sell_amount'), 2);

        $expenses = OperationalExpense::query()
            ->whereDate('expense_date', '>=', $start)
            ->whereDate('expense_date', '<=', $end)
            ->latest('expense_date')
            ->latest('id')
            ->get();

        $totalExpenses = round((float) $expenses->sum('amount'), 2);
        $netProfit = round($grossProfit - $totalExpenses, 2);

        $grossMarginPct = $totalRevenue > 0 ? round(($grossProfit / $totalRevenue) * 100, 1) : 0.0;
        $netMarginPct = $totalRevenue > 0 ? round(($netProfit / $totalRevenue) * 100, 1) : 0.0;

        $revenueByHospital = $orders
            ->groupBy('customer_id')
            ->map(static function ($group): array {
                /** @var SupplyOrder $first */
                $first = $group->first();
                $rev = round((float) $group->sum('total_sell_amount'), 2);
                $cost = round((float) $group->sum('total_cost_amount'), 2);
                $margin = round($rev - $cost, 2);

                return [
                    'customer_id' => $first->customer_id,
                    'customer_name' => $first->customer?->name ?? '-',
                    'city' => $first->customer?->city ?? '-',
                    'orders_count' => $group->count(),
                    'revenue' => $rev,
                    'cogs' => $cost,
                    'margin' => $margin,
                    'margin_pct' => $rev > 0 ? round(($margin / $rev) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('revenue')
            ->values()
            ->all();

        // BI #1: Perbandingan & Tren Time-Series Harga Beli Pasar vs Harga Kontrak
        $watchedIds = IngredientPriceLog::query()
            ->where('price_type', 'buy_market')
            ->select('ingredient_id')
            ->distinct()
            ->limit(6)
            ->pluck('ingredient_id')
            ->all();

        $prices = PricePeriodService::pricesOn(min(today()->toDateString(), $end));
        $watchedItems = Ingredient::query()
            ->whereIn('id', $watchedIds)
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'standard_price']);

        if ($watchedItems->isEmpty()) {
            $watchedItems = Ingredient::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->limit(6)
                ->get(['id', 'name', 'unit', 'standard_price']);
        }

        $priceComparisonChart = [
            'labels' => $watchedItems->map(static fn (Ingredient $i): string => "{$i->name} ({$i->unit})")->values()->all(),
            'sellPrices' => $watchedItems->map(static fn (Ingredient $i): ?float => $prices[$i->id]['price'] ?? null)->values()->all(),
            'buyPrices' => $watchedItems->map(static fn (Ingredient $i): float => round((float) ($i->standard_price ?? 0), 2))->values()->all(),
        ];

        $marketTrendAnalytics = $this->buildMarketTrendAnalytics($watchedItems->all(), $prices);

        // BI #3: Top 8 Item Terlaris (dihitung terpisah per metrik sebelum dipotong top 8)
        $topItemsByMetric = $this->buildTopItemsByMetric($orders->all());
        $topItems = $topItemsByMetric['revenue'];

        // BI #4: Analisis Rasio Retur & Akurasi Timbang Pengiriman
        $fulfillmentAnalytics = $this->buildFulfillmentReturnAnalytics($orders->all());

        $recentPriceLogs = IngredientPriceLog::query()
            ->with(['ingredient:id,name,unit', 'changer:id,name'])
            ->latest('recorded_at')
            ->latest('id')
            ->limit(15)
            ->get()
            ->map(static fn (IngredientPriceLog $log): array => [
                'id' => $log->id,
                'ingredient_name' => $log->ingredient?->name ?? '-',
                'unit' => $log->ingredient?->unit ?? '',
                'price_type' => $log->price_type,
                'old_price' => (float) $log->old_price,
                'new_price' => (float) $log->new_price,
                'delta' => round((float) $log->new_price - (float) $log->old_price, 2),
                'changed_by' => $log->changer?->name ?? 'Sistem',
                'reason' => $log->reason ?? '-',
                'recorded_at' => $log->recorded_at?->locale('id')->translatedFormat('d M Y H:i') ?? '-',
            ])
            ->values()
            ->all();

        $expensesList = $expenses->map(static fn (OperationalExpense $e): array => [
            'id' => $e->id,
            'expense_date' => $e->expense_date->toDateString(),
            'category' => $e->category,
            'description' => $e->description,
            'amount' => (float) $e->amount,
        ])->values()->all();

        $volatileOptions = Ingredient::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(150)
            ->get(['id', 'name', 'unit', 'standard_price'])
            ->map(static fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'standard_price' => (float) ($i->standard_price ?? 0),
                'selling_price' => $prices[$i->id]['price'] ?? null,
            ])
            ->values()
            ->all();

        return [
            'period' => $resolvedPeriod,
            'summary' => [
                'total_revenue' => $totalRevenue,
                'total_cogs' => $totalCogs,
                'gross_profit' => $grossProfit,
                'gross_margin_pct' => $grossMarginPct,
                'total_expenses' => $totalExpenses,
                'net_profit' => $netProfit,
                'net_margin_pct' => $netMarginPct,
                'order_count' => $orders->count(),
                'pipeline_order_count' => $pipelineOrders->count(),
                'pipeline_revenue' => $pipelineRevenue,
                'pending_intakes' => OrderIntake::query()->where('status', 'needs_review')->count(),
                'unbilled_notas' => SupplyOrder::query()->whereNull('monthly_invoice_id')->where('status', 'delivered')->count(),
            ],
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
    }

    /**
     * Susun kurva tren kronologis harga beli pasar vs garis datar harga kontrak RS per komoditas.
     *
     * @param  list<Ingredient>  $watchedItems
     * @return list<array<string, mixed>>
     */
    private function buildMarketTrendAnalytics(array $watchedItems, array $prices): array
    {
        if ($watchedItems === []) {
            return [];
        }

        $ids = array_map(static fn (Ingredient $i): int => $i->id, $watchedItems);
        $logsByIngredient = IngredientPriceLog::query()
            ->whereIn('ingredient_id', $ids)
            ->where('price_type', 'buy_market')
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get(['ingredient_id', 'old_price', 'new_price', 'recorded_at'])
            ->groupBy('ingredient_id');

        $series = [];

        foreach ($watchedItems as $ing) {
            $contractPrice = $prices[$ing->id]['price'] ?? null;
            $currentBuy = round((float) ($ing->standard_price ?? 0), 2);
            $logs = $logsByIngredient->get($ing->id, collect());

            $points = [];
            if ($logs->isNotEmpty()) {
                /** @var IngredientPriceLog $firstLog */
                $firstLog = $logs->first();
                $initialDate = $firstLog->recorded_at
                    ? $firstLog->recorded_at->copy()->subDays(3)->locale('id')->translatedFormat('d M')
                    : 'Awal';
                $points[] = [
                    'label' => $initialDate,
                    'buy_price' => round((float) $firstLog->old_price, 2),
                    'contract_price' => $contractPrice,
                ];

                foreach ($logs as $log) {
                    $points[] = [
                        'label' => $log->recorded_at?->locale('id')->translatedFormat('d M') ?? '-',
                        'buy_price' => round((float) $log->new_price, 2),
                        'contract_price' => $contractPrice,
                    ];
                }
            } else {
                $points[] = [
                    'label' => now()->locale('id')->translatedFormat('d M'),
                    'buy_price' => $currentBuy,
                    'contract_price' => $contractPrice,
                ];
            }

            $startBuy = (float) ($points[0]['buy_price'] ?? $currentBuy);
            $latestBuy = (float) ($points[count($points) - 1]['buy_price'] ?? $currentBuy);
            $buyChangePct = $startBuy > 0 ? round((($latestBuy - $startBuy) / $startBuy) * 100, 1) : 0.0;
            $spreadRp = $contractPrice === null ? null : round($contractPrice - $latestBuy, 2);
            $spreadPct = $contractPrice > 0 ? round(($spreadRp / $contractPrice) * 100, 1) : 0.0;

            $marginAlert = 'safe';
            if ($contractPrice === null) {
                $marginAlert = 'unpriced';
                $spreadPct = null;
            } elseif ($spreadPct < 10.0) {
                $marginAlert = 'danger';
            } elseif ($spreadPct < 18.0) {
                $marginAlert = 'warning';
            }

            $series[] = [
                'ingredient_id' => $ing->id,
                'name' => $ing->name,
                'unit' => $ing->unit,
                'contract_price' => $contractPrice,
                'start_buy_price' => $startBuy,
                'current_buy_price' => $latestBuy,
                'buy_change_pct' => $buyChangePct,
                'spread_rp' => $spreadRp,
                'spread_pct' => $spreadPct,
                'margin_alert' => $marginAlert,
                'points' => $points,
            ];
        }

        return $series;
    }

    /**
     * Agregasi top 8 komoditas terpisah per metrik (omzet kontrak, margin kotor, dan volume kirim).
     *
     * @param  list<SupplyOrder>  $orders
     * @return array{revenue: list<array<string, mixed>>, margin: list<array<string, mixed>>, qty: list<array<string, mixed>>}
     */
    private function buildTopItemsByMetric(array $orders): array
    {
        $buckets = [];

        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                /** @var SupplyOrderItem $item */
                $name = $item->ingredient?->name ?? $item->raw_item_name;
                $unit = $item->unit;
                $key = ($item->ingredient_id !== null ? 'id:'.$item->ingredient_id : 'raw:'.strtolower($name)).'|'.$unit;

                if (! isset($buckets[$key])) {
                    $buckets[$key] = [
                        'name' => $name,
                        'unit' => $unit,
                        'total_qty' => 0.0,
                        'total_revenue' => 0.0,
                        'total_cost' => 0.0,
                        'order_ids' => [],
                    ];
                }

                $effQty = $item->effectiveQuantity();
                $buckets[$key]['total_qty'] += $effQty;
                $buckets[$key]['total_revenue'] += (float) $item->subtotal_sell;
                $buckets[$key]['total_cost'] += (float) $item->subtotal_cost;
                $buckets[$key]['order_ids'][$order->id] = true;
            }
        }

        $rows = [];
        foreach ($buckets as $b) {
            $rev = round($b['total_revenue'], 2);
            $cost = round($b['total_cost'], 2);
            $margin = round($rev - $cost, 2);

            $rows[] = [
                'name' => $b['name'],
                'unit' => $b['unit'],
                'total_qty' => round($b['total_qty'], 2),
                'total_revenue' => $rev,
                'total_cost' => $cost,
                'total_margin' => $margin,
                'margin_pct' => $rev > 0 ? round(($margin / $rev) * 100, 1) : 0.0,
                'orders_count' => count($b['order_ids']),
            ];
        }

        $byRevenue = $rows;
        usort($byRevenue, static fn (array $a, array $b): int => $b['total_revenue'] <=> $a['total_revenue']);

        $byMargin = $rows;
        usort($byMargin, static fn (array $a, array $b): int => $b['total_margin'] <=> $a['total_margin']);

        $byQty = $rows;
        usort($byQty, static fn (array $a, array $b): int => $b['total_qty'] <=> $a['total_qty']);

        return [
            'revenue' => array_slice($byRevenue, 0, 8),
            'margin' => array_slice($byMargin, 0, 8),
            'qty' => array_slice($byQty, 0, 8),
        ];
    }

    /**
     * Hitung rasio retur / kurang kirim dan akurasi timbang aktual vs PO pada pengiriman terselesaikan.
     *
     * @param  list<SupplyOrder>  $orders
     * @return array<string, mixed>
     */
    private function buildFulfillmentReturnAnalytics(array $orders): array
    {
        $exactCount = 0;
        $shortReturnCount = 0;
        $overCount = 0;
        $totalOrderedQty = 0.0;
        $totalDeliveredQty = 0.0;
        $totalShortQty = 0.0;
        $shortValueRp = 0.0;
        $discrepancies = [];

        foreach ($orders as $order) {
            if ($order->status !== 'delivered') {
                continue;
            }

            foreach ($order->items as $item) {
                /** @var SupplyOrderItem $item */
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
                        'item_name' => $item->ingredient?->name ?? $item->raw_item_name,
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
                        'item_name' => $item->ingredient?->name ?? $item->raw_item_name,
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
        // Akurasi berbasis baris pengiriman agar tidak mencampur satuan berbeda (kg + ikat + pcs)
        $fulfillmentAccuracyPct = $totalDeliveredLines > 0
            ? round((($exactCount + $overCount) / $totalDeliveredLines) * 100, 1)
            : 100.0;
        $returnLineRatePct = $totalDeliveredLines > 0
            ? round(($shortReturnCount / $totalDeliveredLines) * 100, 1)
            : 0.0;
        $returnVolumeRatePct = $totalOrderedQty > 0
            ? round(($totalShortQty / $totalOrderedQty) * 100, 2)
            : 0.0;

        // Urutkan retur/kurang kirim di atas agar owner langsung melihat anomali terpenting
        usort($discrepancies, static function (array $a, array $b): int {
            if ($a['type'] !== $b['type']) {
                return $a['type'] === 'short_return' ? -1 : 1;
            }

            return $b['impact_rp'] <=> $a['impact_rp'];
        });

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
        ];
    }
}
