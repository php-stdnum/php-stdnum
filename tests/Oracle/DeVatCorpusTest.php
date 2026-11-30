<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\InvalidVatException;
use Stdnum\DE\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed DE VAT oracle corpus
 * (tests/Oracle/fixtures/de-vat.json). The corpus encodes OUR verdict and agrees
 * with python-stdnum `de/vat` on validity for every row except the one
 * documented, deliberate divergence — a leading-zero number with a valid ISO
 * 7064 Mod 11,10 check digit, which the oracle rejects (invalid_format, first
 * digit 0) but we accept (structure + checksum only, IT Partita IVA posture). The
 * German VAT carries no date, so there is no `now` reference.
 */

$corpusFile = __DIR__.'/fixtures/de-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed DE VAT oracle corpus', function (array $case): void {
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

it('pins the documented python-stdnum divergence (leading-zero number)', function (): void {
    $raw = json_decode((string) file_get_contents(__DIR__.'/fixtures/de-vat.json'), true);
    $byInput = [];
    foreach ($raw as $row) {
        $byInput[$row['input']] = $row;
    }

    // We validate 9 digits + Mod 11,10 only. The oracle's leading-digit rejection
    // is unsourced (the BZSt structure is "nine, digits only"; Vat and online verification), so we do
    // not invent it — offline enforces the sourced format, VIES carries existence.
    expect($byInput)->toHaveKey('000000003')
        ->and($byInput['000000003']['valid'])->toBeTrue()
        ->and(Vat::isValid('000000003'))->toBeTrue();
});
