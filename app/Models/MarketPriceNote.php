<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class MarketPriceNote extends Model
{
    protected $fillable = [
        'ingredient_id',
        'unit',
        'date',
        'price',
        'reason',
        'previous_id',
        'initial_slot',
        'changed_by',
        'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'recorded_at' => 'datetime',
        ];
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_id');
    }

    /**
     * @return array{id: int, date: string, price: float, reason: string|null, changed_by: string, recorded_at: string, unit: string}
     */
    public function toAuditPayload(): array
    {
        return [
            'id' => (int) $this->id,
            'date' => Carbon::parse((string) $this->date)->toDateString(),
            'price' => round((float) $this->price, 2),
            'reason' => $this->reason,
            'changed_by' => (string) ($this->changer?->name ?? ''),
            'recorded_at' => $this->recorded_at->toIso8601String(),
            'unit' => (string) $this->unit,
        ];
    }
}
