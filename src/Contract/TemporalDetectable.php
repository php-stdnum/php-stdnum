<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

use DateTimeImmutable;

/**
 * A {@see Detectable} whose verdict depends on the current time — a birth date it
 * rejects as future, or a sliding-window century it resolves against "now" — and
 * that therefore accepts an injectable reference instant on its detection entry
 * point.
 *
 * This interface lets {@see \Stdnum\Detection\Detector}
 * resolve ONE reference instant per `detect()` call and thread it to every
 * date-bearing candidate. Without it the detector calls the plain
 * `Detectable::tryParse(string)` and each candidate reads the wall clock on its
 * own — up to eleven reads in a single `detect()`, which two calls a millisecond
 * apart across midnight can disagree on. A type that does not implement this is
 * time-independent, so the detector needs to tell it nothing.
 */
interface TemporalDetectable extends Detectable
{
    /**
     * Parse for detection at an explicit reference instant: the validated value
     * object, or null when the input is not a valid instance of this number type
     * as of $now (defaulting to the current time when the detector passes null).
     */
    public static function tryParse(string $value, ?DateTimeImmutable $now = null): ?self;
}
