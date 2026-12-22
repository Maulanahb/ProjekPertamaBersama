<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Customer;
use App\Models\User;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateCustomerRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user !== null && $user->role === UserRole::Admin;
    }

    protected function prepareForValidation(): void
    {
        if (! array_key_exists('nota_code', $this->all()) || ! is_string($this->input('nota_code'))) {
            return;
        }

        $normalized = Str::upper(trim($this->input('nota_code')));

        $this->merge([
            'nota_code' => $normalized === '' ? null : $normalized,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Customer|string|int|null $customer */
        $customer = $this->route('customer');
        $customerId = $customer instanceof Customer ? $customer->id : $customer;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('customers', 'name')->ignore($customerId),
            ],
            'city' => ['nullable', 'string', 'max:100'],
            'nota_code' => [
                'sometimes',
                'nullable',
                'string',
                'max:20',
                'regex:/^[A-Z0-9]+$/',
                Rule::unique('customers', 'nota_code')->ignore($customerId),
            ],
            'preferred_intake_channel' => ['nullable', 'string', 'in:pdf,image,text,excel,portal,api,manual'],
            'payment_term_days' => ['nullable', 'integer', 'min:0', 'max:180'],
            'phone' => ['nullable', 'string', 'max:50', new ValidPhoneNumber],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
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
            'name.required' => 'Nama pelanggan wajib diisi.',
            'name.unique' => 'Nama pelanggan sudah terdaftar dalam sistem, silakan gunakan nama lain.',
            'nota_code.max' => 'Kode nota RS maksimal 20 karakter.',
            'nota_code.regex' => 'Kode nota RS hanya boleh berisi huruf kapital dan angka (A-Z, 0-9) tanpa spasi atau simbol.',
            'nota_code.unique' => 'Kode nota RS sudah digunakan rumah sakit lain, silakan gunakan kode berbeda.',
            'email.email' => 'Format alamat email tidak valid.',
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
            'name' => 'nama rumah sakit / klien',
            'city' => 'kota / wilayah',
            'nota_code' => 'kode nota RS',
            'preferred_intake_channel' => 'kanal PO utama',
            'payment_term_days' => 'termin pembayaran (TOP)',
            'phone' => 'nomor telepon',
            'email' => 'alamat email',
            'address' => 'alamat pengiriman',
            'notes' => 'catatan pengiriman',
            'is_active' => 'status aktif',
        ];
    }
}
