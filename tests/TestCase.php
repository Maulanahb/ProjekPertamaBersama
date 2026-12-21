<?php

namespace Tests;

use App\Models\Ingredient;
use App\Models\SupplyOrder;
use App\Models\User;
use App\Services\PtMas\PricePeriodService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** @param array<int,int> $prices */
    protected function publishTestPrices(array $prices): void
    {
        $items = Ingredient::whereIn('id', array_keys($prices))->get();
        $rows = $items->mapWithKeys(fn ($item): array => [$item->id => ['name' => $item->name, 'unit' => $item->unit, 'price' => $prices[$item->id]]]);
        DB::table('price_periods')->insert([
            'starts_on' => '2026-01-01', 'ends_on' => '2030-12-31', 'published_at' => now(), 'prices' => $rows->toJson(),
        ]);
    }

    protected function createPendingOrder(User $user, Ingredient $item, float $qty, string $deliveryDate): void
    {
        $this->actingAs($user);
        $period = PricePeriodService::quote(today()->toDateString());
        $price = $period->price($item->id, $item->unit);
        $cost = $item->resolvePilotUnitCost();
        $order = SupplyOrder::create([
            'order_number' => SupplyOrder::generateOrderNumber(),
            'customer_id' => $user->customer_id, 'order_date' => today(), 'delivery_date' => $deliveryDate,
            'source_type' => 'portal', 'status' => 'pending', 'created_by' => $user->id,
        ]);
        $order->items()->create([
            'ingredient_id' => $item->id, 'raw_item_name' => $item->name, 'unit' => $item->unit,
            'quantity' => $qty, 'price_period_id' => $period->id, 'unit_sell_price' => $price,
            'unit_cost_price' => $cost ?? 0, 'unit_cost_snapshot' => $cost, 'is_cost_complete' => $cost !== null,
            'subtotal_sell' => $qty * $price, 'subtotal_cost' => $qty * ($cost ?? 0),
        ]);
        $order->recalculateTotals();
    }
}
