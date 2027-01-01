<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Rules\PasswordNotContainingEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => Str::lower(trim((string) $this->input('email', ''))),
            'auth_mode' => $this->input('auth_mode') ?: 'hybrid',
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                'unique:users,email',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (str_ends_with(Str::lower((string) $value), '.invalid')) {
                        $fail('Alamat email tidak boleh menggunakan domain arsip (.invalid).');
                    }
                },
            ],
            'auth_mode' => ['required', 'in:hybrid,google_only'],
            'password' => [
                'exclude_if:auth_mode,google_only',
                'required',
                'string',
                'confirmed',
                Password::defaults(),
                new PasswordNotContainingEmail((string) $this->input('email', '')),
            ],
            'role' => ['required', new Enum(UserRole::class)],
            'customer_id' => [
                'nullable',
                'required_if:role,'.UserRole::Customer->value,
                'integer',
                'exists:customers,id',
            ],
            'status' => ['nullable', new Enum(UserStatus::class)],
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
            'auth_mode' => 'metode akses',
            'password' => 'kata sandi',
            'role' => 'peran (role)',
            'customer_id' => 'rumah sakit / klien',
            'status' => 'status akun',
        ];
    }
}
