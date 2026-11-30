<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\InvalidVatException;
use Stdnum\AT\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed AT VAT (UID) oracle corpus
 * (tests/Oracle/fixtures/at-vat.json). The corpus encodes OUR verdict. On every
 * case we agree with python-stdnum `at/uid` on both validity and reason — zero
 * divergences (AT VAT (UID)): the `U########` structure and the `(6 - Luhn residue)
 * mod 10` check digit are sourced and shared by both implementations, including
 * the bare-`U` seam where both treat an empty identifier as InvalidFormat.
 */

$corpusFile = __DIR__.'/fixtures/at-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed AT VAT oracle corpus', function (array $case): void {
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
