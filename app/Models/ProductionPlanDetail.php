<?php

namespace App\Models;

use App\Services\UnitConverter;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductionPlanDetail extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'production_plan_details';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'production_plan_id',
        'product_id',
        'product_name_snapshot',
        'selling_price_snapshot',
        'planned_quantity',
        'recipe_snapshot',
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
            'planned_quantity' => 'integer',
            'selling_price_snapshot' => 'decimal:2',
            'recipe_snapshot' => 'array',
        ];
    }

    /**
     * Nama menu hasil snapshot (fallback ke relasi produk untuk data lama sebelum migrasi snapshot).
     */
    public function resolvedProductName(): string
    {
        return $this->product_name_snapshot ?: ($this->product?->name ?? 'Menu tidak ditemukan');
    }

    /**
     * Harga jual hasil snapshot (fallback ke harga produk untuk data lama sebelum migrasi snapshot).
     */
    public function resolvedSellingPrice(): float
    {
        return $this->selling_price_snapshot !== null
            ? (float) $this->selling_price_snapshot
            : (float) ($this->product?->selling_price ?? 0);
    }

    /**
     * Bangun atribut snapshot immutable untuk satu baris rincian rencana produksi.
     *
     * @return array{
     *     product_name_snapshot: string,
     *     selling_price_snapshot: float,
     *     recipe_snapshot: list<array<string, mixed>>
     * }
     */
    public static function buildSnapshotAttributes(Product $product, int $plannedQuantity): array
    {
        $product->loadMissing('recipeItems.ingredient');
        $converter = app(UnitConverter::class);

        $ingredientIds = $product->recipeItems
            ->pluck('ingredient_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
        $receivedCosts = ! empty($ingredientIds)
            ? Ingredient::latestReceivedUnitCosts($ingredientIds)
            : [];

        $recipeSnapshot = [];
        foreach ($product->recipeItems as $recipeItem) {
            $ingredient = $recipeItem->ingredient;
            if (! $ingredient) {
                continue;
            }

            $qtyPerUnit = round((float) $recipeItem->quantity_per_unit, 4);
            $recipeUnit = (string) ($recipeItem->unit ?: $ingredient->unit);
            $ingredientUnit = (string) $ingredient->unit;
            $rawTotal = $qtyPerUnit * $plannedQuantity;

            $converted = $converter->convert($rawTotal, $recipeUnit, $ingredientUnit);
            $requiredQty = round($converted !== null ? $converted : $rawTotal, 4);
            $unitCost = $ingredient->resolveEffectiveUnitCost($receivedCosts);

            $recipeSnapshot[] = [
                'ingredient_id' => $ingredient->id,
                'ingredient_name' => $ingredient->name,
                'ingredient_category' => $ingredient->category ?: 'Bahan Umum',
                'ingredient_unit' => $ingredientUnit,
                'recipe_unit' => $recipeUnit,
                'quantity_per_unit' => $qtyPerUnit,
                'required_quantity' => $requiredQty,
                'unit_cost' => $unitCost !== null ? round($unitCost, 2) : null,
            ];
        }

        return [
            'product_name_snapshot' => $product->name,
            'selling_price_snapshot' => round((float) ($product->selling_price ?? 0), 2),
            'recipe_snapshot' => $recipeSnapshot,
        ];
    }

    /**
     * Rencana produksi induk.
     *
     * @return BelongsTo<ProductionPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProductionPlan::class, 'production_plan_id');
    }

    /**
     * Menu makanan katering yang direncanakan.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * Catatan realisasi masak untuk rincian menu ini.
     *
     * @return HasOne<Production, $this>
     */
    public function production(): HasOne
    {
        return $this->hasOne(Production::class, 'production_plan_detail_id')->latestOfMany();
    }

    /**
     * Seluruh catatan riwayat realisasi masak untuk rincian menu ini.
     *
     * @return HasMany<Production, $this>
     */
    public function productions(): HasMany
    {
        return $this->hasMany(Production::class, 'production_plan_detail_id');
    }
}
