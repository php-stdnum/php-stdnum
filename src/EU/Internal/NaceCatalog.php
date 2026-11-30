<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EU\Internal;

use Stdnum\EU\NaceRev2;
use Stdnum\EU\NaceRev21;
use Stdnum\Support\BundledData;

/** @internal Edition-pinned annex tables. English headings are loaded only on request. */
final class NaceCatalog
{
    /** @var array<string, array<int|string, string|null>>|null */
    private static ?array $tables = null;

    /**
     * PHP represents non-zero-prefixed decimal division keys as integers.
     * A section's parent is null; every other member has an exact string parent.
     *
     * @param  class-string<NaceRev2|NaceRev21>  $edition
     * @return array<int|string, string|null>
     */
    public static function table(#[\SensitiveParameter] string $edition, #[\SensitiveParameter] bool $labels = false): array
    {
        $editionFile = match ($edition) {
            NaceRev2::class => 'nace-rev2',
            NaceRev21::class => 'nace-rev21',
        };
        $name = $labels ? $editionFile.'-labels' : $editionFile;

        if (! isset(self::$tables[$name])) {
            /** @var array<int|string, string|null> $table */
            $table = BundledData::table(__DIR__.'/../../../resources/eu/'.$name.'.php');
            self::$tables[$name] = $table;
        }

        return self::$tables[$name];
    }
}
