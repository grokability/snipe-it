<?php

/**
 * Coverage for PublicNetworkGuard's non-IP-classification surface.
 *
 * The IP classification cases (isPublicIp) stay pinned in
 * tests/Unit/Helpers/PublicIpCheckTest.php, which exercises the
 * backward-compatible facade and therefore the same code path.
 * This file covers the three capabilities the service adds on top:
 * loopback host matching, DNS resolution, and pinned-IP CURLOPT_RESOLVE
 * building.
 */

namespace Tests\Unit\Services\Network;

use App\Services\Network\PublicNetworkGuard;

test('isLoopbackHost matches the pre-DNS loopback aliases case insensitively', function (string $host) {
    expect((new PublicNetworkGuard)->isLoopbackHost($host))->toBeTrue();
})->with([
    'localhost' => ['localhost'],
    'localhost mixed case' => ['LocalHost'],
    'ipv4 loopback literal' => ['127.0.0.1'],
    'ipv6 loopback literal' => ['::1'],
    'ipv6 loopback bracketed' => ['[::1]'],
]);

test('isLoopbackHost rejects unrelated hosts', function (string $host) {
    expect((new PublicNetworkGuard)->isLoopbackHost($host))->toBeFalse();
})->with([
    'public host' => ['example.com'],
    'private rfc1918 ip' => ['10.0.0.1'],
    'high loopback ip not in alias list' => ['127.0.0.2'],
    'empty string' => [''],
]);

test('resolveToPublicIp returns null for ip literals', function () {
    $guard = new PublicNetworkGuard;

    expect($guard->resolveToPublicIp('203.0.113.42'))->toBeNull();
    expect($guard->resolveToPublicIp('2001:db8::1'))->toBeNull();
});

test('resolveToPublicIp throws when the hostname only resolves to private ips', function () {
    (new PublicNetworkGuard)->resolveToPublicIp('localhost');
})->throws(\RuntimeException::class);

test('resolveToPublicIp throws when the hostname does not resolve at all', function () {
    (new PublicNetworkGuard)->resolveToPublicIp('nonexistent-'.uniqid().'.invalid');
})->throws(\RuntimeException::class);

test('pinnedResolveEntry returns null for ip literal hosts', function () {
    expect((new PublicNetworkGuard)->pinnedResolveEntry('https://203.0.113.42/path'))->toBeNull();
});

test('pinnedResolveEntry returns null when the url is malformed', function () {
    expect((new PublicNetworkGuard)->pinnedResolveEntry('not-a-url'))->toBeNull();
});

test('pinnedResolveEntry builds host port ip when the hostname resolves publicly', function () {
    $publicHost = 'one.one.one.one';
    $ips = @gethostbynamel($publicHost);
    if (! is_array($ips) || $ips === []) {
        test()->markTestSkipped('DNS resolution for '.$publicHost.' failed. Skipping to avoid egress-less CI flakes.');
    }

    $entry = (new PublicNetworkGuard)->pinnedResolveEntry('https://'.$publicHost.'/path');

    expect($entry)->not->toBeNull();
    expect($entry)->toStartWith($publicHost.':443:');
});
