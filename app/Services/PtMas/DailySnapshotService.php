<?php

namespace App\Services\PtMas;

use App\Models\DailyOperationalSnapshot;
use App\Models\Ingredient;
use App\Models\OperationalExpense;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
                ->with('items:id,supply_order_id,quantity,delivered_quantity,unit_cost_price,unit_cost_snapshot,subtotal_sell,subtotal_cost,is_cost_complete')
                ->get(['id', 'customer_id', 'total_sell_amount', 'total_cost_amount', 'status']);

            $byCustomer = [];
            $globalRevenue = 0.0;
            $globalCogs = 0.0;
            $globalCostComplete = true;

            foreach ($orders as $order) {
                $cid = (int) $order->customer_id;
                $econ = $this->summarizeOrderEconomics($order);

                $globalRevenue = round($globalRevenue + $econ['revenue'], 2);
                $globalCogs = round($globalCogs + $econ['known_cogs'], 2);
                if (! $econ['is_cost_complete']) {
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
                $byCustomer[$cid]['revenue'] = round($byCustomer[$cid]['revenue'] + $econ['revenue'], 2);
                $byCustomer[$cid]['cogs'] = round($byCustomer[$cid]['cogs'] + $econ['known_cogs'], 2);
                if (! $econ['is_cost_complete']) {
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

            $globalGross = $globalCostComplete ? round($globalRevenue - $globalCogs, 2) : 0.0;
            $globalNet = $globalCostComplete ? round($globalGross - $otherExpense, 2) : 0.0;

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

            // Sertakan RS yang sebelumnya sudah punya snapshot pada tanggal ini agar pembatalan order ikut ter-sinkron
            $existingCustomerIds = DailyOperationalSnapshot::query()
                ->whereDate('snapshot_date', $dateStr)
                ->whereNotNull('customer_id')
                ->pluck('customer_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $activeCustomerIds = array_unique(array_merge(
                array_map('intval', array_keys($byCustomer)),
                array_map('intval', $intakeByCustomer->keys()->all()),
                $existingCustomerIds,
            ));

            foreach ($activeCustomerIds as $cid) {
                if ($cid <= 0) {
                    continue;
                }
                $cData = $byCustomer[$cid] ?? ['nota_count' => 0, 'revenue' => 0.0, 'cogs' => 0.0, 'complete' => true];
                $cGross = $cData['complete'] ? round($cData['revenue'] - $cData['cogs'], 2) : 0.0;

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
     * Ambil rangkaian tren harian untuk sparkline Dashboard.
     * Memvalidasi setiap snapshot terhadap data live agar snapshot basi tidak pernah ditampilkan,
     * dan membatasi rentang maksimal hingga hari ini agar tidak ada titik nol masa depan.
     *
     * @param  Collection<int, SupplyOrder>|null  $prefetchedOrders
     * @param  Collection<int, OperationalExpense>|null  $prefetchedExpenses
     * @return array{
     *     period: string,
     *     scope_key: string,
     *     snapshot_days_count: int,
     *     live_days_count: int,
     *     latest_captured_at: string|null,
     *     points: list<array<string, mixed>>
     * }
     */
    public function dailyTrendForPeriod(
        string $period,
        ?int $customerId = null,
        bool $includeProfit = true,
        ?Collection $prefetchedOrders = null,
        ?Collection $prefetchedExpenses = null,
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $monthStart = Carbon::createFromFormat('!Y-m', $period, $tz)->startOfMonth();
        $today = Carbon::now($tz)->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $rangeEnd = $monthEnd->gt($today) ? $today : $monthEnd;
        $scopeKey = $customerId !== null && $customerId > 0 ? "rs:{$customerId}" : 'global';
        $isGlobal = $scopeKey === 'global';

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

        $snapshots = DailyOperationalSnapshot::query()
            ->where('scope_key', $scopeKey)
            ->whereDate('snapshot_date', '>=', $startDate)
            ->whereDate('snapshot_date', '<=', $endDate)
            ->orderBy('snapshot_date')
            ->get()
            ->keyBy(static fn (DailyOperationalSnapshot $s): string => $s->snapshot_date->toDateString());

        $liveOrders = $prefetchedOrders !== null
            ? $prefetchedOrders
            : SupplyOrder::query()
                ->where('status', 'delivered')
                ->realizedInPeriod($startDate, $endDate)
                ->when($customerId !== null && $customerId > 0, static fn ($q) => $q->where('customer_id', $customerId))
                ->with('items:id,supply_order_id,quantity,delivered_quantity,unit_cost_price,unit_cost_snapshot,subtotal_sell,subtotal_cost,is_cost_complete')
                ->get(['id', 'customer_id', 'delivery_date', 'delivered_at', 'total_sell_amount', 'total_cost_amount']);

        $liveByDate = [];
        foreach ($liveOrders as $order) {
            if ($customerId !== null && $customerId > 0 && (int) $order->customer_id !== $customerId) {
                continue;
            }
            $d = $order->delivered_at?->copy()->timezone($tz)->toDateString()
                ?? $order->delivery_date->toDateString();
            if ($d < $startDate || $d > $endDate) {
                continue;
            }

            $econ = $this->summarizeOrderEconomics($order);
            if (! isset($liveByDate[$d])) {
                $liveByDate[$d] = [
                    'revenue' => 0.0,
                    'known_cogs' => 0.0,
                    'is_cost_complete' => true,
                    'count' => 0,
                ];
            }
            $liveByDate[$d]['revenue'] = round($liveByDate[$d]['revenue'] + $econ['revenue'], 2);
            $liveByDate[$d]['known_cogs'] = round($liveByDate[$d]['known_cogs'] + $econ['known_cogs'], 2);
            if (! $econ['is_cost_complete']) {
                $liveByDate[$d]['is_cost_complete'] = false;
            }
            $liveByDate[$d]['count']++;
        }

        $liveIntakesByDate = [];
        $liveIntakes = OrderIntake::query()
            ->where('created_at', '>=', $rangeStartTs)
            ->where('created_at', '<', $rangeEndTs)
            ->when($customerId !== null && $customerId > 0, static fn ($q) => $q->where('customer_id', $customerId))
            ->get(['created_at']);

        foreach ($liveIntakes as $intake) {
            $d = $intake->created_at?->copy()->timezone($tz)->toDateString();
            if ($d !== null && $d >= $startDate && $d <= $endDate) {
                $liveIntakesByDate[$d] = ($liveIntakesByDate[$d] ?? 0) + 1;
            }
        }

        $expensesByDate = [];
        if ($includeProfit && $isGlobal) {
            if ($prefetchedExpenses !== null) {
                foreach ($prefetchedExpenses as $expense) {
                    $dateKey = $expense->expense_date->toDateString();
                    if ($dateKey >= $startDate && $dateKey <= $endDate) {
                        $expensesByDate[$dateKey] = round(($expensesByDate[$dateKey] ?? 0.0) + (float) $expense->amount, 2);
                    }
                }
            } else {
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
        $validSnapshotDaysCount = 0;
        $liveDaysCount = 0;
        $latestCaptured = null;

        $cursor = $monthStart->copy();
        while ($cursor->lte($rangeEnd)) {
            $d = $cursor->toDateString();
            $snap = $snapshots->get($d);
            $live = $liveByDate[$d] ?? [
                'revenue' => 0.0,
                'known_cogs' => 0.0,
                'is_cost_complete' => true,
                'count' => 0,
            ];
            $poCount = (int) ($liveIntakesByDate[$d] ?? 0);
            $exp = (float) ($expensesByDate[$d] ?? 0.0);

            $isFresh = $snap instanceof DailyOperationalSnapshot
                && $this->isSnapshotFresh($snap, $live, $poCount, $exp, $includeProfit, $isGlobal);

            if ($isFresh) {
                $validSnapshotDaysCount++;
                if ($snap->captured_at instanceof Carbon && ($latestCaptured === null || $snap->captured_at->gt($latestCaptured))) {
                    $latestCaptured = $snap->captured_at->copy();
                }
            } else {
                $liveDaysCount++;
            }

            if ($includeProfit) {
                $complete = (bool) $live['is_cost_complete'];
                $cogs = $complete ? $live['known_cogs'] : null;
                $gross = $complete ? round($live['revenue'] - $live['known_cogs'], 2) : null;
                $net = $complete ? round((float) $gross - $exp, 2) : null;

                $points[] = [
                    'date' => $d,
                    'label' => $cursor->format('d/m'),
                    'revenue' => $live['revenue'],
                    'cogs' => $cogs,
                    'gross_profit' => $gross,
                    'net_profit' => $net,
                    'other_expense' => $exp,
                    'is_cost_complete' => $complete,
                    'nota_final_count' => $live['count'],
                    'po_incoming_count' => $poCount,
                    'source' => $isFresh ? 'snapshot' : 'live',
                ];
            } else {
                $points[] = [
                    'date' => $d,
                    'label' => $cursor->format('d/m'),
                    'revenue' => $live['revenue'],
                    'nota_final_count' => $live['count'],
                    'po_incoming_count' => $poCount,
                    'source' => $isFresh ? 'snapshot' : 'live',
                ];
            }

            $cursor->addDay();
        }

        return [
            'period' => $period,
            'scope_key' => $scopeKey,
            'snapshot_days_count' => $validSnapshotDaysCount,
            'live_days_count' => $liveDaysCount,
            'latest_captured_at' => $latestCaptured?->timezone($tz)->toIso8601String(),
            'points' => $points,
        ];
    }

    /**
     * Hitung omzet dan kelengkapan HPP satu nota final konsisten dengan MarginAnalyticsService.
     *
     * @return array{revenue: float, known_cogs: float, is_cost_complete: bool}
     */
    private function summarizeOrderEconomics(SupplyOrder $order): array
    {
        if ($order->items->isEmpty()) {
            $revenue = round((float) $order->total_sell_amount, 2);
            $headerCost = round((float) $order->total_cost_amount, 2);
            $complete = $revenue <= 0.001 || $headerCost > 0.001;

            return [
                'revenue' => $revenue,
                'known_cogs' => $complete ? $headerCost : 0.0,
                'is_cost_complete' => $complete,
            ];
        }

        $revenue = 0.0;
        $knownCogs = 0.0;
        $complete = true;

        foreach ($order->items as $item) {
            /** @var SupplyOrderItem $item */
            $revenue += round((float) $item->subtotal_sell, 2);
            if ($item->hasCompleteCost(useOrderedQuantity: false)) {
                $knownCogs += round((float) $item->subtotal_cost, 2);
            } else {
                $complete = false;
            }
        }

        return [
            'revenue' => round($revenue, 2),
            'known_cogs' => round($knownCogs, 2),
            'is_cost_complete' => $complete,
        ];
    }

    /**
     * Pastikan snapshot harian belum basi dibanding data live aktual pada tanggal tsb.
     *
     * @param  array{revenue: float, known_cogs: float, is_cost_complete: bool, count: int}  $live
     */
    private function isSnapshotFresh(
        DailyOperationalSnapshot $snap,
        array $live,
        int $livePoCount,
        float $liveExpense,
        bool $includeProfit,
        bool $isGlobal,
    ): bool {
        if (abs(round((float) $snap->revenue_amount, 2) - $live['revenue']) >= 0.01) {
            return false;
        }

        if ((int) $snap->nota_final_count !== $live['count']) {
            return false;
        }

        if ((int) $snap->po_incoming_count !== $livePoCount) {
            return false;
        }

        if ((bool) $snap->is_cost_complete !== $live['is_cost_complete']) {
            return false;
        }

        if (! $includeProfit) {
            return true;
        }

        if ($live['is_cost_complete']) {
            if (abs(round((float) $snap->cogs_amount, 2) - $live['known_cogs']) >= 0.01) {
                return false;
            }

            $expectedGross = round($live['revenue'] - $live['known_cogs'], 2);
            if (abs(round((float) $snap->gross_profit_amount, 2) - $expectedGross) >= 0.01) {
                return false;
            }

            if ($isGlobal) {
                if (abs(round((float) $snap->other_expense_amount, 2) - $liveExpense) >= 0.01) {
                    return false;
                }

                $expectedNet = round($expectedGross - $liveExpense, 2);
                if (abs(round((float) $snap->estimated_net_profit, 2) - $expectedNet) >= 0.01) {
                    return false;
                }
            } elseif (abs(round((float) $snap->estimated_net_profit, 2) - $expectedGross) >= 0.01) {
                return false;
            }
        } elseif ($isGlobal && abs(round((float) $snap->other_expense_amount, 2) - $liveExpense) >= 0.01) {
            return false;
        }

        return true;
    }
}
