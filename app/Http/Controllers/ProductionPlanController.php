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
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductionPlanController extends Controller
{
    /**
     * Menampilkan daftar seluruh rencana produksi dapur dan jadwal memasak.
     */
    public function index(Request $request): InertiaResponse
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
            'draft' => (int) ($rawStatusCounts[ProductionPlanStatus::Draft->value] ?? 0),
            'cancelled' => (int) ($rawStatusCounts[ProductionPlanStatus::Cancelled->value] ?? 0),
        ];

        $query = (clone $baseQuery)
            ->with(['creator', 'cateringOrder:id,order_number', 'details.product', 'materialRequests', 'details.production', 'materialUsages'])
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

        $rawSort = strtolower(trim((string) $request->input('sort', '')));
        $allowedSorts = ['plan_number', 'production_date', 'status', 'created_at'];

        if (in_array($rawSort, ['asc', 'desc'], true)) {
            $sortColumn = 'production_date';
            $sortDir = $rawSort;
        } elseif (in_array($rawSort, $allowedSorts, true)) {
            $sortColumn = $rawSort;
            $sortDir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        } else {
            $sortColumn = 'production_date';
            $sortDir = strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        }

        $plans = $query->orderBy($sortColumn, $sortDir)
            ->orderBy('id', $sortDir)
            ->paginate(10)
            ->withQueryString()
            ->through(fn (ProductionPlan $plan): array => $this->serializePlanSummary($plan));

        return Inertia::render('ProductionPlans/Index', [
            'plans' => $plans,
            'statusCounts' => $statusCounts,
            'filterWarning' => $filterWarning,
            'filters' => [
                'search' => (string) $request->input('search', ''),
                'status' => (string) ($activeStatus ?? $request->input('status', '')),
                'production_date' => (string) ($productionDate ?? ''),
                'sort' => $sortColumn,
                'dir' => $sortDir,
            ],
        ]);
    }

    /**
     * Menampilkan kalender visual jadwal masak dapur katering terpadu.
     */
    public function calendar(Request $request, ProductionIngredientCalculator $calculator): InertiaResponse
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

        // Muat pesanan katering terkonfirmasi / diproses pada rentang kalender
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

        $preloadedOrderProducts = $confirmedOrders
            ->flatMap(fn (CateringOrder $order) => $order->details->pluck('product'))
            ->filter()
            ->keyBy('id');

        $orderMeta = [];
        foreach ($confirmedOrders as $order) {
            $activePlan = $order->productionPlans->sortByDesc('id')->first();
            $orderItems = $order->details->map(fn ($d): array => [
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
                'active_plan_id' => $activePlan ? (int) $activePlan->getKey() : null,
                'has_plan' => $activePlan !== null,
                'plan_status_label' => $activePlan?->status->label() ?? 'Belum Ada Rencana',
                'mr_status_label' => $mrLabel,
                'has_shortage' => $hasShortage,
                'shortage_count' => $shortageCount,
                'total_portions' => (int) $order->details->sum('quantity'),
                'menu_summary' => $order->details->map(fn ($d): string => ($d->product?->name ?? 'Menu').' ('.(int) $d->quantity.')')->take(2)->implode(', '),
            ];
        }

        $plansByDate = $plans->groupBy(static fn ($plan): string => $plan->production_date ? $plan->production_date->format('Y-m-d') : '');

        $unplannedOrdersByDate = $confirmedOrders
            ->filter(static fn (CateringOrder $order): bool => $order->status === 'confirmed' && ! ($orderMeta[$order->id]['has_plan'] ?? false))
            ->groupBy(static fn (CateringOrder $order): string => $order->delivery_date ? $order->delivery_date->format('Y-m-d') : '');

        $monthPlans = $plans->filter(static fn ($plan): bool => $plan->production_date !== null
            && $plan->production_date->month === $month
            && $plan->production_date->year === $year);

        $monthOrders = $confirmedOrders
            ->filter(static fn (CateringOrder $order): bool => $order->delivery_date !== null
                && $order->delivery_date->month === $month
                && $order->delivery_date->year === $year)
            ->values();

        $totalPlans = $monthPlans->count();
        $totalPortions = (int) $monthPlans->sum(static fn ($plan): int => $plan->totalPlannedQuantity());
        $activeBatches = $monthPlans->whereIn('status', [
            ProductionPlanStatus::Scheduled,
            ProductionPlanStatus::InProgress,
        ])->count();
        $completedBatches = $monthPlans->where('status', ProductionPlanStatus::Completed)->count();
        $unplannedOrdersCount = $monthOrders->filter(static fn (CateringOrder $o): bool => ! ($orderMeta[$o->id]['has_plan'] ?? false))->count();

        $calendarDays = [];
        $cursor = $gridStart->copy();
        $dayIdx = 0;
        while ($cursor->lte($gridEnd)) {
            $dateString = $cursor->format('Y-m-d');
            $dayPlans = $plansByDate->get($dateString, collect())->map(static function (ProductionPlan $plan) use ($planMeta): array {
                $pMeta = $planMeta[$plan->id] ?? [];

                return [
                    'id' => (int) $plan->getKey(),
                    'plan_number' => $plan->plan_number,
                    'status' => $plan->status instanceof \BackedEnum ? (string) $plan->status->value : (string) $plan->status,
                    'customer_name' => $plan->cateringOrder?->customer?->name ?? 'Dapur Umum',
                    'order_number' => $plan->cateringOrder?->order_number ?? '',
                    'total_portions' => $plan->totalPlannedQuantity(),
                    'menu_list' => $plan->details->map(static fn ($d): ?string => $d->product?->name)->filter()->take(2)->implode(', '),
                    'mr_status_label' => $pMeta['mr_status_label'] ?? 'Belum Diajukan',
                    'has_shortage' => (bool) ($pMeta['has_shortage'] ?? false),
                ];
            })->values()->all();

            $dayUnplanned = $unplannedOrdersByDate->get($dateString, collect())->map(static function (CateringOrder $uOrder) use ($orderMeta): array {
                $uMeta = $orderMeta[$uOrder->id] ?? [];

                return [
                    'id' => (int) $uOrder->getKey(),
                    'order_number' => $uOrder->order_number,
                    'customer_name' => $uOrder->customer?->name ?? 'Pelanggan',
                    'total_portions' => (int) ($uMeta['total_portions'] ?? 0),
                    'has_shortage' => (bool) ($uMeta['has_shortage'] ?? false),
                ];
            })->values()->all();

            $calendarDays[] = [
                'date_string' => $dateString,
                'month_short' => ($dayIdx === 0 || $cursor->day === 1) ? $cursor->locale('id')->translatedFormat('M') : null,
                'is_current_month' => $cursor->month === $month,
                'is_today' => $cursor->isToday(),
                'day_number' => $cursor->day,
                'plans' => $dayPlans,
                'unplanned_orders' => $dayUnplanned,
            ];
            $cursor->addDay();
            $dayIdx++;
        }

        $serializedMonthOrders = $monthOrders->map(static function (CateringOrder $ord) use ($orderMeta): array {
            $meta = $orderMeta[$ord->id] ?? [];

            return [
                'id' => (int) $ord->getKey(),
                'order_number' => $ord->order_number,
                'customer_name' => $ord->customer?->name ?? 'Pelanggan',
                'delivery_date_formatted' => $ord->delivery_date?->locale('id')->translatedFormat('d M Y') ?? '-',
                'total_portions' => (int) ($meta['total_portions'] ?? 0),
                'menu_summary' => (string) ($meta['menu_summary'] ?? ''),
                'has_plan' => (bool) ($meta['has_plan'] ?? false),
                'active_plan_id' => $meta['active_plan_id'] ?? null,
                'plan_status_label' => (string) ($meta['plan_status_label'] ?? 'Belum Ada Rencana'),
                'mr_status_label' => (string) ($meta['mr_status_label'] ?? 'Belum Diajukan'),
                'has_shortage' => (bool) ($meta['has_shortage'] ?? false),
                'shortage_count' => (int) ($meta['shortage_count'] ?? 0),
            ];
        })->values()->all();

        $prevDate = $currentDate->copy()->subMonth();
        $nextDate = $currentDate->copy()->addMonth();

        return Inertia::render('ProductionPlans/Calendar', [
            'monthName' => $currentDate->locale('id')->translatedFormat('F Y'),
            'calendarDays' => $calendarDays,
            'monthOrders' => $serializedMonthOrders,
            'unplannedOrdersCount' => $unplannedOrdersCount,
            'selectedMonth' => $month,
            'selectedYear' => $year,
            'currentMonth' => (int) now()->month,
            'currentYear' => (int) now()->year,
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
    public function create(Request $request): InertiaResponse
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
                    'id' => (int) $order->id,
                    'order_number' => $order->order_number,
                    'customer_name' => $order->customer?->name ?? 'Pelanggan Umum',
                    'delivery_date' => $order->delivery_date?->format('Y-m-d'),
                    'delivery_date_label' => $order->delivery_date?->locale('id')->translatedFormat('d M Y') ?? '-',
                    'status_label' => $order->status_label,
                    'notes' => $order->notes ?? '',
                    'total_portions' => (int) $order->details->sum('quantity'),
                    'items' => $order->details->map(static fn ($d): array => [
                        'product_id' => (int) $d->product_id,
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

        return Inertia::render('ProductionPlans/Create', [
            'availableOrders' => $availableOrders->all(),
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
    public function show(ProductionPlan $productionPlan, ProductionIngredientCalculator $calculator): InertiaResponse
    {
        $productionPlan->load([
            'creator',
            'cateringOrder.customer',
            'materialRequests',
            'materialUsages',
            'details.production',
            'details.product.recipeItems.ingredient',
        ]);

        $calculation = $calculator->calculateForPlan($productionPlan);

        return Inertia::render('ProductionPlans/Show', [
            'plan' => $this->serializePlanDetail($productionPlan),
            'calculation' => $calculation,
        ]);
    }

    /**
     * Menampilkan lembar kerja / laporan kebutuhan bahan baku rencana produksi untuk dapur & logistik gudang.
     */
    public function ingredients(Request $request, ProductionPlan $productionPlan, ProductionIngredientCalculator $calculator): InertiaResponse
    {
        $productionPlan->load([
            'creator',
            'materialRequests.approvedBy',
            'details.production',
            'details.product.recipeItems.ingredient',
        ]);

        $calculation = $calculator->calculateForPlan($productionPlan);
        $user = $request->user();

        $defaultGudang = $productionPlan->materialRequests->firstWhere('status', 'approved')?->approvedBy?->name
            ?? $productionPlan->materialRequests->first()?->approvedBy?->name
            ?? '';
        $defaultDapur = ($user?->isProduksi())
            ? (string) $user->name
            : ($productionPlan->creator?->name ?? '');
        $defaultKepala = $productionPlan->creator?->name ?? $user?->name ?? '';

        return Inertia::render('ProductionPlans/Ingredients', [
            'plan' => $this->serializePlanDetail($productionPlan),
            'calculation' => $calculation,
            'printedAt' => now()->locale('id')->translatedFormat('d F Y H:i'),
            'defaultSignatures' => [
                'staffGudang' => $defaultGudang,
                'timDapur' => $defaultDapur,
                'kepalaProduksi' => $defaultKepala,
            ],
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
    public function edit(ProductionPlan $productionPlan): InertiaResponse|RedirectResponse
    {
        if ($productionPlan->isLockedForEdit()) {
            return redirect()
                ->route('production-plans.show', $productionPlan)
                ->with('error', 'Rencana produksi yang sudah selesai, dibatalkan, atau memiliki permintaan bahan/realisasi tidak dapat diubah lagi.');
        }

        $productionPlan->load(['details.product', 'cateringOrder.customer:id,name']);

        $hasRealization = $productionPlan->details()->whereHas('production')->exists();
        $allowedStatuses = collect(ProductionPlanStatus::cases())
            ->filter(fn (ProductionPlanStatus $s): bool => $s !== ProductionPlanStatus::Completed || $hasRealization || $productionPlan->status === ProductionPlanStatus::Completed)
            ->map(static fn (ProductionPlanStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
            ])
            ->values()
            ->all();

        return Inertia::render('ProductionPlans/Edit', [
            'plan' => [
                'id' => (int) $productionPlan->getKey(),
                'plan_number' => $productionPlan->plan_number,
                'catering_order_id' => $productionPlan->catering_order_id ? (int) $productionPlan->catering_order_id : null,
                'plan_date' => $productionPlan->plan_date?->format('Y-m-d') ?? '',
                'production_date' => $productionPlan->production_date?->format('Y-m-d') ?? '',
                'status' => $productionPlan->status instanceof \BackedEnum ? (string) $productionPlan->status->value : (string) $productionPlan->status,
                'notes' => $productionPlan->notes ?? '',
                'total_planned' => $productionPlan->totalPlannedQuantity(),
                'catering_order' => $productionPlan->cateringOrder ? [
                    'id' => (int) $productionPlan->cateringOrder->getKey(),
                    'order_number' => $productionPlan->cateringOrder->order_number,
                    'customer_name' => $productionPlan->cateringOrder->customer?->name ?? 'Pelanggan',
                ] : null,
                'details' => $productionPlan->details->map(static fn ($detail): array => [
                    'id' => (int) $detail->getKey(),
                    'product_id' => (int) $detail->product_id,
                    'product_name' => $detail->resolvedProductName(),
                    'planned_quantity' => (int) $detail->planned_quantity,
                    'notes' => $detail->notes ?? '',
                ])->values()->all(),
            ],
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

    /**
     * Serialisasi ringkas ProductionPlan untuk tabel Index.
     *
     * @return array<string, mixed>
     */
    private function serializePlanSummary(ProductionPlan $plan): array
    {
        $status = $plan->status instanceof \BackedEnum ? (string) $plan->status->value : (string) $plan->status;

        return [
            'id' => (int) $plan->getKey(),
            'plan_number' => $plan->plan_number,
            'plan_date_formatted' => $plan->plan_date?->format('d/m/Y'),
            'production_date_formatted' => $plan->production_date?->locale('id')->translatedFormat('l, d M Y'),
            'notes' => $plan->notes,
            'status' => $status,
            'total_portions' => $plan->totalPlannedQuantity(),
            'details_count' => (int) ($plan->details_count ?? $plan->details->count()),
            'preview_menus' => $plan->details->take(3)->map(static fn ($d): array => [
                'name' => $d->product?->name ?? 'Menu tidak ditemukan',
                'planned_quantity' => (int) $d->planned_quantity,
            ])->values()->all(),
            'creator_name' => $plan->creator?->name ?? 'Sistem',
            'creator_role' => $plan->creator?->role?->value ?? '-',
            'created_at_formatted' => $plan->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
            'can_edit' => ! $plan->isLockedForEdit(),
            'can_delete' => $plan->canDelete(),
        ];
    }

    /**
     * Serialisasi lengkap ProductionPlan untuk halaman Show & Ingredients.
     *
     * @return array<string, mixed>
     */
    private function serializePlanDetail(ProductionPlan $plan): array
    {
        $status = $plan->status instanceof \BackedEnum ? (string) $plan->status->value : (string) $plan->status;
        $totPlanned = $plan->totalPlannedQuantity();
        $totActual = $plan->totalActualQuantity();

        $activeMr = $plan->materialRequests
            ->filter(static fn ($mr): bool => ! $mr->isRejected())
            ->sortByDesc('id')
            ->first();
        $pendingMr = $activeMr && ! $activeMr->isFulfilled() ? $activeMr : null;
        $approvedMr = $activeMr && $activeMr->isFulfilled() ? $activeMr : null;
        $rejectedMr = $plan->materialRequests
            ->filter(static fn ($mr): bool => $mr->isRejected())
            ->sortByDesc('id')
            ->first();

        $missingRecipes = $plan->details
            ->filter(static fn ($d): bool => $d->product !== null && $d->product->recipeItems->isEmpty())
            ->map(static fn ($d): array => [
                'product_id' => (int) $d->product->getKey(),
                'product_name' => $d->product->name,
            ])
            ->values()
            ->all();

        $serializeMr = static fn ($mr): ?array => $mr ? [
            'id' => (int) $mr->getKey(),
            'code' => '#MR-'.str_pad((string) $mr->getKey(), 4, '0', STR_PAD_LEFT),
            'status_label' => $mr->statusLabel(),
            'tone' => $mr->resolvedStatus()->tone(),
            'rejection_reason' => $mr->rejection_reason,
        ] : null;

        return [
            'id' => (int) $plan->getKey(),
            'plan_number' => $plan->plan_number,
            'status' => $status,
            'plan_date_formatted' => $plan->plan_date?->locale('id')->translatedFormat('d F Y'),
            'production_date_formatted' => $plan->production_date?->locale('id')->translatedFormat('l, d F Y'),
            'created_at_relative' => $plan->created_at?->locale('id')->diffForHumans(),
            'notes' => $plan->notes,
            'creator_name' => $plan->creator?->name ?? 'Sistem',
            'total_planned' => $totPlanned,
            'total_actual' => $totActual,
            'realize_percent' => $totPlanned > 0 ? min(100, (int) round(($totActual / $totPlanned) * 100)) : 0,
            'can_edit' => $plan->canEdit(),
            'can_delete' => $plan->canDelete(),
            'can_submit_mr' => $plan->canSubmitMaterialRequest(),
            'missing_recipes' => $missingRecipes,
            'pending_mr' => $serializeMr($pendingMr),
            'approved_mr' => $serializeMr($approvedMr),
            'rejected_mr' => $serializeMr($rejectedMr),
            'catering_order' => $plan->cateringOrder ? [
                'id' => (int) $plan->cateringOrder->getKey(),
                'order_number' => $plan->cateringOrder->order_number,
                'customer_name' => $plan->cateringOrder->customer?->name ?? 'Pelanggan',
                'delivery_date_formatted' => $plan->cateringOrder->delivery_date?->locale('id')->translatedFormat('d M Y'),
            ] : null,
            'details' => $plan->details->map(static fn ($detail): array => [
                'id' => (int) $detail->getKey(),
                'product_id' => (int) $detail->product_id,
                'has_product' => $detail->product !== null,
                'product_name' => $detail->resolvedProductName(),
                'product_unit' => $detail->product?->unit ?? 'porsi',
                'selling_price' => (float) $detail->resolvedSellingPrice(),
                'recipe_items_count' => $detail->product ? $detail->product->recipeItems->count() : 0,
                'planned_quantity' => (int) $detail->planned_quantity,
                'notes' => $detail->notes,
            ])->values()->all(),
        ];
    }
}
