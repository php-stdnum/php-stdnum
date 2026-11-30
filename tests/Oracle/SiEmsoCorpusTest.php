<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\SI\Emso;
use Stdnum\SI\InvalidEmsoException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed SI EMŠO oracle corpus
 * (tests/Oracle/fixtures/si-emso.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). Two divergences from python-stdnum's si/emso
 * are documented per row: a future birth date (verdict, future-birth-date rule — the oracle
 * never future-checks) and the non-calendar-date reason label (we report
 * invalid_date, the oracle InvalidComponent). See docs/reference/si.md#si-emso-provenance.
 */

$corpusFile = __DIR__.'/fixtures/si-emso.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed SI EMŠO oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Emso::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Emso::parse($case['input'], $now);
        } catch (InvalidEmsoException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
