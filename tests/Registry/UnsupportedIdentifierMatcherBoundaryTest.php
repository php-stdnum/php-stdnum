<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BG\Vat as BgVat;
use Stdnum\CZ\Rc as CzRc;
use Stdnum\EU\Vat as EuVat;
use Stdnum\FI\Hetu as FiHetu;
use Stdnum\GB\Utr;
use Stdnum\GB\Vat as GbVat;
use Stdnum\HU\Vat as HuVat;
use Stdnum\LU\Matricule as LuMatricule;
use Stdnum\Registry\UnsupportedIdentifiers;

it('recognises a Bulgarian branch EIK whose secondary weights determine its check digit', function (): void {
    // BG VAT: positions 9–12 are 7116. The primary remainder is 10 and the secondary remainder is 7.
    expect(UnsupportedIdentifiers::classify(BgVat::class, '7000000071167')['id'] ?? null)->toBe('bg-eik-13');
});

it('recognises the decoded calendar date and serial of a Czech EČP', function (string $value): void {
    // Synthetic examples use the published day +40 and the applicable ČSSZ month and serial fields (docs/reference/cz.md#cz-rc-provenance).
    expect(UnsupportedIdentifiers::classify(CzRc::class, $value)['id'] ?? null)->toBe('cz-ecp');
})->with([
    'female December 31' => ['8462716000'],
    'female January 1' => ['8451416000'],
    'February 29 in 2024' => ['2402696002'],
    'nine digits with the first eligible serial, 600' => ['500141600'],
]);

it('leaves a Czech EČP unclaimed when its date, serial or width is outside the published range', function (string $value): void {
    expect(UnsupportedIdentifiers::classify(CzRc::class, $value))->toBeNull();
})->with([
    'nine digits with serial 599' => ['500141599'],
    'ten digits with serial 5999' => ['8401415999'],
    'February 29 in 2026' => ['2602696000'],
    'an otherwise matching ten-digit form with an extra digit' => ['84014560080'],
]);

it('rejects the simultaneous RČ+ month and EČP day offsets as an invalid date', function (string $value): void {
    // ČSSZ test 5 rejects this combination for either sex. Both constructed
    // values have a real underlying March 15, a serial above 6000 and pass mod 11.
    expect(UnsupportedIdentifiers::classify(CzRc::class, $value))->toBeNull()
        ->and(CzRc::check($value))->toBe(\Stdnum\GenericInvalidReason::InvalidDate);
})->with(['male month +20' => '8523556129', 'female month +70' => '8573556123']);

it('recognises the lowercase control of a Finnish electronic identification number', function (): void {
    // FI henkilötunnus (HETU) provenance, explicit century, future-birth-date rule: 12345678 mod 31 is 21, whose control character is N.
    expect(UnsupportedIdentifiers::classify(FiHetu::class, '12345678n')['id'] ?? null)->toBe('fi-satu');
});

it('recognises a full Hungarian adószám with its HU presentation prefix', function (): void {
    expect(UnsupportedIdentifiers::classify(HuVat::class, 'HU10000001242')['id'] ?? null)->toBe('hu-adoszam-full');
});

it('recognises the last day of December in both historical Luxembourg matricule check series', function (string $value): void {
    // RGD of 16 March 1994, Article 1 (docs/reference/lu.md#lu-matricule-provenance). Each synthetic control 9 belongs to only one series.
    expect(UnsupportedIdentifiers::classify(LuMatricule::class, $value)['id'] ?? null)->toBe('lu-historical-matricule');
})->with([
    'series 1 with remainder 2' => ['19751231299'],
    'series 2 with remainder 3' => ['19751231249'],
]);

it('recognises Northern Ireland VAT from the EU dispatcher with the offset-55 check', function (): void {
    // EU VAT / National GB VAT structural formation: the synthetic body's weighted sum is 147, and 147 + 89 + 55 = 291.
    expect(UnsupportedIdentifiers::classify(EuVat::class, 'XI234567889')['id'] ?? null)->toBe('xi-vat');
});

it('recognises the spaced and externally padded presentations of a thirteen-digit UK taxpayer reference', function (string $value): void {
    expect(UnsupportedIdentifiers::classify(Utr::class, $value)['id'] ?? null)->toBe('gb-utr-long-presentation');
})->with([
    'visual space between the service prefix and ten-digit body' => ['000 2234567890'],
    'leading tab and trailing carriage return' => ["\t0002234567890\r"],
]);

it('recognises Northern Ireland VAT with exterior ASCII whitespace in the GB context', function (): void {
    // The BMF worked MOD97 body has weighted sum 100 and control 94 (National GB VAT structural formation).
    expect(UnsupportedIdentifiers::classify(GbVat::class, "\tXI434031494\r")['id'] ?? null)->toBe('gb-xi-vat-context');
});
