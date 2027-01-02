<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class SupplyOrder extends Model
{
    use SoftDeletes;

    protected $hidden = [
        'packing_draft',
    ];

    protected $fillable = [
        'order_number',
        'nota_number',
        'nota_category',
        'customer_id',
        'intake_id',
        'monthly_invoice_id',
        'external_po_number',
        'source_type',
        'order_date',
        'delivery_date',
        'status',
        'total_sell_amount',
        'total_cost_amount',
        'notes',
        'billing_dispute_reason',
        'packing_draft',
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'delivered_at',
        'delivered_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'delivery_date' => 'date',
            'total_sell_amount' => 'decimal:2',
            'total_cost_amount' => 'decimal:2',
            'packing_draft' => 'array',
            'confirmed_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public static function generateOrderNumber(): string
    {
        $prefix = 'SO-'.now()->format('Ymd').'-';
        $latest = self::withTrashed()
            ->where('order_number', 'like', $prefix.'%')
            ->orderByDesc('order_number')
            ->first();

        $next = 1;
        if ($latest && preg_match('/-(\d{4})$/', $latest->order_number, $m)) {
            $next = ((int) $m[1]) + 1;
        }

        $candidate = sprintf('%s%04d', $prefix, $next);
        while (self::withTrashed()->where('order_number', $candidate)->exists()) {
            $next++;
            $candidate = sprintf('%s%04d', $prefix, $next);
        }

        return $candidate;
    }

    public static function generateNotaNumber(?Customer $customer = null, ?string $notaCategory = null, ?Carbon $date = null): string
    {
        $notaCode = $customer instanceof Customer ? strtoupper(trim((string) ($customer->nota_code ?? ''))) : '';
        if ($notaCode !== '') {
            $mmyy = ($date ?? now())->format('my');
            $baseSuffix = "{$mmyy}-{$notaCode}";

            $sanitizedCategory = self::sanitizeNotaCategory($notaCategory);
            $fullSuffix = $sanitizedCategory !== '' ? "{$baseSuffix}-{$sanitizedCategory}" : $baseSuffix;

            $existing = self::withTrashed()
                ->where('nota_number', 'like', "%{$baseSuffix}%")
                ->pluck('nota_number');

            $maxSeq = 0;
            $pattern = '/^(\d+)'.preg_quote($baseSuffix, '/').'(?:-|$)/';
            foreach ($existing as $num) {
                if (preg_match($pattern, (string) $num, $m)) {
                    $maxSeq = max($maxSeq, (int) $m[1]);
                }
            }

            $next = $maxSeq + 1;
            $candidate = sprintf('%02d%s', $next, $fullSuffix);
            while (self::withTrashed()->where('nota_number', $candidate)->exists()) {
                $next++;
                $candidate = sprintf('%02d%s', $next, $fullSuffix);
            }

            return $notaCategory && in_array($notaCategory, $customer->nota_categories ?? [], true)
                ? $candidate.'-'.$notaCategory
                : $candidate;
        }

        $prefix = 'NT-'.now()->format('Ymd').'-';
        $latest = self::withTrashed()
            ->where('nota_number', 'like', $prefix.'%')
            ->orderByDesc('nota_number')
            ->first();

        $next = 1;
        if ($latest && preg_match('/-(\d{4})$/', (string) $latest->nota_number, $m)) {
            $next = ((int) $m[1]) + 1;
        }

        $candidate = sprintf('%s%04d', $prefix, $next);
        while (self::withTrashed()->where('nota_number', $candidate)->exists()) {
            $next++;
            $candidate = sprintf('%s%04d', $prefix, $next);
        }

        return $candidate;
    }

    private static function sanitizeNotaCategory(?string $notaCategory): string
    {
        $clean = trim((string) ($notaCategory ?? ''));
        if ($clean === '') {
            return '';
        }

        $clean = (string) preg_replace('/[^A-Za-z0-9]+/', '-', $clean);
        $clean = trim((string) preg_replace('/-+/', '-', $clean), '-');

        if (strlen($clean) > 40) {
            $clean = rtrim(substr($clean, 0, 40), '-');
        }

        return $clean;
    }

    public function recalculateTotals(): void
    {
        $this->load('items');
        $sell = 0.0;
        $cost = 0.0;
        foreach ($this->items as $item) {
            $sell += (float) $item->subtotal_sell;
            $cost += (float) $item->subtotal_cost;
        }

        $this->update([
            'total_sell_amount' => round($sell, 2),
            'total_cost_amount' => round($cost, 2),
        ]);
    }

    public function isBillingDisputed(): bool
    {
        return trim((string) ($this->billing_dispute_reason ?? '')) !== '';
    }

    public function hasDraftNota(): bool
    {
        return ! empty($this->nota_number) && in_array($this->status, ['confirmed', 'preparing'], true)
            && ! $this->delivered_at && ! $this->monthly_invoice_id;
    }

    public function draftNotaTotal(): float
    {
        return round($this->items->sum(fn (SupplyOrderItem $line): float => $line->orderedSubtotal()), 2);
    }

    public function realizationDate(): Carbon
    {
        return $this->delivered_at
            ? $this->delivered_at->copy()->startOfDay()
            : $this->delivery_date->copy()->startOfDay();
    }

    public function scopeReadyForBilling(Builder $query, string $start, string $end): Builder
    {
        return $query->realizedInPeriod($start, $end)
            ->where('status', 'delivered')
            ->whereNull('monthly_invoice_id')
            ->where(static function (Builder $notes): void {
                $notes->whereNull('billing_dispute_reason')->orWhere('billing_dispute_reason', '');
            })
            ->whereHas('customer', static fn (Builder $customers): Builder => $customers->where('is_active', true));
    }

    public function scopeRealizedInPeriod(Builder $query, string $start, string $end): Builder
    {
        return $query->where(static function (Builder $periodQuery) use ($start, $end): void {
            $periodQuery
                ->where(static function (Builder $deliveredQuery) use ($start, $end): void {
                    $deliveredQuery
                        ->whereNotNull('delivered_at')
                        ->whereDate('delivered_at', '>=', $start)
                        ->whereDate('delivered_at', '<=', $end);
                })
                ->orWhere(static function (Builder $scheduledQuery) use ($start, $end): void {
                    $scheduledQuery
                        ->whereNull('delivered_at')
                        ->whereDate('delivery_date', '>=', $start)
                        ->whereDate('delivery_date', '<=', $end);
                });
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function intake(): BelongsTo
    {
        return $this->belongsTo(OrderIntake::class, 'intake_id');
    }

    public function monthlyInvoice(): BelongsTo
    {
        return $this->belongsTo(MonthlyInvoice::class, 'monthly_invoice_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplyOrderItem::class, 'supply_order_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
