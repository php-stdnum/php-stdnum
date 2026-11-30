<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The wall clock, as one named seam.
 *
 * This is the third of the library's "defaults to now" primitives, alongside
 * {@see BirthDate::check()} (the shared reference date) and
 * {@see Fake::today()} (the faker's reference date). Like them it exists so that
 * a public operation whose answer depends on the current moment has exactly one
 * place to get it, and so that `phpstan-clock.neon` can enumerate every such
 * place by name (docs/development/architecture.md#deterministic-generation-and-time).
 *
 * Resolve the instant once per public operation. Passing it to every nested
 * calculation prevents contradictory answers at midnight. Age and eligibility
 * queries on a long-lived object therefore use the time of the query. A caller
 * supplying an instant causes no clock read. See phpstan-clock.neon for the
 * permitted clock entry points.
 *
 * @internal
 */
final class Clock
{
    /**
     * The caller's reference instant, or the current UTC moment when none was
     * supplied.
     *
     * UTC is deliberate and matches every other seam here: a birth date encoded
     * in an identifier is a civil date with no zone ({@see BirthDate}), so the
     * reference must not silently acquire the server's local one.
     */
    public static function now(?DateTimeImmutable $at = null): DateTimeImmutable
    {
        return $at ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
