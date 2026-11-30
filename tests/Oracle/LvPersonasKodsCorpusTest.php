<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\LV\InvalidPersonasKodsException;
use Stdnum\LV\PersonasKods;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Regression corpus for the LV personas kods
 * (tests/Oracle/fixtures/lv-personas-kods.json). python-stdnum has no dedicated LV
 * personal-code module (its lv/pvn is the VAT), so the statute (Fizisko personu
 * reģistra likums) is ground truth. The fixture notes where lv/pvn agrees and
 * where we deliberately diverge (the new-format no-checksum correction and
 * future-birth-date rule; docs/reference/lv.md#lv-personas-kods-provenance). Every row is evaluated at now = 2026-06-15 (UTC).
 */

$corpusFile = __DIR__.'/fixtures/lv-personas-kods.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed LV personas kods corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(PersonasKods::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            PersonasKods::parse($case['input'], $now);
        } catch (InvalidPersonasKodsException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
