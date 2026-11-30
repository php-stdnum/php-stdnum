<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\ES\InvalidVatException;
use Stdnum\ES\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed ES VAT (NIF) oracle corpus
 * (tests/Oracle/fixtures/es-vat.json). The corpus encodes OUR verdict and agrees
 * with python-stdnum `es/nif` on validity and reason for every row — there are
 * no divergences across all four control schemes (DNI, NIE, K/L/M, CIF). The
 * port is byte-for-byte equivalent to the oracle's dispatch, including the CIF
 * "accept either the digit or the letter control" leniency (ES VAT (NIF)).
 */

$corpusFile = __DIR__.'/fixtures/es-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed ES VAT oracle corpus', function (array $case): void {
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
