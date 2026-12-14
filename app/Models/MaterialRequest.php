<?php

namespace App\Models;

use App\Enums\MaterialRequestStatus;
use Database\Factories\MaterialRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MaterialRequest extends Model
{
    /** @use HasFactory<MaterialRequestFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'material_requests';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'production_plan_id',
        'requested_by',
        'approved_by',
        'approved_at',
        'verified_by',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'request_date',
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
            'request_date' => 'date',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke rencana produksi terkait.
     *
     * @return BelongsTo<ProductionPlan, $this>
     */
    public function productionPlan(): BelongsTo
    {
        return $this->belongsTo(ProductionPlan::class, 'production_plan_id');
    }

    /**
     * Pengguna yang mengajukan permintaan bahan.
     *
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Petugas gudang yang menyetujui permintaan bahan (sebelum/saat pengiriman).
     *
     * @return BelongsTo<User, $this>
     */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Purchase Order yang dibuat untuk memenuhi kekurangan bahan pada permintaan ini.
     *
     * @return HasMany<PurchaseOrder, $this>
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'material_request_id');
    }

    /**
     * Petugas gudang / admin yang memverifikasi permintaan bahan.
     *
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Petugas gudang / admin yang menolak permintaan bahan.
     *
     * @return BelongsTo<User, $this>
     */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /**
     * Rincian bahan baku yang diminta.
     *
     * @return HasMany<MaterialRequestDetail, $this>
     */
    public function details(): HasMany
    {
        return $this->hasMany(MaterialRequestDetail::class, 'material_request_id');
    }

    /**
     * Transaksi kartu stok keluar terkait permintaan ini.
     *
     * @return HasMany<IngredientStockTransaction, $this>
     */
    public function stockTransactions(): HasMany
    {
        return $this->hasMany(IngredientStockTransaction::class, 'reference_id')
            ->where('reference_type', 'material_request');
    }

    /**
     * Kembalikan enum status kanonis (memetakan nilai legacy 'approved' ke Fulfilled).
     */
    public function resolvedStatus(): MaterialRequestStatus
    {
        $raw = $this->status instanceof \BackedEnum ? (string) $this->status->value : (string) $this->status;

        return MaterialRequestStatus::fromRaw($raw);
    }

    /**
     * Label Bahasa Indonesia status permintaan bahan.
     */
    public function statusLabel(): string
    {
        return $this->resolvedStatus()->label();
    }

    /**
     * Cek apakah status permintaan masih menunggu verifikasi.
     */
    public function isPending(): bool
    {
        return $this->resolvedStatus() === MaterialRequestStatus::Pending;
    }

    /**
     * Cek apakah permintaan disetujui tetapi belum dikirim.
     */
    public function isApprovedWaitingDelivery(): bool
    {
        return $this->resolvedStatus() === MaterialRequestStatus::ApprovedWaitingDelivery;
    }

    /**
     * Cek apakah permintaan baru terpenuhi sebagian.
     */
    public function isPartiallyFulfilled(): bool
    {
        return $this->resolvedStatus() === MaterialRequestStatus::PartiallyFulfilled;
    }

    /**
     * Cek apakah seluruh bahan permintaan sudah terpenuhi (termasuk data lama 'approved').
     */
    public function isFulfilled(): bool
    {
        return $this->resolvedStatus() === MaterialRequestStatus::Fulfilled;
    }

    /**
     * Alias kompatibilitas untuk cek status sudah terpenuhi/diserahkan penuh.
     */
    public function isApproved(): bool
    {
        return $this->isFulfilled();
    }

    /**
     * Cek apakah permintaan ditolak oleh gudang.
     */
    public function isRejected(): bool
    {
        return $this->resolvedStatus() === MaterialRequestStatus::Rejected;
    }

    /**
     * Apakah gudang masih dapat melakukan pengeluaran (awal atau susulan) untuk permintaan ini.
     */
    public function canBeIssued(): bool
    {
        return in_array($this->resolvedStatus(), [
            MaterialRequestStatus::Pending,
            MaterialRequestStatus::ApprovedWaitingDelivery,
            MaterialRequestStatus::PartiallyFulfilled,
        ], true);
    }

    /**
     * Apakah permintaan boleh disetujui tanpa langsung mengirim (status Menunggu Pengiriman).
     */
    public function canBeApprovedWithoutDelivery(): bool
    {
        return $this->isPending();
    }

    /**
     * Apakah permintaan boleh ditolak oleh gudang.
     */
    public function canBeRejected(): bool
    {
        return in_array($this->resolvedStatus(), [
            MaterialRequestStatus::Pending,
            MaterialRequestStatus::ApprovedWaitingDelivery,
        ], true);
    }

    /**
     * Scope filter untuk permintaan berstatus pending.
     *
     * @param  Builder<MaterialRequest>  $query
     * @return Builder<MaterialRequest>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialRequestStatus::pendingValues());
    }

    /**
     * Scope filter untuk permintaan berstatus disetujui menunggu pengiriman.
     *
     * @param  Builder<MaterialRequest>  $query
     * @return Builder<MaterialRequest>
     */
    public function scopeApprovedWaitingDelivery(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialRequestStatus::approvedWaitingDeliveryValues());
    }

    /**
     * Scope filter untuk permintaan berstatus terpenuhi sebagian.
     *
     * @param  Builder<MaterialRequest>  $query
     * @return Builder<MaterialRequest>
     */
    public function scopePartiallyFulfilled(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialRequestStatus::partiallyFulfilledValues());
    }

    /**
     * Scope filter untuk permintaan berstatus terpenuhi penuh (termasuk legacy 'approved').
     *
     * @param  Builder<MaterialRequest>  $query
     * @return Builder<MaterialRequest>
     */
    public function scopeFulfilled(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialRequestStatus::fulfilledValues());
    }

    /**
     * Alias kompatibilitas untuk scopeFulfilled.
     *
     * @param  Builder<MaterialRequest>  $query
     * @return Builder<MaterialRequest>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $this->scopeFulfilled($query);
    }

    /**
     * Scope filter untuk permintaan berstatus rejected.
     *
     * @param  Builder<MaterialRequest>  $query
     * @return Builder<MaterialRequest>
     */
    public function scopeRejected(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialRequestStatus::rejectedValues());
    }

    /**
     * Scope filter untuk permintaan yang masih terbuka (belum terpenuhi penuh & belum ditolak).
     *
     * @param  Builder<MaterialRequest>  $query
     * @return Builder<MaterialRequest>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', MaterialRequestStatus::openValues());
    }
}
