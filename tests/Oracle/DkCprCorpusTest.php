<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DK\Cpr;
use Stdnum\DK\InvalidCprException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed DK CPR oracle corpus
 * (tests/Oracle/fixtures/dk-cpr.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). There is no verdict divergence from
 * python-stdnum dk/cpr — both reject future dates and neither enforces the
 * mod-11 — only a reason divergence (it labels a bad/future date
 * InvalidComponent; we use invalid_date), noted per row (DK CPR provenance, century table, mod-11 NOT mandatory, future-birth-date rule).
 */

$corpusFile = __DIR__.'/fixtures/dk-cpr.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed DK CPR oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Cpr::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Cpr::parse($case['input'], $now);
        } catch (InvalidCprException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the mod-11-not-mandatory guarantee (post-2007 CPRs)', function () use ($cases): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // These carry a non-zero mod-11 checksum yet must validate.
    foreach (['0101000001', '0101990002'] as $input) {
        expect($byInput)->toHaveKey($input)
            ->and($byInput[$input]['valid'])->toBeTrue()
            ->and(Cpr::isValid($input, $now))->toBeTrue();
    }
});
