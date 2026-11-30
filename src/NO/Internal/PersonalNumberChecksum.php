<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO\Internal;

use Stdnum\Algorithm\Weighted;
use Stdnum\NO\PersonalChecksumPolicy;

/** @internal Skatteetaten's two personal-number equations, independently formed. */
final class PersonalNumberChecksum
{
    private const array FIRST_WEIGHTS = [3, 7, 6, 1, 8, 9, 4, 5, 2];

    private const array SECOND_WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    /**
     * Nine ASCII body digits. Each published constant yields its own candidate;
     * an unrepresentable ten discards that candidate, not the other branches.
     *
     * @return list<int>
     */
    public static function firstControls(
        #[\SensitiveParameter] string $body,
        #[\SensitiveParameter] PersonalChecksumPolicy $checksumPolicy = PersonalChecksumPolicy::Structural,
    ): array {
        $remainder = Weighted::sum($body, self::FIRST_WEIGHTS) % 11;
        $lastConstant = $checksumPolicy === PersonalChecksumPolicy::Legacy ? 11 : 14;
        $controls = [];
        for ($constant = 11; $constant <= $lastConstant; $constant++) {
            $control = $constant - $remainder;
            if ($control > 10) {
                $control -= 11;
            }
            if ($control !== 10) {
                $controls[] = $control;
            }
        }

        return $controls;
    }

    /** Ten ASCII digits including the actual selected k1; null means unusable ten. */
    public static function secondControl(#[\SensitiveParameter] string $firstTen): ?int
    {
        $remainder = Weighted::sum($firstTen, self::SECOND_WEIGHTS) % 11;

        return match ($remainder) {
            0 => 0,
            1 => null,
            default => 11 - $remainder,
        };
    }

    /** Eleven ASCII digits, after the native type has checked width and components. */
    public static function isValid(
        #[\SensitiveParameter] string $value,
        #[\SensitiveParameter] PersonalChecksumPolicy $checksumPolicy = PersonalChecksumPolicy::Structural,
    ): bool {
        return in_array((int) $value[9], self::firstControls(substr($value, 0, 9), $checksumPolicy), true)
            && self::secondControl(substr($value, 0, 10)) === (int) $value[10];
    }
}
