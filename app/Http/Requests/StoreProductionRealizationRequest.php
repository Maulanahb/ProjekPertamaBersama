<?php

namespace App\Http\Requests;

use App\Enums\ProductionPlanStatus;
use App\Models\ProductionPlan;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProductionRealizationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        // Hanya role produksi yang berwenang mencatat realisasi masak
        return $user->isProduksi();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'production_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.detail_id' => ['required', 'integer', 'exists:production_plan_details,id'],
            'items.*.actual_quantity' => ['required', 'integer', 'min:0'],
            'items.*.confirm_over_target' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
            'material_usages' => ['nullable', 'array'],
            'material_usages.*.ingredient_id' => ['required_with:material_usages', 'integer', 'exists:ingredients,id'],
            'material_usages.*.planned_quantity' => ['nullable', 'numeric', 'min:0'],
            'material_usages.*.actual_quantity' => ['nullable', 'numeric', 'min:0'],
            'material_usages.*.remaining_quantity' => ['nullable', 'numeric', 'min:0'],
            'material_usages.*.waste_quantity' => ['nullable', 'numeric', 'min:0'],
            'material_usages.*.unit' => ['nullable', 'string', 'max:50'],
            'material_usages.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'production_date' => 'tanggal produksi',
            'notes' => 'catatan',
            'items' => 'daftar menu realisasi',
            'items.*.detail_id' => 'detail menu',
            'items.*.actual_quantity' => 'jumlah porsi aktual',
            'items.*.notes' => 'catatan menu',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Setidaknya harus ada satu menu yang dicatat realisasinya.',
            'items.*.actual_quantity.required' => 'Jumlah porsi aktual wajib diisi.',
            'items.*.actual_quantity.integer' => 'Jumlah porsi aktual harus berupa bilangan bulat.',
            'items.*.actual_quantity.min' => 'Jumlah porsi aktual tidak boleh bernilai negatif.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            /** @var ProductionPlan|null $plan */
            $plan = $this->route('productionPlan');

            if (! $plan) {
                $validator->errors()->add('plan', 'Rencana produksi tidak ditemukan.');

                return;
            }

            // Rencana produksi harus berstatus in_progress
            $statusValue = $plan->status instanceof ProductionPlanStatus ? $plan->status->value : $plan->status;
            if ($statusValue !== ProductionPlanStatus::InProgress->value) {
                if ($statusValue === ProductionPlanStatus::Completed->value) {
                    $validator->errors()->add('plan', 'Rencana produksi sudah selesai dan tidak dapat menerima pencatatan realisasi baru.');
                } else {
                    $validator->errors()->add('plan', 'Pencatatan realisasi hanya dapat dilakukan pada rencana produksi yang sedang berjalan (in_progress).');
                }

                return;
            }

            // Validasi bahwa seluruh detail_id adalah bagian sah dari rencana produksi ini + guard over-target
            $validDetails = $plan->details()->get(['id', 'planned_quantity'])->keyBy('id');
            $inputItems = $this->input('items', []);

            foreach ($inputItems as $index => $item) {
                $detailId = isset($item['detail_id']) ? (int) $item['detail_id'] : null;
                if ($detailId && ! $validDetails->has($detailId)) {
                    $validator->errors()->add(
                        "items.{$index}.detail_id",
                        'Detail menu yang dipilih bukan bagian dari rencana produksi ini.'
                    );

                    continue;
                }

                if ($detailId && isset($item['actual_quantity']) && is_numeric($item['actual_quantity'])) {
                    $plannedQty = (int) $validDetails->get($detailId)->planned_quantity;
                    $actualQty = (int) $item['actual_quantity'];

                    if ($actualQty > $plannedQty) {
                        $confirmed = filter_var($item['confirm_over_target'] ?? $this->input('confirm_over_target', false), FILTER_VALIDATE_BOOLEAN);
                        $noteText = trim((string) ($item['notes'] ?? $this->input('notes', '')));

                        if (! $confirmed) {
                            $validator->errors()->add(
                                "items.{$index}.confirm_over_target",
                                "Jumlah porsi aktual ({$actualQty}) melebihi target rencana ({$plannedQty}). Centang konfirmasi kelebihan porsi dan isi catatan."
                            );
                        }

                        if ($noteText === '') {
                            $validator->errors()->add(
                                "items.{$index}.notes",
                                "Catatan wajib diisi bila jumlah porsi aktual ({$actualQty}) melebihi target rencana ({$plannedQty})."
                            );
                        }
                    }
                }
            }
        });
    }
}
