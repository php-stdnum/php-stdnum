<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU\Internal;

use DateTimeImmutable;
use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;
use Stdnum\LU\LegalMatricule;
use Stdnum\Support\Fake;

/** @internal Ordinary SARL formation from RGD 21.12.1987 Art. 1(2), lu.legal_matricule. */
final class LegalMatriculeFaker
{
    /** RGD 21.12.1987 Art. 1(2), as replaced 16.03.1994. */
    private const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public static function build(?int $year, ?int $seed, ?DateTimeImmutable $now): LegalMatricule
    {
        if ($year === null) {
            $year = (int) Fake::today($now)->format('Y');
            if ($year < 1 || $year > 9999) {
                throw new InvalidArgumentException('Legal matricule Faker needs a reference year in 0001-9999 when year is omitted.');
            }
        } elseif ($year < 0 || $year > 9999) {
            throw new InvalidArgumentException('Legal matricule Faker year must be in 0000-9999; 0000 means unknown.');
        }

        $rng = Fake::rng($seed);
        $serialPrefix = $rng->nextInt(0, 999);
        $stem = sprintf('%04d24%03d', $year, $serialPrefix);
        $candidates = [];
        for ($last = 0; $last <= 9; $last++) {
            if ($serialPrefix === 0 && $last === 0) {
                continue;
            }
            $body = $stem.$last;
            $rest = Weighted::sum($body, self::WEIGHTS) % 11;
            if ($rest !== 1) {
                $candidates[] = $body.($rest === 0 ? 0 : 11 - $rest);
            }
        }

        // The final body's weight 2 is invertible mod 11: at most one decimal
        // candidate is unavailable. After excluding 0000 at least eight remain.
        return new LegalMatricule($candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
}
