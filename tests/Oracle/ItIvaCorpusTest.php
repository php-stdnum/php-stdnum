<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\PartitaIva\Exception\InvalidPartitaIvaException;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed IT Partita IVA oracle corpus
 * (tests/Oracle/fixtures/it-iva.json). The corpus encodes OUR verdict and agrees
 * with python-stdnum `it/iva` on validity for every row except the documented,
 * deliberate divergences — the office-code range and the zero taxpayer id, which
 * the oracle rejects but we accept: the range is unsourced, so per the format/
 * existence boundary (Vat and online verification) offline enforces only Luhn + the 11-digit
 * structure and defers existence to VIES (IT Partita IVA reconciled).
 * Partita IVA carries no date, so there is no `now` reference.
 */

$corpusFile = __DIR__.'/fixtures/it-iva.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed IT Partita IVA oracle corpus', function (array $case): void {
    expect(PartitaIva::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            PartitaIva::parse($case['input']);
        } catch (InvalidPartitaIvaException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergences (office-code range + zero taxpayer)', function (): void {
    $raw = json_decode((string) file_get_contents(__DIR__.'/fixtures/it-iva.json'), true);
    $byInput = [];
    foreach ($raw as $row) {
        $byInput[$row['input']] = $row;
    }

    // We validate 11 digits + Luhn only, adding no under-sourced office-code
    // range check; the oracle rejects these as invalid_component / invalid_format
    // where we accept. All three must stand as valid, documented regressions.
    foreach (['00115865008', '10000000009', '00000000000'] as $divergent) {
        expect($byInput)->toHaveKey($divergent)
            ->and($byInput[$divergent]['valid'])->toBeTrue()
            ->and(PartitaIva::isValid($divergent))->toBeTrue();
    }

    // The special office code 999 is inside the oracle's accepted set, so it is
    // an AGREEMENT (both valid) — pinned to prove our leniency is a superset.
    expect($byInput)->toHaveKey('99999999990')
        ->and($byInput['99999999990']['valid'])->toBeTrue()
        ->and(PartitaIva::isValid('99999999990'))->toBeTrue();
});
