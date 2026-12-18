<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\User;
use App\Rules\ValidPhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerRequest extends FormRequest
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

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'unique:customers,name'],
            'city' => ['nullable', 'string', 'max:100'],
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
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama rumah sakit / klien',
            'city' => 'kota / wilayah',
            'preferred_intake_channel' => 'kanal PO utama',
            'payment_term_days' => 'termin pembayaran (TOP)',
            'phone' => 'nomor telepon',
            'email' => 'alamat email',
            'address' => 'alamat pengiriman',
            'notes' => 'catatan pengiriman',
            'is_active' => 'status aktif',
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
            'email.email' => 'Format alamat email tidak valid.',
        ];
    }
}
