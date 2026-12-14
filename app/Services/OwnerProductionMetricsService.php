<?php

namespace App\Services;

use App\Enums\ProductionPlanStatus;
use App\Models\Production;
use App\Models\ProductionPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class OwnerProductionMetricsService
{
    /**
     * Status rencana yang tidak dihitung ke dalam target/capaian operasional aktif.
     *
     * @return list<string>
     */
    public function excludedStatuses(): array
    {
        return [
            ProductionPlanStatus::Draft->value,
            ProductionPlanStatus::Cancelled->value,
        ];
    }

    /**
     * Selesaikan batas tanggal periode [fromDate, toDate] pada timezone aplikasi (Asia/Jakarta).
     *
     * @return array{0: string, 1: string}|null
     */
    public function resolvePeriodBounds(string $period, ?Carbon $referenceDate = null): ?array
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $today = ($referenceDate ? $referenceDate->copy()->timezone($timezone) : Carbon::today($timezone))->startOfDay();

        return match ($period) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'this_week', '7' => [
                $today->copy()->startOfWeek()->toDateString(),
                $today->copy()->endOfWeek()->toDateString(),
            ],
            'this_month', 'month' => [
                $today->copy()->startOfMonth()->toDateString(),
                $today->copy()->endOfMonth()->toDateString(),
            ],
            default => null,
        };
    }

    /**
     * Terapkan filter periode tunggal pada query ProductionPlan (jadwal ATAU realisasi berada pada rentang).
     *
     * @param  Builder<ProductionPlan>  $query
     * @param  array{0: string, 1: string}|null  $bounds
     */
    public function applyPeriodFilter(Builder $query, ?array $bounds): void
    {
        if ($bounds === null) {
            return;
        }

        [$fromDate, $toDate] = $bounds;

        $query->where(function (Builder $q) use ($fromDate, $toDate): void {
            $q->where(function (Builder $planQ) use ($fromDate, $toDate): void {
                $planQ->whereDate('production_date', '>=', $fromDate)
                    ->whereDate('production_date', '<=', $toDate);
            })->orWhereHas('details.production', function (Builder $prodQ) use ($fromDate, $toDate): void {
                $prodQ->whereDate('production_date', '>=', $fromDate)
                    ->whereDate('production_date', '<=', $toDate);
            });
        });
    }

    /**
     * Hitung seluruh ringkasan produksi Owner secara konsisten untuk Dashboard, Monitoring, dan Laporan.
     *
     * @param  array{0: string, 1: string}|null  $customBounds
     * @return array{
     *     bounds: array{0: string, 1: string}|null,
     *     scheduled_plans: Collection<int, ProductionPlan>,
     *     unique_plans: Collection<int, ProductionPlan>,
     *     total_planned_portions: int,
     *     scheduled_actual_portions: int,
     *     total_actual_portions: int,
     *     early_realized_portions: int,
     *     overall_efficiency_rate: float,
     *     scheduled_batch_count: int,
     *     in_progress_batch_count: int,
     *     active_batch_count: int,
     *     completed_batch_count: int,
     *     summary_plan_ids: Collection<int, int>
     * }
     */
    public function summarize(string $period = 'today', ?Carbon $referenceDate = null, ?array $customBounds = null): array
    {
        $bounds = $customBounds ?? $this->resolvePeriodBounds($period, $referenceDate);
        $excludedStatuses = $this->excludedStatuses();

        $scheduledPlans = ProductionPlan::query()
            ->select(['id', 'plan_number', 'catering_order_id', 'production_date', 'status'])
            ->whereNotIn('status', $excludedStatuses)
            ->when($bounds !== null, function (Builder $q) use ($bounds): void {
                $q->whereBetween('production_date', [$bounds[0], $bounds[1].' 23:59:59']);
            })
            ->with([
                'details:id,production_plan_id,product_id,product_name_snapshot,planned_quantity',
                'details.product:id,name',
                'details.production:id,production_plan_detail_id,production_date,actual_quantity',
            ])
            ->get()
            ->unique('id')
            ->values();

        $totalPlannedPortions = (int) $scheduledPlans->sum(fn (ProductionPlan $plan): int => $plan->totalPlannedQuantity());
        $scheduledActualPortions = (int) $scheduledPlans->sum(fn (ProductionPlan $plan): int => $plan->totalActualQuantity());

        if ($bounds !== null) {
            $periodProductions = Production::query()
                ->select(['id', 'production_plan_detail_id', 'production_date', 'actual_quantity'])
                ->whereBetween('production_date', [$bounds[0], $bounds[1].' 23:59:59'])
                ->whereHas('planDetail.plan', function (Builder $q) use ($excludedStatuses): void {
                    $q->whereNotIn('status', $excludedStatuses);
                })
                ->with(['planDetail:id,production_plan_id', 'planDetail.plan:id,production_date'])
                ->get();

            $totalActualPortions = (int) $periodProductions->sum('actual_quantity');
            $earlyRealizedPortions = (int) $periodProductions
                ->filter(function (Production $production) use ($bounds): bool {
                    $planDate = $production->planDetail?->plan?->production_date?->toDateString();

                    return $planDate !== null && ($planDate < $bounds[0] || $planDate > $bounds[1]);
                })
                ->sum('actual_quantity');
        } else {
            $totalActualPortions = $scheduledActualPortions;
            $earlyRealizedPortions = 0;
        }

        $overallEfficiencyRate = $totalPlannedPortions > 0
            ? round(($scheduledActualPortions / $totalPlannedPortions) * 100, 1)
            : 0.0;

        $uniqueQuery = ProductionPlan::query()
            ->whereNotIn('status', $excludedStatuses)
            ->with(['details.product', 'details.production']);
        $this->applyPeriodFilter($uniqueQuery, $bounds);

        $uniquePlans = $uniqueQuery->get()->unique('id')->values();

        $statusVal = fn (ProductionPlan $plan): string => $plan->status instanceof ProductionPlanStatus
            ? $plan->status->value
            : (string) $plan->status;

        $scheduledBatchCount = $uniquePlans->filter(fn (ProductionPlan $p): bool => $statusVal($p) === ProductionPlanStatus::Scheduled->value)->count();
        $inProgressBatchCount = $uniquePlans->filter(fn (ProductionPlan $p): bool => $statusVal($p) === ProductionPlanStatus::InProgress->value)->count();
        $completedBatchCount = $uniquePlans->filter(fn (ProductionPlan $p): bool => $statusVal($p) === ProductionPlanStatus::Completed->value)->count();

        return [
            'bounds' => $bounds,
            'scheduled_plans' => $scheduledPlans,
            'unique_plans' => $uniquePlans,
            'total_planned_portions' => $totalPlannedPortions,
            'scheduled_actual_portions' => $scheduledActualPortions,
            'total_actual_portions' => $totalActualPortions,
            'early_realized_portions' => $earlyRealizedPortions,
            'overall_efficiency_rate' => $overallEfficiencyRate,
            'scheduled_batch_count' => $scheduledBatchCount,
            'in_progress_batch_count' => $inProgressBatchCount,
            'active_batch_count' => $scheduledBatchCount + $inProgressBatchCount,
            'completed_batch_count' => $completedBatchCount,
            'summary_plan_ids' => $uniquePlans->pluck('id')->values(),
        ];
    }
}
