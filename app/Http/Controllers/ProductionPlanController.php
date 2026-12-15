<?php

namespace App\Http\Controllers;

use App\Enums\ProductionPlanStatus;
use App\Http\Requests\StoreProductionPlanRequest;
use App\Http\Requests\UpdateProductionPlanRequest;
use App\Models\CateringOrder;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductionPlan;
use App\Models\ProductionPlanDetail;
use App\Services\ProductionIngredientCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductionPlanController extends Controller
{
    /**
     * Menampilkan daftar seluruh rencana produksi dapur dan jadwal memasak.
     */
    public function index(Request $request): View
    {
        $statusMap = [
            'scheduled' => 'scheduled',
            'in_progress' => 'in_progress',
            'completed' => 'completed',
            'draft' => 'draft',
            'cancelled' => 'cancelled',
            'dijadwalkan' => 'scheduled',
            'sedang dimasak' => 'in_progress',
            'selesai' => 'completed',
            'dibatalkan' => 'cancelled',
        ];

        $filterWarning = null;
        $productionDate = $request->input('production_date');
        $statusInput = $request->input('status');

        $baseQuery = ProductionPlan::query();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $baseQuery->where('plan_number', $like, "%{$search}%");
        }

        if ($request->filled('production_date')) {
            try {
                $parsedDate = Carbon::createFromFormat('Y-m-d', (string) $productionDate);
                if ($parsedDate && $parsedDate->format('Y-m-d') === $productionDate) {
                    $baseQuery->productionDate($productionDate);
                } else {
                    $filterWarning = 'Format tanggal produksi tidak valid. Gunakan format YYYY-MM-DD.';
                }
            } catch (\Throwable) {
                $filterWarning = 'Format tanggal produksi tidak valid. Gunakan format YYYY-MM-DD.';
            }
        }

        $rawStatusCounts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $statusCounts = [
            'all' => (int) $rawStatusCounts->sum(),
            'scheduled' => (int) ($rawStatusCounts[ProductionPlanStatus::Scheduled->value] ?? 0),
            'in_progress' => (int) ($rawStatusCounts[ProductionPlanStatus::InProgress->value] ?? 0),
            'completed' => (int) ($rawStatusCounts[ProductionPlanStatus::Completed->value] ?? 0),
        ];

        $query = (clone $baseQuery)
            ->with(['creator', 'cateringOrder:id,order_number', 'details.product'])
            ->withCount('details')
            ->withSum('details as total_portions', 'planned_quantity');

        $activeStatus = null;
        if ($request->filled('status')) {
            $normalizedStatus = strtolower(str_replace(['-', ' '], '_', trim((string) $statusInput)));
            if (isset($statusMap[$normalizedStatus])) {
                $activeStatus = $statusMap[$normalizedStatus];
                $query->where('status', $activeStatus);
            } else {
                $filterWarning = $filterWarning
                    ? $filterWarning.' Status rencana yang dipilih tidak valid.'
                    : 'Status rencana produksi yang dipilih tidak valid.';
            }
        }

        $sortDirection = strtolower((string) $request->input('sort', 'desc')) === 'asc' ? 'asc' : 'desc';

        $plans = $query->orderBy('production_date', $sortDirection)
            ->orderBy('id', $sortDirection)
            ->paginate(10)
            ->withQueryString();

        return view('production-plans.index', [
            'plans' => $plans,
            'statuses' => ProductionPlanStatus::cases(),
            'statusCounts' => $statusCounts,
            'currentSearch' => $request->input('search'),
            'currentStatus' => $activeStatus ?? $request->input('status'),
            'currentDate' => $productionDate,
            'currentSort' => $sortDirection,
            'filterWarning' => $filterWarning,
        ]);
    }

    /**
     * Menampilkan kalender visual jadwal masak dapur katering terpadu.
     */
    public function calendar(Request $request, ProductionIngredientCalculator $calculator): View
    {
        $month = (int) $request->input('month', now()->month);
        $year = (int) $request->input('year', now()->year);

        if ($month < 1 || $month > 12) {
            $month = (int) now()->month;
        }
        if ($year < 2020 || $year > 2040) {
            $year = (int) now()->year;
        }

        $currentDate = Carbon::createFromDate($year, $month, 1);
        $startOfMonth = $currentDate->copy()->startOfMonth();
        $endOfMonth = $currentDate->copy()->endOfMonth();

        // Rentang grid kalender (Senin s/d Minggu)
        $gridStart = $startOfMonth->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $endOfMonth->copy()->endOfWeek(Carbon::SUNDAY);

        $plans = ProductionPlan::query()
            ->with([
                'cateringOrder.customer',
                'details.product.recipeItems.ingredient',
                'materialRequests',
                'creator',
            ])
            ->whereBetween('production_date', [
                $gridStart->toDateString(),
                $gridEnd->toDateString(),
            ])
            ->orderBy('production_date')
            ->get();

        // Batch-load seluruh ingredient snapshot sekali saja untuk mencegah N+1 query per rencana di kalender
        $allSnapshotIngredientIds = [];
        foreach ($plans as $plan) {
            foreach ($plan->details as $detail) {
                if (is_array($detail->recipe_snapshot)) {
                    foreach ($detail->recipe_snapshot as $snap) {
                        $ingId = (int) ($snap['ingredient_id'] ?? 0);
                        if ($ingId > 0) {
                            $allSnapshotIngredientIds[$ingId] = $ingId;
                        }
                    }
                }
            }
        }
        $preloadedIngredients = $allSnapshotIngredientIds !== []
            ? Ingredient::withTrashed()->whereIn('id', array_values($allSnapshotIngredientIds))->get()->keyBy('id')
            : collect();

        // Hitung status kekurangan stok dan status MR terbaru pada setiap rencana tanpa N+1 query
        $planMeta = [];
        foreach ($plans as $plan) {
            $calc = $calculator->calculateForPlan($plan, $preloadedIngredients);
            $latestMr = $plan->materialRequests->sortByDesc('id')->first();
            $planMeta[$plan->id] = [
                'has_shortage' => (bool) ($calc['summary']['has_shortage'] ?? false),
                'shortage_count' => (int) ($calc['summary']['shortage_count'] ?? 0),
                'mr_status_label' => $latestMr?->statusLabel() ?? 'Belum Diajukan',
                'mr_status_tone' => $latestMr?->resolvedStatus()->tone() ?? 'gray',
            ];
        }

        // Muat pesanan katering terkonfirmasi / diproses pada rentang kalender (baik yang belum maupun sudah punya rencana)
        $confirmedOrders = CateringOrder::query()
            ->with([
                'customer:id,name',
                'details.product.recipeItems.ingredient',
                'productionPlans' => fn ($q) => $q->where('status', '!=', ProductionPlanStatus::Cancelled->value)->with('materialRequests'),
            ])
            ->whereIn('status', ['confirmed', 'processing'])
            ->whereBetween('delivery_date', [
                $gridStart->toDateString(),
                $gridEnd->toDateString(),
            ])
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        // Gunakan ulang produk + resep yang sudah ter-eager-load agar kalkulasi pesanan tidak memicu N+1
        $preloadedOrderProducts = $confirmedOrders
            ->flatMap(fn (CateringOrder $order) => $order->details->pluck('product'))
            ->filter()
            ->keyBy('id');

        $orderMeta = [];
        foreach ($confirmedOrders as $order) {
            $activePlan = $order->productionPlans->sortByDesc('id')->first();
            $orderItems = $order->details->map(fn ($d) => [
                'product_id' => $d->product_id,
                'planned_quantity' => (int) $d->quantity,
            ])->all();

            if ($activePlan && isset($planMeta[$activePlan->id])) {
                $hasShortage = $planMeta[$activePlan->id]['has_shortage'];
                $shortageCount = $planMeta[$activePlan->id]['shortage_count'];
                $mrLabel = $planMeta[$activePlan->id]['mr_status_label'];
            } else {
                $orderCalc = ! empty($orderItems) ? $calculator->calculateForItems($orderItems, $preloadedOrderProducts) : ['summary' => []];
                $hasShortage = (bool) ($orderCalc['summary']['has_shortage'] ?? false);
                $shortageCount = (int) ($orderCalc['summary']['shortage_count'] ?? 0);
                $latestMr = $activePlan?->materialRequests->sortByDesc('id')->first();
                $mrLabel = $latestMr?->statusLabel() ?? 'Belum Diajukan';
            }

            $orderMeta[$order->id] = [
                'active_plan' => $activePlan,
                'has_plan' => $activePlan !== null,
                'plan_status_label' => $activePlan?->status->label() ?? 'Belum Ada Rencana',
                'mr_status_label' => $mrLabel,
                'has_shortage' => $hasShortage,
                'shortage_count' => $shortageCount,
                'total_portions' => (int) $order->details->sum('quantity'),
                'menu_summary' => $order->details->map(fn ($d) => ($d->product?->name ?? 'Menu').' ('.(int) $d->quantity.')')->take(2)->implode(', '),
            ];
        }

        $plansByDate = $plans->groupBy(function ($plan) {
            return $plan->production_date ? $plan->production_date->format('Y-m-d') : '';
        });

        $unplannedOrdersByDate = $confirmedOrders
            ->filter(fn (CateringOrder $order): bool => $order->status === 'confirmed' && ! ($orderMeta[$order->id]['has_plan'] ?? false))
            ->groupBy(function (CateringOrder $order): string {
                return $order->delivery_date ? $order->delivery_date->format('Y-m-d') : '';
            });

        // Metrik ringkasan bulan terpilih
        $monthPlans = $plans->filter(function ($plan) use ($month, $year) {
            return $plan->production_date &&
                $plan->production_date->month === $month &&
                $plan->production_date->year === $year;
        });

        $monthOrders = $confirmedOrders->filter(function (CateringOrder $order) use ($month, $year): bool {
            return $order->delivery_date &&
                $order->delivery_date->month === $month &&
                $order->delivery_date->year === $year;
        });

        $totalPlans = $monthPlans->count();
        $totalPortions = (int) $monthPlans->sum(fn ($plan) => $plan->totalPlannedQuantity());
        $activeBatches = $monthPlans->whereIn('status', [
            ProductionPlanStatus::Scheduled,
            ProductionPlanStatus::InProgress,
        ])->count();
        $completedBatches = $monthPlans->where('status', ProductionPlanStatus::Completed)->count();
        $unplannedOrdersCount = $monthOrders->filter(fn (CateringOrder $o): bool => ! ($orderMeta[$o->id]['has_plan'] ?? false))->count();

        // Susun slot hari kalender
        $calendarDays = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $dateString = $cursor->format('Y-m-d');
            $calendarDays[] = [
                'date' => $cursor->copy(),
                'date_string' => $dateString,
                'is_current_month' => $cursor->month === $month,
                'is_today' => $cursor->isToday(),
                'day_number' => $cursor->day,
                'plans' => $plansByDate->get($dateString, collect()),
                'unplanned_orders' => $unplannedOrdersByDate->get($dateString, collect()),
            ];
            $cursor->addDay();
        }

        $prevDate = $currentDate->copy()->subMonth();
        $nextDate = $currentDate->copy()->addMonth();

        return view('production-plans.calendar', [
            'currentDate' => $currentDate,
            'calendarDays' => $calendarDays,
            'planMeta' => $planMeta,
            'orderMeta' => $orderMeta,
            'monthOrders' => $monthOrders,
            'unplannedOrdersCount' => $unplannedOrdersCount,
            'selectedMonth' => $month,
            'selectedYear' => $year,
            'prevMonth' => $prevDate->month,
            'prevYear' => $prevDate->year,
            'nextMonth' => $nextDate->month,
            'nextYear' => $nextDate->year,
            'totalPlans' => $totalPlans,
            'totalPortions' => $totalPortions,
            'activeBatches' => $activeBatches,
            'completedBatches' => $completedBatches,
        ]);
    }

    /**
     * Menampilkan formulir pembuatan rencana produksi baru.
     */
    public function create(Request $request): View
    {
        $selectedOrderId = $request->integer('catering_order_id') ?: null;

        $availableOrders = CateringOrder::query()
            ->with([
                'customer:id,name',
                'details.product' => fn ($q) => $q->withCount('recipeItems'),
            ])
            ->where('status', 'confirmed')
            ->whereDoesntHave('productionPlans', fn ($q) => $q->where('status', '!=', ProductionPlanStatus::Cancelled->value))
            ->orderBy('delivery_date')
            ->orderByDesc('id')
            ->get()
            ->map(function (CateringOrder $order): array {
                return [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer?->name ?? 'Pelanggan Umum',
                    'delivery_date' => $order->delivery_date?->format('Y-m-d'),
                    'delivery_date_label' => $order->delivery_date?->locale('id')->translatedFormat('d M Y') ?? '-',
                    'status_label' => $order->status_label,
                    'notes' => $order->notes ?? '',
                    'total_portions' => (int) $order->details->sum('quantity'),
                    'items' => $order->details->map(fn ($d) => [
                        'product_id' => $d->product_id,
                        'product_name' => $d->product?->name ?? 'Menu',
                        'recipe_items_count' => (int) ($d->product?->recipe_items_count ?? 0),
                        'planned_quantity' => (int) $d->quantity,
                        'notes' => $d->notes ?? '',
                    ])->values()->all(),
                ];
            })
            ->values();

        $suggestedPlanNumber = ProductionPlan::generatePlanNumber();
        $today = Carbon::today()->format('Y-m-d');
        $selectedOrder = $selectedOrderId ? $availableOrders->firstWhere('id', $selectedOrderId) : null;
        if (! $selectedOrder) {
            $selectedOrderId = null;
        }
        $defaultProductionDate = $selectedOrder['delivery_date'] ?? ($request->input('production_date') ?: $today);
        $defaultPlanDate = ($defaultProductionDate < $today) ? $defaultProductionDate : $today;

        return view('production-plans.create', [
            'availableOrders' => $availableOrders,
            'selectedOrderId' => $selectedOrderId,
            'suggestedPlanNumber' => $suggestedPlanNumber,
            'today' => $today,
            'defaultPlanDate' => $defaultPlanDate,
            'defaultProductionDate' => $defaultProductionDate,
        ]);
    }

    /**
     * Menyimpan rencana produksi dan rincian menu hidangan yang terkunci dari snapshot pesanan.
     */
    public function store(StoreProductionPlanRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $plan = DB::transaction(function () use ($request, $validated) {
            $order = CateringOrder::with(['details.product.recipeItems.ingredient'])
                ->lockForUpdate()
                ->findOrFail((int) $validated['catering_order_id']);

            $planNumber = ProductionPlan::generatePlanNumber(
                Carbon::parse($validated['plan_date'])
            );

            $initialStatus = isset($validated['status'])
                ? (ProductionPlanStatus::tryFrom((string) $validated['status']) ?? ProductionPlanStatus::Draft)
                : ProductionPlanStatus::Draft;

            $lockedProductionDate = $order->delivery_date?->format('Y-m-d') ?? $validated['production_date'];

            $productionPlan = ProductionPlan::create([
                'plan_number' => $planNumber,
                'catering_order_id' => $order->id,
                'plan_date' => $validated['plan_date'],
                'production_date' => $lockedProductionDate,
                'status' => $initialStatus,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $submittedNotesByProduct = collect($validated['items'] ?? [])
                ->mapWithKeys(fn ($row) => [(int) ($row['product_id'] ?? 0) => $row['notes'] ?? null]);

            // Gabungkan per product_id dari snapshot detail pesanan agar konsisten dengan validasi
            $groupedOrderDetails = $order->details->groupBy('product_id');

            foreach ($groupedOrderDetails as $productId => $detailRows) {
                $firstDetail = $detailRows->first();
                $product = $firstDetail?->product;
                $plannedQty = (int) $detailRows->sum('quantity');
                $snapshot = $product
                    ? ProductionPlanDetail::buildSnapshotAttributes($product, $plannedQty)
                    : [];

                $itemNote = $submittedNotesByProduct->get((int) $productId)
                    ?? $detailRows->pluck('notes')->filter()->implode('; ');

                $productionPlan->details()->create(array_merge([
                    'product_id' => (int) $productId,
                    'planned_quantity' => $plannedQty,
                    'notes' => $itemNote !== '' ? $itemNote : null,
                ], $snapshot));
            }

            return $productionPlan;
        });

        return redirect()
            ->route('production-plans.show', $plan)
            ->with('success', "Rencana produksi {$plan->plan_number} berhasil dibuat dari snapshot pesanan.");
    }

    /**
     * Menampilkan detail rencana produksi, komposisi menu, dan kalkulasi kebutuhan bahan baku otomatis.
     */
    public function show(ProductionPlan $productionPlan, ProductionIngredientCalculator $calculator): View
    {
        $productionPlan->load([
            'creator',
            'cateringOrder.customer',
            'materialRequests',
            'details.production',
            'details.product.recipeItems.ingredient',
        ]);

        $calculation = $calculator->calculateForPlan($productionPlan);

        return view('production-plans.show', [
            'plan' => $productionPlan,
            'calculation' => $calculation,
        ]);
    }

    /**
     * Menampilkan lembar kerja / laporan kebutuhan bahan baku rencana produksi untuk dapur & logistik gudang.
     */
    public function ingredients(ProductionPlan $productionPlan, ProductionIngredientCalculator $calculator): View
    {
        $productionPlan->load([
            'creator',
            'materialRequests',
            'details.production',
            'details.product.recipeItems.ingredient',
        ]);

        $calculation = $calculator->calculateForPlan($productionPlan);

        return view('production-plans.ingredients', [
            'plan' => $productionPlan,
            'calculation' => $calculation,
        ]);
    }

    /**
     * Preview kalkulasi kebutuhan bahan baku secara interaktif untuk simulasi menu & porsi.
     */
    public function calculatePreview(Request $request, ProductionIngredientCalculator $calculator): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.planned_quantity' => ['required', 'integer', 'min:1'],
        ]);

        $calculation = $calculator->calculateForItems($validated['items']);

        return response()->json($calculation);
    }

    /**
     * Menampilkan formulir edit rencana produksi.
     */
    public function edit(ProductionPlan $productionPlan): View|RedirectResponse
    {
        if ($productionPlan->isLockedForEdit()) {
            return redirect()
                ->route('production-plans.show', $productionPlan)
                ->with('error', 'Rencana produksi yang sudah selesai, dibatalkan, atau memiliki permintaan bahan/realisasi tidak dapat diubah lagi.');
        }

        $productionPlan->load(['details.product', 'cateringOrder.customer:id,name']);

        $hasRealization = $productionPlan->details()->whereHas('production')->exists();
        $allowedStatuses = collect(ProductionPlanStatus::cases())
            ->filter(fn (ProductionPlanStatus $s) => $s !== ProductionPlanStatus::Completed || $hasRealization || $productionPlan->status === ProductionPlanStatus::Completed)
            ->values()
            ->all();

        return view('production-plans.edit', [
            'plan' => $productionPlan,
            'statuses' => $allowedStatuses,
        ]);
    }

    /**
     * Memperbarui rencana produksi beserta rinciannya.
     */
    public function update(UpdateProductionPlanRequest $request, ProductionPlan $productionPlan): RedirectResponse
    {
        if ($productionPlan->isLockedForEdit()) {
            return redirect()
                ->route('production-plans.show', $productionPlan)
                ->with('error', 'Rencana produksi yang sudah selesai, dibatalkan, atau memiliki permintaan bahan/realisasi tidak dapat diubah lagi.');
        }

        $validated = $request->validated();

        if (
            ($validated['status'] ?? null) === ProductionPlanStatus::Draft->value
            && $productionPlan->status !== ProductionPlanStatus::Draft
        ) {
            return back()
                ->withErrors(['status' => 'Status rencana produksi tidak dapat dimundurkan kembali ke Draft.'])
                ->withInput();
        }

        if (
            ($validated['status'] ?? null) === ProductionPlanStatus::Completed->value
            && $productionPlan->status !== ProductionPlanStatus::Completed
            && ! $productionPlan->details()->whereHas('production')->exists()
        ) {
            return back()
                ->withErrors(['status' => 'Status tidak dapat diubah langsung ke Selesai sebelum realisasi masak dicatat di menu Realisasi Masak.'])
                ->withInput();
        }

        DB::transaction(function () use ($validated, $productionPlan) {
            if ($productionPlan->catering_order_id !== null) {
                $productionPlan->loadMissing(['cateringOrder', 'details']);
                $lockedDate = $productionPlan->cateringOrder?->delivery_date?->format('Y-m-d')
                    ?? $productionPlan->production_date?->format('Y-m-d')
                    ?? $validated['production_date'];

                $productionPlan->update([
                    'plan_date' => $validated['plan_date'],
                    'production_date' => $lockedDate,
                    'status' => $validated['status'],
                    'notes' => $validated['notes'] ?? null,
                ]);

                // Menu, porsi, dan snapshot resep tetap terkunci; hanya catatan per item yang boleh diperbarui
                $notesByProduct = collect($validated['items'] ?? [])
                    ->mapWithKeys(fn ($row) => [(int) ($row['product_id'] ?? 0) => $row['notes'] ?? null]);

                foreach ($productionPlan->details as $detail) {
                    if ($notesByProduct->has((int) $detail->product_id)) {
                        $detail->update(['notes' => $notesByProduct->get((int) $detail->product_id)]);
                    }
                }

                return;
            }

            // Rencana legacy tanpa catering_order_id: izinkan update jadwal/status/catatan tanpa menghapus snapshot menu
            $productionPlan->update([
                'plan_date' => $validated['plan_date'],
                'production_date' => $validated['production_date'],
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? null,
            ]);

            if (! empty($validated['items'])) {
                $productionPlan->details()->delete();

                $productIds = collect($validated['items'])->pluck('product_id')->unique()->all();
                $productsById = Product::with('recipeItems.ingredient')->whereIn('id', $productIds)->get()->keyBy('id');

                foreach ($validated['items'] as $item) {
                    $product = $productsById->get($item['product_id']);
                    $snapshot = $product
                        ? ProductionPlanDetail::buildSnapshotAttributes($product, (int) $item['planned_quantity'])
                        : [];

                    $productionPlan->details()->create(array_merge([
                        'product_id' => $item['product_id'],
                        'planned_quantity' => $item['planned_quantity'],
                        'notes' => $item['notes'] ?? null,
                    ], $snapshot));
                }
            }
        });

        return redirect()
            ->route('production-plans.show', $productionPlan)
            ->with('success', "Rencana produksi {$productionPlan->plan_number} berhasil diperbarui.");
    }

    /**
     * Menghapus rencana produksi.
     */
    public function destroy(ProductionPlan $productionPlan): RedirectResponse
    {
        if (! $productionPlan->canBeDeleted()) {
            return redirect()
                ->route('production-plans.show', $productionPlan)
                ->with('error', "Rencana produksi {$productionPlan->plan_number} tidak dapat dihapus. Hanya rencana berstatus Draft tanpa permintaan bahan, realisasi, atau pemakaian yang boleh dihapus.");
        }

        $planNumber = $productionPlan->plan_number;
        $productionPlan->details()->delete();
        $productionPlan->delete();

        return redirect()
            ->route('production-plans.index')
            ->with('success', "Rencana produksi {$planNumber} berhasil dihapus.");
    }

    /**
     * Memindahkan rencana produksi berstatus Dijadwalkan (scheduled) ke Sedang Dimasak (in_progress)
     * agar staf Produksi dapat langsung mengisi Realisasi Masak.
     */
    public function startCooking(Request $request, ProductionPlan $productionPlan): RedirectResponse
    {
        if (! $request->user()?->isProduksi()) {
            abort(403, 'Akses Ditolak: Hanya staf Produksi yang dapat memindahkan rencana ke tahap Realisasi Masak.');
        }

        if ($productionPlan->status === ProductionPlanStatus::InProgress) {
            return redirect()
                ->route('production-plans.realization.create', $productionPlan)
                ->with('info', "Rencana produksi {$productionPlan->plan_number} sudah berstatus Sedang Dimasak dan siap dicatat realisasinya.");
        }

        if ($productionPlan->status !== ProductionPlanStatus::Scheduled) {
            return redirect()
                ->route('production-plans.show', $productionPlan)
                ->with('warning', "Hanya rencana produksi berstatus Dijadwalkan yang dapat dipindahkan ke Realisasi Masak. Status saat ini: {$productionPlan->status->label()}.");
        }

        DB::transaction(function () use ($productionPlan): void {
            /** @var ProductionPlan $lockedPlan */
            $lockedPlan = ProductionPlan::query()
                ->where('id', $productionPlan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPlan->status === ProductionPlanStatus::Scheduled) {
                $lockedPlan->update(['status' => ProductionPlanStatus::InProgress]);

                if ($lockedPlan->catering_order_id) {
                    $order = CateringOrder::query()
                        ->where('id', $lockedPlan->catering_order_id)
                        ->lockForUpdate()
                        ->first();

                    if ($order && $order->status === 'confirmed') {
                        $order->update(['status' => 'processing']);
                    }
                }
            }
        });

        return redirect()
            ->route('production-plans.realization.create', $productionPlan)
            ->with('success', "Rencana produksi {$productionPlan->plan_number} berhasil dipindahkan ke Sedang Dimasak. Silakan catat realisasi masak.");
    }
}
