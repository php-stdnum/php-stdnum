<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CZ\InvalidRcException;
use Stdnum\CZ\Rc;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed CZ rodné číslo oracle corpus
 * (tests/Oracle/fixtures/cz-rc.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). The corpus encodes OUR verdict; where
 * python-stdnum diverges — it never future-checks the RČ (so it accepts future
 * dates), and it labels a non-calendar date InvalidComponent — the row carries a
 * "DIVERGENCE" note (docs/reference/cz.md#cz-rc-provenance). The same future-birth-date rule stance as CZ\Vat (CZ VAT); the
 * shared CzechoslovakBirthNumber helper is the single source.
 */

$corpusFile = __DIR__.'/fixtures/cz-rc.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed CZ rodné číslo oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Rc::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Rc::parse($case['input'], $now);
        } catch (InvalidRcException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergence (future date)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // We reject the future date via future-birth-date rule; python-stdnum accepts it.
    expect($byInput)->toHaveKey('3006191232')
        ->and($byInput['3006191232']['valid'])->toBeFalse()
        ->and($byInput['3006191232']['reason'])->toBe('invalid_date');
});
