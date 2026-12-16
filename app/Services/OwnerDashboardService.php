<?php

namespace App\Services;

use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Ingredient;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use stdClass;

class OwnerDashboardService
{
    public function __construct(private readonly OwnerProductionMetricsService $productionMetrics) {}

    /**
     * @return array{
     *     today: Carbon, periode: string, periodeLabel: string, periodTabs: list<array{string, string}>,
     *     target: int, scheduledActual: int, actual: int, earlyActual: int, achievement: int, planDone: int,
     *     displayActual: int, statusCounts: Collection<string, int>, planTotal: int,
     *     trend: list<array{label: string, target: int, actual: int}>,
     *     menuRows: Collection<int, array{name: string, qty: int}>, menuSum: int,
     *     ordersInPeriod: int, customerCount: int, poInPeriod: int, poActive: int, ingredientTotal: int,
     *     ingredientSafe: int, ingredientOut: int, attentionCount: int, receiptsInPeriod: int,
     *     pendingRequestCount: int, lowStockItems: Collection<int, Ingredient>, stockHealth: int,
     *     stockUrl: string, metrics: list<array{label: string, value: string, unit: string, caption: string, href: string, icon: string, valueClass: string}>,
     *     divisions: list<array{title: string, link: string, href: string, tiles: list<array{string, string, string}>}>
     * }
     */
    public function build(string $periode = 'today', ?CarbonInterface $today = null): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $today = $today ? Carbon::instance($today)->timezone($timezone) : now($timezone);
        $periode = in_array($periode, ['today', '7', 'month'], true) ? $periode : 'today';
        $periodeLabel = ['today' => 'Hari ini', '7' => 'Minggu ini', 'month' => 'Bulan ini'][$periode];
        $periodTabs = [['today', 'Hari Ini'], ['7', 'Minggu Ini'], ['month', 'Bulan Ini']];

        $ownerMetrics = $this->productionMetrics->summarize($periode, $today);
        [$fromStr, $toStr] = $ownerMetrics['bounds'];
        $toEndStr = $toStr.' 23:59:59';
        $validPlans = $ownerMetrics['unique_plans'];
        $target = $ownerMetrics['total_planned_portions'];
        $scheduledActual = $ownerMetrics['scheduled_actual_portions'];
        $actual = $ownerMetrics['total_actual_portions'];
        $earlyActual = $ownerMetrics['early_realized_portions'];
        $achievement = (int) min(100, round($ownerMetrics['overall_efficiency_rate']));
        $planDone = $ownerMetrics['completed_batch_count'];

        $statusCounts = $this->plansInPeriod($fromStr, $toEndStr)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn (int|string $count): int => (int) $count);
        $planTotal = (int) $statusCounts->sum();

        $chartStart = $periode === 'month' ? $today->copy()->startOfMonth() : $today->copy()->subDays(6)->startOfDay();
        $chartPlans = $periode === 'month'
            ? $validPlans
            : $this->plansInPeriod($chartStart->toDateString(), $toEndStr)
                ->select(['id', 'production_date', 'status'])
                ->whereIn('status', ['scheduled', 'in_progress', 'completed'])
                ->with([
                    'details:id,production_plan_id,planned_quantity',
                    'details.production:id,production_plan_detail_id,production_date,actual_quantity',
                ])->get();
        $trend = $this->dailyTrend($chartPlans, $chartStart, $today);
        $menuRows = $this->topMenus($validPlans);
        $menuSum = (int) $menuRows->sum('qty');

        $ownerKpis = $this->kpis($fromStr, $toEndStr);
        $ordersInPeriod = (int) ($ownerKpis->orders_in_period ?? 0);
        $customerCount = (int) ($ownerKpis->customer_count ?? 0);
        $poInPeriod = (int) ($ownerKpis->po_in_period ?? 0);
        $poActive = (int) ($ownerKpis->po_active ?? 0);
        $ingredientTotal = (int) ($ownerKpis->ingredient_total ?? 0);
        $ingredientSafe = (int) ($ownerKpis->ingredient_safe ?? 0);
        $ingredientOut = (int) ($ownerKpis->ingredient_out ?? 0);
        $attentionCount = (int) ($ownerKpis->attention_count ?? 0);
        $receiptsInPeriod = (int) ($ownerKpis->receipts_in_period ?? 0);
        $pendingRequestCount = (int) ($ownerKpis->pending_request_count ?? 0);

        $lowStockItems = Ingredient::active()->lowStock()
            ->orderBy('current_stock')
            ->limit(5)
            ->get(['id', 'name', 'unit', 'current_stock', 'minimum_stock']);

        $fmt = fn (int $value): string => number_format($value, 0, ',', '.');
        $pct = fn (int $part, int $total): int => $total > 0 ? (int) min(100, round($part / $total * 100)) : 0;
        $stockHealth = $pct($ingredientSafe, $ingredientTotal);
        $stockUrl = route(Route::has('owner.stock-monitoring.index') ? 'owner.stock-monitoring.index' : 'owner.reports.index');
        $displayActual = $target > 0 ? $scheduledActual : $actual;
        $productionCaption = $target > 0
            ? ('Pencapaian '.$achievement.'% dari target '.$fmt($target).' porsi'.($earlyActual > 0 ? ' (+'.$fmt($earlyActual).' porsi realisasi awal)' : ''))
            : ($earlyActual > 0 ? 'Realisasi awal dari jadwal lain (target periode 0 porsi)' : 'Pencapaian 0% dari target 0 porsi');
        $metrics = [
            ['label' => 'Realisasi Produksi', 'value' => $fmt($displayActual), 'unit' => 'porsi', 'caption' => $productionCaption, 'href' => route('owner.production-monitoring.index'), 'icon' => 'check', 'valueClass' => 'text-primary'],
            ['label' => 'Pesanan Katering', 'value' => $fmt($ordersInPeriod), 'unit' => 'pesanan', 'caption' => $fmt($customerCount).' pelanggan terdaftar', 'href' => route('catering-orders.index'), 'icon' => 'clipboard', 'valueClass' => 'text-ink'],
            ['label' => 'Penerimaan Bahan', 'value' => $fmt($receiptsInPeriod), 'unit' => 'penerimaan', 'caption' => $fmt($poInPeriod).' purchase order pada periode ini', 'href' => route('material-receipts.index'), 'icon' => 'calendar', 'valueClass' => 'text-ink'],
            ['label' => 'Kesehatan Stok', 'value' => $stockHealth.'%', 'unit' => '', 'caption' => $fmt($attentionCount).' bahan menipis atau habis', 'href' => $stockUrl, 'icon' => 'warning', 'valueClass' => $attentionCount > 0 ? 'text-warning-text' : 'text-success-text'],
        ];

        $divisions = [
            [
                'title' => 'Gudang', 'link' => 'Lihat detail gudang', 'href' => $stockUrl,
                'tiles' => [
                    ['Stok habis', $fmt($ingredientOut).' bahan', $ingredientOut > 0 ? 'text-danger-text' : 'text-ink'],
                    ['Stok menipis', $fmt(max(0, $attentionCount - $ingredientOut)).' bahan', 'text-ink'],
                    ['Permintaan menunggu', $fmt($pendingRequestCount), $pendingRequestCount > 0 ? 'text-warning-text' : 'text-ink'],
                    ['Penerimaan', $fmt($receiptsInPeriod), 'text-ink'],
                ],
            ],
            [
                'title' => 'Produksi', 'link' => 'Lihat detail produksi', 'href' => route('owner.production-monitoring.index'),
                'tiles' => [
                    ['Porsi terealisasi', $fmt($displayActual), 'text-primary'],
                    ['Pencapaian target', $achievement.'%', 'text-ink'],
                    ['Rencana selesai', $planDone.' / '.$validPlans->count(), 'text-ink'],
                    ['Rencana dibatalkan', $fmt($statusCounts->get('cancelled', 0)), $statusCounts->get('cancelled', 0) > 0 ? 'text-danger-text' : 'text-ink'],
                ],
            ],
            [
                'title' => 'Pesanan dan Pengadaan', 'link' => 'Lihat pesanan', 'href' => route('catering-orders.index'),
                'tiles' => [
                    ['Pesanan katering', $fmt($ordersInPeriod), 'text-ink'],
                    ['Pelanggan', $fmt($customerCount), 'text-ink'],
                    ['PO pada periode', $fmt($poInPeriod), 'text-ink'],
                    ['PO belum selesai', $fmt($poActive), $poActive > 0 ? 'text-warning-text' : 'text-ink'],
                ],
            ],
        ];

        return compact(
            'today', 'periode', 'periodeLabel', 'periodTabs', 'target', 'scheduledActual', 'actual',
            'earlyActual', 'achievement', 'planDone', 'displayActual', 'statusCounts', 'planTotal',
            'trend', 'menuRows', 'menuSum', 'ordersInPeriod', 'customerCount', 'poInPeriod', 'poActive',
            'ingredientTotal', 'ingredientSafe', 'ingredientOut', 'attentionCount', 'receiptsInPeriod',
            'pendingRequestCount', 'lowStockItems', 'stockHealth', 'stockUrl', 'metrics', 'divisions',
        );
    }

    /**
     * @return Builder<ProductionPlan>
     */
    private function plansInPeriod(string $start, string $end): Builder
    {
        return ProductionPlan::query()->where(function (Builder $plans) use ($start, $end): void {
            $plans->whereBetween('production_date', [$start, $end])
                ->orWhereHas('details.production', function (Builder $productions) use ($start, $end): void {
                    $productions->whereBetween('production_date', [$start, $end]);
                });
        });
    }

    /**
     * @param  Collection<int, ProductionPlan>  $plans
     * @return list<array{label: string, target: int, actual: int}>
     */
    private function dailyTrend(Collection $plans, Carbon $start, Carbon $today): array
    {
        $targets = [];
        $actuals = [];
        foreach ($plans as $plan) {
            $scheduledDate = $plan->production_date?->toDateString();
            $targets[$scheduledDate] = ($targets[$scheduledDate] ?? 0) + $plan->totalPlannedQuantity();

            foreach ($plan->details as $detail) {
                $production = $detail->production;
                if (! $production) {
                    continue;
                }

                $recordedDate = $production->production_date?->toDateString() ?? $scheduledDate;
                $actuals[$recordedDate] = ($actuals[$recordedDate] ?? 0) + (int) $production->actual_quantity;
            }
        }

        $trend = [];
        for ($date = $start->copy()->locale('id'); $date->lte($today); $date->addDay()) {
            $key = $date->toDateString();
            $trend[] = [
                'label' => $date->translatedFormat('d M'),
                'target' => $targets[$key] ?? 0,
                'actual' => $actuals[$key] ?? 0,
            ];
        }

        return $trend;
    }

    /**
     * @param  Collection<int, ProductionPlan>  $plans
     * @return Collection<int, array{name: string, qty: int}>
     */
    private function topMenus(Collection $plans): Collection
    {
        $totals = $plans->flatMap(fn (ProductionPlan $plan): Collection => $plan->details)
            ->groupBy(fn (ProductionPlanDetail $detail): string => $detail->product?->name ?? 'Menu tidak ditemukan')
            ->map(fn (Collection $details): int => (int) $details->sum('planned_quantity'))
            ->sortDesc();

        $rows = $totals->take(4)->map(fn (int $quantity, string $name): array => ['name' => $name, 'qty' => $quantity])->values();
        $others = $totals->slice(4)->sum();
        if ($others > 0) {
            $rows->push(['name' => 'Menu lainnya', 'qty' => (int) $others]);
        }

        return $rows;
    }

    private function kpis(string $fromStr, string $toEndStr): stdClass
    {
        $poDone = [
            PurchaseOrderStatus::Draft->value,
            PurchaseOrderStatus::Cancelled->value,
            PurchaseOrderStatus::Received->value,
            PurchaseOrderStatus::PartiallyReceived->value,
        ];
        $poDoneIn = implode(',', array_fill(0, count($poDone), '?'));
        $receiptConfirmedVals = MaterialReceiptStatus::confirmedValues();
        $receiptConfirmedIn = implode(',', array_fill(0, count($receiptConfirmedVals), '?'));

        return DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM catering_orders WHERE deleted_at IS NULL AND delivery_date >= ? AND delivery_date <= ?) AS orders_in_period,
                (SELECT COUNT(*) FROM customers WHERE deleted_at IS NULL) AS customer_count,
                (SELECT COUNT(*) FROM purchase_orders WHERE deleted_at IS NULL AND order_date >= ? AND order_date <= ? AND status NOT IN (?)) AS po_in_period,
                (SELECT COUNT(*) FROM purchase_orders WHERE deleted_at IS NULL AND status NOT IN ({$poDoneIn})) AS po_active,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ?) AS ingredient_total,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock > minimum_stock) AS ingredient_safe,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= 0) AS ingredient_out,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= minimum_stock) AS attention_count,
                (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptConfirmedIn}) AND receipt_date >= ? AND receipt_date <= ?) AS receipts_in_period,
                (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND status IN ('pending', 'approved_waiting_delivery', 'partially_fulfilled', 'submitted', 'requested', 'menunggu', 'diajukan', 'waiting')) AS pending_request_count",
            array_merge(
                [$fromStr, $toEndStr, $fromStr, $toEndStr],
                [PurchaseOrderStatus::Cancelled->value],
                $poDone,
                [true, true, true, true],
                $receiptConfirmedVals,
                [$fromStr, $toEndStr]
            )
        );
    }
}
