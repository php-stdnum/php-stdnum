<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NL\InvalidVatException;
use Stdnum\NL\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed NL VAT (btw-id) oracle corpus
 * (tests/Oracle/fixtures/nl-vat.json). The corpus encodes OUR verdict. On the
 * SOURCED rules (12-char structure + the elfproof/Mod 97,10 checks) we agree
 * with python-stdnum `nl/btw` on validity and reason. Two posture divergences
 * are pinned by design (NL VAT (btw-id)): we ACCEPT the all-zero identifier (the 11-test
 * passes; the unsourced "nonzero" issuance rule is deferred to VIES) which the
 * oracle rejects, and we REJECT the zero-stripped identifier as a length error
 * (canonical 12-char form required) which the oracle zero-pads and accepts.
 */

$corpusFile = __DIR__.'/fixtures/nl-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed NL VAT oracle corpus', function (array $case): void {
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
