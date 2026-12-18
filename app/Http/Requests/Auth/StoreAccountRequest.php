<?php

namespace App\Http\Requests\Auth;

use App\Enums\AccountRequestStatus;
use App\Enums\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => Str::lower(trim((string) $this->input('email'))),
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'website' => ['nullable', 'max:0'],
            'name' => ['required', 'string', 'min:3', 'max:255', "regex:/^[\\p{L}\\s.'-]+$/u"],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                'unique:users,email',
                Rule::unique('account_requests', 'email')->where(function ($query) {
                    return $query
                        ->where('status', AccountRequestStatus::Diajukan->value)
                        ->whereNull('deleted_at');
                }),
            ],
            'requested_role' => [
                'required',
                Rule::in([
                    UserRole::Gudang->value,
                ]),
            ],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^(\+62|62|0)[0-9\s-]{7,16}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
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
            'website.max' => 'Permintaan tidak valid.',
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.min' => 'Nama lengkap minimal 3 karakter.',
            'name.regex' => 'Nama lengkap hanya boleh berisi huruf, spasi, titik, tanda petik, atau tanda hubung.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar di sistem atau masih memiliki pengajuan akun yang menunggu persetujuan Admin.',
            'requested_role.required' => 'Silakan pilih peran/departemen yang dibutuhkan.',
            'requested_role.in' => 'Peran yang dipilih tidak tersedia pada formulir pengajuan publik.',
            'phone.regex' => 'Format nomor telepon tidak valid. Gunakan angka yang diawali 0, 62, atau +62 (8–15 digit).',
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
            'name' => 'nama lengkap',
            'email' => 'alamat email',
            'requested_role' => 'peran yang dibutuhkan',
            'phone' => 'nomor telepon/WhatsApp',
            'notes' => 'catatan pengajuan',
        ];
    }
}
