<?php

/**
 * Reads facts.json and prints markdown fragments + a JSON summary.
 * Usage: php tests/Support/PestConversion/scan-analyze.php <facts.json> <out-dir> (writes the markdown sections of the scan report)
 */
[$_, $factsPath, $outDir] = $argv;
$files = json_decode(file_get_contents($factsPath), true);

$TESTCASE = \Tests\TestCase::class;
$PHPUNIT = 'PHPUnit\\Framework\\TestCase';
$lifecycle = ['setup', 'teardown', 'setupbeforeclass', 'teardownafterclass'];

// class index for inheritance resolution
$classIndex = [];
foreach ($files as $f) {
    foreach ($f['classes'] as $c) {
        $fq = ($f['namespace'] ? $f['namespace'].'\\' : '').$c['name'];
        $classIndex[$fq] = ['file' => $f['path'], 'class' => $c];
    }
}
function chain(string $fq, array $classIndex): array
{
    $out = [];
    while (isset($classIndex[$fq]) && $classIndex[$fq]['class']['extends']) {
        $fq = $classIndex[$fq]['class']['extends'];
        $out[] = $fq;
    }

    return $out;
}

function isTestMethod(array $m): bool
{
    if ($m['visibility'] !== 'public' || $m['static'] || $m['abstract']) {
        return false;
    }
    if (str_starts_with(strtolower($m['name']), 'test')) {
        return true;
    }
    foreach ($m['attrs'] as $a) {
        if ($a === 'PHPUnit\\Framework\\Attributes\\Test') {
            return true;
        }
    }
    foreach ($m['annotations'] as $a) {
        if ($a['tag'] === 'test') {
            return true;
        }
    }

    return false;
}

$groups = [];
$helperFiles = []; // helper name => [file => true]
$helperNs = [];    // ns|name => [files]
$constNs = [];
$propDecl = [];    // prop name => [ [file, class, visibility] ]
$special = [
    'non_testcase_classes' => [],
    'abstract' => [],
    'inherit_from_test_class' => [],
    'extends_phpunit_direct' => [],
    'implements' => [],
    'static_props' => [],
    'depends' => [],
    'multi_class_files' => [],
    'non_test_suffix' => [],
    'nonstatic_providers' => [],
    'provider_uses_this' => [],
    'before_after_class' => [],
    'separate_process' => [],
    'anon_classes' => [],
    'functions_declared' => [],
    'traits_declared_in_tests' => [],
    'test_methods_non_test_prefix' => 0,
    'test_methods_prefix' => 0,
    'test_snake' => 0,
    'test_camel' => 0,
    'per_test_docblocks' => 0,
    'docblock_tags_on_tests' => [],
    'helpers_using_this' => 0,
    'helpers_static' => 0,
    'class_attrs' => [],
    'method_attrs' => [],
    'class_docblocks' => 0,
    'setup_without_parent' => [],
];
$msgList = [];
$issueList = [];
$mutatingHelpers = [];
$topLevel = [];

foreach ($files as $f) {
    $g = $f['group'];
    if (! str_starts_with($g, 'Feature') && ! str_starts_with($g, 'Unit')) {
        continue; // Support/Concerns handled separately
    }
    $G = &$groups[$g];
    $G ??= ['files' => 0, 'test_files' => 0, 'tests' => 0, 'consts' => 0, 'priv_helpers' => 0, 'pub_helpers' => 0,
        'shared_helpers' => 0, 'props' => 0, 'setup' => 0, 'teardown' => 0, 'providers' => 0, 'provider_uses' => 0,
        'attrs' => [], 'msg' => 0, 'msg_contains' => 0, 'issue_refs' => 0, 'issue_files' => 0, 'mutating_helpers' => 0,
        'helpers_this' => 0, 'traits' => [], 'comments' => 0, 'docblocks' => 0, 'implements' => 0, 'helper_names' => []];
    $G['files']++;
    $G['comments'] += $f['comment_count'];
    $G['docblocks'] += $f['docblock_count'];
    if (! str_ends_with($f['path'], 'Test.php')) {
        $special['non_test_suffix'][] = $f['path'];
    }
    if (count($f['classes']) > 1) {
        $special['multi_class_files'][] = $f['path'].' ('.implode(', ', array_map(fn ($c) => $c['name'].($c['extends'] ? ' extends '.$c['extends'] : ''), $f['classes'])).')';
    }
    if ($f['anon_classes'] > 0) {
        $special['anon_classes'][] = $f['path'].' x'.$f['anon_classes'];
    }
    foreach ($f['functions_declared'] as $fn) {
        $special['functions_declared'][] = $f['path'].': '.$fn;
    }
    if ($f['issue_refs']) {
        $G['issue_refs'] += count($f['issue_refs']);
        $G['issue_files']++;
        foreach ($f['issue_refs'] as $r) {
            $issueList[] = [$g, $f['path'], $r['line'], $r['ref']];
        }
    }
    if (str_ends_with($g, '(top-level)')) {
        $topLevel[] = $f;
    }
    $fileIsTest = false;
    foreach ($f['classes'] as $c) {
        $fq = ($f['namespace'] ? $f['namespace'].'\\' : '').$c['name'];
        if ($c['kind'] === 'trait') {
            $special['traits_declared_in_tests'][] = $f['path'].': '.$c['name'];

            continue;
        }
        $ch = chain($fq, $classIndex);
        $isTestClass = in_array($TESTCASE, $ch, true) || in_array($PHPUNIT, $ch, true);
        if (! $isTestClass) {
            $special['non_testcase_classes'][] = $f['path'].': '.$c['name'].($c['extends'] ? ' extends '.$c['extends'] : '');

            continue;
        }
        if ($c['extends'] === $PHPUNIT) {
            $special['extends_phpunit_direct'][] = $f['path'].': '.$c['name'];
        } elseif ($c['extends'] !== $TESTCASE) {
            $special['inherit_from_test_class'][] = $f['path'].': '.$c['name'].' extends '.$c['extends'];
        }
        if ($c['abstract']) {
            $special['abstract'][] = $f['path'].': '.$c['name'];
        }
        if ($c['implements']) {
            $G['implements']++;
            foreach ($c['implements'] as $i) {
                $special['implements'][$i] = ($special['implements'][$i] ?? 0) + 1;
            }
        }
        if ($c['class_docblock']) {
            $special['class_docblocks']++;
        }
        foreach ($c['class_attrs'] as $a) {
            $short = substr(strrchr('\\'.$a, '\\'), 1);
            $G['attrs']['class #['.$short.']'] = ($G['attrs']['class #['.$short.']'] ?? 0) + 1;
            $special['class_attrs'][$a] = ($special['class_attrs'][$a] ?? 0) + 1;
        }
        if ($c['class_docblock'] && preg_match_all('/@(group|covers\w*|coversDefaultClass|requires|runTestsInSeparateProcesses|backupGlobals)\b/', $c['class_docblock'], $mm)) {
            foreach ($mm[1] as $t) {
                $G['attrs']['class @'.$t] = ($G['attrs']['class @'.$t] ?? 0) + 1;
            }
        }
        foreach ($c['traits'] as $t) {
            $G['traits'][$t] = ($G['traits'][$t] ?? 0) + 1;
        }
        $fileIsTest = true;
        $G['consts'] += count($c['constants']);
        foreach ($c['constants'] as $k) {
            $constNs[$f['namespace'].'|'.$k['name']][] = $f['path'];
        }
        $G['props'] += count($c['properties']);
        foreach ($c['properties'] as $p) {
            if ($p['static']) {
                $special['static_props'][] = $f['path'].': '.$p['visibility'].' static $'.$p['name'];
            }
            $propDecl[$p['name']][] = [$f['path'], $c['name'], $p['visibility'], $p['static']];
        }
        $providerNames = [];
        foreach ($c['methods'] as $m) {
            foreach ($m['data_providers'] as $dp) {
                $providerNames[$dp] = true;
            }
        }
        foreach ($c['methods'] as $m) {
            $lname = strtolower($m['name']);
            foreach ($m['attrs'] as $a) {
                $short = substr(strrchr('\\'.$a, '\\'), 1);
                if ($short !== 'Test' && $short !== 'DataProvider') {
                    $G['attrs']['#['.$short.']'] = ($G['attrs']['#['.$short.']'] ?? 0) + 1;
                }
                $special['method_attrs'][$a] = ($special['method_attrs'][$a] ?? 0) + 1;
                if (in_array($short, ['RunInSeparateProcess', 'PreserveGlobalState', 'BackupGlobals', 'BackupStaticProperties'], true)) {
                    $special['separate_process'][] = $f['path'].': '.$m['name'].' #['.$short.']';
                }
            }
            foreach ($m['annotations'] as $an) {
                if (in_array($an['tag'], ['group', 'test', 'dataProvider', 'depends', 'covers', 'runInSeparateProcess', 'preserveGlobalState', 'requires', 'doesNotPerformAssertions', 'testWith', 'ticket'], true)) {
                    $G['attrs']['@'.$an['tag']] = ($G['attrs']['@'.$an['tag']] ?? 0) + 1;
                }
            }
            foreach ($m['msg_asserts'] as $ma) {
                $G['msg']++;
                if ($ma['contains_family']) {
                    $G['msg_contains']++;
                }
                $msgList[] = [$f['path'], $ma['line'], $ma['method'], $ma['contains_family']];
            }
            if ($m['depends']) {
                $special['depends'][] = $f['path'].': '.$m['name'].' depends on '.implode(',', $m['depends']);
            }
            if (in_array($lname, $lifecycle, true)) {
                if ($lname === 'setup') {
                    $G['setup']++;
                    if (! in_array('setUp', $m['self_method_calls'], true)) {
                        // parent::setUp is a StaticCall on parent, not captured; check separately below
                    }
                } elseif ($lname === 'teardown') {
                    $G['teardown']++;
                } else {
                    $special['before_after_class'][] = $f['path'].': '.$m['name'];
                }

                continue;
            }
            if (isset($providerNames[$m['name']])) {
                $G['providers']++;
                if (! $m['static']) {
                    $special['nonstatic_providers'][] = $f['path'].': '.$m['name'];
                }
                if ($m['uses_this']) {
                    $special['provider_uses_this'][] = $f['path'].': '.$m['name'];
                }

                continue;
            }
            if (isTestMethod($m)) {
                $G['tests']++;
                if (str_starts_with(strtolower($m['name']), 'test')) {
                    $special['test_methods_prefix']++;
                } else {
                    $special['test_methods_non_test_prefix']++;
                }
                if (str_contains($m['name'], '_')) {
                    $special['test_snake']++;
                } else {
                    $special['test_camel']++;
                }
                if ($m['docblock']) {
                    $special['per_test_docblocks']++;
                }
                foreach ($m['data_providers'] as $_) {
                    $G['provider_uses']++;
                }

                continue;
            }
            // helper
            if ($m['visibility'] === 'public') {
                $G['pub_helpers']++;
            } else {
                $G['priv_helpers']++;
            }
            $G['helper_names'][$m['name']] = $f['path'];
            $helperFiles[$m['name']][$f['path']] = true;
            $helperNs[$f['namespace'].'|'.$m['name']][] = $f['path'];
            if ($m['uses_this']) {
                $G['helpers_this']++;
                $special['helpers_using_this']++;
            }
            if ($m['static']) {
                $special['helpers_static']++;
            }
            if ($m['inplace_mutations']) {
                $G['mutating_helpers']++;
                $mutatingHelpers[] = [$f['path'], $m['name'], array_values(array_unique($m['inplace_mutations']))];
            }
        }
    }
    if ($fileIsTest) {
        $G['test_files']++;
    }
    unset($G);
}

// shared helpers
$sharedNames = array_filter($helperFiles, fn ($fs) => count($fs) > 1);
foreach ($groups as $g => &$G) {
    foreach ($G['helper_names'] as $n => $_) {
        if (isset($sharedNames[$n])) {
            $G['shared_helpers']++;
        }
    }
}
unset($G);

// Support / Concerns traits & their properties
$supportProps = [];
foreach ($files as $f) {
    if (str_starts_with($f['path'], 'Support/') || $f['path'] === 'TestCase.php' || str_starts_with($f['path'], 'Concerns/')) {
        foreach ($f['classes'] as $c) {
            foreach ($c['properties'] as $p) {
                $supportProps[] = $f['path'].': '.$c['kind'].' '.$c['name'].' '.$p['visibility'].($p['static'] ? ' static' : '').' $'.$p['name'];
            }
        }
    }
}

ksort($groups);
file_put_contents($outDir.'/summary.json', json_encode([
    'groups' => $groups,
    'special' => $special,
    'shared' => array_map(fn ($fs) => array_keys($fs), $sharedNames),
    'helperNsCollisions' => array_filter($helperNs, fn ($fs) => count($fs) > 1),
    'constNsCollisions' => array_filter($constNs, fn ($fs) => count($fs) > 1),
    'props' => $propDecl,
    'msgList' => $msgList,
    'issueList' => $issueList,
    'mutatingHelpers' => $mutatingHelpers,
    'supportProps' => $supportProps,
    'topLevel' => array_map(fn ($f) => [$f['path'], array_map(fn ($c) => $c['name'], $f['classes'])], $topLevel),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo "ok\n";
