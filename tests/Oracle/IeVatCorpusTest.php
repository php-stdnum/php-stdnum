<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IE\InvalidVatException;
use Stdnum\IE\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed IE VAT oracle corpus
 * (tests/Oracle/fixtures/ie-vat.json). The corpus encodes OUR verdict. On every
 * case we agree with python-stdnum `ie/vat` on both validity and reason — zero
 * divergences (IE VAT): the two number systems and the mod-23 check letter
 * (validated against both official OECD examples) are shared, including the
 * permissively-accepted `+`/`*` second-position symbols.
 */

$corpusFile = __DIR__.'/fixtures/ie-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed IE VAT oracle corpus', function (array $case): void {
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
