<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Differential\CommonSet\Population;

it('requires every fixture class and capability in a complete registry', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/original-population.json'), true, flags: JSON_THROW_ON_ERROR);
    $classes = array_column(Registry::all(), 'class');
    $fakers = array_values(array_filter($classes, static fn (string $class): bool => is_a($class, Fakeable::class, true)));
    foreach ([['classes', $classes, 'native', 111], ['fakers', $fakers, 'fakers', 107]] as [$key, $actual, $method, $size]) {
        $selected = $fixture[$key];
        $replacement = $actual;
        $replacement[array_search($selected[0], $actual, true)] = 'Unregistered\\Replacement';
        expect($selected)->toHaveCount($size)
            ->and(Population::$method($selected, $actual))->toBe($selected)
            ->and(Population::$method($selected, $selected))->toBe($selected);
        expect(fn () => Population::$method(array_slice($selected, 1), $actual))->toThrow(RuntimeException::class)
            ->and(fn () => Population::$method($selected, $replacement))->toThrow(RuntimeException::class)
            ->and(fn () => Population::$method($selected, array_reverse($actual)))->toThrow(RuntimeException::class)
            ->and(fn () => Population::$method($selected, [...$actual, $actual[0]]))->toThrow(RuntimeException::class);
    }
});

it('covers every original Faker in the physical seed and option sweep', function (): void {
    $combos = require __DIR__.'/../FakerSweep/combos.php';
    $aliases = ['cnp' => Stdnum\RO\Cnp\Cnp::class, 'pesel' => Stdnum\PL\Pesel\Pesel::class, 'piva' => Stdnum\IT\PartitaIva\PartitaIva::class];
    $covered = array_values(array_unique(array_map(static fn (array $row): string => $aliases[$row[1]] ?? $row[1], $combos)));
    sort($covered);
    $frozen = json_decode(file_get_contents(__DIR__.'/original-population.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($covered)->toHaveCount(107)->toBe($frozen['fakers'])
        ->and($combos)->toHaveCount(300)
        ->and(hash('sha256', json_encode(array_slice($combos, 0, 298), JSON_THROW_ON_ERROR)))->toBe('3cf31f1989473d51efbe92d1856e76545ad689830a1fe662b19bfc2d6abf34e9')
        ->and(array_column(array_slice($combos, 298), 1))->toBe([Stdnum\Global\RfCreditorReference::class, Stdnum\Global\RfCreditorReference::class]);
});

it('preserves the indexed country, alias and global option keys', function (): void {
    expect(method_exists(Population::class, 'countryOptions'))->toBeTrue();
    $classes = json_decode(file_get_contents(__DIR__.'/original-population.json'), true, flags: JSON_THROW_ON_ERROR)['classes'];
    $entries = array_values(array_filter(Registry::all(), static fn (array $entry): bool => in_array($entry['class'], $classes, true)));
    $options = Population::countryOptions($entries);
    $keys = [];
    foreach (array_slice($options, 0, 116) as $index => $country) {
        foreach ([0, 42, -1, PHP_INT_MAX] as $seed) {
            $keys[] = [Stdnum\EU\Vat::class, 'country:'.$index.':'.$country.':'.$seed];
        }
    }
    expect($options)->toHaveCount(117)->and($options[116])->toBeNull()
        ->and($keys)->toHaveCount(464)
        ->and(hash('sha256', json_encode($keys, JSON_THROW_ON_ERROR)))->toBe('3d51e4af0be0858d4b11969e15a9ee25270051e7f5a4e8a146ab52e7d7389563');
});

it('covers the routing and VAT delegates in the shared fixture population', function (): void {
    $contracts = array_column(Registry::all(), 'class', 'id');
    $samples = Stdnum\Tests\Integration\Fixtures\IdentifierSamples::all();
    $frozen = json_decode(file_get_contents(__DIR__.'/original-population.json'), true, flags: JSON_THROW_ON_ERROR);
    $population = [...$frozen['classes'], Stdnum\US\Rtn::class];
    sort($population, SORT_STRING);
    expect(array_values(array_intersect($contracts, $population)))->toBe($population);
    foreach ($contracts as $class) {
        expect($samples)->toHaveKey($class);
    }
    expect(array_diff_key($samples, array_flip($contracts)))->toBe([]);
    foreach (['cy.vat', 'ee.isikukood', 'mt.vat'] as $id) {
        expect(is_a($contracts[$id], Fakeable::class, true))->toBeTrue();
    }
});
