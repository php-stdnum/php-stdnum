<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FR\InvalidVatException;
use Stdnum\FR\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed FR VAT (n° TVA) oracle corpus
 * (tests/Oracle/fixtures/fr-vat.json). The corpus encodes OUR verdict. On the
 * SOURCED rules (11-char structure + SIREN Luhn, Monaco 000 exempt + the numeric
 * mod-97 key) we agree with python-stdnum `fr/tva` on validity and reason. Two
 * permissive divergences are pinned by design (FR VAT (n° TVA)): we ACCEPT an
 * alphanumeric key on structure + SIREN Luhn alone (the letter-key algorithm is
 * unsourced, deferred to VIES) and an I/O key (the I/O exclusion is unsourced),
 * both of which the oracle rejects. We never reject what the oracle accepts.
 */

$corpusFile = __DIR__.'/fixtures/fr-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed FR VAT oracle corpus', function (array $case): void {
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
