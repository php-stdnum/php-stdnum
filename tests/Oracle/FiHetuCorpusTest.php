<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FI\Hetu;
use Stdnum\FI\InvalidHetuException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed FI HETU oracle corpus
 * (tests/Oracle/fixtures/fi-hetu.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). The corpus encodes OUR verdict; where
 * python-stdnum diverges — it never future-checks (so it accepts future dates),
 * and it labels a non-calendar date InvalidComponent — the row carries a
 * "DIVERGENCE" note (FI henkilötunnus (HETU) provenance, explicit century, future-birth-date rule). Not a fit to the oracle: the spec (and future-birth-date rule)
 * is the tie-breaker.
 */

$corpusFile = __DIR__.'/fixtures/fi-hetu.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed FI HETU oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Hetu::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Hetu::parse($case['input'], $now);
        } catch (InvalidHetuException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergence (future dates)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // We reject both future dates via future-birth-date rule; python-stdnum accepts them (no
    // future check at all).
    foreach (['010130A007D', '131052A308T'] as $input) {
        expect($byInput)->toHaveKey($input)
            ->and($byInput[$input]['valid'])->toBeFalse()
            ->and($byInput[$input]['reason'])->toBe('invalid_date');
    }
});
