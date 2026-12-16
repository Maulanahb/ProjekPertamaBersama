<?php

namespace App\Services;

use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\PurchaseOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class GudangDashboardService
{
    /**
     * @return array{
     *     today: CarbonInterface, totalIngredients: int, stockSummary: array{safe: int, low: int, out: int},
     *     attentionCount: int, pendingRequestCount: int, todayReceiptCount: int, pendingReceiptCount: int,
     *     criticalCount: int, criticalIngredients: Collection<int, Ingredient>, lowStockItems: Collection<int, Ingredient>,
     *     flowChart: list<array{label: string, date: string, in: float, out: float}>,
     *     recentTransactions: Collection<int, IngredientStockTransaction>, transactionTypes: Collection<int, string>,
     *     pendingRequests: Collection<int, MaterialRequest>, incomingOrders: Collection<int, PurchaseOrder>,
     *     pendingReceipts: Collection<int, MaterialReceipt>, safeRate: float,
     *     metrics: list<array{label: string, value: string, caption: string, href: string, icon: string, valueClass: string}>
     * }
     */
    public function build(?CarbonInterface $today = null): array
    {
        $today ??= now();
        $gudangKpis = $this->kpis($today);
        $totalIngredients = (int) ($gudangKpis->total_count ?? 0);
        $stockSummary = [
            'safe' => (int) ($gudangKpis->safe_count ?? 0),
            'low' => (int) ($gudangKpis->low_count ?? 0),
            'out' => (int) ($gudangKpis->out_count ?? 0),
        ];
        $attentionCount = $stockSummary['low'] + $stockSummary['out'];
        $pendingRequestCount = (int) ($gudangKpis->pending_request_count ?? 0);
        $todayReceiptCount = (int) ($gudangKpis->today_receipt_count ?? 0);
        $pendingReceiptCount = (int) ($gudangKpis->pending_receipt_count ?? 0);
        $lowStockItems = Ingredient::active()->lowStock()
            ->orderBy('current_stock')
            ->limit(8)
            ->get(['id', 'name', 'category', 'unit', 'current_stock', 'minimum_stock']);

        $flowChart = $this->flowChart($today);
        $recentTransactions = IngredientStockTransaction::query()
            ->with('ingredient:id,name,unit')
            ->latest()->limit(8)->get();
        $transactionTypes = $recentTransactions->mapWithKeys(fn (IngredientStockTransaction $transaction): array => [
            $transaction->id => $this->classify($transaction),
        ]);

        $pendingRequests = MaterialRequest::query()
            ->with(['productionPlan:id,plan_number', 'requestedBy:id,name'])
            ->withCount('details')
            ->whereIn('status', ['pending', 'approved_waiting_delivery', 'partially_fulfilled', 'submitted', 'requested', 'menunggu', 'diajukan', 'waiting'])
            ->latest()
            ->limit(5)
            ->get();

        $incomingOrders = PurchaseOrder::query()
            ->with('vendor:id,name')
            ->whereNotIn('status', [
                PurchaseOrderStatus::Draft,
                PurchaseOrderStatus::Cancelled,
                PurchaseOrderStatus::Received,
                PurchaseOrderStatus::PartiallyReceived,
            ])
            ->latest()
            ->limit(5)
            ->get();

        $pendingReceipts = MaterialReceipt::query()
            ->with(['purchaseOrder:id,order_number,vendor_id', 'purchaseOrder.vendor:id,name', 'supplier:id,name', 'creator:id,name'])
            ->pendingConfirmation()
            ->latest('receipt_date')
            ->latest('id')
            ->limit(6)
            ->get();
        $stockTotal = max(1, array_sum($stockSummary));
        $safeRate = round(($stockSummary['safe'] / $stockTotal) * 100, 1);

        $metrics = [
            ['label' => 'Jenis Bahan Baku',   'value' => number_format($totalIngredients, 0, ',', '.'),    'caption' => 'Terdaftar di gudang',               'href' => route('ingredients.index'),       'icon' => 'clipboard', 'valueClass' => 'text-ink'],
            ['label' => 'Permintaan Menunggu', 'value' => number_format($pendingRequestCount, 0, ',', '.'), 'caption' => 'Perlu diverifikasi gudang',        'href' => route('material-requests.index'), 'icon' => 'clock',     'valueClass' => $pendingRequestCount > 0 ? 'text-warning-text' : 'text-ink'],
            $pendingReceiptCount > 0
                ? ['label' => 'Penerimaan Menunggu', 'value' => number_format($pendingReceiptCount, 0, ',', '.'), 'caption' => 'Perlu konfirmasi fisik gudang', 'href' => route('material-receipts.index', ['status' => 'pending_confirmation']), 'icon' => 'clock', 'valueClass' => 'text-warning-text']
                : ['label' => 'Penerimaan Hari Ini', 'value' => number_format($todayReceiptCount, 0, ',', '.'),  'caption' => 'Bahan terkonfirmasi hari ini', 'href' => route('material-receipts.index', ['status' => 'confirmed']), 'icon' => 'check', 'valueClass' => 'text-primary'],
            ['label' => 'Stok Perlu Perhatian', 'value' => number_format($attentionCount, 0, ',', '.'),    'caption' => 'Bahan menipis atau habis',          'href' => route('stock-cards.index'),       'icon' => 'warning',   'valueClass' => $attentionCount > 0 ? 'text-danger-text' : 'text-ink'],
        ];

        return compact(
            'today', 'totalIngredients', 'stockSummary', 'attentionCount', 'pendingRequestCount',
            'todayReceiptCount', 'pendingReceiptCount', 'lowStockItems', 'flowChart', 'recentTransactions',
            'transactionTypes', 'pendingRequests', 'incomingOrders', 'pendingReceipts', 'safeRate', 'metrics',
        ) + [
            'criticalCount' => (int) $gudangKpis->critical_count,
            'criticalIngredients' => $lowStockItems,
        ];
    }

    private function kpis(CarbonInterface $today): stdClass
    {
        $receiptConfirmedVals = MaterialReceiptStatus::confirmedValues();
        $receiptPendingVals = MaterialReceiptStatus::pendingValues();
        $receiptConfirmedIn = implode(',', array_fill(0, count($receiptConfirmedVals), '?'));
        $receiptPendingIn = implode(',', array_fill(0, count($receiptPendingVals), '?'));

        $todayStr = $today->toDateString();
        $todayEnd = $today->copy()->endOfDay()->toDateTimeString();

        return DB::selectOne(
            "SELECT
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ?) AS total_count,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock > minimum_stock) AS safe_count,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock > 0 AND current_stock <= minimum_stock) AS low_count,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= 0) AS out_count,
                (SELECT COUNT(*) FROM ingredients WHERE deleted_at IS NULL AND is_active = ? AND current_stock <= minimum_stock) AS critical_count,
                (SELECT COUNT(*) FROM material_requests WHERE deleted_at IS NULL AND status IN ('pending', 'approved_waiting_delivery', 'partially_fulfilled', 'submitted', 'requested', 'menunggu', 'diajukan', 'waiting')) AS pending_request_count,
                (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptConfirmedIn}) AND receipt_date >= ? AND receipt_date <= ?) AS today_receipt_count,
                (SELECT COUNT(*) FROM material_receipts WHERE deleted_at IS NULL AND status IN ({$receiptPendingIn})) AS pending_receipt_count",
            array_merge([true, true, true, true, true], $receiptConfirmedVals, [$todayStr, $todayEnd], $receiptPendingVals)
        );
    }

    /**
     * @return list<array{label: string, date: string, in: float, out: float}>
     */
    private function flowChart(CarbonInterface $today): array
    {
        $start = $today->copy()->subDays(6)->startOfDay();
        $transactions = IngredientStockTransaction::query()
            ->whereBetween('created_at', [$start, $today->copy()->endOfDay()])
            ->get(['transaction_type', 'quantity', 'created_at']);

        $totals = [];
        foreach ($transactions as $transaction) {
            $type = $this->classify($transaction);
            $key = $transaction->created_at->toDateString();
            $totals[$key][$type] = ($totals[$key][$type] ?? 0) + abs((float) $transaction->quantity);
        }

        $chart = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $date = $start->copy()->addDays($offset)->locale('id');
            $key = $date->toDateString();
            $chart[] = [
                'label' => $date->translatedFormat('D'),
                'date' => $date->translatedFormat('d M'),
                'in' => round($totals[$key]['in'] ?? 0, 2),
                'out' => round($totals[$key]['out'] ?? 0, 2),
            ];
        }

        return $chart;
    }

    private function classify(IngredientStockTransaction $transaction): string
    {
        $type = strtolower((string) $transaction->transaction_type);

        return match (true) {
            $type === '' => (float) $transaction->quantity < 0 ? 'out' : 'in',
            (bool) preg_match('/^(in|masuk|receipt|purchase|stock_in|penerimaan)/', $type) => 'in',
            (bool) preg_match('/^(out|keluar|usage|consum|production|stock_out|pengeluaran|issue)/', $type) => 'out',
            default => 'adjustment',
        };
    }
}
