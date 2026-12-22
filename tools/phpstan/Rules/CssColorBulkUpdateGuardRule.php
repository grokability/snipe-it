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
use PHPStan\Rules\IdentifierRuleError;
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
        if (! $this->shouldInspect($node, $scope)) {
            return [];
        }

        $finder = new NodeFinder;
        $stmts = $node->stmts ?? [];

        $referenced = $this->collectReferencedColumns($finder, $stmts);
        if ($referenced === []) {
            return [];
        }

        /** @var list<MethodCall> $methodCalls */
        $methodCalls = $finder->findInstanceOf($stmts, MethodCall::class);
        if (! $this->hasEloquentBuilderUpdate($methodCalls, $scope)) {
            return [];
        }

        /** @var list<StaticCall> $staticCalls */
        $staticCalls = $finder->findInstanceOf($stmts, StaticCall::class);
        $covered = $this->collectCoveredColumns($methodCalls, $staticCalls);

        $uncovered = array_values(array_diff(array_keys($referenced), array_keys($covered)));
        if ($uncovered === []) {
            return [];
        }

        return [$this->buildError($uncovered)];
    }

    /**
     * Only run on class methods inside HTTP controllers. Other write-
     * time surfaces (Actions, Services, Commands, Importer) use
     * `$model->save()` or `Model::update()`, which fire Watson.
     */
    private function shouldInspect(ClassMethod $node, Scope $scope): bool
    {
        if ($this->guardedColumns === [] || $node->stmts === null) {
            return false;
        }

        return str_contains($scope->getFile(), '/app/Http/Controllers/');
    }

    /**
     * String literals in the method body that match a guarded column
     * name. Variable-keyed array writes (`$arr[$col] = ...`) are not
     * resolved. That shape is vanishingly rare in Snipe-IT controllers.
     *
     * @param  array<Node\Stmt>  $stmts
     * @return array<string, true>
     */
    private function collectReferencedColumns(NodeFinder $finder, array $stmts): array
    {
        /** @var list<String_> $literals */
        $literals = $finder->findInstanceOf($stmts, String_::class);
        $referenced = [];
        foreach ($literals as $lit) {
            if (in_array($lit->value, $this->guardedColumns, true)) {
                $referenced[$lit->value] = true;
            }
        }

        return $referenced;
    }

    /**
     * @param  list<MethodCall>  $methodCalls
     */
    private function hasEloquentBuilderUpdate(array $methodCalls, Scope $scope): bool
    {
        foreach ($methodCalls as $call) {
            if (! $this->isNamedCall($call, 'update')) {
                continue;
            }
            $callerType = $scope->getType($call->var);
            if ($this->eloquentBuilderType->isSuperTypeOf($callerType)->yes()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Columns covered by either a `->validate([...])` method call or a
     * `Validator::make(..., [...])` static call anywhere in the
     * method. Matching by name alone is deliberate: a false negative
     * lets a real guard escape the detector (fine), but a false
     * positive would nag the maintainer.
     *
     * @param  list<MethodCall>  $methodCalls
     * @param  list<StaticCall>  $staticCalls
     * @return array<string, true>
     */
    private function collectCoveredColumns(array $methodCalls, array $staticCalls): array
    {
        $covered = [];

        foreach ($methodCalls as $call) {
            if ($this->isNamedCall($call, 'validate')) {
                $this->mergeArrayKeyArgs($call->args, $covered);
            }
        }

        foreach ($staticCalls as $call) {
            if ($this->isNamedCall($call, 'make')) {
                $this->mergeArrayKeyArgs($call->args, $covered);
            }
        }

        return $covered;
    }

    private function isNamedCall(MethodCall|StaticCall $call, string $lowercaseName): bool
    {
        return $call->name instanceof Identifier
            && $call->name->toLowerString() === $lowercaseName;
    }

    /**
     * @param  array<Node\Arg|Node\VariadicPlaceholder>  $args
     * @param  array<string, true>  $sink
     */
    private function mergeArrayKeyArgs(array $args, array &$sink): void
    {
        foreach ($args as $arg) {
            if ($arg instanceof Node\Arg) {
                $this->collectArrayKeys($arg->value, $sink);
            }
        }
    }

    /**
     * @param  array<string, true>  $sink
     */
    private function collectArrayKeys(Node $node, array &$sink): void
    {
        if (! $node instanceof Array_) {
            return;
        }
        foreach ($node->items as $item) {
            if (! $item->key instanceof String_) {
                continue;
            }
            $sink[$item->key->value] = true;
        }
    }

    /**
     * @param  list<string>  $uncovered
     */
    private function buildError(array $uncovered): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            'Method references css_color-ruled column(s) [%s] and performs an Eloquent\Builder::update(), which bypasses Watson. Add `$request->validate([<col> => \'nullable|css_color\'])` or switch to `$model->fill(...)->save()` per instance so the model rule runs.',
            implode(', ', $uncovered),
        ))
            ->identifier('snipeit.cssColorBulkUpdateGuard')
            ->build();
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
            self::collectGuardedColumnsFromFile($file, $columns);
        }

        return array_keys($columns);
    }

    /**
     * @param  array<string, true>  $sink
     */
    private static function collectGuardedColumnsFromFile(string $file, array &$sink): void
    {
        $source = @file_get_contents($file);
        if ($source === false) {
            return;
        }
        if (! preg_match_all(
            '/[\'"](?P<col>[a-zA-Z_][a-zA-Z0-9_]*)[\'"]\s*=>\s*[\'"][^\'"]*css_color[^\'"]*[\'"]/',
            $source,
            $matches,
        )) {
            return;
        }
        foreach ($matches['col'] as $col) {
            $sink[$col] = true;
        }
    }
}
