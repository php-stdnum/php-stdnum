<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR\Internal;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\FR\Nir;
use Stdnum\Support\Fake;
use Stdnum\Support\Mod97Complement;

/** @internal Ordinary NIR, INSEE XML schema and DGFiP January 2023 Annexe 2. */
final class NirFaker
{
    public static function build(?DateTimeImmutable $birthDate, ?string $sex, ?int $seed, ?DateTimeImmutable $now): Nir
    {
        $now = Fake::today($now);
        if ($sex !== null && $sex !== 'male' && $sex !== 'female') {
            throw new InvalidArgumentException('NIR Faker sex must be male or female.');
        }
        $first = new DateTimeImmutable('1900-01-01', new DateTimeZone('UTC'));
        $last = new DateTimeImmutable('2099-12-31', new DateTimeZone('UTC'));
        if ($now < $last) {
            $last = $now;
        }
        if ($birthDate !== null) {
            $birthDate = Fake::explicitBirthDate($birthDate, $now, 'NIR');
        }
        if ($last < $first || ($birthDate !== null && ($birthDate < $first || $birthDate > $last))) {
            throw new InvalidArgumentException('NIR Faker requires a nonfuture date in 1900-2099; only its year and month are encoded.');
        }

        $rng = Fake::rng($seed);
        $birthDate ??= $first->modify('+'.$rng->nextInt(0, (int) $first->diff($last)->days).' days');
        $sex ??= $rng->nextInt(0, 1) === 0 ? 'male' : 'female';
        // INSEE's RNIPP publication explicitly uses 77131 for Coulommiers.
        // Neither a day nor a century is carried by the NIR's YY/MM projection.
        $body = ($sex === 'male' ? '1' : '2').$birthDate->format('ym').'77131'.sprintf('%03d', $rng->nextInt(1, 999));

        return new Nir($body.sprintf('%02d', Mod97Complement::of($body)));
    }
}
