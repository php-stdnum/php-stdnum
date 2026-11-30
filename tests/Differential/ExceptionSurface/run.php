<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * The exception surface: what every throwing entry point of every registered type
 * puts in its exception — the class, the reason, `$value` and the message — for the
 * representative invalid inputs of {@see \Stdnum\Tests\Contract\InvalidInputs}
 * (and, with --corpus, a strided slice of the differential corpus as well), in a
 * revision and in the working tree, compared field by field.
 *
 * It answers the question a message change raises: did anything ELSE move? A
 * change of the messages is counted, and each new message is checked for a part of
 * its input; a change of the verdict, the class, the reason or `$value` is listed.
 *
 * Built on the differential's arms and guards (tests/Differential/Runner.php): the
 * two arms are distinct trees (guard 1), each executes its own library (guard 2),
 * the probe sees a change of the library (guard 3: the CNP length mutation in the
 * base arm moves observations and reverts clean), and the comparator reports a
 * change in each field it compares (guard 4: one change of each kind is planted
 * in a copy of the head's observations and must be reported). A result is printed
 * only after all four.
 *
 * usage: php tests/Differential/ExceptionSurface/run.php (--base=<rev> | --base-tree=PATH --head-tree=PATH) [--corpus=<file>]
 *            [--slice=N] [--work=<dir>] [--out=<file>]
 *
 *   --corpus  also feed every type a strided slice of this JSON array of inputs
 *             (inputs over 128 bytes are left out)
 *   --slice   the size of that slice (default 2000)
 *   --out     write every observation whose verdict, class, reason or $value
 *             changed, the base line prefixed `-` and the head line `+`
 *
 * Exit 0: nothing but messages changed and no new message holds a part of its
 * input. Exit 1: something else changed, or a message leaks (the report says what).
 * Exit 2: a guard refused.
 */

use Stdnum\Tests\Contract\InvalidInputs;
use Stdnum\Tests\Differential\Arm;
use Stdnum\Tests\Differential\Runner;

$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';

$opts = getopt('', ['base:', 'base-tree:', 'head-tree:', 'corpus::', 'slice::', 'work::', 'out::']);
$physical = isset($opts['base-tree'], $opts['head-tree']);
if ($physical === isset($opts['base']) || isset($opts['base-tree']) !== isset($opts['head-tree'])) {
    fwrite(STDERR, "usage: php tests/Differential/ExceptionSurface/run.php (--base=<rev> | --base-tree=PATH --head-tree=PATH) [--corpus=<file>] [--slice=N] [--work=<dir>] [--out=<file>]\n");
    exit(2);
}
$base = (string) ($opts['base'] ?? '');
$work = is_string($opts['work'] ?? null) && $opts['work'] !== '' ? rtrim((string) $opts['work'], '/') : sys_get_temp_dir().'/stdnum-exception-surface-'.getmypid();
$worktree = $work.'/base';

$git = static function (array $args) use ($root): string {
    $proc = proc_open(array_merge(['git', '-C', $root], $args), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($proc)) {
        throw new RuntimeException('could not run git');
    }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($proc) !== 0) {
        throw new RuntimeException('git '.implode(' ', $args).' failed: '.trim($err));
    }

    return trim($out);
};

// The population: built once, here, from the head's tests, and fed to both arms.
if ($physical) {
    $baseArm = new Arm($opts['base-tree'], 'baseline');
    $headArm = new Arm($opts['head-tree'], 'candidate');
    if (file_exists($baseArm->root.'/.git') || $baseArm->root === $headArm->root
        || str_starts_with($baseArm->root, $headArm->root.'/') || str_starts_with($headArm->root, $baseArm->root.'/')) {
        throw new RuntimeException('Physical comparison requires distinct trees and a disposable baseline source.');
    }
    $read = static fn (Arm $arm): array => json_decode(
        Arm::runPhp($arm->bootstrapCode()."\n"
        .'require $armRoot."/tests/Contract/InvalidInputs.php";'
        .'echo json_encode([\Stdnum\Tests\Contract\InvalidInputs::all(),\Stdnum\Tests\Contract\InvalidInputs::throwingEntryPoints()], JSON_THROW_ON_ERROR);'),
        true,
        flags: JSON_THROW_ON_ERROR
    );
    [$inputs, $entryPoints] = $read($baseArm);
    [$currentInputs, $currentMethods] = $read($headArm);
    if (array_values(array_filter($currentMethods, static fn (array $method): bool => isset($inputs[$method[0]]))) !== $entryPoints) {
        throw new RuntimeException('The historical throwing entry points changed.');
    }
    foreach ($inputs as $class => $values) {
        $inputs[$class] = array_values(array_unique([...$values, ...$currentInputs[$class]], SORT_STRING));
    }
} else {
    $entryPoints = InvalidInputs::throwingEntryPoints();
    $inputs = InvalidInputs::all();
}
if (is_string($opts['corpus'] ?? null) && $opts['corpus'] !== '') {
    /** @var list<string> $corpus */
    $corpus = json_decode((string) file_get_contents((string) $opts['corpus']), true, 512, JSON_THROW_ON_ERROR);
    $corpus = array_values(array_filter($corpus, static fn (string $v): bool => strlen($v) <= InvalidInputs::MAX_LENGTH));
    $size = isset($opts['slice']) && $opts['slice'] !== '' ? (int) $opts['slice'] : 2000;
    $stride = max(1, intdiv(count($corpus), max(1, $size)));
    $slice = [];
    for ($i = 0; $i < count($corpus); $i += $stride) {
        $slice[] = $corpus[$i];
    }
    foreach ($inputs as $class => $list) {
        $inputs[$class] = array_values(array_unique([...$list, ...$slice]));
    }
}
$inputFile = tempnam(sys_get_temp_dir(), 'stdnum-surface-inputs-');
file_put_contents($inputFile, json_encode(['inputs' => $inputs, 'entryPoints' => $entryPoints, 'now' => InvalidInputs::NOW]));

$observe = static function (Arm $arm) use ($inputFile): string {
    $code = 'set_error_handler(static function (int $level, string $message, string $file, int $line): never { throw new ErrorException($message, 0, $level, $file, $line); });'."\n"
        .$arm->bootstrapCode()."\n"
        .'require '.var_export(__DIR__.'/probe.php', true).";\n"
        .'$in = json_decode((string) file_get_contents('.var_export($inputFile, true).'), true);'."\n"
        .'$out = fopen("php://stdout", "w");'."\n"
        .'stdnum_exception_surface($in["inputs"], $in["entryPoints"], $in["now"], $out);'."\n";

    return Arm::runPhp($code);
};

/** @return list<array<int, string>> */
$parse = static fn (string $surface): array => array_map(
    static fn (string $line): array => explode("\t", $line),
    array_values(array_filter(explode("\n", $surface), static fn (string $l): bool => $l !== '')),
);

/**
 * Field-by-field comparison. Returns the counts per type and the changed lines.
 *
 * @param  list<array<int, string>>  $a
 * @param  list<array<int, string>>  $b
 * @return array{0: array<string, array<string, int>>, 1: list<string>, 2: list<string>}
 */
$compare = static function (array $a, array $b): array {
    if (count($a) !== count($b)) {
        throw new RuntimeException(sprintf('the arms produced %d and %d observations — they are not comparable', count($a), count($b)));
    }
    $counts = [];
    $changed = [];
    $leaks = [];
    foreach ($a as $i => $x) {
        $y = $b[$i];
        if ([$x[0], $x[1], $x[2]] !== [$y[0], $y[1], $y[2]]) {
            throw new RuntimeException("observation {$i} is misaligned: {$x[0]}::{$x[1]} vs {$y[0]}::{$y[1]}");
        }
        $c = &$counts[$x[0]];
        $c['observations'] = ($c['observations'] ?? 0) + 1;
        $input = rawurldecode($x[2]);
        foreach (['base' => $x, 'head' => $y] as $side => $obs) {
            if ($obs[3] === 'E') {
                $c[$side.' rejected'] = ($c[$side.' rejected'] ?? 0) + 1;
                if (InvalidInputs::leak(rawurldecode($obs[7]), $input) !== null) {
                    $c[$side.' message leaks'] = ($c[$side.' message leaks'] ?? 0) + 1;
                    if ($side === 'head') {
                        $leaks[] = implode("\t", $obs);
                    }
                }
            }
        }
        $kinds = [];
        if ($x[3] !== $y[3]) {
            $kinds[] = 'verdict';
        } elseif ($x[3] === 'E') {
            foreach ([4 => 'class', 5 => 'reason', 6 => 'value'] as $f => $name) {
                if ($x[$f] !== $y[$f]) {
                    $kinds[] = $name;
                }
            }
            if ($x[7] !== $y[7]) {
                $c['message changes'] = ($c['message changes'] ?? 0) + 1;
            }
        } elseif ($x !== $y) {
            $kinds[] = 'other';
        }
        foreach ($kinds as $kind) {
            $c[$kind.' changes'] = ($c[$kind.' changes'] ?? 0) + 1;
        }
        if ($kinds !== []) {
            $changed[] = '-'.implode("\t", $x)."\n+".implode("\t", $y);
        }
        unset($c);
    }

    return [$counts, $changed, $leaks];
};

$cleanup = static function () use ($git, $worktree, $physical): void {
    if ($physical) {
        return;
    }
    if (is_dir($worktree)) {
        try {
            $git(['worktree', 'remove', '--force', $worktree]);
        } catch (Throwable) {
        }
    }
    try {
        $git(['worktree', 'prune']);
    } catch (Throwable) {
    }
};

$exit = 0;
try {
    $resolved = 'physical';
    if (! $physical) {
        $cleanup();
        @mkdir($work, 0o777, true);
        $resolved = $git(['rev-parse', '--short', $base]);
        $git(['worktree', 'add', '-q', '--detach', $worktree, $base]);
        $baseArm = new Arm($worktree, 'base@'.$resolved);
        $headArm = new Arm($root, 'head');
    }

    $total = array_sum(array_map(static fn (array $l): int => count($l), $inputs));
    printf("exception surface: base=%s head=HEAD types=%d entry points=%d inputs=%d\n", $resolved, count($inputs), count($entryPoints), $total);

    // GUARD 1 and 2.
    if ($baseArm->root === $headArm->root) {
        throw new RuntimeException('both arms resolve to the same path; there is nothing to compare');
    }
    printf("  guard 1 — distinct trees: %s != %s\n", $baseArm->root, $headArm->root);
    foreach ([$baseArm, $headArm] as $arm) {
        printf("  guard 2 — %s executes its own tree: Registry from %s\n", $arm->label, $arm->verifyResolvesOwnTree());
    }

    // GUARD 3 — the probe sees a change of the library.
    $clean = $observe($baseArm);
    $probe = Runner::PROBE_MUTATION;
    $path = $baseArm->root.'/'.$probe['file'];
    $original = (string) file_get_contents($path);
    if (substr_count($original, $probe['from']) !== 1) {
        throw new RuntimeException("the guard-3 anchor does not occur exactly once in {$probe['file']}");
    }
    $fault = str_replace($probe['from'], $probe['to'], $original);
    try {
        if ($fault === $original || file_put_contents($path, $fault) !== strlen($fault) || file_get_contents($path) !== $fault) {
            throw new RuntimeException('The exception guard source fault did not apply exactly.');
        }
        $mutated = $observe($baseArm);
    } finally {
        if (file_put_contents($path, $original) !== strlen($original) || file_get_contents($path) !== $original) {
            throw new RuntimeException('The exception guard source did not restore exactly.');
        }
    }
    $moved = Runner::countDifferences($clean, $mutated);
    if ($moved === 0) {
        throw new RuntimeException('the probe saw nothing of the guard-3 mutation; it cannot see a change, so it cannot report one');
    }
    if (Runner::countDifferences($clean, $observe($baseArm)) !== 0) {
        throw new RuntimeException('the guard-3 mutation did not revert cleanly; the base arm is dirty');
    }
    printf("  guard 3 — the probe sees a change: %s (%s -> %s) moved %d observation(s), and reverted clean\n", $probe['file'], $probe['from'], $probe['to'], $moved);

    $a = $parse($clean);
    $b = $parse($observe($headArm));
    $expectedRows = array_sum(array_map(static fn (array $point): int => count($inputs[$point[0]]), $entryPoints));
    if ($expectedRows < 1 || count($a) !== $expectedRows || count($b) !== $expectedRows) {
        throw new RuntimeException('The expected exception observation population did not complete.');
    }
    foreach ([$a, $b] as $surface) {
        foreach ($surface as $row) {
            if (! ((count($row) === 4 && $row[3] === 'V') || (count($row) === 8 && $row[3] === 'E'))) {
                throw new RuntimeException('A throwing entry point produced an unexpected error or malformed observation.');
            }
        }
    }

    // GUARD 4 — the comparator reports each kind of change. Planted in a copy of the
    // head's observations: a `$value`, a reason, a class and a verdict on the first
    // four rejected observations, and a message naming its input on the first rejected
    // observation whose message does not already name it.
    [$realCounts, , $realLeaks] = $compare($a, $b);
    $realTotals = [];
    foreach ($realCounts as $c) {
        foreach ($c as $k => $v) {
            $realTotals[$k] = ($realTotals[$k] ?? 0) + $v;
        }
    }
    $planted = $b;
    $kinds = ['value', 'reason', 'class', 'verdict'];
    $leakPlanted = false;
    foreach ($planted as $i => $obs) {
        if ($obs[3] !== 'E' || $a[$i][3] !== 'E') {
            continue;
        }
        if ($kinds !== []) {
            match (array_shift($kinds)) {
                'value' => $planted[$i][6] = rawurlencode('planted'.rawurldecode($obs[6])),
                'reason' => $planted[$i][5] = 'planted_reason',
                'class' => $planted[$i][4] = 'Planted\\Exception',
                'verdict' => $planted[$i] = [$obs[0], $obs[1], $obs[2], 'V'],
            };

            continue;
        }
        $input = rawurldecode($obs[2]);
        if (! $leakPlanted && strlen(trim($input)) >= 6 && InvalidInputs::leak(rawurldecode($obs[7]), $input) === null) {
            $planted[$i][7] = rawurlencode('planted '.$input);
            $leakPlanted = implode("\t", $planted[$i]);
        }
    }
    [$plantCounts, , $plantLeaks] = $compare($a, $planted);
    $plantTotals = [];
    foreach ($plantCounts as $c) {
        foreach ($c as $k => $v) {
            $plantTotals[$k] = ($plantTotals[$k] ?? 0) + $v;
        }
    }
    foreach (['value', 'reason', 'class', 'verdict'] as $kind) {
        if (($plantTotals[$kind.' changes'] ?? 0) !== ($realTotals[$kind.' changes'] ?? 0) + 1) {
            throw new RuntimeException("the comparator did not report a planted {$kind} change");
        }
    }
    if ($leakPlanted !== false && ! in_array($leakPlanted, $plantLeaks, true)) {
        throw new RuntimeException('the comparator did not report a planted message that names its input');
    }
    printf(
        "  guard 4 — the comparator reports a planted value, reason, class and verdict change%s\n\n",
        $leakPlanted !== false ? ', and a planted message naming its input' : sprintf(' (no message to plant a leak in: all %d head messages already name their input)', count($realLeaks)),
    );

    [$counts, $changed, $leaks] = $compare($a, $b);
    $columns = ['observations', 'base rejected', 'head rejected', 'verdict changes', 'class changes', 'reason changes', 'value changes', 'message changes', 'base message leaks', 'head message leaks'];
    $labels = ['obs', 'base-rej', 'head-rej', 'verdict', 'class', 'reason', 'value', 'message', 'base-leak', 'head-leak'];
    printf("%-38s %s\n", 'TYPE', implode(' ', array_map(static fn (string $l): string => sprintf('%9s', $l), $labels)));
    $totals = [];
    ksort($counts);
    foreach ($counts as $class => $c) {
        printf("%-38s %s\n", $class, implode(' ', array_map(static fn (string $k): string => sprintf('%9d', $c[$k] ?? 0), $columns)));
        foreach ($columns as $k) {
            $totals[$k] = ($totals[$k] ?? 0) + ($c[$k] ?? 0);
        }
    }
    printf("%-38s %s\n", 'TOTAL', implode(' ', array_map(static fn (string $k): string => sprintf('%9d', $totals[$k] ?? 0), $columns)));
    echo '  columns: observations; rejected in base and head; changes of the verdict, the class, the reason, $value and the message; messages that name their input in base and head'."\n";

    $out = is_string($opts['out'] ?? null) && $opts['out'] !== '' ? (string) $opts['out'] : null;
    if ($out !== null) {
        file_put_contents($out, implode("\n", $changed).($changed === [] ? '' : "\n"));
    }
    foreach (array_slice($changed, 0, 10) as $line) {
        echo '  '.str_replace("\n", "\n  ", $line)."\n";
    }
    foreach (array_slice($leaks, 0, 10) as $line) {
        echo "  LEAK {$line}\n";
    }
    $exit = ($changed === [] && $leaks === []) ? 0 : 1;
} catch (Throwable $e) {
    fwrite(STDERR, "\nEXCEPTION SURFACE REFUSED: ".$e->getMessage()."\n");
    $exit = 2;
} finally {
    $cleanup();
    @unlink($inputFile);
}

exit($exit);
