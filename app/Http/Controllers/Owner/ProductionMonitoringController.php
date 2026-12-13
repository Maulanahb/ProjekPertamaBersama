<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Services\OwnerProductionMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductionMonitoringController extends Controller
{
    public function __construct(
        protected OwnerProductionMetricsService $metricsService
    ) {}

    /**
     * Menampilkan dashboard monitoring live capaian produksi dapur untuk Owner dan Admin (FR-37, UC-10).
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        if (! $user->isOwner() && ! $user->isAdmin()) {
            abort(403, 'Akses ditolak: Hanya Owner dan Admin yang memiliki otorisasi mengakses dashboard monitoring produksi.');
        }

        $period = (string) $request->input('period', 'today');
        $status = $request->input('status');
        $search = trim((string) $request->input('search'));

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::today($timezone);

        $metrics = $this->metricsService->summarize($period, $today);

        // Metrik Efisiensi Pemakaian Bahan Baku Riil Dapur (FR-35 & FR-37)
        $materialUsages = ProductionMaterialUsage::query()
            ->whereIn('production_plan_id', $metrics['summary_plan_ids'])
            ->get();

        $totalPlannedMaterial = (float) $materialUsages->sum('planned_quantity');
        $totalActualMaterial = (float) $materialUsages->sum('actual_quantity');
        $materialVariance = (float) $materialUsages->sum('difference_quantity');

        // Query Tabel Pemantauan Batch Produksi Realtime (rencana unik)
        $plansQuery = ProductionPlan::query()
            ->with([
                'cateringOrder.customer',
                'creator',
                'details.product',
                'details.production',
                'materialUsages.ingredient',
            ])
            ->orderByDesc('production_date')
            ->orderByDesc('id');

        $this->metricsService->applyPeriodFilter($plansQuery, $metrics['bounds']);

        if ($status && $status !== 'all') {
            $plansQuery->where('status', $status);
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $plansQuery->where(function ($q) use ($search, $like) {
                $q->where('plan_number', $like, "%{$search}%")
                    ->orWhereHas('cateringOrder', function ($orderQ) use ($search, $like) {
                        $orderQ->where('order_number', $like, "%{$search}%")
                            ->orWhereHas('customer', function ($custQ) use ($search, $like) {
                                $custQ->where('name', $like, "%{$search}%");
                            });
                    });
            });
        }

        $plans = $plansQuery->paginate(10)->withQueryString();

        return view('owner.production-monitoring.index', [
            'plans' => $plans,
            'period' => $period,
            'currentStatus' => $status,
            'currentSearch' => $search,
            'totalPlannedPortions' => $metrics['total_planned_portions'],
            'totalActualPortions' => $metrics['total_actual_portions'],
            'scheduledActualPortions' => $metrics['scheduled_actual_portions'],
            'earlyRealizedPortions' => $metrics['early_realized_portions'],
            'overallEfficiencyRate' => $metrics['overall_efficiency_rate'],
            'scheduledBatchCount' => $metrics['scheduled_batch_count'],
            'inProgressBatchCount' => $metrics['in_progress_batch_count'],
            'activeBatchCount' => $metrics['active_batch_count'],
            'completedBatchCount' => $metrics['completed_batch_count'],
            'totalPlannedMaterial' => $totalPlannedMaterial,
            'totalActualMaterial' => $totalActualMaterial,
            'materialVariance' => $materialVariance,
        ]);
    }
}
