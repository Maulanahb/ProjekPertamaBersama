<?php

namespace App\Models;

use App\Enums\MaterialReceiptStatus;
use Carbon\CarbonInterface;
use Database\Factories\MaterialReceiptFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class MaterialReceipt extends Model
{
    /** @use HasFactory<MaterialReceiptFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'material_receipts';

    protected $hidden = ['purchase_review', 'submission_key', 'receipt_fingerprint'];

    protected $fillable = [
        'submission_key',
        'receipt_fingerprint',
        'purchase_order_id',
        'supplier_id',
        'supplier_name_snapshot',
        'po_number_snapshot',
        'received_by',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'confirmation_notes',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'receipt_number',
        'receipt_date',
        'purchase_date',
        'purchase_review',
        'status',
        'notes',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $receipt): void {
            if (empty($receipt->created_by) && ! empty($receipt->received_by)) {
                $receipt->setAttribute('created_by', $receipt->received_by);
            }

            if (empty($receipt->status)) {
                $receipt->setAttribute('status', MaterialReceiptStatus::PendingConfirmation->value);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'purchase_date' => 'date',
            'purchase_review' => 'array',
            'confirmed_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Status kanonik saat ini (memetakan nilai legacy seperti 'Completed' secara aman).
     */
    public function resolvedStatus(): MaterialReceiptStatus
    {
        return MaterialReceiptStatus::fromRaw($this->status);
    }

    public function isPendingConfirmation(): bool
    {
        return $this->resolvedStatus() === MaterialReceiptStatus::PendingConfirmation;
    }

    public function isConfirmed(): bool
    {
        return $this->resolvedStatus() === MaterialReceiptStatus::Confirmed;
    }

    public function isRejected(): bool
    {
        return $this->resolvedStatus() === MaterialReceiptStatus::Rejected;
    }

    public function isCancelled(): bool
    {
        return $this->resolvedStatus() === MaterialReceiptStatus::Cancelled;
    }

    public function isLocked(): bool
    {
        return ! $this->isPendingConfirmation();
    }

    public function effectivePurchaseDate(): Carbon
    {
        if ($this->purchase_date !== null) {
            return $this->purchase_date->copy()->startOfDay();
        }

        if ($this->purchaseOrder?->order_date !== null) {
            return $this->purchaseOrder->order_date->copy()->startOfDay();
        }

        return ($this->receipt_date ?? Carbon::today())->copy()->startOfDay();
    }

    public function usesReceiptDateFallback(): bool
    {
        return $this->purchase_date === null && $this->purchaseOrder?->order_date === null;
    }

    /**
     * Nama supplier ter-snapshot (prioritas snapshot historis sebelum relasi master).
     */
    public function resolvedSupplierName(): ?string
    {
        if (! empty($this->supplier_name_snapshot)) {
            return $this->supplier_name_snapshot;
        }

        if ($this->relationLoaded('supplier') && $this->supplier) {
            return $this->supplier->name;
        }

        if ($this->relationLoaded('purchaseOrder') && $this->purchaseOrder) {
            return $this->purchaseOrder->vendor?->name;
        }

        return $this->supplier?->name ?? $this->purchaseOrder?->vendor?->name;
    }

    /**
     * Nomor PO ter-snapshot (prioritas snapshot historis sebelum relasi PO).
     */
    public function resolvedPoNumber(): ?string
    {
        if (! empty($this->po_number_snapshot)) {
            return $this->po_number_snapshot;
        }

        return $this->purchaseOrder?->order_number;
    }

    /**
     * Scope status Menunggu Konfirmasi Gudang.
     *
     * @param  Builder<MaterialReceipt>  $query
     * @return Builder<MaterialReceipt>
     */
    public function scopePendingConfirmation(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialReceiptStatus::pendingValues());
    }

    /**
     * Scope status Terkonfirmasi (termasuk data historis 'Completed').
     *
     * @param  Builder<MaterialReceipt>  $query
     * @return Builder<MaterialReceipt>
     */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->whereIn('material_receipts.status', MaterialReceiptStatus::confirmedValues());
    }

    /**
     * Scope status Ditolak.
     *
     * @param  Builder<MaterialReceipt>  $query
     * @return Builder<MaterialReceipt>
     */
    public function scopeRejected(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialReceiptStatus::rejectedValues());
    }

    /**
     * Scope status Dibatalkan.
     *
     * @param  Builder<MaterialReceipt>  $query
     * @return Builder<MaterialReceipt>
     */
    public function scopeCancelled(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialReceiptStatus::cancelledValues());
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function details(): HasMany
    {
        return $this->hasMany(MaterialReceiptDetail::class, 'material_receipt_id');
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(IngredientStockTransaction::class, 'reference_id')
            ->whereIn('reference_type', ['material_receipt', 'MaterialReceipt']);
    }

    /**
     * Menghasilkan nomor tanda terima penerimaan bahan: RC-YYYYMMDD-XXXX.
     */
    public static function generateReceiptNumber(?CarbonInterface $date = null): string
    {
        $date = $date ?? Carbon::now();
        $datePrefix = 'RC-'.$date->format('Ymd').'-';

        $last = static::withTrashed()
            ->where('receipt_number', 'LIKE', $datePrefix.'%')
            ->orderByDesc('id')
            ->first();

        $nextSeq = $last ? ((int) substr($last->receipt_number, -4)) + 1 : 1;
        $candidate = $datePrefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

        while (static::withTrashed()->where('receipt_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $datePrefix.str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
