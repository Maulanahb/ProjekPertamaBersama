<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'snapshot_date',
    'scope_key',
    'customer_id',
    'po_incoming_count',
    'nota_final_count',
    'revenue_amount',
    'cogs_amount',
    'gross_profit_amount',
    'other_expense_amount',
    'estimated_net_profit',
    'inventory_value',
    'low_stock_sku_count',
    'is_cost_complete',
    'captured_at',
])]
class DailyOperationalSnapshot extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date',
            'po_incoming_count' => 'integer',
            'nota_final_count' => 'integer',
            'revenue_amount' => 'decimal:2',
            'cogs_amount' => 'decimal:2',
            'gross_profit_amount' => 'decimal:2',
            'other_expense_amount' => 'decimal:2',
            'estimated_net_profit' => 'decimal:2',
            'inventory_value' => 'decimal:2',
            'low_stock_sku_count' => 'integer',
            'is_cost_complete' => 'boolean',
            'captured_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
