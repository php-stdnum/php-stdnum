<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * The Belfiore generator reads INERT TSV snapshots and refuses malformed,
 * out-of-domain or conflicting rows — it never executes its input.
 */

$repoRoot = dirname(__DIR__, 3);

/**
 * @return array{code:int, stdout:string, stderr:string}
 */
function runBelfioreGenerator(string $repoRoot, string ...$tsvPaths): array
{
    $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg($repoRoot.'/bin/generate-belfiore.php');
    foreach ($tsvPaths as $p) {
        $cmd .= ' '.escapeshellarg($p);
    }

    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);

    return ['code' => $code, 'stdout' => (string) $stdout, 'stderr' => (string) $stderr];
}

function writeTsv(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'belfiore_test_');
    file_put_contents($path, $contents);

    return $path;
}

it('generates valid PHP from a well-formed inert TSV', function () use ($repoRoot): void {
    $tsv = writeTsv("# provenance line\nA001\tABANO TERME\nZ100\tALBANIA\n");
    $r = runBelfioreGenerator($repoRoot, $tsv);
    unlink($tsv);

    expect($r['code'])->toBe(0);

    // Load the generated resource the same way production does (require of a
    // `<?php return [...]` file) — safe here: the content is produced by our own
    // generator from a trusted test TSV, not from external input.
    $out = tempnam(sys_get_temp_dir(), 'belfiore_out_').'.php';
    file_put_contents($out, $r['stdout']);
    $map = require $out;
    unlink($out);

    expect($map)->toBe(['A001' => 'ABANO TERME', 'Z100' => 'ALBANIA']);
});

it('rejects an out-of-domain code', function () use ($repoRoot): void {
    $tsv = writeTsv("A001\tABANO TERME\nXX1\tNOT A CODE\n");
    $r = runBelfioreGenerator($repoRoot, $tsv);
    unlink($tsv);

    expect($r['code'])->toBe(1)
        ->and($r['stderr'])->toContain('out-of-domain code XX1');
});

it('rejects an empty denomination', function () use ($repoRoot): void {
    $tsv = writeTsv("A001\t\n");
    $r = runBelfioreGenerator($repoRoot, $tsv);
    unlink($tsv);

    expect($r['code'])->toBe(1)
        ->and($r['stderr'])->toContain('empty name');
});

it('rejects conflicting duplicate codes across snapshots', function () use ($repoRoot): void {
    $a = writeTsv("A001\tABANO TERME\n");
    $b = writeTsv("A001\tSOMEWHERE ELSE\n");
    $r = runBelfioreGenerator($repoRoot, $a, $b);
    unlink($a);
    unlink($b);

    expect($r['code'])->toBe(1)
        ->and($r['stderr'])->toContain('conflicting name for A001');
});

it('treats the source as inert data, never executing it', function () use ($repoRoot): void {
    // A row whose "name" is PHP. If the generator ever `require`d/eval'd its input
    // (as an earlier version did) this would run (echo + die); as inert data it is
    // just a string that survives verbatim into the generated array.
    $payload = "<?php echo 'PWNED'; die(); ?>";
    $tsv = writeTsv("A001\t{$payload}\n");
    $r = runBelfioreGenerator($repoRoot, $tsv);
    unlink($tsv);

    expect($r['code'])->toBe(0);   // not aborted by a die() in the "data"

    $out = tempnam(sys_get_temp_dir(), 'belfiore_out_').'.php';
    file_put_contents($out, $r['stdout']);
    $map = require $out;
    unlink($out);

    // The PHP-looking name is stored verbatim as a string value, proving the
    // generator parsed it as data rather than executing it.
    expect($map)->toBe(['A001' => $payload]);
});
