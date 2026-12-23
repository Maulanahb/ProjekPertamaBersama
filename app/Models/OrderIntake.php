<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderIntake extends Model
{
    protected $fillable = [
        'customer_id',
        'uploaded_by',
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
        'status',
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
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function supplyOrder(): BelongsTo
    {
        return $this->belongsTo(SupplyOrder::class, 'supply_order_id');
    }
}
