<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupplyOrder extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_number',
        'nota_number',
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
        'created_by',
        'confirmed_by',
        'confirmed_at',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'delivery_date' => 'date',
            'total_sell_amount' => 'decimal:2',
            'total_cost_amount' => 'decimal:2',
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

    public static function generateNotaNumber(): string
    {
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
