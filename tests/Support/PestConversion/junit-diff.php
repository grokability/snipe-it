<?php

/**
 * Compare per-test assertion counts between two --log-junit files.
 *
 * Usage: php tests/Support/PestConversion/junit-diff.php before.xml after.xml
 * Tests are matched by class plus name, normalised so `test_foo_bar` (PHPUnit) matches `foo bar` (Pest),
 * and Pest's `with data set "dataset "x""` matches PHPUnit's `with data set "x"`. The class is part of the
 * key so same-named tests in different files are compared separately instead of overwriting each other.
 * Exit code 0 when every test is present on both sides with the same assertion count and status.
 */
[$_, $before, $after] = $argv;

/** @return array<string, array{assertions: int, status: string}> */
function cases(string $path): array
{
    $cases = [];
    foreach ((new SimpleXMLElement(file_get_contents($path)))->xpath('//testcase') as $case) {
        $name = preg_replace('~ with data set "dataset "(.*)""$~', ' with data set "$1"', (string) $case['name']);
        $name = strtolower(trim(preg_replace('~^test_|^__pest_evaluable_|[_\s]+~', ' ', $name)));
        $name = preg_replace('~\s+~', ' ', $name);
        $key = ((string) $case['class']).' :: '.$name;
        $status = isset($case->failure) || isset($case->error) ? 'failed' : (isset($case->skipped) ? 'skipped' : 'passed');
        $cases[$key] = ['assertions' => (int) $case['assertions'], 'status' => $status];
    }

    return $cases;
}

$b = cases($before);
$a = cases($after);
$problems = 0;
foreach ($b as $name => $case) {
    if (! isset($a[$name])) {
        echo "MISSING   $name\n";
        $problems++;

        continue;
    }
    if ($a[$name] != $case) {
        echo "CHANGED   $name: {$case['assertions']} {$case['status']} -> {$a[$name]['assertions']} {$a[$name]['status']}\n";
        $problems++;
    }
}
foreach (array_diff_key($a, $b) as $name => $case) {
    echo "NEW       $name\n";
    $problems++;
}
printf("%d tests before, %d after, %d problems\n", count($b), count($a), $problems);
exit($problems ? 1 : 0);
