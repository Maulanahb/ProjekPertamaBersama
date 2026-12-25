<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\StorePurchaseOrderRequest;
use App\Models\Ingredient;
use App\Models\MaterialReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $query = PurchaseOrder::query()
            ->with(['vendor', 'creator'])
            ->withCount('details');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $like): void {
                $q->where('order_number', $like, "%{$search}%")
                    ->orWhereHas('vendor', function ($vendorQuery) use ($search, $like): void {
                        $vendorQuery->where('name', $like, "%{$search}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->status($request->input('status'));
        }

        if ($request->filled('order_date')) {
            $query->orderDate($request->input('order_date'));
        }

        $rawSort = strtolower(trim((string) $request->input('sort', '')));
        $allowedSorts = ['order_number', 'order_date', 'expected_date', 'total_amount', 'status', 'created_at'];

        if (in_array($rawSort, ['asc', 'desc'], true)) {
            $sortColumn = 'order_date';
            $sortDir = $rawSort;
        } elseif (in_array($rawSort, $allowedSorts, true)) {
            $sortColumn = $rawSort;
            $sortDir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        } else {
            $sortColumn = 'order_date';
            $sortDir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        }

        $orders = $query->orderBy($sortColumn, $sortDir)
            ->orderBy('id', $sortDir)
            ->paginate(10)
            ->withQueryString()
            ->through(fn (PurchaseOrder $order): array => $this->serializePurchaseOrderSummary($order));

        return Inertia::render('PurchaseOrders/Index', [
            'orders' => $orders,
            'statuses' => $this->serializedStatuses(),
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'status' => (string) $request->input('status', ''),
                'order_date' => (string) $request->input('order_date', ''),
                'sort' => $sortColumn,
                'dir' => $sortDir,
            ],
        ]);
    }

    public function create(Request $request): InertiaResponse
    {
        $vendors = Supplier::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (Supplier $vendor): array => [
                'id' => (int) $vendor->getKey(),
                'name' => $vendor->name,
            ])
            ->values()
            ->all();

        $ingredientModels = Ingredient::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'current_stock', 'minimum_stock', 'standard_price']);

        $ingredients = $ingredientModels
            ->map(static fn (Ingredient $ingredient): array => [
                'id' => (int) $ingredient->getKey(),
                'name' => $ingredient->name,
                'unit' => $ingredient->unit,
                'current_stock' => (float) ($ingredient->current_stock ?? 0),
                'minimum_stock' => (float) ($ingredient->minimum_stock ?? 0),
                'standard_price' => (float) ($ingredient->standard_price ?? 0),
                'stock_deficit' => (float) $ingredient->getStockDeficit(),
                'allows_decimal' => $ingredient->allowsDecimalQuantity(),
            ])
            ->values()
            ->all();

        $selectedIngredientId = $request->integer('ingredient_id') ?: null;
        $prefilledItems = [];

        if ($selectedIngredientId !== null) {
            $preselected = $ingredientModels->firstWhere('id', $selectedIngredientId);
            if ($preselected) {
                $deficit = (float) $preselected->getStockDeficit();
                $prefilledItems[] = [
                    'ingredient_id' => (string) $preselected->id,
                    'quantity' => (string) ($deficit > 0 ? $deficit : 1),
                    'unit' => $preselected->unit,
                    'price' => (float) ($preselected->standard_price ?? 0) > 0 ? (string) ((float) $preselected->standard_price) : '',
                ];
            }
        }

        return Inertia::render('PurchaseOrders/Create', [
            'vendors' => $vendors,
            'ingredients' => $ingredients,
            'selectedIngredientId' => $selectedIngredientId,
            'prefilledItems' => $prefilledItems,
            'suggestedOrderNumber' => PurchaseOrder::generateOrderNumber(),
            'today' => Carbon::today()->format('Y-m-d'),
        ]);
    }

    public function store(StorePurchaseOrderRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        Supplier::where('id', $validated['vendor_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $ingredientIds = collect($validated['items'])->pluck('ingredient_id')->unique();
        $ingredients = Ingredient::whereIn('id', $ingredientIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $order = null;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $orderNumber = PurchaseOrder::generateOrderNumber(
                    Carbon::parse($validated['order_date'])
                );

                $order = DB::transaction(function () use (
                    $request,
                    $validated,
                    $ingredients,
                    $orderNumber
                ) {
                    $purchaseOrder = PurchaseOrder::create([
                        'vendor_id' => $validated['vendor_id'],
                        'created_by' => $request->user()->id,
                        'order_number' => $orderNumber,
                        'order_date' => $validated['order_date'],
                        'expected_date' => $validated['expected_date'],
                        'status' => PurchaseOrderStatus::Draft,
                        'notes' => $validated['notes'] ?? null,
                    ]);

                    $total = 0.0;
                    foreach ($validated['items'] as $item) {
                        $ingredient = $ingredients->get($item['ingredient_id']);
                        if (! $ingredient) {
                            throw new ValidationException(
                                Validator::make([], [])
                            );
                        }
                        $unit = $ingredient->unit;
                        $quantity = (float) $item['quantity'];
                        $price = (float) $item['price'];
                        $subtotal = round($quantity * $price, 2);
                        $total += $subtotal;

                        $purchaseOrder->details()->create([
                            'ingredient_id' => $item['ingredient_id'],
                            'quantity' => $quantity,
                            'unit' => $unit,
                            'price' => $price,
                            'subtotal' => $subtotal,
                        ]);
                    }

                    $purchaseOrder->total_amount = $total;
                    $purchaseOrder->save();

                    return $purchaseOrder;
                });

                break;
            } catch (QueryException $e) {
                if (Str::contains($e->getMessage(), 'duplicate')) {
                    continue;
                }
                throw $e;
            }
        }

        return redirect()
            ->route('purchase-orders.show', $order)
            ->with('success', "Purchase Order {$order->order_number} berhasil dibuat.");
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): InertiaResponse
    {
        $purchaseOrder->load([
            'vendor',
            'creator',
            'details.ingredient',
            'materialReceipts.receiver',
            'materialReceipts.confirmer',
            'materialReceipts.creator',
        ]);

        $receiptProgress = $purchaseOrder->receiptProgress();
        $hasReceipts = $purchaseOrder->materialReceipts->isNotEmpty();
        $canReceivePo = in_array($purchaseOrder->status, [
            PurchaseOrderStatus::Draft,
            PurchaseOrderStatus::Ordered,
            PurchaseOrderStatus::PartiallyReceived,
        ], true);
        $isLocked = in_array($purchaseOrder->status, [
            PurchaseOrderStatus::Received,
            PurchaseOrderStatus::Cancelled,
        ], true);

        $details = $purchaseOrder->details->map(static function ($detail) use ($receiptProgress): array {
            $prog = $receiptProgress['items'][$detail->ingredient_id] ?? [
                'accepted' => 0.0,
                'rejected' => 0.0,
                'remaining' => (float) $detail->quantity,
            ];

            return [
                'id' => (int) $detail->getKey(),
                'ingredient_id' => (int) $detail->ingredient_id,
                'ingredient_name' => $detail->ingredient?->name ?? '-',
                'quantity' => (float) $detail->quantity,
                'unit' => $detail->unit,
                'price' => (float) $detail->price,
                'subtotal' => (float) $detail->subtotal,
                'accepted' => (float) ($prog['accepted'] ?? 0),
                'rejected' => (float) ($prog['rejected'] ?? 0),
                'remaining' => (float) ($prog['remaining'] ?? 0),
            ];
        })->values()->all();

        $materialReceipts = $purchaseOrder->materialReceipts->map(static function ($receipt): array {
            $rcStatus = $receipt->resolvedStatus();

            return [
                'id' => (int) $receipt->getKey(),
                'receipt_number' => $receipt->receipt_number,
                'receipt_date_formatted' => $receipt->receipt_date?->locale('id')->translatedFormat('d M Y'),
                'officer_name' => $receipt->confirmer?->name ?? $receipt->creator?->name ?? $receipt->receiver?->name ?? '-',
                'status' => $rcStatus->value,
                'status_label' => $rcStatus->shortLabel(),
                'status_variant' => $rcStatus->badgeVariant(),
            ];
        })->values()->all();

        [$backUrl, $backLabel] = $this->resolveBackContext($request);

        return Inertia::render('PurchaseOrders/Show', [
            'backUrl' => $backUrl,
            'backLabel' => $backLabel,
            'order' => [
                'id' => (int) $purchaseOrder->getKey(),
                'order_number' => $purchaseOrder->order_number,
                'status' => $purchaseOrder->status?->value ?? '',
                'status_label' => $purchaseOrder->status?->label() ?? '-',
                'order_date_formatted' => $purchaseOrder->order_date?->locale('id')->translatedFormat('d F Y'),
                'expected_date_formatted' => $purchaseOrder->expected_date?->locale('id')->translatedFormat('d F Y'),
                'created_at_formatted' => $purchaseOrder->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
                'vendor_name' => $purchaseOrder->vendor?->name ?? '-',
                'creator_name' => $purchaseOrder->creator?->name ?? '-',
                'notes' => $purchaseOrder->notes,
                'grand_total' => (float) $purchaseOrder->grandTotal(),
                'has_receipts' => $hasReceipts,
                'can_receive_po' => $canReceivePo,
                'is_locked' => $isLocked,
                'details' => $details,
                'material_receipts' => $materialReceipts,
            ],
            'statuses' => $this->serializedStatuses(),
        ]);
    }

    public function updateStatus(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::enum(PurchaseOrderStatus::class)],
        ]);

        $targetStatus = PurchaseOrderStatus::from($validated['status']);

        $outcome = DB::transaction(function () use ($purchaseOrder, $targetStatus): array {
            /** @var PurchaseOrder $lockedPo */
            $lockedPo = PurchaseOrder::query()
                ->where('id', $purchaseOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($lockedPo->status, [PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled], true)) {
                return [
                    'ok' => false,
                    'message' => 'Purchase Order yang sudah diterima atau dibatalkan tidak dapat diubah statusnya lagi.',
                ];
            }

            if (in_array($targetStatus, [PurchaseOrderStatus::Received, PurchaseOrderStatus::PartiallyReceived], true)
                && ! $lockedPo->materialReceipts()->confirmed()->exists()) {
                return [
                    'ok' => false,
                    'message' => 'Status PO tidak dapat diubah menjadi Diterima Sebagian atau Diterima secara manual sebelum ada Penerimaan Bahan yang sudah dikonfirmasi Gudang.',
                ];
            }

            if ($targetStatus === PurchaseOrderStatus::Received
                && $lockedPo->details()->exists()
                && ! $lockedPo->receiptProgress()['is_fully_received']) {
                return [
                    'ok' => false,
                    'message' => 'Status PO tidak dapat diubah menjadi Diterima Penuh sebelum seluruh kuantitas item terpenuhi melalui Penerimaan Bahan yang dikonfirmasi Gudang.',
                ];
            }

            if ($targetStatus === PurchaseOrderStatus::Cancelled
                && $lockedPo->materialReceipts()->confirmed()->exists()) {
                return [
                    'ok' => false,
                    'message' => 'Purchase Order yang sudah memiliki Penerimaan Bahan terkonfirmasi tidak dapat dibatalkan.',
                ];
            }

            $lockedPo->update([
                'status' => $targetStatus->value,
            ]);

            return [
                'ok' => true,
                'message' => "Status Purchase Order {$lockedPo->order_number} berhasil diubah menjadi {$targetStatus->label()}.",
            ];
        });

        if (! $outcome['ok']) {
            return redirect()
                ->back()
                ->with('error', $outcome['message']);
        }

        return redirect()
            ->back()
            ->with('success', $outcome['message']);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveBackContext(Request $request): array
    {
        $from = trim((string) $request->query('from', ''));

        if ($from === 'material-receipts') {
            return [route('material-receipts.index'), 'Kembali ke Penerimaan'];
        }

        if ($from === 'material-receipt') {
            $receiptId = $request->integer('receipt_id');
            if ($receiptId > 0 && MaterialReceipt::query()->whereKey($receiptId)->exists()) {
                return [route('material-receipts.show', $receiptId), 'Kembali ke Penerimaan'];
            }
        }

        $params = [];
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $params['search'] = mb_substr($search, 0, 120);
        }

        $status = trim((string) $request->query('status', ''));
        if (PurchaseOrderStatus::tryFrom($status) !== null) {
            $params['status'] = $status;
        }

        $orderDate = trim((string) $request->query('order_date', ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $orderDate) === 1) {
            [$year, $month, $day] = array_map('intval', explode('-', $orderDate));
            if (checkdate($month, $day, $year)) {
                $params['order_date'] = $orderDate;
            }
        }

        $sort = strtolower(trim((string) $request->query('sort', '')));
        $dir = strtolower(trim((string) $request->query('dir', '')));
        $allowedSorts = ['order_number', 'order_date', 'expected_date', 'total_amount', 'status', 'created_at'];
        if (in_array($sort, $allowedSorts, true) && in_array($dir, ['asc', 'desc'], true) && ($sort !== 'order_date' || $dir !== 'desc')) {
            $params['sort'] = $sort;
            $params['dir'] = $dir;
        }

        $page = $request->integer('page');
        if ($page > 1) {
            $params['page'] = $page;
        }

        return [route('purchase-orders.index', $params), 'Kembali ke Daftar'];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function serializedStatuses(): array
    {
        return array_map(
            static fn (PurchaseOrderStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
            ],
            PurchaseOrderStatus::cases(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePurchaseOrderSummary(PurchaseOrder $order): array
    {
        return [
            'id' => (int) $order->getKey(),
            'order_number' => $order->order_number,
            'vendor_name' => $order->vendor?->name ?? '-',
            'order_date_formatted' => $order->order_date?->format('d/m/Y'),
            'expected_date_formatted' => $order->expected_date?->format('d/m/Y'),
            'details_count' => (int) ($order->details_count ?? 0),
            'total_amount' => (float) ($order->total_amount ?? 0),
            'status' => $order->status?->value ?? '',
            'status_label' => $order->status?->label() ?? '-',
            'creator_name' => $order->creator?->name ?? '-',
            'created_at_formatted' => $order->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
        ];
    }
}
