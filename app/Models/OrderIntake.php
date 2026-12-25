<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderIntake extends Model
{
    protected $attributes = [
        'review_version' => 1,
    ];

    protected $fillable = [
        'customer_id',
        'uploaded_by',
        'reviewed_by',
        'reviewed_at',
        'approved_by',
        'approved_at',
        'source_type',
        'parser_engine',
        'external_po_number',
        'nota_category',
        'delivery_date',
        'original_filename',
        'mime_type',
        'file_path',
        'file_hash',
        'is_duplicate',
        'raw_text',
        'parsed_payload',
        'review_draft',
        'status',
        'review_version',
        'supply_order_id',
        'notes',
    ];

    public static function poNumber(Customer $customer, bool $reserve = false): string
    {
        $code = strtoupper(trim((string) $customer->nota_code));
        if ($code === '') {
            return 'PO-'.today()->format('Ymd').'-'.Str::upper(Str::random(12));
        }
        $suffix = today()->format('my').'-'.$code;

        return DB::transaction(function () use ($suffix, $reserve): string {
            $sequence = DB::table('customer_po_sequences')->where('suffix', $suffix);
            if ($reserve) {
                DB::table('customer_po_sequences')->insertOrIgnore(['suffix' => $suffix]);
                $sequence->increment('last_number');
            }
            $number = (int) $sequence->value('last_number') + ($reserve ? 0 : 1);

            return sprintf('PO-%02d%s', $number, $suffix);
        });
    }

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'is_duplicate' => 'boolean',
            'parsed_payload' => 'array',
            'review_draft' => 'array',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'review_version' => 'integer',
        ];
    }

    public function hasReviewDraft(): bool
    {
        return is_array($this->review_draft) && $this->reviewed_at !== null;
    }

    public function reviewVersion(): int
    {
        return max(1, (int) ($this->review_version ?? 1));
    }

    public static function validIsoDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $trimmed = trim($value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }
        $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed);

        return ($parsed !== false && $parsed->format('Y-m-d') === $trimmed) ? $trimmed : null;
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    public static function resolveIncomingDocumentDate(?string $explicitDocDate, array &$parsed): ?string
    {
        $explicit = self::validIsoDate($explicitDocDate);
        $rawParsedDate = $parsed['order_date'] ?? null;
        $parsedDocDate = self::validIsoDate($rawParsedDate);

        if (is_string($rawParsedDate) && trim($rawParsedDate) !== '' && $parsedDocDate === null) {
            $parsed['warnings'] = array_values((array) ($parsed['warnings'] ?? []));
            $parsed['warnings'][] = 'Tanggal dokumen PO yang terbaca tidak valid sehingga diabaikan.';
        }

        if ($explicit !== null && $parsedDocDate !== null && $explicit !== $parsedDocDate) {
            $parsed['warnings'] = array_values((array) ($parsed['warnings'] ?? []));
            $parsed['warnings'][] = "Tanggal dokumen PO manual ({$explicit}) berbeda dari tanggal terbaca di dokumen ({$parsedDocDate}). Periksa kembali sebelum menyetujui.";
        }

        return $explicit ?? $parsedDocDate;
    }

    public function inputDate(): string
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');

        return ($this->created_at ?? now($tz))->copy()->timezone($tz)->toDateString();
    }

    public function documentOrderDate(): ?string
    {
        return self::validIsoDate($this->parsed_payload['document_order_date'] ?? null);
    }

    public function effectiveOrderDate(): string
    {
        if ($this->status === 'approved') {
            $order = $this->relationLoaded('supplyOrder')
                ? $this->supplyOrder
                : ($this->supply_order_id !== null ? $this->supplyOrder()->first(['id', 'order_date']) : null);
            if ($order?->order_date !== null) {
                return $order->order_date->toDateString();
            }
        }

        $payload = is_array($this->parsed_payload) ? $this->parsed_payload : [];
        if (! empty($payload['order_date_corrected_at'])) {
            $corrected = self::validIsoDate($payload['order_date'] ?? null);
            if ($corrected !== null) {
                return $corrected;
            }
        }

        $docDate = self::validIsoDate($payload['document_order_date'] ?? null);
        if ($docDate !== null) {
            return $docDate;
        }

        $storedOrderDate = self::validIsoDate($payload['order_date'] ?? null);
        if ($storedOrderDate !== null) {
            return $storedOrderDate;
        }

        return $this->inputDate();
    }

    public function isNewIntakeToday(?Carbon $today = null): bool
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $todayIso = ($today ?? now($tz))->copy()->timezone($tz)->toDateString();
        $rawSubmittedAt = is_array($this->parsed_payload) ? ($this->parsed_payload['submitted_at'] ?? null) : null;

        if (is_string($rawSubmittedAt) && trim($rawSubmittedAt) !== '') {
            try {
                return Carbon::parse($rawSubmittedAt)->timezone($tz)->toDateString() === $todayIso;
            } catch (\Throwable) {
                // Fallback to created_at when submitted_at is malformed.
            }
        }

        return $this->inputDate() === $todayIso;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class, 'supply_order_id');
    }

    public function supplyOrders(): HasMany
    {
        return $this->hasMany(SupplyOrder::class, 'intake_id')->orderBy('id');
    }
}
