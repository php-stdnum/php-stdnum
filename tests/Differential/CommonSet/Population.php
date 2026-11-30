<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Differential\CommonSet;

use RuntimeException;

/** Membership and indexed country options for the shared comparison fixtures. */
final class Population
{
    public const TYPES = 111;

    public const FAKERS = 107;

    /** Include the aliases and indexed global options used by the shared Faker cases.
     * @param list<array{class:class-string,iso:?string}> $entries
     * @return list<?string>
     */
    public static function countryOptions(array $entries): array
    {
        $countries = [];
        $appended = [];
        foreach ($entries as $entry) {
            if (in_array($entry['class'], [\Stdnum\Global\Imo::class, \Stdnum\Global\PaymentCardPan::class, \Stdnum\Global\RfCreditorReference::class], true)) {
                $appended[$entry['class']] = $entry['iso'];
            } else {
                $countries[] = $entry['iso'];
            }
        }
        if (count($entries) !== self::TYPES || count(array_unique(array_column($entries, 'class'))) !== self::TYPES || count($appended) !== 3) {
            throw new RuntimeException('The country-option scope requires every original identifier.');
        }

        return array_merge($countries, ['EL', 'gr', 'de', '', 'XX', 'EU'], [$appended[\Stdnum\Global\Imo::class], $appended[\Stdnum\Global\PaymentCardPan::class], $appended[\Stdnum\Global\RfCreditorReference::class]]);
    }

    /** @param list<class-string> $base @param list<class-string> $head @return list<class-string> */
    public static function native(array $base, array $head): array
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/original-population.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($base !== $fixture['classes'] || count($base) !== self::TYPES || count(array_unique($head)) !== count($head)
            || array_values(array_intersect($head, $base)) !== $base) {
            throw new RuntimeException('The complete original class set was not preserved.');
        }

        return $base;
    }

    /** @param list<class-string> $base @param list<class-string> $head @return list<class-string> */
    public static function fakers(array $base, array $head): array
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/original-population.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($base !== $fixture['fakers'] || count($base) !== self::FAKERS || count(array_unique($head)) !== count($head)
            || array_values(array_intersect($head, $base)) !== $base) {
            throw new RuntimeException('The complete original Faker classes were not preserved.');
        }

        return $base;
    }
}
