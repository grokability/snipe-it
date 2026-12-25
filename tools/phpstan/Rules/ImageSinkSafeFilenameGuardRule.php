<?php

declare(strict_types=1);

namespace SnipeIt\PhpStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags destructive storage calls (`Storage::disk(...)->delete($key)`,
 * `$this->deleteStorageFile($disk, $key)`) whose key argument reads a
 * model's image column without piping the value through
 * `ImageUploadService::safeFilename()`.
 *
 * The write-side invariant (`ValidatesImageColumn` + `GuardsImageColumn`)
 * rejects new writes of path-traversal or HTML-shaped values on any
 * image column. Legacy rows planted before the trait existed (or via
 * `DB::table()->update()`, which the separate
 * `ImageColumnDirectDbWriteGuardRule` covers at CI time) can still
 * carry a `../foo.png` or `..\foo.png` value, and reach every sink
 * that composes a storage key from the raw column. `basename()` alone
 * on Linux does not treat `\` as a separator, so Flysystem's own path
 * normalizer later rewrites `\` to `/` and resolves the traversal,
 * composing a cross-directory key at the delete sink.
 *
 * The fix is to pipe the value through `ImageUploadService::safeFilename`,
 * which normalizes both separators before `basename`. This rule flags
 * any destructive sink call that forgets the helper.
 *
 * Scoped to destructive sink names only (not `url`, `exists`, `get`,
 * etc.) because URL-generation and existence-check paths have their
 * own output-side defenses (HTML escaping via `e()`) and are not the
 * vector reported in GHSA-v8rp-gwhm-56f5.
 *
 * @implements Rule<MethodCall>
 */
final class ImageSinkSafeFilenameGuardRule implements Rule
{
    /**
     * Mirror of the union of `imageColumns()` across every model that
     * uses `ValidatesImageColumn`. Add new column names here when a
     * model's `imageColumns()` override gains a new entry. Keep in
     * sync with `ImageColumnDirectDbWriteGuardRule::$guardedColumns`.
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

    /**
     * Destructive method names whose key argument must have been
     * safeFilename-normalized. Both `Storage::disk()->delete(...)` and
     * the private `$this->deleteStorageFile($disk, $key)` wrapper in
     * BulkDelete fit this shape. `deleteDirectory` is included as
     * defense-in-depth even though no current sink uses it on an
     * image column.
     *
     * @var list<string>
     */
    private array $destructiveMethods = [
        'delete',
        'deletestoragefile',
        'deletedirectory',
    ];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Identifier) {
            return [];
        }
        if (! in_array($node->name->toLowerString(), $this->destructiveMethods, true)) {
            return [];
        }
        if ($node->args === []) {
            return [];
        }

        $finder = new NodeFinder;

        // Walk every argument to the destructive call. For
        // `Storage::disk('public')->delete($key)` the key is the sole
        // arg. For `$this->deleteStorageFile($disk, $key)` the key is
        // the second arg. Scanning every arg keeps the rule robust to
        // wrapper changes.
        foreach ($node->args as $arg) {
            if (! $arg instanceof Node\Arg) {
                continue;
            }

            $imageFetch = $this->findGuardedPropertyFetch($finder, $arg->value);
            if ($imageFetch === null) {
                continue;
            }
            if ($this->containsSafeFilenameCall($finder, $arg->value)) {
                continue;
            }

            return [$this->buildError($imageFetch->name instanceof Identifier ? $imageFetch->name->toString() : '?')];
        }

        return [];
    }

    private function findGuardedPropertyFetch(NodeFinder $finder, Node $root): ?PropertyFetch
    {
        /** @var list<PropertyFetch> $fetches */
        $fetches = $finder->findInstanceOf([$root], PropertyFetch::class);
        foreach ($fetches as $fetch) {
            if (! $fetch->name instanceof Identifier) {
                continue;
            }
            if (in_array($fetch->name->toString(), $this->guardedColumns, true)) {
                return $fetch;
            }
        }

        return null;
    }

    private function containsSafeFilenameCall(NodeFinder $finder, Node $root): bool
    {
        /** @var list<StaticCall> $calls */
        $calls = $finder->findInstanceOf([$root], StaticCall::class);
        foreach ($calls as $call) {
            if (! $call->name instanceof Identifier || $call->name->toLowerString() !== 'safefilename') {
                continue;
            }
            if (! $call->class instanceof Name) {
                continue;
            }
            $cls = $call->class->toString();
            if ($cls === 'ImageUploadService' || $cls === 'App\\Services\\ImageUploadService') {
                return true;
            }
        }

        return false;
    }

    private function buildError(string $column): IdentifierRuleError
    {
        return RuleErrorBuilder::message(
            'Destructive storage call reads `->'.$column.'` without piping the value through '.
            '`ImageUploadService::safeFilename()`. Linux `basename()` alone does not treat `\\` as a '.
            'separator, and Flysystem later normalizes it, which lets a legacy row with `..\\foo.png` '.
            'compose a cross-directory storage key. Wrap the property access in '.
            '`ImageUploadService::safeFilename(...)` before passing it to the destructive call.',
        )
            ->identifier('snipeit.imageSinkSafeFilename')
            ->build();
    }
}
