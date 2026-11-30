<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\SI\InvalidVatException;
use Stdnum\SI\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed SI VAT (ID za DDV) oracle corpus
 * (tests/Oracle/fixtures/si-vat.json). The corpus encodes OUR verdict. We agree
 * with python-stdnum `si/ddv` on both validity and reason — zero divergences
 * (SI VAT): the eight-digit structure and the non-zero first digit are SOURCED
 * (FURS/OECD), and the weighted mod-11 with its remainder-1 → 0 and remainder-0 →
 * reject special cases is the davčna convention shared by both implementations.
 */

$corpusFile = __DIR__.'/fixtures/si-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed SI VAT oracle corpus', function (array $case): void {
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
