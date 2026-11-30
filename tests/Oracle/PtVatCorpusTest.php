<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PT\InvalidVatException;
use Stdnum\PT\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed PT VAT (NIF) oracle corpus
 * (tests/Oracle/fixtures/pt-vat.json). The corpus encodes OUR verdict. On every
 * case we agree with python-stdnum `pt/nif` on both validity and reason — zero
 * divergences (PT VAT (NIF)): the nine-digit non-zero-leading structure and the
 * weighted mod-11 check digit are sourced and shared, and neither side enforces
 * a category-prefix whitelist beyond the non-zero rule.
 */

$corpusFile = __DIR__.'/fixtures/pt-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed PT VAT oracle corpus', function (array $case): void {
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
