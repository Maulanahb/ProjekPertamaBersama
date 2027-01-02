<?php

namespace App\Http\Controllers;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\StoreMaterialReceiptRequest;
use App\Http\Requests\UpdateMaterialReceiptRequest;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\MaterialReceiptDetail;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderDetail;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\MaterialReceiptService;
use App\Services\PtMas\UnitNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class MaterialReceiptController extends Controller
{
    public function __construct(
        protected MaterialReceiptService $receiptService
    ) {}

    /**
     * Menampilkan daftar penerimaan bahan baku (PO & Penerimaan Langsung) beserta filter status dan pencarian.
     */
    public function index(Request $request): InertiaResponse
    {
        $rawStatus = $request->filled('status') ? trim((string) $request->string('status')) : 'all';
        $currentStatus = in_array($rawStatus, ['pending_confirmation', 'confirmed', 'rejected', 'all'], true)
            ? $rawStatus
            : 'all';

        $canViewPrices = (bool) $request->user()?->isSuperAdmin();

        $applySearchAndDate = function (Builder $q) use ($request, $canViewPrices): void {
            if ($request->filled('search')) {
                $search = trim((string) $request->input('search'));
                $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $isStandaloneKeyword = str_contains(mb_strtolower($search), 'langsung');
                $q->where(function (Builder $sub) use ($search, $like, $isStandaloneKeyword, $canViewPrices): void {
                    $sub->where('receipt_number', $like, "%{$search}%")
                        ->orWhere('po_number_snapshot', $like, "%{$search}%")
                        ->orWhere('supplier_name_snapshot', $like, "%{$search}%")
                        ->orWhereHas('purchaseOrder', function (Builder $poQuery) use ($search, $like): void {
                            $poQuery->where('order_number', $like, "%{$search}%")
                                ->orWhereHas('vendor', fn (Builder $vq): Builder => $vq->where('name', $like, "%{$search}%"));
                        })
                        ->orWhereHas('supplier', fn (Builder $sq): Builder => $sq->where('name', $like, "%{$search}%"))
                        ->orWhereHas('details', function (Builder $dq) use ($search, $like): void {
                            $dq->where('ingredient_name_snapshot', $like, "%{$search}%")
                                ->orWhereHas('ingredient', fn (Builder $iq): Builder => $iq->where('name', $like, "%{$search}%"));
                        });

                    if ($canViewPrices) {
                        $sub->orWhere('notes', $like, "%{$search}%");
                    }

                    if ($isStandaloneKeyword) {
                        $sub->orWhereNull('purchase_order_id');
                    }
                });
            }

            if ($request->filled('date')) {
                $q->whereDate('receipt_date', $request->input('date'));
            }
        };

        $rawCounts = MaterialReceipt::query()
            ->tap($applySearchAndDate)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pendingSet = array_map('strtolower', MaterialReceiptStatus::pendingValues());
        $confirmedSet = array_map('strtolower', MaterialReceiptStatus::confirmedValues());
        $rejectedSet = array_map('strtolower', MaterialReceiptStatus::rejectedValues());

        $statusCounts = [
            'pending_confirmation' => 0,
            'confirmed' => 0,
            'rejected' => 0,
            'all' => 0,
        ];

        foreach ($rawCounts as $statusKey => $count) {
            $qty = (int) $count;
            $statusCounts['all'] += $qty;
            $normalized = strtolower((string) $statusKey);

            if (in_array($normalized, $pendingSet, true)) {
                $statusCounts['pending_confirmation'] += $qty;
            } elseif (in_array($normalized, $confirmedSet, true)) {
                $statusCounts['confirmed'] += $qty;
            } elseif (in_array($normalized, $rejectedSet, true)) {
                $statusCounts['rejected'] += $qty;
            }
        }

        $query = MaterialReceipt::query()
            ->with([
                'purchaseOrder:id,order_number,vendor_id',
                'purchaseOrder.vendor:id,name',
                'supplier:id,name',
                'creator:id,name',
                'confirmer:id,name',
                'receiver:id,name',
                'details.ingredient:id,name,unit',
            ])
            ->tap($applySearchAndDate);

        if ($currentStatus === 'pending_confirmation') {
            $query->pendingConfirmation();
        } elseif ($currentStatus === 'confirmed') {
            $query->confirmed();
        } elseif ($currentStatus === 'rejected') {
            $query->rejected();
        }

        $requestedSort = $request->query('sort');
        $sort = in_array($requestedSort, ['receipt_date', 'receipt_number', 'status'], true) ? $requestedSort : '';
        $dir = $sort !== ''
            ? ($request->query('dir') === 'asc' ? 'asc' : 'desc')
            : (is_string($requestedSort) && strtolower($requestedSort) === 'asc' ? 'asc' : 'desc');

        if ($sort === '') {
            $pending = MaterialReceiptStatus::pendingValues();
            $placeholders = implode(',', array_fill(0, count($pending), '?'));
            $query->orderByRaw("CASE WHEN status IN ({$placeholders}) THEN 0 ELSE 1 END ASC", $pending);
        }

        $receipts = $query
            ->orderBy($sort ?: 'receipt_date', $dir)
            ->orderBy('id', $dir)
            ->paginate(10)
            ->withQueryString()
            ->through(fn (MaterialReceipt $receipt): array => [
                ...$this->receiptHeader($receipt),
                'ingredient_names' => $receipt->details->map(fn (MaterialReceiptDetail $detail): string => $detail->resolvedIngredientName())->all(),
                'good_quantity' => round($receipt->details->filter(fn (MaterialReceiptDetail $detail): bool => $detail->condition->isAccepted())->sum('quantity'), 3),
                'damaged_quantity' => round($receipt->details->reject(fn (MaterialReceiptDetail $detail): bool => $detail->condition->isAccepted())->sum('quantity'), 3),
            ]);

        $pendingPurchaseOrders = PurchaseOrder::query()
            ->with(['vendor:id,name', 'details', 'materialReceipts.details'])
            ->whereIn('status', [
                PurchaseOrderStatus::Ordered->value,
                PurchaseOrderStatus::PartiallyReceived->value,
            ])
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(function (PurchaseOrder $po): ?array {
                $progress = $po->receiptProgress();

                if ($progress['is_fully_received'] || $progress['total_remaining'] <= 0) {
                    return null;
                }

                return [
                    'id' => $po->id,
                    'order_number' => $po->order_number,
                    'order_date' => $po->order_date?->format('d/m/Y'),
                    'vendor_name' => $po->vendor?->name,
                    'status_label' => $po->status->label(),
                    'total_ordered' => $progress['total_ordered'],
                    'total_accepted' => $progress['total_accepted'],
                    'total_remaining' => $progress['total_remaining'],
                ];
            })
            ->filter()
            ->values();

        $canReusePagePending = $currentStatus === 'all'
            && $sort === ''
            && $receipts->currentPage() === 1
            && ! $request->filled('search')
            && ! $request->filled('date')
            && $statusCounts['pending_confirmation'] <= $receipts->perPage();

        if ($statusCounts['pending_confirmation'] === 0) {
            $pendingReceipts = [];
        } elseif ($canReusePagePending) {
            $pendingReceipts = collect($receipts->items())
                ->where('status', MaterialReceiptStatus::PendingConfirmation->value)
                ->values()
                ->all();
        } else {
            $pendingReceipts = MaterialReceipt::query()
                ->with([
                    'purchaseOrder:id,order_number,vendor_id',
                    'purchaseOrder.vendor:id,name',
                    'supplier:id,name',
                    'creator:id,name',
                    'confirmer:id,name',
                    'receiver:id,name',
                    'details.ingredient:id,name,unit',
                ])
                ->pendingConfirmation()
                ->orderByDesc('receipt_date')
                ->orderByDesc('id')
                ->limit(15)
                ->get()
                ->map(fn (MaterialReceipt $receipt): array => [
                    ...$this->receiptHeader($receipt),
                    'ingredient_names' => $receipt->details->map(fn (MaterialReceiptDetail $detail): string => $detail->resolvedIngredientName())->all(),
                    'good_quantity' => round($receipt->details->filter(fn (MaterialReceiptDetail $detail): bool => $detail->condition->isAccepted())->sum('quantity'), 3),
                    'damaged_quantity' => round($receipt->details->reject(fn (MaterialReceiptDetail $detail): bool => $detail->condition->isAccepted())->sum('quantity'), 3),
                ])
                ->values()
                ->all();
        }

        $flowContext = $this->extractFlowContext($request);
        [$backUrl, $backLabel] = $this->resolveBackContext($flowContext);

        return Inertia::render('MaterialReceipts/Index', [
            'receipts' => $receipts,
            'pendingReceipts' => $pendingReceipts,
            'pendingPurchaseOrders' => $pendingPurchaseOrders,
            'flowContext' => $flowContext,
            'backUrl' => $flowContext !== [] ? $backUrl : null,
            'backLabel' => $flowContext !== [] ? $backLabel : null,
            'filters' => [
                'search' => $request->string('search')->trim()->toString(),
                'date' => $request->string('date')->toString(),
                'status' => $currentStatus,
                'sort' => $sort,
                'dir' => $dir,
            ],
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Tambahkan vendor aktif dari formulir pembelian.
     */
    public function storeVendor(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255', 'unique:vendors,name']]);
        $vendor = Supplier::create([...$data, 'is_active' => true]);

        return response()->json($vendor->only(['id', 'name']), 201);
    }

    public function create(Request $request): InertiaResponse
    {

        $owner = $request->user()->isSuperAdmin();
        abort_if(! $owner && $request->filled('purchase_order_id'), 403);
        $shoppingItems = [];
        if ($request->filled('shopping') && ! $request->integer('purchase_order_id')) {
            $request->validate(['shopping' => ['string', 'max:16000', 'regex:/^\d+(,\d+)*$/D']]);
            $items = SupplyOrderItem::query()
                ->whereIn('supply_order_id', explode(',', $request->input('shopping')))
                ->whereIn('supply_order_id', DB::table('supply_orders')->select('id')->whereIn('status', ['confirmed', 'preparing']))
                ->with('ingredient:id,unit,is_active')
                ->orderBy('id')->get();
            foreach ($items as $item) {
                $ingredient = $item->ingredient;
                $remaining = round((float) $item->quantity - (float) $item->reserved_quantity, 3);
                if (! $ingredient?->is_active || $remaining <= 0 || UnitNormalizer::normalize($item->unit) !== UnitNormalizer::normalize($ingredient->unit)) {
                    continue;
                }
                $shoppingItems[$ingredient->id] ??= [
                    'ingredient_id' => (string) $ingredient->id,
                    'unit' => $ingredient->unit,
                    'bought' => 0,
                    'unit_price' => '',
                ];
                $shoppingItems[$ingredient->id]['bought'] = round($shoppingItems[$ingredient->id]['bought'] + $remaining, 3);
            }
        }

        $flowContext = $this->extractFlowContext($request);
        [$backUrl, $backLabel] = $this->resolveBackContext($flowContext);
        $selectedPoId = $request->integer('purchase_order_id') ?: null;
        [$initialItems, $focusOrderContext] = $shoppingItems === []
            ? $this->resolveShoppingFocusPrefill($flowContext, $selectedPoId)
            : [[], null];

        return Inertia::render('MaterialReceipts/Create', [
            'shoppingItems' => array_values($shoppingItems),
            ...$this->formOptions($owner),
            'selectedPoId' => $selectedPoId,
            'initialItems' => $initialItems,
            'focusOrderContext' => $focusOrderContext,
            'today' => now()->format('Y-m-d'),
            'flowContext' => $flowContext,
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
        ]);
    }

    /**
     * Siapkan baris bahan yang masih perlu dibeli untuk satu pesanan aktif dari konteks Belanja.
     * Hanya untuk form baru tanpa PO vendor; tidak mengasumsikan jumlah beli, jumlah baik, atau harga.
     *
     * @param  array<string, int|string>  $flowContext
     * @return array{
     *     0: list<array<string, mixed>>,
     *     1: ?array{
     *         order_id: int,
     *         order_number: string,
     *         external_po_number: ?string,
     *         customer_name: ?string,
     *         delivery_date: string,
     *         lines_count: int,
     *         skipped_names: list<string>,
     *         remaining_by_ingredient: array<string, array{need: float, reserved: float, remaining: float, unit: string}>
     *     }
     * }
     */
    private function resolveShoppingFocusPrefill(array $flowContext, ?int $selectedPoId): array
    {
        if ($selectedPoId !== null || ($flowContext['from'] ?? '') !== 'shopping-list' || empty($flowContext['sl_focus_order'])) {
            return [[], null];
        }

        $order = SupplyOrder::query()
            ->with(['customer:id,name', 'items.ingredient:id,name,unit,is_active'])
            ->whereKey((int) $flowContext['sl_focus_order'])
            ->whereIn('status', ['confirmed', 'preparing'])
            ->first();

        if (! $order instanceof SupplyOrder) {
            return [[], null];
        }

        if (! empty($flowContext['sl_focus_intake']) && (int) $order->intake_id !== (int) $flowContext['sl_focus_intake']) {
            return [[], null];
        }

        $orderDate = $order->delivery_date->toDateString();
        if (! empty($flowContext['sl_overdue'])) {
            if ($orderDate >= today()->toDateString()) {
                return [[], null];
            }
        } elseif (empty($flowContext['sl_all']) && ! empty($flowContext['sl_from']) && ! empty($flowContext['sl_to'])) {
            if ($orderDate < (string) $flowContext['sl_from'] || $orderDate > (string) $flowContext['sl_to']) {
                return [[], null];
            }
        }

        $grouped = [];
        $skippedNames = [];

        foreach ($order->items as $item) {
            $needMilli = (int) round(((float) $item->quantity) * 1000);
            $reservedMilli = (int) round(((float) $item->reserved_quantity) * 1000);
            $remainingMilli = max(0, $needMilli - $reservedMilli);

            $ingredient = $item->ingredient;
            $normalizedItemUnit = UnitNormalizer::normalize((string) $item->unit);
            $compatible = $ingredient !== null
                && $ingredient->is_active
                && trim((string) $item->unit) !== ''
                && trim((string) $ingredient->unit) !== ''
                && $normalizedItemUnit === UnitNormalizer::normalize((string) $ingredient->unit);

            if (! $compatible || $item->ingredient_id === null) {
                if ($remainingMilli > 0) {
                    $skippedNames[] = (string) ($ingredient?->name ?? $item->raw_item_name);
                }

                continue;
            }

            $key = $item->ingredient_id.'|'.$normalizedItemUnit;
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'ingredient_id' => (int) $item->ingredient_id,
                    'unit' => (string) $ingredient->unit,
                    'need_milli' => 0,
                    'reserved_milli' => 0,
                    'remaining_milli' => 0,
                ];
            }
            $grouped[$key]['need_milli'] += $needMilli;
            $grouped[$key]['reserved_milli'] += $reservedMilli;
            $grouped[$key]['remaining_milli'] += $remainingMilli;
        }

        $prefillItems = [];
        $remainingByIngredient = [];
        foreach ($grouped as $group) {
            if ($group['remaining_milli'] === 0) {
                continue;
            }

            $ingredientKey = (string) $group['ingredient_id'];
            $prefillItems[] = [
                'ingredient_id' => $ingredientKey,
                'bought' => '',
                'good_quantity' => '',
                'damaged_quantity' => '',
                'damaged_condition' => MaterialCondition::Rusak->value,
                'unit' => $group['unit'],
                'unit_price' => '',
                'notes' => '',
            ];
            $remainingByIngredient[$ingredientKey] = [
                'need' => $group['need_milli'] / 1000,
                'reserved' => $group['reserved_milli'] / 1000,
                'remaining' => $group['remaining_milli'] / 1000,
                'unit' => $group['unit'],
            ];
        }

        return [
            $prefillItems,
            [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'external_po_number' => $order->external_po_number,
                'customer_name' => $order->customer?->name,
                'delivery_date' => $orderDate,
                'lines_count' => count($prefillItems),
                'skipped_names' => array_values(array_unique($skippedNames)),
                'remaining_by_ingredient' => $remainingByIngredient,
            ],
        ];
    }

    /** @param array<string, mixed> $data */
    private function manualFingerprint(array $data): string
    {
        $rows = [];
        foreach ($data['items'] as $row) {
            $rows[] = [(int) $row['ingredient_id'], strtolower(trim($row['unit'] ?? '')),
                (float) ($row['bought'] ?? $row['quantity'] ?? (($row['good_quantity'] ?? 0) + ($row['damaged_quantity'] ?? 0))),
                (float) ($row['unit_price'] ?? 0)];
        }
        sort($rows);

        return hash('sha256', json_encode([$data['purchase_date'] ?? $data['receipt_date'],
            (int) ($data['supplier_id'] ?? 0), strtolower(trim($data['shop'] ?? '')), $rows], JSON_THROW_ON_ERROR));
    }

    public function store(StoreMaterialReceiptRequest $request): RedirectResponse
    {

        $data = $request->validated();
        $file = $request->file('evidence');
        $key = isset($data['submission_id']) ? hash('sha256', $request->user()->id.'|'.$data['submission_id']) : null;
        $fingerprint = $file ? hash_file('sha256', $file->getPathname()) : $this->manualFingerprint($data);
        $data['submission_key'] = $key;
        $data['receipt_fingerprint'] = ! $file && $key && $request->boolean('separate_purchase') ? null : $fingerprint;

        $confirmImmediately = $request->boolean('confirm_immediately') && (bool) $request->user()?->canAccessWarehouse();

        try {
            $receipt = DB::transaction(function () use ($data, $request, $confirmImmediately): MaterialReceipt {
                $draft = $this->receiptService->createDraft($data, $request->user());
                if ($confirmImmediately) {
                    return $this->receiptService->confirmReceipt(
                        $draft,
                        $request->user(),
                        'Konfirmasi langsung saat pencatatan penerimaan.',
                    );
                }

                return $draft;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($key && MaterialReceipt::withTrashed()->where('submission_key', $key)->exists()) {
                throw ValidationException::withMessages(['submission_id' => 'Formulir ini sudah disimpan. Periksa daftar penerimaan.']);
            }
            $existing = MaterialReceipt::withTrashed()->where('receipt_fingerprint', $fingerprint)->first();
            if (! $existing) {
                throw $exception;
            }
            $message = "Periksa penerimaan {$existing->receipt_number}.";
            throw ValidationException::withMessages($file
                ? ['evidence' => "Berkas nota ini sudah tercatat. $message"]
                : ['separate_purchase' => "Rincian pembelian sama. $message"]);
        }

        $flowContext = $this->extractFlowContext($request);
        $message = $confirmImmediately
            ? "Penerimaan bahan {$receipt->receipt_number} berhasil disimpan dan langsung dikonfirmasi. Stok bahan kondisi Baik telah bertambah ke Kartu Stok."
            : "Draft penerimaan bahan {$receipt->receipt_number} berhasil disimpan dengan status Menunggu Konfirmasi Gudang. Stok belum bertambah sampai dikonfirmasi oleh Gudang.";

        return redirect()
            ->route('material-receipts.show', ['materialReceipt' => $receipt, ...$flowContext])
            ->with('success', $message);
    }

    /**
     * Menampilkan formulir edit draft penerimaan bahan yang belum dikonfirmasi (khusus Admin).
     */
    public function edit(Request $request, MaterialReceipt $materialReceipt): InertiaResponse
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Super Admin yang dapat mengedit draft Penerimaan Bahan.');
        }

        if (! $materialReceipt->isPendingConfirmation()) {
            abort(403, 'Penerimaan bahan ini sudah '.$materialReceipt->resolvedStatus()->shortLabel().' dan terkunci sehingga tidak dapat diedit.');
        }

        $materialReceipt->load('details');
        $flowContext = $this->extractFlowContext($request);

        return Inertia::render('MaterialReceipts/Edit', [
            ...$this->formOptions(),
            'flowContext' => $flowContext,
            'backUrl' => route('material-receipts.show', ['materialReceipt' => $materialReceipt, ...$flowContext]),
            'backLabel' => 'Kembali ke Penerimaan',
            'receipt' => [
                'id' => $materialReceipt->id,
                'receipt_number' => $materialReceipt->receipt_number,
                'purchase_order_id' => $materialReceipt->purchase_order_id,
                'supplier_id' => $materialReceipt->supplier_id,
                'shop' => $materialReceipt->supplier_id ? null : $materialReceipt->supplier_name_snapshot,
                'purchase_review' => $materialReceipt->purchase_review,
                'purchase_date' => $materialReceipt->purchase_date?->format('Y-m-d'),
                'receipt_date' => $materialReceipt->receipt_date?->format('Y-m-d'),
                'notes' => $materialReceipt->notes,
            ],
            'initialItems' => $this->mapDetailsToFormItems($materialReceipt),
        ]);
    }

    /**
     * Menyimpan perubahan draft penerimaan bahan (khusus Admin, hanya saat Menunggu Konfirmasi).
     */
    public function update(UpdateMaterialReceiptRequest $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Super Admin yang dapat mengubah draft Penerimaan Bahan.');
        }

        if (! $materialReceipt->isPendingConfirmation()) {
            abort(403, 'Penerimaan bahan ini sudah '.$materialReceipt->resolvedStatus()->shortLabel().' dan terkunci sehingga tidak dapat diubah.');
        }

        $updated = $this->receiptService->updateDraft($materialReceipt, $request->validated(), $request->user());
        $flowContext = $this->extractFlowContext($request);

        return redirect()
            ->route('material-receipts.show', ['materialReceipt' => $updated, ...$flowContext])
            ->with('success', "Draft penerimaan bahan {$updated->receipt_number} berhasil diperbarui dan menunggu konfirmasi Gudang.");
    }

    /**
     * Membatalkan draft penerimaan bahan yang belum dikonfirmasi (khusus Admin).
     */
    public function cancel(Request $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->isSuperAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Super Admin yang dapat membatalkan draft Penerimaan Bahan.');
        }

        if (! $materialReceipt->isPendingConfirmation()) {
            abort(403, 'Penerimaan bahan yang sudah diproses gudang tidak dapat dibatalkan.');
        }

        $validated = $request->validate([
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $this->receiptService->cancelDraft(
            $materialReceipt,
            $request->user(),
            $validated['cancellation_reason'] ?? null
        );
        $flowContext = $this->extractFlowContext($request);

        return redirect()
            ->route('material-receipts.show', ['materialReceipt' => $materialReceipt, ...$flowContext])
            ->with('status', "Draft penerimaan {$materialReceipt->receipt_number} telah dibatalkan. Stok gudang tidak berubah.");
    }

    /**
     * Menampilkan detail penerimaan bahan, audit trail, dan aksi konfirmasi/penolakan.
     */
    public function show(Request $request, MaterialReceipt $materialReceipt): InertiaResponse
    {
        $user = $request->user();
        $isSuperAdmin = (bool) $user?->isSuperAdmin();
        $canViewPrices = $isSuperAdmin
            || ((bool) $user?->isGudang()
                && $materialReceipt->purchase_order_id === null
                && (int) $materialReceipt->created_by === (int) $user->id);
        $canViewEvidence = $isSuperAdmin
            || ((bool) $user?->isGudang() && $materialReceipt->purchase_order_id === null);

        $materialReceipt->load([
            'purchaseOrder.vendor',
            'supplier',
            'creator',
            'confirmer',
            'rejecter',
            'canceller',
            'receiver',
            'details.ingredient',
        ]);

        $ingredientNamesById = $materialReceipt->details
            ->mapWithKeys(static fn (MaterialReceiptDetail $detail): array => [(int) $detail->ingredient_id => $detail->resolvedIngredientName()]);

        $purchaseReview = null;
        if ($canViewPrices && is_array($materialReceipt->purchase_review)) {
            $review = $materialReceipt->purchase_review;
            if (isset($review['rows']) && is_array($review['rows'])) {
                $review['rows'] = array_map(static function (array $row) use ($ingredientNamesById): array {
                    $ingId = isset($row['ingredient_id']) ? (int) $row['ingredient_id'] : null;

                    return [
                        ...$row,
                        'ingredient_name' => $ingId !== null ? ($ingredientNamesById[$ingId] ?? null) : null,
                    ];
                }, $review['rows']);
            }
            $purchaseReview = $review;
        }

        $allocations = DB::table('receipt_allocations as a')
            ->join('material_receipt_details as d', 'a.material_receipt_detail_id', '=', 'd.id')
            ->join('supply_order_items as i', 'i.id', '=', 'a.supply_order_item_id')
            ->join('supply_orders as o', 'o.id', '=', 'i.supply_order_id')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->where('d.material_receipt_id', $materialReceipt->id)
            ->get([
                'd.id as detail_id',
                'd.ingredient_name_snapshot as name',
                'd.unit',
                'a.quantity',
                'o.id as order_id',
                'o.order_number',
                'o.status as order_status',
                'o.delivery_date as order_delivery_date',
                'o.nota_category',
                'c.name as customer_name',
            ]);

        $flowContext = $this->extractFlowContext($request);
        [$backUrl, $backLabel] = $this->resolveBackContext($flowContext);
        $nextActions = $this->buildShowNextActions($materialReceipt, $allocations, $flowContext);

        return Inertia::render('MaterialReceipts/Show', [
            'canViewPrices' => $canViewPrices,
            'evidenceId' => $canViewEvidence ? DB::table('operational_evidence')->where('kind', 'receipt')->where('record_id', $materialReceipt->id)->value('id') : null,
            'purchaseReview' => $purchaseReview,
            'allocations' => $allocations,
            'flowContext' => $flowContext,
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
            'nextActions' => $nextActions,
            'receipt' => [
                ...$this->receiptHeader($materialReceipt),
                'notes' => $canViewPrices ? $materialReceipt->notes : null,
                'confirmation_notes' => $materialReceipt->confirmation_notes,
                'cancellation_reason' => $materialReceipt->cancellation_reason,
                'confirmed_at' => $materialReceipt->confirmed_at?->locale('id')->translatedFormat('d M Y H:i'),
                'rejected_at' => $materialReceipt->rejected_at?->locale('id')->translatedFormat('d M Y H:i'),
                'cancelled_at' => $materialReceipt->cancelled_at?->locale('id')->translatedFormat('d M Y H:i'),
                'rejecter_name' => $materialReceipt->rejecter?->name,
                'canceller_name' => $materialReceipt->canceller?->name,
                'receiver_name' => $materialReceipt->receiver?->name,
                'details' => $materialReceipt->details->map(static function (MaterialReceiptDetail $detail) use ($canViewPrices): array {
                    $row = [
                        'id' => $detail->id,
                        'ingredient_name' => $detail->resolvedIngredientName(),
                        'quantity' => (float) $detail->quantity,
                        'unit' => $detail->unit,
                        'condition_label' => $detail->condition->label(),
                        'accepted' => $detail->condition->isAccepted(),
                        'notes' => $canViewPrices ? $detail->notes : null,
                    ];

                    if ($canViewPrices) {
                        $row['unit_price'] = $detail->unit_price !== null ? (float) $detail->unit_price : null;
                    }

                    return $row;
                })->all(),
            ],
        ]);
    }

    /**
     * @return array{id: int, receipt_number: string, purchase_date: ?string, receipt_date: ?string, status: string, status_label: string, status_short_label: string, status_variant: string, purchase_order_id: ?int, po_number: ?string, supplier_name: ?string, creator_name: ?string, confirmer_name: ?string, rejection_reason: ?string}
     */
    private function receiptHeader(MaterialReceipt $receipt): array
    {
        $status = $receipt->resolvedStatus();

        return [
            'id' => $receipt->id,
            'receipt_number' => $receipt->receipt_number,
            'purchase_date' => $receipt->purchase_date?->locale('id')->translatedFormat('d F Y'),
            'receipt_date' => $receipt->receipt_date?->locale('id')->translatedFormat('d F Y'),
            'status' => $status->value,
            'status_label' => $status->label(),
            'status_short_label' => $status->shortLabel(),
            'status_variant' => $status->badgeVariant(),
            'purchase_order_id' => $receipt->purchaseOrder?->id,
            'po_number' => $receipt->resolvedPoNumber(),
            'supplier_name' => $receipt->resolvedSupplierName(),
            'creator_name' => $receipt->creator?->name ?? $receipt->receiver?->name,
            'confirmer_name' => $receipt->confirmer?->name,
            'rejection_reason' => $receipt->rejection_reason,
        ];
    }

    /**
     * Konfirmasi penerimaan bahan oleh Admin atau Gudang -> menambah stok layak & mencatat Kartu Stok.
     */
    public function confirm(Request $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->canAccessWarehouse()) {
            abort(403, 'Akses Ditolak: Hanya Super Admin atau petugas Gudang yang berhak mengonfirmasi penerimaan bahan.');
        }

        $validated = $request->validate([
            'confirmation_notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'confirmation_notes.max' => 'Catatan konfirmasi maksimal 1.000 karakter.',
        ]);

        $confirmed = $this->receiptService->confirmReceipt(
            $materialReceipt,
            $request->user(),
            $validated['confirmation_notes'] ?? null
        );
        $flowContext = $this->extractFlowContext($request);

        return redirect()
            ->route('material-receipts.show', ['materialReceipt' => $confirmed, ...$flowContext])
            ->with('success', "Penerimaan bahan {$confirmed->receipt_number} berhasil dikonfirmasi. Stok bahan kondisi Baik telah bertambah ke Kartu Stok.");
    }

    /**
     * Penolakan penerimaan bahan oleh Admin atau Gudang dengan alasan wajib tanpa menambah stok.
     */
    public function reject(Request $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->canAccessWarehouse()) {
            abort(403, 'Akses Ditolak: Hanya Super Admin atau petugas Gudang yang berhak menolak penerimaan bahan.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter agar jelas bagi Admin.',
            'rejection_reason.max' => 'Alasan penolakan maksimal 1.000 karakter.',
        ]);

        $rejected = $this->receiptService->rejectReceipt(
            $materialReceipt,
            $request->user(),
            (string) $validated['rejection_reason']
        );
        $flowContext = $this->extractFlowContext($request);

        return redirect()
            ->route('material-receipts.show', ['materialReceipt' => $rejected, ...$flowContext])
            ->with('status', "Penerimaan bahan {$rejected->receipt_number} telah ditolak. Stok gudang tidak berubah.");
    }

    /**
     * Ekstrak konteks alur internal yang diizinkan untuk propagasi antar link, form, dan redirect (tanpa open redirect/lintas peran).
     *
     * @return array<string, int|string>
     */
    private function extractFlowContext(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $isSuperAdmin = (bool) $user?->isSuperAdmin();
        $from = trim((string) $request->query('from', ''));
        $allowedFrom = ['shopping-list', 'purchase-order', 'gudang-dashboard', 'material-receipts', 'stock-cards'];

        if (! in_array($from, $allowedFrom, true)) {
            return [];
        }

        if ($from === 'purchase-order' && ! $isSuperAdmin) {
            return [];
        }

        $context = ['from' => $from];

        if ($from === 'shopping-list') {
            if ($request->boolean('sl_overdue')) {
                $context['sl_overdue'] = 1;
            } elseif ($request->boolean('sl_all')) {
                $context['sl_all'] = 1;
            } else {
                $slFrom = trim((string) $request->query('sl_from', ''));
                $slTo = trim((string) $request->query('sl_to', ''));
                if ($this->isIsoDate($slFrom) && $this->isIsoDate($slTo) && $slFrom <= $slTo) {
                    $context['sl_from'] = $slFrom;
                    $context['sl_to'] = $slTo;
                }
            }

            $slSearch = trim((string) $request->query('sl_search', ''));
            if ($slSearch !== '') {
                $context['sl_search'] = mb_substr($slSearch, 0, 120);
            }

            $slFocusOrder = $request->integer('sl_focus_order');
            if ($slFocusOrder > 0) {
                $context['sl_focus_order'] = $slFocusOrder;
            }

            $slFocusIntake = $request->integer('sl_focus_intake');
            if ($slFocusIntake > 0) {
                $context['sl_focus_intake'] = $slFocusIntake;
            }

            return $context;
        }

        if ($from === 'purchase-order') {
            $poId = $request->integer('po_id') ?: $request->integer('purchase_order_id');
            if ($poId > 0 && PurchaseOrder::query()->whereKey($poId)->exists()) {
                $context['po_id'] = $poId;

                return $context;
            }

            return [];
        }

        if ($from === 'material-receipts') {
            $mrStatus = trim((string) $request->query('mr_status', ''));
            if (in_array($mrStatus, ['all', 'pending_confirmation', 'confirmed', 'rejected'], true)) {
                $context['mr_status'] = $mrStatus;
            }
            $mrSearch = trim((string) $request->query('mr_search', ''));
            if ($mrSearch !== '') {
                $context['mr_search'] = mb_substr($mrSearch, 0, 120);
            }
            $mrDate = trim((string) $request->query('mr_date', ''));
            if ($this->isIsoDate($mrDate)) {
                $context['mr_date'] = $mrDate;
            }
            $mrSort = trim((string) $request->query('mr_sort', ''));
            if (in_array($mrSort, ['receipt_date', 'receipt_number', 'status', 'asc', 'desc'], true)) {
                $context['mr_sort'] = $mrSort;
            }
            $mrDir = strtolower(trim((string) $request->query('mr_dir', '')));
            if (in_array($mrDir, ['asc', 'desc'], true)) {
                $context['mr_dir'] = $mrDir;
            }
            $mrPage = $request->integer('mr_page');
            if ($mrPage > 1) {
                $context['mr_page'] = $mrPage;
            }

            return $context;
        }

        if ($from === 'stock-cards') {
            $scIngredient = $request->integer('sc_ingredient_id');
            if ($scIngredient > 0) {
                $context['sc_ingredient_id'] = $scIngredient;
            }
            $scType = trim((string) $request->query('sc_type', ''));
            if (in_array($scType, ['in', 'out', 'adjustment'], true)) {
                $context['sc_type'] = $scType;
            }
            $scFrom = trim((string) $request->query('sc_from_date', ''));
            if ($this->isIsoDate($scFrom)) {
                $context['sc_from_date'] = $scFrom;
            }
            $scTo = trim((string) $request->query('sc_to_date', ''));
            if ($this->isIsoDate($scTo)) {
                $context['sc_to_date'] = $scTo;
            }

            return $context;
        }

        return $context;
    }

    /**
     * @param  array<string, int|string>  $flowContext
     * @return array{0: string, 1: string}
     */
    private function resolveBackContext(array $flowContext): array
    {
        $from = (string) ($flowContext['from'] ?? '');

        if ($from === 'shopping-list') {
            return [$this->shoppingListUrlFromContext($flowContext), 'Kembali ke Belanja'];
        }

        if ($from === 'purchase-order' && isset($flowContext['po_id'])) {
            return [route('purchase-orders.show', (int) $flowContext['po_id']), 'Kembali ke PO Vendor'];
        }

        if ($from === 'gudang-dashboard') {
            return [route('gudang.dashboard'), 'Kembali ke Beranda Gudang'];
        }

        if ($from === 'stock-cards') {
            $params = array_filter([
                'ingredient_id' => $flowContext['sc_ingredient_id'] ?? null,
                'transaction_type' => $flowContext['sc_type'] ?? null,
                'from_date' => $flowContext['sc_from_date'] ?? null,
                'to_date' => $flowContext['sc_to_date'] ?? null,
            ], static fn (mixed $v): bool => $v !== null && $v !== '');

            return [route('stock-cards.index', $params), 'Kembali ke Kartu Stok'];
        }

        if ($from === 'material-receipts') {
            $params = array_filter([
                'status' => $flowContext['mr_status'] ?? null,
                'search' => $flowContext['mr_search'] ?? null,
                'date' => $flowContext['mr_date'] ?? null,
                'sort' => $flowContext['mr_sort'] ?? null,
                'dir' => $flowContext['mr_dir'] ?? null,
                'page' => $flowContext['mr_page'] ?? null,
            ], static fn (mixed $v): bool => $v !== null && $v !== '');

            return [route('material-receipts.index', $params), 'Kembali ke Daftar'];
        }

        return [route('material-receipts.index'), 'Kembali ke Daftar'];
    }

    /**
     * @param  array<string, int|string>  $flowContext
     */
    private function shoppingListUrlFromContext(array $flowContext): string
    {
        $params = [];
        if (! empty($flowContext['sl_overdue'])) {
            $params['overdue'] = 1;
        } elseif (! empty($flowContext['sl_all'])) {
            $params['all'] = 1;
        } elseif (! empty($flowContext['sl_from']) && ! empty($flowContext['sl_to'])) {
            $params['from'] = (string) $flowContext['sl_from'];
            $params['to'] = (string) $flowContext['sl_to'];
        }
        if (! empty($flowContext['sl_search'])) {
            $params['search'] = (string) $flowContext['sl_search'];
        }
        if (! empty($flowContext['sl_focus_order'])) {
            $params['focus_order'] = (int) $flowContext['sl_focus_order'];
        }
        if (! empty($flowContext['sl_focus_intake'])) {
            $params['focus_intake'] = (int) $flowContext['sl_focus_intake'];
        }

        return route('shopping-list.index', $params);
    }

    /**
     * @param  Collection<int, object>  $allocations
     * @param  array<string, int|string>  $flowContext
     * @return array{
     *     shopping_list_url: string,
     *     stock_cards_url: string,
     *     related_order: ?array{id: int, order_number: string, customer_name: ?string, url: string},
     *     unallocated_good_qty: float
     * }
     */
    private function buildShowNextActions(MaterialReceipt $receipt, Collection $allocations, array $flowContext): array
    {
        $acceptedDetails = $receipt->details->filter(static fn (MaterialReceiptDetail $detail): bool => $detail->condition->isAccepted());
        $totalGoodQty = (float) $acceptedDetails->sum('quantity');
        $totalAllocatedQty = (float) $allocations->sum('quantity');
        $unallocatedGoodQty = max(0.0, round($totalGoodQty - $totalAllocatedQty, 3));

        // Hanya tautkan pesanan bila benar-benar ada kaitan nyata (dari alokasi DB atau konteks Belanja pesanan tertentu).
        $relatedOrder = null;
        $activeAllocatedOrders = $allocations
            ->filter(static fn (object $row): bool => in_array((string) ($row->order_status ?? ''), ['confirmed', 'preparing'], true))
            ->unique('order_id')
            ->values();

        if ($activeAllocatedOrders->count() === 1) {
            $only = $activeAllocatedOrders->first();
            $relatedOrder = [
                'id' => (int) $only->order_id,
                'order_number' => (string) $only->order_number,
                'customer_name' => $only->customer_name !== null ? (string) $only->customer_name : null,
                'url' => route('supply-orders.show', [
                    'supplyOrder' => (int) $only->order_id,
                    'from' => 'material-receipt',
                    'receipt_id' => $receipt->id,
                ]),
            ];
        } elseif (($flowContext['from'] ?? '') === 'shopping-list' && ! empty($flowContext['sl_focus_order'])) {
            $order = SupplyOrder::query()
                ->with('customer:id,name')
                ->whereKey((int) $flowContext['sl_focus_order'])
                ->whereIn('status', ['confirmed', 'preparing'])
                ->first(['id', 'order_number', 'customer_id', 'delivery_date']);
            if ($order instanceof SupplyOrder) {
                $relatedOrder = [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer?->name,
                    'url' => route('supply-orders.show', [
                        'supplyOrder' => $order->id,
                        'from' => 'material-receipt',
                        'receipt_id' => $receipt->id,
                    ]),
                ];
            }
        }

        if (($flowContext['from'] ?? '') === 'shopping-list') {
            $shoppingListUrl = $this->shoppingListUrlFromContext($flowContext);
        } elseif ($activeAllocatedOrders->count() === 1) {
            $only = $activeAllocatedOrders->first();
            $deliveryDate = substr((string) ($only->order_delivery_date ?? ''), 0, 10);
            $slParams = [];
            if ($this->isIsoDate($deliveryDate)) {
                $slParams['from'] = $deliveryDate;
                $slParams['to'] = $deliveryDate;
            }
            $slParams['focus_order'] = (int) $only->order_id;
            $shoppingListUrl = route('shopping-list.index', $slParams);
        } else {
            $shoppingListUrl = route('shopping-list.index');
        }

        $stockParams = [
            'transaction_type' => 'in',
            'from' => 'material-receipt',
            'receipt_id' => $receipt->id,
        ];
        if ($receipt->receipt_date !== null) {
            $receiptDate = $receipt->receipt_date->toDateString();
            $stockParams['from_date'] = $receiptDate;
            $stockParams['to_date'] = $receiptDate;
        }
        $acceptedIngredientIds = $acceptedDetails->pluck('ingredient_id')->filter()->unique()->values();
        if ($acceptedIngredientIds->count() === 1) {
            $stockParams['ingredient_id'] = (int) $acceptedIngredientIds->first();
        }
        if ($relatedOrder !== null) {
            $stockParams['order_id'] = $relatedOrder['id'];
        }

        return [
            'shopping_list_url' => $shoppingListUrl,
            'stock_cards_url' => route('stock-cards.index', $stockParams),
            'related_order' => $relatedOrder,
            'unallocated_good_qty' => $unallocatedGoodQty,
        ];
    }

    private function isIsoDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year);
    }

    /**
     * @return array{
     *     purchaseOrders: list<array<string, mixed>>,
     *     suppliers: list<array{id: int, name: string}>,
     *     activeIngredients: list<array{id: int, name: string, unit: string, standard_price?: string}>,
     *     conditions: list<array{value: string, label: string}>
     * }
     */
    public function formOptions(bool $owner = true): array
    {
        $purchaseOrders = PurchaseOrder::query()
            ->when(! $owner, fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
            ->with(['vendor', 'details.ingredient', 'materialReceipts.details'])
            ->whereIn('status', [
                PurchaseOrderStatus::Ordered,
                PurchaseOrderStatus::PartiallyReceived,
                PurchaseOrderStatus::Draft,
            ])
            ->orderByDesc('order_date')
            ->get();

        $suppliers = Supplier::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name']);

        $activeIngredients = Ingredient::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'standard_price']);

        return [
            'purchaseOrders' => $purchaseOrders->map(function (PurchaseOrder $po): array {
                $progress = $po->receiptProgress();

                return [
                    'id' => $po->id,
                    'order_number' => $po->order_number,
                    'order_date' => $po->order_date?->format('Y-m-d'),
                    'vendor_id' => $po->vendor_id,
                    'vendor_name' => $po->vendor?->name,
                    'status_label' => $po->status->label(),
                    'items' => $po->details->map(fn (PurchaseOrderDetail $detail): array => [
                        'ingredient_id' => (string) $detail->ingredient_id,
                        'good_quantity' => $progress['items'][$detail->ingredient_id]['remaining'] ?? (float) $detail->quantity,
                        'damaged_quantity' => 0,
                        'damaged_condition' => MaterialCondition::Rusak->value,
                        'unit' => $detail->unit ?? $detail->ingredient?->unit ?? '',
                        'unit_price' => $detail->price !== null ? (string) (float) $detail->price : '',
                        'notes' => '',
                    ])->all(),
                ];
            })->all(),
            'suppliers' => $suppliers->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
            ])->all(),
            'activeIngredients' => $activeIngredients->map(fn (Ingredient $ingredient): array => [
                'id' => $ingredient->id,
                'name' => $ingredient->name,
                'unit' => $ingredient->unit,
                ...($owner ? ['standard_price' => (float) $ingredient->standard_price > 0 ? (string) (float) $ingredient->standard_price : ''] : []),
            ])->all(),
            'conditions' => collect(MaterialCondition::cases())
                ->reject(fn (MaterialCondition $condition): bool => $condition->isAccepted())
                ->map(fn (MaterialCondition $condition): array => ['value' => $condition->value, 'label' => $condition->label()])
                ->values()->all(),
        ];
    }

    /**
     * Ringkasan riwayat pembelian terbaru untuk tab "Untuk Persediaan" di Belanja & Packing.
     * Gudang bebas harga beli/catatan internal finansial.
     *
     * @return list<array<string, mixed>>
     */
    public function recentReceiptsForShoppingList(bool $canViewPrices): array
    {
        return MaterialReceipt::query()
            ->with([
                'purchaseOrder:id,order_number,vendor_id',
                'purchaseOrder.vendor:id,name',
                'supplier:id,name',
                'creator:id,name',
                'confirmer:id,name',
                'receiver:id,name',
                'details.ingredient:id,name,unit',
            ])
            ->orderByDesc('receipt_date')
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(function (MaterialReceipt $receipt) use ($canViewPrices): array {
                $row = [
                    ...$this->receiptHeader($receipt),
                    'ingredient_names' => $receipt->details->map(static fn (MaterialReceiptDetail $detail): string => $detail->resolvedIngredientName())->all(),
                    'good_quantity' => round($receipt->details->filter(static fn (MaterialReceiptDetail $detail): bool => $detail->condition->isAccepted())->sum('quantity'), 3),
                    'damaged_quantity' => round($receipt->details->reject(static fn (MaterialReceiptDetail $detail): bool => $detail->condition->isAccepted())->sum('quantity'), 3),
                ];

                if ($canViewPrices) {
                    $row['total_amount'] = round($receipt->details->sum(
                        static fn (MaterialReceiptDetail $detail): float => (float) $detail->quantity * (float) ($detail->unit_price ?? 0)
                    ), 2);
                }

                return $row;
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function mapDetailsToFormItems(MaterialReceipt $receipt): array
    {
        $grouped = [];

        foreach ($receipt->details as $det) {
            $key = $det->ingredient_id.'|'.strtolower((string) $det->unit);
            if (! isset($grouped[$key])) {
                $review = collect($receipt->purchase_review['rows'] ?? [])->firstWhere('ingredient_id', $det->ingredient_id);
                $grouped[$key] = [
                    'bought' => $review['bought'] ?? '',
                    'written' => $review['written'] ?? '',
                    'ingredient_id' => (string) $det->ingredient_id,
                    'good_quantity' => 0.0,
                    'damaged_quantity' => 0.0,
                    'damaged_condition' => MaterialCondition::Rusak->value,
                    'unit' => $det->unit ?? '',
                    'unit_price' => $det->unit_price !== null ? (string) (float) $det->unit_price : '',
                    'notes' => $det->notes ?? '',
                ];
            }

            if ($det->condition->isAccepted()) {
                $grouped[$key]['good_quantity'] += (float) $det->quantity;
            } else {
                $grouped[$key]['damaged_quantity'] += (float) $det->quantity;
                $grouped[$key]['damaged_condition'] = $det->condition->value;
            }

            if ($grouped[$key]['notes'] === '' && ! empty($det->notes)) {
                $grouped[$key]['notes'] = $det->notes;
            }
        }

        return array_values($grouped);
    }
}
