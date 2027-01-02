<?php

namespace App\Http\Requests;

use App\Enums\MaterialCondition;
use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMaterialReceiptRequest extends FormRequest
{
    /**
     * Staf pembelian yang dapat membuat draft penerimaan bahan.
     */
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->canAccessWarehouse();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'submission_id' => ['sometimes', 'string', 'size:32', 'alpha_num:ascii'],
            'confirm_immediately' => ['sometimes', 'boolean'],
            'separate_purchase' => ['sometimes', 'boolean'],
            'purchase_order_id' => [Rule::prohibitedIf(! $this->user()->isSuperAdmin()), 'nullable', 'integer', 'exists:purchase_orders,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:vendors,id'],
            'shop' => ['nullable', 'string', 'max:150'],
            'evidence' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:8192',
            'source' => ['nullable', 'in:manual,document'],
            'checked_difference' => ['nullable', 'boolean'],
            'invoice_total' => ['nullable', 'numeric', 'min:0'],
            'items.*.bought' => ['nullable', 'numeric', 'min:0.001'],
            'items.*.written' => ['nullable', 'numeric', 'min:0'],
            'purchase_date' => ['nullable', 'date'],
            'receipt_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.unit' => ['nullable', 'string', 'max:50'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.good_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.damaged_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.damaged_condition' => [
                'nullable',
                'string',
                Rule::in([
                    MaterialCondition::Rusak->value,
                    MaterialCondition::Kedaluwarsa->value,
                    MaterialCondition::TidakSesuai->value,
                ]),
            ],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.001'],
            'items.*.condition' => ['nullable', 'string', Rule::enum(MaterialCondition::class)],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'purchase_order_id.exists' => 'Purchase Order yang dipilih tidak ditemukan.',
            'supplier_id.exists' => 'Supplier yang dipilih tidak ditemukan.',
            'purchase_date.date' => 'Format tanggal pembelian tidak valid.',
            'receipt_date.required' => 'Tanggal penerimaan wajib diisi.',
            'receipt_date.date' => 'Format tanggal penerimaan tidak valid.',
            'items.required' => 'Minimal satu baris bahan baku wajib dimasukkan.',
            'items.min' => 'Minimal satu baris bahan baku wajib dimasukkan.',
            'items.*.ingredient_id.required' => 'Bahan baku pada setiap baris wajib dipilih.',
            'items.*.ingredient_id.exists' => 'Bahan baku yang dipilih tidak ditemukan.',
            'items.*.unit_price.numeric' => 'Harga satuan harus berupa angka.',
            'items.*.unit_price.min' => 'Harga satuan tidak boleh bernilai negatif.',
            'items.*.good_quantity.min' => 'Jumlah diterima baik tidak boleh negatif.',
            'items.*.damaged_quantity.min' => 'Jumlah rusak/ditolak tidak boleh negatif.',
            'items.*.quantity.min' => 'Jumlah bahan minimal 0,001.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $poId = $this->input('purchase_order_id');
            if ($poId) {
                $po = PurchaseOrder::find($poId);
                if ($po && $po->status === PurchaseOrderStatus::Cancelled) {
                    $validator->errors()->add('purchase_order_id', 'Purchase Order yang sudah dibatalkan tidak dapat dibuatkan penerimaan bahan.');
                }
            }

            $items = $this->input('items', []);
            if (! is_array($items)) {
                return;
            }

            foreach ($items as $idx => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $hasLegacyQty = isset($item['quantity']) && $item['quantity'] !== '' && (float) $item['quantity'] > 0;
                $goodQty = isset($item['good_quantity']) && $item['good_quantity'] !== '' ? (float) $item['good_quantity'] : 0.0;
                $damagedQty = isset($item['damaged_quantity']) && $item['damaged_quantity'] !== '' ? (float) $item['damaged_quantity'] : 0.0;
                $totalReceived = isset($item['total_received']) && $item['total_received'] !== '' ? (float) $item['total_received'] : null;

                if ($totalReceived !== null && $damagedQty > ($totalReceived + 0.0001)) {
                    $validator->errors()->add(
                        "items.{$idx}.damaged_quantity",
                        'Pada baris #'.($idx + 1).', jumlah rusak tidak boleh melebihi total jumlah diterima.'
                    );
                }

                if (! $hasLegacyQty && ($goodQty + $damagedQty) <= 0) {
                    $validator->errors()->add(
                        "items.{$idx}.good_quantity",
                        'Pada baris #'.($idx + 1).', jumlah diterima baik atau jumlah rusak harus lebih besar dari 0.'
                    );
                }
            }
        });
    }
}
