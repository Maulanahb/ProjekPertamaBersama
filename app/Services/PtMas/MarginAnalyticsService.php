<?php

namespace App\Services\PtMas;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\MonthlyInvoice;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Services\UnitConverter;
use Illuminate\Database\Eloquent\Builder;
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
        'safe' => 8,
    ];

    /**
     * Susun ringkasan omzet kontrak, estimasi HPP pilot, beban operasional, rekonsiliasi waktu,
     * laporan 3 tingkat (Usaha, RS, Barang), riwayat & indikator risiko harga beli, serta 4 grafik BI.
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
        $activePriceAsOf = min(today()->toDateString(), $end);

        $orders = SupplyOrder::query()
            ->with(['customer:id,name,city', 'intake:id,external_po_number', 'items.ingredient:id,name,unit'])
            ->where('status', 'delivered')
            ->realizedInPeriod($start, $end)
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        $pipelineOrders = SupplyOrder::query()
            ->whereIn('status', ['pending', 'confirmed', 'preparing'])
            ->whereDate('delivery_date', '>=', $start)
            ->whereDate('delivery_date', '<=', $end)
            ->get(['id', 'total_sell_amount']);

        $pipelineRevenue = round((float) $pipelineOrders->sum('total_sell_amount'), 2);

        $expenses = OperationalExpense::query()
            ->with('creator:id,name')
            ->whereDate('expense_date', '>=', $start)
            ->whereDate('expense_date', '<=', $end)
            ->latest('expense_date')
            ->latest('id')
            ->get();

        $totalExpenses = round((float) $expenses->sum('amount'), 2);

        $activePricePeriod = DB::table('price_periods')
            ->whereNotNull('published_at')
            ->where('starts_on', '<=', $activePriceAsOf)
            ->latest('starts_on')
            ->first(['id', 'starts_on', 'ends_on', 'prices']);

        $prices = $activePricePeriod
            ? json_decode((string) $activePricePeriod->prices, true, 512, JSON_THROW_ON_ERROR)
            : [];
        $activePricePeriodLabel = $activePricePeriod
            ? "{$activePricePeriod->starts_on} s.d. {$activePricePeriod->ends_on}"
            : null;

        $allConfirmedReceiptDetails = $this->loadConfirmedReceiptDetailsUpTo($end);
        $purchaseReceiptDetails = $allConfirmedReceiptDetails
            ->filter(static fn (MaterialReceiptDetail $detail): bool => $detail->receipt instanceof MaterialReceipt && $detail->receipt->effectivePurchaseDate()->toDateString() <= $end)
            ->values();
        $physicalReceiptDetails = $allConfirmedReceiptDetails
            ->filter(static fn (MaterialReceiptDetail $detail): bool => $detail->condition instanceof MaterialCondition && $detail->condition->isAccepted() && $detail->receipt instanceof MaterialReceipt && ($detail->receipt->receipt_date?->toDateString() ?? '9999-12-31') <= $end)
            ->values();
        $ownerReport = $this->buildOwnerReport($orders, $totalExpenses, $physicalReceiptDetails);
        $business = $ownerReport['business'];
        $timeReconciliation = $this->buildTimeReconciliation(
            $resolvedPeriod,
            $start,
            $end,
            (float) $business['total_revenue'],
            $orders->count(),
            $totalExpenses,
            $expenses->count(),
        );
        $purchasePriceAnalytics = $this->buildPurchasePriceAnalytics(
            $start,
            $end,
            $activePriceAsOf,
            $activePricePeriodLabel,
            $prices,
            $orders,
            $purchaseReceiptDetails,
        );

        $revenueByHospital = array_map(static fn (array $row): array => [
            'customer_id' => $row['customer_id'],
            'customer_name' => $row['customer_name'],
            'city' => $row['city'],
            'orders_count' => $row['orders_count'],
            'revenue' => $row['revenue'],
            'cogs' => $row['is_cost_complete'] ? (float) $row['estimated_cogs'] : null,
            'known_cogs' => (float) $row['known_cogs'],
            'margin' => $row['is_cost_complete'] ? (float) $row['estimated_gross_profit'] : null,
            'margin_pct' => $row['is_cost_complete'] ? (float) $row['estimated_gross_margin_pct'] : null,
            'is_cost_complete' => $row['is_cost_complete'],
        ], $ownerReport['by_hospital']);

        // BI #1: Perbandingan & Tren Time-Series Harga Beli Pasar vs Harga Kontrak
        $watchedIds = IngredientPriceLog::query()
            ->where('price_type', 'buy_market')
            ->select('ingredient_id')
            ->distinct()
            ->limit(6)
            ->pluck('ingredient_id')
            ->all();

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
            'sellPrices' => $watchedItems->map(static fn (Ingredient $i): ?float => isset($prices[$i->id]['price']) ? (float) $prices[$i->id]['price'] : null)->values()->all(),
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
            'created_by_name' => $e->creator?->name ?? 'Sistem',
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
                'selling_price' => isset($prices[$i->id]['price']) ? (float) $prices[$i->id]['price'] : null,
            ])
            ->values()
            ->all();

        $totalRevenue = (float) $business['total_revenue'];
        $grossProfit = $business['estimated_gross_profit'];
        $grossMarginPct = $business['estimated_gross_margin_pct'];
        $operatingProfit = $business['estimated_operating_profit'];
        $operatingMarginPct = $business['estimated_operating_margin_pct'];

        return [
            'period' => $resolvedPeriod,
            'summary' => [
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
                'pipeline_order_count' => $pipelineOrders->count(),
                'pipeline_revenue' => $pipelineRevenue,
                'pending_intakes' => OrderIntake::query()->where('status', 'needs_review')->count(),
                'unbilled_notas' => SupplyOrder::query()->whereNull('monthly_invoice_id')->where('status', 'delivered')->count(),
                'cash_in_total' => $timeReconciliation['cash_in_total'],
                'cash_in_count' => $timeReconciliation['cash_in_count'],
                'period_end_receivables_total' => $timeReconciliation['period_end_receivables_total'],
                'period_end_receivables_count' => $timeReconciliation['period_end_receivables_count'],
                'period_purchases_total' => $timeReconciliation['period_purchases_total'],
                'period_purchases_count' => $timeReconciliation['period_purchases_count'],
                'purchases_missing_price_count' => $timeReconciliation['purchases_missing_price_count'],
                'purchases_fallback_receipt_date_count' => $timeReconciliation['purchases_fallback_receipt_date_count'],
            ],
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
    }

    /**
     * Filter penerimaan berdasarkan tanggal beli efektif (purchase_date -> PO order_date -> receipt_date).
     *
     * @param  Builder<MaterialReceipt>  $query
     */
    private function applyEffectivePurchaseDateFilter(Builder $query, ?string $start, string $end): void
    {
        $query->where(static function (Builder $outer) use ($start, $end): void {
            $outer->where(static function (Builder $byPurchase) use ($start, $end): void {
                $byPurchase->whereNotNull('purchase_date')
                    ->whereDate('purchase_date', '<=', $end);
                if ($start !== null) {
                    $byPurchase->whereDate('purchase_date', '>=', $start);
                }
            })->orWhere(static function (Builder $byPo) use ($start, $end): void {
                $byPo->whereNull('purchase_date')
                    ->whereHas('purchaseOrder', static function (Builder $po) use ($start, $end): void {
                        $po->whereNotNull('order_date')
                            ->whereDate('order_date', '<=', $end);
                        if ($start !== null) {
                            $po->whereDate('order_date', '>=', $start);
                        }
                    });
            })->orWhere(static function (Builder $byReceipt) use ($start, $end): void {
                $byReceipt->whereNull('purchase_date')
                    ->whereDoesntHave('purchaseOrder', static fn (Builder $po): Builder => $po->whereNotNull('order_date'))
                    ->whereDate('receipt_date', '<=', $end);
                if ($start !== null) {
                    $byReceipt->whereDate('receipt_date', '>=', $start);
                }
            });
        });
    }

    /**
     * Muat rincian penerimaan terkonfirmasi yang relevan sampai akhir periode
     * (tanggal beli efektif <= $end atau tanggal terima fisik <= $end) dalam satu kueri.
     *
     * @return Collection<int, MaterialReceiptDetail>
     */
    private function loadConfirmedReceiptDetailsUpTo(string $end): Collection
    {
        return MaterialReceiptDetail::query()
            ->select(['id', 'material_receipt_id', 'ingredient_id', 'quantity', 'unit', 'unit_price', 'condition'])
            ->with([
                'receipt:id,purchase_order_id,supplier_id,supplier_name_snapshot,receipt_number,receipt_date,purchase_date,confirmed_at',
                'receipt.supplier:id,name',
                'receipt.purchaseOrder:id,vendor_id,order_date',
                'receipt.purchaseOrder.vendor:id,name',
            ])
            ->whereHas('receipt', function (Builder $query) use ($end): void {
                $query->whereIn('status', MaterialReceiptStatus::confirmedValues())
                    ->where(function (Builder $dateScope) use ($end): void {
                        $dateScope->where(function (Builder $byPurchase) use ($end): void {
                            $this->applyEffectivePurchaseDateFilter($byPurchase, null, $end);
                        })->orWhereDate('receipt_date', '<=', $end);
                    });
            })
            ->where('quantity', '>', 0)
            ->get();
    }

    /**
     * @param  Collection<int, SupplyOrder>  $orders
     * @param  Collection<int, MaterialReceiptDetail>  $confirmedReceiptDetails
     * @return array<string, mixed>
     */
    private function buildOwnerReport(Collection $orders, float $totalExpenses, Collection $confirmedReceiptDetails): array
    {
        $sortedDetails = $confirmedReceiptDetails
            ->filter(static fn (MaterialReceiptDetail $detail): bool => $detail->condition instanceof MaterialCondition && $detail->condition->isAccepted())
            ->sortByDesc(static function (MaterialReceiptDetail $detail): string {
                $receipt = $detail->receipt;
                $date = $receipt instanceof MaterialReceipt ? ($receipt->receipt_date?->toDateString() ?? '0000-01-01') : '0000-01-01';
                $confirmed = $receipt?->confirmed_at?->toIso8601String() ?? '';

                return "{$date}|{$confirmed}|".str_pad((string) $detail->material_receipt_id, 10, '0', STR_PAD_LEFT).'|'.str_pad((string) $detail->id, 10, '0', STR_PAD_LEFT);
            })
            ->values();

        $totalRevenue = 0.0;
        $knownCogs = 0.0;
        $incompleteLines = 0;
        $incompleteRevenue = 0.0;

        $hospitals = [];
        $items = [];
        $latestRealizationByIngredient = [];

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

            if (! isset($hospitals[$customerId])) {
                $hospitals[$customerId] = [
                    'customer_id' => $customerId,
                    'customer_name' => $customerName,
                    'city' => $customerCity,
                    'order_ids' => [],
                    'revenue' => 0.0,
                    'known_cogs' => 0.0,
                    'incomplete_lines_count' => 0,
                    'items' => [],
                    'notas' => [],
                ];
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

                $totalRevenue += $orderRevenue;
                $hospitals[$customerId]['revenue'] += $orderRevenue;

                if ($orderComplete) {
                    $knownCogs += $orderKnownCogs;
                    $hospitals[$customerId]['known_cogs'] += $orderKnownCogs;
                } else {
                    $incompleteLines++;
                    $incompleteRevenue += $orderRevenue;
                    $hospitals[$customerId]['incomplete_lines_count']++;
                }
            } else {
                foreach ($order->items as $item) {
                    /** @var SupplyOrderItem $item */
                    $itemName = $item->ingredient?->name ?? $item->raw_item_name;
                    $itemUnit = (string) $item->unit;
                    $itemKey = ($item->ingredient_id !== null ? 'id:'.$item->ingredient_id : 'raw:'.strtolower($itemName)).'|'.$itemUnit;
                    $effQty = round($item->effectiveQuantity(), 3);
                    $sell = round((float) $item->subtotal_sell, 2);
                    $isComplete = $item->hasCompleteCost();
                    $cost = $isComplete ? round((float) $item->subtotal_cost, 2) : null;

                    $totalRevenue += $sell;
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
                    }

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

        $totalRevenue = round($totalRevenue, 2);
        $knownCogs = round($knownCogs, 2);
        $businessComplete = $incompleteLines === 0;
        $businessGrossProfit = $businessComplete ? round($totalRevenue - $knownCogs, 2) : null;
        $businessGrossMarginPct = ($businessComplete && $totalRevenue > 0)
            ? round(($businessGrossProfit / $totalRevenue) * 100, 2)
            : ($businessComplete ? 0.0 : null);
        $operatingProfit = $businessComplete ? round((float) $businessGrossProfit - $totalExpenses, 2) : null;
        $operatingMarginPct = ($businessComplete && $totalRevenue > 0)
            ? round(($operatingProfit / $totalRevenue) * 100, 2)
            : ($businessComplete ? 0.0 : null);

        $byHospital = [];
        foreach ($hospitals as $h) {
            $rev = round($h['revenue'], 2);
            $hKnownCogs = round($h['known_cogs'], 2);
            $complete = $h['incomplete_lines_count'] === 0;
            $gross = $complete ? round($rev - $hKnownCogs, 2) : null;
            $marginPct = ($complete && $rev > 0) ? round(($gross / $rev) * 100, 2) : ($complete ? 0.0 : null);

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
                    'estimated_gross_margin_pct' => ($iComplete && $iRev > 0) ? round(($iGross / $iRev) * 100, 2) : ($iComplete ? 0.0 : null),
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
                'revenue' => $rev,
                'estimated_cogs' => $complete ? $hKnownCogs : null,
                'known_cogs' => $hKnownCogs,
                'estimated_gross_profit' => $gross,
                'estimated_gross_margin_pct' => $marginPct,
                'is_cost_complete' => $complete,
                'incomplete_lines_count' => $h['incomplete_lines_count'],
                'items' => $hospitalItems,
                'notas' => $h['notas'],
            ];
        }
        usort($byHospital, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        $purchaseSourcesByIngredient = [];
        foreach ($sortedDetails as $detail) {
            $ingId = (int) $detail->ingredient_id;
            $latestDate = $latestRealizationByIngredient[$ingId] ?? null;
            if ($ingId <= 0 || $latestDate === null || (isset($purchaseSourcesByIngredient[$ingId]) && count($purchaseSourcesByIngredient[$ingId]) >= 8)) {
                continue;
            }
            $receipt = $detail->receipt;
            if (! $receipt instanceof MaterialReceipt) {
                continue;
            }
            $receiptDate = $receipt->receipt_date?->toDateString();
            if ($receiptDate === null || $receiptDate > $latestDate) {
                continue;
            }
            $purchaseDate = $receipt->effectivePurchaseDate()->toDateString();

            $purchaseSourcesByIngredient[$ingId][] = [
                'receipt_id' => $receipt->id,
                'receipt_number' => $receipt->receipt_number,
                'purchase_date' => $purchaseDate,
                'receipt_date' => $receiptDate,
                'supplier_name' => $receipt->resolvedSupplierName() ?? 'Pembelian Pasar Langsung',
                'quantity' => round((float) $detail->quantity, 3),
                'unit' => (string) $detail->unit,
                'unit_price' => $detail->unit_price !== null ? round((float) $detail->unit_price, 2) : null,
                'receipt_url' => route('material-receipts.show', $receipt),
            ];
        }

        $byItem = [];
        foreach ($items as $it) {
            $rev = round($it['revenue'], 2);
            $itKnownCogs = round($it['known_cogs'], 2);
            $complete = $it['incomplete_lines_count'] === 0;
            $gross = $complete ? round($rev - $itKnownCogs, 2) : null;
            $marginPct = ($complete && $rev > 0) ? round(($gross / $rev) * 100, 2) : ($complete ? 0.0 : null);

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
                    'estimated_gross_margin_pct' => ($ihComplete && $ihRev > 0) ? round(($ihGross / $ihRev) * 100, 2) : ($ihComplete ? 0.0 : null),
                    'is_cost_complete' => $ihComplete,
                    'incomplete_lines_count' => $ih['incomplete_lines_count'],
                ];
            }
            usort($itemHospitals, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

            $ingId = $it['ingredient_id'] !== null ? (int) $it['ingredient_id'] : 0;
            $byItem[] = [
                'item_key' => $it['item_key'],
                'ingredient_id' => $it['ingredient_id'],
                'name' => $it['name'],
                'unit' => $it['unit'],
                'qty' => round($it['qty'], 3),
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
                'physical_allocation_available' => false,
                'physical_allocation_note' => 'Alokasi fisik per pesanan (FR-04/FR-05) belum tersedia; daftar ini hanya menampilkan riwayat penerimaan layak terkonfirmasi sampai tanggal realisasi terakhir periode.',
                'purchase_sources' => $ingId > 0 ? ($purchaseSourcesByIngredient[$ingId] ?? []) : [],
            ];
        }
        usort($byItem, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        return [
            'hpp_method_label' => 'Estimasi (Rata-rata Tertimbang Bergerak — Pilot IAS 2)',
            'business' => [
                'total_revenue' => $totalRevenue,
                'estimated_cogs' => $businessComplete ? $knownCogs : null,
                'known_cogs' => $knownCogs,
                'estimated_gross_profit' => $businessGrossProfit,
                'estimated_gross_margin_pct' => $businessGrossMarginPct,
                'operational_expenses' => $totalExpenses,
                'estimated_operating_profit' => $operatingProfit,
                'estimated_operating_margin_pct' => $operatingMarginPct,
                'is_cost_complete' => $businessComplete,
                'incomplete_lines_count' => $incompleteLines,
                'incomplete_revenue' => round($incompleteRevenue, 2),
                'orders_count' => $orders->count(),
            ],
            'by_hospital' => $byHospital,
            'by_item' => $byItem,
        ];
    }

    /**
     * Rekonsiliasi waktu: omzet (realisasi kirim), pembelian (tanggal beli efektif), kas masuk (tanggal bayar),
     * piutang akhir periode (invoice final historis belum lunas), dan beban operasional (tanggal beban).
     *
     * @return array<string, mixed>
     */
    private function buildTimeReconciliation(
        string $period,
        string $start,
        string $end,
        float $realizedRevenue,
        int $realizedOrdersCount,
        float $expensesTotal,
        int $expensesCount,
    ): array {
        $paidInvoices = MonthlyInvoice::query()
            ->where('status', MonthlyInvoice::STATUS_PAID)
            ->where(static function (Builder $query) use ($start, $end): void {
                $query->where(static function (Builder $byPaidDate) use ($start, $end): void {
                    $byPaidDate->whereNotNull('paid_date')
                        ->whereDate('paid_date', '>=', $start)
                        ->whereDate('paid_date', '<=', $end);
                })->orWhere(static function (Builder $fallback) use ($start, $end): void {
                    $fallback->whereNull('paid_date')
                        ->whereDate('paid_at', '>=', $start)
                        ->whereDate('paid_at', '<=', $end);
                });
            })
            ->get(['id', 'paid_amount', 'total_amount']);

        $cashInTotal = 0.0;
        foreach ($paidInvoices as $inv) {
            $cashInTotal += (float) ($inv->paid_amount ?? $inv->total_amount);
        }
        $cashInCount = $paidInvoices->count();

        $finalInvoicesUpToEnd = MonthlyInvoice::query()
            ->whereIn('status', MonthlyInvoice::FINAL_STATUSES)
            ->whereDate('issue_date', '<=', $end)
            ->where(static function (Builder $query) use ($end): void {
                $query->whereIn('status', MonthlyInvoice::RECEIVABLE_STATUSES)
                    ->orWhere(static function (Builder $paidAfter) use ($end): void {
                        $paidAfter->where('status', MonthlyInvoice::STATUS_PAID)
                            ->where(static function (Builder $date) use ($end): void {
                                $date->where(static function (Builder $byPaidDate) use ($end): void {
                                    $byPaidDate->whereNotNull('paid_date')
                                        ->whereDate('paid_date', '>', $end);
                                })->orWhere(static function (Builder $fallback) use ($end): void {
                                    $fallback->whereNull('paid_date')
                                        ->whereDate('paid_at', '>', $end);
                                });
                            });
                    });
            })
            ->get(['id', 'total_amount', 'audit_trail']);

        $receivablesTotal = 0.0;
        foreach ($finalInvoicesUpToEnd as $inv) {
            $receivablesTotal += $inv->historicalTotalAsOf($end);
        }
        $receivablesCount = $finalInvoicesUpToEnd->count();

        $periodReceiptsQuery = MaterialReceipt::query()
            ->select(['id', 'purchase_order_id', 'receipt_date', 'purchase_date', 'status'])
            ->confirmed();
        $this->applyEffectivePurchaseDateFilter($periodReceiptsQuery, $start, $end);
        $periodReceipts = $periodReceiptsQuery
            ->with([
                'purchaseOrder:id,order_date',
                'details:id,material_receipt_id,quantity,unit_price',
            ])
            ->get();

        $purchasesTotal = 0.0;
        $purchasesMissingPriceCount = 0;
        $purchasesFallbackCount = 0;
        foreach ($periodReceipts as $receipt) {
            if ($receipt->usesReceiptDateFallback()) {
                $purchasesFallbackCount++;
            }

            foreach ($receipt->details as $detail) {
                $qty = (float) $detail->quantity;
                if ($qty <= 0) {
                    continue;
                }
                if ($detail->unit_price === null) {
                    $purchasesMissingPriceCount++;

                    continue;
                }
                $purchasesTotal += round($qty * (float) $detail->unit_price, 2);
            }
        }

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
            'period_purchases_total' => round($purchasesTotal, 2),
            'period_purchases_count' => $periodReceipts->count(),
            'purchases_missing_price_count' => $purchasesMissingPriceCount,
            'purchases_fallback_receipt_date_count' => $purchasesFallbackCount,
            'purchases_date_basis_note' => $dateBasisNote,
            'operational_expenses_total' => round($expensesTotal, 2),
            'operational_expenses_count' => $expensesCount,
        ];
    }

    /**
     * Riwayat harga pembelian aktual terverifikasi & indikator risiko terhadap harga jual aktif.
     *
     * @param  array<int|string, array{name: string, unit: string, price: float}>  $prices
     * @param  Collection<int, SupplyOrder>  $orders
     * @param  Collection<int, MaterialReceiptDetail>  $confirmedReceiptDetails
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
    ): array {
        $pricedDetailsByIngredient = [];
        foreach ($confirmedReceiptDetails as $detail) {
            if ($detail->unit_price === null || ! $detail->receipt instanceof MaterialReceipt) {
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

        $relevantIds = array_values(array_unique(array_merge(
            array_keys($pricedDetailsByIngredient),
            $orderedIds,
            array_map('intval', array_keys($prices)),
        )));

        $ingredients = $relevantIds === []
            ? collect()
            : Ingredient::query()
                ->whereIn('id', $relevantIds)
                ->orderBy('name')
                ->get(['id', 'name', 'unit']);

        $converter = app(UnitConverter::class);
        $analyticsItems = [];

        foreach ($ingredients as $ingredient) {
            $ingId = (int) $ingredient->id;
            $sellRow = $prices[$ingId] ?? null;
            $activeSellPrice = $sellRow !== null && array_key_exists('price', $sellRow) ? round((float) $sellRow['price'], 2) : null;
            $activeSellUnit = $sellRow !== null && isset($sellRow['unit']) ? (string) $sellRow['unit'] : null;
            $targetUnit = $activeSellUnit ?: (string) $ingredient->unit;
            $normalizedTargetUnit = UnitNormalizer::normalize($targetUnit);

            /** @var list<MaterialReceiptDetail> $rawDetails */
            $rawDetails = $pricedDetailsByIngredient[$ingId] ?? [];
            usort($rawDetails, static function (MaterialReceiptDetail $a, MaterialReceiptDetail $b): int {
                $dateA = $a->receipt instanceof MaterialReceipt ? $a->receipt->effectivePurchaseDate()->toDateString() : '';
                $dateB = $b->receipt instanceof MaterialReceipt ? $b->receipt->effectivePurchaseDate()->toDateString() : '';
                $dateCmp = strcmp($dateB, $dateA);
                if ($dateCmp !== 0) {
                    return $dateCmp;
                }
                $confA = $a->receipt?->confirmed_at?->toIso8601String() ?? '';
                $confB = $b->receipt?->confirmed_at?->toIso8601String() ?? '';
                $confCmp = strcmp($confB, $confA);
                if ($confCmp !== 0) {
                    return $confCmp;
                }

                return $b->id <=> $a->id;
            });

            $transactions = [];
            $periodComparable = [];
            $allComparable = [];
            $periodReceiptIds = [];
            $totalReceiptIds = [];

            foreach ($rawDetails as $detail) {
                $receipt = $detail->receipt;
                if (! $receipt instanceof MaterialReceipt) {
                    continue;
                }
                $purchaseDate = $receipt->effectivePurchaseDate()->toDateString();
                $rDate = $receipt->receipt_date?->toDateString() ?? '-';
                $qty = (float) $detail->quantity;
                $unitPrice = round((float) $detail->unit_price, 2);
                $sameUnit = UnitNormalizer::normalize((string) $detail->unit) === $normalizedTargetUnit;
                $factor = $sameUnit ? 1.0 : $converter->convert(1.0, (string) $detail->unit, $targetUnit);
                $comparable = $factor !== null && $factor > 0;
                $normalizedUnitPrice = $comparable ? ($unitPrice / $factor) : null;
                $normalizedQty = $comparable ? ($qty * $factor) : null;

                $tx = [
                    'receipt_id' => $receipt->id,
                    'receipt_number' => $receipt->receipt_number,
                    'purchase_date' => $purchaseDate,
                    'receipt_date' => $rDate,
                    'confirmed_at' => $receipt->confirmed_at?->toIso8601String(),
                    'supplier_name' => $receipt->resolvedSupplierName() ?? 'Pembelian Pasar Langsung',
                    'quantity' => round($qty, 3),
                    'unit' => (string) $detail->unit,
                    'unit_price' => $unitPrice,
                    'comparable' => $comparable,
                    'normalized_unit_price' => $normalizedUnitPrice !== null ? round($normalizedUnitPrice, 2) : null,
                    'total_value' => round($qty * $unitPrice, 2),
                    'receipt_url' => route('material-receipts.show', $receipt),
                    '_norm_qty' => $normalizedQty,
                    '_norm_price' => $normalizedUnitPrice,
                ];

                $transactions[] = $tx;
                $totalReceiptIds[$receipt->id] = true;
                if ($purchaseDate >= $start && $purchaseDate <= $end) {
                    $periodReceiptIds[$receipt->id] = true;
                    if ($comparable) {
                        $periodComparable[] = $tx;
                    }
                }
                if ($comparable) {
                    $allComparable[] = $tx;
                }
            }

            $periodTxCount = count($periodReceiptIds);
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

            $latestComparable = $allComparable[0] ?? null;
            $spreadRp = null;
            $riskMarginPct = null;

            if ($activeSellPrice === null) {
                $indicatorCode = 'missing_sell_price';
                $indicatorLabel = 'Harga jual belum tersedia';
                $indicatorVariant = 'info';
            } elseif (abs($activeSellPrice) < 0.0001) {
                $indicatorCode = 'zero_sell_price';
                $indicatorLabel = 'Harga jual nol';
                $indicatorVariant = 'warning';
            } elseif ($transactions === []) {
                $indicatorCode = 'missing_buy_data';
                $indicatorLabel = 'Belum ada data';
                $indicatorVariant = 'neutral';
            } elseif ($latestTx !== null && ! $latestTx['comparable']) {
                $indicatorCode = 'unit_mismatch';
                $indicatorLabel = 'Satuan tidak sebanding';
                $indicatorVariant = 'warning';
            } else {
                $refBuy = (float) ($latestComparable['_norm_price'] ?? $latestTx['unit_price']);
                $rawSpread = $activeSellPrice - $refBuy;
                $rawMarginPct = ($rawSpread / $activeSellPrice) * 100;

                if ($rawSpread < -0.000001) {
                    $indicatorCode = 'loss';
                    $indicatorLabel = 'Merugi';
                    $indicatorVariant = 'danger';
                } elseif (abs($rawSpread) <= 0.000001) {
                    $indicatorCode = 'zero_margin';
                    $indicatorLabel = 'Waspada (Margin 0%)';
                    $indicatorVariant = 'warning';
                } elseif ($rawMarginPct < 10.0) {
                    $indicatorCode = 'alert';
                    $indicatorLabel = 'Waspada';
                    $indicatorVariant = 'danger';
                } elseif ($rawMarginPct < 15.0) {
                    $indicatorCode = 'caution';
                    $indicatorLabel = 'Perhatian';
                    $indicatorVariant = 'warning';
                } else {
                    $indicatorCode = 'safe';
                    $indicatorLabel = 'Aman';
                    $indicatorVariant = 'success';
                }

                $spreadRp = round($rawSpread, 2);
                if (abs($spreadRp) < 0.000001) {
                    $spreadRp = 0.0;
                }
                $riskMarginPct = round($rawMarginPct, 2);
                if (abs($riskMarginPct) < 0.000001) {
                    $riskMarginPct = 0.0;
                }
            }

            $cleanTransactions = array_map(static function (array $tx): array {
                unset($tx['_norm_qty'], $tx['_norm_price']);

                return $tx;
            }, $transactions);

            $analyticsItems[] = [
                'ingredient_id' => $ingId,
                'name' => $ingredient->name,
                'unit' => $targetUnit,
                'active_sell_price' => $activeSellPrice,
                'active_sell_unit' => $activeSellUnit,
                'active_price_period_label' => $activeSellPrice !== null ? $activePricePeriodLabel : null,
                'latest_buy_price' => $latestTx !== null ? ($latestTx['comparable'] ? $latestTx['normalized_unit_price'] : $latestTx['unit_price']) : null,
                'latest_buy_date' => $latestDate,
                'latest_receipt_id' => $latestTx['receipt_id'] ?? null,
                'latest_receipt_number' => $latestTx['receipt_number'] ?? null,
                'latest_supplier_name' => $latestTx['supplier_name'] ?? null,
                'latest_receipt_url' => $latestTx['receipt_url'] ?? null,
                'min_buy_price' => $minBuy,
                'max_buy_price' => $maxBuy,
                'weighted_avg_buy_price' => $weightedAvgBuy,
                'period_transaction_count' => $periodTxCount,
                'total_transaction_count' => count($totalReceiptIds),
                'same_day_order_ambiguous' => $sameDayAmbiguous,
                'same_day_order_note' => $sameDayNote,
                'spread_rp' => $spreadRp,
                'risk_margin_pct' => $riskMarginPct,
                'indicator_code' => $indicatorCode,
                'indicator_label' => $indicatorLabel,
                'indicator_variant' => $indicatorVariant,
                'transactions' => $cleanTransactions,
            ];
        }

        usort($analyticsItems, static function (array $a, array $b): int {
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
     * Susun kurva tren kronologis harga beli pasar vs garis datar harga kontrak RS per komoditas.
     *
     * @param  list<Ingredient>  $watchedItems
     * @param  array<int|string, array{name: string, unit: string, price: float}>  $prices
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
            $contractPrice = isset($prices[$ing->id]['price']) ? (float) $prices[$ing->id]['price'] : null;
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
            $spreadPct = ($contractPrice !== null && $contractPrice > 0) ? round(($spreadRp / $contractPrice) * 100, 1) : 0.0;

            $marginAlert = 'safe';
            if ($contractPrice === null) {
                $marginAlert = 'unpriced';
                $spreadPct = null;
            } elseif ($spreadPct < 10.0) {
                $marginAlert = 'danger';
            } elseif ($spreadPct < 15.0) {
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
                'margin_pct' => ($complete && $rev > 0) ? round(($margin / $rev) * 100, 1) : ($complete ? 0.0 : null),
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
        $fulfillmentAccuracyPct = $totalDeliveredLines > 0
            ? round((($exactCount + $overCount) / $totalDeliveredLines) * 100, 1)
            : 100.0;
        $returnLineRatePct = $totalDeliveredLines > 0
            ? round(($shortReturnCount / $totalDeliveredLines) * 100, 1)
            : 0.0;
        $returnVolumeRatePct = $totalOrderedQty > 0
            ? round(($totalShortQty / $totalOrderedQty) * 100, 2)
            : 0.0;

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
