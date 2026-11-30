<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CY\InvalidVatException;
use Stdnum\CY\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed CY VAT oracle corpus
 * (tests/Oracle/fixtures/cy-vat.json). The corpus encodes OUR verdict, and on
 * every case here we agree with python-stdnum `cy/vat` on validity and reason.
 * The sole divergence — the dropped "cannot start with 12" rule (CY VAT) — is
 * pinned in tests/CY/Vat/VatTest.php and kept out of this agreement-only corpus.
 */

$corpusFile = __DIR__.'/fixtures/cy-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed CY VAT oracle corpus', function (array $case): void {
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
