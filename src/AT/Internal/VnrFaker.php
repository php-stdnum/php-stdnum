<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AT\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;
use Stdnum\AT\Vnr;
use Stdnum\Support\Fake;

/** @internal Ordinary DDMMYY subset; it carries no century or sex discriminator. */
final class VnrFaker
{
    public static function build(?DateTimeImmutable $birthDate, ?int $seed, ?DateTimeImmutable $now): Vnr
    {
        $now = Fake::today($now);
        $first = new DateTimeImmutable('1800-01-01', new DateTimeZone('UTC'));
        $last = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'Versicherungsnummer');
            if ($birthDate < $first || $birthDate > $last) {
                throw new InvalidArgumentException('Versicherungsnummer Faker takes ordinary dates from 1800-01-01 to 2099-12-31.');
            }
        } elseif ($now < $first) {
            throw new InvalidArgumentException('Versicherungsnummer Faker has no supported birth date at this reference day.');
        }
        $last = min($last, $now);

        $rng = Fake::rng($seed);
        $birthDate ??= $first->modify('+'.$rng->nextInt(0, (int) $first->diff($last)->days).' days');
        $date = $birthDate->format('dmy');
        $start = (string) $rng->nextInt(10, 99);
        $candidates = [];
        // A fixed two-digit prefix always has at least nine usable serials:
        // varying the third digit with weight 9 gives ten different residues mod 11.
        for ($lastDigit = 0; $lastDigit <= 9; $lastDigit++) {
            $serial = $start.$lastDigit;
            $check = Weighted::sum($serial.$date, [3, 7, 9, 5, 8, 4, 2, 1, 6]) % 11;
            if ($check !== 10) {
                $candidates[] = $serial.$check.$date;
            }
        }

        return new Vnr($candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
}
