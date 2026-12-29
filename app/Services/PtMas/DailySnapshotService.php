<?php

namespace App\Services\PtMas;

use App\Models\DailyOperationalSnapshot;
use App\Models\Ingredient;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DailySnapshotService
{
    /**
     * Ambil dan simpan rekap tutup buku harian (global + per RS) secara idempoten untuk 1 tanggal.
     */
    public function captureForDate(Carbon|string|null $date = null): DailyOperationalSnapshot
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $target = $date instanceof Carbon
            ? $date->copy()->timezone($tz)->startOfDay()
            : ($date ? Carbon::parse($date, $tz)->startOfDay() : Carbon::now($tz)->startOfDay());

        $dateStr = $target->toDateString();
        $startTs = $target->copy()->startOfDay()->toDateTimeString();
        $endTs = $target->copy()->addDay()->startOfDay()->toDateTimeString();
        $capturedAt = Carbon::now($tz);

        return DB::transaction(function () use ($dateStr, $startTs, $endTs, $capturedAt): DailyOperationalSnapshot {
            // 1. Jumlah PO masuk pada tanggal tersebut (global & per RS)
            $intakeByCustomer = OrderIntake::query()
                ->where('created_at', '>=', $startTs)
                ->where('created_at', '<', $endTs)
                ->selectRaw('customer_id, COUNT(*) as cnt')
                ->groupBy('customer_id')
                ->pluck('cnt', 'customer_id');

            // 2. Nota final terealisasi pada tanggal tersebut (global & per RS)
            $orders = SupplyOrder::query()
                ->where('status', 'delivered')
                ->realizedInPeriod($dateStr, $dateStr)
                ->with('items:id,supply_order_id,quantity,delivered_quantity,unit_cost_price,unit_cost_snapshot,subtotal_cost,is_cost_complete')
                ->get(['id', 'customer_id', 'total_sell_amount', 'total_cost_amount', 'status']);

            $byCustomer = [];
            $globalRevenue = 0.0;
            $globalCogs = 0.0;
            $globalCostComplete = true;

            foreach ($orders as $order) {
                $cid = (int) $order->customer_id;
                $sell = round((float) $order->total_sell_amount, 2);
                $cost = round((float) $order->total_cost_amount, 2);
                $orderComplete = $order->items->isEmpty()
                    ? ($sell <= 0.001 || $cost > 0.001)
                    : $order->items->every(static fn (SupplyOrderItem $item): bool => $item->hasCompleteCost(useOrderedQuantity: false));

                $globalRevenue = round($globalRevenue + $sell, 2);
                $globalCogs = round($globalCogs + ($orderComplete ? $cost : 0.0), 2);
                if (! $orderComplete) {
                    $globalCostComplete = false;
                }

                if (! isset($byCustomer[$cid])) {
                    $byCustomer[$cid] = [
                        'nota_count' => 0,
                        'revenue' => 0.0,
                        'cogs' => 0.0,
                        'complete' => true,
                    ];
                }
                $byCustomer[$cid]['nota_count']++;
                $byCustomer[$cid]['revenue'] = round($byCustomer[$cid]['revenue'] + $sell, 2);
                $byCustomer[$cid]['cogs'] = round($byCustomer[$cid]['cogs'] + ($orderComplete ? $cost : 0.0), 2);
                if (! $orderComplete) {
                    $byCustomer[$cid]['complete'] = false;
                }
            }

            // 3. Biaya lain yang tercatat pada tanggal tersebut (hanya di baris global)
            $otherExpense = round((float) OperationalExpense::query()
                ->whereDate('expense_date', $dateStr)
                ->sum('amount'), 2);

            // 4. Nilai persediaan akhir & jumlah SKU stok menipis
            $activeIngredients = Ingredient::query()
                ->active()
                ->get(['current_stock', 'minimum_stock', 'average_unit_cost', 'inventory_value']);

            $inventoryValue = 0.0;
            $lowStockCount = 0;
            foreach ($activeIngredients as $ing) {
                $stock = (float) $ing->current_stock;
                if ($stock <= (float) $ing->minimum_stock) {
                    $lowStockCount++;
                }
                if ($ing->inventory_value !== null) {
                    $inventoryValue = round($inventoryValue + (float) $ing->inventory_value, 2);
                } elseif ($ing->average_unit_cost !== null && $stock > 0) {
                    $inventoryValue = round($inventoryValue + ($stock * (float) $ing->average_unit_cost), 2);
                }
            }

            $globalGross = round($globalRevenue - $globalCogs, 2);
            $globalNet = round($globalGross - $otherExpense, 2);

            $globalSnapshot = $this->upsertSnapshot($dateStr, 'global', [
                'customer_id' => null,
                'po_incoming_count' => (int) $intakeByCustomer->sum(),
                'nota_final_count' => $orders->count(),
                'revenue_amount' => $globalRevenue,
                'cogs_amount' => $globalCogs,
                'gross_profit_amount' => $globalGross,
                'other_expense_amount' => $otherExpense,
                'estimated_net_profit' => $globalNet,
                'inventory_value' => $inventoryValue,
                'low_stock_sku_count' => $lowStockCount,
                'is_cost_complete' => $globalCostComplete,
                'captured_at' => $capturedAt,
            ]);

            // Simpan snapshot per RS yang memiliki aktivitas (PO masuk atau nota final) pada tanggal tsb
            $activeCustomerIds = array_unique(array_merge(
                array_map('intval', array_keys($byCustomer)),
                array_map('intval', $intakeByCustomer->keys()->all()),
            ));

            foreach ($activeCustomerIds as $cid) {
                if ($cid <= 0) {
                    continue;
                }
                $cData = $byCustomer[$cid] ?? ['nota_count' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'complete' => true];
                $cGross = round($cData['revenue'] - $cData['cogs'], 2);

                $this->upsertSnapshot($dateStr, "rs:{$cid}", [
                    'customer_id' => $cid,
                    'po_incoming_count' => (int) ($intakeByCustomer[$cid] ?? 0),
                    'nota_final_count' => (int) $cData['nota_count'],
                    'revenue_amount' => $cData['revenue'],
                    'cogs_amount' => $cData['cogs'],
                    'gross_profit_amount' => $cGross,
                    'other_expense_amount' => 0,
                    'estimated_net_profit' => $cGross,
                    'inventory_value' => 0,
                    'low_stock_sku_count' => 0,
                    'is_cost_complete' => (bool) $cData['complete'],
                    'captured_at' => $capturedAt,
                ]);
            }

            return $globalSnapshot;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function upsertSnapshot(string $dateStr, string $scopeKey, array $attributes): DailyOperationalSnapshot
    {
        // SQLite menyimpan kolom date-cast sebagai YYYY-MM-DD 00:00:00, sehingga whereDate mencegah UNIQUE constraint failure.
        $existing = DailyOperationalSnapshot::query()
            ->whereDate('snapshot_date', $dateStr)
            ->where('scope_key', $scopeKey)
            ->first();

        if ($existing instanceof DailyOperationalSnapshot) {
            $existing->fill($attributes);
            $existing->save();

            return $existing;
        }

        return DailyOperationalSnapshot::query()->create(array_merge([
            'snapshot_date' => $dateStr,
            'scope_key' => $scopeKey,
        ], $attributes));
    }

    /**
     * Ambil rangkaian tren harian untuk sparkline Dashboard (mengutamakan snapshot harian tersimpan,
     * melengkapi tanggal yang belum di-snapshot secara langsung dari nota final).
     *
     * @return array{
     *     period: string,
     *     scope_key: string,
     *     snapshot_days_count: int,
     *     live_days_count: int,
     *     latest_captured_at: string|null,
     *     points: list<array{
     *         date: string,
     *         label: string,
     *         revenue: float,
     *         cogs: float,
     *         gross_profit: float,
     *         net_profit: float,
     *         other_expense: float,
     *         nota_final_count: int,
     *         po_incoming_count: int,
     *         source: 'snapshot'|'live'
     *     }>
     * }
     */
    public function dailyTrendForPeriod(string $period, ?int $customerId = null, bool $includeProfit = true): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $monthStart = Carbon::createFromFormat('Y-m', $period, $tz)->startOfMonth();
        $today = Carbon::now($tz)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $rangeEnd = $monthEnd->gt($today) ? $today : $monthEnd;
        $scopeKey = $customerId !== null && $customerId > 0 ? "rs:{$customerId}" : 'global';

        if ($rangeEnd->lt($monthStart)) {
            return [
                'period' => $period,
                'scope_key' => $scopeKey,
                'snapshot_days_count' => 0,
                'live_days_count' => 0,
                'latest_captured_at' => null,
                'points' => [],
            ];
        }

        $startDate = $monthStart->toDateString();
        $endDate = $rangeEnd->toDateString();
        $rangeStartTs = $monthStart->copy()->startOfDay()->toDateTimeString();
        $rangeEndTs = $rangeEnd->copy()->addDay()->startOfDay()->toDateTimeString();
        $totalDaysInRange = (int) $monthStart->diffInDays($rangeEnd) + 1;

        $snapshots = DailyOperationalSnapshot::query()
            ->where('scope_key', $scopeKey)
            ->whereDate('snapshot_date', '>=', $startDate)
            ->whereDate('snapshot_date', '<=', $endDate)
            ->orderBy('snapshot_date')
            ->get()
            ->keyBy(static fn (DailyOperationalSnapshot $s): string => $s->snapshot_date->toDateString());

        $latestCaptured = $snapshots->max('captured_at');
        $needsLiveFallback = $snapshots->count() < $totalDaysInRange;

        $liveByDate = [];
        $liveIntakesByDate = [];
        $expensesByDate = [];

        if ($needsLiveFallback) {
            // Ambil fallback live hanya untuk tanggal dalam rentang yang belum memiliki snapshot
            $liveOrders = SupplyOrder::query()
                ->where('status', 'delivered')
                ->realizedInPeriod($startDate, $endDate)
                ->when($customerId !== null && $customerId > 0, static fn ($q) => $q->where('customer_id', $customerId))
                ->get(['delivery_date', 'delivered_at', 'total_sell_amount', 'total_cost_amount']);

            foreach ($liveOrders as $order) {
                $d = $order->delivered_at?->copy()->timezone($tz)->toDateString()
                    ?? $order->delivery_date->toDateString();
                if (! isset($liveByDate[$d])) {
                    $liveByDate[$d] = ['revenue' => 0.0, 'cogs' => 0.0, 'count' => 0];
                }
                $liveByDate[$d]['revenue'] = round($liveByDate[$d]['revenue'] + (float) $order->total_sell_amount, 2);
                $liveByDate[$d]['cogs'] = round($liveByDate[$d]['cogs'] + (float) $order->total_cost_amount, 2);
                $liveByDate[$d]['count']++;
            }

            $liveIntakes = OrderIntake::query()
                ->where('created_at', '>=', $rangeStartTs)
                ->where('created_at', '<', $rangeEndTs)
                ->when($customerId !== null && $customerId > 0, static fn ($q) => $q->where('customer_id', $customerId))
                ->get(['created_at']);

            foreach ($liveIntakes as $intake) {
                $d = $intake->created_at?->copy()->timezone($tz)->toDateString();
                if ($d !== null) {
                    $liveIntakesByDate[$d] = ($liveIntakesByDate[$d] ?? 0) + 1;
                }
            }

            if ($includeProfit && $scopeKey === 'global') {
                $expenseRows = OperationalExpense::query()
                    ->whereDate('expense_date', '>=', $startDate)
                    ->whereDate('expense_date', '<=', $endDate)
                    ->selectRaw('expense_date, SUM(amount) as total_amount')
                    ->groupBy('expense_date')
                    ->get();

                foreach ($expenseRows as $expenseRow) {
                    $rawDate = $expenseRow->getRawOriginal('expense_date');
                    $dateKey = $rawDate !== null ? substr((string) $rawDate, 0, 10) : '';
                    if ($dateKey !== '') {
                        $expensesByDate[$dateKey] = round(($expensesByDate[$dateKey] ?? 0.0) + (float) $expenseRow->total_amount, 2);
                    }
                }
            }
        }

        $points = [];
        $liveDaysCount = 0;
        $cursor = $monthStart->copy();
        while ($cursor->lte($rangeEnd)) {
            $d = $cursor->toDateString();
            $snap = $snapshots->get($d);

            if ($snap instanceof DailyOperationalSnapshot) {
                $points[] = [
                    'date' => $d,
                    'label' => $cursor->format('d/m'),
                    'revenue' => round((float) $snap->revenue_amount, 2),
                    'cogs' => round((float) $snap->cogs_amount, 2),
                    'gross_profit' => round((float) $snap->gross_profit_amount, 2),
                    'net_profit' => round((float) $snap->estimated_net_profit, 2),
                    'other_expense' => round((float) $snap->other_expense_amount, 2),
                    'nota_final_count' => (int) $snap->nota_final_count,
                    'po_incoming_count' => (int) $snap->po_incoming_count,
                    'source' => 'snapshot',
                ];
            } else {
                $liveDaysCount++;
                $live = $liveByDate[$d] ?? ['revenue' => 0.0, 'cogs' => 0.0, 'count' => 0];
                $exp = (float) ($expensesByDate[$d] ?? 0.0);
                $gross = round($live['revenue'] - $live['cogs'], 2);
                $points[] = [
                    'date' => $d,
                    'label' => $cursor->format('d/m'),
                    'revenue' => $live['revenue'],
                    'cogs' => $live['cogs'],
                    'gross_profit' => $gross,
                    'net_profit' => round($gross - $exp, 2),
                    'other_expense' => $exp,
                    'nota_final_count' => $live['count'],
                    'po_incoming_count' => (int) ($liveIntakesByDate[$d] ?? 0),
                    'source' => 'live',
                ];
            }

            $cursor->addDay();
        }

        return [
            'period' => $period,
            'scope_key' => $scopeKey,
            'snapshot_days_count' => $snapshots->count(),
            'live_days_count' => $liveDaysCount,
            'latest_captured_at' => $latestCaptured instanceof Carbon
                ? $latestCaptured->timezone($tz)->toIso8601String()
                : (is_string($latestCaptured) ? $latestCaptured : null),
            'points' => $points,
        ];
    }
}
