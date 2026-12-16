<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCateringOrderRequest;
use App\Models\CateringOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Services\DailyCapacityService;
use App\Services\OrderProductionStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CateringOrderController extends Controller
{
    /**
     * Menampilkan daftar seluruh pesanan katering.
     */
    public function index(Request $request): InertiaResponse
    {
        $baseQuery = CateringOrder::query();

        // 1. Pencarian: No order atau nama pelanggan / nomor telepon
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $baseQuery->where(function ($q) use ($search, $like): void {
                $q->where('order_number', $like, "%{$search}%")
                    ->orWhereHas('customer', function ($cq) use ($search, $like): void {
                        $cq->where('name', $like, "%{$search}%")
                            ->orWhere('phone', $like, "%{$search}%");
                    });
            });
        }

        // 2. Filter Rentang Tanggal Kirim
        $startDate = $request->input('start_date') ?? $request->input('date_from');
        $endDate = $request->input('end_date') ?? $request->input('date_to');

        if (! empty($startDate)) {
            $baseQuery->whereDate('delivery_date', '>=', $startDate);
        }

        if (! empty($endDate)) {
            $baseQuery->whereDate('delivery_date', '<=', $endDate);
        }

        // Backward compatibility jika tanggal dikirim dalam parameter delivery_date tunggal
        if ($request->filled('delivery_date') && empty($startDate) && empty($endDate)) {
            $baseQuery->whereDate('delivery_date', $request->input('delivery_date'));
            $startDate = $request->input('delivery_date');
            $endDate = $request->input('delivery_date');
        }

        // Ringkasan jumlah pesanan per status mengikuti filter pencarian & tanggal aktif
        $rawStatusCounts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusCounts = [
            'all' => (int) $rawStatusCounts->sum(),
            'pending' => (int) ($rawStatusCounts['pending'] ?? 0),
            'confirmed' => (int) ($rawStatusCounts['confirmed'] ?? 0),
            'processing' => (int) ($rawStatusCounts['processing'] ?? 0),
            'delivered' => (int) ($rawStatusCounts['delivered'] ?? 0),
            'cancelled' => (int) ($rawStatusCounts['cancelled'] ?? 0),
        ];

        $query = (clone $baseQuery)
            ->with(['customer', 'creator'])
            ->withSum('details as total_portions', 'quantity')
            ->withCount('details');

        // 3. Filter Status Pesanan (Mendukung kode status sistem maupun istilah bahasa Indonesia)
        if ($request->filled('status')) {
            $statusInput = strtolower(trim((string) $request->input('status')));
            $statusMap = [
                'pending' => 'pending',
                'menunggu konfirmasi' => 'pending',
                'confirmed' => 'confirmed',
                'dikonfirmasi' => 'confirmed',
                'processing' => 'processing',
                'diproses' => 'processing',
                'delivered' => 'delivered',
                'selesai' => 'delivered',
                'terkirim' => 'delivered',
                'cancelled' => 'cancelled',
                'dibatalkan' => 'cancelled',
            ];

            if (isset($statusMap[$statusInput])) {
                $query->where('status', $statusMap[$statusInput]);
            }
        }

        $rawSort = strtolower(trim((string) $request->input('sort', '')));
        $allowedSorts = ['order_number', 'delivery_date', 'total_amount', 'status', 'created_at'];

        if (in_array($rawSort, ['asc', 'desc'], true)) {
            $sortColumn = 'delivery_date';
            $sortDir = $rawSort;
        } elseif (in_array($rawSort, $allowedSorts, true)) {
            $sortColumn = $rawSort;
            $sortDir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        } else {
            $sortColumn = 'delivery_date';
            $sortDir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        }

        $orders = $query->orderBy($sortColumn, $sortDir)
            ->orderBy('id', $sortDir)
            ->paginate(10)
            ->withQueryString()
            ->through(fn (CateringOrder $order): array => $this->serializeOrderSummary($order));

        return Inertia::render('CateringOrders/Index', [
            'orders' => $orders,
            'statusCounts' => $statusCounts,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'status' => (string) $request->input('status', ''),
                'start_date' => (string) ($startDate ?? ''),
                'end_date' => (string) ($endDate ?? ''),
                'delivery_date' => (string) $request->input('delivery_date', ''),
                'sort' => $sortColumn,
                'dir' => $sortDir,
            ],
        ]);
    }

    /**
     * Menampilkan formulir pembuatan pesanan katering baru (FR-14 & UC-07).
     * Hanya role Admin yang berwenang.
     */
    public function create(): InertiaResponse
    {
        $customers = Customer::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'email', 'address', 'is_active'])
            ->map(static fn (Customer $customer): array => [
                'id' => (int) $customer->getKey(),
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'is_active' => $customer->isActive(),
            ])
            ->values()
            ->all();

        $products = Product::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'selling_price', 'calories'])
            ->map(static fn (Product $product): array => [
                'id' => (int) $product->getKey(),
                'name' => $product->name,
                'unit' => $product->unit ?? 'porsi',
                'selling_price' => (float) ($product->selling_price ?? 0),
                'calories' => (float) ($product->calories ?? 0),
            ])
            ->values()
            ->all();

        $suggestedOrderNumber = CateringOrder::generateOrderNumber();
        $today = Carbon::today()->format('Y-m-d');

        return Inertia::render('CateringOrders/Create', [
            'customers' => $customers,
            'products' => $products,
            'suggestedOrderNumber' => $suggestedOrderNumber,
            'today' => $today,
        ]);
    }

    /**
     * Menyimpan data pesanan katering baru beserta rincian item menunya.
     */
    public function store(StoreCateringOrderRequest $request, DailyCapacityService $capacityService): RedirectResponse
    {
        $validated = $request->validated();

        $order = DB::transaction(function () use ($request, $validated) {
            $productIds = collect($validated['items'])->pluck('product_id')->all();
            $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

            $totalAmount = 0;
            $itemsData = [];

            foreach ($validated['items'] as $item) {
                $product = $products->get($item['product_id']);

                $unitPrice = isset($item['unit_price']) && is_numeric($item['unit_price']) && (float) $item['unit_price'] >= 0
                    ? (float) $item['unit_price']
                    : (float) $product->selling_price;

                $quantity = (int) $item['quantity'];
                $subtotal = $unitPrice * $quantity;
                $totalAmount += $subtotal;

                $itemsData[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'notes' => $item['notes'] ?? null,
                ];
            }

            $cateringOrder = CateringOrder::create([
                'order_number' => CateringOrder::generateOrderNumber(),
                'customer_id' => $validated['customer_id'],
                'created_by' => $request->user()->id,
                'order_date' => $validated['order_date'],
                'delivery_date' => $validated['delivery_date'],
                'status' => 'pending',
                'total_amount' => $totalAmount,
                'notes' => $validated['notes'] ?? null,
                'backdate_reason' => isset($validated['backdate_reason']) && trim((string) $validated['backdate_reason']) !== ''
                    ? trim((string) $validated['backdate_reason'])
                    : null,
            ]);

            foreach ($itemsData as $itemData) {
                $cateringOrder->details()->create($itemData);
            }

            return $cateringOrder;
        });

        $totalPortions = (int) collect($validated['items'])->sum('quantity');
        $capacity = $capacityService->checkCapacity($validated['delivery_date'], $totalPortions, $order->id);

        $redirect = redirect()
            ->route('catering-orders.show', $order)
            ->with('success', "Pesanan katering {$order->order_number} berhasil dibuat.");

        if ($capacity['exceeds']) {
            $redirect->with('warning', "{$capacity['message']} Pesanan disimpan sebagai Draft dan tidak dapat dikonfirmasi selama kapasitas tanggal tersebut masih penuh.");
        }

        return $redirect;
    }

    /**
     * Menampilkan detail rincian pesanan katering.
     */
    public function show(
        CateringOrder $cateringOrder,
        OrderProductionStatusService $statusService,
        DailyCapacityService $capacityService
    ): InertiaResponse {
        $cateringOrder->load([
            'customer',
            'creator',
            'details.product',
            'productionPlans.materialRequests.details.ingredient',
        ]);

        $materialReadiness = $statusService->evaluateMaterialReadiness($cateringOrder);
        $dailyCapacity = $cateringOrder->delivery_date
            ? $capacityService->checkCapacity(
                $cateringOrder->delivery_date,
                $cateringOrder->total_portions,
                $cateringOrder->id
            )
            : null;

        return Inertia::render('CateringOrders/Show', [
            'order' => $this->serializeOrderDetail($cateringOrder),
            'materialReadiness' => $materialReadiness,
            'dailyCapacity' => $dailyCapacity,
        ]);
    }

    /**
     * Memperbarui status pesanan katering secara cepat (dengan validasi kesiapan bahan & sinkronisasi rencana produksi).
     * Hanya role Admin yang berwenang (kelola penuh).
     */
    public function updateStatus(
        Request $request,
        CateringOrder $cateringOrder,
        OrderProductionStatusService $statusService
    ): RedirectResponse {
        // Normalisasi input status jika dikirim dalam bahasa Indonesia atau lowercase
        $statusInput = strtolower(trim((string) $request->input('status')));
        $statusMap = [
            'pending' => 'pending',
            'menunggu konfirmasi' => 'pending',
            'confirmed' => 'confirmed',
            'dikonfirmasi' => 'confirmed',
            'processing' => 'processing',
            'diproses' => 'processing',
            'delivered' => 'delivered',
            'selesai' => 'delivered',
            'terkirim' => 'delivered',
            'cancelled' => 'cancelled',
            'dibatalkan' => 'cancelled',
        ];

        if (isset($statusMap[$statusInput])) {
            $request->merge(['status' => $statusMap[$statusInput]]);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,confirmed,processing,delivered,cancelled'],
        ]);

        $result = $statusService->transitionOrderStatus($cateringOrder, (string) $validated['status']);

        if (! $result['changed']) {
            return back()->with('info', "Pesanan {$cateringOrder->order_number} sudah berstatus \"{$result['new_label']}\".");
        }

        $message = "Status pesanan {$cateringOrder->order_number} berhasil diperbarui dari \"{$result['old_label']}\" menjadi \"{$result['new_label']}\".";
        if ($result['synced_plan'] !== null) {
            $message .= " Rencana produksi {$result['synced_plan']->plan_number} otomatis berubah menjadi Sedang Dimasak.";
        }

        return back()->with('success', $message);
    }

    /**
     * Menampilkan formulir edit pesanan katering (FR-14 & UC-07).
     * Khusus role Admin.
     */
    public function edit(CateringOrder $cateringOrder): InertiaResponse|RedirectResponse
    {
        $currentStatus = $cateringOrder->status instanceof \BackedEnum
            ? (string) $cateringOrder->status->value
            : (string) $cateringOrder->status;

        if (in_array($currentStatus, ['delivered', 'cancelled'], true)) {
            return redirect()
                ->route('catering-orders.show', $cateringOrder)
                ->withErrors(['status' => "Pesanan {$cateringOrder->order_number} berstatus \"{$cateringOrder->status_label}\" sudah terkunci dan tidak dapat diedit."]);
        }

        $cateringOrder->load(['customer', 'creator', 'details.product']);
        $customers = Customer::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'email', 'address', 'is_active'])
            ->map(static fn (Customer $customer): array => [
                'id' => (int) $customer->getKey(),
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'is_active' => $customer->isActive(),
            ])
            ->values()
            ->all();

        return Inertia::render('CateringOrders/Edit', [
            'order' => $this->serializeOrderDetail($cateringOrder),
            'customers' => $customers,
            'today' => Carbon::today()->format('Y-m-d'),
        ]);
    }

    /**
     * Memperbarui informasi pesanan katering atau status pesanan.
     */
    public function update(
        Request $request,
        CateringOrder $cateringOrder,
        OrderProductionStatusService $statusService,
        DailyCapacityService $capacityService
    ): RedirectResponse {
        $currentStatus = $cateringOrder->status instanceof \BackedEnum
            ? (string) $cateringOrder->status->value
            : (string) $cateringOrder->status;

        if (in_array($currentStatus, ['delivered', 'cancelled'], true)) {
            return redirect()
                ->route('catering-orders.show', $cateringOrder)
                ->withErrors(['status' => "Pesanan {$cateringOrder->order_number} berstatus \"{$cateringOrder->status_label}\" sudah terkunci dan tidak dapat diperbarui."]);
        }

        if ($request->has('delivery_date') || $request->has('notes') || $request->has('customer_id') || $request->has('backdate_reason')) {
            $validated = $request->validate([
                'customer_id' => ['sometimes', 'required', 'exists:customers,id'],
                'delivery_date' => ['sometimes', 'required', 'date'],
                'status' => ['sometimes', 'required', 'string', 'in:pending,confirmed,processing,delivered,cancelled'],
                'notes' => ['nullable', 'string', 'max:1000'],
                'backdate_reason' => ['nullable', 'string', 'max:500'],
            ], [
                'customer_id.required' => 'Pelanggan pemesan wajib dipilih.',
                'customer_id.exists' => 'Pelanggan yang dipilih tidak ditemukan.',
                'delivery_date.required' => 'Tanggal acara/penerimaan wajib diisi.',
                'delivery_date.date' => 'Format tanggal acara/penerimaan tidak valid.',
                'status.in' => 'Status pesanan tidak valid.',
                'notes.max' => 'Catatan pesanan maksimal 1000 karakter.',
                'backdate_reason.max' => 'Alasan pencatatan mundur maksimal 500 karakter.',
            ]);

            $targetStatus = $validated['status'] ?? null;
            unset($validated['status']);

            $effectiveStatus = $targetStatus ?? $currentStatus;
            $effectiveDate = $validated['delivery_date'] ?? $cateringOrder->delivery_date?->toDateString();

            if ($effectiveDate && Carbon::parse($effectiveDate)->startOfDay()->lt(Carbon::today())) {
                $reason = trim((string) ($validated['backdate_reason'] ?? $cateringOrder->backdate_reason ?? ''));
                if (mb_strlen($reason) < 5) {
                    return back()
                        ->withErrors(['backdate_reason' => 'Alasan pencatatan mundur wajib diisi minimal 5 karakter untuk tanggal yang sudah lewat.'])
                        ->withInput();
                }
                $validated['backdate_reason'] = $reason;
            }

            DB::transaction(function () use (
                $cateringOrder,
                $validated,
                $targetStatus,
                $currentStatus,
                $effectiveStatus,
                $effectiveDate,
                $statusService,
                $capacityService
            ): void {
                if (
                    $effectiveDate
                    && in_array($effectiveStatus, DailyCapacityService::ACTIVE_CAPACITY_STATUSES, true)
                ) {
                    $requestedPortions = (int) $cateringOrder->details()->sum('quantity');
                    $capacityService->assertCapacityAvailable($effectiveDate, $requestedPortions, $cateringOrder->id);
                }

                if ($validated !== []) {
                    $cateringOrder->update($validated);
                }

                if ($targetStatus !== null && $targetStatus !== $currentStatus) {
                    $statusService->transitionOrderStatus($cateringOrder->fresh(), (string) $targetStatus);
                }
            });

            return redirect()
                ->route('catering-orders.show', $cateringOrder)
                ->with('success', "Pesanan katering {$cateringOrder->order_number} berhasil diperbarui.");
        }

        return $this->updateStatus($request, $cateringOrder, $statusService);
    }

    /**
     * Serialisasi ringkas CateringOrder untuk daftar tabel Inertia.
     *
     * @return array<string, mixed>
     */
    private function serializeOrderSummary(CateringOrder $order): array
    {
        $status = $order->status instanceof \BackedEnum
            ? (string) $order->status->value
            : (string) $order->status;

        return [
            'id' => (int) $order->getKey(),
            'order_number' => $order->order_number,
            'status' => $status,
            'status_label' => $order->status_label,
            'order_date' => $order->order_date?->format('Y-m-d'),
            'order_date_formatted' => $order->order_date?->format('d/m/Y'),
            'delivery_date' => $order->delivery_date?->format('Y-m-d'),
            'delivery_date_formatted' => $order->delivery_date?->format('d/m/Y'),
            'total_portions' => (int) ($order->total_portions ?? 0),
            'details_count' => (int) ($order->details_count ?? 0),
            'total_amount' => (float) ($order->total_amount ?? 0),
            'formatted_total' => $order->formattedTotal(),
            'created_at_formatted' => $order->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
            'customer' => $order->customer ? [
                'id' => (int) $order->customer->getKey(),
                'name' => $order->customer->name,
                'phone' => $order->customer->phone,
            ] : null,
        ];
    }

    /**
     * Serialisasi detail lengkap CateringOrder untuk halaman Show & Edit Inertia.
     *
     * @return array<string, mixed>
     */
    private function serializeOrderDetail(CateringOrder $order): array
    {
        $status = $order->status instanceof \BackedEnum
            ? (string) $order->status->value
            : (string) $order->status;

        $details = $order->details->map(static fn ($detail): array => [
            'id' => (int) $detail->getKey(),
            'product_id' => (int) $detail->product_id,
            'product_name' => $detail->product?->name ?? 'Produk #'.$detail->product_id,
            'product_unit' => $detail->product?->unit ?? 'porsi',
            'quantity' => (int) $detail->quantity,
            'unit_price' => (float) $detail->unit_price,
            'subtotal' => (float) $detail->subtotal,
            'notes' => $detail->notes,
        ])->values()->all();

        $productionPlans = $order->relationLoaded('productionPlans')
            ? $order->productionPlans->map(static fn ($plan): array => [
                'id' => (int) $plan->getKey(),
                'plan_number' => $plan->plan_number,
                'production_date_formatted' => $plan->production_date?->locale('id')->translatedFormat('d M Y'),
            ])->values()->all()
            : [];

        return [
            'id' => (int) $order->getKey(),
            'order_number' => $order->order_number,
            'customer_id' => (int) $order->customer_id,
            'status' => $status,
            'status_label' => $order->status_label,
            'order_date' => $order->order_date?->format('Y-m-d'),
            'order_date_formatted' => $order->order_date?->locale('id')->translatedFormat('d F Y'),
            'delivery_date' => $order->delivery_date?->format('Y-m-d'),
            'delivery_date_formatted' => $order->delivery_date?->locale('id')->translatedFormat('d F Y'),
            'total_amount' => (float) ($order->total_amount ?? 0),
            'formatted_total' => $order->formattedTotal(),
            'total_portions' => (int) $order->details->sum('quantity'),
            'notes' => $order->notes,
            'backdate_reason' => $order->backdate_reason,
            'created_at_formatted' => $order->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
            'updated_at_formatted' => $order->updated_at?->locale('id')->translatedFormat('d F Y, H:i'),
            'creator_name' => $order->creator?->name ?? 'Admin',
            'customer' => $order->customer ? [
                'id' => (int) $order->customer->getKey(),
                'name' => $order->customer->name,
                'phone' => $order->customer->phone,
                'email' => $order->customer->email,
                'address' => $order->customer->address,
                'is_active' => $order->customer->isActive(),
            ] : null,
            'details' => $details,
            'production_plans' => $productionPlans,
        ];
    }
}
