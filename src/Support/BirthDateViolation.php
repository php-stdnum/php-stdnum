<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * Why a decoded (year, month, day) triple failed {@see BirthDate::check()}.
 *
 * Both cases map to an "invalid date" for callers, but they are kept distinct
 * so each number type can phrase its own diagnostic message (an impossible
 * calendar date reads differently from a date that is merely in the future).
 *
 * @internal
 */
enum BirthDateViolation
{
    /** `checkdate()` rejected the triple: no such day exists (e.g. Feb 30, month 13, 1900-02-29). */
    case NotACalendarDate;

    /** A real calendar date, but strictly after the reference `now` (the future-date rule). */
    case InFuture;
}
