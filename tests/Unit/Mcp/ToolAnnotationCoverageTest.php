<?php

namespace Tests\Unit\Mcp;

use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use Tests\TestCase;

class ToolAnnotationCoverageTest extends TestCase
{
    /**
     * @return array<class-string, bool>
     */
    private function classify(): array
    {
        $readPrefixes = ['Find', 'Get', 'List', 'Show'];
        $destructiveExact = ['OffboardUserTool', 'Reset2FATool'];
        $destructivePrefix = ['Delete'];
        $idempotentPrefix = ['Update'];

        $expected = [];
        foreach (glob(app_path('Mcp/Tools/*.php')) as $file) {
            $name = basename($file, '.php');
            $class = 'App\\Mcp\\Tools\\' . $name;

            $kind = 'none';
            foreach ($readPrefixes as $p) {
                if (str_starts_with($name, $p)) {
                    $kind = 'read';
                    break;
                }
            }
            if ($kind === 'none') {
                foreach ($destructivePrefix as $p) {
                    if (str_starts_with($name, $p)) {
                        $kind = 'destructive';
                        break;
                    }
                }
            }
            if ($kind === 'none' && in_array($name, $destructiveExact, true)) {
                $kind = 'destructive';
            }
            if ($kind === 'none') {
                foreach ($idempotentPrefix as $p) {
                    if (str_starts_with($name, $p)) {
                        $kind = 'idempotent';
                        break;
                    }
                }
            }

            $expected[$class] = $kind;
        }

        return $expected;
    }

    public function test_every_tool_has_the_expected_annotation(): void
    {
        $expected = $this->classify();

        $attrs = [
            'read' => IsReadOnly::class,
            'destructive' => IsDestructive::class,
            'idempotent' => IsIdempotent::class,
        ];

        $failures = [];
        foreach ($expected as $class => $kind) {
            $ref = new ReflectionClass($class);
            $found = array_map(
                fn($a) => $a->getName(),
                $ref->getAttributes(),
            );

            if ($kind === 'none') {
                foreach ($attrs as $attrClass) {
                    if (in_array($attrClass, $found, true)) {
                        $failures[] = "$class should not carry $attrClass";
                    }
                }

                continue;
            }

            $wanted = $attrs[$kind];
            if (!in_array($wanted, $found, true)) {
                $failures[] = "$class is missing $wanted (classified as $kind by filename)";
            }

            foreach ($attrs as $otherKind => $attrClass) {
                if ($otherKind !== $kind && in_array($attrClass, $found, true)) {
                    $failures[] = "$class should not carry $attrClass (classified as $kind)";
                }
            }
        }

        $this->assertSame([], $failures, "\n" . implode("\n", $failures));
    }
}
