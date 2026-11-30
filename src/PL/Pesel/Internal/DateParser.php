<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Pesel\Internal;

use DateTimeImmutable;
use Stdnum\PL\Pesel\Exception\InvalidPeselException;
use Stdnum\Support\BirthDate;
use Stdnum\Support\BirthDateViolation;

/**
 * @internal
 *
 * Decodes the YYMMDD positions of a PESEL into a concrete birth date. Caller
 * must have validated format (11 numeric digits) before invoking.
 *
 * The century is encoded in the month via an offset band (`intdiv(mm, 20)`):
 *   band 0 (mm 01-12) → 1900s
 *   band 1 (mm 21-32) → 2000s
 *   band 2 (mm 41-52) → 2100s
 *   band 3 (mm 61-72) → 2200s
 *   band 4 (mm 81-92) → 1800s
 * Any encoded month outside those windows decodes to a real month of 0 or
 * 13-19, which `checkdate()` rejects as InvalidDate.
 */
final class DateParser
{
    public static function parse(
        #[\SensitiveParameter] string $pesel,
        ?DateTimeImmutable $now,
    ): ParsedDate {
        $yy = (int) substr($pesel, 0, 2);
        $encodedMonth = (int) substr($pesel, 2, 2);
        $dd = (int) substr($pesel, 4, 2);

        $band = intdiv($encodedMonth, 20);
        // A two-digit field gives band 0..4; the default is defensive only.
        $centuryBase = match ($band) {
            0 => 1900,
            1 => 2000,
            2 => 2100,
            3 => 2200,
            4 => 1800,
            default => throw InvalidPeselException::invalidDate($pesel, 'the encoded month is out of range.'),
        };

        $month = $encodedMonth - $band * 20;
        $year = $centuryBase + $yy;

        // Calendar validity + future-date check are the shared mechanism (see
        // Stdnum\Support\BirthDate); the messages/reason stay PESEL-specific.
        // The future guard is active by default because BirthDate defaults the
        // reference to the current time — it bites the 2100s/2200s bands, which
        // are always future today.
        $birthDate = BirthDate::check($year, $month, $dd, $now);
        $date = $birthDate->date;

        if ($date === null) {
            throw InvalidPeselException::invalidDate($pesel, 'YYMMDD does not decode to a valid date.');
        }

        if ($birthDate->violation === BirthDateViolation::InFuture) {
            throw InvalidPeselException::invalidDate($pesel, 'the birth date is in the future relative to the reference date.');
        }

        return new ParsedDate(
            date: $date,
            century: intdiv($year, 100) + 1,
        );
    }
}
