<?php

declare(strict_types=1);

namespace SnipeIt\PhpStan\Rules;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Flags Eloquent\Builder::update() calls in HTTP controllers that
 * reference a column with a model-level `css_color` rule, without a
 * preceding `$request->validate()` or `Validator::make()` call that
 * covers the same column.
 *
 * @implements Rule<ClassMethod>
 */
final class CssColorBulkUpdateGuardRule implements Rule
{
    /** @var list<string> */
    private array $guardedColumns;

    private ObjectType $eloquentBuilderType;

    public function __construct(string $modelsPath)
    {
        $this->guardedColumns = self::discoverGuardedColumns($modelsPath);
        $this->eloquentBuilderType = new ObjectType(EloquentBuilder::class);
    }

    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($this->guardedColumns === [] || $node->stmts === null) {
            return [];
        }

        // Scope to HTTP controllers. Other write-time surfaces
        // (Actions, Services, Commands, Importer) use `$model->save()`
        // or `Model::update()`, which fire Watson. Controllers are
        // where the query-builder bulk-update shape lives.
        if (! str_contains($scope->getFile(), '/app/Http/Controllers/')) {
            return [];
        }

        $finder = new NodeFinder;

        // Which guarded columns does the method mention as literal
        // strings? Variable-keyed array writes (`$arr[$col] = ...`)
        // are not resolved, which is an accepted tradeoff: that
        // shape is vanishingly rare in Snipe-IT controllers.
        $referenced = [];
        /** @var list<String_> $literals */
        $literals = $finder->findInstanceOf($node->stmts, String_::class);
        foreach ($literals as $lit) {
            if (in_array($lit->value, $this->guardedColumns, true)) {
                $referenced[$lit->value] = true;
            }
        }
        if ($referenced === []) {
            return [];
        }

        // Need at least one Eloquent\Builder::update() call in the
        // body, else there's no bypass path.
        /** @var list<MethodCall> $methodCalls */
        $methodCalls = $finder->findInstanceOf($node->stmts, MethodCall::class);
        $hasBuilderUpdate = false;
        foreach ($methodCalls as $call) {
            if (! $call->name instanceof Identifier || $call->name->toLowerString() !== 'update') {
                continue;
            }
            $callerType = $scope->getType($call->var);
            if ($this->eloquentBuilderType->isSuperTypeOf($callerType)->yes()) {
                $hasBuilderUpdate = true;
                break;
            }
        }
        if (! $hasBuilderUpdate) {
            return [];
        }

        // For each referenced column, see whether any `->validate(...)`
        // method call or `Validator::make(...)` static call in the same
        // method has that column as an array key. Lax matching by name
        // (anything called `validate`/`make` with an array-literal arg)
        // is deliberate. False negatives here just mean a real guard
        // escapes the detector, which is fine. False positives would
        // nag the maintainer and are what we want to avoid.
        $covered = [];
        foreach ($methodCalls as $call) {
            if (! $call->name instanceof Identifier || $call->name->toLowerString() !== 'validate') {
                continue;
            }
            foreach ($call->args as $arg) {
                $this->collectArrayKeys($arg->value, $covered);
            }
        }
        /** @var list<StaticCall> $staticCalls */
        $staticCalls = $finder->findInstanceOf($node->stmts, StaticCall::class);
        foreach ($staticCalls as $call) {
            if (! $call->name instanceof Identifier || $call->name->toLowerString() !== 'make') {
                continue;
            }
            foreach ($call->args as $arg) {
                $this->collectArrayKeys($arg->value, $covered);
            }
        }

        $uncovered = array_values(array_diff(array_keys($referenced), array_keys($covered)));
        if ($uncovered === []) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Method references css_color-ruled column(s) [%s] and performs an Eloquent\Builder::update(), which bypasses Watson. Add `$request->validate([<col> => \'nullable|css_color\'])` or switch to `$model->fill(...)->save()` per instance so the model rule runs.',
                implode(', ', $uncovered),
            ))
                ->identifier('snipeit.cssColorBulkUpdateGuard')
                ->build(),
        ];
    }

    /**
     * Shallow-collect string-keyed entries from an Array_ node.
     *
     * @param  array<string, true>  $sink
     */
    private function collectArrayKeys(Node $node, array &$sink): void
    {
        if (! $node instanceof Array_) {
            return;
        }
        foreach ($node->items as $item) {
            if ($item === null || $item->key === null) {
                continue;
            }
            if ($item->key instanceof String_) {
                $sink[$item->key->value] = true;
            }
        }
    }

    /**
     * Scan every `app/Models/*.php` for a rules entry whose value
     * contains `css_color`, and return the set of column names found.
     *
     * @return list<string>
     */
    private static function discoverGuardedColumns(string $modelsPath): array
    {
        $columns = [];
        foreach (glob(rtrim($modelsPath, '/').'/*.php') ?: [] as $file) {
            $source = @file_get_contents($file);
            if ($source === false) {
                continue;
            }
            if (! preg_match_all(
                '/[\'"](?P<col>[a-zA-Z_][a-zA-Z0-9_]*)[\'"]\s*=>\s*[\'"][^\'"]*css_color[^\'"]*[\'"]/',
                $source,
                $matches,
            )) {
                continue;
            }
            foreach ($matches['col'] as $col) {
                $columns[$col] = true;
            }
        }

        return array_keys($columns);
    }
}
