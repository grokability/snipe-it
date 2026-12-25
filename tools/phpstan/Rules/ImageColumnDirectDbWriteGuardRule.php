<?php

declare(strict_types=1);

namespace SnipeIt\PhpStan\Rules;

use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

/**
 * Flags `DB::table(...)->update(['<image_col>' => ...])` style writes.
 *
 * ValidatesImageColumn (setAttribute override + saving event) and
 * GuardsImageColumn (Eloquent\Builder::update override) together cover
 * every writer that goes through the model layer. Raw query-builder
 * writes via `DB::table()` sit below both and would silently store
 * attacker-shaped values if any future PR introduced them for an image
 * column. No production code in Snipe-IT currently writes an image
 * column via DB::table()->update(). This rule exists to keep it that
 * way in CI without paying for a runtime query listener on every SQL
 * write.
 *
 * @implements Rule<MethodCall>
 */
final class ImageColumnDirectDbWriteGuardRule implements Rule
{
    /**
     * Mirror of the union of `imageColumns()` across every model that
     * uses the `ValidatesImageColumn` trait. Add new column names here
     * when a model's `imageColumns()` override gains a new entry.
     *
     * @var list<string>
     */
    private array $guardedColumns = [
        'image',
        'avatar',
        'logo',
        'email_logo',
        'label_logo',
        'acceptance_pdf_logo',
        'favicon',
        'default_avatar',
    ];

    private ObjectType $queryBuilderType;

    public function __construct()
    {
        $this->queryBuilderType = new ObjectType(QueryBuilder::class);
    }

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $this->isNamedCall($node, 'update')) {
            return [];
        }

        // Only query-builder calls. Eloquent\Builder::update() is a
        // separate class (does not extend Query\Builder) and has its
        // own GuardsImageColumn protection.
        $callerType = $scope->getType($node->var);
        if (! $this->queryBuilderType->isSuperTypeOf($callerType)->yes()) {
            return [];
        }

        $hits = $this->extractGuardedKeys($node->args);
        if ($hits === []) {
            return [];
        }

        return [$this->buildError($hits)];
    }

    private function isNamedCall(MethodCall $call, string $lowercaseName): bool
    {
        return $call->name instanceof Identifier
            && $call->name->toLowerString() === $lowercaseName;
    }

    /**
     * @param  array<Node\Arg|Node\VariadicPlaceholder>  $args
     * @return list<string>
     */
    private function extractGuardedKeys(array $args): array
    {
        if ($args === [] || ! $args[0] instanceof Node\Arg) {
            return [];
        }
        $arg = $args[0]->value;
        if (! $arg instanceof Array_) {
            return [];
        }

        $hits = [];
        foreach ($arg->items as $item) {
            if (! $item->key instanceof String_) {
                continue;
            }
            if (in_array($item->key->value, $this->guardedColumns, true)) {
                $hits[] = $item->key->value;
            }
        }

        return $hits;
    }

    /**
     * @param  list<string>  $hits
     */
    private function buildError(array $hits): IdentifierRuleError
    {
        return RuleErrorBuilder::message(
            'DB::table()->update() writes image column(s) ['.implode(', ', $hits).
            '] which bypasses the ValidatesImageColumn + GuardsImageColumn invariants. '.
            'Use $model->save() or route the upload through App\Services\ImageUploadService::handle().',
        )
            ->identifier('snipeit.imageColumnDirectDbWrite')
            ->build();
    }
}
