<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\InvalidVnrException;
use Stdnum\AT\Vnr;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Regression corpus for the AT Versicherungsnummer
 * (tests/Oracle/fixtures/at-vnr.json). AMKA-like, AT VNR HAS a python-stdnum
 * oracle (at/vnr); every row's valid/invalid verdict was cross-checked against it.
 * The committed fixture records OUR verdicts — identical to the oracle on the
 * valid/invalid axis (including the checksum-only, no-date-validation behaviour),
 * diverging only on the reason for a leading zero (we report InvalidComponent, the
 * oracle InvalidFormat). See AT Versicherungsnummer.
 */

$corpusFile = __DIR__.'/fixtures/at-vnr.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed AT VNR corpus', function (array $case): void {
    expect(Vnr::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Vnr::parse($case['input']);
        } catch (InvalidVnrException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
