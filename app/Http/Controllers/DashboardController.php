<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\MarginAnalyticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

    public function admin(Request $request, MarginAnalyticsService $analytics): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();
        $period = is_string($request->query('period')) ? $request->query('period') : null;
        $rawCustomerId = $request->query('customer_id');
        $customerId = (is_string($rawCustomerId) || is_int($rawCustomerId)) && ctype_digit((string) $rawCustomerId)
            ? (int) $rawCustomerId
            : null;
        $canViewProfit = $user->canViewProfitAndMargin();

        return Inertia::render('Dashboards/PtMasAdmin', [
            ...$analytics->summary($period, $canViewProfit, $customerId),
            'canViewProfit' => $canViewProfit,
        ]);
    }

    public function gudang(): InertiaResponse
    {
        $today = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));

        $fulfillmentQueue = SupplyOrder::query()
            ->with('customer:id,name,city')
            ->withCount('items')
            ->whereIn('status', ['confirmed', 'preparing'])
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->limit(15)
            ->get()
            ->map(static fn (SupplyOrder $o): array => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'nota_number' => $o->nota_number,
                'customer_name' => $o->customer?->name ?? '-',
                'customer_city' => $o->customer?->city,
                'delivery_date' => $o->delivery_date->toDateString(),
                'status' => $o->status,
                'items_count' => (int) $o->items_count,
            ])
            ->values()
            ->all();

        $deliveredToday = SupplyOrder::query()
            ->where('status', 'delivered')
            ->whereDate('delivered_at', $today->toDateString())
            ->count();

        $pendingReceiptCount = MaterialReceipt::query()->pendingConfirmation()->count();

        $pendingReceipts = MaterialReceipt::query()
            ->with(['purchaseOrder:id,order_number,vendor_id', 'purchaseOrder.vendor:id,name', 'supplier:id,name'])
            ->pendingConfirmation()
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(static fn (MaterialReceipt $rc): array => [
                'id' => $rc->id,
                'receipt_number' => $rc->receipt_number,
                'po_number' => $rc->resolvedPoNumber(),
                'supplier_name' => $rc->resolvedSupplierName() ?? 'Pembelian Pasar Langsung',
                'receipt_date' => $rc->receipt_date?->locale('id')->translatedFormat('d M Y') ?? '-',
            ])
            ->values()
            ->all();

        $lowStockItems = Ingredient::query()
            ->active()
            ->lowStock()
            ->orderByRaw('CASE WHEN minimum_stock > 0 THEN (current_stock / minimum_stock) ELSE 0 END ASC')
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'name', 'unit', 'current_stock', 'minimum_stock'])
            ->map(static fn (Ingredient $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'current_stock' => (float) $item->current_stock,
                'minimum_stock' => (float) $item->minimum_stock,
            ])
            ->values()
            ->all();

        $lowStockCount = Ingredient::query()->active()->lowStock()->count();

        return Inertia::render('Dashboards/PtMasGudang', [
            'today' => $today->toDateString(),
            'todayFormatted' => $today->locale('id')->translatedFormat('d M Y'),
            'stats' => [
                'ready_to_fulfill' => count($fulfillmentQueue),
                'delivered_today' => $deliveredToday,
                'pending_receipts' => $pendingReceiptCount,
                'low_stock_count' => $lowStockCount,
            ],
            'fulfillmentQueue' => $fulfillmentQueue,
            'pendingReceipts' => $pendingReceipts,
            'lowStockItems' => $lowStockItems,
        ]);
    }
}
