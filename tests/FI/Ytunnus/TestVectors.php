<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\FI\Ytunnus;

/** Independent source-first fixtures; no production checksum or Faker calls. */
final class TestVectors
{
    public const OFFICIAL_EXAMPLE = '12345671';

    /** @return list<array{body: string, remainder: int, controls: list<string>}> */
    public static function native(): array
    {
        return json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array{seed: int, value: string}> */
    public static function faker(): array
    {
        return json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Algebraically independent full-code equation. Repeated doubling over the
     * body gives powers2^7..2^1, then the unweighted decimal control is added.
     */
    public static function hasControl(#[\SensitiveParameter] string $value): bool
    {
        if (preg_match('/\A[0-9]{8}\z/D', $value) !== 1) {
            return false;
        }
        $sum = 0;
        foreach (str_split(substr($value, 0, 7)) as $digit) {
            $sum = (($sum + (int) $digit) * 2) % 11;
        }

        return ($sum + (int) $value[7]) % 11 === 0;
    }
}
