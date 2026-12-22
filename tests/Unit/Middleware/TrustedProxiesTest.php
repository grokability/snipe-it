<?php

namespace Tests\Unit\Middleware;

use App\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

function makeSpoofedRequest(string $remoteAddr, string $forwardedFor): Request
{
    $request = Request::create('http://example.com/test', 'GET', [], [], [], [
        'REMOTE_ADDR' => $remoteAddr,
    ]);
    $request->headers->set('X-Forwarded-For', $forwardedFor);

    return $request;
}

afterEach(function () {
    // These are process-wide statics on the Symfony/Illuminate classes, not
    // part of the Laravel application container, so they survive the
    // per-test application reset and must be cleared manually.
    Request::setTrustedProxies([], -1);
    TrustProxies::flushState();
});

test('untrusted direct client cannot spoof its ip by default', function () {
    config([
        'trustedproxy.proxies' => '',
        'trustedproxy.headers' => '',
    ]);

    $request = makeSpoofedRequest('203.0.113.9', '1.1.1.1');

    $resolvedIp = (new TrustProxies)->handle($request, fn ($req) => $req->ip());

    expect($resolvedIp)->toBe('203.0.113.9');
});

test('a configured trusted proxy can report the real client ip', function () {
    config([
        'trustedproxy.proxies' => '10.0.0.5',
        'trustedproxy.headers' => 'HEADER_X_FORWARDED_FOR',
    ]);

    $request = makeSpoofedRequest('10.0.0.5', '203.0.113.42');

    $resolvedIp = (new TrustProxies)->handle($request, fn ($req) => $req->ip());

    expect($resolvedIp)->toBe('203.0.113.42');
});

test('an untrusted client cannot spoof its ip by impersonating a trusted proxy', function () {
    config([
        'trustedproxy.proxies' => '10.0.0.5',
        'trustedproxy.headers' => 'HEADER_X_FORWARDED_FOR',
    ]);

    $request = makeSpoofedRequest('203.0.113.9', '1.1.1.1');

    $resolvedIp = (new TrustProxies)->handle($request, fn ($req) => $req->ip());

    expect($resolvedIp)->toBe('203.0.113.9');
});

test('an invalid header name in config is ignored without breaking valid ones', function () {
    config([
        'trustedproxy.proxies' => '10.0.0.5',
        'trustedproxy.headers' => 'NOT_A_REAL_HEADER,HEADER_X_FORWARDED_FOR',
    ]);

    $request = makeSpoofedRequest('10.0.0.5', '203.0.113.42');

    $resolvedIp = (new TrustProxies)->handle($request, fn ($req) => $req->ip());

    expect($resolvedIp)->toBe('203.0.113.42');
});

test('a trusted proxy cannot forward headers when no headers are configured', function () {
    config([
        'trustedproxy.proxies' => '10.0.0.5',
        'trustedproxy.headers' => '',
    ]);

    // The request genuinely comes from the trusted proxy, but since
    // APP_TRUSTED_HEADERS is unset, X-Forwarded-For must still be
    // ignored - it must NOT fall back to trusting the framework's
    // default header set.
    $request = makeSpoofedRequest('10.0.0.5', '203.0.113.42');

    $resolvedIp = (new TrustProxies)->handle($request, fn ($req) => $req->ip());

    expect($resolvedIp)->toBe('10.0.0.5');
});

test('a trusted proxy cannot forward headers when every configured header is invalid', function () {
    config([
        'trustedproxy.proxies' => '10.0.0.5',
        'trustedproxy.headers' => 'NOT_A_REAL_HEADER,ALSO_NOT_REAL',
    ]);

    $request = makeSpoofedRequest('10.0.0.5', '203.0.113.42');

    $resolvedIp = (new TrustProxies)->handle($request, fn ($req) => $req->ip());

    expect($resolvedIp)->toBe('10.0.0.5');
});
