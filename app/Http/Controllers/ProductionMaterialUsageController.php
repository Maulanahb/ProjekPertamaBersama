<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\MaterialRequestDetail;
use App\Models\ProductionMaterialUsage;
use App\Models\ProductionPlan;
use App\Services\ProductionIngredientCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductionMaterialUsageController extends Controller
{
    public function __construct(
        protected ProductionIngredientCalculator $calculator
    ) {}

    /**
     * Menampilkan riwayat atau perbandingan pemakaian bahan riil untuk rencana produksi.
     */
    public function show(ProductionPlan $productionPlan): InertiaResponse
    {
        $productionPlan->load([
            'materialUsages.ingredient',
            'materialUsages.recorder',
            'materialUsages.returnConfirmer',
        ]);

        $missingPriceIngredientIds = $productionPlan->materialUsages
            ->filter(fn (ProductionMaterialUsage $usage): bool => $usage->unit_cost === null)
            ->pluck('ingredient_id')
            ->filter()
            ->unique()
            ->all();

        $receivedCosts = Ingredient::latestReceivedUnitCosts($missingPriceIngredientIds);

        $usages = [];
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

            $usages[] = [
                'id' => $usage->id,
                'ingredient_name' => $usage->ingredient?->name,
                'unit' => $usage->unit,
                'planned_quantity' => (float) $usage->planned_quantity,
                'actual_quantity' => (float) $usage->actual_quantity,
                'remaining_quantity' => (float) $usage->remaining_quantity,
                'difference_quantity' => (float) $usage->difference_quantity,
                'needs_review' => (bool) $usage->needs_review,
                'notes' => $usage->notes,
                'recorder_name' => $usage->recorder?->name,
                'return_confirmer' => $usage->isReturned() ? $usage->returnConfirmer?->name : null,
                'display_unit_cost' => $hasUnitCost ? round($effectiveCost, 2) : null,
                'planned_cost' => $plannedCost,
                'actual_cost' => $actualCost,
                'cost_difference' => $costDiff,
            ];

            $totalPlannedCost += $plannedCost;
            $totalActualCost += $actualCost;
        }

        $costVariance = $totalActualCost - $totalPlannedCost;
        $efficiencyPercent = $totalPlannedCost > 0
            ? (($costVariance / $totalPlannedCost) * 100)
            : 0.0;

        return Inertia::render('ProductionPlans/MaterialUsages/Show', [
            'plan' => $this->serializePlan($productionPlan),
            'usages' => $usages,
            'totalPlannedCost' => $totalPlannedCost,
            'totalActualCost' => $totalActualCost,
            'costVariance' => $costVariance,
            'efficiencyPercent' => $efficiencyPercent,
        ]);
    }

    /**
     * Menampilkan formulir input pencatatan pemakaian bahan riil saat proses memasak.
     */
    public function create(Request $request, ProductionPlan $productionPlan): InertiaResponse
    {
        if (! $request->user()?->isProduksi()) {
            abort(403, 'Akses Ditolak: Hanya staf produksi yang dapat mencatat pemakaian bahan riil.');
        }

        $productionPlan->load(['details.product.recipeItems.ingredient', 'materialUsages']);

        $calculation = $this->calculator->calculateForPlan($productionPlan);
        $existingUsages = $productionPlan->materialUsages->keyBy('ingredient_id');

        // Satukan data terhitung dengan data yang mungkin sudah pernah disimpan
        $items = collect($calculation['items'])->map(static function (array $item) use ($existingUsages): array {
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

        return Inertia::render('ProductionPlans/MaterialUsages/Create', [
            'plan' => $this->serializePlan($productionPlan),
            'items' => $items,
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
     * Menampilkan daftar monitoring sisa bahan layak pakai dari dapur (read-only untuk Gudang & tim terkait).
     */
    public function returnsIndex(Request $request): InertiaResponse
    {
        $sort = $request->string('sort')->lower()->toString();
        $column = in_array($sort, ['remaining_quantity', 'updated_at', 'notes'], true) ? $sort : 'updated_at';
        $direction = $request->string('dir')->lower()->toString() === 'asc' ? 'asc' : 'desc';

        $returns = ProductionMaterialUsage::query()
            ->where('remaining_quantity', '>', 0)
            ->with([
                'productionPlan.materialRequests:id,production_plan_id,status',
                'ingredient:id,name,unit',
                'recorder:id,name',
            ])
            ->orderBy($column, $direction)
            ->orderBy('id', $direction)
            ->paginate(15)
            ->withQueryString()
            ->through(static function (ProductionMaterialUsage $usage): array {
                $plan = $usage->productionPlan;
                $latestRequestId = $plan?->materialRequests->max('id');

                return [
                    'id' => $usage->id,
                    'plan_id' => $usage->production_plan_id,
                    'plan_number' => $plan?->plan_number,
                    'mr_code' => $latestRequestId ? 'MR-'.str_pad((string) $latestRequestId, 4, '0', STR_PAD_LEFT) : null,
                    'ingredient_name' => $usage->ingredient?->name,
                    'remaining_quantity' => (float) $usage->remaining_quantity,
                    'unit' => $usage->unit,
                    'needs_review' => (bool) $usage->needs_review,
                    'recorder_name' => $usage->recorder?->name,
                    'updated_at' => $usage->updated_at?->locale('id')->translatedFormat('d M Y H:i'),
                    'notes' => $usage->notes,
                ];
            });

        return Inertia::render('MaterialReturns/Index', [
            'returns' => $returns,
            'filters' => ['sort' => $column, 'dir' => $direction],
        ]);
    }

    /**
     * @return array{id: int, plan_number: string, production_date: ?string}
     */
    private function serializePlan(ProductionPlan $plan): array
    {
        return [
            'id' => $plan->id,
            'plan_number' => $plan->plan_number ?? $plan->plan_code,
            'production_date' => ($plan->production_date ?? $plan->plan_date)?->format('d/m/Y'),
        ];
    }
}
