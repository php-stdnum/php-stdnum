<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\MT\InvalidVatException;
use Stdnum\MT\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed MT VAT oracle corpus
 * (tests/Oracle/fixtures/mt-vat.json). The corpus encodes OUR verdict, and on
 * every case here we agree with python-stdnum `mt/vat` on validity and reason.
 * The sole divergence — the dropped leading-zero rule (MT VAT) — is pinned in
 * tests/MT/Vat/VatTest.php and kept out of this agreement-only corpus.
 */

$corpusFile = __DIR__.'/fixtures/mt-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed MT VAT oracle corpus', function (array $case): void {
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
