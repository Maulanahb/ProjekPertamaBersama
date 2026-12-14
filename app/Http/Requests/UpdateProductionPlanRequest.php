<?php

namespace App\Http\Requests;

use App\Enums\ProductionPlanStatus;
use App\Models\CateringOrder;
use App\Models\ProductionPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class UpdateProductionPlanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'catering_order_id' => ['nullable', 'integer', 'exists:catering_orders,id'],
            'plan_date' => ['required', 'date'],
            'production_date' => ['required', 'date', 'after_or_equal:plan_date'],
            'status' => ['required', new Enum(ProductionPlanStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required_with:items', 'integer', 'exists:products,id', 'distinct'],
            'items.*.planned_quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var ProductionPlan|null $plan */
            $plan = $this->route('productionPlan');
            if (! $plan instanceof ProductionPlan) {
                return;
            }

            $existingOrderId = $plan->catering_order_id;
            $submittedOrderId = $this->filled('catering_order_id') ? (int) $this->input('catering_order_id') : null;

            // Jika rencana sudah terikat ke pesanan, pesanan tidak boleh dilepas atau diganti
            if ($existingOrderId !== null) {
                if ($submittedOrderId !== null && $submittedOrderId !== (int) $existingOrderId) {
                    $validator->errors()->add(
                        'catering_order_id',
                        'Pesanan katering pada rencana produksi yang sudah terhubung tidak dapat diubah.'
                    );

                    return;
                }

                $order = CateringOrder::with('details')->find($existingOrderId);
                if ($order) {
                    $expectedDate = $order->delivery_date?->format('Y-m-d');
                    $submittedDate = (string) $this->input('production_date');
                    if ($expectedDate && $submittedDate !== '' && $submittedDate !== $expectedDate) {
                        $validator->errors()->add(
                            'production_date',
                            "Tanggal jadwal produksi ({$submittedDate}) harus sama dengan tanggal pesanan {$order->order_number} ({$expectedDate})."
                        );
                    }

                    $submittedItems = $this->input('items');
                    if (is_array($submittedItems) && $submittedItems !== []) {
                        $expectedMap = $order->details
                            ->groupBy('product_id')
                            ->map(fn ($rows): int => (int) $rows->sum('quantity'))
                            ->sortKeys()
                            ->all();

                        $submittedMap = collect($submittedItems)
                            ->groupBy(fn ($row): int => (int) ($row['product_id'] ?? 0))
                            ->map(fn ($rows): int => (int) $rows->sum(fn ($r): int => (int) ($r['planned_quantity'] ?? 0)))
                            ->sortKeys()
                            ->all();

                        if ($submittedMap !== $expectedMap) {
                            Log::warning('Percobaan mengubah menu/porsi rencana produksi berbeda dari pesanan.', [
                                'user_id' => $this->user()?->id,
                                'production_plan_id' => $plan->id,
                                'catering_order_id' => $order->id,
                                'expected_items' => $expectedMap,
                                'submitted_items' => $submittedMap,
                            ]);

                            $validator->errors()->add(
                                'items',
                                "Menu dan jumlah porsi rencana produksi terkunci mengikuti pesanan {$order->order_number} dan tidak dapat diubah secara manual."
                            );
                        }
                    }
                }
            }
        });
    }

    /**
     * Custom validation messages in Indonesian.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'catering_order_id.exists' => 'Pesanan katering yang dipilih tidak ditemukan di database.',
            'plan_date.required' => 'Tanggal perencanaan harus diisi.',
            'plan_date.date' => 'Format tanggal perencanaan tidak valid.',
            'production_date.required' => 'Tanggal jadwal masak / produksi harus diisi.',
            'production_date.date' => 'Format tanggal produksi tidak valid.',
            'production_date.after_or_equal' => 'Tanggal jadwal produksi tidak boleh mendahului tanggal perencanaan.',
            'status.required' => 'Status rencana produksi wajib ditentukan.',
            'items.*.product_id.required_with' => 'Menu hidangan wajib dipilih.',
            'items.*.product_id.exists' => 'Menu hidangan yang dipilih tidak ditemukan di database.',
            'items.*.product_id.distinct' => 'Menu hidangan tidak boleh dipilih ganda. Silakan satukan porsinya dalam satu baris.',
            'items.*.planned_quantity.required_with' => 'Jumlah porsi wajib diisi.',
            'items.*.planned_quantity.integer' => 'Jumlah porsi harus berupa bilangan bulat.',
            'items.*.planned_quantity.min' => 'Jumlah porsi minimal 1 porsi.',
        ];
    }
}
