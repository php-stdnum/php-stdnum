<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\LU\InvalidMatriculeException;
use Stdnum\LU\Matricule;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Regression corpus for the LU matricule (tests/Oracle/fixtures/lu-matricule.json).
 * python-stdnum has NO module for this number, so there is no differential oracle:
 * the algorithm (CCSS/CTIE reference + verified illustrative matricules, dual
 * Luhn+Verhoeff check) is ground truth, the RO-CNP approach. Every row is
 * evaluated at the fixed reference now = 2026-06-15 (UTC). See docs/reference/lu.md#lu-matricule-provenance.
 */

$corpusFile = __DIR__.'/fixtures/lu-matricule.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed LU matricule corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Matricule::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Matricule::parse($case['input'], $now);
        } catch (InvalidMatriculeException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
