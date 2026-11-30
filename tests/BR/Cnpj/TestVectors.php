<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\BR\Cnpj;

final class TestVectors
{
    /** @return list<array{body: string, value: string, remainders: array{int,int}}> */
    public static function native(): array
    {
        return json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return list<array{seed: int, alphanumeric: bool, value: string}> */
    public static function faker(): array
    {
        return json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Separate full-code congruences; no production checksum or Faker call. */
    public static function hasControls(#[\SensitiveParameter] string $raw): bool
    {
        if (preg_match('/\A[0-9A-Z]{12}[0-9]{2}\z/D', $raw) !== 1 || $raw === str_repeat('0', 14)) {
            return false;
        }
        $values = array_combine(str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'), [...range(0, 9), ...range(17, 42)]);
        foreach ([12, 13] as $position) {
            $sum = 0;
            foreach (str_split(strrev(substr($raw, 0, $position))) as $index => $character) {
                $sum += $values[$character] * (2 + $index % 8);
            }
            $control = (int) $raw[$position];
            if ($control === 0 ? $sum % 11 > 1 : ($sum + $control) % 11 !== 0) {
                return false;
            }
        }

        return true;
    }
}
