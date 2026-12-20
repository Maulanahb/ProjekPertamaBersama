<?php

namespace App\Models;

use App\Enums\MaterialReceiptStatus;
use App\Enums\PurchaseOrderStatus;
use App\Services\UnitConverter;
use Carbon\CarbonInterface;
use Database\Factories\IngredientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Ingredient extends Model
{
    /** @use HasFactory<IngredientFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'category',
        'unit',
        'minimum_stock',
        'current_stock',
        'standard_price',
        'average_unit_cost',
        'inventory_value',
        'cost_incomplete',
        'selling_price',
        'calories',
        'protein',
        'fat',
        'carbohydrates',
        'notes',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'current_stock' => 'decimal:2',
            'minimum_stock' => 'decimal:2',
            'standard_price' => 'decimal:2',
            'average_unit_cost' => 'decimal:4',
            'inventory_value' => 'decimal:2',
            'cost_incomplete' => 'boolean',
            'selling_price' => 'decimal:2',
            'calories' => 'decimal:2',
            'protein' => 'decimal:2',
            'fat' => 'decimal:2',
            'carbohydrates' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope a query to only include active ingredients.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope query to ingredients where current_stock is below or equal to minimum_stock (BR-06).
     */
    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereColumn('current_stock', '<=', 'minimum_stock');
    }

    /**
     * Scope alias for low stock ingredients.
     */
    public function scopeUnderMinimumStock(Builder $query): Builder
    {
        return $this->scopeLowStock($query);
    }

    /**
     * Scope alias for ingredients needing restock.
     */
    public function scopeNeedsRestock(Builder $query): Builder
    {
        return $this->scopeLowStock($query);
    }

    /**
     * Scope query to ingredients that are completely out of stock (current_stock <= 0).
     */
    public function scopeOutOfStock(Builder $query): Builder
    {
        return $query->where('current_stock', '<=', 0);
    }

    /**
     * Scope query to ingredients with sufficient stock (> minimum_stock).
     */
    public function scopeSufficientStock(Builder $query): Builder
    {
        return $query->whereColumn('current_stock', '>', 'minimum_stock');
    }

    /**
     * Determine if the ingredient is active.
     */
    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * Check if current stock (or provided stock) is below or equal to the minimum stock threshold (BR-06).
     */
    public function isLowStock(float|int|string|null $currentStock = null): bool
    {
        $stock = $currentStock !== null ? (float) $currentStock : (float) ($this->current_stock ?? 0);

        return $stock <= (float) $this->minimum_stock;
    }

    /**
     * Check if the ingredient is at or below its minimum stock threshold (alias for isLowStock).
     */
    public function isUnderMinimumStock(float|int|string|null $currentStock = null): bool
    {
        return $this->isLowStock($currentStock);
    }

    /**
     * Check if the ingredient is completely out of stock.
     */
    public function isOutOfStock(float|int|string|null $currentStock = null): bool
    {
        $stock = $currentStock !== null ? (float) $currentStock : (float) ($this->current_stock ?? 0);

        return $stock <= 0;
    }

    /**
     * Check if the ingredient needs restock (alias for isLowStock).
     */
    public function needsRestock(float|int|string|null $currentStock = null): bool
    {
        return $this->isLowStock($currentStock);
    }

    /**
     * Calculate stock deficit below minimum stock threshold.
     */
    public function getStockDeficit(float|int|string|null $currentStock = null): float
    {
        $stock = $currentStock !== null ? (float) $currentStock : (float) ($this->current_stock ?? 0);

        return max(0.0, (float) $this->minimum_stock - $stock);
    }

    /**
     * Get stock status level: 'out_of_stock', 'low_stock', or 'sufficient'.
     */
    public function getStockStatusLevel(float|int|string|null $currentStock = null): string
    {
        $stock = $currentStock !== null ? (float) $currentStock : (float) ($this->current_stock ?? 0);

        if ($stock <= 0) {
            return 'out_of_stock';
        }

        if ($stock <= (float) $this->minimum_stock) {
            return 'low_stock';
        }

        return 'sufficient';
    }

    /**
     * Menu masakan yang menggunakan bahan baku ini dalam resepnya.
     *
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_ingredients')
            ->withPivot(['id', 'quantity_per_unit', 'unit'])
            ->withTimestamps();
    }

    /**
     * Detail item resep terkait.
     *
     * @return HasMany<ProductIngredient, $this>
     */
    public function recipeItems(): HasMany
    {
        return $this->hasMany(ProductIngredient::class);
    }

    /**
     * Riwayat transaksi pergerakan stok bahan baku.
     *
     * @return HasMany<IngredientStockTransaction, $this>
     */
    public function stockTransactions(): HasMany
    {
        return $this->hasMany(IngredientStockTransaction::class, 'ingredient_id');
    }

    /**
     * Rincian purchase order yang memuat bahan baku ini.
     *
     * @return HasMany<PurchaseOrderDetail, $this>
     */
    public function purchaseOrderDetails(): HasMany
    {
        return $this->hasMany(PurchaseOrderDetail::class, 'ingredient_id');
    }

    /**
     * Estimasi biaya acuan per unit satuan bahan baku (diambil dari PO supplier terbaru, estimasi harga master, atau estimasi kategori).
     */
    public function getEstimatedCostPerUnitAttribute(): float
    {
        $latestPrice = $this->purchaseOrderDetails()->latest('id')->value('price');
        if ($latestPrice && (float) $latestPrice > 0) {
            return (float) $latestPrice;
        }

        if ($this->standard_price && (float) $this->standard_price > 0) {
            return (float) $this->standard_price;
        }

        return match (strtolower($this->category ?? '')) {
            'protein hewani', 'daging' => 45000.0,
            'protein nabati' => 15000.0,
            'karbohidrat' => 14000.0,
            'sayuran' => 12000.0,
            'bumbu & rempah' => 25000.0,
            'minyak & lemak' => 20000.0,
            default => 15000.0,
        };
    }

    /**
     * Harga beli terakhir dari PO atau harga estimasi master bahan baku (untuk ekspor & tampilan ringkas).
     */
    public function getLastPurchasePriceAttribute(): ?float
    {
        $latestPrice = $this->purchaseOrderDetails()->latest('id')->value('price');
        if ($latestPrice && (float) $latestPrice > 0) {
            return (float) $latestPrice;
        }

        return ($this->standard_price && (float) $this->standard_price > 0)
            ? (float) $this->standard_price
            : null;
    }

    /**
     * Ambil harga satuan PO diterima terbaru per bahan baku secara batch (tanpa eager-load seluruh purchaseOrderDetails).
     * Hanya mengambil PO berstatus `received` yang memiliki `material_receipts` aktif, diurutkan dari `receipt_date` terbaru,
     * serta memastikan satuan PO sama atau kompatibel (dikonversi ke satuan dasar bahan).
     *
     * @param  array<int, int|string>  $ingredientIds
     * @return array<int, float>
     */
    public static function latestReceivedUnitCosts(
        array $ingredientIds,
        ?CarbonInterface $upToDate = null,
        ?UnitConverter $converter = null
    ): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ingredientIds), fn (int $id): bool => $id > 0)));

        if ($ids === [] || ! Schema::hasTable('purchase_order_details') || ! Schema::hasTable('purchase_orders') || ! Schema::hasTable('material_receipts')) {
            return [];
        }

        $converter ??= app(UnitConverter::class);

        $rows = DB::table('purchase_order_details as pod')
            ->join('purchase_orders as po', 'po.id', '=', 'pod.purchase_order_id')
            ->join('material_receipts as mr', 'mr.purchase_order_id', '=', 'po.id')
            ->join('ingredients as ing', 'ing.id', '=', 'pod.ingredient_id')
            ->whereIn('pod.ingredient_id', $ids)
            ->whereNull('pod.deleted_at')
            ->whereNull('po.deleted_at')
            ->whereNull('mr.deleted_at')
            ->whereIn('mr.status', MaterialReceiptStatus::confirmedValues())
            ->where('po.status', PurchaseOrderStatus::Received->value)
            ->where('pod.price', '>', 0)
            ->when($upToDate !== null, fn ($query) => $query->whereDate('mr.receipt_date', '<=', $upToDate->toDateString()))
            ->orderByDesc('mr.receipt_date')
            ->orderByDesc('mr.id')
            ->orderByDesc('pod.id')
            ->get([
                'pod.ingredient_id',
                'pod.price',
                'pod.unit as po_unit',
                'ing.unit as ingredient_unit',
            ]);

        $resolved = [];

        foreach ($rows as $row) {
            $ingredientId = (int) $row->ingredient_id;
            if (isset($resolved[$ingredientId])) {
                continue;
            }

            $poPrice = (float) $row->price;
            if ($poPrice <= 0) {
                continue;
            }

            $poUnit = trim((string) ($row->po_unit ?? ''));
            $ingredientUnit = trim((string) ($row->ingredient_unit ?? ''));

            if ($poUnit === '' || $ingredientUnit === '' || strtolower($poUnit) === strtolower($ingredientUnit)) {
                $resolved[$ingredientId] = round($poPrice, 4);

                continue;
            }

            $factor = $converter->convert(1.0, $poUnit, $ingredientUnit);
            if ($factor !== null && $factor > 0) {
                $resolved[$ingredientId] = round($poPrice / $factor, 4);
            }
        }

        return $resolved;
    }

    /**
     * Selesaikan harga satuan aktual bahan baku (`standard_price` jika > 0, else harga PO diterima terbaru yang satuannya kompatibel, else `null`).
     *
     * @param  array<int, float>|null  $preloadedReceivedCosts
     */
    public function resolveEffectiveUnitCost(?array $preloadedReceivedCosts = null): ?float
    {
        if ($this->standard_price !== null && (float) $this->standard_price > 0) {
            return (float) $this->standard_price;
        }

        if ($preloadedReceivedCosts !== null) {
            $cost = $preloadedReceivedCosts[$this->id] ?? null;

            return ($cost !== null && $cost > 0) ? (float) $cost : null;
        }

        $costs = self::latestReceivedUnitCosts([(int) $this->id]);
        $cost = $costs[$this->id] ?? null;

        return ($cost !== null && $cost > 0) ? (float) $cost : null;
    }

    /**
     * Biaya satuan pilot HPP (tidak fallback ke standard_price bila biaya persediaan belum tervaluasi).
     */
    public function resolvePilotUnitCost(): ?float
    {
        if ($this->cost_incomplete) {
            return null;
        }

        if ($this->average_unit_cost !== null) {
            return (float) $this->average_unit_cost;
        }

        if ($this->inventory_value !== null && (float) ($this->current_stock ?? 0) > 0.0001) {
            return round((float) $this->inventory_value / (float) $this->current_stock, 4);
        }

        return null;
    }

    /**
     * Label kategori bahan baku yang konsisten di seluruh modul.
     */
    public function getCategoryLabelAttribute(): string
    {
        $category = trim((string) ($this->category ?? ''));

        return $category !== '' ? $category : 'Umum';
    }

    /**
     * Harga satuan aktual bahan baku (wrapper numerik dari resolveEffectiveUnitCost).
     */
    public function getEffectiveUnitCostAttribute(): float
    {
        return $this->resolveEffectiveUnitCost() ?? 0.0;
    }

    /**
     * Rincian permintaan bahan baku yang melibatkan bahan ini.
     *
     * @return HasMany<MaterialRequestDetail, $this>
     */
    public function materialRequestDetails(): HasMany
    {
        return $this->hasMany(MaterialRequestDetail::class, 'ingredient_id');
    }

    /**
     * Determine if this ingredient's unit allows decimal quantities (weight/volume).
     */
    public function allowsDecimalQuantity(): bool
    {
        return in_array(strtolower($this->unit), ['kg', 'g', 'gram', 'l', 'liter', 'ml']);
    }

    public function getCurrentStock(): ?float
    {
        return $this->current_stock !== null ? (float) $this->current_stock : null;
    }

    /**
     * Format nilai stok gudang dengan satuan (strip '-' jika data tidak tersedia).
     */
    public function formattedCurrentStock(): string
    {
        $stock = $this->getCurrentStock();

        if ($stock === null) {
            return '-';
        }

        $amount = rtrim(rtrim(number_format($stock, 2, ',', '.'), '0'), ',');

        return "{$amount} {$this->unit}";
    }

    /**
     * Harga kontrak khusus rumah sakit untuk bahan ini.
     *
     * @return HasMany<CustomerItemPrice, $this>
     */
    public function customerPrices(): HasMany
    {
        return $this->hasMany(CustomerItemPrice::class, 'ingredient_id');
    }

    /**
     * Kamus alias penamaan rumah sakit yang memetakan ke bahan ini.
     *
     * @return HasMany<CustomerItemAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(CustomerItemAlias::class, 'ingredient_id');
    }

    /**
     * Jejak audit perubahan harga beli pasar & harga jual kontrak.
     *
     * @return HasMany<IngredientPriceLog, $this>
     */
    public function priceLogs(): HasMany
    {
        return $this->hasMany(IngredientPriceLog::class, 'ingredient_id');
    }

    /** @return Builder<CustomerItemPrice> */
    public static function activeContractPricesFor(int $customerId, string $period): Builder
    {
        return CustomerItemPrice::query()
            ->where('customer_id', $customerId)
            ->where('is_active', true)
            ->where(static function (Builder $query) use ($period): void {
                $query->whereNull('effective_period')->orWhere('effective_period', '<=', $period);
            })
            ->orderByRaw('CASE WHEN effective_period IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('effective_period');
    }

    public function resolveContractPriceFor(?int $customerId, ?string $period = null): float
    {
        if ($customerId !== null) {
            $override = self::activeContractPricesFor($customerId, $period ?? now()->format('Y-m'))
                ->where('ingredient_id', $this->id)
                ->value('contract_price');

            if ($override !== null) {
                return (float) $override;
            }
        }

        return max(0.0, (float) $this->selling_price);
    }
}
