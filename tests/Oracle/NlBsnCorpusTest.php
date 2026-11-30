<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NL\Bsn;
use Stdnum\NL\InvalidBsnException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed NL BSN oracle corpus
 * (tests/Oracle/fixtures/nl-bsn.json). The corpus encodes OUR verdict and agrees
 * with python-stdnum `nl/bsn` on validity and reason for every row — including
 * the integer-form padding (a 1–9 digit input is left-padded to 9) and the
 * all-zero rejection. No divergences. GDPR: synthetic inputs only.
 */

$corpusFile = __DIR__.'/fixtures/nl-bsn.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed NL BSN oracle corpus', function (array $case): void {
    expect(Bsn::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Bsn::parse($case['input']);
        } catch (InvalidBsnException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
