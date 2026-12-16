<?php

namespace App\Http\Controllers;

use App\Enums\ProductionPlanStatus;
use App\Models\ProductionPlan;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductionDashboardController extends Controller
{
    public function __invoke(): InertiaResponse
    {
        $today = Carbon::today();
        $todayStr = $today->toDateString();
        $startDate = $today->copy()->subDays(6);

        $excludedStatuses = [
            ProductionPlanStatus::Draft->value,
            ProductionPlanStatus::Cancelled->value,
        ];

        // 1 round-trip SQL untuk metrik skalar dashboard produksi
        $counts = DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM production_plans WHERE deleted_at IS NULL AND status IN (?, ?)) AS active_plan_count,
                (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND status = 'pending') AS pending_materials",
            [
                ProductionPlanStatus::Scheduled->value,
                ProductionPlanStatus::InProgress->value,
            ]
        );

        $activePlanCount = (int) ($counts->active_plan_count ?? 0);
        $pendingMaterials = (int) ($counts->pending_materials ?? 0);

        // Rencana yang masih berjalan (lean select + eager load)
        $activePlans = ProductionPlan::query()
            ->select(['id', 'plan_number', 'catering_order_id', 'production_date', 'status'])
            ->whereIn('status', [
                ProductionPlanStatus::Scheduled->value,
                ProductionPlanStatus::InProgress->value,
            ])
            ->with([
                'details:id,production_plan_id,product_id,product_name_snapshot,planned_quantity',
                'details.product:id,name',
                'details.production:id,production_plan_detail_id,actual_quantity',
            ])
            ->orderByDesc('production_date')
            ->orderByDesc('id')
            ->take(5)
            ->get();

        // Data target dan realisasi 7 hari terakhir (sargable range agar index production_date terpakai)
        $weeklyPlans = ProductionPlan::query()
            ->select(['id', 'production_date', 'status'])
            ->whereBetween('production_date', [
                $startDate->toDateString(),
                $today->copy()->endOfDay()->toDateTimeString(),
            ])
            ->whereNotIn('status', $excludedStatuses)
            ->with([
                'details:id,production_plan_id,planned_quantity',
                'details.production:id,production_plan_detail_id,actual_quantity',
            ])
            ->get();

        $todayPlans = $weeklyPlans->filter(
            fn (ProductionPlan $plan): bool => $plan->production_date?->toDateString() === $todayStr
        );

        $todayTarget = (int) $todayPlans->sum(
            fn (ProductionPlan $plan): int => $plan->totalPlannedQuantity()
        );

        $todayActual = (int) $todayPlans->sum(
            fn (ProductionPlan $plan): int => $plan->totalActualQuantity()
        );

        $completionRate = $todayTarget > 0
            ? round(($todayActual / $todayTarget) * 100, 1)
            : 0.0;

        $weeklyChart = collect(range(0, 6))->map(
            function (int $offset) use ($startDate, $weeklyPlans): array {
                $date = $startDate->copy()->addDays($offset)->locale('id');

                $plans = $weeklyPlans->filter(
                    fn (ProductionPlan $plan): bool => $plan->production_date?->toDateString() === $date->toDateString()
                );

                return [
                    'date' => $date->format('d/m'),
                    'label' => $date->translatedFormat('D'),
                    'target' => (int) $plans->sum(
                        fn (ProductionPlan $plan): int => $plan->totalPlannedQuantity()
                    ),
                    'actual' => (int) $plans->sum(
                        fn (ProductionPlan $plan): int => $plan->totalActualQuantity()
                    ),
                ];
            }
        )->values()->all();

        $serializedPlans = $activePlans->map(static function (ProductionPlan $plan): array {
            $statusValue = $plan->status instanceof BackedEnum
                ? (string) $plan->status->value
                : (string) $plan->status;

            $menuNames = $plan->details
                ->map(static fn ($detail): ?string => $detail->product?->name ?? $detail->product_name_snapshot)
                ->filter()
                ->join(', ');

            return [
                'id' => $plan->id,
                'plan_number' => $plan->plan_number,
                'production_date' => $plan->production_date?->locale('id')->translatedFormat('d M Y') ?? '-',
                'details_count' => $plan->details->count(),
                'menu_summary' => $menuNames !== '' ? $menuNames : 'Belum ada menu',
                'total_planned' => $plan->totalPlannedQuantity(),
                'total_actual' => $plan->totalActualQuantity(),
                'status' => $statusValue,
            ];
        })->values()->all();

        return Inertia::render('Dashboards/Produksi', [
            'todayFormatted' => $today->locale('id')->translatedFormat('d F Y'),
            'activePlanCount' => $activePlanCount,
            'todayTarget' => $todayTarget,
            'todayActual' => $todayActual,
            'pendingMaterials' => $pendingMaterials,
            'completionRate' => $completionRate,
            'activePlans' => $serializedPlans,
            'weeklyChart' => $weeklyChart,
        ]);
    }
}
