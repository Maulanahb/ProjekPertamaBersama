<?php

namespace App\Http\Controllers\Owner;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\CateringOrder;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\OwnerProductionMetricsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ReportController extends Controller
{
    /**
     * Monitoring Evaluasi Kepatuhan Profil Gizi Menu Hidangan (UC-11, FR-39).
     */
    public function nutrition(Request $request): View
    {
        $baseQuery = Product::query()->active();

        $averageCalories = round((float) ($baseQuery->avg('calories') ?? 0), 1);
        $averageProtein = round((float) ($baseQuery->avg('protein') ?? 0), 1);
        $averageFat = round((float) ($baseQuery->avg('fat') ?? 0), 1);
        $averageCarbs = round((float) ($baseQuery->avg('carbohydrates') ?? 0), 1);
        $averageFiber = round((float) ($baseQuery->avg('dietary_fiber') ?? 0), 1);

        $products = Product::query()
            ->active()
            ->withCount('recipeItems')
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('owner.nutrition.index', [
            'products' => $products,
            'avgCalories' => $averageCalories,
            'avgProtein' => $averageProtein,
            'avgFat' => $averageFat,
            'avgCarbs' => $averageCarbs,
            'avgFiber' => $averageFiber,
        ]);
    }

    /**
     * Halaman Hub Pusat Cetak Laporan Resmi Eksekutif Owner (UC-12, FR-40).
     */
    public function index(): View
    {
        return view('owner.reports.index', [
            'currentMonth' => Carbon::now()->format('Y-m'),
            'today' => Carbon::now()->format('Y-m-d'),
        ]);
    }

    /**
     * Laporan Resmi Rekapitulasi Produksi Masak Dapur (Print Ready Layout).
     */
    public function production(Request $request, OwnerProductionMetricsService $metricsService): View
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($timezone);
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $plans = ProductionPlan::query()
            ->with(['details.product', 'details.production', 'creator'])
            ->whereNotIn('status', $metricsService->excludedStatuses())
            ->whereDate('production_date', '>=', $fromDate)
            ->whereDate('production_date', '<=', $toDate)
            ->orderBy('production_date')
            ->orderBy('id')
            ->get();

        $totalPlanned = 0;
        $totalActual = 0;

        foreach ($plans as $plan) {
            $totalPlanned += $plan->totalPlannedQuantity();
            $totalActual += $plan->totalActualQuantity();
        }

        $achievementRate = $totalPlanned > 0
            ? round(($totalActual / $totalPlanned) * 100, 1)
            : 0;

        return view('owner.reports.production-print', [
            'plans' => $plans,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'totalPlanned' => $totalPlanned,
            'totalActual' => $totalActual,
            'achievementRate' => $achievementRate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Mutasi & Persediaan Bahan Baku Gudang (Print Ready Layout).
     */
    public function inventory(Request $request): View
    {
        $fromDate = $request->input('from_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', Carbon::now()->endOfMonth()->format('Y-m-d'));

        $ingredients = Ingredient::query()
            ->active()
            ->orderBy('name')
            ->get();

        // Ambil agregat mutasi per bahan baku dalam rentang periode
        $transactions = IngredientStockTransaction::query()
            ->whereDate('transaction_date', '>=', $fromDate)
            ->whereDate('transaction_date', '<=', $toDate)
            ->get();

        $reportData = $ingredients->map(function ($ing) use ($transactions) {
            $ingTx = $transactions->where('ingredient_id', $ing->id);

            $totalIn = (float) $ingTx->where('transaction_type', 'in')->sum('quantity');
            $totalOut = (float) $ingTx->where('transaction_type', 'out')->sum('quantity');
            $totalAdj = (float) $ingTx->where('transaction_type', 'adjustment')->sum('quantity');
            $currentStock = (float) ($ing->current_stock ?? 0);

            return [
                'ingredient' => $ing,
                'total_in' => $totalIn,
                'total_out' => $totalOut,
                'total_adj' => $totalAdj,
                'current_stock' => $currentStock,
            ];
        });

        return view('owner.reports.inventory-print', [
            'reportData' => $reportData,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => Carbon::now(),
        ]);
    }

    /**
     * Laporan Resmi Kinerja & Rekapitulasi Mitra Supplier (Print Ready Layout).
     */
    public function suppliers(Request $request): View
    {
        $fromDate = $request->input('from_date', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', Carbon::now()->endOfMonth()->format('Y-m-d'));

        $suppliers = Supplier::query()
            ->with(['purchaseOrders' => function ($query) use ($fromDate, $toDate) {
                $query->whereDate('order_date', '>=', $fromDate)
                    ->whereDate('order_date', '<=', $toDate)
                    ->withSum('details as computed_total', 'subtotal');
            }])
            ->orderBy('name')
            ->get();

        $reportData = $suppliers->map(function ($supplier) {
            $allPos = $supplier->purchaseOrders;
            $activePos = $allPos->reject(fn ($po): bool => $po->status === PurchaseOrderStatus::Cancelled);
            $cancelledPos = $allPos->filter(fn ($po): bool => $po->status === PurchaseOrderStatus::Cancelled);

            $poCount = $activePos->count();
            $poSpend = (float) $activePos->sum(function ($po): float {
                $detailTotal = (float) ($po->computed_total ?? 0);

                return $detailTotal > 0 ? $detailTotal : (float) ($po->total_amount ?? 0);
            });

            return [
                'supplier' => $supplier,
                'po_count' => $poCount,
                'po_spend' => $poSpend,
                'cancelled_po_count' => $cancelledPos->count(),
                'latest_po' => $activePos->sortByDesc('order_date')->first(),
            ];
        });

        $totalAllPo = (int) $reportData->sum('po_count');
        $totalAllSpend = (float) $reportData->sum('po_spend');

        return view('owner.reports.supplier-print', [
            'reportData' => $reportData,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'totalAllPo' => $totalAllPo,
            'totalAllSpend' => $totalAllSpend,
            'printedAt' => Carbon::now(),
        ]);
    }

    /**
     * Laporan Resmi Pesanan Katering (Admin & Owner).
     */
    public function orders(Request $request): View
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $orders = CateringOrder::query()
            ->with(['customer:id,name', 'details.product:id,name'])
            ->whereDate('delivery_date', '>=', $fromDate)
            ->whereDate('delivery_date', '<=', $toDate)
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        return view('reports.orders-print', [
            'orders' => $orders,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Kartu Stok Detail (Gudang, Admin, Owner).
     */
    public function stockCards(Request $request): View
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $transactions = IngredientStockTransaction::query()
            ->with(['ingredient:id,name,unit', 'creator:id,name'])
            ->whereDate('transaction_date', '>=', $fromDate)
            ->whereDate('transaction_date', '<=', $toDate)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return view('reports.stock-cards-print', [
            'transactions' => $transactions,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Penerimaan Bahan Baku (Gudang, Admin, Owner).
     */
    public function materialReceipts(Request $request): View
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $receipts = MaterialReceipt::query()
            ->with(['supplier:id,name', 'purchaseOrder:id,po_number', 'details.ingredient:id,name,unit', 'creator:id,name', 'confirmer:id,name'])
            ->whereDate('receipt_date', '>=', $fromDate)
            ->whereDate('receipt_date', '<=', $toDate)
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->get();

        return view('reports.material-receipts-print', [
            'receipts' => $receipts,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Purchase Order (Gudang, Admin, Owner).
     */
    public function purchaseOrders(Request $request): View
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $purchaseOrders = PurchaseOrder::query()
            ->with(['supplier:id,name', 'creator:id,name'])
            ->withSum('details as computed_total', 'subtotal')
            ->whereDate('order_date', '>=', $fromDate)
            ->whereDate('order_date', '<=', $toDate)
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->get();

        return view('reports.purchase-orders-print', [
            'purchaseOrders' => $purchaseOrders,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Material Request (Gudang, Produksi, Admin, Owner).
     */
    public function materialRequests(Request $request): View
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $requests = MaterialRequest::query()
            ->with(['productionPlan:id,plan_number', 'requester:id,name', 'approver:id,name', 'details.ingredient:id,name,unit'])
            ->whereDate('request_date', '>=', $fromDate)
            ->whereDate('request_date', '<=', $toDate)
            ->orderByDesc('request_date')
            ->orderByDesc('id')
            ->get();

        return view('reports.material-requests-print', [
            'requests' => $requests,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Rencana Produksi & BOM (Produksi, Admin, Owner).
     */
    public function productionPlans(Request $request): View
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $plans = ProductionPlan::query()
            ->with(['cateringOrder.customer:id,name', 'details.product:id,name', 'creator:id,name'])
            ->whereDate('production_date', '>=', $fromDate)
            ->whereDate('production_date', '<=', $toDate)
            ->orderBy('production_date')
            ->orderBy('id')
            ->get();

        return view('reports.production-plans-print', [
            'plans' => $plans,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }

    /**
     * Laporan Resmi Pemakaian Bahan, Sisa Layak & Waste (Produksi, Admin, Owner).
     */
    public function materialUsages(Request $request): View
    {
        $now = Carbon::now(config('app.timezone', 'Asia/Jakarta'));
        $fromDate = $request->input('from_date', $now->copy()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', $now->copy()->endOfMonth()->format('Y-m-d'));

        $usages = ProductionMaterialUsage::query()
            ->with(['productionPlan:id,plan_number,production_date', 'ingredient:id,name,unit', 'recorder:id,name'])
            ->whereHas('productionPlan', function ($q) use ($fromDate, $toDate): void {
                $q->whereDate('production_date', '>=', $fromDate)
                    ->whereDate('production_date', '<=', $toDate);
            })
            ->orderByDesc('id')
            ->get();

        return view('reports.material-usages-print', [
            'usages' => $usages,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'printedAt' => $now,
        ]);
    }
}
