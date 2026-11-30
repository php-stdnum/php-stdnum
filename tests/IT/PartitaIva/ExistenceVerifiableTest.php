<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Verification\ExistenceVerifiable;

it('implements ExistenceVerifiable and exposes pure VIES inputs', function (): void {
    $iva = new PartitaIva('70000000011');

    expect($iva)->toBeInstanceOf(ExistenceVerifiable::class)
        ->and($iva->existenceCountryCode())->toBe('IT')
        ->and($iva->existenceNationalNumber())->toBe('70000000011')
        // Pure accessor: identical to the value, repeatable, no side effects.
        ->and($iva->existenceNationalNumber())->toBe($iva->value())
        ->and($iva->existenceCountryCode())->toBe($iva->existenceCountryCode());
});

arch('does no I/O: the value object depends on no HTTP client, cache or verifier')
    ->expect('Stdnum\IT\PartitaIva')
    ->not->toUse(['Psr', 'Stdnum\Vies']);

it('takes only the raw string in its constructor — no injected client', function (): void {
    $params = (new ReflectionMethod(PartitaIva::class, '__construct'))->getParameters();

    expect($params)->toHaveCount(1)
        ->and($params[0]->getName())->toBe('value')
        ->and((string) $params[0]->getType())->toBe('string');
});
