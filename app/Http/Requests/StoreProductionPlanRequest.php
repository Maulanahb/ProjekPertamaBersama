<?php

namespace App\Http\Requests;

use App\Enums\ProductionPlanStatus;
use App\Models\CateringOrder;
use App\Models\ProductionPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Validator;

class StoreProductionPlanRequest extends FormRequest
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
            'catering_order_id' => ['required', 'integer', 'exists:catering_orders,id'],
            'plan_date' => ['required', 'date'],
            'production_date' => ['required', 'date', 'after_or_equal:plan_date'],
            'status' => ['nullable', 'string', 'in:draft,scheduled'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array'],
            'items.*.product_id' => ['required_with:items', 'integer', 'exists:products,id', 'distinct'],
            'items.*.planned_quantity' => ['required_with:items', 'integer', 'min:1'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Validasi lanjutan: status pesanan harus terkonfirmasi, tidak duplikat,
     * tanggal cocok, dan menu/porsi tidak boleh dipaksa berbeda dari pesanan.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('catering_order_id')) {
                return;
            }

            $orderId = (int) $this->input('catering_order_id');
            $order = CateringOrder::with('details')->find($orderId);

            if (! $order) {
                $validator->errors()->add('catering_order_id', 'Pesanan katering yang dipilih tidak ditemukan.');

                return;
            }

            if ($order->status !== 'confirmed') {
                $statusLabels = [
                    'pending' => 'Pending (belum dikonfirmasi)',
                    'draft' => 'Draft (belum dikonfirmasi)',
                    'processing' => 'Diproses',
                    'delivered' => 'Selesai',
                    'completed' => 'Selesai',
                    'cancelled' => 'Dibatalkan',
                ];
                $label = $statusLabels[$order->status] ?? $order->status;
                $validator->errors()->add(
                    'catering_order_id',
                    "Pesanan {$order->order_number} berstatus {$label}. Hanya pesanan berstatus Dikonfirmasi yang dapat dibuatkan rencana produksi."
                );

                return;
            }

            if ($order->details->isEmpty()) {
                $validator->errors()->add(
                    'catering_order_id',
                    "Pesanan {$order->order_number} tidak memiliki rincian menu hidangan."
                );

                return;
            }

            $hasActivePlan = ProductionPlan::query()
                ->where('catering_order_id', $order->id)
                ->where('status', '!=', ProductionPlanStatus::Cancelled->value)
                ->exists();

            if ($hasActivePlan) {
                $validator->errors()->add(
                    'catering_order_id',
                    "Pesanan {$order->order_number} sudah memiliki rencana produksi aktif. Satu pesanan hanya boleh memiliki satu rencana aktif."
                );

                return;
            }

            $expectedDate = $order->delivery_date?->format('Y-m-d');
            $submittedDate = (string) $this->input('production_date');
            if ($expectedDate && $submittedDate !== '' && $submittedDate !== $expectedDate) {
                $validator->errors()->add(
                    'production_date',
                    "Tanggal jadwal produksi ({$submittedDate}) harus sama dengan tanggal acara/penerimaan pesanan {$order->order_number} ({$expectedDate})."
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
                    Log::warning('Percobaan membuat rencana produksi dengan menu/porsi berbeda dari pesanan.', [
                        'user_id' => $this->user()?->id,
                        'catering_order_id' => $order->id,
                        'order_number' => $order->order_number,
                        'expected_items' => $expectedMap,
                        'submitted_items' => $submittedMap,
                    ]);

                    $validator->errors()->add(
                        'items',
                        "Menu dan jumlah porsi rencana produksi terkunci mengikuti pesanan {$order->order_number} dan tidak dapat diubah secara manual."
                    );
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
            'catering_order_id.required' => 'Pesanan katering wajib dipilih untuk membuat rencana produksi.',
            'catering_order_id.integer' => 'Referensi pesanan katering tidak valid.',
            'catering_order_id.exists' => 'Pesanan katering yang dipilih tidak ditemukan di database.',
            'plan_date.required' => 'Tanggal perencanaan harus diisi.',
            'plan_date.date' => 'Format tanggal perencanaan tidak valid.',
            'production_date.required' => 'Tanggal jadwal masak / produksi harus diisi.',
            'production_date.date' => 'Format tanggal produksi tidak valid.',
            'production_date.after_or_equal' => 'Tanggal jadwal produksi tidak boleh mendahului tanggal perencanaan.',
            'items.*.product_id.required_with' => 'Menu hidangan wajib dipilih.',
            'items.*.product_id.exists' => 'Menu hidangan yang dipilih tidak ditemukan di database.',
            'items.*.product_id.distinct' => 'Menu hidangan tidak boleh dipilih ganda. Silakan satukan porsinya dalam satu baris.',
            'items.*.planned_quantity.required_with' => 'Jumlah porsi wajib diisi.',
            'items.*.planned_quantity.integer' => 'Jumlah porsi harus berupa bilangan bulat.',
            'items.*.planned_quantity.min' => 'Jumlah porsi minimal 1 porsi.',
        ];
    }
}
