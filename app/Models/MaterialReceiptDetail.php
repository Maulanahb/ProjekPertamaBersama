<?php

namespace App\Models;

use App\Enums\MaterialCondition;
use Database\Factories\MaterialReceiptDetailFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaterialReceiptDetail extends Model
{
    /** @use HasFactory<MaterialReceiptDetailFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'material_receipt_details';

    protected $fillable = [
        'material_receipt_id',
        'ingredient_id',
        'ingredient_name_snapshot',
        'quantity',
        'unit',
        'unit_price',
        'condition',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'condition' => MaterialCondition::class,
        ];
    }

    /**
     * Nama bahan ter-snapshot agar tidak berubah jika master bahan diubah/dihapus.
     */
    public function resolvedIngredientName(): string
    {
        return $this->ingredient_name_snapshot
            ?: ($this->ingredient?->name ?? 'Bahan #'.$this->ingredient_id);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(MaterialReceipt::class, 'material_receipt_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'ingredient_id');
    }
}
