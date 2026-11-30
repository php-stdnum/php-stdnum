<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Internal;

use BackedEnum;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\CountyKind;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\Support\Fake;
use Stdnum\Support\Random;

/**
 * @internal
 *
 * Generates valid CNPs. Algorithm relies on `Random` (mulberry32) for
 * deterministic seeded output that is bit-identical across supported PHP
 * runtimes. Without a seed, falls back to `mt_rand`.
 *
 * Defunct sectors (JJ ∈ {47, 48}) are never picked at random; pass
 * `county: "47"` to generate one — its birth date is then drawn before
 * 4 August 1979, or must be before it when passed as `birthDate`.
 *
 * A request no seed can satisfy is refused with an `InvalidArgumentException`
 * before the first draw (docs/development/architecture.md#deterministic-generation-and-time). A birth date is produced only if the CNP built
 * for it reads back as that date ({@see self::carries()}): the sex/century digit
 * covers 1800–2099, sectors 47/48 end on 3 August 1979, and S=7/8 carry no
 * century, so a foreign resident's number reads as its most recent non-future
 * century (docs/reference/ro.md#ro-cnp-provenance).
 */
final class Faker
{
    /** The earliest birth date a CNP carries: S=3/4 cover the 1800s. */
    private const EARLIEST_BIRTH_DATE = '1800-01-01';

    /** The latest birth date a CNP carries: S=5/6 cover the 2000s, and no digit covers a later century. */
    private const LATEST_BIRTH_DATE = '2099-12-31';

    public static function build(
        ?Gender $gender = null,
        ?int $minAge = null,
        ?int $maxAge = null,
        ?DateTimeImmutable $birthDate = null,
        ?string $county = null,
        ?bool $foreignResident = null,
        ?int $seed = null,
        ?DateTimeImmutable $now = null,
    ): Cnp {
        $now = Fake::today($now);
        [$minAge, $maxAge] = Fake::resolveAgeRange($minAge, $maxAge);
        $foreignResident ??= false;

        // Everything up to Fake::rng() decides, before the first draw, whether any
        // seed can satisfy the request (docs/development/architecture.md#deterministic-generation-and-time). The probe uses the requested sex
        // or the male digit, and the requested county or the first one the draw
        // could pick: neither changes which dates a CNP carries.
        $until = new DateTimeImmutable(self::LATEST_BIRTH_DATE, new DateTimeZone('UTC'));
        if ($county !== null) {
            $countyVo = Counties::find($county);
            if ($countyVo === null) {
                throw new InvalidArgumentException(sprintf('Faker received unknown county code "%s".', $county));
            }
            if ($countyVo->kind === CountyKind::DefunctSector) {
                $until = (new DateTimeImmutable(Counties::DEFUNCT_SECTOR_ABOLISHED_DATE, new DateTimeZone('UTC')))->modify('-1 day');
            }
        }
        $probeGender = $gender ?? Gender::Male;
        $probeCounty = $county ?? self::randomCountyCandidates()[0];
        $carries = static fn (DateTimeImmutable $date): bool => self::carries($date, $foreignResident, $probeGender, $probeCounty, $now);

        if ($birthDate !== null) {
            $chosen = Fake::explicitBirthDate($birthDate, $now, 'CNP');
            if (! $carries($chosen)) {
                throw self::cannotCarry($chosen, $foreignResident, $probeGender, $probeCounty, $county !== null, $until, $now);
            }
            $drawBirthDate = static fn (Random $rng): DateTimeImmutable => $chosen;
        } else {
            $window = Fake::carriedAgeWindow(
                $now,
                $minAge,
                $maxAge,
                new DateTimeImmutable(self::EARLIEST_BIRTH_DATE, new DateTimeZone('UTC')),
                $until,
                $carries,
            ) ?? throw self::cannotCarryAge($minAge, $maxAge, $foreignResident, $county, $until, $now);
            $drawBirthDate = static fn (Random $rng): DateTimeImmutable => Fake::carriedBirthDateInAgeRange($rng, $now, $minAge, $maxAge, $window, $carries);
        }

        $rng = Fake::rng($seed);

        // Draw gender, date, county, then sequence. An explicit birth date
        // skips the date draw. For an age window, Deterministic generation and time describes when
        // the shared helper samples the complete window and when it draws
        // from the interval that the CNP can encode.
        $gender ??= $rng->nextInt(0, 1) === 0 ? Gender::Male : Gender::Female;
        $birthDate = $drawBirthDate($rng);

        if ($county === null) {
            $candidates = self::randomCountyCandidates();
            $county = $candidates[$rng->nextInt(0, count($candidates) - 1)];
        }

        // The sequence NNN is drawn from the authority domain 001-999 (HG
        // 255/2024 Art. 153(6)(b)); 000 is never assigned, so it is excluded from
        // generation as well as validation.
        $nnn = $rng->nextInt(1, 999);

        return new Cnp(self::encode($birthDate, $foreignResident, $gender, $county, $nnn), now: $now);
    }

    /**
     * Whether a CNP carries this birth date: the number built for it (here with
     * sequence 001) is valid at `$now` and reads back as the same date. The
     * validator decides, so the faker can never emit a number that reads back as
     * another century (S=7/8) or that the county refuses (sectors 47/48).
     */
    private static function carries(DateTimeImmutable $date, bool $foreignResident, Gender $gender, string $county, DateTimeImmutable $now): bool
    {
        $read = Cnp::tryParse(self::encode($date, $foreignResident, $gender, $county, 1), now: $now);

        return $read !== null && $read->birthDate->format('Y-m-d') === $date->format('Y-m-d');
    }

    /**
     * The CNP for these fields. Only a date {@see carries()} accepted reaches the
     * number returned to the caller, so its year is 1800–2099.
     */
    private static function encode(DateTimeImmutable $date, bool $foreignResident, Gender $gender, string $county, int $nnn): string
    {
        $year = (int) $date->format('Y');
        $male = $gender === Gender::Male;

        $s = match (true) {
            $foreignResident => $male ? 7 : 8,
            intdiv($year, 100) === 18 => $male ? 3 : 4,
            intdiv($year, 100) === 19 => $male ? 1 : 2,
            default => $male ? 5 : 6, // the 2000s
        };

        $first12 = sprintf(
            '%d%02d%s%s%s%03d',
            $s,
            $year % 100,
            $date->format('m'),
            $date->format('d'),
            $county,
            $nnn,
        );

        return $first12.Checksum::compute($first12);
    }

    /**
     * The refusal for an explicit birth date no CNP carries, naming what the
     * number built for it does instead.
     */
    private static function cannotCarry(DateTimeImmutable $date, bool $foreignResident, Gender $gender, string $county, bool $countyRequested, DateTimeImmutable $until, DateTimeImmutable $now): InvalidArgumentException
    {
        $year = (int) $date->format('Y');
        if ($year < 1800 || $year > 2099) {
            return new InvalidArgumentException(sprintf(
                'Faker cannot produce a CNP for year %d (out of supported 1800-2099 range).',
                $year,
            ));
        }

        $value = self::encode($date, $foreignResident, $gender, $county, 1);
        $read = Cnp::tryParse($value, now: $now);
        $reason = Cnp::check($value, now: $now);

        return new InvalidArgumentException(sprintf(
            'Faker cannot produce a %s for birth date %s at now=%s: the number that encodes it %s (%s).',
            self::subject($foreignResident, $countyRequested ? $county : null),
            $date->format('Y-m-d'),
            $now->format('Y-m-d'),
            $read !== null
                ? 'reads back as '.$read->birthDate->format('Y-m-d')
                : 'is refused as '.($reason instanceof BackedEnum ? (string) $reason->value : 'invalid'),
            self::carriedRange($foreignResident, $until),
        ));
    }

    /**
     * The refusal for an age window holding no birth date a CNP carries.
     */
    private static function cannotCarryAge(int $minAge, int $maxAge, bool $foreignResident, ?string $county, DateTimeImmutable $until, DateTimeImmutable $now): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf(
            'Faker cannot produce a %s whose age at now=%s is in [%d, %d]: no birth date in that window can be encoded so that it reads back as itself (%s).',
            self::subject($foreignResident, $county),
            $now->format('Y-m-d'),
            $minAge,
            $maxAge,
            self::carriedRange($foreignResident, $until),
        ));
    }

    private static function subject(bool $foreignResident, ?string $county): string
    {
        return ($foreignResident ? 'foreign-resident CNP' : 'CNP').($county !== null ? ' in county '.$county : '');
    }

    private static function carriedRange(bool $foreignResident, DateTimeImmutable $until): string
    {
        return sprintf(
            'it carries births from %s to %s%s',
            self::EARLIEST_BIRTH_DATE,
            $until->format('Y-m-d'),
            $foreignResident ? '; S=7/8 carry no century, so a number is read as its most recent non-future century' : '',
        );
    }

    /**
     * @return list<string>
     */
    private static function randomCountyCandidates(): array
    {
        $codes = [];
        foreach (Counties::all() as $county) {
            // Two kinds are excluded from the random draw but remain explicitly
            // requestable via `fake(county: ...)`: DefunctSector (47/48 need a
            // birth date before 4 Aug 1979) and Unresolved (80..83 — the
            // jurisdiction lists them but publishes no meaning, so synthesising
            // them by default would emit numbers we cannot explain). Excluding
            // Unresolved also keeps the draw domain — and therefore the
            // faker seed vectors — bit-exact (ro.nif, Portability and shared primitives).
            if ($county->kind === CountyKind::DefunctSector || $county->kind === CountyKind::Unresolved) {
                continue;
            }
            $codes[] = $county->code;
        }

        return $codes;
    }
}
