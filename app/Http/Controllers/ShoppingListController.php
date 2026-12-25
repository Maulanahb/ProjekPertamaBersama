<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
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
    public function selection(Request $request): RedirectResponse
    {
        $data = $request->validate(['scope' => 'required|array|max:2000', 'scope.*' => 'integer|distinct', 'selected' => 'present|array|max:2000', 'selected.*' => 'integer|distinct']);
        DB::transaction(function () use ($data): void {
            $orders = SupplyOrder::whereIn('id', $data['scope'])->whereIn('status', ['confirmed', 'preparing'])->orderBy('id')->lockForUpdate()->get();
            if ($orders->count() !== count($data['scope']) || array_diff($data['selected'], $data['scope'])) {
                throw ValidationException::withMessages(['scope' => 'Daftar berubah. Muat ulang sebelum memilih PO.']);
            }
            foreach ($orders as $order) {
                $order->shopping_selected = in_array($order->id, $data['selected']);
                $order->save();
            }
        });

        return back()->with('success', 'Pilihan PO tersimpan untuk Admin dan Gudang.');
    }

    public function index(Request $request): Response
    {
        $filter = $request->validate([
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from',
            'all' => 'sometimes|boolean',
            'overdue' => 'sometimes|boolean',
            'search' => 'nullable|string|max:120',
            'focus_order' => 'nullable|integer|min:1',
            'focus_intake' => 'nullable|integer|min:1',
        ]);
        $today = today()->toDateString();
        $from = $filter['from'] ?? $today;
        $to = $filter['to'] ?? $today;
        $all = $request->boolean('all');
        $overdue = $request->boolean('overdue');
        $initialSearch = trim((string) ($filter['search'] ?? ''));
        $focusOrderId = isset($filter['focus_order']) ? (int) $filter['focus_order'] : null;
        $focusIntakeId = isset($filter['focus_intake']) ? (int) $filter['focus_intake'] : null;
        $admin = $request->user()->isAdmin();
        $orders = SupplyOrder::whereIn('status', ['confirmed', 'preparing'])
            ->when($overdue, fn ($q) => $q->whereDate('delivery_date', '<', $today))
            ->when(! $all && ! $overdue, fn ($q) => $q->whereDate('delivery_date', '>=', $from)->whereDate('delivery_date', '<=', $to))
            ->with(['customer:id,name', 'items.ingredient:id,name,unit,current_stock,is_active', 'intake'])
            ->orderBy('delivery_date')->orderBy('id')->get();
        $overdueCount = SupplyOrder::whereIn('status', ['confirmed', 'preparing'])
            ->whereDate('delivery_date', '<', $today)
            ->count();
        $pendingReceiptsCount = MaterialReceipt::query()->pendingConfirmation()->count();
        $items = $orders->pluck('items')->flatten();
        $lineIds = $items->pluck('id')->flip();
        $ids = $items->pluck('ingredient_id')->filter()->unique()->all();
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
            $skuNeedMilli = [];
            $skuOrderReservedMilli = [];
            $skuStockMilli = [];
            $incompatibleCount = 0;
            $remainingBuyLinesCount = 0;
            foreach ($order->items as $item) {
                $ingredient = $item->ingredient;
                $unit = UnitNormalizer::normalize($item->unit);
                $compatible = $ingredient?->is_active && $unit !== '' && $unit === UnitNormalizer::normalize($ingredient->unit);
                $needMilli = (int) round(((float) $item->quantity) * 1000);
                $reservedMilli = (int) round(((float) $item->reserved_quantity) * 1000);
                if ($needMilli > $reservedMilli) {
                    $remainingBuyLinesCount++;
                }
                if (! $compatible || $item->ingredient_id === null) {
                    $incompatibleCount++;
                } else {
                    $ingId = (int) $item->ingredient_id;
                    $skuNeedMilli[$ingId] = ($skuNeedMilli[$ingId] ?? 0) + $needMilli;
                    $skuOrderReservedMilli[$ingId] = ($skuOrderReservedMilli[$ingId] ?? 0) + $reservedMilli;
                    if (! array_key_exists($ingId, $skuStockMilli)) {
                        $skuStockMilli[$ingId] = (int) round(((float) $ingredient->current_stock) * 1000);
                    }
                }
                $lines[] = [
                    'id' => $item->id,
                    'sku' => $item->ingredient_id,
                    'name' => $ingredient?->name ?? $item->raw_item_name,
                    'unit' => $unit ?: $item->unit,
                    'quantity' => $needMilli / 1000,
                    'reserved' => $reservedMilli / 1000,
                    'remaining' => ($needMilli - $reservedMilli) / 1000,
                    'free' => $compatible ? max(0, round($ingredient->current_stock - ($reserved[$ingredient->id] ?? 0), 3)) : 0,
                    'incoming' => $incoming[$item->ingredient_id] ?? null,
                ];
            }
            $stockSufficient = count($lines) > 0 && $incompatibleCount === 0;
            if ($stockSufficient) {
                foreach ($skuNeedMilli as $ingId => $needTotalMilli) {
                    $totalReservedAllMilli = (int) round(((float) ($reserved[$ingId] ?? 0)) * 1000);
                    $reservedElsewhereMilli = max(0, $totalReservedAllMilli - ($skuOrderReservedMilli[$ingId] ?? 0));
                    $availableForOrderMilli = max(0, ($skuStockMilli[$ingId] ?? 0) - $reservedElsewhereMilli);
                    if ($needTotalMilli > $availableForOrderMilli) {
                        $stockSufficient = false;
                        break;
                    }
                }
            }
            usort($lines, static fn (array $a, array $b): int => [strtolower((string) $a['name']), (string) $a['unit'], (int) $a['id']] <=> [strtolower((string) $b['name']), (string) $b['unit'], (int) $b['id']]);
            $rows[] = [
                'id' => $order->id,
                'intake_id' => $order->intake_id,
                'customer_id' => $order->customer_id,
                'selected' => $order->shopping_selected === null || (bool) $order->shopping_selected,
                'po' => $order->external_po_number ?: ($order->intake?->parsed_payload['po_number'] ?? $order->order_number),
                'number' => $order->order_number,
                'nota_category' => $order->nota_category,
                'status' => $order->status,
                'order_url' => route('supply-orders.show', $order),
                'rs' => $order->customer?->name ?? '-',
                'date' => $order->delivery_date->toDateString(),
                'stock_sufficient' => $stockSufficient,
                'remaining_buy_lines_count' => $remainingBuyLinesCount,
                'ready_to_weigh' => $stockSufficient && $remainingBuyLinesCount === 0,
                'changes' => array_map(fn ($r) => ['name' => $r['name'], 'delta' => $r['delta'], 'unit' => $r['unit']], $changes),
                'lines' => $lines,
            ];
        }

        // Pertahankan urutan baku: tanggal -> RS -> PO -> barang
        usort($rows, static fn (array $a, array $b): int => [
            $a['date'],
            strtolower((string) $a['rs']),
            strtolower((string) $a['po']),
            (string) $a['number'],
            (int) $a['id'],
        ] <=> [
            $b['date'],
            strtolower((string) $b['rs']),
            strtolower((string) $b['po']),
            (string) $b['number'],
            (int) $b['id'],
        ]);

        $selectedRows = array_values(array_filter($rows, static fn (array $row): bool => $row['selected']));
        $hospitalGroups = [];
        $combinedMap = [];

        foreach ($selectedRows as $row) {
            $hospitalKey = (string) ($row['customer_id'] ?? $row['rs']);
            if (! isset($hospitalGroups[$hospitalKey])) {
                $hospitalGroups[$hospitalKey] = [
                    'customer_id' => $row['customer_id'],
                    'customer_name' => $row['rs'],
                    'orders_count' => 0,
                    'orders' => [],
                    'items_map' => [],
                ];
            }
            $hospitalGroups[$hospitalKey]['orders_count']++;
            $hospitalGroups[$hospitalKey]['orders'][] = [
                'id' => $row['id'],
                'po' => $row['po'],
                'number' => $row['number'],
                'nota_category' => $row['nota_category'],
                'status' => $row['status'],
                'date' => $row['date'],
                'order_url' => $row['order_url'],
                'lines_count' => count($row['lines']),
            ];

            foreach ($row['lines'] as $line) {
                $itemKey = $row['date'].':'.($line['sku'] ?? 'line-'.$line['id']).':'.$line['unit'];
                $qtyMilli = (int) round(((float) $line['quantity']) * 1000);
                $reservedMilli = (int) round(((float) $line['reserved']) * 1000);
                $origin = [
                    'order_id' => $row['id'],
                    'customer_id' => $row['customer_id'],
                    'rs' => $row['rs'],
                    'po' => $row['po'],
                    'number' => $row['number'],
                    'nota_category' => $row['nota_category'],
                    'order_url' => $row['order_url'],
                    'need' => $qtyMilli / 1000,
                    'reserved' => $reservedMilli / 1000,
                    'remaining' => ($qtyMilli - $reservedMilli) / 1000,
                ];
                foreach ([&$hospitalGroups[$hospitalKey]['items_map'], &$combinedMap] as &$targetMap) {
                    if (! isset($targetMap[$itemKey])) {
                        $targetMap[$itemKey] = [
                            'key' => $itemKey,
                            'date' => $row['date'],
                            'sku' => $line['sku'],
                            'name' => $line['name'],
                            'unit' => $line['unit'],
                            'need_milli' => 0,
                            'reserved_milli' => 0,
                            'origins' => [],
                        ];
                    }
                    $targetMap[$itemKey]['need_milli'] += $qtyMilli;
                    $targetMap[$itemKey]['reserved_milli'] += $reservedMilli;
                    $targetMap[$itemKey]['origins'][] = $origin;
                }
                unset($targetMap);
            }
        }

        $finalizeTotals = static function (array $itemsMap): array {
            $items = array_map(static function (array $entry): array {
                $needMilli = (int) $entry['need_milli'];
                $reservedMilli = (int) $entry['reserved_milli'];

                return [
                    'key' => $entry['key'],
                    'date' => $entry['date'],
                    'sku' => $entry['sku'],
                    'name' => $entry['name'],
                    'unit' => $entry['unit'],
                    'need' => $needMilli / 1000,
                    'reserved' => $reservedMilli / 1000,
                    'remaining' => ($needMilli - $reservedMilli) / 1000,
                    'origins' => $entry['origins'],
                ];
            }, array_values($itemsMap));

            usort($items, static fn (array $a, array $b): int => [$a['date'], strtolower($a['name']), (string) ($a['sku'] ?? ''), $a['unit']] <=> [$b['date'], strtolower($b['name']), (string) ($b['sku'] ?? ''), $b['unit']]);

            return $items;
        };

        usort($hospitalGroups, static fn (array $a, array $b): int => strcasecmp((string) $a['customer_name'], (string) $b['customer_name']));
        $byHospital = array_map(static fn (array $group): array => [
            'customer_id' => $group['customer_id'],
            'customer_name' => $group['customer_name'],
            'orders_count' => $group['orders_count'],
            'orders' => $group['orders'],
            'items' => $finalizeTotals($group['items_map']),
        ], $hospitalGroups);
        $combinedTotals = $finalizeTotals($combinedMap);

        $sources = [];
        if ($admin) {
            $earlier = $all ? collect() : SupplyOrderItem::query()
                ->join('supply_orders as orders', 'orders.id', '=', 'supply_order_items.supply_order_id')
                ->whereNull('orders.deleted_at')->whereIn('orders.status', ['confirmed', 'preparing'])
                ->whereDate('orders.delivery_date', '<', $from)->whereColumn('quantity', '>', 'reserved_quantity')
                ->get(['ingredient_id', 'unit'])->mapWithKeys(fn ($row) => [$row->ingredient_id.'|'.UnitNormalizer::normalize($row->unit) => true]);
            $details = MaterialReceiptDetail::where('condition', 'baik')
                ->whereHas('receipt', fn ($q) => $q->where('status', 'confirmed'))
                ->with('receipt:id,receipt_number,purchase_date,receipt_date')->latest('id')->get();
            $links = DB::table('receipt_allocations as a')->join('supply_order_items as i', 'i.id', '=', 'a.supply_order_item_id')
                ->join('supply_orders as o', 'o.id', '=', 'i.supply_order_id')
                ->get(['a.material_receipt_detail_id', 'a.quantity', 'o.order_number', 'i.id'])->groupBy('material_receipt_detail_id');
            foreach ($details as $detail) {
                $destinations = $links->get($detail->id, collect());
                $remaining = round($detail->quantity - $destinations->sum('quantity'), 3);
                if ($remaining <= 0 && ! $destinations->contains(fn ($d) => $lineIds->has($d->id))) {
                    continue;
                }
                $sources[] = ['id' => $detail->id, 'sku' => $detail->ingredient_id, 'name' => $detail->ingredient_name_snapshot,
                    'earlier' => $earlier->has($detail->ingredient_id.'|'.UnitNormalizer::normalize($detail->unit)),
                    'unit' => UnitNormalizer::normalize($detail->unit), 'remaining' => $remaining, 'receipt' => $detail->receipt->receipt_number,
                    'date' => ($detail->receipt->purchase_date ?? $detail->receipt->receipt_date)->toDateString(), 'destinations' => $destinations->values()];
            }
        }

        return Inertia::render('ShoppingList/Index', compact('rows', 'byHospital', 'combinedTotals', 'today', 'from', 'to', 'all', 'overdue', 'overdueCount', 'pendingReceiptsCount', 'initialSearch', 'focusOrderId', 'focusIntakeId', 'sources', 'admin') + ['tomorrow' => today()->addDay()->toDateString()]);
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
            if ($qty < $item->reserved_quantity) {
                $item->trimReceiptAllocations($qty);
            }
            $item->reserved_quantity = $qty;
            $item->save();
        });

        return back()->with('success', 'Cadangan diperbarui. Saldo fisik tetap sampai realisasi.');
    }
}
