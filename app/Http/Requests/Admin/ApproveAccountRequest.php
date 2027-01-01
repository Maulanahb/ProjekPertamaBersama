<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Rules\PasswordNotContainingEmail;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;

class ApproveAccountRequest extends FormRequest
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
            'auth_mode' => ['required', 'in:hybrid,google_only'],
            'role' => ['required', new Enum(UserRole::class)],
            'password' => [
                'exclude_if:auth_mode,google_only',
                'required',
                'string',
                'confirmed',
                Password::defaults(),
                new PasswordNotContainingEmail($this->route('accountRequest')?->email),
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
            'auth_mode' => 'metode akses',
            'role' => 'peran (role)',
            'password' => 'kata sandi awal',
            'notes' => 'catatan admin',
        ];
    }
}
