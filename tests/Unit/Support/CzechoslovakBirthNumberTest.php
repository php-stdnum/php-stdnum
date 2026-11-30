<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Support\CzechoslovakBirthNumber;

/**
 * Unit tests for the two GENUINELY shared Czechoslovak RČ mechanics (Portability and shared primitives
 * "share mechanism, not policy"). Both vectors are derived from the
 * primary texts, never from a consumer:
 *
 *  - year seam: Czech ČSSZ *Standardní kontrola rodného čísla* ("délka koncovky
 *    = 3 … ROK > 53 → 18RR jinak 19RR; délka koncovky = 4 … ROK > 53 → 19RR
 *    jinak 20RR") and Slovak Act 301/1995 §2(4)–(5) (nine-digit ⇔ born ≤ 1953,
 *    ten-digit ⇔ born ≥ 1954);
 *  - checksum: ČSSZ test 12 and Act 301/1995 §2(5) — the WHOLE ten-digit number
 *    divisible by 11, with no historical mod-10 exception.
 *
 * All country-specific policy (month bands, the `000` serial, reason mapping,
 * future-birth-date rule) lives in CZ\Rc / SK\Rc and is tested there, not here.
 */
it('resolves the 9-digit year with the 1800/1900 seam at YY=53/54 (ČSSZ; Act 301/1995 §2(4))', function (int $yy, int $year): void {
    expect(CzechoslovakBirthNumber::resolveYear($yy, 9))->toBe($year);
})->with([
    'YY=00 -> 1900' => [0, 1900],
    'YY=53 -> 1953 (last 19YY)' => [53, 1953],
    'YY=54 -> 1854 (first 18YY)' => [54, 1854],
    'YY=59 -> 1859' => [59, 1859],
    'YY=99 -> 1899' => [99, 1899],
]);

it('resolves the 10-digit year with the 2000/1900 seam at YY=53/54 (ČSSZ; Act 301/1995 §2(5))', function (int $yy, int $year): void {
    expect(CzechoslovakBirthNumber::resolveYear($yy, 10))->toBe($year);
})->with([
    'YY=00 -> 2000' => [0, 2000],
    'YY=53 -> 2053 (still 20YY)' => [53, 2053],
    'YY=54 -> 1954 (first 19YY, the ten-digit floor)' => [54, 1954],
    'YY=99 -> 1999' => [99, 1999],
]);

it('accepts a ten-digit number divisible by 11 as checksum-OK (ČSSZ test 12; Act 301/1995 §2(5))', function (string $ten): void {
    expect(CzechoslovakBirthNumber::checksumOk($ten))->toBeTrue();
})->with([
    '7103194175 (valid RČ, whole % 11 = 0)' => ['7103194175'],
    '7153192750 (female +50, whole % 11 = 0)' => ['7153192750'],
    '0000000011 (= 11, divisible)' => ['0000000011'],
]);

it('rejects a ten-digit number not divisible by 11 — including the retired mod-10 exception', function (string $ten): void {
    expect(CzechoslovakBirthNumber::checksumOk($ten))->toBeFalse();
})->with([
    '7103194176 (one off the valid check digit)' => ['7103194176'],
    // The historical "first-nine mod 11 == 10 -> check digit 0" form: the whole
    // number leaves remainder 1, so the current authority rule rejects it.
    '8501010090 (whole % 11 = 1)' => ['8501010090'],
    '1234567890 (whole % 11 = 6)' => ['1234567890'],
]);

it('the checksum is exact for a large all-nines string (32-bit-safe decimal fold)', function (): void {
    // 9999999999 % 11 = 0 (ten nines are divisible by 11); verifies the string
    // modulo does not overflow a 32-bit int.
    expect(CzechoslovakBirthNumber::checksumOk('9999999999'))->toBeTrue()
        ->and(CzechoslovakBirthNumber::checksumOk('9999999998'))->toBeFalse();
});
