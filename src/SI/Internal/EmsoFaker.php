<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;
use Stdnum\SI\Emso;
use Stdnum\Support\Fake;

/** @internal Complete dates 1900..2099, ordinary register 50; Uredba OIŠ arts. 3-4. */
final class EmsoFaker
{
    public static function build(?DateTimeImmutable $birthDate, ?string $sex, ?int $seed, ?DateTimeImmutable $now): Emso
    {
        if ($sex !== null && $sex !== 'male' && $sex !== 'female') {
            throw new InvalidArgumentException('EMŠO Faker sex must be male or female.');
        }
        $now = Fake::today($now);
        $from = new DateTimeImmutable('1900-01-01', new DateTimeZone('UTC'));
        $until = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        if ($now < $from) {
            throw new InvalidArgumentException('EMŠO Faker requires a reference day on or after 1900-01-01.');
        }
        if ($now < $until) {
            $until = $now;
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'EMŠO');
            if ($birthDate < $from || $birthDate > $until) {
                throw new InvalidArgumentException('EMŠO Faker birthDate must be in 1900-2099 and not after now.');
            }
        }

        $rng = Fake::rng($seed);
        $sex ??= $rng->nextInt(0, 1) === 0 ? 'male' : 'female';
        $birthDate ??= $from->modify('+'.$rng->nextInt(0, (int) $from->diff($until)->days).' days');
        $prefix = $birthDate->format('dm').sprintf('%03d', (int) $birthDate->format('Y') % 1000).'50';
        $serialPrefix = $rng->nextInt(0, 49) + ($sex === 'female' ? 50 : 0);
        $prefix .= sprintf('%02d', $serialPrefix);

        // The last serial digit has weight 2, invertible mod 11; at most one of
        // these ten endings has the unavailable remainder 1, so at least 9 remain.
        $candidates = [];
        for ($last = 0; $last <= 9; $last++) {
            $body = $prefix.$last;
            $check = (11 - Weighted::sum($body, [7, 6, 5, 4, 3, 2, 7, 6, 5, 4, 3, 2]) % 11) % 11;
            if ($check !== 10) {
                $candidates[] = $body.$check;
            }
        }

        return new Emso($candidates[$rng->nextInt(0, count($candidates) - 1)], $now);
    }
}
