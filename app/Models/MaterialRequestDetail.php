<?php

namespace App\Models;

use Database\Factories\MaterialRequestDetailFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaterialRequestDetail extends Model
{
    /** @use HasFactory<MaterialRequestDetailFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'material_request_details';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'material_request_id',
        'ingredient_id',
        'requested_quantity',
        'approved_quantity',
        'issued_quantity',
        'unit',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requested_quantity' => 'decimal:3',
            'approved_quantity' => 'decimal:3',
            'issued_quantity' => 'decimal:3',
        ];
    }

    /**
     * Permintaan bahan induk.
     *
     * @return BelongsTo<MaterialRequest, $this>
     */
    public function materialRequest(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class, 'material_request_id');
    }

    /**
     * Bahan baku yang diminta.
     *
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class, 'ingredient_id');
    }

    /**
     * Menghitung sisa bahan yang belum dikirim oleh gudang.
     */
    public function remainingQuantity(): float
    {
        return max(0.0, round((float) $this->requested_quantity - (float) $this->issued_quantity, 3));
    }

    /**
     * Apakah seluruh jumlah yang diminta pada baris ini sudah terkirim penuh.
     */
    public function isFullyIssued(): bool
    {
        return $this->remainingQuantity() <= 0.0001;
    }
}
