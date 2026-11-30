<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Isbn13;
use Stdnum\Global\Ismn;
use Stdnum\Global\IsmnFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers exactly one global product ISMN identity for both representations', function (): void {
    $ids = array_column(Registry::all(), 'id');
    expect($ids)->toContain('global.ismn')->not->toContain('global.ismn10', 'global.ismn13');
    $entry = Registry::resolve('global.ismn');
    expect($entry['class'])->toBe(Ismn::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['product'])
        ->and(Registry::resolve(Ismn::class))->toBe($entry)
        ->and(Registry::idFor(Ismn::class))->toBe('global.ismn')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.ismn')
        ->and(is_a(Ismn::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Ismn::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.ismn', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Product);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.ismn');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.ismn');
    }
});

it('normalizes historical ISMN zeros to current text while selecting masked HTTP presentation', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.ismn');
    $codec = new IdentifierCodec('global.ismn');
    $presenter = new IdentifierPresenter();
    // Synthetic body00000000: modern prefix sum39, legacy M contribution9; both require1.
    foreach (['9790000000001', 'ISMN 979-0-000-00000-1', 'M000000001', 'ISMN M-000-00000-1'] as $input) {
        $number = $codec->parse(" \t".$input."\r\n");
        expect($number::class)->toBe(Ismn::class)->and($number->compact())->toBe('9790000000001')
            ->and($codec->parse($number)::class)->toBe(Ismn::class)
            ->and($codec->parse($number)->compact())->toBe($number->compact())
            ->and($presenter->present($number, 'masked'))->toBe('9***********1')
            ->and($presenter->present($number, 'canonical'))->toBe('9790000000001')
            ->and($presenter->present($number, IsmnFormat::Separated))->toBe('979-0-000-00000-1')
            ->and($presenter->present($number, IsmnFormat::Legacy))->toBe('M000000001')
            ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                'type' => 'global.ismn', 'iso' => null, 'scheme' => 'global', 'kinds' => ['product'],
            ]);
    }
    expect(fn () => $codec->parse(9790000000001))->toThrow(InputTypeException::class);
});

it('preserves GTIN and ISBN selected identities and measures intentional ISMN GTIN overlap', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.ismn');
    foreach ([Scope::global(), Scope::kind(Kind::Product), Scope::everything()] as $scope) {
        $matches = iterator_to_array(Stdnum::detect('9790000000001', $scope));
        expect(array_column($matches, 'id'))->toContain(Gtin13::class, Ismn::class)->not->toContain(Isbn13::class);
    }
    $number = Ismn::parse('M000000001');
    $gtin = $number->toGtin13();
    expect($gtin::class)->toBe(Gtin13::class)->and($gtin->compact())->toBe('9790000000001')
        ->and(Gtin13::parse('9790000000001')::class)->toBe(Gtin13::class)
        ->and(Isbn13::check('9790000000001'))->not->toBeNull();
    foreach ([['global.ismn', $gtin], ['global.gtin13', $number], ['global.ismn', Isbn13::parse('9780000000002')]] as [$id, $value]) {
        expect(fn () => (new IdentifierCodec($id))->parse($value))->toThrow(InputTypeException::class);
    }
    foreach (['toIsbn10', 'toIsbn13', 'fromGtin13', 'toLegacy', 'getPublisher', 'getCountry', 'getTitle', 'isAssigned', 'isRegistered', 'getRightsOwner'] as $method) {
        expect(method_exists(Ismn::class, $method))->toBeFalse();
    }
});
