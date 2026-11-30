<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Bic;
use Stdnum\Global\Iban;
use Stdnum\Global\Lei;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('selects LEI in every applicable global scope without inferring country or holder form', function (): void {
    $entry = Registry::resolve('GLOBAL.LEI');
    expect($entry)->toBe([
        'class' => Lei::class, 'iso' => null, 'scheme' => 'global', 'kind' => 'company',
        'name' => 'Legal Entity Identifier', 'localName' => null, 'abbreviation' => 'LEI', 'id' => 'global.lei',
    ])->and(Registry::resolve(Lei::class))->toBe($entry)
        ->and(Registry::idFor(Lei::class))->toBe('global.lei')
        ->and(is_a(Lei::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Lei::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach ([Scope::global(), Scope::kind(Kind::Company)] as $scope) {
        $candidate = Stdnum::detect('00000000000000000098', $scope)->best();
        expect($candidate?->id)->toBe(Lei::class)->and($candidate?->iso)->toBeNull()
            ->and($candidate?->scheme())->toBe(Scheme::Global)
            ->and($candidate?->kinds)->toBe([Kind::Company]);
    }
    $broad = Stdnum::detect('00000000000000000098', Scope::everything());
    expect(array_column($broad->all(), 'id'))->toBe([Lei::class, \Stdnum\BO\Ci::class, \Stdnum\CR\Cpj::class, \Stdnum\DZ\Nif::class, \Stdnum\NG\Rc::class, \Stdnum\PY\Cedula::class, \Stdnum\SM\Coe::class, \Stdnum\TZ\Nin::class])
        ->and($broad->top()[0]->parsed?->compact())->toBe('00000000000000000098')
        ->and($broad->isAmbiguous())->toBeTrue()->and($broad->best())->toBeNull();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.lei', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Company);
        foreach (Region::cases() as $region) {
            expect(array_column(Scope::of($kind, $region)->resolve(), 'id'))->not->toContain('global.lei');
        }
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.lei');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.lei');
    }
});

it('preserves zero-prefixed LEI canonical storage and explicit disclosure through the shared codec', function (): void {
    $codec = new IdentifierCodec('global.lei');
    $number = $codec->parse(" \t00000000000000000098\r\n");
    $presenter = new IdentifierPresenter();
    expect($number::class)->toBe(Lei::class)->and($number->compact())->toBe('00000000000000000098')
        ->and($codec->parse($number)::class)->toBe(Lei::class)
        ->and($codec->parse($number)->compact())->toBe($number->compact())
        ->and($presenter->present($number, 'masked'))->toBe('0******************8')
        ->and($presenter->present($number, 'canonical'))->toBe('00000000000000000098')
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'global.lei', 'iso' => null, 'scheme' => 'global', 'kinds' => ['company'],
        ]);
    foreach ([Bic::parse('ABCDBE22'), Iban::parse('DE44000000010000000001')] as $wrong) {
        try {
            $codec->parse($wrong);
            test()->fail('Global schemes retain their exact selected native object.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getMessage())->not->toContain($wrong->compact())
                ->and($error->getPrevious())->toBeNull();
        }
    }
});
