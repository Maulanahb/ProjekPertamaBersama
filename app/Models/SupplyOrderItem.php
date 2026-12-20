<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
        'subtotal_sell',
        'subtotal_cost',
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
            'subtotal_sell' => 'decimal:2',
            'subtotal_cost' => 'decimal:2',
            'has_price_discrepancy' => 'boolean',
        ];
    }

    public function effectiveQuantity(): float
    {
        return $this->delivered_quantity !== null
            ? (float) $this->delivered_quantity
            : (float) $this->quantity;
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
