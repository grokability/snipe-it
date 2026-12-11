<?php

/**
 * Scans a tests/ tree with nikic/php-parser and writes a JSON fact dump.
 * Usage: php tests/Support/PestConversion/scan.php <testsRoot> <out.json>
 */

require dirname(__DIR__, 3).'/vendor/autoload.php';

use PhpParser\Comment;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

[$_, $root, $out] = $argv;
$root = rtrim(realpath($root), '/');

$parser = (new ParserFactory)->createForNewestSupportedVersion();
$finder = new NodeFinder;

$assertReflection = new ReflectionClass(PHPUnit\Framework\Assert::class);
$messageIndex = [];
foreach ($assertReflection->getMethods() as $m) {
    foreach ($m->getParameters() as $p) {
        if ($p->getName() === 'message') {
            $messageIndex[strtolower($m->getName())] = $p->getPosition();
        }
    }
}
$containsFamily = ['assertcontains', 'assertnotcontains', 'assertcontainsequals', 'assertnotcontainsequals'];

$issueRegex = '~(GH-\d+|(?<![\w&/])#\d{3,}\b|\bRB-\d+|GHSA-[\w-]+|https?://[^\s*)>\'"]+)~i';

function groupFor(string $rel): string
{
    $parts = explode('/', $rel);
    if (in_array($parts[0], ['Feature', 'Unit'], true)) {
        return count($parts) === 2 ? $parts[0].' (top-level)' : $parts[0].'/'.$parts[1];
    }

    return $parts[0];
}

function propRoot(Node $n): ?string
{
    // walks ArrayDimFetch chain down to $this->prop
    while ($n instanceof Node\Expr\ArrayDimFetch) {
        $n = $n->var;
    }
    if ($n instanceof Node\Expr\PropertyFetch && $n->var instanceof Node\Expr\Variable && $n->var->name === 'this' && $n->name instanceof Node\Identifier) {
        return $n->name->toString();
    }

    return null;
}

function attrNames(array $attrGroups): array
{
    $names = [];
    foreach ($attrGroups as $g) {
        foreach ($g->attrs as $a) {
            $names[] = $a->name->toString();
        }
    }

    return $names;
}

function attrArgs(array $attrGroups, string $short): array
{
    $vals = [];
    foreach ($attrGroups as $g) {
        foreach ($g->attrs as $a) {
            $n = $a->name->toString();
            if ($n === $short || str_ends_with($n, '\\'.$short)) {
                foreach ($a->args as $arg) {
                    if ($arg->value instanceof Node\Scalar\String_) {
                        $vals[] = $arg->value->value;
                    }
                }
            }
        }
    }

    return $vals;
}

$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $info) {
    if ($info->getExtension() === 'php') {
        $files[] = $info->getPathname();
    }
}
sort($files);

$result = [];
foreach ($files as $path) {
    $rel = substr($path, strlen($root) + 1);
    if (str_starts_with($rel, 'pa11y')) {
        continue;
    }
    $code = file_get_contents($path);
    $ast = $parser->parse($code);
    $tr = new NodeTraverser;
    $tr->addVisitor(new NameResolver(null, ['preserveOriginalNames' => true, 'replaceNodes' => true]));
    $ast = $tr->traverse($ast);

    $nsNode = $finder->findFirstInstanceOf($ast, Node\Stmt\Namespace_::class);
    $file = [
        'path' => $rel,
        'group' => groupFor($rel),
        'namespace' => $nsNode?->name?->toString(),
        'classes' => [],
        'traits_declared' => [],
        'interfaces_declared' => [],
        'functions_declared' => [],
        'issue_refs' => [],
        'comment_count' => 0,
        'docblock_count' => 0,
        'anon_classes' => count($finder->findInstanceOf($ast, Node\Stmt\Class_::class)) - count(array_filter($finder->findInstanceOf($ast, Node\Stmt\Class_::class), fn ($c) => $c->name !== null)),
    ];

    // comments: collect all comments from all nodes, dedupe by position
    $seen = [];
    $finder->find($ast, function (Node $n) use (&$seen) {
        foreach ($n->getComments() as $c) {
            $seen[$c->getStartFilePos()] = $c;
        }

        return false;
    });
    foreach ($seen as $c) {
        if ($c instanceof Comment\Doc) {
            $file['docblock_count']++;
        } else {
            $file['comment_count']++;
        }
        if (preg_match_all($issueRegex, $c->getText(), $mm)) {
            foreach ($mm[0] as $ref) {
                $file['issue_refs'][] = ['ref' => $ref, 'line' => $c->getStartLine()];
            }
        }
    }

    foreach ($finder->findInstanceOf($ast, Node\Stmt\Function_::class) as $fn) {
        $file['functions_declared'][] = $fn->name->toString();
    }
    foreach ($finder->findInstanceOf($ast, Node\Stmt\Interface_::class) as $i) {
        $file['interfaces_declared'][] = $i->name->toString();
    }

    $classLikes = array_merge(
        array_filter($finder->findInstanceOf($ast, Node\Stmt\Class_::class), fn ($c) => $c->name !== null),
        $finder->findInstanceOf($ast, Node\Stmt\Trait_::class),
    );

    foreach ($classLikes as $cls) {
        $isTrait = $cls instanceof Node\Stmt\Trait_;
        $c = [
            'name' => $cls->name->toString(),
            'kind' => $isTrait ? 'trait' : 'class',
            'line' => $cls->getStartLine(),
            'abstract' => ! $isTrait && $cls->isAbstract(),
            'final' => ! $isTrait && $cls->isFinal(),
            'extends' => (! $isTrait && $cls->extends) ? $cls->extends->toString() : null,
            'implements' => $isTrait ? [] : array_map(fn ($n) => $n->toString(), $cls->implements),
            'class_attrs' => attrNames($cls->attrGroups),
            'class_docblock' => $cls->getDocComment()?->getText(),
            'traits' => [],
            'constants' => [],
            'properties' => [],
            'methods' => [],
        ];
        foreach ($cls->stmts as $st) {
            if ($st instanceof Node\Stmt\TraitUse) {
                foreach ($st->traits as $t) {
                    $c['traits'][] = $t->toString();
                }
            } elseif ($st instanceof Node\Stmt\ClassConst) {
                foreach ($st->consts as $k) {
                    $c['constants'][] = [
                        'name' => $k->name->toString(),
                        'visibility' => $st->isPrivate() ? 'private' : ($st->isProtected() ? 'protected' : 'public'),
                        'docblock' => $st->getDocComment() !== null,
                    ];
                }
            } elseif ($st instanceof Node\Stmt\Property) {
                foreach ($st->props as $p) {
                    $c['properties'][] = [
                        'name' => $p->name->toString(),
                        'visibility' => $st->isPrivate() ? 'private' : ($st->isProtected() ? 'protected' : 'public'),
                        'static' => $st->isStatic(),
                        'readonly' => $st->isReadonly(),
                        'typed' => $st->type !== null,
                        'default' => $p->default !== null,
                        'docblock' => $st->getDocComment() !== null,
                    ];
                }
            } elseif ($st instanceof Node\Stmt\ClassMethod) {
                $mName = $st->name->toString();
                $doc = $st->getDocComment()?->getText() ?? '';
                $attrs = attrNames($st->attrGroups);
                $annotations = [];
                if (preg_match_all('/@(\w+)(?:[ \t]+([^\s*]+))?/', $doc, $am, PREG_SET_ORDER)) {
                    foreach ($am as $a) {
                        $annotations[] = ['tag' => $a[1], 'arg' => $a[2] ?? null];
                    }
                }
                $m = [
                    'name' => $mName,
                    'line' => $st->getStartLine(),
                    'visibility' => $st->isPrivate() ? 'private' : ($st->isProtected() ? 'protected' : 'public'),
                    'static' => $st->isStatic(),
                    'abstract' => $st->isAbstract(),
                    'attrs' => $attrs,
                    'annotations' => $annotations,
                    'docblock' => $doc !== '',
                    'data_providers' => array_merge(
                        attrArgs($st->attrGroups, 'DataProvider'),
                        array_map(fn ($a) => $a['arg'], array_filter($annotations, fn ($a) => $a['tag'] === 'dataProvider')),
                    ),
                    'depends' => array_merge(
                        attrArgs($st->attrGroups, 'Depends'),
                        array_map(fn ($a) => $a['arg'], array_filter($annotations, fn ($a) => $a['tag'] === 'depends')),
                    ),
                    'uses_this' => false,
                    'this_prop_reads' => [],
                    'inplace_mutations' => [],
                    'plain_prop_assigns' => [],
                    'self_const_refs' => [],
                    'self_method_calls' => [],
                    'this_method_calls' => [],
                    'msg_asserts' => [],
                    'assert_count' => 0,
                ];
                $body = $st->stmts ?? [];
                $m['uses_this'] = (bool) $finder->findFirst($body, fn ($n) => $n instanceof Node\Expr\Variable && $n->name === 'this');

                foreach ($finder->find($body, fn ($n) => true) as $n) {
                    if ($n instanceof Node\Expr\Assign || $n instanceof Node\Expr\AssignRef) {
                        if ($n->var instanceof Node\Expr\ArrayDimFetch && ($r = propRoot($n->var))) {
                            $m['inplace_mutations'][] = $r.'[]=';
                        } elseif (($r = propRoot($n->var)) !== null) {
                            $m['plain_prop_assigns'][] = $r;
                        }
                    } elseif ($n instanceof Node\Expr\AssignOp && ($r = propRoot($n->var))) {
                        $m['inplace_mutations'][] = $r.' op=';
                    } elseif (($n instanceof Node\Expr\PreInc || $n instanceof Node\Expr\PostInc || $n instanceof Node\Expr\PreDec || $n instanceof Node\Expr\PostDec) && ($r = propRoot($n->var))) {
                        $m['inplace_mutations'][] = $r.'++/--';
                    } elseif ($n instanceof Node\Expr\FuncCall && $n->name instanceof Node\Name && in_array(strtolower($n->name->getLast()), ['array_push', 'array_unshift', 'array_pop', 'array_shift', 'array_splice', 'sort', 'ksort', 'usort', 'unset'], true) && isset($n->args[0]) && ($r = propRoot($n->args[0]->value))) {
                        $m['inplace_mutations'][] = $r.' via '.$n->name->getLast();
                    } elseif ($n instanceof Node\Stmt\Unset_) {
                        foreach ($n->vars as $v) {
                            if ($r = propRoot($v)) {
                                $m['inplace_mutations'][] = $r.' unset';
                            }
                        }
                    } elseif ($n instanceof Node\Expr\PropertyFetch && $n->var instanceof Node\Expr\Variable && $n->var->name === 'this' && $n->name instanceof Node\Identifier) {
                        $m['this_prop_reads'][] = $n->name->toString();
                    } elseif ($n instanceof Node\Expr\ClassConstFetch && $n->class instanceof Node\Name && in_array(strtolower($n->class->getAttribute('originalName', $n->class)->toString()), ['self', 'static'], true) && $n->name instanceof Node\Identifier && $n->name->toString() !== 'class') {
                        $m['self_const_refs'][] = $n->name->toString();
                    } elseif ($n instanceof Node\Expr\StaticCall && $n->class instanceof Node\Name && in_array(strtolower($n->class->getAttribute('originalName', $n->class)->toString()), ['self', 'static'], true) && $n->name instanceof Node\Identifier) {
                        $mn = $n->name->toString();
                        if (str_starts_with(strtolower($mn), 'assert')) {
                            $m['assert_count']++;
                            checkMsg($mn, $n, $m, $messageIndex, $containsFamily);
                        } else {
                            $m['self_method_calls'][] = $mn;
                        }
                    } elseif ($n instanceof Node\Expr\MethodCall && $n->var instanceof Node\Expr\Variable && $n->var->name === 'this' && $n->name instanceof Node\Identifier) {
                        $mn = $n->name->toString();
                        if (str_starts_with(strtolower($mn), 'assert')) {
                            $m['assert_count']++;
                            checkMsg($mn, $n, $m, $messageIndex, $containsFamily);
                        } else {
                            $m['this_method_calls'][] = $mn;
                        }
                    }
                }
                $c['methods'][] = $m;
            }
        }
        if ($isTrait) {
            $file['traits_declared'][] = $c['name'];
        }
        $file['classes'][] = $c;
    }
    $result[] = $file;
}

function checkMsg(string $mn, Node $call, array &$m, array $messageIndex, array $containsFamily): void
{
    $key = strtolower($mn);
    if (! isset($messageIndex[$key])) {
        return; // not a PHPUnit Assert method (Laravel/custom), no message param
    }
    $idx = $messageIndex[$key];
    $hasMsg = false;
    $positional = 0;
    foreach ($call->args as $a) {
        if ($a instanceof Node\VariadicPlaceholder) {
            continue;
        }
        if ($a->unpack) {
            $m['msg_asserts'][] = ['method' => $mn, 'line' => $call->getStartLine(), 'contains_family' => in_array($key, $containsFamily, true), 'uncertain' => 'spread'];

            return;
        }
        if ($a->name !== null) {
            if ($a->name->toString() === 'message') {
                $hasMsg = true;
            }
        } else {
            $positional++;
        }
    }
    if ($positional > $idx) {
        $hasMsg = true;
    }
    if ($hasMsg) {
        $m['msg_asserts'][] = ['method' => $mn, 'line' => $call->getStartLine(), 'contains_family' => in_array($key, $containsFamily, true)];
    }
}

file_put_contents($out, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo count($result)." files scanned\n";
