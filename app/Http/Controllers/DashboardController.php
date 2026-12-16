<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialRequest;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\AdminDashboardService;
use App\Services\GudangDashboardService;
use App\Services\OwnerDashboardService;
use BackedEnum;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    /**
     * Redirect generic dashboard ke dashboard sesuai role pengguna.
     */
    public function index(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return redirect()->route($user->getDashboardRoute());
    }

    public function admin(AdminDashboardService $dashboard): InertiaResponse
    {
        $data = $dashboard->build();
        $today = $data['today'];

        return Inertia::render('Dashboards/Admin', [
            'actionTotal' => $data['actionTotal'],
            'metrics' => $data['metrics'],
            'flow' => $data['flow'],
            'divisions' => $data['divisions'],
            'actions' => $data['actions'],
            'feed' => $data['feed']->map(static fn (array $item): array => [
                'time' => $item['at']->format('H:i'),
                'dateLabel' => $item['at']->isSameDay($today)
                    ? 'Hari ini'
                    : $item['at']->locale('id')->translatedFormat('d M Y'),
                'divisi' => $item['divisi'],
                'text' => $item['text'],
                'href' => $item['href'],
            ])->values()->all(),
        ]);
    }

    public function owner(Request $request, OwnerDashboardService $dashboard): InertiaResponse
    {
        $periode = $request->query('periode', 'today');
        $data = $dashboard->build(is_string($periode) ? $periode : 'today');

        return Inertia::render('Dashboards/Owner', [
            'periode' => $data['periode'],
            'periodeLabel' => $data['periodeLabel'],
            'periodTabs' => array_map(
                static fn (array $tab): array => ['key' => $tab[0], 'label' => $tab[1]],
                $data['periodTabs']
            ),
            'attentionCount' => $data['attentionCount'],
            'planTotal' => $data['planTotal'],
            'statusCounts' => $data['statusCounts']->all(),
            'trend' => $data['trend'],
            'menuRows' => $data['menuRows']->values()->all(),
            'menuSum' => $data['menuSum'],
            'stockUrl' => $data['stockUrl'],
            'metrics' => $data['metrics'],
            'divisions' => $data['divisions'],
            'lowStockItems' => $data['lowStockItems']->map(static fn (Ingredient $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'current_stock' => (float) $item->current_stock,
                'minimum_stock' => (float) $item->minimum_stock,
            ])->values()->all(),
        ]);
    }

    public function gudang(GudangDashboardService $dashboard): InertiaResponse
    {
        $data = $dashboard->build();
        $transactionTypes = $data['transactionTypes'];

        return Inertia::render('Dashboards/Gudang', [
            'todayFormatted' => $data['today']->locale('id')->translatedFormat('d F Y'),
            'attentionCount' => $data['attentionCount'],
            'pendingReceiptCount' => $data['pendingReceiptCount'],
            'safeRate' => $data['safeRate'],
            'stockSummary' => $data['stockSummary'],
            'flowChart' => $data['flowChart'],
            'metrics' => $data['metrics'],
            'pendingReceipts' => $data['pendingReceipts']->map(static fn (MaterialReceipt $rc): array => [
                'id' => $rc->id,
                'receipt_number' => $rc->receipt_number,
                'po_number' => $rc->resolvedPoNumber(),
                'supplier_name' => $rc->resolvedSupplierName() ?? 'Pembelian Langsung / Umum',
                'receipt_date' => $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-',
                'creator_name' => $rc->creator?->name,
            ])->values()->all(),
            'pendingRequests' => $data['pendingRequests']->map(static fn (MaterialRequest $req): array => [
                'id' => $req->id,
                'title' => $req->request_number ?? 'Permintaan #'.$req->id,
                'created_at' => $req->created_at?->locale('id')->translatedFormat('d M Y'),
                'requested_by' => $req->requestedBy?->name,
            ])->values()->all(),
            'incomingOrders' => $data['incomingOrders']->map(static function (PurchaseOrder $po): array {
                $status = $po->status;
                $label = $status instanceof BackedEnum
                    ? (method_exists($status, 'label') ? $status->label() : (string) $status->value)
                    : (string) $status;

                return [
                    'id' => $po->id,
                    'order_number' => $po->order_number ?? $po->po_number ?? 'PO #'.$po->id,
                    'vendor_name' => $po->vendor?->name ?? 'Supplier tidak ditemukan',
                    'created_at' => $po->created_at?->locale('id')->translatedFormat('d M Y'),
                    'status_label' => $label,
                ];
            })->values()->all(),
            'lowStockItems' => $data['lowStockItems']->map(static fn (Ingredient $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'current_stock' => (float) $item->current_stock,
                'minimum_stock' => (float) $item->minimum_stock,
            ])->values()->all(),
            'recentTransactions' => $data['recentTransactions']->map(static fn (IngredientStockTransaction $tx): array => [
                'id' => $tx->id,
                'time' => $tx->created_at?->format('H:i') ?? '-',
                'date' => $tx->created_at?->locale('id')->translatedFormat('d M Y') ?? '-',
                'ingredient_name' => $tx->ingredient?->name ?? 'Bahan tidak ditemukan',
                'unit' => $tx->ingredient?->unit ?? '',
                'type' => (string) ($transactionTypes[$tx->id] ?? 'adjustment'),
                'quantity' => abs((float) $tx->quantity),
            ])->values()->all(),
        ]);
    }
}
