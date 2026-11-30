<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Internal;

use DateTimeImmutable;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;
use Stdnum\Support\BirthDate;
use Stdnum\Support\BirthDateViolation;

/**
 * @internal
 *
 * Parses the S/YY/MM/DD positions of a CNP candidate into a concrete birth
 * date plus derived flags. Caller must have validated format (13 numeric
 * digits) before invoking.
 *
 * S → century mapping:
 *   1,2 → 1900-1999 (M, F)
 *   3,4 → 1800-1899 (M, F)  ← historical
 *   5,6 → 2000-2099 (M, F)
 *   7,8 → ambiguous century (foreign resident)
 *   0,9 → invalid — 9 is the ANAF non-resident NIF, a different identifier
 *         entirely (Stdnum\RO\Nif); see ro.nif
 *
 * Ambiguous century (S=7,8): no marker distinguishes 19YY from 20YY, so both
 * readings are evaluated as FULL DATES in descending recency and the first that
 * is a real calendar date not after $now is selected. Selecting on the year
 * alone would be wrong: for a 31-Dec-YY in the current year it would fix on the
 * future 20YY reading and reject the number instead of trying the valid 19YY.
 *
 * A resolved birth date after the supplied reference instant returns InvalidDate.
 */
final class DateParser
{
    public static function parse(
        #[\SensitiveParameter] string $cnp,
        ?DateTimeImmutable $now,
    ): ParsedDate {
        $s = (int) $cnp[0];
        $yy = (int) substr($cnp, 1, 2);
        $mm = (int) substr($cnp, 3, 2);
        $dd = (int) substr($cnp, 5, 2);

        $gender = match ($s) {
            1, 3, 5, 7 => Gender::Male,
            2, 4, 6, 8 => Gender::Female,
            9 => throw InvalidCnpException::invalidGender(
                $cnp,
                'S=9 is the ANAF non-resident NIF, not a CNP: validate it with Stdnum\RO\Nif. '
                .'The Romania TIN sheet gives the CNP first digit as "In the range 1...8" and assigns 9 to the separate tax-administration identifier.',
            ),
            default => throw InvalidCnpException::invalidGender(
                $cnp,
                'S must be in {1..8}.',
            ),
        };

        $isHistorical = $s === 3 || $s === 4;
        $isForeignResident = $s === 7 || $s === 8;

        // $s is already narrowed to {1..8} by the gender match above (its 9 and
        // default arms throw), so these arms are exhaustive — no default needed. For
        // the ambiguous-century S∈{7,8} the resolver returns the most-recent
        // non-future reading, or null when neither reading is valid/non-future —
        // in which case we fall back to the 20YY reading so the BirthDate check
        // below surfaces the right InvalidDate reason (future vs non-calendar).
        $year = match ($s) {
            1, 2 => 1900 + $yy,
            3, 4 => 1800 + $yy,
            5, 6 => 2000 + $yy,
            7, 8 => self::resolveForeignResidentYear($yy, $mm, $dd, $now) ?? (2000 + $yy),
        };

        // Check the resolved calendar date against the reference instant.
        $birthDate = BirthDate::check($year, $mm, $dd, $now);
        $date = $birthDate->date;

        if ($date === null) {
            throw InvalidCnpException::invalidDate($cnp, 'YYMMDD does not form a valid date.');
        }

        if ($birthDate->violation === BirthDateViolation::InFuture) {
            throw InvalidCnpException::invalidDate($cnp, 'the birth date is in the future relative to the reference date.');
        }

        return new ParsedDate(
            date: $date,
            gender: $gender,
            century: intdiv($year, 100) + 1,
            isForeignResident: $isForeignResident,
            isHistorical: $isHistorical,
        );
    }

    /**
     * The 19YY reading of an ambiguous-century CNP (S∈{7,8}), or null when it is
     * not a real, non-future calendar date (or the CNP is not S=7/8). The caller
     * uses it when the reading {@see parse()} chose first is one a cross-field
     * rule rules out — the defunct sectors 47/48, which only a birth before their
     * 1979 abolition can carry.
     */
    public static function earlierForeignResidentReading(#[\SensitiveParameter] string $cnp, ?DateTimeImmutable $now): ?ParsedDate
    {
        $s = (int) $cnp[0];
        if ($s !== 7 && $s !== 8) {
            return null;
        }

        $year = 1900 + (int) substr($cnp, 1, 2);
        $birthDate = BirthDate::check($year, (int) substr($cnp, 3, 2), (int) substr($cnp, 5, 2), $now);
        if (! $birthDate->isValid() || $birthDate->date === null) {
            return null;
        }

        return new ParsedDate(
            date: $birthDate->date,
            gender: $s === 7 ? Gender::Male : Gender::Female,
            century: intdiv($year, 100) + 1,
            isForeignResident: true,
            isHistorical: false,
        );
    }

    /**
     * Resolve the birth year for an ambiguous-century CNP (S∈{7,8}). The two
     * readings 20YY and 19YY are tried MOST-RECENT-FIRST as full calendar dates,
     * and the first that is a real date not after `now` (future-date check) is returned.
     * Returns null when neither reading is a valid, non-future date, so the
     * caller can surface the appropriate InvalidDate reason.
     */
    public static function resolveForeignResidentYear(#[\SensitiveParameter] int $yy, #[\SensitiveParameter] int $mm, #[\SensitiveParameter] int $dd, ?DateTimeImmutable $now = null): ?int
    {
        foreach ([2000 + $yy, 1900 + $yy] as $candidateYear) {
            if (BirthDate::check($candidateYear, $mm, $dd, $now)->isValid()) {
                return $candidateYear;
            }
        }

        return null;
    }
}
