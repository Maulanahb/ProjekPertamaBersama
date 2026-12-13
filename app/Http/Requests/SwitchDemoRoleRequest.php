<?php

namespace App\Http\Requests;

use App\Services\DemoRoleSwitcherService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SwitchDemoRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $switcher = app(DemoRoleSwitcherService::class);

        return $switcher->isEnabled() && $switcher->canUseSwitcher($this->user(), $this);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(DemoRoleSwitcherService::allowedRoles())],
        ];
    }

    /**
     * Pesan validasi berbahasa Indonesia.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'role.required' => 'Peran tujuan demo wajib dipilih.',
            'role.string' => 'Format peran tujuan demo tidak valid.',
            'role.in' => 'Peran tujuan demo tidak valid. Pilih Admin, Gudang, Produksi, atau Owner.',
        ];
    }
}
