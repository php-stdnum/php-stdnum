<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Algorithm\Luhn;
use Stdnum\SE\Personnummer;
use Stdnum\Support\Fake;

/** @internal Complete-date, twelve-digit formation from SKV 704 (docs/reference/se.md#se-personnummer-provenance). */
final class PersonnummerFaker
{
    public static function build(
        ?DateTimeImmutable $birthDate = null,
        ?string $sex = null,
        ?int $seed = null,
        ?DateTimeImmutable $now = null,
    ): Personnummer {
        $now = Fake::today($now);
        if ($sex !== null && $sex !== 'male' && $sex !== 'female') {
            throw new InvalidArgumentException('Personnummer Faker sex must be exactly male or female.');
        }
        $first = new DateTimeImmutable('1800-01-01', new DateTimeZone('UTC'));
        $last = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        $last = $now < $last ? $now : $last;
        if ($last < $first) {
            throw new InvalidArgumentException('Personnummer Faker has no complete birth date on or before now in 1800-2099.');
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'personnummer');
            if ($birthDate < $first || $birthDate > $last) {
                throw new InvalidArgumentException('Personnummer Faker birth date must be in 1800-2099.');
            }
        }

        // All impossible requests have been refused before the PRNG is created.
        // Fixed draw order: omitted sex, omitted date, then the birth serial.
        $rng = Fake::rng($seed);
        $sex ??= $rng->nextInt(0, 1) === 0 ? 'male' : 'female';
        $birthDate ??= $first->modify('+'.$rng->nextInt(0, (int) $first->diff($last)->format('%a')).' days');
        $serial = $sex === 'male' ? 2 * $rng->nextInt(0, 499) + 1 : 2 * $rng->nextInt(1, 499);
        $body = $birthDate->format('ymd').sprintf('%03d', $serial);

        return new Personnummer($birthDate->format('Ymd').sprintf('%03d', $serial).Luhn::checkDigit($body), $now);
    }
}
