<?php

namespace Tests\Unit\Rules;

use App\Rules\McpTrustedList;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class McpTrustedListTest extends TestCase
{
    private function assertPasses(McpTrustedList $rule, mixed $value): void
    {
        $fail = function (string $message): void {
            $this->fail('Expected rule to pass, but failed with: '.$message);
        };
        $rule->validate('field', $value, $fail);
        $this->assertTrue(true);
    }

    private function assertFails(McpTrustedList $rule, mixed $value): void
    {
        $failed = false;
        $message = '';
        $fail = function (string $m) use (&$failed, &$message): void {
            $failed = true;
            $message = $m;
        };
        $rule->validate('field', $value, $fail);
        $this->assertTrue($failed, 'Expected rule to fail, but it passed.');
        $this->assertNotSame('', $message);
    }

    public function test_null_passes_for_all_types(): void
    {
        $this->assertPasses(McpTrustedList::schemes(), null);
        $this->assertPasses(McpTrustedList::redirectDomains(), null);
        $this->assertPasses(McpTrustedList::autoApproveHosts(), null);
    }

    public function test_empty_string_passes_for_all_types(): void
    {
        $this->assertPasses(McpTrustedList::schemes(), '');
        $this->assertPasses(McpTrustedList::redirectDomains(), '');
        $this->assertPasses(McpTrustedList::autoApproveHosts(), '');
    }

    public function test_blank_lines_and_comments_are_skipped(): void
    {
        $value = "# This is a comment\n\nhttps://claude.ai\n\n# trailing comment\n";
        $this->assertPasses(McpTrustedList::autoApproveHosts(), $value);
    }

    public function test_non_string_value_fails(): void
    {
        $this->assertFails(McpTrustedList::schemes(), 12345);
        $this->assertFails(McpTrustedList::redirectDomains(), ['a', 'b']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validSchemes(): array
    {
        return [
            'reverse DNS' => ['com.grokability.snipeitmobile'],
            'mixed case' => ['Com.Example.MyApp'],
            'plus sign' => ['x-coreplus'],
            'digit after letter' => ['a1b2'],
            'dot-only' => ['a.b.c'],
        ];
    }

    #[DataProvider('validSchemes')]
    public function test_valid_scheme_passes(string $value): void
    {
        $this->assertPasses(McpTrustedList::schemes(), $value);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidSchemes(): array
    {
        return [
            'starts with digit' => ['1nvalid'],
            'contains slash' => ['com.example/'],
            'contains colon' => ['com.example:'],
            'full URI with ://' => ['com.example.myapp://callback'],
            'url pasted' => ['https://claude.ai'],
            'javascript scheme payload' => ['javascript:alert(1)'],
            'space in middle' => ['com. example'],
            'empty field after valid field' => ["com.a.b\n\n   "], // whitespace lines ignored, but no error
        ];
    }

    #[DataProvider('invalidSchemes')]
    public function test_invalid_scheme_fails(string $value): void
    {
        // The last case asserts the OPPOSITE - trailing whitespace is
        // fine. Guarded separately.
        if ($value === "com.a.b\n\n   ") {
            $this->assertPasses(McpTrustedList::schemes(), $value);

            return;
        }

        $this->assertFails(McpTrustedList::schemes(), $value);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validUrlPrefixes(): array
    {
        return [
            'https host only' => ['https://claude.ai'],
            'https host with path' => ['https://client.example.com/mcp/callback'],
            'http host (loopback-shape, admin allowed)' => ['http://localhost'],
            'https deep path' => ['https://example.com/a/b/c/d'],
            'ipv4 host' => ['https://192.0.2.10'],
            'bracketed ipv6' => ['https://[2001:db8::1]'],
        ];
    }

    #[DataProvider('validUrlPrefixes')]
    public function test_valid_url_prefix_passes(string $value): void
    {
        $this->assertPasses(McpTrustedList::redirectDomains(), $value);
        $this->assertPasses(McpTrustedList::autoApproveHosts(), $value);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidUrlPrefixes(): array
    {
        return [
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
        ];
    }

    #[DataProvider('invalidUrlPrefixes')]
    public function test_invalid_url_prefix_fails_on_both_types(string $value): void
    {
        $this->assertFails(McpTrustedList::redirectDomains(), $value);
        $this->assertFails(McpTrustedList::autoApproveHosts(), $value);
    }

    public function test_multi_line_mixed_valid_passes(): void
    {
        $value = "# Known-good MCP providers\nhttps://claude.ai\nhttps://chatgpt.com\n# add more below\n";
        $this->assertPasses(McpTrustedList::autoApproveHosts(), $value);
    }

    public function test_multi_line_with_one_invalid_fails_whole_input(): void
    {
        // A valid first line + a garbage second line should still reject
        // the whole textarea at save time. Prevents the admin from
        // partially-valid lists landing in storage.
        $value = "https://claude.ai\njavascript:alert(1)\n";
        $this->assertFails(McpTrustedList::autoApproveHosts(), $value);
    }

    public function test_error_message_includes_line_number_and_value(): void
    {
        $value = "https://claude.ai\n\n# comment\nasdfasdf\n";
        $message = '';
        (McpTrustedList::autoApproveHosts())->validate(
            'field',
            $value,
            function (string $m) use (&$message): void {
                $message = $m;
            },
        );

        $this->assertStringContainsString('4', $message);
        $this->assertStringContainsString('asdfasdf', $message);
    }
}
