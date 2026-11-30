<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The shared calendar-validity + future-date check (not-after-now) check that every
 * number type embedding a birth date performs, once each number has decoded its
 * own encoding to a plain `(year, month, day)` triple (RO from the S-digit
 * century, PL from the month-offset band).
 *
 * `check()` owns only the mechanism common to all of them: a real-calendar test
 * (`checkdate`), midnight-UTC construction, and the "not after today" rule with
 * `now` defaulting to the current UTC time — so the future guard is active by
 * default, not only when a reference is injected. It returns a value object; the
 * caller maps a failure to its own exception, reason enum and message, keeping
 * that policy local.
 *
 * **The comparison is between calendar dates, not instants.** A birth date
 * encoded in an identifier is a civil date: Poland's PESEL register description
 * and Romania's OUG 97/2005 art. 14 both define the field as the date of birth,
 * and neither attaches a time or a zone. "Today" is therefore read off `$now` in
 * whatever zone `$now` carries, and the two civil dates are compared in year,
 * month and day order. {@see $date} remains a midnight-UTC `DateTimeImmutable` purely as a
 * canonical carrier for callers — it is not what the future rule is decided on.
 *
 * @internal
 */
final class BirthDate
{
    private function __construct(
        /** The midnight-UTC date. Non-null whenever the triple is a real calendar date — including a future one; null only for {@see BirthDateViolation::NotACalendarDate}. */
        #[\SensitiveParameter] public readonly ?DateTimeImmutable $date,
        /** Null when valid; otherwise which rule the triple broke. */
        public readonly ?BirthDateViolation $violation,
        /** The resolved reference `now` used for the future check (the caller reuses it in diagnostics). */
        public readonly DateTimeImmutable $reference,
    ) {
    }

    public function isValid(): bool
    {
        return $this->violation === null;
    }

    /**
     * Validate a decoded calendar date and apply the future-date rule.
     *
     * @param int                    $year  Fully-resolved year (the caller has already applied its century logic).
     * @param int                    $month 1–12 (as decoded; out-of-range values are rejected as NotACalendarDate).
     * @param int                    $day   1–31 (as decoded).
     * @param ?DateTimeImmutable     $now   Reference "today"; defaults to the current UTC time.
     */
    public static function check(#[\SensitiveParameter] int $year, #[\SensitiveParameter] int $month, #[\SensitiveParameter] int $day, ?DateTimeImmutable $now = null): self
    {
        $reference = $now ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if (! checkdate($month, $day, $year)) {
            return new self(null, BirthDateViolation::NotACalendarDate, $reference);
        }

        $date = (new DateTimeImmutable('1970-01-01', new DateTimeZone('UTC')))->setDate($year, $month, $day);

        // checkdate admits positive years through 32767. Ymd compares these dates
        // numerically across year widths. Read the reference's native local fields
        // even when its class overrides format() for presentation.
        if ($date->format('Ymd') > date_format($reference, 'Ymd')) {
            return new self($date, BirthDateViolation::InFuture, $reference);
        }

        return new self($date, null, $reference);
    }
}
