<?php

namespace App\Http\Controllers;

use App\Enums\ProductionPlanStatus;
use App\Models\ProductionPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductionDashboardController extends Controller
{
    public function __invoke(): View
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

        // Rencana yang masih berjalan (diurutkan rencana terbaru sama seperti di daftar rencana produksi dapur).
        $activePlans = ProductionPlan::query()
            ->whereIn('status', [
                ProductionPlanStatus::Scheduled->value,
                ProductionPlanStatus::InProgress->value,
            ])
            ->with(['details.product', 'details.production'])
            ->orderByDesc('production_date')
            ->orderByDesc('id')
            ->take(5)
            ->get();

        // Data target dan realisasi 7 hari terakhir (sekaligus dipakai untuk metrik hari ini tanpa query ganda).
        $weeklyPlans = ProductionPlan::query()
            ->whereDate('production_date', '>=', $startDate->toDateString())
            ->whereDate('production_date', '<=', $todayStr)
            ->whereNotIn('status', $excludedStatuses)
            ->with(['details.production'])
            ->get();

        $todayPlans = $weeklyPlans->filter(
            fn ($plan) => $plan->production_date?->toDateString() === $todayStr
        );

        $todayTarget = (int) $todayPlans->sum(
            fn ($plan) => $plan->totalPlannedQuantity()
        );

        $todayActual = (int) $todayPlans->sum(
            fn ($plan) => $plan->totalActualQuantity()
        );

        $completionRate = $todayTarget > 0
            ? round(($todayActual / $todayTarget) * 100, 1)
            : 0;

        $weeklyChart = collect(range(0, 6))->map(
            function ($offset) use ($startDate, $weeklyPlans) {
                $date = $startDate->copy()->addDays($offset);

                $plans = $weeklyPlans->filter(
                    fn ($plan) => $plan->production_date->toDateString()
                        === $date->toDateString()
                );

                return [
                    'date' => $date->format('d/m'),
                    'label' => $date->translatedFormat('D'),
                    'target' => (int) $plans->sum(
                        fn ($plan) => $plan->totalPlannedQuantity()
                    ),
                    'actual' => (int) $plans->sum(
                        fn ($plan) => $plan->totalActualQuantity()
                    ),
                ];
            }
        );

        return view('dashboard.produksi', [
            'today' => $today,
            'activePlanCount' => $activePlanCount,
            'todayTarget' => $todayTarget,
            'todayActual' => $todayActual,
            'pendingMaterials' => $pendingMaterials,
            'completionRate' => $completionRate,
            'activePlans' => $activePlans,
            'weeklyChart' => $weeklyChart,
        ]);
    }
}
