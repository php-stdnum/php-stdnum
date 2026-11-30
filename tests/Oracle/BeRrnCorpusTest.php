<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\InvalidRrnException;
use Stdnum\BE\Rrn;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed BE RRN oracle corpus
 * (tests/Oracle/fixtures/be-rrn.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). The corpus encodes OUR verdict; where
 * python-stdnum diverges the row carries a "DIVERGENCE" note (BE Rijksregisternummer provenance, checksum-selected century, future-birth-date rule): the
 * order-number range 000/999 that TI000 never assigns, an impossible-but-known
 * date (30 February) that the oracle reads as "day unknown", a
 * future within the current year that its year-level gate accepts, the reason for
 * a future-only 2000s reading, and the BIS-register offset forms (month > 12) that
 * fall outside this RRN validator's scope. Not a fit to the oracle:
 * the issuing authority (and future-birth-date rule) is the tie-breaker.
 */

$corpusFile = __DIR__.'/fixtures/be-rrn.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed BE RRN oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Rrn::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Rrn::parse($case['input'], $now);
        } catch (InvalidRrnException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergences (future dates)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // We reject both as future; python-stdnum accepts 26123100119 (year-level
    // gate) and rejects 30010103321 as a checksum failure, not a date one.
    foreach (['30010103321', '26123100119'] as $input) {
        expect($byInput)->toHaveKey($input)
            ->and($byInput[$input]['valid'])->toBeFalse()
            ->and($byInput[$input]['reason'])->toBe('invalid_date');
    }
});
