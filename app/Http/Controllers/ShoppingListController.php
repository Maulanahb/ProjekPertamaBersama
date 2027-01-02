<?php

namespace App\Http\Controllers;

use App\Enums\MaterialCondition;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\MaterialReceiptService;
use App\Services\PtMas\OrderRevisionService;
use App\Services\PtMas\SupplyOrderFulfillmentService;
use App\Services\PtMas\UnitNormalizer;
use App\Services\UnitConverter;
use Closure;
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

    public function index(Request $request, MaterialReceiptController $receiptController): Response
    {
        $filter = $request->validate([
            'from' => 'sometimes|date_format:Y-m-d',
            'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from',
            'all' => 'sometimes|boolean',
            'overdue' => 'sometimes|boolean',
            'mode' => 'sometimes|in:rs,stock',
            'customer_id' => 'nullable|integer|exists:customers,id',
            'order_id' => 'nullable|integer',
            'search' => 'nullable|string|max:120',
        ]);
        $mode = ($filter['mode'] ?? 'rs') === 'stock' ? 'stock' : 'rs';
        $today = today()->toDateString();
        $from = $filter['from'] ?? $today;
        $to = $filter['to'] ?? $today;
        $all = $request->boolean('all');
        $overdue = $request->boolean('overdue');
        $selectedCustomerId = isset($filter['customer_id']) ? (int) $filter['customer_id'] : null;
        $activeOrderId = isset($filter['order_id']) ? (int) $filter['order_id'] : null;
        $initialSearch = trim((string) ($filter['search'] ?? ''));

        if ($activeOrderId !== null) {
            $targetOrder = SupplyOrder::query()
                ->whereIn('status', ['confirmed', 'preparing'])
                ->find($activeOrderId, ['id', 'customer_id', 'delivery_date']);
            if ($targetOrder instanceof SupplyOrder) {
                if ($selectedCustomerId === null) {
                    $selectedCustomerId = (int) $targetOrder->customer_id;
                }
                if (! isset($filter['from']) && ! $all && ! $overdue) {
                    $targetDate = $targetOrder->delivery_date->toDateString();
                    $from = $targetDate;
                    $to = $targetDate;
                }
            } else {
                $activeOrderId = null;
            }
        }

        $admin = $request->user()->isAdmin();
        $owner = $request->user()->isSuperAdmin();
        $orders = SupplyOrder::whereIn('status', ['confirmed', 'preparing'])
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->when($overdue, fn ($q) => $q->whereDate('delivery_date', '<', $today))
            ->when(! $all && ! $overdue, fn ($q) => $q->whereDate('delivery_date', '>=', $from)->whereDate('delivery_date', '<=', $to))
            ->with(['customer:id,name', 'items.ingredient:id,name,unit,current_stock,is_active', 'intake'])
            ->orderBy('delivery_date')->orderBy('id')->get();
        $overdueCount = SupplyOrder::whereIn('status', ['confirmed', 'preparing'])
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->whereDate('delivery_date', '<', $today)
            ->count();
        $upcomingCount = SupplyOrder::whereIn('status', ['confirmed', 'preparing'])
            ->when($selectedCustomerId !== null, fn ($q) => $q->where('customer_id', $selectedCustomerId))
            ->whereDate('delivery_date', '>', $today)
            ->count();
        $items = $orders->pluck('items')->flatten();
        $lineIds = $items->pluck('id')->flip();
        $ids = $items->pluck('ingredient_id')->filter()->unique()->all();
        $reserved = [];
        $reservedByOrder = [];
        if ($ids !== []) {
            $reservationRows = SupplyOrderItem::query()
                ->whereIn('ingredient_id', $ids)
                ->whereHas('supplyOrder', fn ($query) => $query->whereIn('status', ['confirmed', 'preparing']))
                ->groupBy('ingredient_id', 'supply_order_id')
                ->selectRaw('ingredient_id, supply_order_id, SUM(reserved_quantity) as reserved')
                ->get();
            foreach ($reservationRows as $row) {
                $ingId = (int) $row->ingredient_id;
                $ordId = (int) $row->supply_order_id;
                $qty = (float) $row->reserved;
                $reserved[$ingId] = round(($reserved[$ingId] ?? 0.0) + $qty, 3);
                $reservedByOrder[$ordId][$ingId] = round(($reservedByOrder[$ordId][$ingId] ?? 0.0) + $qty, 3);
            }
        }
        $incoming = IngredientStockTransaction::whereIn('ingredient_id', $ids)->where('transaction_type', 'in')
            ->selectRaw('ingredient_id, MAX(transaction_date) as last_date')->groupBy('ingredient_id')->pluck('last_date', 'ingredient_id');
        $revisions = DB::table('order_revisions')->whereIn('supply_order_id', $orders->modelKeys())->where('status', 'approved')
            ->orderByDesc('id')->get(['supply_order_id', 'changes'])->groupBy('supply_order_id');
        $rows = [];
        foreach ($orders as $order) {
            $history = $revisions->get($order->id);
            $changes = $history ? json_decode($history->first()->changes, true, 512, JSON_THROW_ON_ERROR) : [];
            $orderVersion = 1 + ($history ? $history->count() : 0);
            $lines = [];
            foreach ($order->items as $item) {
                $ingredient = $item->ingredient;
                $unit = UnitNormalizer::normalize($item->unit);
                $compatible = $ingredient?->is_active && $unit !== '' && $unit === UnitNormalizer::normalize($ingredient->unit);
                $needMilli = (int) round(((float) $item->quantity) * 1000);
                $reservedMilli = (int) round(((float) $item->reserved_quantity) * 1000);
                $ingId = (int) ($item->ingredient_id ?? 0);
                $totalReservedForSku = $reserved[$ingId] ?? 0.0;
                $thisOrderReservedForSku = $reservedByOrder[$order->id][$ingId] ?? 0.0;
                $otherOrdersReservedForSku = max(0.0, round($totalReservedForSku - $thisOrderReservedForSku, 3));
                $lineData = [
                    'id' => $item->id,
                    'sku' => $item->ingredient_id,
                    'name' => $ingredient?->name ?? $item->raw_item_name,
                    'unit' => $unit ?: $item->unit,
                    'quantity' => $needMilli / 1000,
                    'reserved' => $reservedMilli / 1000,
                    'remaining' => ($needMilli - $reservedMilli) / 1000,
                    'delivered_quantity' => $item->delivered_quantity !== null ? (float) $item->delivered_quantity : null,
                    'free' => $compatible ? max(0, round($ingredient->current_stock - $totalReservedForSku, 3)) : 0,
                    'sku_pool' => $compatible ? max(0, round($ingredient->current_stock - $otherOrdersReservedForSku, 3)) : 0,
                    'incoming' => $incoming[$item->ingredient_id] ?? null,
                ];
                if ($admin) {
                    $lineData['unit_sell_price'] = (float) $item->unit_sell_price;
                }
                $lines[] = $lineData;
            }
            usort($lines, static fn (array $a, array $b): int => [strtolower((string) $a['name']), (string) $a['unit'], (int) $a['id']] <=> [strtolower((string) $b['name']), (string) $b['unit'], (int) $b['id']]);
            $rows[] = [
                'id' => $order->id,
                'version' => $orderVersion,
                'customer_id' => $order->customer_id,
                'selected' => $order->shopping_selected === null || (bool) $order->shopping_selected,
                'po' => $order->external_po_number ?: ($order->intake?->parsed_payload['po_number'] ?? $order->order_number),
                'number' => $order->order_number,
                'nota_category' => $order->nota_category,
                'status' => $order->status,
                'order_date' => $order->order_date->toDateString(),
                'order_url' => route('supply-orders.show', $order),
                'rs' => $order->customer?->name ?? '-',
                'date' => $order->delivery_date->toDateString(),
                'packing_draft' => $this->sanitizePackingDraft($order->packing_draft),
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

        $customers = Customer::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        $stockPayload = $mode === 'stock'
            ? [
                'purchaseForm' => [
                    ...$receiptController->formOptions($owner),
                    'shoppingItems' => [],
                    'selectedPoId' => null,
                    'today' => $today,
                ],
                'recentReceipts' => $receiptController->recentReceiptsForShoppingList($owner),
            ]
            : [];

        return Inertia::render('ShoppingList/Index', compact('rows', 'byHospital', 'combinedTotals', 'today', 'from', 'to', 'all', 'overdue', 'overdueCount', 'upcomingCount', 'sources', 'admin', 'customers', 'initialSearch', 'mode') + [
            'isOwner' => $owner,
            'canInputMarketPrice' => $request->user()->canInputMarketPrice(),
            'tomorrow' => today()->addDay()->toDateString(),
            'selectedCustomerId' => $selectedCustomerId !== null ? (string) $selectedCustomerId : '',
            'activeOrderId' => $activeOrderId,
            ...$stockPayload,
        ]);
    }

    /**
     * Alur terpadu Belanja & Packing satu halaman khusus Admin:
     * menyimpan draf tanpa mutasi stok, atau mencatat multi-nota pembelian aktual
     * (dengan pemisahan sisa ke stok vs susut) lalu menerbitkan Nota Final secara atomik.
     */
    public function completePacking(
        Request $request,
        SupplyOrder $supplyOrder,
        MaterialReceiptService $receiptService,
        SupplyOrderFulfillmentService $fulfillmentService,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->canInputMarketPrice(), 403);

        $validated = $request->validate([
            'mode' => ['required', 'in:draft,finalize'],
            'post_action' => ['nullable', 'in:save,whatsapp,print'],
            'version' => ['required', 'integer', 'min:1'],
            'submission_id' => ['nullable', 'string', 'max:120'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'realization_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'weight_confirmed' => ['required_if:mode,finalize', 'accepted_if:mode,finalize'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.use_stock' => ['nullable', 'boolean'],
            'items.*.selected_stock_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,3'],
            'items.*.bought_quantity' => ['nullable', 'numeric', 'min:0', 'decimal:0,3'],
            'items.*.delivered_quantity' => [
                'bail',
                'required_if:mode,finalize',
                'present',
                'nullable',
                'numeric',
                'min:0',
                static function (string $attribute, mixed $value, Closure $fail) use ($request): void {
                    if ($value === null && $request->input('mode') === 'draft') {
                        return;
                    }
                    $maxDecimals = $request->input('mode') === 'finalize' ? 2 : 3;
                    $raw = trim((string) $value);
                    if (! preg_match('/^\d+(?:\.(\d+))?$/', $raw, $matches)) {
                        $fail('Jumlah kirim harus berupa angka desimal tidak negatif.');

                        return;
                    }
                    $fraction = rtrim($matches[1] ?? '', '0');
                    if (strlen($fraction) > $maxDecimals) {
                        $fail($maxDecimals === 2
                            ? 'Jumlah kirim final maksimal 2 angka desimal (contoh: 20,1).'
                            : 'Draft packing maksimal 3 angka desimal.');
                    }
                },
            ],
            'items.*.unit_buy_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'items.*.remainder_action' => ['nullable', 'in:stock,waste'],
            'receipts' => ['nullable', 'array', 'max:30'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            'receipts.*.label' => ['nullable', 'string', 'max:120'],
            'receipts.*.shop' => ['nullable', 'string', 'max:150'],
            'receipts.*.purchase_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'receipts.*.invoice_total' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
            'receipts.*.checked_difference' => ['nullable', 'boolean'],
            'receipts.*.evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            'receipts.*.items' => ['required', 'array', 'min:1'],
            'receipts.*.items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id,is_active,1'],
            'receipts.*.items.*.unit' => ['required', 'string', 'max:50'],
            'receipts.*.items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'receipts.*.items.*.unit_price' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'decimal:0,2'],
            'receipts.*.items.*.written' => ['nullable', 'numeric', 'min:0', 'max:999999999999', 'decimal:0,2'],
        ], [
            'weight_confirmed.required_if' => 'Konfirmasi hasil packing seluruh barang sebelum menerbitkan Nota Final.',
            'weight_confirmed.accepted_if' => 'Konfirmasi hasil packing seluruh barang sebelum menerbitkan Nota Final.',
            'purchase_date.before_or_equal' => 'Tanggal belanja tidak boleh melebihi hari ini.',
            'realization_date.before_or_equal' => 'Tanggal realisasi tidak boleh melebihi hari ini.',
            'items.*.delivered_quantity.required_if' => 'Jumlah kirim aktual wajib diisi untuk setiap barang sebelum finalisasi.',
            'items.*.delivered_quantity.present' => 'Kolom jumlah kirim tidak terkirim. Periksa kembali draf sebelum menyimpan.',
            'items.*.bought_quantity.numeric' => 'Jumlah dibeli harus berupa angka.',
            'items.*.unit_buy_price.numeric' => 'Harga pasar satuan harus berupa angka.',
        ]);

        if ($validated['mode'] === 'draft') {
            $errorMessage = $fulfillmentService->execute($supplyOrder, [
                'version' => (int) $validated['version'],
                'status' => 'preparing',
                'items' => array_map(static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'delivered_quantity' => $row['delivered_quantity'],
                ], $validated['items']),
            ], $actor);

            if ($errorMessage !== null) {
                return back()->with('error', $errorMessage);
            }

            DB::transaction(function () use ($supplyOrder, $validated, $actor): void {
                $locked = SupplyOrder::query()->lockForUpdate()->find($supplyOrder->id);
                if (! $locked instanceof SupplyOrder || ! in_array($locked->status, ['confirmed', 'preparing'], true)) {
                    return;
                }
                $locked->update([
                    'packing_draft' => [
                        'purchase_date' => $validated['purchase_date'] ?? null,
                        'realization_date' => $validated['realization_date'] ?? null,
                        'saved_by' => $actor->id,
                        'saved_at' => now()->toIso8601String(),
                        'items' => array_map(static function (array $row): array {
                            $itemDraft = [
                                'id' => (int) $row['id'],
                                'bought_quantity' => array_key_exists('bought_quantity', $row) && $row['bought_quantity'] !== null && $row['bought_quantity'] !== ''
                                    ? round((float) $row['bought_quantity'], 3)
                                    : null,
                                'delivered_quantity' => array_key_exists('delivered_quantity', $row) && $row['delivered_quantity'] !== null && $row['delivered_quantity'] !== ''
                                    ? round((float) $row['delivered_quantity'], 3)
                                    : null,
                                'unit_buy_price' => array_key_exists('unit_buy_price', $row) && $row['unit_buy_price'] !== null && $row['unit_buy_price'] !== ''
                                    ? round((float) $row['unit_buy_price'], 2)
                                    : null,
                                'remainder_action' => ($row['remainder_action'] ?? 'stock') === 'waste' ? 'waste' : 'stock',
                            ];

                            if (array_key_exists('use_stock', $row) && $row['use_stock'] !== null) {
                                $useStock = (bool) $row['use_stock'];
                                $itemDraft['use_stock'] = $useStock;
                                $itemDraft['selected_stock_quantity'] = $useStock
                                    && array_key_exists('selected_stock_quantity', $row)
                                    && $row['selected_stock_quantity'] !== null
                                    && $row['selected_stock_quantity'] !== ''
                                    ? round((float) $row['selected_stock_quantity'], 3)
                                    : 0.0;
                            }

                            return $itemDraft;
                        }, $validated['items']),
                    ],
                ]);
            });

            return back()->with('success', 'Draf belanja & packing tersimpan. Stok belum berubah.');
        }

        $submissionId = trim((string) ($validated['submission_id'] ?? ''));
        $today = now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString();
        $purchaseDate = $validated['purchase_date'] ?? $today;
        $realizationDate = $validated['realization_date'] ?? $today;

        $result = DB::transaction(function () use (
            $request,
            $supplyOrder,
            $validated,
            $actor,
            $receiptService,
            $fulfillmentService,
            $submissionId,
            $purchaseDate,
            $realizationDate,
        ): array {
            /** @var SupplyOrder $lockedOrder */
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);

            if ($lockedOrder->status === 'delivered') {
                if ($submissionId !== '') {
                    $firstReceiptKey = hash('sha256', "packing|{$actor->id}|{$lockedOrder->id}|{$submissionId}|0");
                    if (MaterialReceipt::withTrashed()->where('submission_key', $firstReceiptKey)->exists()
                        || (int) $lockedOrder->delivered_by === (int) $actor->id) {
                        return ['idempotent' => true, 'error' => null, 'order_id' => $lockedOrder->id];
                    }
                }

                return ['idempotent' => false, 'error' => 'Pesanan ini sudah berstatus Terkirim.', 'order_id' => $lockedOrder->id];
            }

            if ($lockedOrder->monthly_invoice_id !== null) {
                return ['idempotent' => false, 'error' => 'Order ini sudah masuk Invoice Bulanan.', 'order_id' => $lockedOrder->id];
            }

            if (! in_array($lockedOrder->status, ['confirmed', 'preparing'], true)) {
                return ['idempotent' => false, 'error' => 'Hanya pesanan terkonfirmasi yang dapat diproses belanja & packing.', 'order_id' => $lockedOrder->id];
            }

            $revisions = app(OrderRevisionService::class);
            if ($revisions->version($lockedOrder) !== (int) $validated['version']) {
                return ['idempotent' => false, 'error' => 'Versi pesanan berubah. Muat ulang halaman sebelum melanjutkan.', 'order_id' => $lockedOrder->id];
            }

            if ($revisions->history($lockedOrder)->where('status', 'pending')->exists()) {
                return ['idempotent' => false, 'error' => 'Putuskan pengajuan revisi yang menunggu sebelum finalisasi.', 'order_id' => $lockedOrder->id];
            }

            $orderItems = $lockedOrder->items()->lockForUpdate()->with('ingredient')->get()->keyBy('id');
            $submittedIds = array_map('intval', array_column($validated['items'], 'id'));
            if (count($submittedIds) !== $orderItems->count() || array_diff($orderItems->keys()->all(), $submittedIds) !== []) {
                return ['idempotent' => false, 'error' => 'Setiap barang pada PO wajib disertakan tepat satu kali.', 'order_id' => $lockedOrder->id];
            }

            $ingredientIds = $orderItems
                ->pluck('ingredient_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();
            $lockedIngredients = $ingredientIds !== []
                ? Ingredient::query()
                    ->whereIn('id', $ingredientIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();
            $otherReservations = SupplyOrderItem::reservations($ingredientIds, $lockedOrder->id);

            // Hitung penggunaan stok terpilih dan sisa non-stok (hanya dari alokasi PO/pembelian, tanpa mengurangi stok tak terkait).
            $wasteByIngredient = [];
            $stockWasteByIngredient = [];
            $stockWasteCapByIngredient = [];
            $selectedStockByIngredient = [];
            $reservationAdjustments = [];
            $linesByIngredient = [];
            $boughtByIngredient = [];
            $inlineBoughtRows = [];

            foreach ($validated['items'] as $row) {
                /** @var SupplyOrderItem $item */
                $item = $orderItems[(int) $row['id']];
                $ingId = (int) ($item->ingredient_id ?? 0);
                /** @var Ingredient|null $ingredient */
                $ingredient = $lockedIngredients->get($ingId);
                if ($ingId <= 0 || ! $ingredient instanceof Ingredient || ! $ingredient->is_active) {
                    return ['idempotent' => false, 'error' => "Bahan \"{$item->raw_item_name}\" belum terpetakan ke SKU aktif.", 'order_id' => $lockedOrder->id];
                }

                $bought = isset($row['bought_quantity']) && $row['bought_quantity'] !== '' && $row['bought_quantity'] !== null
                    ? round((float) $row['bought_quantity'], 3)
                    : 0.0;
                $delivered = round((float) $row['delivered_quantity'], 3);
                $buyPrice = isset($row['unit_buy_price']) && $row['unit_buy_price'] !== '' && $row['unit_buy_price'] !== null
                    ? round((float) $row['unit_buy_price'], 2)
                    : 0.0;
                $remainderAction = (string) ($row['remainder_action'] ?? 'stock');
                $usesExplicitStock = array_key_exists('use_stock', $row) && $row['use_stock'] !== null;
                $selectedStock = 0.0;
                $retainedReserved = (float) $item->reserved_quantity;

                if ($usesExplicitStock) {
                    $useStock = (bool) $row['use_stock'];
                    $selectedStock = $useStock
                        ? round((float) ($row['selected_stock_quantity'] ?? 0), 3)
                        : 0.0;

                    if ($selectedStock > (float) $item->quantity + 0.0001) {
                        return ['idempotent' => false, 'error' => "Penggunaan stok {$ingredient->name} melebihi kebutuhan PO ({$item->quantity} {$item->unit}).", 'order_id' => $lockedOrder->id];
                    }

                    $normalizedItemUnit = UnitNormalizer::normalize((string) $item->unit);
                    if ($selectedStock > 0.0001 && ($normalizedItemUnit === '' || $normalizedItemUnit !== UnitNormalizer::normalize((string) $ingredient->unit))) {
                        return ['idempotent' => false, 'error' => "Satuan stok {$ingredient->name} tidak kompatibel dengan master bahan ({$ingredient->unit}).", 'order_id' => $lockedOrder->id];
                    }

                    $maxDeliverable = round($selectedStock + $bought, 3);
                    if ($delivered > $maxDeliverable + 0.0001) {
                        return ['idempotent' => false, 'error' => "Jumlah kirim {$ingredient->name} ({$delivered} {$item->unit}) melebihi stok dipakai + dibeli ({$maxDeliverable} {$item->unit}).", 'order_id' => $lockedOrder->id];
                    }

                    $selectedStockByIngredient[$ingId] = round(($selectedStockByIngredient[$ingId] ?? 0.0) + $selectedStock, 3);
                    if ($selectedStock < (float) $item->reserved_quantity - 0.0001) {
                        $reservationAdjustments[] = ['item' => $item, 'target' => $selectedStock];
                        $retainedReserved = $selectedStock;
                    }
                }

                $linesByIngredient[$ingId][] = [
                    'item' => $item,
                    'delivered' => $delivered,
                    'bought' => $bought,
                    'retained_reserved' => $retainedReserved,
                ];
                $boughtByIngredient[$ingId] = round(($boughtByIngredient[$ingId] ?? 0.0) + $bought, 3);

                $surplus = $usesExplicitStock
                    ? max(0.0, round($selectedStock + $bought - $delivered, 3))
                    : max(0.0, round($bought - $delivered, 3));
                $receiptWaste = 0.0;

                if ($surplus > 0.0001 && $remainderAction === 'waste') {
                    $receiptWaste = min($bought, $surplus);
                    if ($receiptWaste > 0.0001) {
                        $wasteByIngredient[$ingId] = round(($wasteByIngredient[$ingId] ?? 0.0) + $receiptWaste, 3);
                    }

                    if ($usesExplicitStock) {
                        $stockWaste = round($surplus - $receiptWaste, 3);
                        if ($stockWaste > 0.0001) {
                            if (abs($stockWaste - round($stockWaste, 2)) > 1e-9) {
                                return ['idempotent' => false, 'error' => "Sisa non-stok {$ingredient->name} ({$stockWaste} {$item->unit}) melebihi presisi 2 desimal saldo stok.", 'order_id' => $lockedOrder->id];
                            }
                            $lineStockWasteCap = max(0.0, round($selectedStock - max(0.0, $delivered - $bought), 3));
                            $stockWasteByIngredient[$ingId] = round(($stockWasteByIngredient[$ingId] ?? 0.0) + $stockWaste, 3);
                            $stockWasteCapByIngredient[$ingId] = round(($stockWasteCapByIngredient[$ingId] ?? 0.0) + $lineStockWasteCap, 3);
                        }
                    }
                }

                if ($bought > 0.0001) {
                    if (empty($validated['receipts']) && $buyPrice <= 0) {
                        return ['idempotent' => false, 'error' => "Isi harga pasar per {$item->unit} untuk {$ingredient->name} sebelum menyelesaikan packing.", 'order_id' => $lockedOrder->id];
                    }

                    $goodQty = round(max(0.0, $bought - $receiptWaste), 3);
                    $damagedQty = round($receiptWaste, 3);

                    $inlineBoughtRows[] = [
                        'ingredient_id' => $ingId,
                        'unit' => $item->unit,
                        'bought' => $bought,
                        'good_quantity' => $goodQty,
                        'damaged_quantity' => $damagedQty,
                        'damaged_condition' => MaterialCondition::Rusak->value,
                        'unit_price' => $buyPrice,
                        'notes' => $damagedQty > 0 ? "Sisa non-stok packing {$lockedOrder->order_number}" : "Belanja PO {$lockedOrder->order_number}",
                    ];
                }
            }

            foreach ($selectedStockByIngredient as $ingId => $requestedStock) {
                if ($requestedStock <= 0.0001) {
                    continue;
                }
                /** @var Ingredient $ingredient */
                $ingredient = $lockedIngredients->get($ingId);
                $orderTotalUsable = max(0.0, round((float) $ingredient->current_stock - (float) ($otherReservations[$ingId] ?? 0), 3));
                if ($requestedStock > $orderTotalUsable + 0.0001) {
                    return ['idempotent' => false, 'error' => "Stok {$ingredient->name} berubah atau tidak mencukupi (tersedia {$orderTotalUsable} {$ingredient->unit}). Periksa kembali pilihan Gunakan Stok.", 'order_id' => $lockedOrder->id];
                }
            }

            foreach ($reservationAdjustments as $adj) {
                /** @var SupplyOrderItem $adjItem */
                $adjItem = $adj['item'];
                $target = (float) $adj['target'];
                $adjItem->trimReceiptAllocations($target);
                $adjItem->reserved_quantity = $target;
                $adjItem->save();
            }

            $createdReceipts = [];
            $receiptPayloads = [];

            if (! empty($validated['receipts'])) {
                $converter = app(UnitConverter::class);
                $rawReceipts = array_values($validated['receipts']);
                $receiptIngredientIds = collect($rawReceipts)
                    ->flatMap(static fn (array $r): array => array_column($r['items'], 'ingredient_id'))
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
                $receiptIngredients = $lockedIngredients->union(
                    Ingredient::query()
                        ->whereIn('id', array_diff($receiptIngredientIds, $lockedIngredients->keys()->all()))
                        ->get()
                        ->keyBy('id'),
                );
                $receiptQtyByIngredient = [];

                foreach ($rawReceipts as $rawReceipt) {
                    foreach ($rawReceipt['items'] as $rItem) {
                        $ingId = (int) $rItem['ingredient_id'];
                        /** @var Ingredient|null $rIngredient */
                        $rIngredient = $receiptIngredients->get($ingId);
                        if (! $rIngredient instanceof Ingredient) {
                            continue;
                        }
                        $rawUnit = (string) $rItem['unit'];
                        $rawQty = (float) $rItem['quantity'];
                        $convertedQty = $converter->convert($rawQty, $rawUnit, (string) $rIngredient->unit);
                        if ($convertedQty === null) {
                            if (UnitNormalizer::normalize($rawUnit) === UnitNormalizer::normalize((string) $rIngredient->unit)) {
                                $convertedQty = $rawQty;
                            } else {
                                throw ValidationException::withMessages([
                                    'receipts' => "Satuan nota {$rIngredient->name} ({$rawUnit}) tidak kompatibel dengan satuan master ({$rIngredient->unit}).",
                                ]);
                            }
                        }
                        $receiptQtyByIngredient[$ingId] = round(($receiptQtyByIngredient[$ingId] ?? 0.0) + $convertedQty, 3);
                    }
                }

                $allReconciledIds = array_unique(array_merge(
                    array_keys($boughtByIngredient),
                    array_keys($receiptQtyByIngredient),
                ));
                foreach ($allReconciledIds as $ingId) {
                    $boughtTotal = round((float) ($boughtByIngredient[$ingId] ?? 0.0), 3);
                    $receiptTotal = round((float) ($receiptQtyByIngredient[$ingId] ?? 0.0), 3);
                    if (abs($receiptTotal - $boughtTotal) > 0.001) {
                        /** @var Ingredient|null $reconcileIngredient */
                        $reconcileIngredient = $receiptIngredients->get($ingId);
                        $name = $reconcileIngredient?->name ?? "SKU #{$ingId}";
                        $unit = $reconcileIngredient?->unit ?? '';
                        throw ValidationException::withMessages([
                            'receipts' => "Total kuantitas nota untuk {$name} ({$receiptTotal} {$unit}) tidak cocok dengan jumlah dibeli ({$boughtTotal} {$unit}). Sesuaikan jumlah dibeli atau rincian nota sebelum finalisasi.",
                        ]);
                    }
                }

                $remainingWaste = $wasteByIngredient;
                // Terapkan alokasi susut dari nota terakhir mundur agar setiap nota mempertahankan qty & harga belinya.
                $receiptDetailsByIndex = [];
                for ($idx = count($rawReceipts) - 1; $idx >= 0; $idx--) {
                    $receiptItems = [];
                    foreach ($rawReceipts[$idx]['items'] as $rItem) {
                        $ingId = (int) $rItem['ingredient_id'];
                        $qty = round((float) $rItem['quantity'], 3);
                        $wasteTake = 0.0;
                        if (($remainingWaste[$ingId] ?? 0.0) > 0.0001) {
                            $wasteTake = min($qty, round((float) $remainingWaste[$ingId], 3));
                            $remainingWaste[$ingId] = round((float) $remainingWaste[$ingId] - $wasteTake, 3);
                        }
                        $goodQty = max(0.0, round($qty - $wasteTake, 3));
                        $receiptItems[] = [
                            'ingredient_id' => $ingId,
                            'unit' => (string) $rItem['unit'],
                            'bought' => $qty,
                            'good_quantity' => $goodQty,
                            'damaged_quantity' => $wasteTake,
                            'damaged_condition' => MaterialCondition::Rusak->value,
                            'unit_price' => round((float) $rItem['unit_price'], 2),
                            'written' => isset($rItem['written']) && $rItem['written'] !== null && $rItem['written'] !== ''
                                ? round((float) $rItem['written'], 2)
                                : null,
                            'notes' => trim((string) ($rawReceipts[$idx]['label'] ?? "Belanja PO {$lockedOrder->order_number}")),
                        ];
                    }
                    $receiptDetailsByIndex[$idx] = $receiptItems;
                }
                ksort($receiptDetailsByIndex);

                foreach ($rawReceipts as $idx => $rawReceipt) {
                    $rDate = $rawReceipt['purchase_date'] ?? $purchaseDate;
                    $receiptPayload = [
                        'shop' => trim((string) ($rawReceipt['shop'] ?? '')) ?: null,
                        'purchase_date' => $rDate,
                        'receipt_date' => $realizationDate,
                        'source' => 'document',
                        'checked_difference' => ! empty($rawReceipt['checked_difference']),
                        'evidence' => $request->file("receipts.{$idx}.evidence"),
                        'notes' => trim((string) ($rawReceipt['label'] ?? 'Nota '.($idx + 1)))." · Belanja & Packing {$lockedOrder->order_number}",
                        'items' => $receiptDetailsByIndex[$idx],
                    ];
                    if (isset($rawReceipt['invoice_total']) && $rawReceipt['invoice_total'] !== null && $rawReceipt['invoice_total'] !== '') {
                        $receiptPayload['invoice_total'] = round((float) $rawReceipt['invoice_total'], 2);
                    }
                    $receiptPayloads[] = $receiptPayload;
                }
            } elseif ($inlineBoughtRows !== []) {
                $receiptPayloads[] = [
                    'shop' => null,
                    'purchase_date' => $purchaseDate,
                    'receipt_date' => $realizationDate,
                    'source' => 'manual',
                    'evidence' => $request->file('evidence'),
                    'notes' => "Belanja & Packing {$lockedOrder->order_number}",
                    'items' => $inlineBoughtRows,
                ];
            }

            foreach ($receiptPayloads as $idx => $rPayload) {
                if ($submissionId !== '') {
                    $rPayload['submission_key'] = hash('sha256', "packing|{$actor->id}|{$lockedOrder->id}|{$submissionId}|{$idx}");
                }
                $draftReceipt = $receiptService->createDraft($rPayload, $actor);
                $confirmedReceipt = $receiptService->confirmReceipt($draftReceipt, $actor, "Konfirmasi langsung Belanja & Packing {$lockedOrder->order_number}");
                $createdReceipts[] = $confirmedReceipt;
            }

            // Tautkan alokasi penerimaan baru hanya untuk selisih kirim yang belum tercakup alokasi sebelumnya (mencegah hitung ganda).
            $allocatedRemainingByItem = [];
            foreach ($linesByIngredient as $ingLines) {
                foreach ($ingLines as $info) {
                    $alreadyReserved = round((float) $info['retained_reserved'], 3);
                    $allocatedRemainingByItem[$info['item']->id] = max(0.0, round($info['delivered'] - $alreadyReserved, 3));
                }
            }
            foreach ($createdReceipts as $confirmedReceipt) {
                foreach ($confirmedReceipt->details as $detail) {
                    $ingId = (int) $detail->ingredient_id;
                    if (! $detail->condition->isAccepted() || ! isset($linesByIngredient[$ingId])) {
                        continue;
                    }
                    $detailRemaining = round((float) $detail->quantity, 3);
                    foreach ($linesByIngredient[$ingId] as $info) {
                        if ($detailRemaining <= 0.0001) {
                            break;
                        }
                        /** @var SupplyOrderItem $orderItem */
                        $orderItem = $info['item'];
                        $needAlloc = round((float) ($allocatedRemainingByItem[$orderItem->id] ?? 0.0), 3);
                        if ($needAlloc <= 0.0001) {
                            continue;
                        }
                        $allocQty = min($detailRemaining, $needAlloc);
                        if ($allocQty <= 0.0001) {
                            continue;
                        }
                        DB::table('receipt_allocations')->insert([
                            'material_receipt_detail_id' => $detail->id,
                            'supply_order_item_id' => $orderItem->id,
                            'quantity' => $allocQty,
                            'created_by' => $actor->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $orderItem->reserved_quantity = round(min((float) $orderItem->quantity, (float) $orderItem->reserved_quantity + $allocQty), 3);
                        $orderItem->save();
                        $allocatedRemainingByItem[$orderItem->id] = round($needAlloc - $allocQty, 3);
                        $detailRemaining = round($detailRemaining - $allocQty, 3);
                    }
                }
            }

            $fulfillError = $fulfillmentService->execute($lockedOrder, [
                'version' => (int) $validated['version'],
                'status' => 'delivered',
                'realization_date' => $realizationDate,
                'items' => array_map(static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'delivered_quantity' => $row['delivered_quantity'],
                ], $validated['items']),
            ], $actor);

            if ($fulfillError !== null) {
                throw ValidationException::withMessages(['packing' => $fulfillError]);
            }

            foreach ($stockWasteByIngredient as $ingId => $stockWaste) {
                if ($stockWaste <= 0.0001) {
                    continue;
                }
                /** @var Ingredient|null $ingredient */
                $ingredient = $lockedIngredients->get($ingId);
                if (! $ingredient instanceof Ingredient) {
                    continue;
                }
                $ingredient->refresh();
                $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                $cap = (float) ($stockWasteCapByIngredient[$ingId] ?? 0.0);
                $safeWaste = round(min($stockWaste, $cap, $prevStock), 2);
                if ($safeWaste <= 0.0001) {
                    continue;
                }
                $newStock = max(0.0, round($prevStock - $safeWaste, 2));
                $stockUpdates = ['current_stock' => $newStock];
                $unitCost = $ingredient->resolvePilotUnitCost();

                if ($newStock <= 0.0001) {
                    $stockUpdates['inventory_value'] = 0.0;
                    $stockUpdates['average_unit_cost'] = null;
                    $stockUpdates['cost_incomplete'] = false;
                } elseif (! $ingredient->cost_incomplete && $unitCost !== null) {
                    $prevVal = $ingredient->inventory_value !== null
                        ? (float) $ingredient->inventory_value
                        : round($prevStock * (float) $unitCost, 2);
                    $newVal = round($prevVal - round($safeWaste * $unitCost, 2), 2);
                    if ($newVal < -0.005) {
                        $stockUpdates['inventory_value'] = null;
                        $stockUpdates['average_unit_cost'] = null;
                        $stockUpdates['cost_incomplete'] = true;
                    } else {
                        $stockUpdates['inventory_value'] = max(0.0, $newVal);
                        $stockUpdates['average_unit_cost'] = round(max(0.0, $newVal) / $newStock, 4);
                        $stockUpdates['cost_incomplete'] = false;
                    }
                } else {
                    $stockUpdates['inventory_value'] = null;
                    $stockUpdates['average_unit_cost'] = null;
                    $stockUpdates['cost_incomplete'] = true;
                }

                $ingredient->update($stockUpdates);
                IngredientStockTransaction::create([
                    'ingredient_id' => $ingredient->id,
                    'transaction_type' => 'out',
                    'quantity' => $safeWaste,
                    'transaction_date' => $realizationDate,
                    'reference_type' => 'supply_order_waste',
                    'reference_id' => $lockedOrder->id,
                    'notes' => "Sisa non-stok packing {$lockedOrder->order_number}",
                    'created_by' => $actor->id,
                ]);
            }

            $lockedOrder->update(['packing_draft' => null]);

            return ['idempotent' => false, 'error' => null, 'order_id' => $lockedOrder->id];
        });

        if ($result['error'] !== null) {
            return back()->with('error', $result['error']);
        }

        if ($result['idempotent']) {
            return redirect()
                ->route('supply-orders.show', $result['order_id'])
                ->with('info', 'Pesanan ini sudah difinalisasi sebelumnya (klik ganda dicegah).');
        }

        $postAction = (string) ($validated['post_action'] ?? 'save');
        $redirectParams = [
            'supplyOrder' => $result['order_id'],
            'from_packing' => 1,
        ];
        if (in_array($postAction, ['whatsapp', 'print'], true)) {
            $redirectParams['post_action'] = $postAction;
        }

        $successMessage = $actor->isAdmin()
            ? 'Nota final berhasil disimpan. Lanjutkan ke Invoice Bulanan atau kerjakan pesanan berikutnya.'
            : 'Surat jalan berhasil disimpan. Cetak Surat Jalan PDF atau kerjakan pesanan berikutnya.';

        return redirect()
            ->route('supply-orders.show', $redirectParams)
            ->with('success', $successMessage);
    }

    public function reserve(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $data = $request->validate([
            'line' => 'required|integer',
            'quantity' => 'required|numeric|decimal:0,3|min:0',
            'free' => 'required|numeric|min:0',
            'reserved' => 'required|numeric|min:0',
            'needed' => 'required|numeric|min:0',
            'checked' => 'accepted',
        ], [
            'checked.accepted' => 'Centang konfirmasi pemeriksaan stok terlebih dahulu.',
        ]);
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

    /**
     * Whitelist eksplisit field packing_draft agar properti sensitif harga jual/kontrak
     * tidak pernah ikut terkirim ke Inertia props Gudang.
     *
     * @return array<string, mixed>|null
     */
    private function sanitizePackingDraft(mixed $draft): ?array
    {
        if (! is_array($draft)) {
            return null;
        }

        $items = [];
        if (isset($draft['items']) && is_array($draft['items'])) {
            foreach ($draft['items'] as $rawItem) {
                if (! is_array($rawItem) || ! isset($rawItem['id']) || ! is_numeric($rawItem['id'])) {
                    continue;
                }

                $item = [
                    'id' => (int) $rawItem['id'],
                    'bought_quantity' => isset($rawItem['bought_quantity']) && is_numeric($rawItem['bought_quantity'])
                        ? round((float) $rawItem['bought_quantity'], 3)
                        : null,
                    'delivered_quantity' => isset($rawItem['delivered_quantity']) && is_numeric($rawItem['delivered_quantity'])
                        ? round((float) $rawItem['delivered_quantity'], 3)
                        : null,
                    'unit_buy_price' => isset($rawItem['unit_buy_price']) && is_numeric($rawItem['unit_buy_price'])
                        ? round((float) $rawItem['unit_buy_price'], 2)
                        : null,
                    'remainder_action' => ($rawItem['remainder_action'] ?? 'stock') === 'waste' ? 'waste' : 'stock',
                ];

                if (array_key_exists('use_stock', $rawItem) && $rawItem['use_stock'] !== null) {
                    $item['use_stock'] = (bool) $rawItem['use_stock'];
                    $item['selected_stock_quantity'] = $item['use_stock']
                        && isset($rawItem['selected_stock_quantity'])
                        && is_numeric($rawItem['selected_stock_quantity'])
                        ? round((float) $rawItem['selected_stock_quantity'], 3)
                        : 0.0;
                }

                $items[] = $item;
            }
        }

        return [
            'purchase_date' => isset($draft['purchase_date']) && is_string($draft['purchase_date']) ? $draft['purchase_date'] : null,
            'realization_date' => isset($draft['realization_date']) && is_string($draft['realization_date']) ? $draft['realization_date'] : null,
            'saved_by' => isset($draft['saved_by']) && is_numeric($draft['saved_by']) ? (int) $draft['saved_by'] : null,
            'saved_at' => isset($draft['saved_at']) && is_string($draft['saved_at']) ? $draft['saved_at'] : null,
            'items' => $items,
        ];
    }
}
