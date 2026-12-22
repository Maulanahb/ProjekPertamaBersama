<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
