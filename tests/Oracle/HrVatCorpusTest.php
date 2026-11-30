<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\HR\InvalidVatException;
use Stdnum\HR\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed HR VAT (OIB) oracle corpus
 * (tests/Oracle/fixtures/hr-vat.json). The corpus encodes OUR verdict. We agree
 * with python-stdnum `hr/oib` on both validity and reason — zero divergences
 * (HR VAT): the eleven-digit structure and the ISO 7064 Mod 11,10 checksum are
 * SOURCED (Narodne novine NN 1/09) and shared by both implementations.
 */

$corpusFile = __DIR__.'/fixtures/hr-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed HR VAT oracle corpus', function (array $case): void {
    expect(Vat::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Vat::parse($case['input']);
        } catch (InvalidVatException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
