<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Gtin8;
use Stdnum\Global\Issn;
use Stdnum\Global\IssnFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers ISSN as its own global product identifier without national or VAT routing', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.issn');
    $entry = Registry::resolve('global.issn');
    expect($entry['class'])->toBe(Issn::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['product'])
        ->and(Registry::resolve(Issn::class))->toBe($entry)
        ->and(Registry::idFor(Issn::class))->toBe('global.issn')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.issn')
        ->and(is_a(Issn::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Issn::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.issn', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Product);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.issn');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.issn');
    }
});

it('keeps ISSN zeros and final X across generic canonical and masked presentation', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.issn');
    $codec = new IdentifierCodec('global.issn');
    $presenter = new IdentifierPresenter();
    // ISSN Centre's printed illustration, plus an independent sum12/controlX boundary.
    foreach ([['03178471', 'ISSN 0317-8471', '0******1'], ['0000006X', 'ISSN 0000-006x', '0******X']] as [$canonical, $printed, $masked]) {
        $value = $codec->parse(" \t".$printed."\r\n");
        expect($value::class)->toBe(Issn::class)->and($value->compact())->toBe($canonical)
            ->and($codec->parse($value)::class)->toBe(Issn::class)
            ->and($codec->parse($value)->compact())->toBe($canonical)
            ->and($presenter->present($value, 'masked'))->toBe($masked)
            ->and($presenter->present($value, 'canonical'))->toBe($canonical)
            ->and($presenter->present($value, IssnFormat::Separated))->toBe(substr($canonical, 0, 4).'-'.substr($canonical, 4))
            ->and($presenter->metadata($value, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                'type' => 'global.issn', 'iso' => null, 'scheme' => 'global', 'kinds' => ['product'],
            ]);
    }
    expect(fn () => $codec->parse(3178471))->toThrow(InputTypeException::class);
});

it('preserves separate native ISSN and GTIN identities despite arithmetic overlap or explicit conversion', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.issn');
    // Constructed zero bodies pass both different equations; neither identity is inferred.
    foreach ([Scope::global(), Scope::kind(Kind::Product), Scope::everything()] as $scope) {
        $matches = iterator_to_array(Stdnum::detect('00000000', $scope));
        expect(array_column($matches, 'id'))->toContain(Gtin8::class, Issn::class);
    }
    $issn = Issn::parse('03178471');
    $barcode = $issn->toGtin13();
    // Independent left1/3 sum for 977031784700 is99, hence control1.
    expect($barcode::class)->toBe(Gtin13::class)->and($barcode->compact())->toBe('9770317847001')
        ->and((new IdentifierCodec('global.issn'))->parse('03178471')::class)->toBe(Issn::class)
        ->and((new IdentifierCodec('global.gtin13'))->parse('9770317847001')::class)->toBe(Gtin13::class)
        ->and(Issn::check($barcode->compact()))->not->toBeNull();
    foreach ([['global.issn', Gtin8::parse('00000000')], ['global.gtin8', Issn::parse('00000000')], ['global.issn', $barcode], ['global.gtin13', $issn]] as [$id, $value]) {
        expect(fn () => (new IdentifierCodec($id))->parse($value))->toThrow(InputTypeException::class);
    }
    foreach (['toIssnL', 'toIssnH', 'getIssnL', 'getIssnH', 'getTitle', 'getPublisher', 'getMedium', 'getCountry', 'isRegistered'] as $method) {
        expect(method_exists(Issn::class, $method))->toBeFalse();
    }
});
