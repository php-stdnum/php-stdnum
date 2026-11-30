<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use DateTimeImmutable;

/**
 * The birth-year / century resolution shared by the two Swedish identity numbers —
 * the personnummer ({@see \Stdnum\SE\Personnummer}) and the samordningsnummer
 * ({@see \Stdnum\SE\Samordningsnummer}), which share a presentation and a century
 * convention. For the explicit twelve-digit form the century is given; for the
 * ten-digit short form it is resolved **most-recent-non-future** (try the 2000s
 * reading, then the 1900s), and the `+` separator then reads one century further
 * back (age 100+) at **year** granularity — folkbokföringslagen (1991:481) §18:
 * the marker flips "det år en person fyller 100 år", the calendar year the holder
 * turns 100, not their exact 100th birthday. Subtracting 100 from the
 * date-resolved base would double-count the partial current year — the bug this
 * mechanism was fixed for; it computes the centenarian century from the reference
 * year directly instead.
 *
 * Mechanism only, policy local (docs/development/architecture.md#portability-and-shared-primitives). What "usable" means for a candidate year
 * is the caller's **date-domain policy**, passed in as `$usable`: the personnummer
 * requires a real, non-future Gregorian date; the samordningsnummer accepts its
 * administrative non-calendar forms (`MM = 00`, `DD = 00`, and impossible days the
 * authority publishes) on the year alone (docs/reference/se.md#se-coordination-date-domain). The helper returns the resolved
 * year as a **value**, or `null` when no usable year exists — each caller maps
 * `null` to its own `invalidDate`. se.personnummer.
 *
 * @internal
 */
final class SwedishIdentityNumber
{
    /**
     * Resolve the four-digit birth year, or `null` when no usable one exists.
     *
     * @param  string  $digits  the ten- or twelve-digit core (no separator).
     * @param  bool  $plus  the `+` centenarian marker was present.
     * @param  DateTimeImmutable  $now  the already-resolved reference instant. It is
     *   required (never null) so this mechanism reads no clock of its own: the
     *   public constructor resolves the reference once and threads it here, keeping
     *   the whole construction to a single clock read.
     * @param  callable(int): bool  $usable  the caller's date-domain predicate:
     *   whether a candidate four-digit year is acceptable for this value's month
     *   and day.
     */
    public static function resolveYear(#[\SensitiveParameter] string $digits, #[\SensitiveParameter] bool $plus, DateTimeImmutable $now, #[\SensitiveParameter] callable $usable): ?int
    {
        if (strlen($digits) === 12) {
            $year = (int) substr($digits, 0, 4);

            return $usable($year) ? $year : null;
        }

        $yy = (int) substr($digits, 0, 2);

        $year = null;
        foreach ([2000 + $yy, 1900 + $yy] as $candidate) {
            if ($usable($candidate)) {
                $year = $candidate;
                break;
            }
        }

        if ($year === null) {
            return null;
        }

        if ($plus) {
            $refYear = (int) date_format($now, 'Y');
            // The earliest four-digit year with this suffix is 00YY, so the reference must be at least 100 + YY.
            // Once 10000 + YY turns 100, the selected year no longer fits YYYY.
            if ($refYear < 100 + $yy || $refYear >= 10_100 + $yy) {
                return null;
            }

            $limit = $refYear - 100;
            $year = intdiv($limit, 100) * 100 + $yy;
            if ($year > $limit) {
                $year -= 100;
            }
            if (! $usable($year)) {
                return null;
            }
        }

        return $year;
    }
}
