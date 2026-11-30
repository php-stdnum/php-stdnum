<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\LT\AsmensKodas;
use Stdnum\LT\InvalidAsmensKodasException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed LT asmens kodas oracle corpus
 * (tests/Oracle/fixtures/lt-asmens.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). The scheme is identical to EE (lt/asmens
 * imports from ee/ik) but for the leading `9` serial code, which carries no
 * birth date. Two divergences from python-stdnum's lt/asmens are documented per
 * row: a future birth date (verdict, future-birth-date rule) and the non-calendar-date reason
 * label (we report invalid_date, the oracle InvalidComponent). See docs/reference/lt.md#lt-asmens-kodas-provenance.
 */

$corpusFile = __DIR__.'/fixtures/lt-asmens.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed LT asmens kodas oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(AsmensKodas::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            AsmensKodas::parse($case['input'], $now);
        } catch (InvalidAsmensKodasException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
