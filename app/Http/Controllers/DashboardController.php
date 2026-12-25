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
        $validated = $request->validate([
            'period' => ['nullable', 'string'],
            'comparison_customer_id' => ['nullable', 'integer', 'exists:customers,id'],
        ]);
        $period = is_string($validated['period'] ?? null) ? $validated['period'] : null;
        $comparisonCustomerId = isset($validated['comparison_customer_id']) ? (int) $validated['comparison_customer_id'] : null;

        return Inertia::render('Dashboards/PtMasAdmin', $analytics->summary($period, $comparisonCustomerId));
    }

    public function gudang(): InertiaResponse
    {
        $today = Carbon::now((string) config('app.timezone', 'Asia/Jakarta'));
        $todayDate = $today->toDateString();
        $tomorrowDate = $today->copy()->addDay()->toDateString();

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

        $queueCounts = SupplyOrder::query()
            ->selectRaw(
                "SUM(CASE WHEN status IN ('confirmed', 'preparing') THEN 1 ELSE 0 END) AS ready_to_fulfill,
                SUM(CASE WHEN status IN ('confirmed', 'preparing') AND delivery_date >= ? AND delivery_date < ? THEN 1 ELSE 0 END) AS shopping_today_count,
                SUM(CASE WHEN status IN ('confirmed', 'preparing') AND delivery_date < ? THEN 1 ELSE 0 END) AS overdue_fulfillment_count",
                [$todayDate, $tomorrowDate, $todayDate],
            )
            ->first();

        $deliveredToday = SupplyOrder::query()
            ->where('status', 'delivered')
            ->realizedInPeriod($todayDate, $todayDate)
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
            'today' => $todayDate,
            'todayFormatted' => $today->locale('id')->translatedFormat('d M Y'),
            'stats' => [
                'ready_to_fulfill' => (int) ($queueCounts?->ready_to_fulfill ?? 0),
                'shopping_today_count' => (int) ($queueCounts?->shopping_today_count ?? 0),
                'overdue_fulfillment_count' => (int) ($queueCounts?->overdue_fulfillment_count ?? 0),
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
