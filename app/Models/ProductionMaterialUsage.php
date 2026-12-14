<?php

namespace App\Models;

use Database\Factories\ProductionMaterialUsageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductionMaterialUsage extends Model
{
    /** @use HasFactory<ProductionMaterialUsageFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'production_material_usages';

    protected $fillable = [
        'production_plan_id',
        'ingredient_id',
        'planned_quantity',
        'actual_quantity',
        'difference_quantity',
        'remaining_quantity',
        'waste_quantity',
        'return_status',
        'return_confirmed_by',
        'return_confirmed_at',
        'return_notes',
        'needs_review',
        'unit',
        'unit_cost',
        'notes',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'planned_quantity' => 'decimal:3',
            'actual_quantity' => 'decimal:3',
            'difference_quantity' => 'decimal:3',
            'remaining_quantity' => 'decimal:3',
            'waste_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'return_confirmed_at' => 'datetime',
            'needs_review' => 'boolean',
        ];
    }

    public function productionPlan(): BelongsTo
    {
        return $this->belongsTo(ProductionPlan::class, 'production_plan_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'ingredient_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function returnConfirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'return_confirmed_by');
    }

    public function isPendingReturn(): bool
    {
        return $this->return_status === 'pending_return' && (float) $this->remaining_quantity > 0;
    }

    public function isReturned(): bool
    {
        return $this->return_status === 'returned';
    }

    public function returnStatusLabel(): string
    {
        return match ((string) $this->return_status) {
            'pending_return' => 'Menunggu Konfirmasi Gudang',
            'returned' => 'Dikembalikan ke Gudang',
            'rejected_return' => 'Pengembalian Ditolak',
            default => 'Tidak Ada Sisa',
        };
    }
}
