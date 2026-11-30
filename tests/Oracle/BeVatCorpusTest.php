<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\InvalidVatException;
use Stdnum\BE\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed BE VAT (ondernemingsnummer)
 * oracle corpus (tests/Oracle/fixtures/be-vat.json). The corpus encodes OUR
 * verdict. On the sourced rules (10-digit [01]-leading structure + the mod-97
 * check) we agree with python-stdnum `be/vat` on validity and reason. One
 * divergence is pinned (BE VAT (ondernemingsnummer)): we ACCEPT the all-zero number (admitted by the
 * primary-source regex + mod-97; deferred to VIES), which the oracle rejects via
 * an int>0 guard absent from the primary source.
 */

$corpusFile = __DIR__.'/fixtures/be-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed BE VAT oracle corpus', function (array $case): void {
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
