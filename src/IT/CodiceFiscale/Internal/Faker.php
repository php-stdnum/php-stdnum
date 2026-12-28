<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\Support\Fake;
use Stdnum\Support\Random;

/** @internal Ordinary personal codes, D.M. 23 December 1976 arts. 2–5/7; Roma H501. */
final class Faker
{
    public static function build(?DateTimeImmutable $birthDate, ?string $sex, ?int $seed, ?DateTimeImmutable $now): CodiceFiscale
    {
        $now = Fake::today($now);
        if ($sex !== null && $sex !== 'male' && $sex !== 'female') {
            throw new InvalidArgumentException('Codice fiscale Faker sex must be male or female.');
        }
        // The parser's primary date getter chooses the nonfuture 2000+YY
        // interpretation. This narrow subset preserves an explicit date exactly.
        $first = new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC'));
        $last = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        if ($now < $last) {
            $last = $now;
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'codice fiscale');
        }
        if ($last < $first || ($birthDate !== null && ($birthDate < $first || $birthDate > $last))) {
            throw new InvalidArgumentException('Codice fiscale Faker requires a nonfuture complete date in 2000-2099.');
        }

        $rng = Fake::rng($seed);
        $birthDate ??= $first->modify('+'.$rng->nextInt(0, (int) $first->diff($last)->days).' days');
        $sex ??= $rng->nextInt(0, 1) === 0 ? 'male' : 'female';
        $surname = self::artificialName($rng);
        $name = self::artificialName($rng);
        // Each name is CVCVCV with exactly three consonants. Both arts. 3 and 4
        // therefore select its first three consonants, in their original order.
        $nameFields = str_replace('A', '', $surname.$name);
        $month = 'ABCDEHLMPRST'[(int) $birthDate->format('n') - 1];
        $day = (int) $birthDate->format('j') + ($sex === 'female' ? 40 : 0);
        $body = $nameFields.$birthDate->format('y').$month.sprintf('%02d', $day).'H501';

        return new CodiceFiscale($body.CheckChar::compute($body), $now);
    }

    /** A generated artificial name in the documented three-consonant subset. */
    private static function artificialName(Random $rng): string
    {
        $consonants = 'BCDFGHLMNPQRSTVZ';
        $name = '';
        for ($i = 0; $i < 3; $i++) {
            $name .= $consonants[$rng->nextInt(0, 15)].'A';
        }

        return $name;
    }
}
