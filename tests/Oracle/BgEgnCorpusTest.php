<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BG\Egn;
use Stdnum\BG\InvalidEgnException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed BG ЕГН oracle corpus
 * (tests/Oracle/fixtures/bg-egn.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). Two divergences from python-stdnum's bg/egn
 * are documented per row: a future birth date (verdict, future-birth-date rule — the oracle
 * has an explicit unfixed TODO for it) and the non-calendar-date reason label
 * (we report invalid_date, the oracle InvalidComponent). See docs/reference/bg.md#bg-egn-provenance.
 */

$corpusFile = __DIR__.'/fixtures/bg-egn.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed BG ЕГН oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Egn::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Egn::parse($case['input'], $now);
        } catch (InvalidEgnException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
