<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BG\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;
use Stdnum\BG\Egn;
use Stdnum\Support\Fake;

/** @internal Complete dates; GRAO ordinance RD-02-20-9, art.104. */
final class EgnFaker
{
    public static function build(?DateTimeImmutable $birthDate, ?string $sex, ?int $seed, ?DateTimeImmutable $now): Egn
    {
        $now = Fake::today($now);
        if ($sex !== null && $sex !== 'male' && $sex !== 'female') {
            throw new InvalidArgumentException('EGN Faker sex must be male or female.');
        }
        $first = new DateTimeImmutable('1800-01-01', new DateTimeZone('UTC'));
        $last = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        if ($now < $last) {
            $last = $now;
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'EGN');
        }
        if ($last < $first || ($birthDate !== null && ($birthDate < $first || $birthDate > $last))) {
            throw new InvalidArgumentException('EGN Faker requires a nonfuture complete date in 1800-2099.');
        }

        $rng = Fake::rng($seed);
        $birthDate ??= $first->modify('+'.$rng->nextInt(0, (int) $first->diff($last)->days).' days');
        $sex ??= $rng->nextInt(0, 1) === 0 ? 'male' : 'female';
        $year = (int) $birthDate->format('Y');
        $offset = $year < 1900 ? 20 : ($year >= 2000 ? 40 : 0);
        $counter = 2 * $rng->nextInt(0, 499) + ($sex === 'male' ? 0 : 1);
        $body = sprintf('%02d%02d%02d%03d', $year % 100, (int) $birthDate->format('n') + $offset, (int) $birthDate->format('j'), $counter);
        $remainder = Weighted::sum($body, [2, 4, 8, 5, 10, 9, 7, 3, 6]) % 11;

        return new Egn($body.($remainder === 10 ? 0 : $remainder), $now);
    }
}
