<?php

namespace App\Services\Network;

/**
 * Single home for every "is this IP/host/URL safe to reach" decision
 * Snipe-IT makes on inbound or outbound paths. Covers:
 *
 *   - IP classification (public vs loopback/private/link-local/
 *     multicast/broadcast/unspecified, with IPv6 transition-prefix
 *     unwrapping for NAT64, 6to4, Teredo, IPv4-mapped).
 *   - Host-string loopback matching for pre-DNS checks on redirect
 *     URIs and OAuth client metadata.
 *   - Just-in-time DNS resolution that returns a pinned public IP
 *     for CURLOPT_RESOLVE, so an attacker-controlled DNS can't
 *     rebind the hostname between save-time validation and the
 *     actual outbound connection.
 *
 * Bound as a singleton in `AppServiceProvider`, so tests can swap
 * the implementation via `app()->instance(PublicNetworkGuard::class,
 * $stub)` instead of mocking several static helpers.
 */
class PublicNetworkGuard
{
    /**
     * Pre-DNS host names that denote the local machine. Admins who
     * legitimately want to point at a local service go through the
     * context-specific `allow_internal_targets` config knob rather
     * than listing the hostname here.
     */
    public const LOOPBACK_HOSTS = [
        'localhost',
        '127.0.0.1',
        '[::1]',
        '::1',
    ];

    /**
     * True when the given IP resolves to a publicly-routable target.
     * Returns false for loopback, RFC-1918 private, link-local,
     * unique-local, multicast, broadcast, unspecified, and IPv6
     * transition prefixes whose embedded IPv4 is itself non-public.
     *
     * PHP's `FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE`
     * handles most ranges but misses two cases this method covers
     * explicitly:
     *   1. The unspecified address (`::` and `0.0.0.0`) is not
     *      classified as reserved by `filter_var` across all PHP
     *      versions.
     *   2. IPv6 transition prefixes (NAT64, 6to4, Teredo, IPv4-
     *      mapped) embed an IPv4 target inside a globally-routable
     *      IPv6 wrapper. `filter_var` only inspects the wrapper, so
     *      an attacker supplying an IPv6 literal like
     *      `64:ff9b::169.254.169.254` slips past the guard on any
     *      host with NAT64/6to4/Teredo tunneling. See
     *      GHSA-5j6m-rr83-rpj7.
     */
    public function isPublicIp(string $ip): bool
    {
        if ($ip === '::' || $ip === '0.0.0.0') {
            return false;
        }

        $embedded = $this->extractTransitionIpv4($ip);
        if ($embedded !== null) {
            return $this->isPublicIp($embedded);
        }

        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }

    /**
     * True when `$host` is one of the hardcoded loopback aliases.
     * Case-insensitive on purpose: some clients uppercase `Localhost`
     * when assembling redirect URIs.
     */
    public function isLoopbackHost(string $host): bool
    {
        return in_array(strtolower($host), self::LOOPBACK_HOSTS, true);
    }

    /**
     * Resolve `$host` via `gethostbynamel` (nsswitch-aware, matches
     * the resolver the outbound HTTP client uses) and `dns_get_record`
     * for AAAA, returning every IPv4 and IPv6 address that comes back.
     * Returns an empty array when nothing resolves.
     *
     * @return list<string>
     */
    public function resolveHost(string $host): array
    {
        $ips = [];

        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            foreach ($v4 as $ip) {
                $ips[] = $ip;
            }
        }

        $v6 = @dns_get_record($host, DNS_AAAA);
        if (is_array($v6)) {
            foreach ($v6 as $r) {
                if (! empty($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Resolve `$host` and return the first IP that passes
     * `isPublicIp`. Returns null when `$host` is already an IP
     * literal (nothing to pin). Throws `\RuntimeException` when
     * resolution succeeds but no address is publicly routable (DNS
     * has rebound to a private target or the host never resolved
     * publicly) or when resolution fails entirely.
     */
    public function resolveToPublicIp(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $candidates = $this->resolveHost($host);

        foreach ($candidates as $ip) {
            if ($this->isPublicIp($ip)) {
                return $ip;
            }
        }

        throw new \RuntimeException(
            sprintf('Host %s has no publicly-routable IP at request time (possible DNS rebinding).', $host),
        );
    }

    /**
     * Build a `host:port:ip` entry suitable for CURLOPT_RESOLVE from
     * the current public IP of `$url`'s host. Returns null when the
     * URL is unparseable, has no scheme, or uses an IP literal (no
     * DNS to pin). Propagates the `\RuntimeException` from
     * `resolveToPublicIp` when the host no longer resolves publicly.
     */
    public function pinnedResolveEntry(string $url): ?string
    {
        $parts = parse_url($url);
        if (empty($parts['host']) || empty($parts['scheme'])) {
            return null;
        }

        $host = $parts['host'];
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
        }

        $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);

        $pinnedIp = $this->resolveToPublicIp($host);
        if ($pinnedIp === null) {
            return null;
        }

        return sprintf('%s:%d:%s', $host, $port, $pinnedIp);
    }

    /**
     * Pull the embedded IPv4 out of an IPv6 transition prefix (IPv4-
     * mapped, NAT64, 6to4, Teredo), or null if `$ip` is not one of
     * those. Transport-agnostic on purpose. We don't check whether
     * the current host actually has the tunnel up. Defense in depth
     * means blocking these prefixes regardless.
     */
    private function extractTransitionIpv4(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return null;
        }

        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return null;
        }

        $words = array_values(unpack('n8', $packed));

        // IPv4-mapped IPv6 (RFC 4291 section 2.5.5.2): ::ffff:0:0/96.
        if ($words[0] === 0 && $words[1] === 0 && $words[2] === 0
            && $words[3] === 0 && $words[4] === 0 && $words[5] === 0xFFFF) {
            return long2ip(($words[6] << 16) | $words[7]);
        }

        // NAT64 well-known prefix (RFC 6052): 64:ff9b::/96.
        if ($words[0] === 0x0064 && $words[1] === 0xFF9B
            && $words[2] === 0 && $words[3] === 0
            && $words[4] === 0 && $words[5] === 0) {
            return long2ip(($words[6] << 16) | $words[7]);
        }

        // 6to4 (RFC 3056): 2002::/16.
        if ($words[0] === 0x2002) {
            return long2ip(($words[1] << 16) | $words[2]);
        }

        // Teredo (RFC 4380): 2001:0000::/32.
        if ($words[0] === 0x2001 && $words[1] === 0x0000) {
            return long2ip((($words[6] ^ 0xFFFF) << 16) | ($words[7] ^ 0xFFFF));
        }

        return null;
    }
}
