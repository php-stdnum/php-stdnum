<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\HU\InvalidVatException;
use Stdnum\HU\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed HU VAT (ANUM) oracle corpus
 * (tests/Oracle/fixtures/hu-vat.json). The corpus encodes OUR verdict. We agree
 * with python-stdnum `hu/anum` on both validity and reason — zero divergences
 * (HU VAT): the eight-digit structure is OFFICIAL and the weighted mod-10 check
 * is corroborated (and verifiable), with a permissive first-digit posture NAV
 * itself affirms.
 */

$corpusFile = __DIR__.'/fixtures/hu-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed HU VAT oracle corpus', function (array $case): void {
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
