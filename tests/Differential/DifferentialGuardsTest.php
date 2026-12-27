<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

/*
 * The differential's three guards, each proven by ATTEMPTING the failure it
 * prevents.
 *
 * A guard is a claim about an instrument, and such a claim is worth exactly the
 * evidence that it responds to the thing it is pointed at (CONTRIBUTING, "Prove that
 * a check can fail before trusting it to pass"). So none of these tests asserts that
 * a guard is present; each constructs the defect and requires the guard to refuse.
 *
 * The two defects are not hypothetical. One earlier run symlinked `vendor/` into a
 * second tree and its composer autoloader pointed the PSR-4 map back at HEAD's
 * `src/`, so the "old" arm executed the new library and the differential reported a
 * perfect zero. Another ran `git stash`, got "No stash entries found" because the
 * tree was already committed, and compared HEAD against HEAD. Both were caught by
 * the operator noticing something was off.
 */

use Stdnum\Tests\Differential\Arm;
use Stdnum\Tests\Differential\Runner;

/** A tiny corpus: these tests exercise the guards, not the surface. */
function guardCorpus(): array
{
    return ['2700925426704', '1800101070016', 'not-a-number', '123', ''];
}

function repoRoot(): string
{
    return dirname(__DIR__, 2);
}

/**
 * Run the corpus builder on a tree that holds only the given files.
 *
 * @param array<string, string> $files contents by relative path
 * @return array{int, string, mixed} exit status, diagnostic, and the corpus or null when none was written
 */
function builtCorpus(array $files): array
{
    $work = sys_get_temp_dir().'/stdnum-corpus-'.bin2hex(random_bytes(8));
    try {
        foreach ($files as $path => $contents) {
            @mkdir(dirname($work.'/'.$path), 0700, true);
            file_put_contents($work.'/'.$path, $contents);
        }
        $process = proc_open([PHP_BINARY, repoRoot().'/bin/build-differential-corpus', $work, $work.'/inputs.json'], [2 => ['pipe', 'w']], $pipes);
        $diagnostic = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return [$exit, $diagnostic, is_file($work.'/inputs.json') ? json_decode((string) file_get_contents($work.'/inputs.json'), true) : null];
    } finally {
        @exec('rm -rf '.escapeshellarg($work));
    }
}

it('GUARD 1 refuses two arms that are the same tree', function (): void {
    // Both arms point to the same checkout.
    $arm = new Arm(repoRoot(), 'head');
    $same = new Arm(repoRoot(), 'also-head');
    $runner = new Runner($arm, $same, guardCorpus(), repoRoot().'/tests/Differential/Probe.php');

    expect(fn () => $runner->guard('verdict', 4))
        ->toThrow(RuntimeException::class, 'Both comparison arms resolve to the same source path');
});

it('GUARD 1 also catches the symlink dressing of it — a different path to the same tree', function (): void {
    // An alternate spelling of a physical path still identifies the same checkout.
    $link = sys_get_temp_dir().'/stdnum-guard-link-'.getmypid();
    if (is_link($link) || file_exists($link)) {
        unlink($link);
    }
    expect(symlink(repoRoot(), $link))->toBeTrue();

    try {
        $runner = new Runner(
            new Arm($link, 'symlinked'),
            new Arm(repoRoot(), 'head'),
            guardCorpus(),
            repoRoot().'/tests/Differential/Probe.php',
        );
        expect(fn () => $runner->guard('verdict', 4))
            ->toThrow(RuntimeException::class, 'Both comparison arms resolve to the same source path');
    } finally {
        if (is_link($link) || file_exists($link)) {
            unlink($link);
        }
    }
});

it('GUARD 2 refuses an arm that does not execute its own library', function (): void {
    // A tree whose `src/` is a symlink to the repository's: the path is distinct,
    // so guard 1 passes, but every class loads from somewhere else. That is the
    // symlinked-`vendor/` defect exactly, and it is the case a path comparison alone
    // cannot see.
    $fake = sys_get_temp_dir().'/stdnum-guard-tree-'.getmypid();
    @exec('rm -rf '.escapeshellarg($fake));
    expect(mkdir($fake, 0o777, true))->toBeTrue();
    expect(symlink(repoRoot().'/src', $fake.'/src'))->toBeTrue();

    try {
        $arm = new Arm($fake, 'borrowed-src');
        // The arm is a real, distinct directory...
        expect($arm->root)->not->toBe(realpath(repoRoot()));
        // ...but it does not execute its own library, and says so.
        expect(fn () => $arm->verifyResolvesOwnTree())
            ->toThrow(RuntimeException::class, 'does not execute its own tree');
    } finally {
        @exec('rm -rf '.escapeshellarg($fake));
    }
});

it('GUARD 2 passes for a tree that really is its own, so its refusals mean something', function (): void {
    // The control. A guard that refused everything would also refuse the two cases
    // above, and would prove nothing about either.
    $arm = new Arm(repoRoot(), 'head');
    expect($arm->verifyResolvesOwnTree())->toStartWith(realpath(repoRoot()).'/src/Registry/');
});

it('counts differences positionally, so a shifted stream is not silently realigned', function (): void {
    // The comparison is a positional stream, not a diff: two arms must produce the
    // same observations in the same order. A realigning diff would hide an
    // inserted or dropped observation as "no change" for everything after it.
    expect(Runner::countDifferences("a\nb\nc", "a\nb\nc"))->toBe(0);
    expect(Runner::countDifferences("a\nb\nc", "a\nX\nc"))->toBe(1);
    expect(Runner::countDifferences("a\nb\nc", "a\nb"))->toBe(1);
    expect(Runner::countDifferences("a\nb\nc", "X\na\nb\nc"))->toBe(4);
});

it('emits one format observation per type and input, so the stream cannot shift', function (): void {
    // The comparison is positional (above). A format surface that wrote a line only
    // for the inputs that parse would shift every later line the moment a fix moved
    // one input across the parse boundary, and report the shift as thousands of
    // changes. One line per (type, input) keeps a parse change a one-line change.
    $types = array_values(array_filter(
        array_map(static fn (array $entry): string => $entry['class'], Stdnum\Registry\Registry::all()),
        static fn (string $class): bool => method_exists($class, 'tryParse') && method_exists($class, 'format'),
    ));
    $out = fopen('php://memory', 'w+');
    $n = Stdnum\Tests\Differential\Probe::formatSurface(guardCorpus(), $out);
    rewind($out);
    $lines = array_filter(explode("\n", (string) stream_get_contents($out)), static fn (string $l): bool => $l !== '');

    expect(count($types))->toBeGreaterThan(50)
        ->and($n)->toBe(count($types) * count(guardCorpus()))
        ->and($lines)->toHaveCount($n);
    // A parsed value records what every format case returns; an unparsed one is
    // the placeholder. The expected line is built from the library's own answers:
    // this checks that the probe records them faithfully, not what they are.
    $cnp = Stdnum\RO\Cnp\Cnp::parse('2700925426704', new DateTimeImmutable(Stdnum\Tests\Differential\Probe::NOW, new DateTimeZone('UTC')));
    $rendered = array_map(
        static fn (Stdnum\RO\Cnp\Enum\CnpFormat $f): string => $f->name.'='.rawurlencode($cnp->format($f)),
        Stdnum\RO\Cnp\Enum\CnpFormat::cases(),
    );
    expect($lines)->toContain("Stdnum\\RO\\Cnp\\Cnp\t2700925426704\t".implode(',', $rendered))
        ->and($lines)->toContain("Stdnum\\RO\\Cnp\\Cnp\tnot-a-number\t-");
});

it('mutates whole Unicode characters in the differential corpus', function (): void {
    [$exit, $diagnostic, $rows] = builtCorpus(['tests/Oracle/fixtures/unicode.json' => json_encode([['input' => 'éA']], JSON_THROW_ON_ERROR)]);

    expect($exit)->toBe(0, $diagnostic)
        ->and($rows)->toContain('éA', '0A', 'é0', 'A', 'é');
});

it('takes the values of a corpus and the inputs of a fixture, and nothing else', function (): void {
    [$exit, $diagnostic, $rows] = builtCorpus([
        'tests/Reality/corpora/issued.json' => '{"note": "corpus note", "values": ["issued value"]}',
        'tests/Oracle/fixtures/verdicts.json' => '[{"input": "fixture input", "note": "fixture note"}]',
        'tests/Differential/corpora/probe.json' => '{"values": ["probe value"]}',
    ]);

    expect($exit)->toBe(0, $diagnostic)
        ->and($rows)->toContain('issued value', 'fixture input', 'probe value')
        ->and($rows)->not->toContain('corpus note')
        ->and($rows)->not->toContain('fixture note');
});

it('refuses an input file that would leave the corpus without its values', function (string $path, string $contents, string $reason): void {
    // Skipping the file would only make the corpus smaller, and a comparison over the rest
    // reports its zero in the same words.
    [$exit, $diagnostic, $rows] = builtCorpus(['tests/Oracle/fixtures/usable.json' => '[{"input": "fixture input"}]', $path => $contents]);

    expect($exit)->toBe(1)
        ->and($diagnostic)->toContain($path.': '.$reason)
        ->and($rows)->toBeNull();
})->with([
    'only empty strings' => ['tests/Reality/corpora/broken.json', '{"values": [""]}', 'no input values'],
    'only oversized inputs' => ['tests/Oracle/fixtures/broken.json', '[{"input": "'.str_repeat('x', 4097).'"}]', 'no input values'],
    'no usable probe' => ['tests/Differential/corpora/broken.json', '{"values": ["", "'.str_repeat('x', 4097).'"]}', 'no input values'],
    'truncated corpus' => ['tests/Reality/corpora/broken.json', '{"values": ["issued value"', 'Syntax error'],
    'corpus without values' => ['tests/Reality/corpora/broken.json', '{"value": ["issued value"]}', 'no input values'],
    'corpus with an empty list' => ['tests/Reality/corpora/broken.json', '{"values": []}', 'no input values'],
    'truncated fixture' => ['tests/Oracle/fixtures/broken.json', '[{"input": "fixture input"}', 'Syntax error'],
    'fixture without inputs' => ['tests/Oracle/fixtures/broken.json', '[{"valid": true}]', 'no input values'],
    'truncated probe corpus' => ['tests/Differential/corpora/broken.json', '{"values": ["probe value"', 'Syntax error'],
    'probe corpus with numbers' => ['tests/Differential/corpora/broken.json', '{"values": [1, 2]}', 'no input values'],
]);

it('keeps admissible strings even when it discards other values from the same file', function (): void {
    $limit = str_repeat('x', 4096);
    $large = $limit.'x';
    [$exit, $diagnostic, $rows] = builtCorpus([
        'tests/Reality/corpora/mixed.json' => json_encode(['values' => ['', '0', $limit, $large]], JSON_THROW_ON_ERROR),
    ]);

    expect($exit)->toBe(0, $diagnostic)
        ->and($rows)->toContain('0', $limit)
        ->and($rows)->not->toContain('')
        ->and($rows)->not->toContain($large);
});
