<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\Types\TypeRegistry;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\EU\NaceRev2;
use Stdnum\Global\Internal\IbanProfiles;
use Stdnum\Gs1\Internal\Fields;
use Stdnum\IT\CodiceFiscale\Internal\Belfiore;
use Stdnum\Registry\Registry;
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\RO\CaenRev2;
use Stdnum\RO\Cnp\Internal\Counties;
use Stdnum\US\Naics2022;

/*
 * A table built once per process loses its mutation reach unless the suite rebuilds
 * it for every test: line coverage attributes the lines that build it to the first
 * test that read it, and a mutant of one of its entries then runs that one test. On
 * a two-process run every county row was covered by two tests, and removing any of
 * the 55 rows survived. tests/Pest.php resets each table listed by memoisedTables()
 * before and after every test; these tests keep that list complete and show the
 * resets work.
 */

it('resets every static property under src/, each of them a memoised table', function (): void {
    $root = dirname(__DIR__, 2).'/src';
    $found = [];
    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $name = 'Stdnum\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));
        if (str_starts_with($name, 'Stdnum\\Laravel\\Resources\\')) {
            // HTTP Resources require their optional host. Their wrapping switch
            // is Laravel configuration, not a memoised core table. Real HTTP
            // application tests cover its isolation from the base Resource.
            continue;
        }
        if (! class_exists($name) && ! trait_exists($name) && ! enum_exists($name)) {
            continue; // an interface, or a functions file
        }
        foreach ((new ReflectionClass($name))->getProperties(ReflectionProperty::IS_STATIC) as $property) {
            if ($property->getDeclaringClass()->getName() === $name) {
                $found[] = [$name, $property->getName()];
            }
        }
    }

    expect($found)->toHaveCount(12)
        ->and($found)->toEqualCanonicalizing(memoisedTables());
});

it('builds each memoised table when a test reads it', function (): void {
    NaceRev2::parse('A');
    CaenRev2::parse('0111');
    Naics2022::parse('111110')->label();
    IbanProfiles::forCountry('DE');
    Fields::recognized('00');
    Counties::all();
    Belfiore::name('F205');
    IdentifierTypeRegistry::assertCompatible(new TypeRegistry());
    Registry::resolve('ro.cnp');
    UnsupportedIdentifiers::all();

    foreach (memoisedTables() as [$class, $property]) {
        expect((new ReflectionProperty($class, $property))->getValue())->not->toBeNull();
    }
});

it('starts the next test with every memoised table unbuilt', function (): void {
    foreach (memoisedTables() as [$class, $property]) {
        expect((new ReflectionProperty($class, $property))->getValue())->toBeNull();
    }
})->depends('it builds each memoised table when a test reads it');

it('lets a test replace a memoised table', function (): void {
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, []);

    expect(Registry::all())->toBe([]);
});

// A parallel worker loads the datasets of its next file at this point.
afterAll(function (): void {
    foreach (memoisedTables() as [$class, $property]) {
        if ((new ReflectionProperty($class, $property))->getValue() !== null) {
            throw new LogicException("{$class}::\${$property} outlives the test that changed it.");
        }
    }
});
