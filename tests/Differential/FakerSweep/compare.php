<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

$o = getopt('', ['dir:', 'workers:', 'seeds:', 'plant']);
$dir = (string) $o['dir'];
$workers = (int) $o['workers'];
$plant = isset($o['plant']);
$seeds = $o['seeds'] ?? json_decode((string) file_get_contents($dir.'/base.0.gz.complete.json'), true, flags: JSON_THROW_ON_ERROR)['seeds'];
$guard = proc_open([PHP_BINARY, __DIR__.'/identical.php', '--dir='.$dir, '--workers='.$workers, '--seeds='.$seeds, '--check-capture'], [], $pipes);
if (!is_resource($guard) || proc_close($guard) !== 0) {
    throw new RuntimeException('Faker capture integrity checks failed before classification.');
}
$baselineFakers = json_decode((string) file_get_contents($dir.'/faker-classes.json'), true, flags: JSON_THROW_ON_ERROR);
$combos = require __DIR__.'/combos.php';

$counts = [];          // [ci][class] => n
$violations = [];      // list of strings (first 30 kept)
$nViolations = 0;
$fixRefusals = [];     // [ci] => [message => n]
$fixValues = [];       // [ci] => n
$trees = [];
$planted = false;
$lines = 0;

for ($w = 0; $w < $workers; $w++) {
    $b = gzopen("{$dir}/base.{$w}.gz", 'rb');
    $f = gzopen("{$dir}/fix.{$w}.gz", 'rb');
    $hb = explode("\t", rtrim((string) gzgets($b), "\n"));
    $hf = explode("\t", rtrim((string) gzgets($f), "\n"));
    $trees['base'][$hb[1]] = true;
    $trees['fix'][$hf[1]] = true;
    while (($lb = gzgets($b)) !== false) {
        $lf = gzgets($f);
        if ($lf === false) {
            fwrite(STDERR, "fix arm shorter than base in worker {$w}\n");
            exit(3);
        }
        $lines++;
        $pb = explode("\t", rtrim($lb, "\n"), 5);
        $pf = explode("\t", rtrim($lf, "\n"), 5);
        if ($pb[0] !== $pf[0] || $pb[1] !== $pf[1]) {
            fwrite(STDERR, "misaligned: {$pb[0]}/{$pb[1]} vs {$pf[0]}/{$pf[1]}\n");
            exit(3);
        }
        $ci = (int) $pb[0];
        if ($plant && ! $planted && $pf[2] === 'V' && $pf[4] === 'ok' && $pf[3] === $pb[3]) {
            $pf[3] = substr($pf[3], 0, -1).(((int) substr($pf[3], -1) + 1) % 10);
            $planted = true;
        }
        if ($pf[2] === 'E') {
            $fixRefusals[$ci][$pf[3].': '.$pf[4]] = ($fixRefusals[$ci][$pf[3].': '.$pf[4]] ?? 0) + 1;
        } else {
            $fixValues[$ci] = ($fixValues[$ci] ?? 0) + 1;
        }

        $class = null;
        if ($pb[2] === 'V' && $pf[2] === 'V' && $pb[3] === $pf[3]) {
            $class = $pb[4] === $pf[4] ? 'same' : 'VIOLATION';   // same value: the checks must agree too
        } elseif ($pb[2] === 'E' && $pf[2] === 'E') {
            $class = $pf[3] === InvalidArgumentException::class ? ($pb[3].$pb[4] === $pf[3].$pf[4] ? 'same' : 'throw->IAE') : 'VIOLATION';
        } elseif ($pb[2] === 'E' && $pf[2] === 'V') {
            $class = $pf[4] === 'ok' ? 'throw->valid' : 'VIOLATION';
        } elseif ($pb[2] === 'V' && $pb[4] !== 'ok') {      // base value failed the independent check
            $class = $pf[2] === 'E'
                ? ($pf[3] === InvalidArgumentException::class ? 'garbage->IAE' : 'VIOLATION')
                : ($pf[4] === 'ok' ? 'garbage->valid' : 'VIOLATION');
        } else {
            $class = 'VIOLATION';                             // a passing base value changed or became a refusal
        }
        if ($pf[2] === 'V' && $pf[4] !== 'ok') {
            $class = 'VIOLATION';
        }
        $counts[$ci][$class] = ($counts[$ci][$class] ?? 0) + 1;
        if ($class === 'VIOLATION') {
            $nViolations++;
            if (count($violations) < 30) {
                $violations[] = "{$combos[$ci][0]} seed {$pb[1]}: base ".implode(' ', array_slice($pb, 2)).' | fix '.implode(' ', array_slice($pf, 2));
            }
        }
    }
    if (gzgets($f) !== false) {
        throw new RuntimeException('The candidate produced extra observations.');
    }
    gzclose($b);
    gzclose($f);
}

// A combo whose fix arm refuses some seeds and not others has a seed-dependent refusal.
$seedDependent = [];
foreach ($fixRefusals as $ci => $messages) {
    if (($fixValues[$ci] ?? 0) > 0 || count($messages) > 1) {
        $seedDependent[] = $combos[$ci][0].' ('.($fixValues[$ci] ?? 0).' values, '.count($messages).' distinct refusals)';
    }
}

// Guard 1: the arms ran different trees.
$baseTree = array_keys($trees['base']);
$fixTree = array_keys($trees['fix']);
printf("guard 1 (distinct trees): base=%s\n                          fix =%s\n", implode(',', $baseTree), implode(',', $fixTree));
if (count($baseTree) !== 1 || count($fixTree) !== 1 || $baseTree[0] === $fixTree[0]) {
    fwrite(STDERR, "GUARD 1 FAILED: both arms ran the same Support\\Fake (same path)\n");
    exit(4);
}
if ($plant && ! $planted) {
    throw new RuntimeException('No unchanged passing value was available for the discrimination control.');
}

$total = [];
printf("\n%-48s %9s %12s %10s %12s %14s %9s\n", 'combo', 'same', 'throw->valid', 'throw->IAE', 'garbage->IAE', 'garbage->valid', 'VIOLATION');
foreach ($combos as $ci => [$label]) {
    $c = $counts[$ci] ?? [];
    foreach ($c as $k => $n) {
        $total[$k] = ($total[$k] ?? 0) + $n;
    }
    printf("%-48s %9d %12d %10d %12d %14d %9d\n", $label, $c['same'] ?? 0, $c['throw->valid'] ?? 0, $c['throw->IAE'] ?? 0, $c['garbage->IAE'] ?? 0, $c['garbage->valid'] ?? 0, $c['VIOLATION'] ?? 0);
}
printf("%-48s %9d %12d %10d %12d %14d %9d\n", 'TOTAL ('.$lines.' inputs)', $total['same'] ?? 0, $total['throw->valid'] ?? 0, $total['throw->IAE'] ?? 0, $total['garbage->IAE'] ?? 0, $total['garbage->valid'] ?? 0, $total['VIOLATION'] ?? 0);

echo "\nfix refusals per refusing combo (distinct messages; 1 = decided before generation):\n";
foreach ($fixRefusals as $ci => $messages) {
    printf("  %-48s %d distinct, %s\n", $combos[$ci][0], count($messages), substr((string) array_key_first($messages), 0, 160));
}
echo "\nseed-dependent refusals: ", $seedDependent === [] ? "none\n" : "\n  ".implode("\n  ", $seedDependent)."\n";
echo "violations: {$nViolations}", $plant ? ' (planted: '.($planted ? 'yes' : 'NO').')' : '', "\n";
foreach ($violations as $v) {
    echo "  {$v}\n";
}
exit($nViolations === 0 && $seedDependent === [] ? 0 : 1);
