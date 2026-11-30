<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * Whether two faker sweeps (run.sh) produced the same thing: every option combination
 * of combos.php, for every seed, the same value and the same independent check in
 * both arms — or the same exception class and message.
 *
 * compare.php classifies the differences a change of the fakers is MEANT to make;
 * this answers the other question, for a change that must not move them at all.
 * Two guards, before any count is read: the arms ran from different trees (their
 * Support\Fake was loaded from different paths — the file itself may well be
 * byte-identical), and the comparison reports a change: one value of the head arm
 * is altered in memory and must be counted.
 *
 * usage: php identical.php --dir=OUT_DIR --workers=N --seeds=2000
 * Exit 0: every line identical. Exit 1: some differ (listed). Exit 4: a guard refused.
 */

$o = getopt('', ['dir:', 'workers:', 'seeds:', 'check-capture']);
$dir = (string) ($o['dir'] ?? '');
$workers = filter_var($o['workers'] ?? null, FILTER_VALIDATE_INT);
$seeds = filter_var($o['seeds'] ?? null, FILTER_VALIDATE_INT);
if (! is_dir($dir) || $workers === false || $seeds === false || $workers < 1 || $seeds < $workers) {
    throw new RuntimeException('Provide a capture directory, positive workers and explicit requested --seeds=N.');
}
$baselineFakers = json_decode((string) file_get_contents($dir.'/faker-classes.json'), true, flags: JSON_THROW_ON_ERROR);
$combos = require __DIR__.'/combos.php';

$compare = static function (bool $plant) use ($dir, $workers, $seeds, $combos, $baselineFakers): array {
    $lines = 0;
    $differenceCount = 0;
    $examples = [];
    $kinds = [];
    $trees = ['base' => [], 'fix' => []];
    $planted = false;
    for ($w = 0; $w < $workers; $w++) {
        $firstSeed = intdiv($seeds * $w, $workers);
        $lastSeed = intdiv($seeds * ($w + 1), $workers);
        $expectedRows = ($lastSeed - $firstSeed) * count($combos);
        $receipts = [];
        foreach (['base', 'fix'] as $arm) {
            $receipt = json_decode((string) file_get_contents("{$dir}/{$arm}.{$w}.gz.complete.json"), true, flags: JSON_THROW_ON_ERROR);
            if (($receipt['seeds'] ?? null) !== $seeds || ($receipt['workers'] ?? null) !== $workers
                || ($receipt['worker'] ?? null) !== $w || ($receipt['first_seed'] ?? null) !== $firstSeed
                || ($receipt['last_seed_exclusive'] ?? null) !== $lastSeed) {
                throw new RuntimeException('The Faker worker does not cover its requested seed partition.');
            }
            if ($receipt['role'] !== $arm || array_diff($baselineFakers, $receipt['registered_fakers']) !== []
                || ($arm === 'base' && $receipt['registered_fakers'] !== $baselineFakers)
                || array_keys($receipt['classes']) !== $baselineFakers || $receipt['worker'] !== $w || $receipt['workers'] !== $workers
                || $receipt['observations'] <= 0 || $receipt['observations'] !== $receipt['expected']
                || $receipt['expected'] !== $expectedRows) {
                throw new RuntimeException('The Faker worker has no complete exact-population receipt.');
            }
            $receipts[$arm] = $receipt;
        }
        if (array_keys($receipts['base']['classes']) !== array_keys($receipts['fix']['classes'])
            || $receipts['base']['first_seed'] !== $receipts['fix']['first_seed']
            || $receipts['base']['last_seed_exclusive'] !== $receipts['fix']['last_seed_exclusive']) {
            throw new RuntimeException('The Faker workers compared different populations.');
        }
        foreach ($receipts['base']['classes'] as $class => $path) {
            if ($path === $receipts['fix']['classes'][$class]) {
                throw new RuntimeException('A Faker worker loaded the other arm\'s source.');
            }
        }
        $b = gzopen("{$dir}/base.{$w}.gz", 'rb');
        $f = gzopen("{$dir}/fix.{$w}.gz", 'rb');
        $trees['base'][rtrim((string) gzgets($b), "\n")] = true;
        $trees['fix'][rtrim((string) gzgets($f), "\n")] = true;
        $workerLines = 0;
        $keys = [];
        while (($lb = gzgets($b)) !== false) {
            $lf = gzgets($f);
            if ($lf === false) {
                fwrite(STDERR, "fix arm shorter than base in worker {$w}\n");
                exit(4);
            }
            $baseParts = explode("\t", rtrim($lb, "\n"), 5);
            $headParts = explode("\t", rtrim($lf, "\n"), 5);
            $baseKey = array_slice($baseParts, 0, 2);
            $headKey = array_slice($headParts, 0, 2);
            $key = implode(':', $baseKey);
            if (count($baseParts) !== 5 || count($headParts) !== 5
                || ! ctype_digit($baseParts[0]) || ! ctype_digit($baseParts[1])
                || (string) (int) $baseParts[0] !== $baseParts[0] || (string) (int) $baseParts[1] !== $baseParts[1]
                || (int) $baseParts[0] >= count($combos) || (int) $baseParts[1] < $firstSeed || (int) $baseParts[1] >= $lastSeed
                || !str_ends_with($lb, "\n") || !str_ends_with($lf, "\n") || $baseKey !== $headKey || isset($keys[$key])) {
                throw new RuntimeException('A Faker observation was truncated, duplicated or lost alignment.');
            }
            $keys[$key] = true;
            $workerLines++;
            if ($plant && ! $planted && $lb === $lf && str_contains($lf, "\tV\t")) {
                $parts = explode("\t", $lf);
                $parts[3] .= 'X';
                $lf = implode("\t", $parts);
                $planted = true;
            }
            $lines++;
            $kinds[$baseParts[2]] = ($kinds[$baseParts[2]] ?? 0) + 1;
            if ($lb !== $lf) {
                $differenceCount++;
                if (count($examples) >= 30) {
                    continue;
                }
                $pb = explode("\t", rtrim($lb, "\n"));
                $examples[] = sprintf('%s seed %s: base %s | fix %s', $combos[(int) $pb[0]][0] ?? $pb[0], $pb[1] ?? '?', implode(' ', array_slice($pb, 2)), implode(' ', array_slice(explode("\t", rtrim($lf, "\n")), 2)));
            }
        }
        // Every key is unique and inside this worker's exact profile/seed
        // rectangle. Its full cardinality therefore proves no hole or overlap.
        if ($workerLines !== $expectedRows || $workerLines !== $receipts['base']['expected'] || $workerLines !== $receipts['fix']['expected']) {
            throw new RuntimeException('A Faker worker produced an incomplete observation population.');
        }
        if (gzgets($f) !== false) {
            fwrite(STDERR, "fix arm longer than base in worker {$w}\n");
            exit(4);
        }
        gzclose($b);
        gzclose($f);
    }

    if ($lines !== $seeds * count($combos)) {
        throw new RuntimeException('The complete requested Faker seed population is absent.');
    }

    return [$lines, $differenceCount, $kinds, $trees, $planted, $examples];
};

[$lines, $differenceCount, $kinds, $trees, , $examples] = $compare(false);

// GUARD 1 — different trees: Support\Fake was loaded from different paths.
$path = static fn (string $header): string => explode("\t", $header)[1] ?? '';
$basePaths = array_unique(array_map($path, array_keys($trees['base'])));
$fixPaths = array_unique(array_map($path, array_keys($trees['fix'])));
printf("guard 1 (distinct trees): base=%s\n                          fix =%s\n", implode(',', $basePaths), implode(',', $fixPaths));
if (count($basePaths) !== 1 || count($fixPaths) !== 1 || $basePaths[0] === $fixPaths[0]) {
    fwrite(STDERR, "GUARD 1 FAILED: both arms loaded Support\\Fake from the same path\n");
    exit(4);
}

// GUARD 2 — the comparison counts a change: one planted value must be reported.
[, $plantedDiffer, , , $planted] = $compare(true);
printf("guard 2 (discrimination): a value altered in the fix arm is reported: %s\n", $planted && $plantedDiffer === $differenceCount + 1 ? 'yes' : 'NO');
if (! $planted || $plantedDiffer !== $differenceCount + 1) {
    fwrite(STDERR, "GUARD 2 FAILED: a planted change was not counted\n");
    exit(4);
}

printf("\n%d combinations, %d lines (%s): %d identical, %d different\n", count($combos), $lines, implode(', ', array_map(static fn (string $k, int $n): string => "{$k}={$n}", array_keys($kinds), $kinds)), $lines - $differenceCount, $differenceCount);
foreach ($examples as $line) {
    echo "  {$line}\n";
}
exit($differenceCount === 0 || isset($o['check-capture']) ? 0 : 1);
