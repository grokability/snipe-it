<?php

declare(strict_types=1);

namespace SnipeIt\PhpStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags the `! empty($input['company_id'])` / `$request->filled('company_id')` /
 * `isset($input['company_id'])` anti-pattern used as a guard around a
 * `Company::getIdForCurrentUser(...)` write.
 *
 * These predicates all treat an explicitly-submitted `null` as absent,
 * so a preceding `fill()` or mass-assignment-equivalent call that
 * wrote `company_id = null` from the raw input passes through unchanged.
 * Under FMCS floater mode the record ends up detached from the
 * caller's company, which is the exact shape of GHSA-pm92-3g32-c42h,
 * GHSA-3gcm-* and friends.
 *
 * The correct guard is `array_key_exists('company_id', $input)` on raw
 * arrays, or `$request->has('company_id')` / `$request->exists('company_id')`
 * on request objects. All three accept explicit null and route the
 * value through `Company::getIdForCurrentUser`, which remaps the null
 * back to the caller's company (or throws on cross-tenant input).
 *
 * @implements Rule<If_>
 */
final class CompanyIdNullDetachGuardRule implements Rule
{
    public function getNodeType(): string
    {
        return If_::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $this->guardIsNullUnsafe($node)) {
            return [];
        }

        if (! $this->bodyWritesCompanyIdFromCurrentUserHelper($node)) {
            return [];
        }

        return [$this->buildError($scope->getFile(), $node->getStartLine())];
    }

    /**
     * True when the if-condition is one of the predicates that treat
     * an explicitly submitted `null` as absent.
     */
    private function guardIsNullUnsafe(If_ $if): bool
    {
        $cond = $if->cond;

        // `! empty($x['company_id'])`
        if ($cond instanceof BooleanNot && $cond->expr instanceof Empty_) {
            return $this->isCompanyIdSubscript($cond->expr->expr);
        }

        // `isset($x['company_id'])`
        if ($cond instanceof Isset_) {
            foreach ($cond->vars as $var) {
                if ($this->isCompanyIdSubscript($var)) {
                    return true;
                }
            }

            return false;
        }

        // `$request->filled('company_id')`
        if ($cond instanceof MethodCall
            && $cond->name instanceof Identifier
            && $cond->name->toLowerString() === 'filled'
            && $this->firstArgIsCompanyIdString($cond)
        ) {
            return true;
        }

        return false;
    }

    private function isCompanyIdSubscript(Node $expr): bool
    {
        return $expr instanceof ArrayDimFetch
            && $expr->dim instanceof String_
            && $expr->dim->value === 'company_id';
    }

    private function firstArgIsCompanyIdString(MethodCall $call): bool
    {
        $arg = $call->args[0] ?? null;
        if ($arg === null || ! isset($arg->value)) {
            return false;
        }

        return $arg->value instanceof String_ && $arg->value->value === 'company_id';
    }

    /**
     * True when the if-body contains an assignment of the form
     * `$x->company_id = Company::getIdForCurrentUser(...)`.
     */
    private function bodyWritesCompanyIdFromCurrentUserHelper(If_ $if): bool
    {
        $finder = new NodeFinder;

        /** @var list<Assign> $assigns */
        $assigns = $finder->findInstanceOf($if->stmts, Assign::class);

        foreach ($assigns as $assign) {
            if (! $assign->var instanceof PropertyFetch) {
                continue;
            }
            if (! $assign->var->name instanceof Identifier
                || $assign->var->name->toLowerString() !== 'company_id') {
                continue;
            }
            if ($this->rhsIsGetIdForCurrentUserCall($assign->expr)) {
                return true;
            }
        }

        return false;
    }

    private function rhsIsGetIdForCurrentUserCall(Node $expr): bool
    {
        if (! $expr instanceof StaticCall) {
            return false;
        }
        if (! $expr->name instanceof Identifier
            || $expr->name->toLowerString() !== 'getidforcurrentuser') {
            return false;
        }
        if (! $expr->class instanceof Name) {
            return false;
        }
        $cls = $expr->class->toString();

        return $cls === 'Company' || $cls === 'App\\Models\\Company';
    }

    private function buildError(string $file, int $line): IdentifierRuleError
    {
        $rel = str_replace(dirname(__DIR__, 3).'/', '', $file);

        return RuleErrorBuilder::message(sprintf(
            '%s:%d guards a Company::getIdForCurrentUser write with a null-unsafe predicate. '.
            '`! empty`, `isset`, and `$request->filled()` all treat an explicit null as absent, '.
            'so a preceding fill() write of `company_id = null` passes through and detaches the '.
            'record from the caller\'s company under FMCS floater mode. Use `array_key_exists` '.
            '(on raw arrays) or `$request->has()` / `$request->exists()` (on Request objects) instead.',
            $rel,
            $line,
        ))
            ->identifier('snipeit.companyIdNullDetach')
            ->build();
    }
}
