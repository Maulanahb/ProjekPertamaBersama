<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerItemAlias extends Model
{
    protected $fillable = [
        'customer_id',
        'alias_name',
        'normalized_alias',
        'unit_hint',
        'ingredient_id',
        'created_by',
    ];

    public static function normalize(string $name): string
    {
        $clean = strtolower(trim(preg_replace('/\s+/', ' ', str_replace("\u{00A0}", ' ', $name)) ?? $name));

        return trim($clean);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
