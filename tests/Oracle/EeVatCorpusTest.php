<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EE\InvalidVatException;
use Stdnum\EE\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed EE VAT (KMKR) oracle corpus
 * (tests/Oracle/fixtures/ee-vat.json). The corpus encodes OUR verdict. We agree
 * with python-stdnum `ee/kmkr` on both validity and reason — zero divergences
 * (EE VAT): the nine-digit weighted mod-10 checksum is shared by both
 * implementations, and no unsourced positional rule is imposed on either side.
 */

$corpusFile = __DIR__.'/fixtures/ee-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed EE VAT oracle corpus', function (array $case): void {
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
