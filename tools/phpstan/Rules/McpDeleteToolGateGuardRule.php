<?php

declare(strict_types=1);

namespace SnipeIt\PhpStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags `handle()` methods on `App\Mcp\Tools\Delete*Tool` classes that
 * don't contain an authoritative `Gate::allows('delete', ...)` call.
 *
 * The MCP delete tools previously
 * carried per-record `Gate::allows('delete', $resolved)` checks
 * merged into the not-found branch. A later refactor
 * ("376dfe3108 Switch to using isDeleteable()") split that condition
 * for cleaner error messages and silently dropped the authorization
 * half. The McpScope::Delete scope check at the top of each tool
 * looks like an authorization gate to a reviewer but only enforces
 * the OAuth-token scope, not the acting user's Snipe-IT permissions
 * (explicitly documented at `app/Enums/McpScope.php:48-49`).
 *
 * Model `isDeletable()` methods happen to contain a
 * `Gate::allows('delete', $this)` call (added in commit
 * `257c7f5ef0 "Better protect against deletes in FMCS by
 * non-superusers"`), which blocks the actual delete even without the
 * tool-side check. That makes the gap defense-in-depth rather than
 * live-exploitable, but the moment any `isDeletable()` method
 * regresses to not include the Gate the tool opens up. This rule
 * keeps the structural check at the tool's entry point to prevent
 * drift.
 *
 * @implements Rule<ClassMethod>
 */
final class McpDeleteToolGateGuardRule implements Rule
{
    public function getNodeType(): string
    {
        return ClassMethod::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $this->shouldInspect($node, $scope)) {
            return [];
        }

        if ($this->containsDeleteGateCheck($node)) {
            return [];
        }

        return [$this->buildError($scope->getClassReflection()?->getName() ?? '?')];
    }

    private function shouldInspect(ClassMethod $node, Scope $scope): bool
    {
        if ($node->name->toLowerString() !== 'handle') {
            return false;
        }
        if ($node->stmts === null || $node->stmts === []) {
            return false;
        }
        if (! str_contains($scope->getFile(), '/app/Mcp/Tools/')) {
            return false;
        }

        $classReflection = $scope->getClassReflection();
        if ($classReflection === null) {
            return false;
        }
        // Only inspect `Delete*Tool` classes. Create / Update / Checkin
        // / List / etc. are out of scope for this rule.
        $shortName = $classReflection->getNativeReflection()->getShortName();

        return str_starts_with($shortName, 'Delete') && str_ends_with($shortName, 'Tool');
    }

    private function containsDeleteGateCheck(ClassMethod $node): bool
    {
        $finder = new NodeFinder;

        /** @var list<StaticCall> $calls */
        $calls = $finder->findInstanceOf($node->stmts ?? [], StaticCall::class);
        foreach ($calls as $call) {
            if (! $this->isGateAllows($call)) {
                continue;
            }
            if ($this->firstArgIsDeleteString($call)) {
                return true;
            }
        }

        return false;
    }

    private function isGateAllows(StaticCall $call): bool
    {
        if (! $call->name instanceof Identifier || $call->name->toLowerString() !== 'allows') {
            return false;
        }
        if (! $call->class instanceof Name) {
            return false;
        }
        $cls = $call->class->toString();

        // Accept both fully-qualified and short-name references to the
        // Gate facade. The `use` import is the usual form. The FQCN is
        // tolerated for completeness.
        return $cls === 'Gate' || $cls === 'Illuminate\\Support\\Facades\\Gate';
    }

    private function firstArgIsDeleteString(StaticCall $call): bool
    {
        if ($call->args === [] || ! $call->args[0] instanceof Node\Arg) {
            return false;
        }
        $arg = $call->args[0]->value;

        return $arg instanceof String_ && $arg->value === 'delete';
    }

    private function buildError(string $className): IdentifierRuleError
    {
        $short = substr($className, (int) strrpos($className, '\\') + 1);

        return RuleErrorBuilder::message(
            $short.'::handle() does not call `Gate::allows(\'delete\', ...)` at the tool entry. '.
            'The McpScope check only gates the OAuth scope, not user permissions. '.
            'Add `Gate::allows(\'delete\', <Model>::class)` (or `$resolvedInstance`) after `scopeDenied(McpScope::Delete)` '.
            'so the authorization is enforced at the tool level and not left to the model\'s `isDeletable()` method. '.
            'Reference the pattern at app/Mcp/Tools/DeleteGroupTool.php and app/Mcp/Tools/DeleteUserTool.php.',
        )
            ->identifier('snipeit.mcpDeleteToolGate')
            ->build();
    }
}
