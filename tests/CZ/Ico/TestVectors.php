<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CZ\Ico;

/** Frozen independent controls from the named ROS/MF IČO specification. */
final class TestVectors
{
    /** @return list<array{body: string, remainder: int, control: string}> */
    public static function native(): array
    {
        return json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array{seed: int, value: string}> */
    public static function faker(): array
    {
        return json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Independent full-code congruence, including the two ADDO substitutions. */
    public static function hasControl(#[\SensitiveParameter] string $value): bool
    {
        if (preg_match('/\A[0-9]{8}\z/D', $value) !== 1) {
            return false;
        }
        $residue = 0;
        foreach (str_split(strrev(substr($value, 0, 7))) as $position => $digit) {
            $residue = ($residue + (int) $digit * ($position + 2)) % 11;
        }
        $control = (int) $value[7];

        return match ($control) {
            0 => $residue === 1,
            1 => $residue === 0 || $residue === 10,
            default => ($residue + $control) % 11 === 0,
        };
    }
}
