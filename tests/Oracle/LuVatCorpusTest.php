<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\LU\InvalidVatException;
use Stdnum\LU\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed LU VAT (n° TVA) oracle corpus
 * (tests/Oracle/fixtures/lu-vat.json). The corpus encodes OUR verdict. We agree
 * with python-stdnum `lu/tva` on both validity and reason — zero divergences
 * (LU VAT): the eight-digit format and the mod-89 checksum are shared by both
 * implementations, and no unsourced positional rule is imposed on either side.
 */

$corpusFile = __DIR__.'/fixtures/lu-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed LU VAT oracle corpus', function (array $case): void {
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
