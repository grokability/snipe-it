<?php

namespace Tests\Unit\Rules;

use App\Rules\McpTrustedList;

function assertPasses(McpTrustedList $rule, mixed $value): void
{
    $fail = function (string $message): void {
        test()->fail('Expected rule to pass, but failed with: '.$message);
    };
    $rule->validate('field', $value, $fail);
    expect(true)->toBeTrue();
}

function assertFails(McpTrustedList $rule, mixed $value): void
{
    $failed = false;
    $message = '';
    $fail = function (string $m) use (&$failed, &$message): void {
        $failed = true;
        $message = $m;
    };
    $rule->validate('field', $value, $fail);
    expect($failed)->toBeTrue('Expected rule to fail, but it passed.');
    expect($message)->not->toBe('');
}

test('null passes for all types', function () {
    assertPasses(McpTrustedList::schemes(), null);
    assertPasses(McpTrustedList::redirectDomains(), null);
    assertPasses(McpTrustedList::autoApproveHosts(), null);
});

test('empty string passes for all types', function () {
    assertPasses(McpTrustedList::schemes(), '');
    assertPasses(McpTrustedList::redirectDomains(), '');
    assertPasses(McpTrustedList::autoApproveHosts(), '');
});

test('blank lines and comments are skipped', function () {
    $value = "# This is a comment\n\nhttps://claude.ai\n\n# trailing comment\n";
    assertPasses(McpTrustedList::autoApproveHosts(), $value);
});

test('non string value fails', function () {
    assertFails(McpTrustedList::schemes(), 12345);
    assertFails(McpTrustedList::redirectDomains(), ['a', 'b']);
});

test('valid scheme passes', function (string $value) {
    assertPasses(McpTrustedList::schemes(), $value);
})->with([
    'reverse DNS' => ['com.grokability.snipeitmobile'],
    'mixed case' => ['Com.Example.MyApp'],
    'plus sign' => ['x-coreplus'],
    'digit after letter' => ['a1b2'],
    'dot-only' => ['a.b.c'],
]);

test('invalid scheme fails', function (string $value) {
    // The last case asserts the OPPOSITE - trailing whitespace is
    // fine. Guarded separately.
    if ($value === "com.a.b\n\n   ") {
        assertPasses(McpTrustedList::schemes(), $value);

        return;
    }

    assertFails(McpTrustedList::schemes(), $value);
})->with([
    'starts with digit' => ['1nvalid'],
    'contains slash' => ['com.example/'],
    'contains colon' => ['com.example:'],
    'full URI with ://' => ['com.example.myapp://callback'],
    'url pasted' => ['https://claude.ai'],
    'javascript scheme payload' => ['javascript:alert(1)'],
    'space in middle' => ['com. example'],
    'empty field after valid field' => ["com.a.b\n\n   "], // whitespace lines ignored, but no error
]);

test('valid url prefix passes', function (string $value) {
    assertPasses(McpTrustedList::redirectDomains(), $value);
    assertPasses(McpTrustedList::autoApproveHosts(), $value);
})->with([
    'https host only' => ['https://claude.ai'],
    'https host with path' => ['https://client.example.com/mcp/callback'],
    'http host (loopback-shape, admin allowed)' => ['http://localhost'],
    'https deep path' => ['https://example.com/a/b/c/d'],
    'ipv4 host' => ['https://192.0.2.10'],
    'bracketed ipv6' => ['https://[2001:db8::1]'],
]);

test('invalid url prefix fails on both types', function (string $value) {
    assertFails(McpTrustedList::redirectDomains(), $value);
    assertFails(McpTrustedList::autoApproveHosts(), $value);
})->with([
    'scheme only' => ['https://'],
    'no scheme' => ['claude.ai'],
    'ftp scheme' => ['ftp://example.com'],
    'javascript scheme' => ['javascript:alert(1)'],
    'custom scheme' => ['com.example://callback'],
    'has query string' => ['https://example.com?a=b'],
    'has fragment' => ['https://example.com#section'],
    'path only' => ['/callback'],
    'random text' => ['asdfasdf'],
    'embedded space' => ['https:// example.com'],
]);

test('multi line mixed valid passes', function () {
    $value = "# Known-good MCP providers\nhttps://claude.ai\nhttps://chatgpt.com\n# add more below\n";
    assertPasses(McpTrustedList::autoApproveHosts(), $value);
});

test('multi line with one invalid fails whole input', function () {
    // A valid first line + a garbage second line should still reject
    // the whole textarea at save time. Prevents the admin from
    // partially-valid lists landing in storage.
    $value = "https://claude.ai\njavascript:alert(1)\n";
    assertFails(McpTrustedList::autoApproveHosts(), $value);
});

test('error message includes line number and value', function () {
    $value = "https://claude.ai\n\n# comment\nasdfasdf\n";
    $message = '';
    (McpTrustedList::autoApproveHosts())->validate(
        'field',
        $value,
        function (string $m) use (&$message): void {
            $message = $m;
        },
    );

    expect($message)->toContain('4');
    expect($message)->toContain('asdfasdf');
});
