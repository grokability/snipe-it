<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that a locale code is one of the keys in the authoritative
 * `localizations.languages` translation array.
 */
class SupportedLocale implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value) || ! in_array($value, array_keys((array) trans('localizations.languages')), true)) {
            $fail(trans('validation.in', ['attribute' => $attribute]));
        }
    }
}
