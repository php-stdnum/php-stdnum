<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PL\Pesel\Exception\InvalidPeselException;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed PL PESEL oracle corpus
 * (tests/Oracle/fixtures/pl-pesel.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC), so the future-sensitive rows (the 2100s/
 * 2200s month-offset bands) have stable verdicts. The corpus encodes OUR
 * (strictest) verdict; where python-stdnum diverges (it accepts future dates)
 * the row carries a "note" — see docs/reference/pl.md#pl-pesel-provenance.
 */

$corpusFile = __DIR__.'/fixtures/pl-pesel.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed PL PESEL oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Pesel::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Pesel::parse($case['input'], $now);
        } catch (InvalidPeselException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergences (always-future 2100s/2200s bands)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // python-stdnum accepts these (no future check); we reject via future-birth-date rule.
    foreach (['10410212711', '30621520366'] as $input) {
        expect($byInput)->toHaveKey($input)
            ->and($byInput[$input]['valid'])->toBeFalse()
            ->and($byInput[$input]['reason'])->toBe('invalid_date');
    }
});
