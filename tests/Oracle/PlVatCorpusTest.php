<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PL\InvalidVatException;
use Stdnum\PL\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed PL VAT (NIP) oracle corpus
 * (tests/Oracle/fixtures/pl-vat.json). The corpus encodes OUR verdict and agrees
 * with python-stdnum `pl/nip` on validity and reason for every row — there are
 * no divergences: both enforce exactly the sourced rules (10 digits + the
 * weighted mod-11 check digit), and neither invents a tax-office range check
 * (the NIP law forbids the number from carrying "significant character", Vat and online verification).
 */

$corpusFile = __DIR__.'/fixtures/pl-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed PL VAT oracle corpus', function (array $case): void {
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
