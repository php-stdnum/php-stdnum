<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IE\InvalidPpsException;
use Stdnum\IE\Pps;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed IE PPS oracle corpus
 * (tests/Oracle/fixtures/ie-pps.json). The PPS number carries no date, so there
 * is no future-birth-date rule dimension. The one documented divergence from python-stdnum's
 * ie/pps is the reason label for a wrong length: we report invalid_length (like
 * the sibling IE\Vat), the oracle InvalidFormat (its single regex fixes the
 * length) — same verdict. See docs/reference/ie.md#ie-pps-provenance.
 */

$corpusFile = __DIR__.'/fixtures/ie-pps.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed IE PPS oracle corpus', function (array $case): void {
    expect(Pps::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Pps::parse($case['input']);
        } catch (InvalidPpsException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
