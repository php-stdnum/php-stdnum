<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\SE\InvalidVatException;
use Stdnum\SE\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed SE VAT (momsregistreringsnummer)
 * oracle corpus (tests/Oracle/fixtures/se-vat.json). The corpus encodes OUR
 * verdict. On every case we agree with python-stdnum `se/vat` on both validity
 * and reason — zero divergences (SE VAT (momsregistreringsnummer)): the twelve-digit structure, the fixed
 * `01` group suffix and the Luhn check over the organisationsnummer are all
 * sourced and shared by both implementations.
 */

$corpusFile = __DIR__.'/fixtures/se-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed SE VAT oracle corpus', function (array $case): void {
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
