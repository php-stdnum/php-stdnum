<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\CodiceFiscale\Exception\InvalidCodiceFiscaleException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed IT Codice Fiscale oracle corpus
 * (tests/Oracle/fixtures/it-cf.json). Every row is evaluated at the fixed
 * reference now = 2026-06-15 (UTC). The corpus encodes OUR verdict and agrees
 * with python-stdnum on validity for every row except one documented, deliberate
 * divergence — the unknown Belfiore code — see
 * docs/reference/it.md#it-codice-fiscale-provenance.
 */

$corpusFile = __DIR__.'/fixtures/it-cf.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed IT Codice Fiscale oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(CodiceFiscale::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            CodiceFiscale::parse($case['input'], $now);
        } catch (InvalidCodiceFiscaleException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergence (unknown Belfiore)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // Unknown Belfiore now AGREES with the oracle: membership is resolution, not
    // a validity gate (Vat and online verification), so a well-formed unknown code is
    // accepted (place unresolved) rather than rejected as invalid_component.
    // With this reversed, the CF corpus agrees with the oracle on validity for
    // every row.
    expect($byInput)->toHaveKey('RSSMRA80A15X999K')
        ->and($byInput['RSSMRA80A15X999K']['valid'])->toBeTrue()
        ->and($byInput['RSSMRA80A15X999K']['reason'])->toBeNull();

    // The recent-year code now validates (resolves to a past reading), matching
    // the oracle rather than being future-birth-date rule rejected.
    expect($byInput)->toHaveKey('RSSMRA26T25F205R')
        ->and($byInput['RSSMRA26T25F205R']['valid'])->toBeTrue();
});
