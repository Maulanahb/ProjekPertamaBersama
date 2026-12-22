<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OrderIntake;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderItem;
use App\Models\User;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SupplyOrderApiController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->isActive()) {
            abort(403, 'Akun dinonaktifkan oleh administrator.');
        }

        if (! $user->isCustomer() && ! $user->isAdmin()) {
            abort(403, 'Akses Ditolak: Hanya akun Portal RS atau Admin yang diizinkan membuat supply order melalui API.');
        }

        $rules = [
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'order_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:delivery_date'],
            'delivery_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => [
                'required',
                Rule::exists('ingredients', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ];

        if ($user->isAdmin()) {
            $rules['customer_id'] = ['required', Rule::exists('customers', 'id')->whereNull('deleted_at')];
        }

        $validated = $request->validate($rules);

        $customerId = $user->isCustomer()
            ? $user->customer_id
            : (int) $validated['customer_id'];

        if (! $customerId) {
            return response()->json([
                'message' => 'customer_id wajib ditentukan atau akun harus terikat ke profil rumah sakit.',
            ], 422);
        }

        if (! Customer::query()->whereKey($customerId)->where('is_active', true)->exists()) {
            abort(403, 'Profil rumah sakit tidak tersedia atau nonaktif.');
        }

        $period = Carbon::parse($validated['delivery_date'])->format('Y-m');

        $order = DB::transaction(function () use ($customerId, $validated, $user): SupplyOrder {
            $orderDate = $validated['order_date'] ?? today()->toDateString();
            $pricing = PricePeriodService::quote($orderDate, (int) $customerId);
            $ids = collect($validated['items'])->pluck('ingredient_id')->unique()->all();
            $ingredients = Ingredient::query()->whereIn('id', $ids)->get()->keyBy('id');

            $order = SupplyOrder::create([
                'order_number' => OrderIntake::poNumber(Customer::findOrFail($customerId), true),
                'customer_id' => (int) $customerId,
                'external_po_number' => $validated['external_po_number'] ?? null,
                'source_type' => 'api',
                'order_date' => $orderDate ?? now()->toDateString(),
                'delivery_date' => Carbon::parse($validated['delivery_date'])->toDateString(),
                'status' => 'pending',
                'notes' => $validated['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            foreach ($validated['items'] as $row) {
                /** @var Ingredient|null $ing */
                $ing = $ingredients->get((int) $row['ingredient_id']);
                if (! $ing instanceof Ingredient) {
                    continue;
                }
                $qty = round((float) $row['quantity'], 3);
                $sell = $pricing->price($ing->id, $ing->unit);
                $resolvedCost = $ing->resolvePilotUnitCost();
                $cost = $resolvedCost !== null ? round($resolvedCost, 2) : 0.0;
                $costSnapshot = $resolvedCost !== null ? round($resolvedCost, 4) : null;

                SupplyOrderItem::create([
                    'supply_order_id' => $order->id,
                    'price_period_id' => $pricing->id,
                    'ingredient_id' => $ing->id,
                    'raw_item_name' => $ing->name,
                    'unit' => $ing->unit,
                    'quantity' => $qty,
                    'unit_sell_price' => $sell,
                    'unit_cost_price' => $cost,
                    'unit_cost_snapshot' => $costSnapshot,
                    'subtotal_sell' => round($qty * $sell, 2),
                    'subtotal_cost' => round($qty * ($costSnapshot ?? 0.0), 2),
                    'is_cost_complete' => $resolvedCost !== null,
                    'notes' => $row['notes'] ?? null,
                ]);
            }

            $order->recalculateTotals();

            return $order->load('items');
        });

        return response()->json([
            'message' => 'Pesanan bahan baku berhasil diterima melalui API PT MAS.',
            'data' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_id' => $order->customer_id,
                'external_po_number' => $order->external_po_number,
                'delivery_date' => $order->delivery_date->toDateString(),
                'status' => $order->status,
                'total_sell_amount' => (float) $order->total_sell_amount,
                'items_count' => $order->items->count(),
            ],
        ], 201);
    }
}
