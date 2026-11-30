<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FR\InvalidNirException;
use Stdnum\FR\Nir;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed FR NIR oracle corpus
 * (tests/Oracle/fixtures/fr-nir.json). The corpus encodes OUR verdict. It keeps
 * the deliberate date-agnostic posture (an encoded month 13 is accepted, since
 * the NIR's "date" is not a strict calendar date; docs/reference/fr.md#fr-nir-provenance) but DIVERGES from
 * python-stdnum on the sex digit: INSEE fixes it to {1,2}, so a checksum-valid
 * value with a first digit outside that domain is InvalidComponent here while
 * python-stdnum (no first-digit rule) accepts it. Those rows carry
 * a "DIVERGENCE" note; the issuing authority, not the oracle, is the tie-breaker.
 * GDPR: synthetic and published-illustrative inputs only.
 */

$corpusFile = __DIR__.'/fixtures/fr-nir.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed FR NIR oracle corpus', function (array $case): void {
    expect(Nir::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Nir::parse($case['input']);
        } catch (InvalidNirException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
