<?php

namespace App\Models;

use App\Enums\MaterialCondition;
use App\Enums\PurchaseOrderStatus;
use App\Services\PtMas\UnitNormalizer;
use App\Services\UnitConverter;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'purchase_orders';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'vendor_id',
        'material_request_id',
        'created_by',
        'order_number',
        'order_date',
        'expected_date',
        'status',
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
            'order_date' => 'date',
            'expected_date' => 'date',
            'status' => PurchaseOrderStatus::class,
        ];
    }

    /**
     * Simpan order_date dalam format tanggal murni Y-m-d tanpa memotong jam pada created_at/updated_at.
     *
     * @return Attribute<Carbon|null, mixed>
     */
    protected function orderDate(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): ?string => $value !== null && $value !== '' ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /**
     * Simpan expected_date dalam format tanggal murni Y-m-d tanpa memotong jam pada created_at/updated_at.
     *
     * @return Attribute<Carbon|null, mixed>
     */
    protected function expectedDate(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): ?string => $value !== null && $value !== '' ? Carbon::parse($value)->toDateString() : null,
        );
    }

    /**
     * Hitung progres penerimaan PO per bahan (dipesan, diterima baik, rusak/ditolak, dan sisa).
     *
     * @return array{
     *     items: array<int, array{ordered: float, accepted: float, rejected: float, remaining: float}>,
     *     total_ordered: float,
     *     total_accepted: float,
     *     total_rejected: float,
     *     total_remaining: float,
     *     is_fully_received: bool
     * }
     */
    public function receiptProgress(): array
    {
        $this->loadMissing(['details.ingredient:id,unit', 'materialReceipts.details']);

        $converter = app(UnitConverter::class);
        $items = [];
        $targetUnits = [];
        foreach ($this->details as $detail) {
            $ingId = (int) $detail->ingredient_id;
            if (! isset($items[$ingId])) {
                $items[$ingId] = ['ordered' => 0.0, 'accepted' => 0.0, 'rejected' => 0.0, 'remaining' => 0.0];
                $targetUnits[$ingId] = (string) ($detail->unit ?: ($detail->ingredient?->unit ?? ''));
            }
            $items[$ingId]['ordered'] += (float) $detail->quantity;
        }

        foreach ($this->materialReceipts as $receipt) {
            if (! $receipt->isConfirmed()) {
                continue;
            }

            foreach ($receipt->details as $rDetail) {
                $ingId = (int) $rDetail->ingredient_id;
                if (! isset($items[$ingId])) {
                    $items[$ingId] = ['ordered' => 0.0, 'accepted' => 0.0, 'rejected' => 0.0, 'remaining' => 0.0];
                }
                $qty = (float) $rDetail->quantity;
                $targetUnit = $targetUnits[$ingId] ?? '';
                if ($targetUnit !== '' && $rDetail->unit !== null && $rDetail->unit !== '') {
                    $sameUnit = UnitNormalizer::normalize((string) $rDetail->unit) === UnitNormalizer::normalize($targetUnit);
                    if (! $sameUnit) {
                        $converted = $converter->convert($qty, (string) $rDetail->unit, $targetUnit);
                        if ($converted !== null) {
                            $qty = round($converted, 4);
                        }
                    }
                }
                if ($rDetail->condition instanceof MaterialCondition && $rDetail->condition->isAccepted()) {
                    $items[$ingId]['accepted'] += $qty;
                } else {
                    $items[$ingId]['rejected'] += $qty;
                }
            }
        }

        $totalOrdered = 0.0;
        $totalAccepted = 0.0;
        $totalRejected = 0.0;
        $totalRemaining = 0.0;
        $isFullyReceived = ! empty($items);

        foreach ($items as $ingId => $row) {
            $remaining = max(0.0, round($row['ordered'] - $row['accepted'], 4));
            $items[$ingId]['remaining'] = $remaining;
            $totalOrdered += $row['ordered'];
            $totalAccepted += $row['accepted'];
            $totalRejected += $row['rejected'];
            $totalRemaining += $remaining;

            if ($remaining > 0.0001) {
                $isFullyReceived = false;
            }
        }

        return [
            'items' => $items,
            'total_ordered' => round($totalOrdered, 4),
            'total_accepted' => round($totalAccepted, 4),
            'total_rejected' => round($totalRejected, 4),
            'total_remaining' => round($totalRemaining, 4),
            'is_fully_received' => $isFullyReceived,
        ];
    }

    /**
     * Vendor/supplier tempat PO ini dikirimkan.
     *
     * @return BelongsTo<Supplier, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'vendor_id');
    }

    /**
     * Permintaan bahan asal jika PO dibuat dari sisa kekurangan Material Request.
     *
     * @return BelongsTo<MaterialRequest, $this>
     */
    public function materialRequest(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class, 'material_request_id');
    }

    /**
     * Pengguna yang membuat purchase order ini.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Rincian bahan baku yang dipesan dalam PO ini.
     *
     * @return HasMany<PurchaseOrderDetail, $this>
     */
    public function details(): HasMany
    {
        return $this->hasMany(PurchaseOrderDetail::class, 'purchase_order_id');
    }

    /**
     * Riwayat penerimaan fisik bahan baku untuk PO ini.
     *
     * @return HasMany<MaterialReceipt, $this>
     */
    public function materialReceipts(): HasMany
    {
        return $this->hasMany(MaterialReceipt::class, 'purchase_order_id');
    }

    /**
     * Menghitung grand total semua item dalam PO ini.
     */
    public function grandTotal(): float
    {
        return (float) $this->details->sum('subtotal');
    }

    /**
     * Scope filter berdasarkan status PO.
     *
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function scopeStatus(Builder $query, string|PurchaseOrderStatus|null $status): Builder
    {
        if (empty($status)) {
            return $query;
        }

        $value = $status instanceof PurchaseOrderStatus ? $status->value : $status;

        return $query->where('status', $value);
    }

    /**
     * Scope filter berdasarkan tanggal pesan.
     *
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function scopeOrderDate(Builder $query, ?string $date): Builder
    {
        if (empty($date)) {
            return $query;
        }

        return $query->whereDate('order_date', $date);
    }

    /**
     * Menghasilkan nomor PO baru otomatis dengan format: PO-YYYYMMDD-XXXX.
     */
    public static function generateOrderNumber(?Carbon $date = null): string
    {
        $date = $date ?? Carbon::now();
        $datePrefix = 'PO-'.$date->format('Ymd').'-';

        $lastOrder = static::withTrashed()
            ->where('order_number', 'LIKE', $datePrefix.'%')
            ->orderByDesc('order_number')
            ->first();

        $nextSeq = $lastOrder ? ((int) substr($lastOrder->order_number, -4)) + 1 : 1;
        $candidate = $datePrefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        while (static::withTrashed()->where('order_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $datePrefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
