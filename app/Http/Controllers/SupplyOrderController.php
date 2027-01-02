<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientStockTransaction;
use App\Models\MonthlyInvoice;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\OrderRevisionService;
use App\Services\PtMas\OwnerSignatureService;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SupplyOrderController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewFinancials = $user->isAdmin();
        $canViewMargin = $user->canViewProfitAndMargin();
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        $query = SupplyOrder::query()
            ->with($canViewFinancials
                ? ['customer:id,name,city', 'monthlyInvoice:id,invoice_number']
                : ['customer:id,name,city'])
            ->withCount('items')
            ->addSelect(['pending_revision_id' => DB::table('order_revisions')->select('id')->whereColumn('supply_order_id', 'supply_orders.id')->where('status', 'pending')->limit(1)])
            ->when($canViewFinancials, fn ($query) => $query->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM order_revisions WHERE supply_order_id = supply_orders.id AND status = ?) THEN 0 ELSE 1 END', ['pending']))
            ->latest('delivery_date')
            ->latest('id');

        if ($canViewMargin) {
            $query->with('items:id,supply_order_id,quantity,delivered_quantity,unit_cost_price,unit_cost_snapshot,subtotal_cost,is_cost_complete');
        }

        if ($status !== '' && in_array($status, ['pending', 'confirmed', 'preparing', 'delivered', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(static function ($sub) use ($search, $like): void {
                $sub->where('order_number', $like, "%{$search}%")
                    ->orWhere('nota_number', $like, "%{$search}%")
                    ->orWhere('external_po_number', $like, "%{$search}%")
                    ->orWhereHas('customer', static function ($cq) use ($search, $like): void {
                        $cq->where('name', $like, "%{$search}%")
                            ->orWhere('city', $like, "%{$search}%");
                    });
            });
        }

        $orders = $query->limit(60)->get()->map(static function (SupplyOrder $o) use ($canViewFinancials, $canViewMargin): array {
            $row = [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'has_pending_revision' => $canViewFinancials && $o->pending_revision_id !== null,
                'nota_number' => $o->nota_number,
                'customer_id' => $o->customer_id,
                'customer_name' => $o->customer?->name ?? '-',
                'customer_city' => $o->customer?->city,
                'external_po_number' => $o->external_po_number,
                'source_type' => $o->source_type,
                'order_date' => $o->order_date->toDateString(),
                'delivery_date' => $o->delivery_date->toDateString(),
                'status' => $o->status,
                'items_count' => (int) $o->items_count,
            ];

            if ($canViewFinancials) {
                $row['monthly_invoice_id'] = $o->monthly_invoice_id;
                $row['invoice_number'] = $o->monthlyInvoice?->invoice_number;
                $row['total_sell_amount'] = (float) $o->total_sell_amount;
            }

            if ($canViewMargin) {
                $sell = (float) $o->total_sell_amount;
                $cost = (float) $o->total_cost_amount;
                $orderComplete = $o->items->isEmpty()
                    ? ($sell <= 0.001 || $cost > 0.001)
                    : $o->items->every(static fn (SupplyOrderItem $item): bool => $item->hasCompleteCost(useOrderedQuantity: $o->status === 'preparing'));

                $row['is_cost_complete'] = $orderComplete;
                $row['total_cost_amount'] = $orderComplete ? $cost : null;
                $row['margin_amount'] = $orderComplete ? round($sell - $cost, 2) : null;
            }

            return $row;
        })->values()->all();

        $stats = [
            'pending' => SupplyOrder::query()->where('status', 'pending')->count(),
            'confirmed' => SupplyOrder::query()->whereIn('status', ['confirmed', 'preparing'])->count(),
            'delivered' => SupplyOrder::query()->where('status', 'delivered')->count(),
        ];

        if ($canViewFinancials) {
            $month = today();
            $stats['unbilled_nota'] = SupplyOrder::query()
                ->readyForBilling($month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString())
                ->count();
        }

        return Inertia::render('SupplyOrders/Index', [
            'orders' => $orders,
            'canViewFinancials' => $canViewFinancials,
            'canViewMargin' => $canViewMargin,
            'today' => now((string) config('app.timezone', 'Asia/Jakarta'))->toDateString(),
            'filters' => ['status' => $status, 'search' => $search],
            'stats' => $stats,
        ]);
    }

    private function fallbackLabel(SupplyOrder $order): ?string
    {
        $periodId = $order->items->first()?->price_period_id;
        if (! $periodId) {
            return DB::table('price_periods')->whereNotNull('published_at')->exists() ? 'harga tanpa periode pada pesanan ini' : null;
        }
        $period = DB::table('price_periods')->find($periodId);

        return $period && $period->ends_on < $order->order_date->toDateString()
            ? "harga periode {$period->starts_on} sampai {$period->ends_on}" : null;
    }

    public function show(Request $request, SupplyOrder $supplyOrder): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewFinancials = $user->isAdmin();
        $canViewMargin = $user->canViewProfitAndMargin();
        $canAccessWarehouse = $user->canAccessWarehouse();

        $revisions = app(OrderRevisionService::class);
        // Read the version before the lines so a concurrent approval cannot label stale quantities as current.
        $version = $revisions->version($supplyOrder);
        $ingredientRelation = $canAccessWarehouse
            ? 'items.ingredient:id,name,unit,current_stock'
            : 'items.ingredient:id,name,unit';
        $supplyOrder->load($canViewFinancials
            ? ['customer:id,name,city,address,phone,payment_term_days', $ingredientRelation, 'monthlyInvoice:id,invoice_number']
            : ['customer:id,name,city,address,phone', $ingredientRelation]);

        $reservedElsewhere = $canAccessWarehouse
            ? SupplyOrderItem::reservations($supplyOrder->items->pluck('ingredient_id')->filter()->all(), $supplyOrder->id)
            : [];
        $sources = $canAccessWarehouse
            ? DB::table('receipt_allocations as a')
                ->join('material_receipt_details as d', 'd.id', '=', 'a.material_receipt_detail_id')
                ->join('material_receipts as r', 'r.id', '=', 'd.material_receipt_id')
                ->whereIn('a.supply_order_item_id', $supplyOrder->items->modelKeys())
                ->get(['a.supply_order_item_id', 'a.quantity', 'r.receipt_number'])->groupBy('supply_order_item_id')
            : collect();
        $isPreparing = $supplyOrder->status === 'preparing';
        $revisionView = $canViewFinancials ? $revisions->view($supplyOrder, true) : null;
        $orderPayload = [
            'today' => today()->toDateString(),
            'realization_date' => $supplyOrder->delivered_at?->toDateString(),
            'cancellation_reason' => $canViewFinancials ? $supplyOrder->cancellation_reason : null,
            'id' => $supplyOrder->id,
            'version' => $version,
            'order_number' => $supplyOrder->order_number,
            'nota_category' => $supplyOrder->nota_category,
            'nota_number' => $supplyOrder->nota_number,
            'customer_id' => $supplyOrder->customer_id,
            'customer_name' => $supplyOrder->customer?->name ?? '-',
            'customer_phone' => $supplyOrder->customer?->phone,
            'customer_city' => $supplyOrder->customer?->city,
            'customer_address' => $supplyOrder->customer?->address,
            'external_po_number' => $supplyOrder->external_po_number,
            'source_type' => $supplyOrder->source_type,
            'order_date' => $supplyOrder->order_date->toDateString(),
            'delivery_date' => $supplyOrder->delivery_date->toDateString(),
            'status' => $supplyOrder->status,
            'notes' => $supplyOrder->notes,
            ...($canViewFinancials ? [
                'monthly_invoice_id' => $supplyOrder->monthly_invoice_id,
                'invoice_number' => $supplyOrder->monthlyInvoice?->invoice_number,
            ] : []),
            'nota_pdf_url' => $supplyOrder->nota_number && $supplyOrder->status !== 'cancelled' ? route('supply-orders.nota-pdf', $supplyOrder) : null,
            'items' => $supplyOrder->items->map(static function (SupplyOrderItem $it) use ($canViewFinancials, $canViewMargin, $canAccessWarehouse, $reservedElsewhere, $sources, $isPreparing): array {
                $itemRow = [
                    'id' => $it->id,
                    'ingredient_id' => $it->ingredient_id,
                    'ingredient_name' => $it->ingredient?->name,
                    'raw_item_name' => $it->raw_item_name,
                    'unit' => $it->unit,
                    'quantity' => (float) $it->quantity,
                    'delivered_quantity' => $it->delivered_quantity !== null ? (float) $it->delivered_quantity : null,
                    'effective_quantity' => $it->effectiveQuantity(),
                    'notes' => $it->notes,
                ];

                if ($canAccessWarehouse) {
                    $itemRow['sources'] = $sources->get($it->id, collect())->values();
                    $itemRow['reserved_quantity'] = (float) $it->reserved_quantity;
                    $itemRow['available_quantity'] = max(0, round((float) $it->ingredient?->current_stock - ($reservedElsewhere[$it->ingredient_id] ?? 0), 3));
                }

                if ($canViewFinancials) {
                    $itemRow['po_unit_price'] = $it->po_unit_price !== null ? (float) $it->po_unit_price : null;
                    $itemRow['has_price_discrepancy'] = (bool) $it->has_price_discrepancy;
                    $itemRow['unit_sell_price'] = (float) $it->unit_sell_price;
                    $itemRow['subtotal_sell'] = (float) $it->subtotal_sell;
                }

                if ($canViewMargin) {
                    $itemComplete = $it->hasCompleteCost(useOrderedQuantity: $isPreparing);
                    $itemRow['is_cost_complete'] = $itemComplete;
                    $itemRow['unit_cost_price'] = $itemComplete ? $it->resolvedUnitCost() : null;
                    $itemRow['subtotal_cost'] = $itemComplete ? (float) $it->subtotal_cost : null;
                }

                return $itemRow;
            })->values()->all(),
        ];

        if ($canViewFinancials) {
            $orderPayload['total_sell_amount'] = (float) $supplyOrder->total_sell_amount;
        }

        if ($canViewMargin) {
            $sell = (float) $supplyOrder->total_sell_amount;
            $cost = (float) $supplyOrder->total_cost_amount;
            $orderComplete = $supplyOrder->items->isEmpty()
                ? ($sell <= 0.001 || $cost > 0.001)
                : collect($orderPayload['items'])->every('is_cost_complete');

            $orderPayload['is_cost_complete'] = $orderComplete;
            $orderPayload['total_cost_amount'] = $orderComplete ? $cost : null;
            $orderPayload['margin_amount'] = $orderComplete ? round($sell - $cost, 2) : null;
        }

        return Inertia::render('SupplyOrders/Show', [
            'revision' => $revisionView,
            'order' => $orderPayload,
            'canViewFinancials' => $canViewFinancials,
            'canViewMargin' => $canViewMargin,
            'fallbackLabel' => $canViewFinancials && $supplyOrder->status === 'pending' ? $this->fallbackLabel($supplyOrder) : null,
            'canConfirm' => $user->isAdmin() && $supplyOrder->status === 'pending' && $supplyOrder->monthly_invoice_id === null,
            'canFulfill' => $canAccessWarehouse
                && $supplyOrder->monthly_invoice_id === null
                && (in_array($supplyOrder->status, ['confirmed', 'preparing'], true) || ($user->isSuperAdmin() && $supplyOrder->status === 'delivered')),
            'corrections' => $user->isAdmin() ? DB::table('delivery_corrections')->where('supply_order_id', $supplyOrder->id)->latest('id')->get() : [],
        ]);
    }

    public function confirm(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return DB::transaction(function () use ($supplyOrder, $actor): RedirectResponse {
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);
            if ($lockedOrder->status !== 'pending' || $lockedOrder->monthly_invoice_id !== null) {
                return back()->with('warning', 'Hanya order yang menunggu konfirmasi dan belum ditagih yang dapat dikonfirmasi.');
            }

            $lockedOrder->loadMissing('customer');
            $lockedOrder->update([
                'status' => 'confirmed',
                'nota_number' => $lockedOrder->nota_number ?: SupplyOrder::generateNotaNumber($lockedOrder->customer, $lockedOrder->nota_category, $lockedOrder->order_date),
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);

            return back()->with('success', "Order {$lockedOrder->order_number} dikonfirmasi dengan nomor Nota {$lockedOrder->nota_number}.");
        });
    }

    /**
     * Gudang (atau Admin) mencatat qty timbang aktual & memproses pengiriman RS tanpa akses ubah harga.
     */
    public function cancel(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $reason = $request->validate(['reason' => 'required|string|max:500'])['reason'];

        return DB::transaction(function () use ($supplyOrder, $request, $reason): RedirectResponse {
            $order = SupplyOrder::lockForUpdate()->findOrFail($supplyOrder->id);
            $revisions = app(OrderRevisionService::class);
            if (! $revisions->editable($order) || $revisions->history($order)->where('status', 'pending')->exists()) {
                return back()->with('error', 'Pesanan sudah terkunci atau masih memiliki pengajuan revisi.');
            }
            DB::table('receipt_allocations')->whereIn('supply_order_item_id', $order->items()->select('id'))->delete();
            $order->items()->update(['reserved_quantity' => 0]);
            $order->status = 'cancelled';
            $order->cancelled_at = now();
            $order->cancelled_by = $request->user()->id;
            $order->cancellation_reason = $reason;
            $order->save();

            return back()->with('success', 'Pesanan dibatalkan. Cadangan dilepas dan transaksi pembelian tetap tersimpan.');
        });
    }

    public function fulfill(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'in:preparing,delivered'],
            'weight_confirmed' => ['required_if:status,delivered', 'accepted_if:status,delivered'],
            'reason' => ['nullable', 'string', 'max:500'],
            'realization_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.delivered_quantity' => [
                'bail',
                'required',
                'numeric',
                'min:0',
                static function (string $attribute, mixed $value, Closure $fail) use ($request): void {
                    $maxDecimals = $request->input('status') === 'delivered' ? 2 : 3;
                    if (! is_int($value) && ! is_float($value) && ! is_string($value)) {
                        $fail('Jumlah kirim harus berupa angka desimal tidak negatif tanpa notasi ilmiah.');

                        return;
                    }
                    $raw = trim((string) $value);
                    if (! preg_match('/^\d+(?:\.(\d+))?$/', $raw, $matches)) {
                        $fail('Jumlah kirim harus berupa angka desimal tidak negatif tanpa notasi ilmiah.');

                        return;
                    }
                    $fraction = rtrim($matches[1] ?? '', '0');
                    if (strlen($fraction) > $maxDecimals) {
                        $fail($maxDecimals === 2
                            ? 'Jumlah kirim final maksimal 2 angka desimal (contoh: 1,25).'
                            : 'Draft timbang maksimal 3 angka desimal (contoh: 1,255).');
                    }
                },
            ],
        ], [
            'weight_confirmed.required_if' => 'Periksa dan konfirmasi hasil timbang seluruh barang.',
            'weight_confirmed.accepted_if' => 'Periksa dan konfirmasi hasil timbang seluruh barang.',
        ]);

        /** @var User $actor */
        $actor = $request->user();

        $errorMessage = DB::transaction(function () use ($supplyOrder, $validated, $actor): ?string {
            /** @var SupplyOrder $lockedOrder */
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);
            $revisions = app(OrderRevisionService::class);

            if ($lockedOrder->monthly_invoice_id !== null) {
                return 'Order ini sudah masuk Invoice Bulanan sehingga qty kirim tidak dapat diubah lagi.';
            }

            if (! in_array($lockedOrder->status, ['confirmed', 'preparing', 'delivered'], true)) {
                return 'Hanya order yang sudah dikonfirmasi dan tidak dibatalkan yang dapat diproses.';
            }

            if ($lockedOrder->status === 'delivered') {
                abort_unless($actor->isSuperAdmin(), 403);
            }
            if ($lockedOrder->status === 'delivered' && $validated['status'] === 'preparing') {
                return 'Order yang sudah berstatus Terkirim tidak dapat dikembalikan ke status draft timbang.';
            }
            if ($revisions->version($lockedOrder) !== (int) $validated['version']) {
                return 'Versi pesanan berubah. Muat ulang halaman untuk memeriksa pesanan terbaru.';
            }
            if ($validated['status'] === 'delivered' && $revisions->history($lockedOrder)->where('status', 'pending')->exists()) {
                return 'Admin perlu memutuskan revisi terlebih dahulu.';
            }
            if ($lockedOrder->status === 'delivered' && trim($validated['reason'] ?? '') === '') {
                return 'Koreksi nota final memerlukan alasan Admin.';
            }

            $itemsMap = $lockedOrder->items()->lockForUpdate()->get()->keyBy('id');
            $submittedIds = array_map('intval', array_column($validated['items'], 'id'));
            if (count($submittedIds) !== $itemsMap->count() || array_diff($itemsMap->keys()->all(), $submittedIds) !== []) {
                return 'Setiap barang pada order ini wajib disertakan tepat satu kali.';
            }

            $outIngredientIds = IngredientStockTransaction::query()
                ->where('reference_type', 'supply_order')
                ->where('reference_id', $lockedOrder->id)
                ->where('transaction_type', 'out')
                ->distinct()
                ->pluck('ingredient_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
            $alreadyDeducted = $outIngredientIds !== [];

            if ($lockedOrder->status === 'delivered' && $itemsMap->contains(
                static fn (SupplyOrderItem $item): bool => $item->effectiveQuantity() > 0
                    && ($item->ingredient_id === null || ! in_array((int) $item->ingredient_id, $outIngredientIds, true)),
            )) {
                return 'Riwayat stok keluar tidak ditemukan. Periksa kartu stok sebelum mengoreksi nota ini.';
            }

            $ingredientIds = $itemsMap
                ->pluck('ingredient_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var Collection<int, Ingredient> $lockedIngredients */
            $lockedIngredients = ($validated['status'] === 'delivered' && $ingredientIds !== [])
                ? Ingredient::query()
                    ->whereIn('id', $ingredientIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id')
                : collect();

            $rowsWithDelta = [];
            $netOutflowByIngredient = [];

            foreach ($validated['items'] as $row) {
                /** @var SupplyOrderItem $checkItem */
                $checkItem = $itemsMap[(int) $row['id']];
                $previousDelivered = $checkItem->delivered_quantity !== null ? (float) $checkItem->delivered_quantity : 0.0;
                $deliveredQty = round((float) $row['delivered_quantity'], 3);
                $delta = $alreadyDeducted ? round($deliveredQty - $previousDelivered, 3) : $deliveredQty;

                if ($validated['status'] === 'delivered') {
                    if ($checkItem->ingredient_id === null) {
                        return "Bahan \"{$checkItem->raw_item_name}\" belum dipetakan ke katalog bahan sehingga pengiriman belum dapat difinalkan. Petakan bahan terlebih dahulu melalui Admin.";
                    }

                    if (($deliveredQty > 0.0001 || abs($delta) > 0.0001) && ! $lockedIngredients->has((int) $checkItem->ingredient_id)) {
                        return "Bahan \"{$checkItem->raw_item_name}\" sudah diarsipkan dari master sehingga tidak dapat diproses pengiriman. Pulihkan bahan atau sesuaikan jumlah kirim.";
                    }

                    if (abs($delta) > 0 && abs($delta - round($delta, 2)) > 1e-9) {
                        return "Perubahan jumlah kirim ({$delta} {$checkItem->unit}) melampaui presisi 2 desimal saldo stok. Gunakan kelipatan minimal 0,01 {$checkItem->unit}.";
                    }

                    $ingId = (int) $checkItem->ingredient_id;
                    $netOutflowByIngredient[$ingId] = round(($netOutflowByIngredient[$ingId] ?? 0.0) + $delta, 3);
                }

                $rowsWithDelta[] = [
                    'item' => $checkItem,
                    'previous_delivered' => $previousDelivered,
                    'delivered_qty' => $deliveredQty,
                    'delta' => $delta,
                ];
            }

            if ($validated['status'] === 'delivered') {
                $otherReservations = SupplyOrderItem::reservations(array_keys($netOutflowByIngredient), $lockedOrder->id);
                foreach ($netOutflowByIngredient as $ingId => $netDelta) {
                    if ($netDelta <= 0.0001) {
                        continue;
                    }

                    $ingredient = $lockedIngredients->get($ingId);
                    if (! $ingredient instanceof Ingredient) {
                        continue;
                    }

                    $available = max(0.0, (float) ($ingredient->current_stock ?? 0) - ($otherReservations[$ingId] ?? 0));
                    if ($netDelta > $available + 0.0001) {
                        $shortfall = round($netDelta - $available, 2);

                        return "Stok {$ingredient->name} tidak mencukupi (tersedia {$available} {$ingredient->unit}, kurang {$shortfall} {$ingredient->unit}). Lengkapi penerimaan fisik atau sesuaikan jumlah kirim.";
                    }
                }

                // Proses pengembalian (delta negatif) terlebih dahulu agar saldo & valuasi konsisten saat multi-baris bahan sama.
                usort($rowsWithDelta, static fn (array $a, array $b): int => ($a['delta'] < 0 ? 0 : 1) <=> ($b['delta'] < 0 ? 0 : 1));
            }

            foreach ($rowsWithDelta as $entry) {
                /** @var SupplyOrderItem $item */
                $item = $entry['item'];
                if ($validated['status'] === 'preparing') {
                    $item->update(['delivered_quantity' => $entry['delivered_qty']]);

                    continue;
                }

                $previousDelivered = (float) $entry['previous_delivered'];
                $previousSubtotalCost = round((float) $item->subtotal_cost, 2);
                $deliveredQty = (float) $entry['delivered_qty'];
                $delta = (float) $entry['delta'];
                $sellPrice = (float) $item->unit_sell_price;
                $existingResolvedCost = $item->resolvedUnitCost();
                $hadPriorDelivery = $alreadyDeducted && $previousDelivered > 0.0001;

                $newSnapshot = $existingResolvedCost !== null ? round($existingResolvedCost, 4) : null;
                $newUnitCostPrice = $existingResolvedCost !== null ? round($existingResolvedCost, 2) : 0.0;
                $newSubtotalCost = $existingResolvedCost !== null ? round($deliveredQty * $existingResolvedCost, 2) : 0.0;
                $isCostComplete = $deliveredQty <= 0.0001 || $existingResolvedCost !== null;
                $preserveExistingCost = false;

                if ($item->ingredient_id !== null) {
                    $ingredient = $lockedIngredients->get((int) $item->ingredient_id);

                    if ($ingredient instanceof Ingredient) {
                        if (abs($delta) <= 0.0001) {
                            if ($alreadyDeducted) {
                                $preserveExistingCost = true;
                            } else {
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                                $isCostComplete = true;
                            }
                        } elseif ($delta > 0.0001) {
                            $deltaUnitCost = $ingredient->resolvePilotUnitCost();
                            $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                            $newStock = max(0.0, round($prevStock - $delta, 2));
                            $prevVal = $ingredient->inventory_value !== null
                                ? (float) $ingredient->inventory_value
                                : ($ingredient->average_unit_cost !== null ? round($prevStock * (float) $ingredient->average_unit_cost, 2) : null);

                            $stockUpdates = ['current_stock' => $newStock];
                            $deltaCost = null;

                            if ($ingredient->cost_incomplete || $deltaUnitCost === null) {
                                if ($newStock <= 0.0001) {
                                    $stockUpdates['inventory_value'] = 0.0;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = false;
                                } else {
                                    $stockUpdates['inventory_value'] = null;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = true;
                                }
                            } elseif ($newStock <= 0.0001) {
                                $deltaCost = $prevVal !== null ? round($prevVal, 2) : round($delta * $deltaUnitCost, 2);
                                $stockUpdates['inventory_value'] = 0.0;
                                $stockUpdates['average_unit_cost'] = null;
                                $stockUpdates['cost_incomplete'] = false;
                            } else {
                                $candidateDeltaCost = round($delta * $deltaUnitCost, 2);
                                if ($prevVal !== null) {
                                    $rawNewVal = round($prevVal - $candidateDeltaCost, 2);
                                    if ($rawNewVal < -0.005) {
                                        $stockUpdates['inventory_value'] = null;
                                        $stockUpdates['average_unit_cost'] = null;
                                        $stockUpdates['cost_incomplete'] = true;
                                    } else {
                                        $newVal = max(0.0, $rawNewVal);
                                        $stockUpdates['inventory_value'] = $newVal;
                                        $stockUpdates['average_unit_cost'] = round($newVal / $newStock, 4);
                                        $stockUpdates['cost_incomplete'] = false;
                                        $deltaCost = $candidateDeltaCost;
                                    }
                                } else {
                                    $deltaCost = $candidateDeltaCost;
                                }
                            }

                            $ingredient->update($stockUpdates);
                            $ingredient->refresh();

                            IngredientStockTransaction::create([
                                'ingredient_id' => $ingredient->id,
                                'transaction_type' => 'out',
                                'quantity' => abs($delta),
                                'transaction_date' => now()->toDateString(),
                                'reference_type' => 'supply_order',
                                'reference_id' => $lockedOrder->id,
                                'notes' => ($alreadyDeducted || $lockedOrder->status === 'delivered')
                                    ? "Koreksi timbang aktual {$lockedOrder->order_number}"
                                    : "Pengiriman RS {$lockedOrder->order_number} ({$lockedOrder->nota_number})",
                                'created_by' => $actor->id,
                            ]);

                            if (! $hadPriorDelivery) {
                                if ($deltaCost === null) {
                                    $isCostComplete = false;
                                    $newSnapshot = null;
                                    $newUnitCostPrice = 0.0;
                                    $newSubtotalCost = 0.0;
                                } else {
                                    $isCostComplete = true;
                                    $newSubtotalCost = $deltaCost;
                                    $newSnapshot = ($newStock <= 0.0001 && $prevVal !== null)
                                        ? round($deltaCost / $deliveredQty, 4)
                                        : round((float) $deltaUnitCost, 4);
                                    $newUnitCostPrice = round($newSnapshot, 2);
                                }
                            } else {
                                $priorWasComplete = (bool) $item->is_cost_complete && $existingResolvedCost !== null;
                                if (! $priorWasComplete || $deltaCost === null) {
                                    $isCostComplete = false;
                                    $newSnapshot = null;
                                    $newUnitCostPrice = 0.0;
                                    $newSubtotalCost = 0.0;
                                } else {
                                    $isCostComplete = true;
                                    $newSubtotalCost = round($previousSubtotalCost + $deltaCost, 2);
                                    $newSnapshot = round($newSubtotalCost / $deliveredQty, 4);
                                    $newUnitCostPrice = round($newSnapshot, 2);
                                }
                            }
                        } else {
                            // Retur / pengurangan qty (delta < 0): kembalikan memakai biaya historis item ini
                            $returnUnitCost = ((bool) $item->is_cost_complete && $existingResolvedCost !== null)
                                ? $existingResolvedCost
                                : null;
                            $returnedVal = $returnUnitCost !== null
                                ? ($deliveredQty <= 0.0001 ? $previousSubtotalCost : round(abs($delta) * $returnUnitCost, 2))
                                : null;

                            $prevStock = max(0.0, (float) ($ingredient->current_stock ?? 0));
                            $newStock = max(0.0, round($prevStock - $delta, 2));
                            $stockUpdates = ['current_stock' => $newStock];

                            if ($ingredient->cost_incomplete || $returnedVal === null) {
                                $stockUpdates['inventory_value'] = null;
                                $stockUpdates['average_unit_cost'] = null;
                                $stockUpdates['cost_incomplete'] = true;
                            } else {
                                $prevVal = $prevStock <= 0.0001
                                    ? 0.0
                                    : ($ingredient->inventory_value !== null
                                        ? (float) $ingredient->inventory_value
                                        : ($ingredient->average_unit_cost !== null ? round($prevStock * (float) $ingredient->average_unit_cost, 2) : null));

                                if ($prevVal !== null) {
                                    $newVal = round($prevVal + $returnedVal, 2);
                                    $stockUpdates['inventory_value'] = $newVal;
                                    $stockUpdates['average_unit_cost'] = round($newVal / $newStock, 4);
                                    $stockUpdates['cost_incomplete'] = false;
                                } else {
                                    $stockUpdates['inventory_value'] = null;
                                    $stockUpdates['average_unit_cost'] = null;
                                    $stockUpdates['cost_incomplete'] = true;
                                }
                            }

                            $ingredient->update($stockUpdates);
                            $ingredient->refresh();

                            IngredientStockTransaction::create([
                                'ingredient_id' => $ingredient->id,
                                'transaction_type' => 'in',
                                'quantity' => abs($delta),
                                'transaction_date' => now()->toDateString(),
                                'reference_type' => 'supply_order',
                                'reference_id' => $lockedOrder->id,
                                'notes' => "Koreksi timbang aktual {$lockedOrder->order_number}",
                                'created_by' => $actor->id,
                            ]);

                            if ($deliveredQty <= 0.0001) {
                                $isCostComplete = true;
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                            } elseif ($returnedVal === null) {
                                $isCostComplete = false;
                                $newSnapshot = null;
                                $newUnitCostPrice = 0.0;
                                $newSubtotalCost = 0.0;
                            } else {
                                $isCostComplete = true;
                                $newSubtotalCost = max(0.0, round($previousSubtotalCost - $returnedVal, 2));
                                $newSnapshot = round($newSubtotalCost / $deliveredQty, 4);
                                $newUnitCostPrice = round($newSnapshot, 2);
                            }
                        }
                    }
                }

                $itemUpdates = [
                    'delivered_quantity' => $deliveredQty,
                    'subtotal_sell' => round($deliveredQty * $sellPrice, 2),
                ];

                if (! $preserveExistingCost) {
                    if ($deliveredQty <= 0.0001) {
                        $itemUpdates['unit_cost_snapshot'] = null;
                        $itemUpdates['unit_cost_price'] = 0.0;
                        $itemUpdates['subtotal_cost'] = 0.0;
                        $itemUpdates['is_cost_complete'] = true;
                    } else {
                        $itemUpdates['unit_cost_snapshot'] = $newSnapshot;
                        $itemUpdates['unit_cost_price'] = $newUnitCostPrice;
                        $itemUpdates['subtotal_cost'] = $newSubtotalCost;
                        $itemUpdates['is_cost_complete'] = $isCostComplete;
                    }
                }

                $item->update($itemUpdates);
            }

            $firstDelivery = $validated['status'] === 'delivered' && $lockedOrder->status !== 'delivered';
            if ($lockedOrder->status === 'delivered') {
                $changes = [];
                foreach ($rowsWithDelta as $row) {
                    if ($row['previous_delivered'] != $row['delivered_qty']) {
                        $changes[] = ['item' => $row['item']->raw_item_name, 'unit' => $row['item']->unit, 'before' => $row['previous_delivered'], 'after' => $row['delivered_qty']];
                    }
                }
                if ($changes) {
                    DB::table('delivery_corrections')->insert(['supply_order_id' => $lockedOrder->id, 'actor_id' => $actor->id, 'reason' => $validated['reason'], 'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now()]);
                }
            }
            if ($validated['status'] === 'delivered') {
                foreach ($rowsWithDelta as $row) {
                    if ($firstDelivery || $row['delivered_qty'] < $row['previous_delivered']) {
                        $row['item']->trimReceiptAllocations($row['delivered_qty']);
                    }
                }
            }
            $lockedOrder->loadMissing('customer');
            $lockedOrder->update([
                'status' => $validated['status'],
                'delivered_by' => $firstDelivery ? $actor->id : $lockedOrder->delivered_by,
                'nota_number' => $lockedOrder->nota_number ?: SupplyOrder::generateNotaNumber($lockedOrder->customer, $lockedOrder->nota_category, $lockedOrder->order_date),
                'delivered_at' => $firstDelivery ? now()->setDateFrom($validated['realization_date'] ?? today()) : $lockedOrder->delivered_at,
            ]);

            if ($validated['status'] === 'delivered') {
                $lockedOrder->recalculateTotals();
            }

            return null;
        });

        if ($errorMessage !== null) {
            return back()->with('error', $errorMessage);
        }

        return back()->with('success', 'Qty timbang aktual dan status pengiriman berhasil disimpan.');
    }

    /** @return array{draft: bool, version: int|null, internal: bool, order: SupplyOrder, showPrices: bool, printedAt: Carbon, ownerSignatureDataUri: string|null} */
    private function notaDocumentData(Request $request, SupplyOrder $supplyOrder): array
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->isCustomer()) {
            if ((int) $user->customer_id !== (int) $supplyOrder->customer_id) {
                abort(403, 'Akses Ditolak: Nota ini milik rumah sakit lain.');
            }

            $supplyOrder->loadMissing('customer:id,is_active');
            if (! ($supplyOrder->customer?->is_active ?? false)) {
                abort(403, 'Profil rumah sakit Anda sedang nonaktif.');
            }

            if ($request->routeIs('supply-orders.draft-nota-pdf')) {
                abort_unless($supplyOrder->hasDraftNota(), 404);
            } elseif ($supplyOrder->status !== 'delivered') {
                abort(403, 'Akses Ditolak: Nota pengiriman hanya tersedia untuk pesanan yang sudah terkirim.');
            }
        }

        $draft = $supplyOrder->hasDraftNota();
        if ((! $draft && $supplyOrder->status !== 'delivered') || empty($supplyOrder->nota_number)) {
            abort(404, 'Nota belum diterbitkan. Konfirmasi order terlebih dahulu.');
        }

        $supplyOrder->load(['customer', 'items.ingredient']);
        $version = $draft ? app(OrderRevisionService::class)->version($supplyOrder) : null;

        $showPrices = ! $user->isGudang();

        return [
            'draft' => $draft,
            'version' => $version,
            'internal' => ! $user->isCustomer(),
            'order' => $supplyOrder,
            'showPrices' => $showPrices,
            'ownerSignatureDataUri' => $showPrices && ! $draft ? app(OwnerSignatureService::class)->resolveDataUri() : null,
            'printedAt' => now(),
        ];
    }

    public function notaPdf(Request $request, SupplyOrder $supplyOrder): Response
    {
        $data = $this->notaDocumentData($request, $supplyOrder);
        $pdf = Pdf::loadView('pdf.ptmas-nota', $data)->setPaper('a4', 'portrait');

        $prefix = $data['draft'] ? "DRAF-v{$data['version']}-" : '';
        $filename = $prefix.$supplyOrder->nota_number.'.pdf';
        $response = $request->boolean('download')
            ? $pdf->download($filename)
            : $pdf->stream($filename);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function notaPrint(Request $request, SupplyOrder $supplyOrder): Response
    {
        $user = $request->user();
        $data = $this->notaDocumentData($request, $supplyOrder);
        $data['canPersistOwnerSig'] = ! $data['draft'] && $data['showPrices']
            && (method_exists($user, 'isSuperAdmin') ? $user->isSuperAdmin() : $user->isAdmin());
        $data['backUrl'] = $user->isCustomer()
            ? route('portal.orders.show', $supplyOrder)
            : route('supply-orders.show', $supplyOrder);

        return response()->view('reports.nota-print', $data)->header('Cache-Control', 'private, no-store');
    }

    public function updateBillingDispute(Request $request, SupplyOrder $supplyOrder): RedirectResponse
    {
        $validated = $request->validate([
            'billing_dispute_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $reason = isset($validated['billing_dispute_reason']) && trim((string) $validated['billing_dispute_reason']) !== ''
            ? trim((string) $validated['billing_dispute_reason'])
            : null;

        $errorMessage = DB::transaction(function () use ($supplyOrder, $reason): ?string {
            $lockedOrder = SupplyOrder::query()->lockForUpdate()->findOrFail($supplyOrder->id);

            if ($lockedOrder->status !== 'delivered') {
                return 'Penanda selisih tagihan hanya dapat diatur pada pesanan berstatus delivered.';
            }

            if ($lockedOrder->monthly_invoice_id !== null) {
                $invoice = MonthlyInvoice::query()->find($lockedOrder->monthly_invoice_id);
                if ($invoice?->isFinal()) {
                    return 'Pesanan sudah masuk invoice final sehingga penanda selisih tidak dapat diubah.';
                }
            }

            $lockedOrder->update(['billing_dispute_reason' => $reason]);

            return null;
        });

        if ($errorMessage !== null) {
            return back()->with('error', $errorMessage);
        }

        $label = $supplyOrder->nota_number ?: $supplyOrder->order_number;

        return back()->with(
            'success',
            $reason !== null
                ? "Nota {$label} ditandai masih berselisih dan ditahan dari penagihan."
                : "Penanda selisih pada Nota {$label} dihapus.",
        );
    }
}
