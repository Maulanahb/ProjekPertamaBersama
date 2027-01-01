<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class MonthlyInvoice extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_SENT = 'sent';

    public const STATUS_PAID = 'paid';

    /** @var list<string> */
    public const FINAL_STATUSES = [
        self::STATUS_ISSUED,
        self::STATUS_SENT,
        self::STATUS_PAID,
    ];

    /** @var list<string> */
    public const RECEIVABLE_STATUSES = [
        self::STATUS_ISSUED,
        self::STATUS_SENT,
    ];

    protected $fillable = [
        'invoice_number',
        'customer_id',
        'billing_period',
        'period_start',
        'period_end',
        'issue_date',
        'due_date',
        'payment_term_days',
        'status',
        'total_amount',
        'adjustment_amount',
        'nota_count',
        'issued_at',
        'issued_by',
        'sent_at',
        'sent_by',
        'paid_at',
        'paid_date',
        'paid_amount',
        'paid_by',
        'payment_reference',
        'payment_proof_path',
        'payment_proof_name',
        'payment_check_note',
        'notes',
        'audit_trail',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'issue_date' => 'date',
            'due_date' => 'date',
            'payment_term_days' => 'integer',
            'total_amount' => 'decimal:2',
            'adjustment_amount' => 'decimal:2',
            'nota_count' => 'integer',
            'issued_at' => 'datetime',
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'paid_date' => 'date',
            'paid_amount' => 'decimal:2',
            'audit_trail' => 'array',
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

    private static function parseStrictBillingPeriod(?string $period): ?Carbon
    {
        $trimmed = trim((string) $period);
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $trimmed)) {
            return null;
        }

        $parsed = Carbon::createFromFormat('!Y-m', $trimmed);

        return $parsed !== false && $parsed->format('Y-m') === $trimmed ? $parsed : null;
    }

    public function hasValidPeriodWindow(): bool
    {
        return ($this->period_start !== null && $this->period_end !== null)
            || self::parseStrictBillingPeriod($this->billing_period) !== null;
    }

    public function resolvedPeriodStart(): ?Carbon
    {
        if ($this->period_start !== null) {
            return $this->period_start->copy();
        }

        return self::parseStrictBillingPeriod($this->billing_period)?->startOfMonth();
    }

    public function resolvedPeriodEnd(): ?Carbon
    {
        if ($this->period_end !== null) {
            return $this->period_end->copy();
        }

        return self::parseStrictBillingPeriod($this->billing_period)?->endOfMonth();
    }

    public static function coversFullMonth(Carbon $start, Carbon $end): bool
    {
        return $start->isStartOfMonth() && $end->isSameDay($start->copy()->endOfMonth());
    }

    public function isCustomPeriod(): bool
    {
        $start = $this->resolvedPeriodStart();
        $end = $this->resolvedPeriodEnd();
        if ($start === null || $end === null) {
            return false;
        }

        return ! self::coversFullMonth($start, $end);
    }

    public function periodLabel(): string
    {
        $start = $this->resolvedPeriodStart();
        $end = $this->resolvedPeriodEnd();
        if ($start === null || $end === null) {
            $raw = trim((string) $this->billing_period);

            return $raw !== '' ? $raw : '-';
        }

        $start = $start->locale('id');
        $end = $end->locale('id');
        if (self::coversFullMonth($start, $end)) {
            return $start->translatedFormat('F Y');
        }

        $label = $start->translatedFormat('d M Y');

        return $start->isSameDay($end) ? $label : $label.' s.d. '.$end->translatedFormat('d M Y');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isFinal(): bool
    {
        return in_array($this->status, self::FINAL_STATUSES, true);
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, self::RECEIVABLE_STATUSES, true);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draf',
            self::STATUS_ISSUED => 'Diterbitkan',
            self::STATUS_SENT => 'Terkirim',
            self::STATUS_PAID => 'Lunas',
            default => ucfirst((string) $this->status),
        };
    }

    public function resolvedPaymentTermDays(): int
    {
        return max(0, (int) ($this->payment_term_days ?? $this->customer?->payment_term_days ?? 30));
    }

    public function notaSubtotal(): float
    {
        return round((float) $this->total_amount - (float) ($this->adjustment_amount ?? 0), 2);
    }

    /**
     * Rekonstruksi nominal tagihan historis pada akhir tanggal tertentu dengan hanya membalik koreksi pasca-terbit.
     */
    public function historicalTotalAsOf(string $endDate): float
    {
        $amount = (float) $this->total_amount;
        $tz = (string) config('app.timezone');
        $trail = is_array($this->audit_trail) ? array_values($this->audit_trail) : [];

        $issuedIndex = null;
        foreach ($trail as $idx => $entry) {
            if (($entry['type'] ?? null) === 'issued') {
                $issuedIndex = $idx;
            }
        }

        foreach ($trail as $idx => $entry) {
            if (($entry['type'] ?? null) !== 'correction' || ! isset($entry['delta_amount'], $entry['at'])) {
                continue;
            }

            if ($issuedIndex !== null) {
                if ($idx <= $issuedIndex) {
                    continue;
                }
            } elseif ($this->issued_at !== null) {
                if (Carbon::parse((string) $entry['at'])->lte($this->issued_at)) {
                    continue;
                }
            }

            $corrDate = Carbon::parse((string) $entry['at'])->timezone($tz)->toDateString();
            if ($corrDate > $endDate) {
                $amount -= (float) $entry['delta_amount'];
            }
        }

        return max(0.0, round($amount, 2));
    }

    public function isOverdue(?Carbon $asOf = null): bool
    {
        if (! $this->isReceivable() || $this->due_date === null) {
            return false;
        }

        $reference = ($asOf ?? today())->copy()->startOfDay();

        return $this->due_date->copy()->startOfDay()->lt($reference);
    }

    public function overdueDays(?Carbon $asOf = null): int
    {
        if (! $this->isOverdue($asOf)) {
            return 0;
        }

        $reference = ($asOf ?? today())->copy()->startOfDay();

        return (int) $this->due_date->copy()->startOfDay()->diffInDays($reference);
    }

    /**
     * Tambah entri jejak audit baru secara append-only tanpa menghapus riwayat sebelumnya.
     *
     * @param  array<string, mixed>  $meta
     * @return list<array<string, mixed>>
     */
    public function appendAudit(string $type, ?User $actor, string $detail, array $meta = []): array
    {
        $trail = is_array($this->audit_trail) ? array_values($this->audit_trail) : [];
        $trail[] = array_merge([
            'type' => $type,
            'at' => now()->toIso8601String(),
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Sistem',
            'detail' => $detail,
        ], $meta);

        return $trail;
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

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
