<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\SE\InvalidPersonnummerException;
use Stdnum\SE\Personnummer;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed SE personnummer oracle corpus
 * (tests/Oracle/fixtures/se-personnummer.json). Every row is evaluated at the
 * fixed reference now = 2026-06-15 (UTC). The corpus encodes OUR verdict; where
 * python-stdnum diverges — it never future-checks the explicit 12-digit long
 * form, and it labels a non-calendar date InvalidComponent — the row carries a
 * "DIVERGENCE" note (SE personnummer provenance, Luhn, most-recent-non-future century, future-birth-date rule).
 * Not a fit to the oracle: the spec (and
 * future-birth-date rule) is the tie-breaker.
 */

$corpusFile = __DIR__.'/fixtures/se-personnummer.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed SE personnummer oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Personnummer::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Personnummer::parse($case['input'], $now);
        } catch (InvalidPersonnummerException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergences (explicit future long form)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // We reject both explicit 12-digit future dates via future-birth-date rule; python-stdnum
    // accepts them (it never future-checks the explicit long form).
    foreach (['209901010018', '202612310017'] as $input) {
        expect($byInput)->toHaveKey($input)
            ->and($byInput[$input]['valid'])->toBeFalse()
            ->and($byInput[$input]['reason'])->toBe('invalid_date');
    }
});
