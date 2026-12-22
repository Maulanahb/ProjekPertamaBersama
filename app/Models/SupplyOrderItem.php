<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class SupplyOrderItem extends Model
{
    protected $fillable = [
        'supply_order_id',
        'price_period_id',
        'ingredient_id',
        'raw_item_name',
        'unit',
        'quantity',
        'delivered_quantity',
        'po_unit_price',
        'unit_sell_price',
        'unit_cost_price',
        'unit_cost_snapshot',
        'subtotal_sell',
        'subtotal_cost',
        'is_cost_complete',
        'has_price_discrepancy',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'delivered_quantity' => 'decimal:3',
            'po_unit_price' => 'decimal:2',
            'unit_sell_price' => 'decimal:2',
            'unit_cost_price' => 'decimal:2',
            'unit_cost_snapshot' => 'decimal:4',
            'subtotal_sell' => 'decimal:2',
            'subtotal_cost' => 'decimal:2',
            'is_cost_complete' => 'boolean',
            'has_price_discrepancy' => 'boolean',
        ];
    }

    public static function reservations(array $ingredientIds, ?int $exceptOrder = null): array
    {
        return self::query()->whereIn('ingredient_id', $ingredientIds)
            ->when($exceptOrder, fn ($query) => $query->where('supply_order_id', '!=', $exceptOrder))
            ->whereHas('supplyOrder', fn ($query) => $query->whereIn('status', ['confirmed', 'preparing']))
            ->groupBy('ingredient_id')->selectRaw('ingredient_id, SUM(reserved_quantity) as reserved')
            ->pluck('reserved', 'ingredient_id')->all();
    }

    public function trimReceiptAllocations(float $limit): void
    {
        $query = DB::table('receipt_allocations')->where('supply_order_item_id', $this->id);
        foreach ($query->orderBy('id')->lockForUpdate()->get() as $allocation) {
            $keep = min($limit, (float) $allocation->quantity);
            if ($keep <= 0) {
                (clone $query)->where('id', $allocation->id)->delete();
            } elseif ($keep < $allocation->quantity) {
                (clone $query)->where('id', $allocation->id)->update(['quantity' => $keep, 'updated_at' => now()]);
            }
            $limit = round($limit - $keep, 3);
        }
    }

    public function orderedSubtotal(): float
    {
        return round((float) $this->quantity * (float) $this->unit_sell_price, 2);
    }

    public function effectiveQuantity(): float
    {
        return $this->delivered_quantity !== null
            ? (float) $this->delivered_quantity
            : (float) $this->quantity;
    }

    public function resolvedUnitCost(): ?float
    {
        if (! (bool) ($this->is_cost_complete ?? true)) {
            return null;
        }

        if ($this->unit_cost_snapshot !== null) {
            return (float) $this->unit_cost_snapshot;
        }

        return (float) $this->unit_cost_price > 0 ? (float) $this->unit_cost_price : null;
    }

    public function hasCompleteCost(bool $useOrderedQuantity = false): bool
    {
        $quantity = $useOrderedQuantity ? (float) $this->quantity : $this->effectiveQuantity();
        if ($quantity <= 0.0001) {
            return true;
        }

        return $this->resolvedUnitCost() !== null;
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class, 'supply_order_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
