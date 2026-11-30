<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\ES\Dni;
use Stdnum\ES\InvalidDniException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed ES DNI/NIE oracle corpus
 * (tests/Oracle/fixtures/es-dni.json). One value object covers both natural-
 * person forms, so each row is checked against python-stdnum `es/dni` OR
 * `es/nie` (whichever the leading character selects); the corpus encodes OUR
 * verdict and agrees with the oracle on validity for every row — no divergences.
 * GDPR: every number is an algorithm-constructed synthetic (see docs/reference/es.md#es-dni-nie-provenance).
 */

$corpusFile = __DIR__.'/fixtures/es-dni.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed ES DNI/NIE oracle corpus', function (array $case): void {
    expect(Dni::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Dni::parse($case['input']);
        } catch (InvalidDniException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
