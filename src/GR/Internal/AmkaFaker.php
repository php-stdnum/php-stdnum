<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GR\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Algorithm\Luhn;
use Stdnum\GR\Amka;
use Stdnum\Support\Fake;

/** @internal Complete-date projection, positive counter and Luhn (docs/reference/gr.md#gr-amka-provenance). */
final class AmkaFaker
{
    public static function build(?DateTimeImmutable $birthDate, ?int $seed, ?DateTimeImmutable $now): Amka
    {
        $now = Fake::today($now);
        $first = new DateTimeImmutable('1900-01-01', new DateTimeZone('UTC'));
        $last = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        if ($now < $last) {
            $last = $now;
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'AMKA');
        }
        if ($last < $first || ($birthDate !== null && ($birthDate < $first || $birthDate > $last))) {
            throw new InvalidArgumentException('AMKA Faker requires a nonfuture complete date in 1900-2099.');
        }

        $rng = Fake::rng($seed);
        $birthDate ??= $first->modify('+'.$rng->nextInt(0, (int) $first->diff($last)->days).' days');
        // YY is a projection of the supplied date; it contains no century marker.
        $body = $birthDate->format('dmy').sprintf('%04d', $rng->nextInt(1, 9999));

        return new Amka($body.Luhn::checkDigit($body));
    }
}
