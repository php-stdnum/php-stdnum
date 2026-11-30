<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Internal;

use Stdnum\EU\Internal\NaceCatalog;
use Stdnum\EU\NaceRev2;
use Stdnum\EU\NaceRev21;
use Stdnum\Support\BundledData;

/** @internal Shared class keys and separate Romanian legal headings (docs/reference/ro.md#ro-caen-classification). */
final class CaenCatalog
{
    /** @var array<string, array<int|string, string>>|null */
    private static ?array $tables = null;

    /**
     * The source builder verifies the entire ordered national class population
     * against these immutable keys. Values stay strings even for integer PHP keys.
     *
     * @param  class-string<NaceRev2|NaceRev21>  $edition
     * @return array<int|string, string>
     */
    public static function classes(#[\SensitiveParameter] string $edition): array
    {
        return self::$tables[$edition] ??= self::classKeys($edition);
    }

    /**
     * @param  class-string<NaceRev2|NaceRev21>  $edition
     * @return array<int|string, string>
     */
    private static function classKeys(#[\SensitiveParameter] string $edition): array
    {
        $classes = [];
        foreach (array_keys(NaceCatalog::table($edition)) as $dotted) {
            $dotted = (string) $dotted;
            if (strlen($dotted) === 5) {
                $code = str_replace('.', '', $dotted);
                $classes[$code] = $code;
            }
        }

        return $classes;
    }

    /**
     * @param  'caen-rev2-labels'|'caen-rev3-labels'  $name
     * @return array<int|string, string>
     */
    public static function labels(#[\SensitiveParameter] string $name): array
    {
        $file = match ($name) {
            'caen-rev2-labels' => __DIR__.'/../../../resources/ro/caen-rev2-labels.php',
            'caen-rev3-labels' => __DIR__.'/../../../resources/ro/caen-rev3-labels.php',
        };
        $labels = self::$tables[$name] ?? null;
        if ($labels === null) {
            /** @var array<int|string, string> $labels Romanian headings keyed by published four-digit class. */
            $labels = BundledData::table($file);
            self::$tables[$name] = $labels;
        }

        return $labels;
    }
}
