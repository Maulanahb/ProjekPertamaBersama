<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProductRecipeRequest;
use App\Models\Ingredient;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductRecipeController extends Controller
{
    /**
     * Show the recipe builder form for the specified product.
     */
    public function edit(Request $request, Product $product): InertiaResponse
    {
        if (! $request->user()?->isProduksi()) {
            abort(403, 'Akses Ditolak: Hanya Staf Produksi yang dapat mengelola komposisi resep menu.');
        }

        $product->load(['recipeItems.ingredient']);

        $ingredients = Ingredient::query()
            ->active()
            ->orderBy('name')
            ->get(['id', 'name', 'unit', 'category', 'standard_price']);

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
                ];
            })
            ->values()
            ->all();

        $initialItems = $product->recipeItems->map(function ($item): array {
            $cleanQty = rtrim(rtrim(number_format(round((float) $item->quantity_per_unit, 4), 4, '.', ''), '0'), '.');

            return [
                'ingredient_id' => (string) $item->ingredient_id,
                'quantity_per_unit' => $cleanQty === '' ? '0' : $cleanQty,
                'unit' => $item->unit,
            ];
        })->values()->all();

        return Inertia::render('Products/Recipe', [
            'product' => [
                'id' => (int) $product->getKey(),
                'name' => $product->name,
                'unit' => $product->unit ?? 'porsi',
                'selling_price' => (float) ($product->selling_price ?? 0),
                'formatted_price' => $product->formattedPrice(),
                'calories' => (float) ($product->calories ?? 0),
            ],
            'availableIngredients' => $availableIngredients,
            'initialItems' => $initialItems,
        ]);
    }

    /**
     * Update the recipe composition for the specified product.
     */
    public function update(UpdateProductRecipeRequest $request, Product $product): RedirectResponse
    {
        if (! $request->user()?->isProduksi()) {
            abort(403, 'Akses Ditolak: Hanya Staf Produksi yang dapat memperbarui komposisi resep menu.');
        }

        $items = $request->validated('items') ?? [];

        DB::transaction(function () use ($product, $items): void {
            $syncData = [];
            foreach ($items as $item) {
                $syncData[$item['ingredient_id']] = [
                    'quantity_per_unit' => $item['quantity_per_unit'],
                    'unit' => $item['unit'],
                ];
            }

            $product->ingredients()->sync($syncData);
        });

        $count = count($items);
        $message = $count > 0
            ? "Komposisi resep untuk \"{$product->name}\" berhasil disimpan dengan {$count} jenis bahan baku."
            : "Komposisi resep untuk \"{$product->name}\" telah dikosongkan.";

        return redirect()
            ->route('products.show', $product)
            ->with('success', $message);
    }
}
