<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Line-by-line validation for the three MCP trusted-list textareas on
 * Settings -> API.
 *
 * Shared across three fields via static factories:
 *   - ::schemes()          for mcp_trusted_custom_schemes
 *   - ::redirectDomains()  for mcp_trusted_redirect_domains
 *   - ::autoApproveHosts() for mcp_auto_approve_hosts
 *
 * Parsing (blank-line + '#'-comment skipping) so the validator sees exactly
 * the entries the config merge will later pick up.
 */
class McpTrustedList implements ValidationRule
{
    private function __construct(private readonly bool $isScheme) {}

    public static function schemes(): self
    {
        return new self(isScheme: true);
    }

    public static function redirectDomains(): self
    {
        return new self(isScheme: false);
    }

    public static function autoApproveHosts(): self
    {
        return new self(isScheme: false);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail(trans('admin/settings/mcp.trusted_list_not_string'));

            return;
        }

        $lineNumber = 0;
        foreach (preg_split('/\r\n|\r|\n/', $value) as $line) {
            $lineNumber++;
            $trimmed = trim((string) $line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }

            $error = $this->validateEntry($trimmed);
            if ($error !== null) {
                $fail(trans('admin/settings/mcp.trusted_list_entry_invalid', [
                    'line' => (string) $lineNumber,
                    'value' => $trimmed,
                    'reason' => $error,
                ]));

                return;
            }
        }
    }

    private function validateEntry(string $entry): ?string
    {
        return $this->isScheme
            ? $this->validateScheme($entry)
            : $this->validateUrlPrefix($entry);
    }

    /**
     * Snipe-IT stores schemes bare (no `://`), so this rejects lines
     * that include scheme separators or any other URI structure.
     */
    private function validateScheme(string $value): ?string
    {
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+\-.]*$/', $value) !== 1) {
            return trans('admin/settings/mcp.trusted_list_scheme_invalid');
        }

        return null;
    }

    /**
     * http(s) URL with a real host. Path portions are allowed - admins
     * may paste https://client.example.com/mcp/callback to narrow
     * trust.
     */
    private function validateUrlPrefix(string $value): ?string
    {
        if (preg_match('/\s/', $value) === 1) {
            return trans('admin/settings/mcp.trusted_list_url_unparseable');
        }

        $parts = parse_url($value);
        if ($parts === false) {
            return trans('admin/settings/mcp.trusted_list_url_unparseable');
        }

        if (empty($parts['scheme']) || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return trans('admin/settings/mcp.trusted_list_url_scheme_required');
        }

        if (empty($parts['host'])) {
            return trans('admin/settings/mcp.trusted_list_url_host_required');
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            return trans('admin/settings/mcp.trusted_list_url_no_query_or_fragment');
        }

        return null;
    }
}
