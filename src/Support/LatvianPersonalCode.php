<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use DateTimeImmutable;
use Stdnum\Algorithm\Weighted;

/**
 * The shared Latvian personal-code decode + check digit.
 *
 * A Latvian personas kods is eleven digits in one of two forms:
 *
 *  - the **old** form `DDMMYY C SSS K`: the first six digits are a `ddmmyy` birth
 *    date whose century comes from the seventh digit (`0 → 1800s, 1 → 1900s,
 *    2 → 2000s`), then a 3-digit serial and a check digit;
 *  - the **new** date-less form (issued since July 2017): the code **starts
 *    `3[2-9]`** (first digit `3`, second a random digit `2`–`9` — `32` in the
 *    common case, `33`–`39` for adoption/re-registration) and carries **no birth
 *    date and no check digit** — the statute (Fizisko personu reģistra likums,
 *    Art. 6(2)) makes every digit after the second randomly generated `0`–`9`,
 *    including the eleventh. There is nothing to verify beyond the structure.
 *
 * The legacy check digit over the first ten digits is `(1 + Σ wᵢ·dᵢ) mod 11 mod
 * 10` with weights `10,5,8,4,2,1,6,3,7,9`.
 *
 * This is the single source of that logic, shared by the Latvian VAT number
 * ({@see \Stdnum\LV\Vat}, whose personal forms reuse it) and the personas kods
 * ({@see \Stdnum\LV\PersonasKods}). Like {@see EstonianLithuanianCode} it exposes
 * the check-digit validity and the birth-date result **separately**, letting each
 * caller apply its own reason mapping and policy; the birth date is **null** for
 * the date-less new form. Callers **must not enforce `checkDigitValid` on the new
 * form** ({@see isDateless()}) — its eleventh digit is random, so enforcing a
 * checksum would reject ~90% of legally-issued codes (a false-negative that
 * python-stdnum and others carry; lv.vat). The calendar + future-date check test is
 * delegated to {@see BirthDate}.
 *
 * Precondition: `$digits` is an 11-digit numeric string. Callers dispatch on
 * length (and reject non-digits, and — for the VAT — the legal-entity form) before
 * calling.
 *
 * @internal
 */
final class LatvianPersonalCode
{
    /** Personal check-digit weights over the first ten digits. */
    private const CHECK_WEIGHTS = [10, 5, 8, 4, 2, 1, 6, 3, 7, 9];

    private function __construct(
        /** True when the personal check digit matches — independent of the date. */
        public readonly bool $checkDigitValid,
        /** The decoded birth date + calendar/future-date check result, or null for the date-less `32` form. */
        #[\SensitiveParameter] public readonly ?BirthDate $birthDate,
    ) {
    }

    /**
     * @param  string             $digits An 11-digit numeric code.
     * @param  ?DateTimeImmutable  $now    Reference "today" for future-date check; defaults to the current UTC time.
     */
    public static function check(#[\SensitiveParameter] string $digits, ?DateTimeImmutable $now = null): self
    {
        $checkDigitValid = self::checkDigit($digits) === $digits[10];

        $birthDate = null;
        if (! self::isDateless($digits)) {
            $day = (int) substr($digits, 0, 2);
            $month = (int) substr($digits, 2, 2);
            $year = 1800 + ((int) $digits[6]) * 100 + (int) substr($digits, 4, 2);
            $birthDate = BirthDate::check($year, $month, $day, $now);
        }

        return new self($checkDigitValid, $birthDate);
    }

    /**
     * True for the new date-less personal code (issued since July 2017), which
     * starts `3[2-9]` (first digit `3`, second `2`–`9`) and carries no birth date
     * and no check digit. A day of `30`/`31` (second digit `0`/`1`) is instead the
     * legacy dated form.
     */
    public static function isDateless(#[\SensitiveParameter] string $digits): bool
    {
        return $digits[0] === '3' && $digits[1] >= '2';
    }

    /**
     * The personal check digit over the first ten digits: `(1 + Σ wᵢ·dᵢ) mod 11
     * mod 10`.
     */
    public static function checkDigit(#[\SensitiveParameter] string $digits): string
    {
        return (string) ((1 + Weighted::sum($digits, self::CHECK_WEIGHTS)) % 11 % 10);
    }
}
