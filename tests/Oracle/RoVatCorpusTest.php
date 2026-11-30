<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\InvalidVatException;
use Stdnum\RO\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed RO VAT (CIF/CUI) oracle corpus
 * (tests/Oracle/fixtures/ro-vat.json). The corpus encodes OUR verdict. On the
 * CIF/CUI (2-10 digits + weighted check digit) we agree with python-stdnum
 * `ro/cf` on validity and reason. One deliberate divergence is pinned (RO VAT (CIF/CUI)):
 * we REJECT a 13-digit CNP as not-a-VAT-number (a personal id, never in VIES),
 * whereas python-stdnum's `ro/cf` accepts it via a CNP branch. We are stricter
 * and more correct here, not fitting to the oracle.
 */

$corpusFile = __DIR__.'/fixtures/ro-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed RO VAT oracle corpus', function (array $case): void {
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
