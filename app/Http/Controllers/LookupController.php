<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\SupplyOrder;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Pencarian cepat nomor pesanan/nota RS khusus internal Admin & Gudang tanpa data harga/biaya/invoice.
     */
    public function orders(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string'],
        ]);

        return response()->json([
            'data' => self::searchSupplyOrders(
                rawQuery: (string) ($validated['q'] ?? ''),
                limit: $request->integer('limit', 5),
            ),
        ]);
    }

    /**
     * @return list<array{
     *     id: int,
     *     order_number: string,
     *     nota_number: string|null,
     *     external_po_number: string|null,
     *     customer_name?: string,
     *     status: string
     * }>
     */
    public static function searchSupplyOrders(string $rawQuery, int $limit = 5, ?int $customerId = null): array
    {
        $q = mb_substr(trim($rawQuery), 0, 120);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $safeLimit = min(20, max(1, $limit));
        $like = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
        $pattern = "%{$escaped}%";
        $includeCustomer = $customerId === null;

        $query = SupplyOrder::query()
            ->select(['id', 'customer_id', 'order_number', 'nota_number', 'external_po_number', 'status'])
            ->when($includeCustomer, static fn (Builder $builder): Builder => $builder->with('customer:id,name'))
            ->when($customerId !== null, static fn (Builder $builder): Builder => $builder->where('customer_id', $customerId))
            ->where(static function (Builder $sub) use ($like, $pattern): void {
                $sub->whereRaw("order_number {$like} ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("nota_number {$like} ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("external_po_number {$like} ? ESCAPE '!'", [$pattern]);
            })
            ->latest('id')
            ->limit($safeLimit);

        return $query->get()->map(static function (SupplyOrder $order) use ($includeCustomer): array {
            $row = [
                'id' => (int) $order->id,
                'order_number' => (string) $order->order_number,
                'nota_number' => $order->nota_number !== null ? (string) $order->nota_number : null,
                'external_po_number' => $order->external_po_number !== null ? (string) $order->external_po_number : null,
                'status' => (string) $order->status,
            ];

            if ($includeCustomer) {
                $row['customer_name'] = $order->customer?->name ?? '-';
            }

            return $row;
        })->values()->all();
    }
}
