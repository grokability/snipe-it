<?php

namespace Tests\Unit\Rules;

use App\Rules\ExternalUrl;
use Illuminate\Support\Facades\Validator;

function urlPasses(string $url): bool
{
    return Validator::make(
        ['url' => $url],
        ['url' => [new ExternalUrl('app.webhook_allow_internal_targets')]],
    )->passes();
}

function passesWithRule(ExternalUrl $rule, string $value): bool
{
    $failed = false;
    $rule->validate('url', $value, function () use (&$failed) {
        $failed = true;
    });

    return ! $failed;
}

test('rejects dangerous or malformed urls', function (string $url) {
    expect(urlPasses($url))->toBeFalse('Should have been rejected: '.$url);
})->with([
    // Non-http schemes are gone even if the URL is otherwise well-formed.
    'ftp scheme' => ['ftp://example.com/'],
    'irc scheme' => ['irc://example.com/'],
    'javascript scheme' => ['javascript:alert(1)'],
    'file scheme' => ['file:///etc/passwd'],
    'gopher scheme' => ['gopher://example.com/'],

    // IMDS / cloud metadata.
    'aws metadata' => ['http://169.254.169.254/latest/meta-data/'],
    'aws metadata https' => ['https://169.254.169.254/'],

    // Loopback.
    'ipv4 loopback' => ['http://127.0.0.1/'],
    'ipv4 loopback alt' => ['http://127.0.0.53/'],
    'ipv6 loopback' => ['http://[::1]/'],
    'localhost host' => ['http://localhost/'],

    // RFC-1918.
    'rfc1918 10' => ['http://10.0.0.1/'],
    'rfc1918 172' => ['http://172.16.5.5/'],
    'rfc1918 192' => ['http://192.168.1.1/'],

    // Link-local / unspecified / broadcast.
    'link local v4' => ['http://169.254.1.1/'],
    'link local v6' => ['http://[fe80::1]/'],
    'unspecified v4' => ['http://0.0.0.0/'],

    // IPv6 unique-local.
    'unique local v6' => ['http://[fc00::1]/'],
    'unique local v6 fd' => ['http://[fd12:3456::1]/'],

    // IPv4-mapped IPv6 sneak-in. Every valid textual spelling of the
    // same 128-bit address must be refused, not just the canonical
    // dotted form. Expanded and hex-group forms slip past a string-
    // prefix unwrap and reach filter_var, which does not classify
    // ::ffff:0:0/96 as reserved on PHP 8.2.
    'v4-mapped loopback dotted' => ['http://[::ffff:127.0.0.1]/'],
    'v4-mapped loopback expanded' => ['http://[0:0:0:0:0:ffff:127.0.0.1]/'],
    'v4-mapped loopback hex' => ['http://[::ffff:7f00:0001]/'],
    'v4-mapped rfc1918 dotted' => ['http://[::ffff:10.0.0.1]/'],
    'v4-mapped rfc1918 hex' => ['http://[::ffff:0a00:0001]/'],
    'v4-mapped imds hex' => ['http://[::ffff:a9fe:a9fe]/latest/meta-data/'],

    // IPv6 transition-prefix sneak-in (GHSA-5j6m-rr83-rpj7).
    // NAT64, 6to4, and Teredo all embed an IPv4 target inside
    // a globally-routable IPv6 wrapper. filter_var doesn't
    // inspect the payload, so PublicIpCheck extracts and
    // re-validates it.
    'nat64 imds' => ['http://[64:ff9b::169.254.169.254]/latest/meta-data/'],
    'nat64 imds hex' => ['http://[64:ff9b::a9fe:a9fe]/'],
    'nat64 loopback' => ['http://[64:ff9b::127.0.0.1]/'],
    '6to4 loopback' => ['http://[2002:7f00:1::]/'],
    '6to4 imds' => ['http://[2002:a9fe:a9fe::]/'],
    'teredo rfc1918' => ['http://[2001:0000:4136:e378:8000:63bf:f5ff:fffe]/'],

    // Malformed.
    'no scheme' => ['example.com'],
    'no host' => ['http:///'],
]);

test('accepts public ipv4 literal', function () {
    // Public IP literal — no DNS lookup required.
    expect(urlPasses('http://93.184.216.34/'))->toBeTrue();
});

test('accepts public ipv6 literal', function () {
    expect(urlPasses('http://[2606:2800:220:1:248:1893:25c8:1946]/'))->toBeTrue();
});

test('internal targets pass when escape hatch is enabled', function () {
    config(['app.webhook_allow_internal_targets' => true]);

    expect(urlPasses('http://127.0.0.1/hook'))->toBeTrue();
    expect(urlPasses('http://10.0.0.1/hook'))->toBeTrue();
    expect(urlPasses('http://192.168.1.50:8080/hook'))->toBeTrue();
    expect(urlPasses('http://169.254.169.254/'))->toBeTrue();
    expect(urlPasses('http://[::1]/hook'))->toBeTrue();
});

test('escape hatch still blocks non http schemes', function () {
    config(['app.webhook_allow_internal_targets' => true]);

    expect(urlPasses('ftp://example.com/'))->toBeFalse();
    expect(urlPasses('irc://example.com/'))->toBeFalse();
    expect(urlPasses('javascript:alert(1)'))->toBeFalse();
    expect(urlPasses('file:///etc/passwd'))->toBeFalse();
});

test('sync adapter escape hatch is independent of the webhook escape hatch', function () {
    // Flipping only the sync-adapter knob must not loosen webhook
    // validation. Rule instances pointed at the webhook key stay
    // strict about internal targets.
    config([
        'app.webhook_allow_internal_targets' => false,
        'app.sync_adapter_allow_internal_targets' => true,
    ]);

    $webhookRule = new ExternalUrl('app.webhook_allow_internal_targets');
    $syncAdapterRule = new ExternalUrl('app.sync_adapter_allow_internal_targets');

    expect(passesWithRule($webhookRule, 'http://10.0.0.1/'))->toBeFalse();
    expect(passesWithRule($syncAdapterRule, 'http://10.0.0.1/'))->toBeTrue();

    // And vice versa.
    config([
        'app.webhook_allow_internal_targets' => true,
        'app.sync_adapter_allow_internal_targets' => false,
    ]);

    expect(passesWithRule($webhookRule, 'http://10.0.0.1/'))->toBeTrue();
    expect(passesWithRule($syncAdapterRule, 'http://10.0.0.1/'))->toBeFalse();
});
