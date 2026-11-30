<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\SE\InvalidSamordningsnummerException;
use Stdnum\SE\Samordningsnummer;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Spec-derived regression corpus for the SE samordningsnummer
 * (tests/Oracle/fixtures/se-samordningsnummer.json). Every row is evaluated at the
 * fixed reference now = 2026-06-15 (UTC). Unlike the other SE corpus, this one is
 * NOT a python-stdnum differential: python-stdnum ships no coordination-number
 * validator (its se/personnummer rejects every day-61..91 number as
 * InvalidComponent), so the corpus encodes OUR verdict derived from the primary
 * spec — SFS 2022:1697 (2 kap. 8 §, the +60 day) and Skatteverket SKV 707 (the
 * modulus-10 check over the raised day). The one published row (701063-2391) is
 * Skatteverket's own pedagogical example.
 */

$corpusFile = __DIR__.'/fixtures/se-samordningsnummer.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed SE samordningsnummer spec corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Samordningsnummer::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Samordningsnummer::parse($case['input'], $now);
        } catch (InvalidSamordningsnummerException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
