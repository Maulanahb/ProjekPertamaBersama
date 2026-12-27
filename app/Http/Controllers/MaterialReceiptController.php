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
use App\Models\SupplyOrderItem;
use App\Services\MaterialReceiptService;
use App\Services\PtMas\UnitNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $canViewPrices = (bool) $request->user()?->isAdmin();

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

        return Inertia::render('MaterialReceipts/Index', [
            'receipts' => $receipts,
            'pendingReceipts' => $pendingReceipts,
            'pendingPurchaseOrders' => $pendingPurchaseOrders,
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
     * Menampilkan formulir input draft penerimaan bahan (khusus Admin).
     */
    public function create(Request $request): InertiaResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat membuat input Penerimaan Bahan.');
        }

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

        return Inertia::render('MaterialReceipts/Create', [
            'shoppingItems' => array_values($shoppingItems),
            ...$this->formOptions(),
            'selectedPoId' => $request->integer('purchase_order_id') ?: null,
            'today' => now()->format('Y-m-d'),
        ]);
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
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat membuat input Penerimaan Bahan.');
        }

        $data = $request->validated();
        $file = $request->file('evidence');
        $key = isset($data['submission_id']) ? hash('sha256', $request->user()->id.'|'.$data['submission_id']) : null;
        $fingerprint = $file ? hash_file('sha256', $file->getPathname()) : $this->manualFingerprint($data);
        $data['submission_key'] = $key;
        $data['receipt_fingerprint'] = ! $file && $key && $request->boolean('separate_purchase') ? null : $fingerprint;

        try {
            $receipt = $this->receiptService->createDraft($data, $request->user());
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

        return redirect()
            ->route('material-receipts.show', $receipt)
            ->with('success', "Draft penerimaan bahan {$receipt->receipt_number} berhasil disimpan dengan status Menunggu Konfirmasi Gudang. Stok belum bertambah sampai dikonfirmasi oleh Gudang.");
    }

    /**
     * Menampilkan formulir edit draft penerimaan bahan yang belum dikonfirmasi (khusus Admin).
     */
    public function edit(Request $request, MaterialReceipt $materialReceipt): InertiaResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat mengedit draft Penerimaan Bahan.');
        }

        if (! $materialReceipt->isPendingConfirmation()) {
            abort(403, 'Penerimaan bahan ini sudah '.$materialReceipt->resolvedStatus()->shortLabel().' dan terkunci sehingga tidak dapat diedit.');
        }

        $materialReceipt->load('details');

        return Inertia::render('MaterialReceipts/Edit', [
            ...$this->formOptions(),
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
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat mengubah draft Penerimaan Bahan.');
        }

        if (! $materialReceipt->isPendingConfirmation()) {
            abort(403, 'Penerimaan bahan ini sudah '.$materialReceipt->resolvedStatus()->shortLabel().' dan terkunci sehingga tidak dapat diubah.');
        }

        $updated = $this->receiptService->updateDraft($materialReceipt, $request->validated(), $request->user());

        return redirect()
            ->route('material-receipts.show', $updated)
            ->with('success', "Draft penerimaan bahan {$updated->receipt_number} berhasil diperbarui dan menunggu konfirmasi Gudang.");
    }

    /**
     * Membatalkan draft penerimaan bahan yang belum dikonfirmasi (khusus Admin).
     */
    public function cancel(Request $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat membatalkan draft Penerimaan Bahan.');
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

        return redirect()
            ->route('material-receipts.show', $materialReceipt)
            ->with('status', "Draft penerimaan {$materialReceipt->receipt_number} telah dibatalkan. Stok gudang tidak berubah.");
    }

    /**
     * Menampilkan detail penerimaan bahan, audit trail, dan aksi konfirmasi/penolakan.
     */
    public function show(Request $request, MaterialReceipt $materialReceipt): InertiaResponse
    {
        $canViewPrices = (bool) $request->user()?->isAdmin();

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

        return Inertia::render('MaterialReceipts/Show', [
            'canViewPrices' => $canViewPrices,
            'evidenceId' => $canViewPrices ? DB::table('operational_evidence')->where('kind', 'receipt')->where('record_id', $materialReceipt->id)->value('id') : null,
            'purchaseReview' => $purchaseReview,
            'allocations' => DB::table('receipt_allocations as a')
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
                    'o.nota_category',
                    'c.name as customer_name',
                ]),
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
        if (! $request->user()?->isAdmin() && ! $request->user()?->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya Admin atau petugas Gudang yang berhak mengonfirmasi penerimaan bahan.');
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

        return redirect()
            ->route('material-receipts.show', $confirmed)
            ->with('success', "Penerimaan bahan {$confirmed->receipt_number} berhasil dikonfirmasi. Stok bahan kondisi Baik telah bertambah ke Kartu Stok.");
    }

    /**
     * Penolakan penerimaan bahan oleh Admin atau Gudang dengan alasan wajib tanpa menambah stok.
     */
    public function reject(Request $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->isAdmin() && ! $request->user()?->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya Admin atau petugas Gudang yang berhak menolak penerimaan bahan.');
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

        return redirect()
            ->route('material-receipts.show', $rejected)
            ->with('status', "Penerimaan bahan {$rejected->receipt_number} telah ditolak. Stok gudang tidak berubah.");
    }

    /**
     * @return array{
     *     purchaseOrders: list<array<string, mixed>>,
     *     suppliers: list<array{id: int, name: string}>,
     *     activeIngredients: list<array{id: int, name: string, unit: string, standard_price: string}>,
     *     conditions: list<array{value: string, label: string}>
     * }
     */
    private function formOptions(): array
    {
        $purchaseOrders = PurchaseOrder::query()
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
                'standard_price' => (float) $ingredient->standard_price > 0 ? (string) (float) $ingredient->standard_price : '',
            ])->all(),
            'conditions' => collect(MaterialCondition::cases())
                ->reject(fn (MaterialCondition $condition): bool => $condition->isAccepted())
                ->map(fn (MaterialCondition $condition): array => ['value' => $condition->value, 'label' => $condition->label()])
                ->values()->all(),
        ];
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
