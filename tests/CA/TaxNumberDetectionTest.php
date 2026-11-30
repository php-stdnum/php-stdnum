<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BusinessNumber;
use Stdnum\CA\Itn;
use Stdnum\CA\Qst;
use Stdnum\CA\Sin;
use Stdnum\CA\Ttn;
use Stdnum\Detection\Scope;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;

it('detects CRA personal tax format candidates within CA Person and Tax scopes without corroboration', function (string $class, string $value, string $id): void {
    expect(Registry::resolve($id)['class'])->toBe($class);
    foreach ([Scope::country(Iso::CA), Scope::kind(Kind::Person), Scope::kind(Kind::Tax)] as $scope) {
        $matches = array_values(array_filter(Stdnum::detect($value, $scope)->all(), static fn ($candidate): bool => $candidate->id === $class));
        expect($matches)->toHaveCount(1);
        $candidate = $matches[0];
        expect($candidate->iso)->toBe(Iso::CA)->and($candidate->kind)->toBe(Kind::Person)
            ->and($candidate->kinds)->toBe([Kind::Person, Kind::Tax])
            ->and($candidate->matchedFacet)->toBe($scope->matchedFacet())
            ->and($candidate->corroborations)->toBe([])->and($candidate->confidence())->toBe(0)
            ->and($candidate->parsed)->toBeInstanceOf($class)
            ->and($candidate->parsed->compact())->toBe($value);
    }
})->with([
    'constructed ITN08 endpoint' => [Itn::class, '080000000', 'ca.itn'],
    'constructed ITN09 endpoint' => [Itn::class, '099999999', 'ca.itn'],
    'constructed TTN01 endpoint' => [Ttn::class, '010000000', 'ca.ttn'],
    'constructed TTN03 endpoint' => [Ttn::class, '039999999', 'ca.ttn'],
]);

it('keeps CRA tax selected objects distinct even when canonical strings overlap SIN', function (): void {
    $itn = Itn::parse('080000003');
    $ttn = Ttn::parse('010000008');
    $sinFromItnText = Sin::parse($itn->compact());
    $sinFromTtnText = Sin::parse($ttn->compact());
    foreach ([
        ['ca.itn', $itn, Itn::class],
        ['ca.ttn', $ttn, Ttn::class],
        ['ca.sin', $sinFromItnText, Sin::class],
        ['ca.sin', $sinFromTtnText, Sin::class],
    ] as [$id, $object, $expectedClass]) {
        $parsed = (new IdentifierCodec($id))->parse($object);
        expect($parsed::class)->toBe($expectedClass)->and($parsed->compact())->toBe($object->compact());
    }
    foreach ([
        ['ca.itn', $ttn], ['ca.ttn', $itn],
        ['ca.sin', $itn], ['ca.sin', $ttn],
        ['ca.itn', $sinFromItnText], ['ca.ttn', $sinFromTtnText],
    ] as [$id, $object]) {
        try {
            (new IdentifierCodec($id))->parse($object);
            test()->fail('A selected parser must reject another registered identifier object.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type');
        }
    }
});

it('retains SIN evidence beside a zero-corroboration CRA personal tax format match', function (array $taxClasses, string $value): void {
    $list = Stdnum::detect($value, Scope::country(Iso::CA));
    expect(array_column($list->all(), 'id'))->toBe([Sin::class, BusinessNumber::class, ...$taxClasses])
        ->and($list->all()[0]->confidence())->toBe(1)
        ->and($list->all()[1]->confidence())->toBe(0)
        ->and($list->all()[2]->confidence())->toBe(0)
        ->and($list->all()[3]->confidence())->toBe(0)
        ->and($list->best()?->id)->toBe(Sin::class);
    // This ranking describes checked structure and does not establish an issuer.
})->with([
    'constructed ITN SIN overlap' => [[Itn::class, Qst::class], '080000003'],
    'constructed TTN SIN overlap' => [[Qst::class, Ttn::class], '010000008'],
]);
