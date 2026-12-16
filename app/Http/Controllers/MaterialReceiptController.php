<?php

namespace App\Http\Controllers;

use App\Enums\MaterialCondition;
use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\StoreMaterialReceiptRequest;
use App\Http\Requests\UpdateMaterialReceiptRequest;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\MaterialReceiptService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MaterialReceiptController extends Controller
{
    public function __construct(
        protected MaterialReceiptService $receiptService
    ) {}

    /**
     * Menampilkan daftar penerimaan bahan baku (PO & Penerimaan Langsung) beserta filter status dan pencarian.
     */
    public function index(Request $request): View
    {
        $rawStatus = $request->filled('status') ? trim((string) $request->string('status')) : 'all';
        $currentStatus = in_array($rawStatus, ['pending_confirmation', 'confirmed', 'rejected', 'all'], true)
            ? $rawStatus
            : 'all';

        $applySearchAndDate = function ($q) use ($request): void {
            if ($request->filled('search')) {
                $search = trim((string) $request->input('search'));
                $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $isStandaloneKeyword = str_contains(mb_strtolower($search), 'langsung');
                $q->where(function ($sub) use ($search, $like, $isStandaloneKeyword): void {
                    $sub->where('receipt_number', $like, "%{$search}%")
                        ->orWhere('po_number_snapshot', $like, "%{$search}%")
                        ->orWhere('supplier_name_snapshot', $like, "%{$search}%")
                        ->orWhere('notes', $like, "%{$search}%")
                        ->orWhereHas('purchaseOrder', function ($poQuery) use ($search, $like): void {
                            $poQuery->where('order_number', $like, "%{$search}%")
                                ->orWhereHas('vendor', fn ($vq) => $vq->where('name', $like, "%{$search}%"));
                        })
                        ->orWhereHas('supplier', fn ($sq) => $sq->where('name', $like, "%{$search}%"))
                        ->orWhereHas('details', function ($dq) use ($search, $like): void {
                            $dq->where('ingredient_name_snapshot', $like, "%{$search}%")
                                ->orWhereHas('ingredient', fn ($iq) => $iq->where('name', $like, "%{$search}%"));
                        });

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
                'rejecter:id,name',
                'receiver:id,name',
                'details.ingredient:id,name,unit',
            ])
            ->withCount('details')
            ->tap($applySearchAndDate);

        if ($currentStatus === 'pending_confirmation') {
            $query->pendingConfirmation();
        } elseif ($currentStatus === 'confirmed') {
            $query->confirmed();
        } elseif ($currentStatus === 'rejected') {
            $query->rejected();
        }

        $sortDirection = strtolower((string) $request->input('sort', 'desc')) === 'asc' ? 'asc' : 'desc';

        // Prioritaskan penerimaan yang masih Menunggu Konfirmasi Gudang agar selalu muncul teratas di halaman 1
        $pendingPlaceholders = implode(',', array_fill(0, count(MaterialReceiptStatus::pendingValues()), '?'));
        $receipts = $query
            ->orderByRaw("CASE WHEN status IN ({$pendingPlaceholders}) THEN 0 ELSE 1 END ASC", MaterialReceiptStatus::pendingValues())
            ->orderBy('receipt_date', $sortDirection)
            ->orderBy('id', $sortDirection)
            ->paginate(10)
            ->withQueryString();

        $pendingPurchaseOrders = PurchaseOrder::query()
            ->with(['vendor:id,name', 'details.ingredient:id,name,unit', 'materialReceipts.details'])
            ->whereIn('status', [
                PurchaseOrderStatus::Ordered->value,
                PurchaseOrderStatus::PartiallyReceived->value,
            ])
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->filter(function (PurchaseOrder $po): bool {
                $progress = $po->receiptProgress();

                return ! $progress['is_fully_received'] && $progress['total_remaining'] > 0;
            })
            ->values();

        return view('material-receipts.index', [
            'receipts' => $receipts,
            'pendingPurchaseOrders' => $pendingPurchaseOrders,
            'currentSearch' => $request->input('search'),
            'currentDate' => $request->input('date'),
            'currentStatus' => $currentStatus,
            'currentSort' => $sortDirection,
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Menampilkan formulir input draft penerimaan bahan (khusus Admin).
     */
    public function create(Request $request): View
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat membuat input Penerimaan Bahan.');
        }

        $selectedPoId = $request->query('purchase_order_id');
        $formOptions = $this->formOptions();

        return view('material-receipts.create', array_merge($formOptions, [
            'selectedPoId' => $selectedPoId,
            'today' => now()->format('Y-m-d'),
        ]));
    }

    /**
     * Menyimpan draft penerimaan bahan (khusus Admin) berstatus Menunggu Konfirmasi Gudang.
     */
    public function store(StoreMaterialReceiptRequest $request): RedirectResponse
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat membuat input Penerimaan Bahan.');
        }

        $receipt = $this->receiptService->createDraft($request->validated(), $request->user());

        return redirect()
            ->route('material-receipts.show', $receipt)
            ->with('success', "Draft penerimaan bahan {$receipt->receipt_number} berhasil disimpan dengan status Menunggu Konfirmasi Gudang. Stok belum bertambah sampai dikonfirmasi oleh Gudang.");
    }

    /**
     * Menampilkan formulir edit draft penerimaan bahan yang belum dikonfirmasi (khusus Admin).
     */
    public function edit(Request $request, MaterialReceipt $materialReceipt): View
    {
        if (! $request->user()?->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya Admin yang dapat mengedit draft Penerimaan Bahan.');
        }

        if (! $materialReceipt->isPendingConfirmation()) {
            abort(403, 'Penerimaan bahan ini sudah '.$materialReceipt->resolvedStatus()->shortLabel().' dan terkunci sehingga tidak dapat diedit.');
        }

        $materialReceipt->load(['purchaseOrder.vendor', 'supplier', 'details.ingredient']);
        $formOptions = $this->formOptions();
        $initialItems = $this->mapDetailsToFormItems($materialReceipt);

        return view('material-receipts.edit', array_merge($formOptions, [
            'receipt' => $materialReceipt,
            'initialItems' => $initialItems,
        ]));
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
    public function show(MaterialReceipt $materialReceipt): View
    {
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

        return view('material-receipts.show', [
            'receipt' => $materialReceipt,
        ]);
    }

    /**
     * Konfirmasi penerimaan bahan oleh Gudang -> menambah stok layak & mencatat Kartu Stok.
     */
    public function confirm(Request $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya petugas Gudang yang berhak mengonfirmasi penerimaan bahan.');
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
     * Penolakan penerimaan bahan oleh Gudang dengan alasan wajib tanpa menambah stok.
     */
    public function reject(Request $request, MaterialReceipt $materialReceipt): RedirectResponse
    {
        if (! $request->user()?->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya petugas Gudang yang berhak menolak penerimaan bahan.');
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
     *     purchaseOrders: Collection<int, PurchaseOrder>,
     *     suppliers: Collection<int, Supplier>,
     *     activeIngredients: Collection<int, Ingredient>,
     *     conditions: list<MaterialCondition>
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
            ->get(['id', 'name', 'unit', 'current_stock', 'standard_price']);

        return [
            'purchaseOrders' => $purchaseOrders,
            'suppliers' => $suppliers,
            'activeIngredients' => $activeIngredients,
            'conditions' => MaterialCondition::cases(),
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
                $grouped[$key] = [
                    'ingredient_id' => (string) $det->ingredient_id,
                    'good_quantity' => 0.0,
                    'damaged_quantity' => 0.0,
                    'damaged_condition' => MaterialCondition::Rusak->value,
                    'unit' => $det->unit,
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
