<?php

/**
 * Put back the header that `pest --drift` deletes: the `namespace` line, the comments above it, and
 * the imports that only work without a namespace.
 *
 * Usage (from the repo root): php tests/Support/PestConversion/restore-header.php <file> [ref=HEAD | path to the original file]
 *
 * Takes from the original:
 *   - the `namespace` line;
 *   - every comment between `<?php` (or `declare(...)`) and `namespace` (the file docblock);
 *   - every comment directly above the file's class (docblock, `//` or `/* *\/`), skipping
 *     attributes and modifiers in between. The class is the one named after the file, else the first;
 *   - every import without a backslash in its name (`use PDO;`). Drift drops these because global
 *     classes need no import in a file without a namespace. With the namespace back, they do.
 * and writes them into <file>, in place, as:
 *
 *   <?php
 *
 *   [declare(strict_types=1);
 *
 *   ]<file comments>
 *
 *   <class comments>
 *
 *   namespace X;
 *
 *   <rest of the converted file, with the dropped imports back in their original order>
 *
 * The blank line above `namespace` is what Pint's blank_lines_before_namespace wants, so Pint
 * leaves the header alone. A comment drift kept somewhere else in the file is moved, not copied.
 * A file that already has a `namespace` is left untouched, so re-running is safe.
 *
 * Exit code 0 when restored or skipped, 1 when the original has no namespace, 2 on usage/read errors.
 */
[$script, $file, $ref] = $argv + [null, null, 'HEAD'];
if ($file === null) {
    fwrite(STDERR, "usage: restore-header.php <file> [ref]\n");
    exit(2);
}

$old = is_file($ref) ? file_get_contents($ref) : shell_exec('git show '.escapeshellarg($ref.':'.$file).' 2>/dev/null');
$new = @file_get_contents($file);
if (! $old || $new === false) {
    fwrite(STDERR, "could not read $file at $ref or in the working tree\n");
    exit(2);
}

/**
 * Tokens with their byte offset in the source.
 *
 * @return list<array{id: int|null, text: string, line: int, start: int}>
 */
function tokens(string $source): array
{
    $out = [];
    $offset = 0;
    $line = 1;
    foreach (token_get_all($source) as $token) {
        $text = is_array($token) ? $token[1] : $token;
        $out[] = ['id' => is_array($token) ? $token[0] : null, 'text' => $text, 'line' => is_array($token) ? $token[2] : $line, 'start' => $offset];
        $offset += strlen($text);
        $line += substr_count($text, "\n");
    }

    return $out;
}

function isA(array $token, int ...$ids): bool
{
    return in_array($token['id'], $ids, true);
}

/**
 * Index of the first token after `<?php` and an optional `declare(...);`.
 */
function headerEnd(array $tokens): int
{
    $i = 0;
    while (isset($tokens[$i]) && isA($tokens[$i], T_OPEN_TAG, T_WHITESPACE)) {
        $i++;
    }
    $j = $i;
    while (isset($tokens[$j]) && isA($tokens[$j], T_WHITESPACE, T_COMMENT, T_DOC_COMMENT)) {
        $j++;
    }
    if (isset($tokens[$j]) && isA($tokens[$j], T_DECLARE)) {
        while (isset($tokens[$j]) && $tokens[$j]['text'] !== ';') {
            $j++;
        }

        return $j + 1;
    }

    return $i;
}

/**
 * Comment tokens between two token indexes, grouped into runs that are verbatim source slices.
 * A run is a sequence of comments with nothing but whitespace between them.
 *
 * @param  list<int>  $indexes  indexes of comment tokens, ascending
 * @return list<string>
 */
function commentRuns(string $source, array $tokens, array $indexes): array
{
    $runs = [];
    $runStart = $runEnd = null;
    $previous = null;
    foreach ($indexes as $i) {
        $contiguous = $previous !== null;
        for ($k = ($previous ?? $i) + 1; $contiguous && $k < $i; $k++) {
            $contiguous = isA($tokens[$k], T_WHITESPACE);
        }
        if (! $contiguous && $runStart !== null) {
            $runs[] = rtrim(substr($source, $runStart, $runEnd - $runStart));
            $runStart = null;
        }
        $runStart ??= $tokens[$i]['start'];
        $runEnd = $tokens[$i]['start'] + strlen($tokens[$i]['text']);
        $previous = $i;
    }
    if ($runStart !== null) {
        $runs[] = rtrim(substr($source, $runStart, $runEnd - $runStart));
    }

    return $runs;
}

/**
 * @return array{namespace: string|null, file: list<string>, class: list<string>, className: string|null}
 */
function originalHeader(string $source, string $file): array
{
    $tokens = tokens($source);
    $result = ['namespace' => null, 'file' => [], 'class' => [], 'className' => null];

    $nsIndex = null;
    foreach ($tokens as $i => $token) {
        if (isA($token, T_NAMESPACE) && ! isA($tokens[$i + 1] ?? ['id' => null], T_NS_SEPARATOR)) {
            $nsIndex = $i;
            break;
        }
    }
    if ($nsIndex === null) {
        return $result;
    }
    $name = '';
    for ($k = $nsIndex + 1; $tokens[$k]['text'] !== ';' && $tokens[$k]['text'] !== '{'; $k++) {
        $name .= $tokens[$k]['text'];
    }
    $result['namespace'] = 'namespace '.trim($name).';';

    $fileComments = [];
    for ($k = headerEnd($tokens); $k < $nsIndex; $k++) {
        if (isA($tokens[$k], T_COMMENT, T_DOC_COMMENT)) {
            $fileComments[] = $k;
        }
    }
    $result['file'] = commentRuns($source, $tokens, $fileComments);

    // The class: named after the file, else the first named class.
    $wanted = basename($file, '.php');
    $classIndex = null;
    foreach ($tokens as $i => $token) {
        if (! isA($token, T_CLASS)) {
            continue;
        }
        $p = $i - 1;
        while ($p >= 0 && isA($tokens[$p], T_WHITESPACE)) {
            $p--;
        }
        if ($p >= 0 && isA($tokens[$p], T_DOUBLE_COLON, T_NEW)) {
            continue;
        }
        $n = $i + 1;
        while (isA($tokens[$n], T_WHITESPACE)) {
            $n++;
        }
        if ($classIndex === null || $tokens[$n]['text'] === $wanted) {
            $classIndex = $i;
            $result['className'] = $tokens[$n]['text'];
        }
        if ($tokens[$n]['text'] === $wanted) {
            break;
        }
    }
    if ($classIndex === null) {
        return $result;
    }

    // Walk back over modifiers, attributes, whitespace and comments: everything php-parser
    // attaches to the class node, which drift drops along with it.
    $classComments = [];
    $depth = 0;
    for ($k = $classIndex - 1; $k >= 0; $k--) {
        $t = $tokens[$k];
        if ($depth > 0) {
            if ($t['text'] === ']') {
                $depth++;
            } elseif ($t['text'] === '[' || isA($t, T_ATTRIBUTE)) {
                $depth--;
            }

            continue;
        }
        if ($t['text'] === ']') {
            $depth = 1;

            continue;
        }
        if (isA($t, T_COMMENT, T_DOC_COMMENT)) {
            array_unshift($classComments, $k);

            continue;
        }
        if (isA($t, T_WHITESPACE, T_FINAL, T_ABSTRACT, T_READONLY)) {
            continue;
        }
        break;
    }
    $result['class'] = commentRuns($source, $tokens, $classComments);

    return $result;
}

/**
 * Top-level `use ...;` lines above the first class, in order.
 *
 * @return list<string>
 */
function importLines(string $source): array
{
    $beforeClass = preg_split('~^(?:(?:final|abstract|readonly)\s+)*class\s~m', $source, 2)[0];
    preg_match_all('~^use\s[^;(]+;~m', $beforeClass, $matches);

    return $matches[0];
}

/**
 * Put the original's single-segment imports back, each before the import that followed it.
 *
 * @return array{string, list<string>} the new source and the restored lines
 */
function restoreImports(string $original, string $converted): array
{
    $imports = importLines($original);
    $restored = [];
    for ($i = count($imports) - 1; $i >= 0; $i--) {
        $present = importLines($converted);
        if (! preg_match('~^use\s+(?:(?:function|const)\s+)?\\\\?\w+(?:\s+as\s+\w+)?\s*;$~', $imports[$i]) || in_array($imports[$i], $present, true)) {
            continue;
        }
        $following = array_values(array_intersect(array_slice($imports, $i + 1), $present));
        if ($following !== []) {
            $at = strpos($converted, $following[0]);
            $converted = substr_replace($converted, $imports[$i]."\n", $at, 0);
        } elseif ($present !== []) {
            $last = end($present);
            $converted = substr_replace($converted, "\n".$imports[$i], strpos($converted, $last) + strlen($last), 0);
        } else {
            $converted = $imports[$i]."\n\n".$converted;
        }
        array_unshift($restored, $imports[$i]);
    }

    return [$converted, $restored];
}

function normalize(string $comment): string
{
    return preg_replace('~\s+~', ' ', trim($comment));
}

$header = originalHeader($old, $file);
if ($header['namespace'] === null) {
    fwrite(STDERR, "no namespace in the original ($ref)\n");
    exit(1);
}

$tokens = tokens($new);
foreach ($tokens as $token) {
    if (isA($token, T_NAMESPACE)) {
        echo "SKIPPED  $file already has a namespace\n";
        exit(0);
    }
}

// Comments drift kept elsewhere in the file: remove them there, they get re-inserted in the header.
$toRestore = [...$header['file'], ...$header['class']];
$wantedTexts = [];
foreach ($toRestore as $run) {
    foreach (tokens("<?php\n".$run) as $t) {
        if (isA($t, T_COMMENT, T_DOC_COMMENT)) {
            $wantedTexts[] = normalize($t['text']);
        }
    }
}
$moved = 0;
$keep = [];
foreach ($tokens as $i => $token) {
    if (isA($token, T_COMMENT, T_DOC_COMMENT) && ($at = array_search(normalize($token['text']), $wantedTexts, true)) !== false) {
        unset($wantedTexts[$at]);
        $moved++;
        // `//` tokens carry their own newline; give it back so the next line stays on its own line.
        if (str_ends_with($token['text'], "\n")) {
            $keep[] = ['id' => T_WHITESPACE, 'text' => "\n"];
        }

        continue;
    }
    $keep[] = $token;
}

// Rebuild, collapsing the whitespace left behind by removed comments to at most one blank line.
$body = '';
foreach ($keep as $token) {
    $body .= $token['text'];
}
$keepTokens = tokens($body);
$bodyStart = headerEnd($keepTokens);
$prefix = '';
for ($k = 0; $k < $bodyStart; $k++) {
    $prefix .= $keepTokens[$k]['text'];
}
$rest = '';
$pendingWhitespace = null;
for ($k = $bodyStart; $k < count($keepTokens); $k++) {
    $t = $keepTokens[$k];
    if (isA($t, T_WHITESPACE)) {
        $pendingWhitespace = $pendingWhitespace === null || substr_count($t['text'], "\n") > substr_count($pendingWhitespace, "\n")
            ? $t['text'] : $pendingWhitespace;

        continue;
    }
    if ($pendingWhitespace !== null) {
        $rest .= $moved && substr_count($pendingWhitespace, "\n") > 2 ? "\n\n".ltrim($pendingWhitespace, "\n") : $pendingWhitespace;
        $pendingWhitespace = null;
    }
    $rest .= $t['text'];
}
$rest .= $pendingWhitespace ?? '';

[$rest, $restoredImports] = restoreImports($old, ltrim($rest));

$blocks = [...$toRestore, $header['namespace']];
$output = rtrim($prefix)."\n\n".implode("\n\n", $blocks)."\n\n".$rest;

file_put_contents($file, $output);

printf("RESTORED %s: %s, %d file comment block(s), %d class comment block(s)%s%s%s\n",
    $file,
    $header['namespace'],
    count($header['file']),
    count($header['class']),
    $moved ? ", $moved comment(s) moved up from the body" : '',
    $restoredImports ? ', import(s) put back: '.implode(' ', $restoredImports) : '',
    $header['className'] === null ? ' (WARNING: no class found in the original)' : ($header['className'] !== basename($file, '.php') ? " (WARNING: used class {$header['className']})" : ''));
exit(0);
