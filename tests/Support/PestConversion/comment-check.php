<?php

/**
 * Compare the comments in a converted test file against its version at a git ref.
 *
 * Usage (from the repo root): php tests/Support/PestConversion/comment-check.php <file> [ref=HEAD | path to the original file]
 *
 * Reports:
 *   MISSING  a comment in <ref> that is not in the working-tree file
 *   ADDED    a comment in the working-tree file that is not in <ref>
 *   MOVED    a comment present in both whose nearest code line above or below changed
 *            (ignoring assert -> expect, $this-> -> plain call, self:: -> plain const)
 *   FILE DOCBLOCK  whether each old class-header comment (docblock, `//` or `/* *\/` directly above
 *                  the class, attributes in between allowed) sits above `namespace`
 *
 * Exit code 0 when nothing is MISSING or MOVED, 1 otherwise.
 */
[$script, $file, $ref] = $argv + [null, null, 'HEAD'];
if ($file === null) {
    fwrite(STDERR, "usage: comment-check.php <file> [ref]\n");
    exit(2);
}

$old = is_file($ref) ? file_get_contents($ref) : shell_exec('git show '.escapeshellarg($ref.':'.$file).' 2>/dev/null');
$new = @file_get_contents($file);
if (! $old || $new === false) {
    fwrite(STDERR, "could not read $file at $ref or in the working tree\n");
    exit(2);
}

/**
 * @return list<array{text: string, line: int, above: string, below: string, doc: bool}>
 */
function comments(string $source): array
{
    $lines = explode("\n", $source);
    $commentLines = [];
    $found = [];
    foreach (token_get_all($source) as $token) {
        if (! is_array($token) || ! in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $span = substr_count($token[1], "\n");
        for ($l = $token[2]; $l <= $token[2] + $span; $l++) {
            $commentLines[$l] = true;
        }
        $found[] = ['raw' => $token[1], 'line' => $token[2], 'end' => $token[2] + $span, 'doc' => $token[0] === T_DOC_COMMENT];
    }

    $neighbor = function (int $from, int $step) use ($lines, $commentLines): string {
        for ($l = $from; $l >= 1 && $l <= count($lines); $l += $step) {
            $text = trim($lines[$l - 1]);
            if ($text !== '' && ! in_array($text, ['{', '}', '});', '{}'], true) && ! isset($commentLines[$l])) {
                return $text;
            }
        }

        return '';
    };

    // First code line below, skipping attribute lines: tells a class-header comment from the rest.
    $declarationBelow = function (int $from) use ($lines, $commentLines): string {
        for ($l = $from; $l <= count($lines); $l++) {
            $text = trim($lines[$l - 1]);
            if ($text !== '' && ! str_starts_with($text, '#[') && ! isset($commentLines[$l])) {
                return $text;
            }
        }

        return '';
    };

    return array_map(fn ($c) => [
        'text' => normalizeComment($c['raw']),
        'line' => $c['line'],
        'above' => $neighbor($c['line'] - 1, -1),
        'below' => $neighbor($c['end'] + 1, 1),
        'declarationBelow' => $declarationBelow($c['end'] + 1),
        'doc' => $c['doc'],
    ], $found);
}

function normalizeComment(string $raw): string
{
    $lines = array_map(fn ($l) => trim(preg_replace('~^\s*(/\*\*?|\*/|\*|//|#)~', '', $l)), explode("\n", $raw));

    return trim(preg_replace('~\s+~', ' ', implode(' ', $lines)), ' /*');
}

/**
 * Words in a code line, minus what a PHPUnit → Pest conversion is allowed to change
 * ($this->, self::, assert/expect/to names, test_ method prefixes, argument order).
 *
 * @return list<string>
 */
function codeWords(string $line): array
{
    $line = strtolower($line);
    $line = preg_replace('~\$this->|test\(\)->|self::|static::~', '', $line);
    $words = preg_split('~[^a-z0-9]+~', $line, -1, PREG_SPLIT_NO_EMPTY);
    $ignored = ['this', 'test', 'it', 'function', 'public', 'private', 'protected', 'void', 'fn', 'expect', 'not'];

    return array_values(array_unique(array_filter($words,
        fn ($w) => ! in_array($w, $ignored, true) && ! preg_match('~^(assert|to)[a-z]*$~', $w))));
}

function sameNeighbor(string $a, string $b): bool
{
    $wa = codeWords($a);
    $wb = codeWords($b);
    if ($wa === [] && $wb === []) {
        return true;
    }
    $union = count(array_unique([...$wa, ...$wb]));

    return $union > 0 && count(array_intersect($wa, $wb)) / $union >= 0.6;
}

$oldComments = comments($old);
$newComments = comments($new);

$unmatchedNew = $newComments;
$missing = [];
$moved = [];
foreach ($oldComments as $oc) {
    $index = null;
    foreach ($unmatchedNew as $i => $nc) {
        if ($nc['text'] === $oc['text']) {
            $index = $i;
            break;
        }
    }
    if ($index === null) {
        $missing[] = $oc;

        continue;
    }
    $nc = $unmatchedNew[$index];
    unset($unmatchedNew[$index]);

    $isClassDoc = preg_match('~^((final|abstract|readonly)\s+)*class\s~', $oc['declarationBelow']);
    if ($isClassDoc) {
        $abovenamespace = str_starts_with($nc['below'], 'namespace ');
        echo 'FILE DOCBLOCK  '.($abovenamespace ? 'above namespace (ok)' : 'NOT above namespace: below it is `'.$nc['below'].'`')."\n";
        if (! $abovenamespace) {
            $moved[] = $oc + ['newLine' => $nc['line'], 'newAbove' => $nc['above'], 'newBelow' => $nc['below']];
        }

        continue;
    }
    if (! sameNeighbor($oc['above'], $nc['above']) || ! sameNeighbor($oc['below'], $nc['below'])) {
        $moved[] = $oc + ['newLine' => $nc['line'], 'newAbove' => $nc['above'], 'newBelow' => $nc['below']];
    }
}

$short = fn (string $s) => mb_strimwidth($s, 0, 90, '…');

foreach ($missing as $c) {
    echo "MISSING  {$ref}:{$c['line']}  \"{$short($c['text'])}\"\n";
    echo "           was between: {$short($c['above'])}\n";
    echo "                   and: {$short($c['below'])}\n";
}
foreach ($moved as $c) {
    echo "MOVED    {$ref}:{$c['line']} -> now :{$c['newLine']}  \"{$short($c['text'])}\"\n";
    echo "           was between: {$short($c['above'])}  /  {$short($c['below'])}\n";
    echo "           now between: {$short($c['newAbove'])}  /  {$short($c['newBelow'])}\n";
}
foreach ($unmatchedNew as $c) {
    echo "ADDED    :{$c['line']}  \"{$short($c['text'])}\"\n";
}

printf("\n%d comments in %s, %d in working tree: %d missing, %d moved, %d added\n",
    count($oldComments), $ref, count($newComments), count($missing), count($moved), count($unmatchedNew));

exit($missing || $moved ? 1 : 0);
