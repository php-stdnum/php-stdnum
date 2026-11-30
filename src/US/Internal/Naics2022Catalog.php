<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US\Internal;

use Stdnum\Support\BundledData;

/** @internal Six-digit US national industries and separately loaded titles (docs/reference/us.md#us-naics-2022). */
final class Naics2022Catalog
{
    /** @var array<int, true>|null */
    private static ?array $members = null;

    /** @var array<int, string>|null */
    private static ?array $labels = null;

    /** @return array<int, true> Code keys in increasing order. */
    public static function members(): array
    {
        if (self::$members === null) {
            /** @var array<int, true> $members */
            $members = BundledData::table(__DIR__.'/../../../resources/us/naics-2022.php');
            self::$members = $members;
        }

        return self::$members;
    }

    /** @return array<int, string> */
    public static function labels(): array
    {
        if (self::$labels === null) {
            /** @var array<int, string> $labels */
            $labels = BundledData::table(__DIR__.'/../../../resources/us/naics-2022-labels.php');
            self::$labels = $labels;
        }

        return self::$labels;
    }
}
