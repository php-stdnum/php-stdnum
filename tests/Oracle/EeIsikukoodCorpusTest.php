<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EE\InvalidIsikukoodException;
use Stdnum\EE\Isikukood;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed EE isikukood oracle corpus
 * (tests/Oracle/fixtures/ee-isikukood.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). Two divergences from python-stdnum's ee/ik
 * are documented per row: a future birth date (verdict, future-birth-date rule — the oracle
 * never future-checks, so every 7/8-led 2100s code is rejected here) and the
 * non-calendar-date reason label (we report invalid_date, the oracle
 * InvalidComponent). See docs/reference/ee.md#ee-isikukood-provenance.
 */

$corpusFile = __DIR__.'/fixtures/ee-isikukood.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed EE isikukood oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Isikukood::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Isikukood::parse($case['input'], $now);
        } catch (InvalidIsikukoodException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
