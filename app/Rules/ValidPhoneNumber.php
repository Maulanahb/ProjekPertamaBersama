<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidPhoneNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return;
        }

        if (! preg_match('/^[0-9+\-\s()]+$/', $trimmed)) {
            $fail('Nomor telepon hanya boleh berisi angka, spasi, tanda +, tanda hubung (-), dan tanda kurung ().');

            return;
        }

        $digitsOnly = preg_replace('/\D/', '', $trimmed) ?? '';
        if (strlen($digitsOnly) < 7 || strlen($digitsOnly) > 20) {
            $fail('Nomor telepon harus terdiri dari 7 hingga 20 digit angka yang valid.');
        }
    }
}
