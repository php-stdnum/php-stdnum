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
use Stdnum\SE\Samordningsnummer;
use Stdnum\Support\Fake;

/** @internal Complete-date, historical-compatible SKV 707 subset (docs/reference/se.md#se-samordningsnummer-provenance). */
final class SamordningsnummerFaker
{
    public static function build(?DateTimeImmutable $birthDate, ?string $sex, ?int $seed, ?DateTimeImmutable $now): Samordningsnummer
    {
        $now = Fake::today($now);
        if ($sex !== null && $sex !== 'male' && $sex !== 'female') {
            throw new InvalidArgumentException('Samordningsnummer Faker sex must be exactly male or female.');
        }
        $first = new DateTimeImmutable('1800-01-01', new DateTimeZone('UTC'));
        $last = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        $last = $now < $last ? $now : $last;
        if ($last < $first) {
            throw new InvalidArgumentException('Samordningsnummer Faker has no complete birth date on or before now in 1800-2099.');
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'samordningsnummer');
            if ($birthDate < $first || $birthDate > $last) {
                throw new InvalidArgumentException('Samordningsnummer Faker birth date must be in 1800-2099.');
            }
        }

        // Refuse every impossible request before RNG creation. The serial subset
        // is sourced for this identifier by SKV 707, not inherited from personnummer.
        $rng = Fake::rng($seed);
        $sex ??= $rng->nextInt(0, 1) === 0 ? 'male' : 'female';
        $birthDate ??= $first->modify('+'.$rng->nextInt(0, (int) $first->diff($last)->format('%a')).' days');
        $serial = $sex === 'male' ? 2 * $rng->nextInt(0, 499) + 1 : 2 * $rng->nextInt(1, 499);
        $fields = $birthDate->format('ym').sprintf('%02d%03d', (int) $birthDate->format('j') + 60, $serial);

        return new Samordningsnummer($birthDate->format('Y').substr($fields, 2).Luhn::checkDigit($fields), $now);
    }
}
