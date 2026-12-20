<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Services\PtMas\UnitNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ShoppingListController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = $request->validate(['from' => 'sometimes|date_format:Y-m-d', 'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from', 'all' => 'sometimes|boolean']);
        $today = today()->toDateString();
        $from = $filter['from'] ?? $today;
        $to = $filter['to'] ?? $today;
        $all = $request->boolean('all');
        $orders = SupplyOrder::whereIn('status', ['confirmed', 'preparing'])
            ->when(! $all, fn ($q) => $q->whereDate('delivery_date', '>=', $from)->whereDate('delivery_date', '<=', $to))
            ->with(['customer:id,name', 'items.ingredient:id,name,unit,current_stock,is_active', 'intake'])
            ->orderBy('delivery_date')->orderBy('id')->get();
        $ids = $orders->pluck('items')->flatten()->pluck('ingredient_id')->filter()->unique()->all();
        $reserved = SupplyOrderItem::reservations($ids);
        $incoming = IngredientStockTransaction::whereIn('ingredient_id', $ids)->where('transaction_type', 'in')
            ->selectRaw('ingredient_id, MAX(transaction_date) as last_date')->groupBy('ingredient_id')->pluck('last_date', 'ingredient_id');
        $revisions = DB::table('order_revisions')->whereIn('supply_order_id', $orders->modelKeys())->where('status', 'approved')
            ->orderByDesc('id')->get(['supply_order_id', 'changes'])->groupBy('supply_order_id');
        $rows = [];
        foreach ($orders as $order) {
            $history = $revisions->get($order->id);
            $changes = $history ? json_decode($history->first()->changes, true, 512, JSON_THROW_ON_ERROR) : [];
            $lines = [];
            foreach ($order->items as $item) {
                $ingredient = $item->ingredient;
                $unit = UnitNormalizer::normalize($item->unit);
                $compatible = $ingredient?->is_active && $unit !== '' && $unit === UnitNormalizer::normalize($ingredient->unit);
                $lines[] = ['id' => $item->id, 'sku' => $item->ingredient_id, 'name' => $ingredient?->name ?? $item->raw_item_name,
                    'unit' => $unit ?: $item->unit, 'quantity' => (float) $item->quantity, 'reserved' => (float) $item->reserved_quantity,
                    'free' => $compatible ? max(0, round($ingredient->current_stock - ($reserved[$ingredient->id] ?? 0), 3)) : 0,
                    'incoming' => $incoming[$item->ingredient_id] ?? null];
            }
            $rows[] = ['id' => $order->id, 'po' => $order->external_po_number ?: ($order->intake?->parsed_payload['po_number'] ?? $order->order_number),
                'number' => $order->order_number, 'rs' => $order->customer?->name, 'date' => $order->delivery_date->toDateString(),
                'changes' => array_map(fn ($r) => ['name' => $r['name'], 'delta' => $r['delta'], 'unit' => $r['unit']], $changes), 'lines' => $lines];
        }

        return Inertia::render('ShoppingList/Index', compact('rows', 'today', 'from', 'to', 'all') + ['tomorrow' => today()->addDay()->toDateString()]);
    }

    public function reserve(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $data = $request->validate(['line' => 'required|integer', 'quantity' => 'required|numeric|decimal:0,3|min:0', 'free' => 'required|numeric|min:0', 'reserved' => 'required|numeric|min:0', 'needed' => 'required|numeric|min:0', 'checked' => 'accepted']);
        DB::transaction(function () use ($data, $supplyOrder): void {
            $order = SupplyOrder::lockForUpdate()->findOrFail($supplyOrder->id);
            $item = $order->items()->lockForUpdate()->find($data['line']);
            if (! $item || ! in_array($order->status, ['confirmed', 'preparing'], true)) {
                throw ValidationException::withMessages(['stock' => 'PO berubah. Muat ulang daftar.']);
            }
            $ingredient = Ingredient::lockForUpdate()->find($item->ingredient_id);
            if (! $ingredient?->is_active || ! UnitNormalizer::normalize($item->unit) || UnitNormalizer::normalize($ingredient->unit) !== UnitNormalizer::normalize($item->unit)) {
                throw ValidationException::withMessages(['stock' => 'Periksa barang dan satuan terlebih dahulu.']);
            }
            $reserved = SupplyOrderItem::reservations([$ingredient->id])[$ingredient->id] ?? 0;
            $free = max(0, round($ingredient->current_stock - $reserved, 3));
            $qty = (float) $data['quantity'];
            if ($data['free'] != $free || $data['needed'] != $item->quantity || $data['reserved'] != $item->reserved_quantity || $qty > min($item->quantity, round($free + $item->reserved_quantity, 3))) {
                throw ValidationException::withMessages(['stock' => "Saldo bebas saat ini {$free} {$item->unit}. Periksa kembali kebutuhan dan konfirmasi ulang."]);
            }
            $item->reserved_quantity = $qty;
            $item->save();
        });

        return back()->with('success','Cadangan diperbarui. Saldo fisik tetap sampai realisasi.');
    }
}
