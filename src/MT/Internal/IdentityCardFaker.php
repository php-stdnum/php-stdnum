<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MT\Internal;

use DateTimeImmutable;
use InvalidArgumentException;
use Stdnum\MT\IdentityCard;
use Stdnum\Support\Fake;

/** @internal Identità's registration-year M/L subset; Civil Code arts 238-241/245. */
final class IdentityCardFaker
{
    public static function build(?int $registrationYear, ?int $seed, ?DateTimeImmutable $now): IdentityCard
    {
        $now = Fake::today($now);
        $referenceYear = (int) $now->format('Y');
        $registrationYear ??= $referenceYear;
        if (! ($registrationYear >= 1900 && $registrationYear <= 1999
            || $registrationYear >= 2001 && $registrationYear <= 2099)
            || $registrationYear > $referenceYear) {
            throw new InvalidArgumentException('Malta identity card Faker requires a registrationYear in 1900-1999 or 2001-2099 and not after now.');
        }

        $rng = Fake::rng($seed);
        // Five-digit progressive ordinal: not an assertion of actual allocation.
        $ordinal = $rng->nextInt(1, 99999);
        $letter = $registrationYear < 2000 ? 'M' : 'L';

        return new IdentityCard(sprintf('%05d%02d%s', $ordinal, $registrationYear % 100, $letter));
    }
}
