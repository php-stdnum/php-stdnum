<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\SK\InvalidVatException;
use Stdnum\SK\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed SK VAT (IČ DPH) oracle corpus
 * (tests/Oracle/fixtures/sk-vat.json). The IČ DPH is `SK` + eight to ten digits,
 * the authority's published syntax, with no check rule (Slovak VAT syntax and control scope), no RČ acceptance
 * path and no date semantics, so the corpus is fully time-stable. It
 * encodes OUR verdict. Every divergence from python-stdnum `sk/dph` is one we
 * accept and python rejects: a value that fails python's mod-11 (including the
 * authority's own example 2004567890), its exactly-ten-digit length, or its
 * unsourced first-/third-digit gates (0000000011, 1100000000, 0000000010). Each
 * such row is marked DIVERGENCE in the corpus; 8501010090 is accepted by both.
 */

$corpusFile = __DIR__.'/fixtures/sk-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed SK VAT oracle corpus', function (array $case): void {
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
