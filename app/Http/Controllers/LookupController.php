<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LookupController extends Controller
{
    /**
     * Pencarian server-side ringan untuk dropdown menu makanan (maks. 50 item).
     */
    public function products(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $limit = min(50, max(5, $request->integer('limit', 25)));
        $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = Product::query()
            ->active()
            ->select(['id', 'name', 'category', 'unit', 'selling_price'])
            ->withCount('recipeItems')
            ->orderBy('name');

        if ($q !== '') {
            $query->where('name', $like, "%{$q}%");
        }

        return response()->json([
            'data' => $query->limit($limit)->get(),
        ]);
    }

    /**
     * Pencarian server-side ringan untuk dropdown bahan baku (maks. 50 item).
     */
    public function ingredients(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $limit = min(50, max(5, $request->integer('limit', 25)));
        $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $query = Ingredient::query()
            ->active()
            ->select(['id', 'name', 'category', 'unit', 'current_stock', 'minimum_stock', 'price_per_unit'])
            ->orderBy('name');

        if ($q !== '') {
            $query->where('name', $like, "%{$q}%");
        }

        return response()->json([
            'data' => $query->limit($limit)->get(),
        ]);
    }
}
