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
        $user = $request->user();
        $canAccessWarehouse = (bool) $user?->canAccessWarehouse();
        $isAdmin = (bool) $user?->isAdmin();
        $isSuperAdmin = (bool) $user?->isSuperAdmin();

        $columns = ['id', 'name', 'category', 'unit'];
        if ($canAccessWarehouse) {
            $columns[] = 'current_stock';
            $columns[] = 'minimum_stock';
        }
        if ($isAdmin) {
            $columns[] = 'selling_price';
        }
        if ($isSuperAdmin) {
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
