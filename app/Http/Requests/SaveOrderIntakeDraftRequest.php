<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveOrderIntakeDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'review_version' => ['required', 'integer', 'min:1'],
            'external_po_number' => ['nullable', 'string', 'max:120'],
            'nota_category' => ['nullable', 'string', 'max:40'],
            'delivery_date' => ['nullable', 'date_format:Y-m-d'],
            'corrected_order_date' => array_filter([
                'nullable',
                'date_format:Y-m-d',
                $this->filled('delivery_date') ? 'before_or_equal:delivery_date' : null,
            ]),
            'order_date_correction_reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['present', 'array', 'max:500'],
            'items.*.raw_name' => ['nullable', 'string', 'max:255'],
            'items.*.ingredient_id' => [
                'nullable',
                'integer',
                Rule::exists('ingredients', 'id')->whereNull('deleted_at')->where('is_active', true),
            ],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.quantity' => ['nullable', 'numeric', 'gt:0', 'max:9999999.999', 'decimal:0,3'],
            'items.*.manual_price' => ['nullable', 'numeric', 'min:0.01', 'max:999999999999', 'decimal:0,2'],
            'items.*.save_to_contract' => ['nullable', 'boolean'],
            'items.*.po_unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.nota_category' => ['nullable', 'string', 'max:40'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'review_version.required' => 'Versi draf tinjauan wajib dikirim. Muat ulang halaman lalu coba lagi.',
            'delivery_date.date_format' => 'Format tanggal pengiriman harus YYYY-MM-DD.',
            'corrected_order_date.date_format' => 'Format tanggal koreksi acuan harga harus YYYY-MM-DD.',
            'corrected_order_date.before_or_equal' => 'Tanggal koreksi acuan harga tidak boleh melebihi tanggal pengiriman.',
            'nota_category.max' => 'Peruntukan default PO maksimal 40 karakter.',
            'items.*.ingredient_id.exists' => 'Barang katalog yang dipilih pada baris :position tidak aktif atau tidak ditemukan.',
            'items.*.quantity.gt' => 'Jumlah barang pada baris :position harus lebih dari 0.',
            'items.*.quantity.decimal' => 'Jumlah barang pada baris :position maksimal 3 angka desimal.',
            'items.*.nota_category.max' => 'Peruntukan baris :position maksimal 40 karakter.',
        ];
    }
}
