<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Integration\Fixtures\FixturePopulation;

it('compares the exact fixture population at different inventory sizes and orders', function (): void {
    expect(class_exists(FixturePopulation::class))->toBeTrue();
    $rows = [
        ['id' => 'ch.ahv', 'class' => Stdnum\CH\Ahv::class],
        ['id' => 'global.iban', 'class' => Stdnum\Global\Iban::class],
    ];
    foreach ([array_slice($rows, 0, 1), $rows] as $declarations) {
        expect(FixturePopulation::diff($declarations, array_reverse($declarations), array_reverse(array_column($declarations, 'class'))))->toBe([]);
    }
});

it('identifies missing and inconsistent fixture and registry identities', function (): void {
    expect(class_exists(FixturePopulation::class))->toBeTrue();
    $ahv = ['id' => 'ch.ahv', 'class' => Stdnum\CH\Ahv::class];
    $iban = ['id' => 'global.iban', 'class' => Stdnum\Global\Iban::class];
    $source = [$ahv, $iban];
    $fixtures = array_column($source, 'class');
    expect(FixturePopulation::diff($source, $source, [$iban['class']]))->toBe(['Missing fixture for ch.ahv (Stdnum\\CH\\Ahv).'])
        ->and(FixturePopulation::diff($source, [$iban], $fixtures))->toBe(['Missing registry selector ch.ahv (Stdnum\\CH\\Ahv).'])
        ->and(FixturePopulation::diff($source, [$iban], [$iban['class']]))->toBe([
            'Missing registry selector ch.ahv (Stdnum\\CH\\Ahv).',
            'Missing fixture for ch.ahv (Stdnum\\CH\\Ahv).',
        ])
        ->and(FixturePopulation::diff([$iban], $source, $fixtures))->toBe([
            'Unexpected registry selector ch.ahv (Stdnum\\CH\\Ahv).',
            'Unexpected fixture for Stdnum\\CH\\Ahv.',
        ])
        ->and(FixturePopulation::diff($source, [array_merge($ahv, ['class' => $iban['class']]), array_merge($iban, ['class' => $ahv['class']])], $fixtures))->toHaveCount(2);
});

it('refuses malformed, empty and duplicate selector or class inventories', function (): void {
    expect(class_exists(FixturePopulation::class))->toBeTrue();
    $row = ['id' => 'ch.ahv', 'class' => Stdnum\CH\Ahv::class];
    $invalidPopulations = [
        [], [null], [new stdClass()],
        [['class' => $row['class']]], [['id' => $row['id']]],
        [array_merge($row, ['id' => 'CH.AHV'])],
        [array_merge($row, ['class' => ''])],
        [array_merge($row, ['class' => 'invalid name'])],
        [$row, $row],
        [$row, array_merge($row, ['id' => 'ch.another'])],
        [$row, array_merge($row, ['class' => Stdnum\CH\Passport::class])],
    ];
    foreach ($invalidPopulations as $invalid) {
        expect(fn () => FixturePopulation::diff($invalid, [$row], [$row['class']]))->toThrow(UnexpectedValueException::class)
            ->and(fn () => FixturePopulation::diff([$row], $invalid, [$row['class']]))->toThrow(UnexpectedValueException::class);
    }
    foreach ([[null], [''], [$row['class'], $row['class']]] as $invalid) {
        expect(fn () => FixturePopulation::diff([$row], [$row], $invalid))->toThrow(UnexpectedValueException::class);
    }
});
