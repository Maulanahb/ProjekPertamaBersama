<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerItemPrice extends Model
{
    protected $fillable = [
        'customer_id',
        'ingredient_id',
        'contract_price',
        'effective_period',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'contract_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
