<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonthlyInvoice extends Model
{
    protected $fillable = [
        'invoice_number',
        'customer_id',
        'billing_period',
        'issue_date',
        'due_date',
        'status',
        'total_amount',
        'nota_count',
        'paid_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'total_amount' => 'decimal:2',
            'nota_count' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public static function generateInvoiceNumber(string $billingPeriod): string
    {
        $compactPeriod = str_replace('-', '', $billingPeriod);
        $prefix = 'INV-'.$compactPeriod.'-';
        $latest = self::query()
            ->where('invoice_number', 'like', $prefix.'%')
            ->orderByDesc('invoice_number')
            ->first();

        $next = 1;
        if ($latest && preg_match('/-(\d{4})$/', $latest->invoice_number, $m)) {
            $next = ((int) $m[1]) + 1;
        }

        $candidate = sprintf('%s%04d', $prefix, $next);
        while (self::query()->where('invoice_number', $candidate)->exists()) {
            $next++;
            $candidate = sprintf('%s%04d', $prefix, $next);
        }

        return $candidate;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplyOrders(): HasMany
    {
        return $this->hasMany(SupplyOrder::class, 'monthly_invoice_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
