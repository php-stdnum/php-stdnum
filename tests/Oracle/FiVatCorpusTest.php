<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FI\InvalidVatException;
use Stdnum\FI\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed FI VAT (ALV nro) oracle corpus
 * (tests/Oracle/fixtures/fi-vat.json). The corpus encodes OUR verdict. On every
 * case we agree with python-stdnum `fi/alv` on both validity and reason — zero
 * divergences (FI VAT (ALV nro)): the eight-digit structure and the weighted mod-11 check
 * are sourced and shared by both implementations.
 */

$corpusFile = __DIR__.'/fixtures/fi-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed FI VAT oracle corpus', function (array $case): void {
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
