<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Internal;

use Stdnum\Support\BundledData;

/**
 * @internal
 *
 * Lookup over the Belfiore (codice catastale) table: the four-character place
 * code embedded in a Codice Fiscale (a letter + three digits) → the birthplace
 * name. Municipalities and foreign countries (Z-codes) alike.
 *
 * The table is a generated resource (see {@see bin/generate-belfiore.php}),
 * loaded once and memoized. A code absent from the table is treated as an
 * unknown component by the validator — stricter than the oracle, which only
 * shape-checks the place field. See the Italian source reference. A missing table is a
 * {@see \Stdnum\MissingResourceException}, never an empty one (docs/development/architecture.md#portability-and-shared-primitives).
 */
final class Belfiore
{
    /** @var array<string, string>|null */
    private static ?array $map = null;

    public static function exists(#[\SensitiveParameter] string $code): bool
    {
        return isset(self::map()[$code]);
    }

    public static function name(#[\SensitiveParameter] string $code): ?string
    {
        return self::map()[$code] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private static function map(): array
    {
        if (self::$map === null) {
            /** @var array<string, string> $map */
            $map = BundledData::table(dirname(__DIR__, 4).'/resources/it/belfiore.php');
            self::$map = $map;
        }

        return self::$map;
    }
}
