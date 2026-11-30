<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Internal;

use DateTimeImmutable;
use Stdnum\IT\CodiceFiscale\Enum\Sex;
use Stdnum\Support\BirthDate;

/**
 * @internal
 *
 * Decodes the birth date and sex from a canonicalized (omocodia-reversed)
 * Codice Fiscale, then delegates the calendar + future-date check check to the shared
 * {@see BirthDate} — the third caller after RO and PL.
 *
 * The month is a letter (A=Jan … T=Dec, non-sequential). The two day digits are
 * 01–31 for males and 41–71 for females (day + 40); the sex is read here and
 * the 40 offset removed.
 *
 * The two-digit year carries NO century marker (unlike RO's S-digit and PL's
 * month-offset, which encode it). Every two-digit year therefore has a valid
 * past reading, so we resolve to the most recent century that is not in the
 * future: prefer 2000+YY when it is a valid, non-future date, else 1900+YY —
 * which for any two-digit year is a valid past date. Consequently a structurally
 * valid CF always resolves and future-date check never rejects a resolvable year (for a
 * year with two past readings the 2000+YY one is returned as the most-recent
 * best guess, an inherent ambiguity).
 */
final class DateDecoder
{
    /**
     * The month letters, D.M. 23/12/1976 art. 5. Exposed because
     * {@see \Stdnum\IT\CodiceFiscale\CodiceFiscale::getBirthDateCandidates()}
     * re-decodes the month to enumerate the century readings (docs/development/architecture.md#deterministic-generation-and-time).
     */
    public const MONTH_LETTERS = 'ABCDEHLMPRST';

    public static function decode(#[\SensitiveParameter] string $canonical, ?DateTimeImmutable $now): DecodedDate
    {
        $yy = (int) substr($canonical, 6, 2);

        $monthIndex = strpos(self::MONTH_LETTERS, $canonical[8]);
        // The format regex guarantees a letter in this set; 0 is a defensive
        // fallback that BirthDate rejects as a non-calendar date.
        $month = $monthIndex === false ? 0 : $monthIndex + 1;

        $dayField = (int) substr($canonical, 9, 2);
        $sex = $dayField > 40 ? Sex::Female : Sex::Male;
        $day = $dayField > 40 ? $dayField - 40 : $dayField;

        // Try the most recent (2000+YY) reading first; keep it only if it is a
        // valid, non-future calendar date. Otherwise fall back to 1900+YY, which
        // is always in the past — so a resolvable year is never future-rejected.
        $recent = BirthDate::check(2000 + $yy, $month, $day, $now);
        if ($recent->isValid()) {
            return new DecodedDate($recent, $sex);
        }

        return new DecodedDate(BirthDate::check(1900 + $yy, $month, $day, $now), $sex);
    }
}
