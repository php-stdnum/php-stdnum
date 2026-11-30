<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\LT\InvalidVatException;
use Stdnum\LT\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed LT VAT (PVM) oracle corpus
 * (tests/Oracle/fixtures/lt-vat.json). The corpus encodes OUR verdict and agrees
 * with python-stdnum `lt/pvm` on the two-stage checksum at both lengths.
 *
 * The nine-digit remainder-10 divergence (`300000053`, `000000044`) has been
 * **withdrawn**. It rejected that shape as "never issued" on the strength of the
 * OECD Lithuania TIN sheet — whose rule is stated of the LEGAL-ENTITY code, a
 * different identifier — and live VIES disproved it on the real registration
 * `582324414`. python-stdnum was right.
 *
 * That leaves this corpus in agreement with the oracle on every row, the
 * penultimate-digit rule included: python-stdnum requires the PVM index `1` at
 * both lengths, and so does this library — twelve digits on point 23 of VMI order
 * No. 178 as in force (and i.MAS-MMIS v5.0 error 32005), nine digits on the same
 * order's sentence for the code of a legal person registered before 2004-03-14,
 * in force from 2004-03-15 to 2014-06-29 — see VAT number (PVM mokėtojo kodas).
 */

$corpusFile = __DIR__.'/fixtures/lt-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed LT VAT oracle corpus', function (array $case): void {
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
