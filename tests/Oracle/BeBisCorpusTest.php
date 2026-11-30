<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Bis;
use Stdnum\BE\InvalidBisException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed BE BIS oracle corpus
 * (tests/Oracle/fixtures/be-bis.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). The corpus encodes OUR verdict; where
 * python-stdnum diverges the row carries a "DIVERGENCE" note (docs/reference/be.md#be-bis-provenance): the
 * impossible-but-known date (30 February) the oracle reads as "day unknown",
 * a future date its year-level 2000s gate mishandles, and the creation-date form
 * (month + 60, Art. 5/1) its be.bis does not know. Not a fit to the oracle:
 * the issuing authority (the Royal Decree of 8 February 1991 and the BCSS manual)
 * and future-birth-date rule are the tie-breaker.
 */

$corpusFile = __DIR__.'/fixtures/be-bis.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed BE BIS oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Bis::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Bis::parse($case['input'], $now);
        } catch (InvalidBisException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergences (impossible-known and future dates)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // We reject both; python-stdnum accepts 80423005153 (reads 30 Feb as "day
    // unknown") and rejects 30410100142 as a checksum failure, not a date one.
    foreach (['80423005153', '30410100142'] as $input) {
        expect($byInput)->toHaveKey($input)
            ->and($byInput[$input]['valid'])->toBeFalse()
            ->and($byInput[$input]['reason'])->toBe('invalid_date');
    }
});
