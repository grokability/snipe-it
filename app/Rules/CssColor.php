<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class CssColor implements ValidationRule
{
    /**
     * Anchored regex that accepts hex (3/4/6/8 digits), `rgb(...)`,
     * `rgba(...)`, `hsl(...)`, and `hsla(...)` and nothing else.
     *
     * Single source of truth for every write-time color check in the
     * app: this Rule's `validate()`, the read-time `sanitize()` helper,
     * the `css_color` string rule registered in
     * `ValidationServiceProvider` (which model `$rules` arrays need
     * because PHP property defaults cannot hold `new CssColor()`), and
     * any direct callers.
     */
    public const PATTERN = '/^(?:#[0-9a-fA-F]{3,8}|rgba?\(\s*[\d.]+\s*,\s*[\d.]+\s*,\s*[\d.]+\s*(?:,\s*[\d.]+\s*)?\)|hsla?\(\s*[\d.]+\s*,\s*[\d.]+%\s*,\s*[\d.]+%\s*(?:,\s*[\d.]+\s*)?\))$/i';

    /**
     * Return $value if it is a safe CSS color, otherwise return $default.
     * Use this for defense-in-depth when rendering color values already in the database.
     */
    public static function sanitize(?string $value, string $default): string
    {
        if ($value && preg_match(self::PATTERN, trim($value))) {
            return $value;
        }

        return $default;
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match(self::PATTERN, $value)) {
            $fail(trans('validation.css_color'));
        }
    }
}
