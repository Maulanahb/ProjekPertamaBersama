<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class NoTestLabel implements ValidationRule
{
    /**
     * Pola label pengujian yang tidak boleh masuk ke data master/kategori.
     */
    private const FORBIDDEN_PATTERN = '/\b(bugtest|test[\s_-]*(audit|qa|muse|recheck|switcher)|muse|claude)\b|^test$/i';

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return;
        }

        if (preg_match(self::FORBIDDEN_PATTERN, $trimmed) === 1) {
            $fail('Kolom :attribute tidak boleh mengandung label pengujian (seperti TEST, BUGTEST, AUDIT, Muse, atau Claude).');
        }
    }

    /**
     * Helper statis untuk memeriksa apakah string mengandung label pengujian terlarang.
     */
    public static function containsForbiddenLabel(?string $value): bool
    {
        if ($value === null || trim($value) === '') {
            return false;
        }

        return preg_match(self::FORBIDDEN_PATTERN, trim($value)) === 1;
    }
}
