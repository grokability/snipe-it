<?php

namespace App\SyncAdapters\Traits;

/**
 * Keeps server-supplied pagination URLs on the configured origin.
 *
 * Every client that follows a server-returned cursor (`@odata.nextLink`,
 * `nextPageUri`, `links.next`, `Link` header `rel=next`, and so on)
 * must route the value through `cursorOnOrigin()` before passing it to
 * `Http::get()`. Guzzle resolves absolute URLs against the `baseUrl`
 * per RFC 3986, which lets an upstream-supplied absolute URL override
 * the base.
 */
trait KeepsCursorOnOrigin
{
    /**
     * Strip a server-supplied URL down to path+query and return it
     * joined to the configured origin. Returns null when the cursor
     * is absent, unparseable, has a path that does not start with `/`,
     * or when the configured origin itself is missing (misconfigured
     * base URL). Null means "stop paginating" for the caller.
     */
    protected function cursorOnOrigin(?string $url, ?string $origin): ?string
    {
        if ($url === null || $url === '' || $origin === null) {
            return null;
        }

        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return null;
        }

        // Reject path-relative cursors with no leading slash
        // ("page2" rather than "/page2"). Rebasing those produced an
        // unparseable "https://hostpage2" that aborted the sync on the
        // next iteration. Fails safe but we'd rather be explicit.
        $path = $parsed['path'] ?? '/';
        if (! str_starts_with($path, '/')) {
            return null;
        }

        return $origin.$path.(isset($parsed['query']) ? '?'.$parsed['query'] : '');
    }

    /**
     * Scheme+host(+port) of the given absolute URL, or null when the
     * input is not a parseable absolute URL.
     */
    protected function configuredOrigin(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
