<?php

namespace App\Services\PtMas;

use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class BiFinanceService
{
    /**
     * Hitung KPI heroMetrics dan paket biFinance secara konsisten di seluruh filter RS & periode.
     *
     * Aturan tanggal & batas:
     * - Bulan lampau: cutoff = akhir bulan (YYYY-MM-t), as_of = YYYY-MM-tT23:59:59+07:00, hari berjalan = jumlah hari bulan.
     * - Bulan berjalan: cutoff = hari ini (Asia/Jakarta), as_of = waktu evaluasi kini (ISO-8601), hari berjalan = tgl 1..hari ini inklusif.
     * - Bulan masa depan: cutoff = hari ini, as_of = waktu evaluasi kini, hari berjalan = 0 (DSO = null, kas masuk = 0).
     * - Periode pembanding (`previous`): bulan kalender penuh sebelum periode terpilih (cutoff mengikuti aturan yang sama).
     *
     * @param  Collection<int, SupplyOrder>|null  $currentPeriodOrders
     * @param  Collection<int, MonthlyInvoice>|null  $relevantFinalInvoices
     * @return array{
     *     heroMetrics: array<string, mixed>,
     *     biFinance: array<string, mixed>,
     *     kpiBreakdowns: array<string, list<array<string, mixed>>>
     * }
     */
    public function buildForDashboard(
        string $period,
        ?int $customerId = null,
        bool $canViewProfit = true,
        ?Collection $currentPeriodOrders = null,
        ?Collection $relevantFinalInvoices = null,
        ?Carbon $now = null,
    ): array {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $nowTz = $now instanceof Carbon ? $now->copy()->timezone($tz) : Carbon::now($tz);

        $currentWindow = $this->resolveWindow($period, $nowTz);
        $previousPeriod = $currentWindow['month_start']->copy()->subMonth()->format('Y-m');
        $previousWindow = $this->resolveWindow($previousPeriod, $nowTz);

        $currentOrders = $currentPeriodOrders ?? $this->loadDeliveredOrdersForPeriod(
            $currentWindow['period'],
            $currentWindow['start'],
            $currentWindow['end'],
            $customerId,
        );
        $previousOrders = $this->loadDeliveredOrdersForPeriod(
            $previousWindow['period'],
            $previousWindow['start'],
            $previousWindow['end'],
            $customerId,
        );

        $invoices = $relevantFinalInvoices ?? $this->loadFinalInvoicesForWindows(
            $previousWindow,
            $currentWindow,
            $customerId,
        );

        $currentSales = $this->summarizeOrders($currentOrders, $customerId);
        $previousSales = $this->summarizeOrders($previousOrders, $customerId);

        $currentInvoices = $this->summarizeInvoices($invoices, $currentWindow, $customerId, $tz);
        $previousInvoices = $this->summarizeInvoices($invoices, $previousWindow, $customerId, $tz);

        $dsoDays = ($currentSales['revenue'] > 0 && $currentWindow['elapsed_days'] > 0)
            ? $this->normalizeZero(round(($currentInvoices['receivables_total'] / $currentSales['revenue']) * $currentWindow['elapsed_days'], 1))
            : null;

        $heroMetrics = [
            'revenue' => $currentSales['revenue'],
            'profit' => $canViewProfit ? $currentSales['gross_profit'] : null,
            'receivables_total' => $currentInvoices['receivables_total'],
            'receivables_count' => $currentInvoices['receivables_count'],
            'cash_in_total' => $currentInvoices['cash_in_total'],
            'cash_in_count' => $currentInvoices['cash_in_count'],
            'orders_count' => $currentSales['orders_count'],
        ];

        if ($canViewProfit) {
            $heroMetrics['cogs'] = $currentSales['is_cost_complete'] ? $currentSales['known_cogs'] : null;
            $heroMetrics['margin_pct'] = $currentSales['margin_percent'];
            $heroMetrics['is_cost_complete'] = $currentSales['is_cost_complete'];
        }

        $previousPayload = $canViewProfit
            ? [
                'revenue' => $previousSales['revenue'],
                'profit' => $previousSales['gross_profit'],
                'cash_in_total' => $previousInvoices['cash_in_total'],
                'receivables_total' => $previousInvoices['receivables_total'],
            ]
            : [
                'revenue' => $previousSales['revenue'],
                'cash_in_total' => $previousInvoices['cash_in_total'],
                'receivables_total' => $previousInvoices['receivables_total'],
            ];

        $biFinance = [
            'previous_period' => $previousPeriod,
            'previous' => $previousPayload,
            'aging' => $currentInvoices['aging'],
            'dso_days' => $dsoDays,
            'as_of' => $currentWindow['as_of'],
        ];

        if ($canViewProfit) {
            $biFinance['incomplete_lines_count'] = $currentSales['incomplete_lines_count'];
            $biFinance['margin_percent'] = $currentSales['margin_percent'];
        }

        $kpiBreakdowns = $this->buildKpiBreakdowns(
            $currentOrders,
            $invoices,
            $currentWindow,
            $customerId,
            $canViewProfit,
            $currentSales['revenue'],
            $currentInvoices['receivables_total'],
            $currentInvoices['cash_in_total'],
            $tz,
        );

        return [
            'heroMetrics' => $heroMetrics,
            'biFinance' => $biFinance,
            'kpiBreakdowns' => $kpiBreakdowns,
        ];
    }

    /**
     * @return array{
     *     period: string,
     *     month_start: Carbon,
     *     start: string,
     *     end: string,
     *     end_exclusive: string,
     *     cutoff_date: string,
     *     cutoff_carbon: Carbon,
     *     as_of: string,
     *     elapsed_days: int
     * }
     */
    private function resolveWindow(string $period, Carbon $nowTz): array
    {
        $tz = $nowTz->getTimezone()->getName();
        $resolvedPeriod = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)
            ? $period
            : $nowTz->format('Y-m');
        $today = $nowTz->copy()->startOfDay();
        $monthStart = Carbon::createFromFormat('!Y-m', $resolvedPeriod, $tz)->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $cutoffCarbon = $monthEnd->gt($today) ? $today->copy() : $monthEnd->copy();
        $asOf = $monthEnd->lt($today)
            ? $monthEnd->copy()->endOfDay()->toIso8601String()
            : $nowTz->toIso8601String();
        $elapsedDays = $cutoffCarbon->lt($monthStart)
            ? 0
            : (int) $monthStart->diffInDays($cutoffCarbon) + 1;

        return [
            'period' => $resolvedPeriod,
            'month_start' => $monthStart,
            'start' => $monthStart->toDateString(),
            'end' => $monthEnd->toDateString(),
            'end_exclusive' => $monthStart->copy()->addMonth()->toDateString(),
            'cutoff_date' => $cutoffCarbon->toDateString(),
            'cutoff_carbon' => $cutoffCarbon,
            'as_of' => $asOf,
            'elapsed_days' => $elapsedDays,
        ];
    }

    /**
     * @return Collection<int, SupplyOrder>
     */
    private function loadDeliveredOrdersForPeriod(string $period, string $start, string $end, ?int $customerId): Collection
    {
        return SupplyOrder::query()
            ->select([
                'supply_orders.id',
                'supply_orders.customer_id',
                'supply_orders.monthly_invoice_id',
                'supply_orders.total_sell_amount',
                'supply_orders.total_cost_amount',
                'mi.id as final_invoice_id',
                'mi.adjustment_amount as final_invoice_adjustment',
            ])
            ->leftJoin('monthly_invoices as mi', static function (JoinClause $join) use ($period): void {
                $join->on('mi.id', '=', 'supply_orders.monthly_invoice_id')
                    ->on('mi.customer_id', '=', 'supply_orders.customer_id')
                    ->where('mi.billing_period', '=', $period)
                    ->whereIn('mi.status', MonthlyInvoice::FINAL_STATUSES);
            })
            ->with([
                'customer:id,name',
                'items:id,supply_order_id,raw_item_name,unit,quantity,delivered_quantity,unit_cost_price,unit_cost_snapshot,subtotal_sell,subtotal_cost,is_cost_complete',
            ])
            ->where('supply_orders.status', 'delivered')
            ->when($customerId !== null, static fn (Builder $q): Builder => $q->where('supply_orders.customer_id', $customerId))
            ->realizedInPeriod($start, $end)
            ->orderBy('supply_orders.id')
            ->get();
    }

    /**
     * @param  array{start: string, cutoff_date: string}  $previousWindow
     * @param  array{end_exclusive: string}  $currentWindow
     * @return Collection<int, MonthlyInvoice>
     */
    private function loadFinalInvoicesForWindows(array $previousWindow, array $currentWindow, ?int $customerId): Collection
    {
        $paidWindowStart = min($previousWindow['start'], $previousWindow['cutoff_date']);
        $endExclusive = $currentWindow['end_exclusive'];

        return MonthlyInvoice::query()
            ->leftJoin('customers as inv_c', 'inv_c.id', '=', 'monthly_invoices.customer_id')
            ->select([
                'monthly_invoices.id',
                'monthly_invoices.invoice_number',
                'monthly_invoices.status',
                'monthly_invoices.billing_period',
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
            ])
            ->whereIn('monthly_invoices.status', MonthlyInvoice::FINAL_STATUSES)
            ->when($customerId !== null, static fn (Builder $q): Builder => $q->where('monthly_invoices.customer_id', $customerId))
            ->where(static function (Builder $query) use ($paidWindowStart, $endExclusive): void {
                $query->where(static function (Builder $paidInRange) use ($paidWindowStart, $endExclusive): void {
                    $paidInRange->where('monthly_invoices.status', MonthlyInvoice::STATUS_PAID)
                        ->where(static function (Builder $date) use ($paidWindowStart, $endExclusive): void {
                            $date->where(static function (Builder $byPaidDate) use ($paidWindowStart, $endExclusive): void {
                                $byPaidDate->whereNotNull('monthly_invoices.paid_date')
                                    ->where('monthly_invoices.paid_date', '>=', $paidWindowStart)
                                    ->where('monthly_invoices.paid_date', '<', $endExclusive);
                            })->orWhere(static function (Builder $fallback) use ($paidWindowStart, $endExclusive): void {
                                $fallback->whereNull('monthly_invoices.paid_date')
                                    ->where('monthly_invoices.paid_at', '>=', $paidWindowStart)
                                    ->where('monthly_invoices.paid_at', '<', $endExclusive);
                            });
                        });
                })->orWhere(static function (Builder $receivable) use ($endExclusive): void {
                    $receivable->where('monthly_invoices.issue_date', '<', $endExclusive)
                        ->where(static function (Builder $unpaid) use ($endExclusive): void {
                            $unpaid->whereIn('monthly_invoices.status', MonthlyInvoice::RECEIVABLE_STATUSES)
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
                });
            })
            ->orderBy('monthly_invoices.id')
            ->get();
    }

    /**
     * Agregasi omzet bersih (nota final + penyesuaian invoice final periode & RS cocok) dan laba kotor
     * dengan aturan kelengkapan HPP yang identik dengan MarginAnalyticsService::buildOwnerReport().
     *
     * @param  Collection<int, SupplyOrder>  $orders
     * @return array{
     *     gross_revenue: float,
     *     invoice_adjustment: float,
     *     revenue: float,
     *     known_cogs: float,
     *     gross_profit: float|null,
     *     margin_percent: float|null,
     *     incomplete_lines_count: int,
     *     is_cost_complete: bool,
     *     orders_count: int
     * }
     */
    private function summarizeOrders(Collection $orders, ?int $customerId): array
    {
        $grossRevenue = 0.0;
        $invoiceAdjustment = 0.0;
        $seenInvoiceIds = [];
        $knownCogs = 0.0;
        $incompleteLines = 0;
        $ordersCount = 0;

        foreach ($orders as $order) {
            if ($customerId !== null && (int) $order->customer_id !== $customerId) {
                continue;
            }

            $ordersCount++;

            $finalInvoiceId = $order->getAttribute('final_invoice_id');
            if ($finalInvoiceId !== null) {
                $invKey = (int) $finalInvoiceId;
                if (! isset($seenInvoiceIds[$invKey])) {
                    $seenInvoiceIds[$invKey] = true;
                    $invoiceAdjustment += round((float) ($order->getAttribute('final_invoice_adjustment') ?? 0), 2);
                }
            }

            if ($order->items->isEmpty()) {
                $orderRevenue = round((float) $order->total_sell_amount, 2);
                $headerCost = round((float) $order->total_cost_amount, 2);
                $orderComplete = $orderRevenue <= 0.001 || $headerCost > 0.001;

                $grossRevenue += $orderRevenue;
                if ($orderComplete) {
                    $knownCogs += $headerCost;
                } else {
                    $incompleteLines++;
                }
            } else {
                foreach ($order->items as $item) {
                    /** @var SupplyOrderItem $item */
                    $grossRevenue += round((float) $item->subtotal_sell, 2);
                    if ($item->hasCompleteCost()) {
                        $knownCogs += round((float) $item->subtotal_cost, 2);
                    } else {
                        $incompleteLines++;
                    }
                }
            }
        }

        $grossRevenue = round($grossRevenue, 2);
        $invoiceAdjustment = round($invoiceAdjustment, 2);
        $revenue = $this->normalizeZero(round($grossRevenue + $invoiceAdjustment, 2));
        $knownCogs = round($knownCogs, 2);
        $isComplete = $incompleteLines === 0;
        $grossProfit = $isComplete ? $this->normalizeZero(round($revenue - $knownCogs, 2)) : null;
        $marginPercent = ($isComplete && $revenue > 0)
            ? $this->normalizeZero(round(((float) $grossProfit / $revenue) * 100, 2))
            : null;

        return [
            'gross_revenue' => $grossRevenue,
            'invoice_adjustment' => $invoiceAdjustment,
            'revenue' => $revenue,
            'known_cogs' => $knownCogs,
            'gross_profit' => $grossProfit,
            'margin_percent' => $marginPercent,
            'incomplete_lines_count' => $incompleteLines,
            'is_cost_complete' => $isComplete,
            'orders_count' => $ordersCount,
        ];
    }

    /**
     * Hitung kas masuk, piutang akhir per cutoff (historis), dan aging piutang sejak tanggal invoice (issue_date).
     * Batas bucket inklusif: 0-30 hari, 31-60 hari, >60 hari (>= 61 hari).
     *
     * @param  Collection<int, MonthlyInvoice>  $invoices
     * @param  array{start: string, cutoff_date: string, cutoff_carbon: Carbon}  $window
     * @return array{
     *     cash_in_total: float,
     *     cash_in_count: int,
     *     receivables_total: float,
     *     receivables_count: int,
     *     aging: array{days_0_30: float, days_31_60: float, days_over_60: float}
     * }
     */
    private function summarizeInvoices(Collection $invoices, array $window, ?int $customerId, string $tz): array
    {
        $start = $window['start'];
        $cutoffDate = $window['cutoff_date'];
        $cutoffCarbon = $window['cutoff_carbon'];

        $cashInTotal = 0.0;
        $cashInCount = 0;
        $receivablesTotal = 0.0;
        $receivablesCount = 0;
        $days0To30 = 0.0;
        $days31To60 = 0.0;
        $daysOver60 = 0.0;

        foreach ($invoices as $inv) {
            if (! in_array($inv->status, MonthlyInvoice::FINAL_STATUSES, true)) {
                continue;
            }

            if ($customerId !== null && (int) $inv->customer_id !== $customerId) {
                continue;
            }

            $effectivePaidDate = $inv->paid_date?->toDateString()
                ?? $inv->paid_at?->copy()->timezone($tz)->toDateString();

            if (
                $inv->status === MonthlyInvoice::STATUS_PAID
                && $effectivePaidDate !== null
                && $effectivePaidDate >= $start
                && $effectivePaidDate <= $cutoffDate
            ) {
                $cashInTotal += (float) ($inv->paid_amount ?? $inv->total_amount);
                $cashInCount++;
            }

            $issueDate = $inv->issue_date?->toDateString();
            $isUnpaidAtCutoff = in_array($inv->status, MonthlyInvoice::RECEIVABLE_STATUSES, true)
                || ($inv->status === MonthlyInvoice::STATUS_PAID && $effectivePaidDate !== null && $effectivePaidDate > $cutoffDate);

            if ($issueDate !== null && $issueDate <= $cutoffDate && $isUnpaidAtCutoff) {
                $balance = $inv->historicalTotalAsOf($cutoffDate);
                $receivablesTotal += $balance;
                $receivablesCount++;

                $issueCarbon = Carbon::createFromFormat('!Y-m-d', $issueDate, $tz)->startOfDay();
                $ageDays = max(0, (int) $issueCarbon->diffInDays($cutoffCarbon, false));

                if ($ageDays <= 30) {
                    $days0To30 += $balance;
                } elseif ($ageDays <= 60) {
                    $days31To60 += $balance;
                } else {
                    $daysOver60 += $balance;
                }
            }
        }

        return [
            'cash_in_total' => $this->normalizeZero(round($cashInTotal, 2)),
            'cash_in_count' => $cashInCount,
            'receivables_total' => $this->normalizeZero(round($receivablesTotal, 2)),
            'receivables_count' => $receivablesCount,
            'aging' => [
                'days_0_30' => $this->normalizeZero(round($days0To30, 2)),
                'days_31_60' => $this->normalizeZero(round($days31To60, 2)),
                'days_over_60' => $this->normalizeZero(round($daysOver60, 2)),
            ],
        ];
    }

    /**
     * @param  Collection<int, SupplyOrder>  $orders
     * @param  Collection<int, MonthlyInvoice>  $invoices
     * @param  array{period: string, start: string, cutoff_date: string, cutoff_carbon: Carbon}  $window
     * @return array<string, list<array<string, mixed>>>
     */
    private function buildKpiBreakdowns(
        Collection $orders,
        Collection $invoices,
        array $window,
        ?int $customerId,
        bool $canViewProfit,
        float $totalRevenue,
        float $totalReceivables,
        float $totalCashIn,
        string $tz,
    ): array {
        $period = $window['period'];
        $start = $window['start'];
        $cutoffDate = $window['cutoff_date'];
        $cutoffCarbon = $window['cutoff_carbon'];

        $groups = [];
        $seenInvoiceIds = [];

        foreach ($orders as $order) {
            if ($customerId !== null && (int) $order->customer_id !== $customerId) {
                continue;
            }

            if ($customerId === null) {
                $cid = (int) $order->customer_id;
                if (! isset($groups[$cid])) {
                    $groups[$cid] = [
                        'id' => $cid,
                        'label' => (string) ($order->customer?->name ?? "RS #{$cid}"),
                        'orders_count' => 0,
                        'qty' => 0.0,
                        'unit' => '',
                        'revenue' => 0.0,
                        'known_cogs' => 0.0,
                        'incomplete_lines' => 0,
                    ];
                }
                $groups[$cid]['orders_count']++;

                $finalInvoiceId = $order->getAttribute('final_invoice_id');
                if ($finalInvoiceId !== null) {
                    $invKey = (int) $finalInvoiceId;
                    if (! isset($seenInvoiceIds[$invKey])) {
                        $seenInvoiceIds[$invKey] = true;
                        $groups[$cid]['revenue'] += round((float) ($order->getAttribute('final_invoice_adjustment') ?? 0), 2);
                    }
                }

                if ($order->items->isEmpty()) {
                    $orderRevenue = round((float) $order->total_sell_amount, 2);
                    $headerCost = round((float) $order->total_cost_amount, 2);
                    $groups[$cid]['revenue'] += $orderRevenue;
                    if ($orderRevenue <= 0.001 || $headerCost > 0.001) {
                        $groups[$cid]['known_cogs'] += $headerCost;
                    } else {
                        $groups[$cid]['incomplete_lines']++;
                    }
                } else {
                    foreach ($order->items as $item) {
                        /** @var SupplyOrderItem $item */
                        $groups[$cid]['revenue'] += round((float) $item->subtotal_sell, 2);
                        if ($item->hasCompleteCost()) {
                            $groups[$cid]['known_cogs'] += round((float) $item->subtotal_cost, 2);
                        } else {
                            $groups[$cid]['incomplete_lines']++;
                        }
                    }
                }
            } else {
                foreach ($order->items as $item) {
                    /** @var SupplyOrderItem $item */
                    $rawName = trim((string) $item->raw_item_name);
                    $name = $rawName !== '' ? $rawName : 'Barang';
                    $unit = trim((string) $item->unit);
                    $key = mb_strtolower($name).'|'.mb_strtolower($unit);
                    if (! isset($groups[$key])) {
                        $groups[$key] = [
                            'id' => $key,
                            'label' => $name,
                            'orders_count' => 0,
                            'qty' => 0.0,
                            'unit' => $unit,
                            'revenue' => 0.0,
                            'known_cogs' => 0.0,
                            'incomplete_lines' => 0,
                        ];
                    }
                    $groups[$key]['qty'] += $item->effectiveQuantity();
                    $groups[$key]['revenue'] += round((float) $item->subtotal_sell, 2);
                    if ($item->hasCompleteCost()) {
                        $groups[$key]['known_cogs'] += round((float) $item->subtotal_cost, 2);
                    } else {
                        $groups[$key]['incomplete_lines']++;
                    }
                }
            }
        }

        $revenueList = array_values($groups);
        usort($revenueList, static fn (array $a, array $b): int => $b['revenue'] <=> $a['revenue']);

        $revenueBreakdown = array_map(function (array $row) use ($customerId, $period, $totalRevenue): array {
            $rev = $this->normalizeZero(round((float) $row['revenue'], 2));
            $sublabel = $customerId === null
                ? "{$row['orders_count']} nota"
                : $this->formatCompactQty((float) $row['qty']).($row['unit'] !== '' ? " {$row['unit']}" : '');

            $href = $customerId === null
                ? route('admin.dashboard', ['period' => $period, 'customer_id' => $row['id']])
                : route('supply-orders.index', ['status' => 'delivered', 'period' => $period, 'customer_id' => $customerId]);

            return [
                'id' => $row['id'],
                'label' => $row['label'],
                'sublabel' => $sublabel,
                'value' => $rev,
                'share_pct' => $totalRevenue > 0 ? round(($rev / $totalRevenue) * 100, 1) : null,
                'note' => null,
                'href' => $href,
                'route_name' => $customerId === null ? 'admin.dashboard' : 'supply-orders.index',
            ];
        }, array_slice($revenueList, 0, 5));

        $receivableRows = [];
        $cashInRows = [];

        foreach ($invoices as $inv) {
            if (! in_array($inv->status, MonthlyInvoice::FINAL_STATUSES, true)) {
                continue;
            }
            if ($customerId !== null && (int) $inv->customer_id !== $customerId) {
                continue;
            }

            $invCustomer = (string) ($inv->getAttribute('customer_name') ?: $inv->customer?->name ?: '-');
            $effectivePaidDate = $inv->paid_date?->toDateString()
                ?? $inv->paid_at?->copy()->timezone($tz)->toDateString();

            if (
                $inv->status === MonthlyInvoice::STATUS_PAID
                && $effectivePaidDate !== null
                && $effectivePaidDate >= $start
                && $effectivePaidDate <= $cutoffDate
            ) {
                $paidAmount = $this->normalizeZero(round((float) ($inv->paid_amount ?? $inv->total_amount), 2));
                $paidDateLabel = Carbon::createFromFormat('!Y-m-d', $effectivePaidDate, $tz)
                    ->locale('id')
                    ->translatedFormat('j M Y');
                $cashInRows[] = [
                    'id' => $inv->id,
                    'label' => (string) $inv->invoice_number,
                    'sublabel' => "{$invCustomer} · Lunas {$paidDateLabel}",
                    'value' => $paidAmount,
                    'share_pct' => $totalCashIn > 0 ? round(($paidAmount / $totalCashIn) * 100, 1) : null,
                    'note' => null,
                    'href' => route('monthly-invoices.show', $inv->id),
                    'route_name' => 'monthly-invoices.show',
                ];
            }

            $issueDate = $inv->issue_date?->toDateString();
            $isUnpaidAtCutoff = in_array($inv->status, MonthlyInvoice::RECEIVABLE_STATUSES, true)
                || ($inv->status === MonthlyInvoice::STATUS_PAID && $effectivePaidDate !== null && $effectivePaidDate > $cutoffDate);

            if ($issueDate !== null && $issueDate <= $cutoffDate && $isUnpaidAtCutoff) {
                $balance = $this->normalizeZero($inv->historicalTotalAsOf($cutoffDate));
                $issueCarbon = Carbon::createFromFormat('!Y-m-d', $issueDate, $tz)->startOfDay();
                $ageDays = max(0, (int) $issueCarbon->diffInDays($cutoffCarbon, false));
                $dueDate = $inv->due_date?->toDateString();
                $isOverdue = $dueDate !== null && $dueDate < $cutoffDate;

                $receivableRows[] = [
                    'id' => $inv->id,
                    'label' => (string) $inv->invoice_number,
                    'sublabel' => "{$invCustomer} · {$ageDays} hari",
                    'value' => $balance,
                    'share_pct' => $totalReceivables > 0 ? round(($balance / $totalReceivables) * 100, 1) : null,
                    'is_overdue' => $isOverdue,
                    'note' => $isOverdue ? 'Lewat jatuh tempo' : null,
                    'href' => route('monthly-invoices.show', $inv->id),
                    'route_name' => 'monthly-invoices.show',
                ];
            }
        }

        usort($receivableRows, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);
        usort($cashInRows, static fn (array $a, array $b): int => $b['value'] <=> $a['value']);

        $result = [
            'revenue' => $revenueBreakdown,
            'receivables' => array_slice($receivableRows, 0, 5),
            'cash_in' => array_slice($cashInRows, 0, 5),
        ];

        if ($canViewProfit) {
            $profitList = array_values($groups);
            usort($profitList, static function (array $a, array $b): int {
                $completeA = ((int) $a['incomplete_lines']) === 0 ? 0 : 1;
                $completeB = ((int) $b['incomplete_lines']) === 0 ? 0 : 1;
                if ($completeA !== $completeB) {
                    return $completeA <=> $completeB;
                }
                if ($completeA === 0) {
                    $profitA = (float) $a['revenue'] - (float) $a['known_cogs'];
                    $profitB = (float) $b['revenue'] - (float) $b['known_cogs'];

                    return $profitB <=> $profitA;
                }

                return (float) $b['revenue'] <=> (float) $a['revenue'];
            });

            $positiveProfitSum = 0.0;
            foreach ($profitList as $row) {
                if ((int) $row['incomplete_lines'] === 0) {
                    $p = (float) $row['revenue'] - (float) $row['known_cogs'];
                    if ($p > 0) {
                        $positiveProfitSum += $p;
                    }
                }
            }

            $result['profit'] = array_map(function (array $row) use ($customerId, $period, $positiveProfitSum): array {
                $rev = $this->normalizeZero(round((float) $row['revenue'], 2));
                $isComplete = ((int) $row['incomplete_lines']) === 0;
                $profit = $isComplete ? $this->normalizeZero(round($rev - (float) $row['known_cogs'], 2)) : null;
                $marginPct = ($isComplete && $rev > 0 && $profit !== null)
                    ? round(($profit / $rev) * 100, 1)
                    : null;
                $sublabel = $customerId === null
                    ? "{$row['orders_count']} nota"
                    : $this->formatCompactQty((float) $row['qty']).($row['unit'] !== '' ? " {$row['unit']}" : '');
                $targetCustomerId = $customerId === null ? (int) $row['id'] : $customerId;

                return [
                    'id' => $row['id'],
                    'label' => $row['label'],
                    'sublabel' => $sublabel,
                    'value' => $profit,
                    'share_pct' => ($profit !== null && $profit > 0 && $positiveProfitSum > 0)
                        ? round(($profit / $positiveProfitSum) * 100, 1)
                        : null,
                    'note' => $isComplete
                        ? ($marginPct !== null ? 'Margin '.number_format($marginPct, 1, ',', '.').'%' : null)
                        : 'HPP belum lengkap',
                    'href' => route('admin.analytics', ['period' => $period, 'customer_id' => $targetCustomerId]),
                    'route_name' => 'admin.analytics',
                ];
            }, array_slice($profitList, 0, 5));
        }

        return $result;
    }

    private function formatCompactQty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',');
    }

    private function normalizeZero(float $value): float
    {
        return abs($value) < 0.000001 ? 0.0 : $value;
    }
}
