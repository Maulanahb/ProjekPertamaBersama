<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Ingredient;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductController extends Controller
{
    /**
     * Tolak akses tulis Menu & Nilai Gizi dari selain Staf Produksi.
     */
    private function authorizeProduksi(?Request $request = null): void
    {
        $user = ($request ?? request())->user();
        if (! $user || ! $user->isProduksi()) {
            abort(403, 'Akses Ditolak: Hanya Staf Produksi yang dapat mengelola Menu & Nilai Gizi.');
        }
    }

    /**
     * Satuan takaran menu standar.
     *
     * @var list<string>
     */
    public const COMMON_UNITS = [
        'porsi',
        'box',
        'pax',
        'paket',
        'gelas',
    ];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): InertiaResponse
    {
        $query = Product::query();

        if ($request->filled('search')) {
            $search = strtolower($request->string('search')->trim());
            $query->where(function ($q) use ($search): void {
                $q->whereRaw('LOWER(name) LIKE ?', ["%{$search}%"])
                    ->orWhereRaw('LOWER(description) LIKE ?', ["%{$search}%"]);
            });
        }

        if ($request->filled('status')) {
            $status = $request->string('status')->toString();
            if ($status === 'active') {
                $query->where('is_active', true);
            } elseif ($status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $allowedSorts = ['name', 'selling_price', 'calories', 'is_active', 'created_at'];
        $sort = in_array($request->query('sort'), $allowedSorts, true)
            ? (string) $request->query('sort')
            : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $products = $query->withCount('recipeItems')
            ->orderBy($sort, $dir)
            ->orderBy('id', 'asc')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (Product $product): array => $this->serializeProduct($product));

        return Inertia::render('Products/Index', [
            'products' => $products,
            'filters' => [
                'search' => (string) $request->query('search', ''),
                'status' => (string) $request->query('status', ''),
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request): InertiaResponse
    {
        $this->authorizeProduksi($request);

        $ingredients = Ingredient::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'category', 'standard_price', 'calories', 'protein', 'fat', 'carbohydrates']);

        $receivedCosts = Ingredient::latestReceivedUnitCosts($ingredients->pluck('id')->all());

        $availableIngredients = $ingredients
            ->map(function (Ingredient $ing) use ($receivedCosts): array {
                $resolvedCost = $ing->resolveEffectiveUnitCost($receivedCosts);

                return [
                    'id' => (int) $ing->id,
                    'name' => $ing->name,
                    'unit' => $ing->unit,
                    'category' => $ing->category,
                    'unit_cost' => $resolvedCost !== null ? round($resolvedCost, 2) : null,
                    'calories' => (float) ($ing->calories ?? 0),
                    'protein' => (float) ($ing->protein ?? 0),
                    'fat' => (float) ($ing->fat ?? 0),
                    'carbohydrates' => (float) ($ing->carbohydrates ?? 0),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Products/Create', [
            'commonUnits' => self::COMMON_UNITS,
            'availableIngredients' => $availableIngredients,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request): RedirectResponse
    {
        $this->authorizeProduksi($request);

        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);
        $data['is_active'] = $request->boolean('is_active');

        $product = DB::transaction(function () use ($data, $items): Product {
            $product = Product::create($data);

            $syncData = [];
            foreach ($items as $item) {
                $syncData[(int) $item['ingredient_id']] = [
                    'quantity_per_unit' => $item['quantity_per_unit'],
                    'unit' => $item['unit'],
                ];
            }

            $product->ingredients()->sync($syncData);

            return $product;
        });

        $ingredientCount = count($items);

        return redirect()
            ->route('products.index')
            ->with('success', "Menu makanan \"{$product->name}\" berhasil ditambahkan beserta {$ingredientCount} komposisi bahan baku.");
    }

    /**
     * Display the specified resource.
     */
    public function show(Product $product): InertiaResponse
    {
        $product->load('recipeItems.ingredient');
        $hppBreakdown = $product->calculateHppBreakdown();

        return Inertia::render('Products/Show', [
            'product' => $this->serializeProduct($product, true),
            'hppBreakdown' => $hppBreakdown,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, Product $product): InertiaResponse
    {
        $this->authorizeProduksi($request);
        $product->load('recipeItems.ingredient');

        return Inertia::render('Products/Edit', [
            'product' => $this->serializeProduct($product, true),
            'commonUnits' => self::COMMON_UNITS,
            'hppBreakdown' => $product->calculateHppBreakdown(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->authorizeProduksi($request);

        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        $product->update($data);

        return redirect()
            ->route('products.index')
            ->with('success', "Data menu \"{$product->name}\" berhasil diperbarui.");
    }

    /**
     * Toggle active/inactive status.
     */
    public function toggleStatus(Request $request, Product $product): RedirectResponse
    {
        $this->authorizeProduksi($request);
        $product->update(['is_active' => ! $product->is_active]);

        $statusText = $product->is_active ? 'diaktifkan kembali' : 'dinonaktifkan';

        return redirect()
            ->route('products.index')
            ->with('success', "Status menu \"{$product->name}\" berhasil {$statusText}.");
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->authorizeProduksi($request);
        $hasRelations = false;

        if (Schema::hasTable('catering_order_details') && DB::table('catering_order_details')->where('product_id', $product->id)->exists()) {
            $hasRelations = true;
        }

        if (Schema::hasTable('product_ingredients') && DB::table('product_ingredients')->where('product_id', $product->id)->exists()) {
            $hasRelations = true;
        }

        if (Schema::hasTable('production_plan_details') && DB::table('production_plan_details')->where('product_id', $product->id)->exists()) {
            $hasRelations = true;
        }

        if (Schema::hasTable('productions')) {
            $hasProductionDirect = Schema::hasColumn('productions', 'product_id')
                && DB::table('productions')->where('product_id', $product->id)->exists();

            $hasProductionViaPlan = Schema::hasTable('production_plan_details')
                && DB::table('productions')->whereIn('production_plan_detail_id', function ($query) use ($product): void {
                    $query->select('id')->from('production_plan_details')->where('product_id', $product->id);
                })->exists();

            if ($hasProductionDirect || $hasProductionViaPlan) {
                $hasRelations = true;
            }
        }

        if ($hasRelations) {
            $product->update(['is_active' => false]);

            return redirect()
                ->route('products.index')
                ->with('warning', "Menu \"{$product->name}\" memiliki riwayat pesanan/produksi terkait sehingga dinonaktifkan (bukan dihapus) agar riwayat operasional tetap utuh.");
        }

        $product->delete();

        return redirect()
            ->route('products.index')
            ->with('success', "Menu \"{$product->name}\" berhasil dihapus.");
    }

    /**
     * Serialisasi eksplisit Product (dan opsional recipeItems) untuk Inertia.
     *
     * @return array<string, mixed>
     */
    private function serializeProduct(Product $product, bool $includeRecipeItems = false): array
    {
        $data = [
            'id' => (int) $product->getKey(),
            'name' => $product->name,
            'unit' => $product->unit ?? 'porsi',
            'selling_price' => (float) ($product->selling_price ?? 0),
            'formatted_price' => $product->formattedPrice(),
            'description' => $product->description,
            'calories' => (float) ($product->calories ?? 0),
            'protein' => (float) ($product->protein ?? 0),
            'fat' => (float) ($product->fat ?? 0),
            'carbohydrates' => (float) ($product->carbohydrates ?? 0),
            'dietary_fiber' => (float) ($product->dietary_fiber ?? 0),
            'is_active' => $product->isActive(),
            'recipe_items_count' => $includeRecipeItems
                ? $product->recipeItems->count()
                : (int) ($product->recipe_items_count ?? 0),
            'created_at_formatted' => $product->created_at?->locale('id')->translatedFormat('d F Y, H:i'),
            'updated_at_formatted' => $product->updated_at?->locale('id')->translatedFormat('d F Y, H:i'),
        ];

        if ($includeRecipeItems) {
            $data['recipe_items'] = $product->recipeItems->map(static fn ($item): array => [
                'id' => (int) $item->id,
                'ingredient_id' => (int) $item->ingredient_id,
                'quantity_per_unit' => (float) $item->quantity_per_unit,
                'unit' => $item->unit,
                'ingredient' => $item->ingredient ? [
                    'id' => (int) $item->ingredient->id,
                    'name' => $item->ingredient->name,
                    'category' => $item->ingredient->category,
                    'unit' => $item->ingredient->unit,
                ] : null,
            ])->values()->all();
        }

        return $data;
    }
}
