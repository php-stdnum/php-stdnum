<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GR\InvalidVatException;
use Stdnum\GR\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed GR VAT (ΑΦΜ) oracle corpus
 * (tests/Oracle/fixtures/gr-vat.json). The corpus encodes OUR verdict. On every
 * case we agree with python-stdnum `gr/vat` on both validity and reason — zero
 * divergences (GR VAT (ΑΦΜ)): the nine-digit structure, the 8→9 zero-pad and the
 * powers-of-two mod-11 check are shared. (The checksum's provenance is
 * corroborated rather than officially published — see GR VAT (ΑΦΜ) — but its behavior
 * is unambiguous and oracle-agreeing.)
 */

$corpusFile = __DIR__.'/fixtures/gr-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed GR VAT oracle corpus', function (array $case): void {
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
