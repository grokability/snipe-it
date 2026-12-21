<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Write-time validation for the branding Custom CSS field.
 *
 * Both the save-time validator (this class, via `validate()`) and
 * the read-time backstop in `Setting::show_custom_css()` call
 * `reason()` so the rejection rules live in exactly one place and
 * cannot drift out of sync between the two surfaces.
 */
class SafeBrandingCss implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $reason = self::reason(is_string($value) ? $value : null);
        if ($reason !== null) {
            $fail("validation.safe_branding_css.{$reason}")->translate();
        }
    }

    /**
     * Single source of truth for which branding-CSS inputs are forbidden.
     *
     * Returns the key suffix of the rejection reason
     * (`backslash`, `control_bytes`, `custom_properties`, `import`,
     * `image_functions`, `url_value`) or null when the input is
     * acceptable. Suffixes map 1:1 to `validation.safe_branding_css.*`
     * translation keys. An empty / null value is acceptable.
     */
    public static function reason(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        // CSS escape sequences (`\69`, `\\XX`) are decoded by the
        // browser before tokenization, so any backslash in branding
        // CSS can hide a forbidden keyword from the other detectors
        // in this method. Legitimate branding CSS has no need of them.
        if (str_contains($value, '\\')) {
            return 'backslash';
        }

        // ASCII control bytes are stripped by the browser's URL
        // parser and can cloak a scheme past the url() allowlist.
        // Allow the ordinary whitespace trio (CR / LF / tab) that
        // humans actually put in their CSS.
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
            return 'control_bytes';
        }

        // Custom-property declarations (`--name:`) let a planter
        // stash an arbitrary value that `var(--name)` can inject
        // into a url() argument at computed-value time, bypassing
        // the literal-text url() allowlist.
        if (preg_match('/--[a-zA-Z0-9_-]+\s*:/', $value)) {
            return 'custom_properties';
        }

        // Strip comments the way the browser does before token
        // recognition, so `@im/*c*/port` can't slip the @import
        // detector below.
        $normalized = (string) preg_replace('#/\*.*?\*/#s', '', $value);

        // @import at any position, in any case. Branding CSS loads
        // through the settings-UI upload flow under /uploads/, never
        // via @import.
        if (preg_match('/@import\b/i', $normalized)) {
            return 'import';
        }

        // image(), image-set(), cross-fade() and their -webkit-
        // variants reach the same external-fetch primitive as url().
        // The url() allowlist already blocks external hosts, so route
        // every image load through url() for a consistent check.
        if (preg_match('/\b(?:-webkit-)?(?:image-set|image|cross-fade)\s*\(/i', $normalized)) {
            return 'image_functions';
        }

        // Walk every url() call and apply the allowlist. Branding
        // CSS only needs to point at same-origin relative paths
        // (/uploads/..., images/...).
        if (preg_match_all('/\burl\s*\(\s*([^)]*)\)/i', $normalized, $matches)) {
            foreach ($matches[1] as $raw) {
                $urlValue = trim($raw, " \t\n\r\"'");
                if ($urlValue === '') {
                    continue;
                }
                if (str_contains($urlValue, '\\')
                    || preg_match('/[\x00-\x1F\x7F]/', $urlValue)
                    || stripos($urlValue, 'var(') !== false
                    || preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*:|^//#', $urlValue)
                ) {
                    return 'url_value';
                }
            }
        }

        return null;
    }
}
