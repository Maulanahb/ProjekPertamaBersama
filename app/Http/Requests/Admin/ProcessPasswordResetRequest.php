<?php

namespace App\Http\Requests\Admin;

use App\Rules\PasswordNotContainingEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ProcessPasswordResetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isAuto = $this->input('mode') === 'auto';

        return [
            'mode' => ['nullable', 'string', 'in:auto,manual'],
            'password' => $isAuto ? ['nullable', 'string'] : [
                'required',
                'string',
                'confirmed',
                Password::defaults(),
                new PasswordNotContainingEmail($this->route('passwordReset')?->email),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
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
            'password' => 'kata sandi baru',
            'notes' => 'catatan admin',
        ];
    }

    /**
     * Pesan kesalahan validasi eksplisit dalam Bahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'password.min' => 'Kata sandi baru minimal harus terdiri dari :min karakter.',
        ];
    }
}
