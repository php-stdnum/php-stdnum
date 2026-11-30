<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Algorithm\Luhn;
use Stdnum\Algorithm\Verhoeff;
use Stdnum\LU\Matricule;
use Stdnum\Support\Fake;

/** @internal Complete Gregorian birth-date subset of RGD 28 November 2013 Art. 1/3. */
final class MatriculeFaker
{
    public static function build(?DateTimeImmutable $birthDate, ?int $seed, ?DateTimeImmutable $now): Matricule
    {
        $now = Fake::today($now);
        $from = new DateTimeImmutable('0001-01-01', new DateTimeZone('UTC'));
        $until = new DateTimeImmutable('9999-12-31', new DateTimeZone('UTC'));
        if ($now < $from) {
            throw new InvalidArgumentException('Faker cannot produce a complete-date matricule before year 0001.');
        }
        if ($now < $until) {
            $until = $now;
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'matricule');
            if ($birthDate < $from || $birthDate > $until) {
                throw new InvalidArgumentException('Faker matricule birthDate must be in 0001-01-01 through 9999-12-31 and not after now.');
            }
        }

        // All refusals precede the first draw. Draw order: date (unless supplied), serial.
        $rng = Fake::rng($seed);
        $birthDate ??= $from->modify('+'.$rng->nextInt(0, (int) $from->diff($until)->days).' days');
        $base = $birthDate->format('Ymd').sprintf('%03d', $rng->nextInt(0, 999));

        // Both controls cover the SAME eleven digits; C1 is outside C2's payload.
        return new Matricule($base.Luhn::checkDigit($base).Verhoeff::checkDigit($base), $now);
    }
}
