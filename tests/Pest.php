<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

// Pest bootstrap. Global test-case bindings (uses(...)), hooks and custom
// expectations are registered here.

use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\EU\Internal\NaceCatalog;
use Stdnum\Global\Internal\IbanProfiles;
use Stdnum\Gs1\Internal\Fields;
use Stdnum\IT\CodiceFiscale\Internal\Belfiore;
use Stdnum\Registry\Registry;
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\RO\Cnp\Internal\Counties;
use Stdnum\RO\Internal\CaenCatalog;
use Stdnum\US\Internal\Naics2022Catalog;

/**
 * The tables src/ builds once per process and keeps in a static property, as
 * [class, property]. MemoisedTablesTest holds the list to every static property
 * under src/.
 *
 * @return list<array{class-string, non-empty-string}>
 */
function memoisedTables(): array
{
    return [
        [IdentifierTypeRegistry::class, 'validatedMap'],
        [UnsupportedIdentifiers::class, 'entries'],
        [Registry::class, 'entries'],
        [Registry::class, 'found'],
        [NaceCatalog::class, 'tables'],
        [CaenCatalog::class, 'tables'],
        [Naics2022Catalog::class, 'members'],
        [Naics2022Catalog::class, 'labels'],
        [IbanProfiles::class, 'profiles'],
        [Fields::class, 'dictionary'],
        [Counties::class, 'map'],
        [Belfiore::class, 'map'],
    ];
}

/** Drop every memoised table, whether src/ built it or a test replaced it. */
function forgetMemoisedTables(): void
{
    foreach (memoisedTables() as [$class, $property]) {
        (new ReflectionProperty($class, $property))->setValue(null, null);
    }
}

// Each test starts without the memoised tables, so the line coverage of the lines
// that build them -- which decides the tests a mutant of those lines runs -- names
// every test that reads a table, not only the first one a process happens to run (or
// none at all, when a dataset built the table before the first test started).
//
// Each test also ends without them. Some tests put a probe type into the registry, and
// a parallel worker loads the datasets of its next file before the next test starts.
pest()->in(__DIR__)
    ->beforeEach(function (): void {
        forgetMemoisedTables();
    })
    ->afterEach(function (): void {
        forgetMemoisedTables();
    });
