<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\Postleitzahl;
use Stdnum\Detection\Scope;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\XK\Postcode;

it('selects postal routing by its own purpose and exact country identifier', function (): void {
    $purpose = Kind::from('postal_routing');
    $postal = Registry::byKind($purpose);
    $austria = Registry::resolve('at.postleitzahl');

    expect($austria['class'])->toBe(Postleitzahl::class)
        ->and(Registry::kindsOf($austria))->toBe([$purpose->value])
        ->and($postal)->toContain($austria)
        ->and(Registry::byIso(Iso::AT))->toContain($austria)
        ->and(Registry::byKind(Kind::Person))->not->toContain($austria);
});

it('exposes competing four-digit routing matches without inferring a country', function (): void {
    $routing = Stdnum::detect('1010', Scope::kind(Kind::PostalRouting));
    $broad = Stdnum::detect('1010', Scope::everything());
    $countries = array_map(static fn ($candidate) => $candidate->iso, $routing->all());

    expect($countries)->toContain(Iso::AT, Iso::BE)
        ->and(array_column($routing->top(), 'iso'))->toBe([Iso::BH, Iso::SI])
        ->and($routing->isAmbiguous())->toBeTrue()
        ->and($routing->best())->toBeNull()
        ->and($broad->isAmbiguous())->toBeTrue()
        ->and($broad->best())->toBeNull();

    // 7010 has neither a Bahraini block prefix nor a Slovenian routing zone.
    $tied = Stdnum::detect('7010', Scope::kind(Kind::PostalRouting));
    expect(array_column($tied->top(), 'iso'))->toContain(Iso::AT, Iso::BE)
        ->and($tied->isAmbiguous())->toBeTrue()
        ->and($tied->best())->toBeNull();
});


it('roundtrips an XK postal field with its jurisdiction and significant leading zeros', function (): void {
    $postal = (new IdentifierCodec('xk.postcode'))->parse('00123');
    $scope = Scope::country(Iso::XK);
    $candidate = Stdnum::detect('00123', $scope)->best();
    expect($postal)->toBeInstanceOf(Postcode::class)
        ->and($postal->compact())->toBe('00123')
        ->and(json_encode($postal, JSON_THROW_ON_ERROR))->toBe('"00123"')
        ->and((new IdentifierPresenter())->metadata($postal, ['type', 'iso', 'kinds']))->toBe([
            'type' => 'xk.postcode', 'iso' => 'XK', 'kinds' => ['postal_routing'],
        ])
        ->and(array_column($scope->resolve(), 'id'))->toBe(['xk.passport', 'xk.postcode'])
        ->and($candidate?->id)->toBe(Postcode::class)
        ->and($candidate?->iso)->toBe(Iso::XK)
        ->and($candidate?->confidence())->toBe(0)
        ->and($candidate?->scheme())->toBeNull();
});
