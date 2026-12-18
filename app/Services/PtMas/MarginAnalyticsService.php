<?php

namespace App\Services\PtMas;

use App\Models\Ingredient;
use App\Models\IngredientPriceLog;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use Illuminate\Support\Carbon;

class MarginAnalyticsService
{
    /**
     * Susun ringkasan omzet kontrak, modal beli pasar, beban operasional, laba bersih, tren harga, dan audit log.
     *
     * @return array<string, mixed>
     */
    public function summary(?string $period = null): array
    {
        $resolvedPeriod = ($period && preg_match('/^\d{4}-\d{2}$/', $period))
            ? $period
            : now()->format('Y-m');

        $start = Carbon::createFromFormat('Y-m', $resolvedPeriod)->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m', $resolvedPeriod)->endOfMonth()->toDateString();

        $orders = SupplyOrder::query()
            ->with('customer:id,name,city')
            ->where('status', '!=', 'cancelled')
            ->whereDate('delivery_date', '>=', $start)
            ->whereDate('delivery_date', '<=', $end)
            ->get();

        $totalRevenue = round((float) $orders->sum('total_sell_amount'), 2);
        $totalCogs = round((float) $orders->sum('total_cost_amount'), 2);
        $grossProfit = round($totalRevenue - $totalCogs, 2);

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

        // Tren perbandingan harga beli pasar vs harga kontrak untuk komoditas utama yang fluktuatif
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
            ->get(['id', 'name', 'unit', 'standard_price', 'selling_price']);

        if ($watchedItems->isEmpty()) {
            $watchedItems = Ingredient::query()
                ->where('is_active', true)
                ->orderByDesc('selling_price')
                ->limit(6)
                ->get(['id', 'name', 'unit', 'standard_price', 'selling_price']);
        }

        $priceComparisonChart = [
            'labels' => $watchedItems->map(static fn (Ingredient $i): string => "{$i->name} ({$i->unit})")->values()->all(),
            'sellPrices' => $watchedItems->map(static fn (Ingredient $i): float => round((float) ($i->selling_price ?? 0), 2))->values()->all(),
            'buyPrices' => $watchedItems->map(static fn (Ingredient $i): float => round((float) ($i->standard_price ?? 0), 2))->values()->all(),
        ];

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
            ->get(['id', 'name', 'unit', 'standard_price', 'selling_price'])
            ->map(static fn (Ingredient $i): array => [
                'id' => $i->id,
                'name' => $i->name,
                'unit' => $i->unit,
                'standard_price' => (float) ($i->standard_price ?? 0),
                'selling_price' => (float) ($i->selling_price ?? 0),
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
                'pending_intakes' => OrderIntake::query()->where('status', 'needs_review')->count(),
                'unbilled_notas' => SupplyOrder::query()->whereNull('monthly_invoice_id')->whereIn('status', ['confirmed', 'preparing', 'delivered'])->count(),
            ],
            'revenueByHospital' => $revenueByHospital,
            'priceComparisonChart' => $priceComparisonChart,
            'recentPriceLogs' => $recentPriceLogs,
            'expenses' => $expensesList,
            'volatileOptions' => $volatileOptions,
        ];
    }
}
