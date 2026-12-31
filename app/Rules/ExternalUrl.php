<?php

namespace App\Rules;

use App\Services\Network\PublicNetworkGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Reject URLs that point at loopback, link-local, private-network, or
 * otherwise-non-public addresses so a super-admin can't be tricked (or
 * accidentally) turn the outbound webhook path into an SSRF primitive
 * against 169.254.169.254, 127.0.0.1, RFC-1918, [::1], and friends.
 *
 * The rule is intentionally scheme-strict (http/https only): the previous
 * webhook validator accepted ftp:// and irc://, which have no legitimate
 * webhook use and expand the attack surface.
 *
 * Callers that need the DNS-rebinding window closed (sync adapters
 * reaching admin-chosen hosts at pull time) pair this rule with
 * `PublicNetworkGuard::pinnedResolveEntry` at request time, so the
 * outbound Guzzle request connects to the IP that was validated here.
 */
class ExternalUrl implements ValidationRule
{
    /**
     * Each caller specifies which config flag disables the IP-range
     * check for its context. Webhooks and sync adapters have separate
     * SSRF threat models (event-driven push vs admin-triggered pull),
     * so operators can opt into internal targets for one without
     * loosening the other.
     */
    public function __construct(private string $allowInternalConfigKey) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            $fail(trans('validation.external_url'));

            return;
        }

        $parts = parse_url($value);

        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            $fail(trans('validation.external_url'));

            return;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            $fail(trans('validation.external_url'));

            return;
        }

        // Operators who legitimately need to point at an on-LAN target
        // flip the context-specific env in .env. Scheme restrictions
        // above still apply, only the IP-range check is skipped.
        if (config($this->allowInternalConfigKey)) {
            return;
        }

        $host = $parts['host'];

        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        $guard = app(PublicNetworkGuard::class);

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $guard->resolveHost($host);

        if ($ips === []) {
            $fail(trans('validation.external_url'));

            return;
        }

        foreach ($ips as $ip) {
            if (! $guard->isPublicIp($ip)) {
                $fail(trans('validation.external_url'));

                return;
            }
        }
    }
}
