<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Services\OwnerProductionMetricsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductionMonitoringController extends Controller
{
    public function __construct(
        protected OwnerProductionMetricsService $metricsService
    ) {}

    /**
     * Menampilkan dashboard monitoring live capaian produksi dapur untuk Owner dan Admin (FR-37, UC-10).
     */
    public function index(Request $request): Response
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

        // Metrik Efisiensi Pemakaian Bahan Baku Riil Dapur dalam 1 query SQL agregat (tanpa hidrasi model PHP)
        $summaryPlanIds = $metrics['summary_plan_ids'];
        if ($summaryPlanIds->isNotEmpty()) {
            $usageAgg = ProductionMaterialUsage::query()
                ->whereIn('production_plan_id', $summaryPlanIds)
                ->selectRaw('COALESCE(SUM(planned_quantity), 0) as total_planned, COALESCE(SUM(actual_quantity), 0) as total_actual, COALESCE(SUM(difference_quantity), 0) as total_diff')
                ->first();

            $totalPlannedMaterial = (float) ($usageAgg->total_planned ?? 0);
            $totalActualMaterial = (float) ($usageAgg->total_actual ?? 0);
            $materialVariance = (float) ($usageAgg->total_diff ?? 0);
        } else {
            $totalPlannedMaterial = 0.0;
            $totalActualMaterial = 0.0;
            $materialVariance = 0.0;
        }

        // Query Tabel Pemantauan Batch Produksi Realtime (rencana unik)
        $plansQuery = ProductionPlan::query()
            ->with([
                'cateringOrder:id,order_number,customer_id',
                'cateringOrder.customer:id,name',
                'details:id,production_plan_id,product_id,planned_quantity',
                'details.product:id,name',
                'details.production',
                'materialUsages:id,production_plan_id,difference_quantity,needs_review',
            ])
            ->orderByDesc('production_date')
            ->orderByDesc('id');

        $this->metricsService->applyPeriodFilter($plansQuery, $metrics['bounds']);

        if ($status && $status !== 'all') {
            $plansQuery->where('status', $status);
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $plansQuery->where(function (Builder $q) use ($search, $like): void {
                $q->where('plan_number', $like, "%{$search}%")
                    ->orWhereHas('cateringOrder', function (Builder $orderQ) use ($search, $like): void {
                        $orderQ->where('order_number', $like, "%{$search}%")
                            ->orWhereHas('customer', function (Builder $custQ) use ($search, $like): void {
                                $custQ->where('name', $like, "%{$search}%");
                            });
                    });
            });
        }

        $plans = $plansQuery->paginate(10)->withQueryString()->through(
            static fn (ProductionPlan $plan): array => [
                'id' => $plan->id,
                'plan_number' => $plan->plan_number,
                'order_number' => $plan->cateringOrder?->order_number,
                'customer_name' => $plan->cateringOrder?->customer?->name,
                'production_date_formatted' => $plan->production_date?->translatedFormat('d F Y'),
                'plan_date_formatted' => $plan->plan_date?->format('d/m/Y'),
                'status' => $plan->status->value,
                'planned_portions' => $plan->totalPlannedQuantity(),
                'actual_portions' => $plan->totalActualQuantity(),
                'usages_count' => $plan->materialUsages->count(),
                'material_variance' => (float) $plan->materialUsages->sum('difference_quantity'),
                'needs_review' => $plan->materialUsages->contains('needs_review', true),
                'details' => $plan->details->map(static fn (ProductionPlanDetail $detail): array => [
                    'id' => $detail->id,
                    'name' => $detail->product?->name ?? 'Menu',
                    'planned_quantity' => (int) $detail->planned_quantity,
                    'actual_quantity' => (int) ($detail->production?->actual_quantity ?? 0),
                ])->values()->all(),
            ]
        );

        return Inertia::render('Owner/ProductionMonitoring', [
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
