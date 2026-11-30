<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\MissingResourceException;
use Stdnum\Support\BundledData;

/** @internal Minimal SWIFT 103 national format facts, not a bank directory. */
final class IbanProfiles
{
    private const string PATH = __DIR__.'/../../../resources/bank/iban-profiles.generated.php';

    /** @var array<array-key, array{length:int,pattern:string}>|null */
    private static ?array $profiles = null;

    /** @return array{length:int,pattern:string}|null */
    public static function forCountry(#[\SensitiveParameter] string $country): ?array
    {
        $profiles = self::$profiles ?? self::load(BundledData::table(self::PATH), $country);

        return $profiles[$country] ?? null;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<array-key, array{length:int,pattern:string}>
     */
    private static function load(#[\SensitiveParameter] array $data, #[\SensitiveParameter] string $country): array
    {
        $profiles = $data['profiles'] ?? null;
        if (($data['release'] ?? null) !== 103 || ($data['published'] ?? null) !== '2026-09-17'
            || ! is_array($profiles) || count($profiles) !== 89) {
            throw new MissingResourceException(self::PATH);
        }

        $rows = [];
        $complete = true;
        foreach ($profiles as $code => $profile) {
            if (! is_array($profile) || ! is_int($profile['length'] ?? null) || ! is_string($profile['pattern'] ?? null)) {
                // A damaged row only affects its own lookup. Retry the table on the next call.
                if ((string) $code === $country && $profile !== null) {
                    throw new MissingResourceException(self::PATH);
                }
                $complete = false;

                continue;
            }
            $rows[$code] = ['length' => $profile['length'], 'pattern' => $profile['pattern']];
        }
        if ($complete) {
            self::$profiles = $rows;
        }

        return $rows;
    }
}
