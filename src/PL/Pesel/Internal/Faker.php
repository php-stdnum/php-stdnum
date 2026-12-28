<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Pesel\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\PL\Pesel\Enum\Sex;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Support\Fake;
use Stdnum\Support\Random;

/**
 * @internal
 *
 * Generates valid PESELs on the shared `Random` (mulberry32) — the single
 * seeded source used by every `Fakeable` number type, so `fake(seed:)` is
 * deterministic and uniform across the library.
 *
 * The generated birth date is always on or before `now`, so the encoded century
 * band is one of the past bands; a future birth date is refused (future-date check). The
 * month-offset bands cover 1800–2299, so a birth date outside them — or an age
 * window holding none inside them — is refused before the first draw, with an
 * `InvalidArgumentException` like every faker's impossible request (docs/development/architecture.md#deterministic-generation-and-time).
 *
 * Call order (fixed for determinism per seed): sex → birth date → serial →
 * sex digit. Supplying an option skips the corresponding draw.
 */
final class Faker
{
    /** The earliest birth date a PESEL carries: band 4 (month + 80) covers the 1800s. */
    private const EARLIEST_BIRTH_DATE = '1800-01-01';

    /** The latest birth date a PESEL carries: band 3 (month + 60) covers the 2200s, and no band a later century. */
    private const LATEST_BIRTH_DATE = '2299-12-31';

    public static function build(
        ?Sex $sex = null,
        ?int $minAge = null,
        ?int $maxAge = null,
        ?DateTimeImmutable $birthDate = null,
        ?int $seed = null,
        ?DateTimeImmutable $now = null,
    ): Pesel {
        $now = Fake::today($now);
        [$minAge, $maxAge] = Fake::resolveAgeRange($minAge, $maxAge);

        // Everything up to Fake::rng() decides, before the first draw, whether any
        // seed can satisfy the request (docs/development/architecture.md#deterministic-generation-and-time).
        $carries = static fn (DateTimeImmutable $date): bool => self::carries($date, $now);

        if ($birthDate !== null) {
            $chosen = Fake::explicitBirthDate($birthDate, $now, 'PESEL');
            if (! $carries($chosen)) {
                throw new InvalidArgumentException(sprintf(
                    'Faker cannot produce a PESEL for year %d (out of supported 1800-2299 range).',
                    (int) $chosen->format('Y'),
                ));
            }
            $drawBirthDate = static fn (Random $rng): DateTimeImmutable => $chosen;
        } else {
            $window = Fake::carriedAgeWindow(
                $now,
                $minAge,
                $maxAge,
                new DateTimeImmutable(self::EARLIEST_BIRTH_DATE, new DateTimeZone('UTC')),
                new DateTimeImmutable(self::LATEST_BIRTH_DATE, new DateTimeZone('UTC')),
                $carries,
            ) ?? throw new InvalidArgumentException(sprintf(
                'Faker cannot produce a PESEL whose age at now=%s is in [%d, %d]: no birth date in that window can be encoded (it carries births from %s to %s).',
                $now->format('Y-m-d'),
                $minAge,
                $maxAge,
                self::EARLIEST_BIRTH_DATE,
                self::LATEST_BIRTH_DATE,
            ));
            $drawBirthDate = static fn (Random $rng): DateTimeImmutable => Fake::carriedBirthDateInAgeRange($rng, $now, $minAge, $maxAge, $window, $carries);
        }

        $rng = Fake::rng($seed);

        // Draw sex, date, serial, then sex digit. An explicit birth date
        // skips the date draw. The PHPDoc of Fake::carriedBirthDateInAgeRange() describes
        // how an age window is limited to the dates that a PESEL can encode.
        $sex ??= $rng->nextInt(0, 1) === 0 ? Sex::Male : Sex::Female;
        $birthDate = $drawBirthDate($rng);

        $serial = $rng->nextInt(0, 999);
        // The parity of the 10th digit encodes sex (odd → male, even → female);
        // draw a digit of the required parity from {1,3,5,7,9} or {0,2,4,6,8}.
        $sexDigit = 2 * $rng->nextInt(0, 4) + ($sex === Sex::Male ? 1 : 0);

        return new Pesel(self::encode($birthDate, $serial, $sexDigit), $now);
    }

    /**
     * Whether a PESEL carries this birth date: the number built for it is valid at
     * `$now` and reads back as the same date. The validator decides.
     */
    private static function carries(DateTimeImmutable $date, DateTimeImmutable $now): bool
    {
        $read = Pesel::tryParse(self::encode($date, 0, 0), $now);

        return $read !== null && $read->birthDate->format('Y-m-d') === $date->format('Y-m-d');
    }

    /**
     * The PESEL for these fields: the inverse of DateParser's decode band, which
     * folds the century into the month field. Only a date {@see carries()}
     * accepted reaches the number returned to the caller, so its year is
     * 1800–2299.
     */
    private static function encode(DateTimeImmutable $date, int $serial, int $sexDigit): string
    {
        $year = (int) $date->format('Y');

        $offset = match (intdiv($year, 100)) {
            18 => 80,   // 1800s → band 4
            19 => 0,    // 1900s → band 0
            20 => 20,   // 2000s → band 1
            21 => 40,   // 2100s → band 2
            default => 60, // 2200s → band 3
        };

        $first10 = sprintf(
            '%02d%02d%02d%03d%d',
            $year % 100,
            (int) $date->format('n') + $offset,
            (int) $date->format('d'),
            $serial,
            $sexDigit,
        );

        return $first10.Checksum::compute($first10);
    }
}
