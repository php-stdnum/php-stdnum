<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GR\Amka;
use Stdnum\GR\InvalidAmkaException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Regression corpus for the GR AMKA (tests/Oracle/fixtures/gr-amka.json). Unlike
 * several other personal numbers here, AMKA HAS a python-stdnum oracle
 * (gr/amka); every row's valid/invalid verdict was cross-checked against it. The
 * committed fixture records OUR verdicts and reasons — identical to the oracle on
 * the valid/invalid axis, diverging only on the reason for a non-resolving date
 * (we report InvalidDate, the oracle InvalidComponent). See GR AMKA provenance, ambiguous century (no future-birth-date rule), oracle-backed.
 */

$corpusFile = __DIR__.'/fixtures/gr-amka.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed GR AMKA corpus', function (array $case): void {
    expect(Amka::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Amka::parse($case['input']);
        } catch (InvalidAmkaException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
