<?php

namespace App\Helpers;

use App\Services\Network\PublicNetworkGuard;

/**
 * Backward-compatible facade over `PublicNetworkGuard`. Existing
 * callers that use `PublicIpCheck::isPublic` keep working unchanged.
 * New callers should resolve `PublicNetworkGuard` out of the
 * container so tests can swap it in one place.
 *
 * @deprecated Use `App\Services\Network\PublicNetworkGuard::isPublicIp`
 *             via the container.
 */
class PublicIpCheck
{
    public static function isPublic(string $ip): bool
    {
        return app(PublicNetworkGuard::class)->isPublicIp($ip);
    }
}
