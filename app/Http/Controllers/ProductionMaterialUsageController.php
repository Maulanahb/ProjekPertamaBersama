<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\MaterialRequestDetail;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Services\MaterialRequestFulfillmentService;
use App\Services\ProductionIngredientCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductionMaterialUsageController extends Controller
{
    public function __construct(
        protected ProductionIngredientCalculator $calculator
    ) {}

    /**
     * Menampilkan riwayat atau perbandingan pemakaian bahan riil untuk rencana produksi.
     */
    public function show(ProductionPlan $productionPlan): View
    {
        $productionPlan->load([
            'details.product',
            'materialUsages.ingredient',
            'materialUsages.recorder',
            'materialUsages.returnConfirmer',
        ]);

        $calculation = $this->calculator->calculateForPlan($productionPlan);

        $missingPriceIngredientIds = $productionPlan->materialUsages
            ->filter(fn (ProductionMaterialUsage $usage): bool => $usage->unit_cost === null)
            ->pluck('ingredient_id')
            ->filter()
            ->unique()
            ->all();

        $receivedCosts = Ingredient::latestReceivedUnitCosts($missingPriceIngredientIds);

        $totalPlannedCost = 0.0;
        $totalActualCost = 0.0;

        foreach ($productionPlan->materialUsages as $usage) {
            $hasSnapshot = $usage->unit_cost !== null && (float) $usage->unit_cost > 0;
            $resolvedUnitCost = $hasSnapshot
                ? (float) $usage->unit_cost
                : $usage->ingredient?->resolveEffectiveUnitCost($receivedCosts);

            $hasUnitCost = $resolvedUnitCost !== null && $resolvedUnitCost > 0;
            $effectiveCost = $hasUnitCost ? (float) $resolvedUnitCost : 0.0;

            $plannedCost = (float) $usage->planned_quantity * $effectiveCost;
            $actualCost = (float) $usage->actual_quantity * $effectiveCost;
            $costDiff = $actualCost - $plannedCost;

            $usage->setAttribute('display_unit_cost', $hasUnitCost ? round($effectiveCost, 2) : null);
            $usage->setAttribute('has_unit_cost', $hasUnitCost);
            $usage->setAttribute('planned_cost', $plannedCost);
            $usage->setAttribute('actual_cost', $actualCost);
            $usage->setAttribute('cost_difference', $costDiff);

            $totalPlannedCost += $plannedCost;
            $totalActualCost += $actualCost;
        }

        $costVariance = $totalActualCost - $totalPlannedCost;
        $efficiencyPercent = $totalPlannedCost > 0
            ? (($costVariance / $totalPlannedCost) * 100)
            : 0.0;

        return view('production-plans.material-usages.show', [
            'plan' => $productionPlan,
            'usages' => $productionPlan->materialUsages,
            'calculatedItems' => $calculation['items'],
            'totalPlannedCost' => $totalPlannedCost,
            'totalActualCost' => $totalActualCost,
            'costVariance' => $costVariance,
            'efficiencyPercent' => $efficiencyPercent,
        ]);
    }

    /**
     * Menampilkan formulir input pencatatan pemakaian bahan riil saat proses memasak.
     */
    public function create(Request $request, ProductionPlan $productionPlan): View
    {
        if (! $request->user()?->isProduksi()) {
            abort(403, 'Akses Ditolak: Hanya staf produksi yang dapat mencatat pemakaian bahan riil.');
        }

        $productionPlan->load(['details.product.recipeItems.ingredient', 'materialUsages']);

        $calculation = $this->calculator->calculateForPlan($productionPlan);
        $existingUsages = $productionPlan->materialUsages->keyBy('ingredient_id');

        // Satukan data terhitung dengan data yang mungkin sudah pernah disimpan
        $items = collect($calculation['items'])->map(function ($item) use ($existingUsages) {
            $existing = $existingUsages->get($item['ingredient']->id);

            return [
                'ingredient_id' => $item['ingredient']->id,
                'ingredient_name' => $item['ingredient']->name,
                'unit' => $item['unit'] ?? $item['ingredient']->unit,
                'planned_quantity' => (float) ($item['required_quantity'] ?? 0),
                'actual_quantity' => $existing ? (float) $existing->actual_quantity : (float) ($item['required_quantity'] ?? 0),
                'remaining_quantity' => $existing ? (float) $existing->remaining_quantity : 0.0,
                'waste_quantity' => $existing ? (float) $existing->waste_quantity : 0.0,
                'return_status' => $existing?->return_status ?? 'none',
                'notes' => $existing ? $existing->notes : '',
            ];
        })->values()->all();

        // Jika resep kosong, sediakan opsi bahan baku aktif untuk input manual
        $allIngredients = Ingredient::active()->orderBy('name')->get(['id', 'name', 'unit']);

        return view('production-plans.material-usages.create', [
            'plan' => $productionPlan,
            'items' => $items,
            'allIngredients' => $allIngredients,
        ]);
    }

    /**
     * Menyimpan data pemakaian bahan riil dan menghitung selisih efisiensi dapur.
     */
    public function store(Request $request, ProductionPlan $productionPlan): RedirectResponse
    {
        if (! $request->user()?->isProduksi()) {
            abort(403, 'Akses Ditolak: Hanya staf produksi yang dapat mencatat pemakaian bahan riil.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'exists:ingredients,id'],
            'items.*.planned_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.actual_quantity' => ['required', 'numeric', 'min:0'],
            'items.*.remaining_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.waste_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit' => ['required', 'string', 'max:50'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($validated, $productionPlan, $request) {
            $ingredientIds = collect($validated['items'])->pluck('ingredient_id')->unique()->all();
            $ingredients = Ingredient::query()->whereIn('id', $ingredientIds)->get()->keyBy('id');
            $receivedCosts = Ingredient::latestReceivedUnitCosts($ingredientIds);
            $existingUsages = ProductionMaterialUsage::query()
                ->where('production_plan_id', $productionPlan->id)
                ->whereIn('ingredient_id', $ingredientIds)
                ->get()
                ->keyBy('ingredient_id');

            $issuedByIngredient = MaterialRequestDetail::query()
                ->whereHas('materialRequest', fn ($q) => $q->where('production_plan_id', $productionPlan->id))
                ->whereIn('ingredient_id', $ingredientIds)
                ->selectRaw('ingredient_id, SUM(issued_quantity) as total_issued')
                ->groupBy('ingredient_id')
                ->pluck('total_issued', 'ingredient_id')
                ->map(fn ($v): float => (float) $v);

            foreach ($validated['items'] as $index => $item) {
                $ingredientId = (int) $item['ingredient_id'];
                $planned = (float) $item['planned_quantity'];
                $actual = (float) $item['actual_quantity'];
                $remaining = round((float) ($item['remaining_quantity'] ?? 0), 3);
                $waste = round((float) ($item['waste_quantity'] ?? 0), 3);
                $difference = round($actual - $planned, 3);
                $existing = $existingUsages->get($ingredientId);
                $ingredient = $ingredients->get($ingredientId);
                $issuedQty = (float) ($issuedByIngredient->get($ingredientId) ?? 0.0);
                $noteText = trim((string) ($item['notes'] ?? ''));
                $needsReview = false;

                if ($issuedQty > 0 && $actual > ($issuedQty + 0.0001)) {
                    if ($noteText === '') {
                        $ingName = $ingredient?->name ?? 'Bahan #'.$ingredientId;
                        throw ValidationException::withMessages([
                            "items.{$index}.notes" => "Pemakaian aktual {$ingName} ({$actual} {$item['unit']}) melebihi jumlah yang dikeluarkan Gudang ({$issuedQty} {$item['unit']}). Wajib mengisi catatan penjelasan.",
                        ]);
                    }
                    $needsReview = true;
                }

                if ($existing && $existing->unit_cost !== null && (float) $existing->unit_cost > 0) {
                    $snapshotCost = (float) $existing->unit_cost;
                } else {
                    $resolved = $ingredient?->resolveEffectiveUnitCost($receivedCosts);
                    $snapshotCost = ($resolved !== null && $resolved > 0) ? round($resolved, 2) : null;
                }

                $returnStatus = $existing?->return_status === 'returned'
                    ? 'returned'
                    : ($remaining > 0 ? 'pending_return' : 'none');

                ProductionMaterialUsage::updateOrCreate(
                    [
                        'production_plan_id' => $productionPlan->id,
                        'ingredient_id' => $ingredientId,
                    ],
                    [
                        'planned_quantity' => $planned,
                        'actual_quantity' => $actual,
                        'difference_quantity' => $difference,
                        'remaining_quantity' => $remaining,
                        'waste_quantity' => $waste,
                        'return_status' => $returnStatus,
                        'needs_review' => $needsReview,
                        'unit' => $item['unit'],
                        'unit_cost' => $snapshotCost,
                        'notes' => $noteText !== '' ? $noteText : null,
                        'recorded_by' => $request->user()->id,
                    ]
                );
            }
        });

        return redirect()
            ->route('production-plans.material-usages.show', $productionPlan)
            ->with('success', "Catatan pemakaian bahan riil untuk jadwal masak {$productionPlan->plan_code} berhasil disimpan.");
    }

    /**
     * Menampilkan daftar pengembalian sisa bahan layak pakai dari dapur ke gudang.
     */
    public function returnsIndex(Request $request): View
    {
        $status = (string) $request->input('status', 'pending_return');
        $allowedStatuses = ['pending_return', 'returned', 'rejected_return', 'all'];
        if (! in_array($status, $allowedStatuses, true)) {
            $status = 'pending_return';
        }

        $baseQuery = ProductionMaterialUsage::query()
            ->where(function ($q): void {
                $q->where('remaining_quantity', '>', 0)
                    ->orWhereIn('return_status', ['pending_return', 'returned', 'rejected_return']);
            });

        $rawCounts = (clone $baseQuery)
            ->selectRaw('return_status, COUNT(*) as total')
            ->groupBy('return_status')
            ->pluck('total', 'return_status');

        $counts = [
            'pending_return' => (int) ($rawCounts['pending_return'] ?? 0),
            'returned' => (int) ($rawCounts['returned'] ?? 0),
            'rejected_return' => (int) ($rawCounts['rejected_return'] ?? 0),
            'all' => (int) $rawCounts->sum(),
        ];

        $query = (clone $baseQuery)
            ->with([
                'productionPlan.materialRequests:id,production_plan_id,status',
                'ingredient:id,name,unit',
                'recorder:id,name',
                'returnConfirmer:id,name',
            ]);

        if ($status !== 'all') {
            $query->where('return_status', $status);
        }

        $returns = $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('material-returns.index', [
            'returns' => $returns,
            'currentStatus' => $status,
            'counts' => $counts,
        ]);
    }

    /**
     * Mengonfirmasi pengembalian sisa bahan layak pakai dari dapur ke stok gudang (khusus Gudang).
     */
    public function confirmReturn(
        Request $request,
        ProductionMaterialUsage $materialUsage,
        MaterialRequestFulfillmentService $fulfillmentService
    ): RedirectResponse {
        $user = $request->user();
        if (! $user || ! $user->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya petugas Gudang yang dapat mengonfirmasi pengembalian sisa bahan.');
        }

        $validated = $request->validate([
            'return_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $fulfillmentService->confirmMaterialReturn($materialUsage, $user, $validated['return_notes'] ?? null);

        if (str_contains((string) $request->headers->get('referer', ''), '/material-returns')) {
            return redirect()
                ->route('material-returns.index')
                ->with('success', 'Pengembalian sisa bahan berhasil dikonfirmasi dan ditambahkan kembali ke stok gudang.');
        }

        return redirect()
            ->route('production-plans.material-usages.show', $materialUsage->production_plan_id)
            ->with('success', 'Pengembalian sisa bahan berhasil dikonfirmasi dan ditambahkan kembali ke stok gudang.');
    }

    /**
     * Menolak pengembalian sisa bahan dari dapur (khusus Gudang; stok gudang tidak bertambah).
     */
    public function rejectReturn(
        Request $request,
        ProductionMaterialUsage $materialUsage,
        MaterialRequestFulfillmentService $fulfillmentService
    ): RedirectResponse {
        $user = $request->user();
        if (! $user || ! $user->isGudang()) {
            abort(403, 'Akses Ditolak: Hanya petugas Gudang yang dapat menolak pengembalian sisa bahan.');
        }

        $validated = $request->validate([
            'return_notes' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'return_notes.required' => 'Alasan penolakan pengembalian sisa bahan wajib diisi.',
            'return_notes.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        $fulfillmentService->rejectMaterialReturn($materialUsage, $user, (string) $validated['return_notes']);

        if (str_contains((string) $request->headers->get('referer', ''), '/material-returns')) {
            return redirect()
                ->route('material-returns.index')
                ->with('status', 'Pengembalian sisa bahan ditolak. Stok gudang tidak berubah.');
        }

        return redirect()
            ->route('production-plans.material-usages.show', $materialUsage->production_plan_id)
            ->with('status', 'Pengembalian sisa bahan ditolak. Stok gudang tidak berubah.');
    }
}
