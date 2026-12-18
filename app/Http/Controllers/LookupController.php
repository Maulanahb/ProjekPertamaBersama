<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LookupController extends Controller
{
    /**
     * Pencarian server-side ringan untuk dropdown katalog bahan baku / SKU (maks. 50 item).
     */
    public function ingredients(Request $request): JsonResponse
    {
        $q = trim((string) $request->input('q', ''));
        $limit = min(50, max(5, $request->integer('limit', 25)));
        $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $isAdmin = (bool) $request->user()?->isAdmin();

        $columns = ['id', 'name', 'category', 'unit', 'current_stock', 'minimum_stock', 'selling_price'];
        if ($isAdmin) {
            $columns[] = 'standard_price';
        }

        $query = Ingredient::query()
            ->active()
            ->select($columns)
            ->orderBy('name');

        if ($q !== '') {
            $query->where('name', $like, "%{$q}%");
        }

        return response()->json([
            'data' => $query->limit($limit)->get(),
        ]);
    }
}
