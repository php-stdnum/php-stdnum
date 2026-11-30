<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Bic;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\MX\Clabe;
use Stdnum\MX\ClabeFormat;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('selects CLABE through Mexico and Bank scopes with local checksum evidence', function (): void {
    expect(class_exists(Clabe::class))->toBeTrue();
    $entry = Registry::resolve('mx.clabe');
    expect($entry['class'])->toBe(Clabe::class)->and($entry['iso'])->toBe('MX')
        ->and(Registry::resolve(Clabe::class))->toBe($entry)
        ->and(Registry::idFor(Clabe::class))->toBe('mx.clabe')
        ->and(Registry::kindsOf($entry))->toBe(['bank'])
        ->and(is_a(Clabe::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Clabe::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('mx.clabe', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Bank);
    }
    expect(array_column(Scope::country(Iso::MX)->resolve(), 'id'))->toBe(['mx.clabe', 'mx.codigo_postal', 'mx.curp', 'mx.passport', 'mx.rfc'])
        ->and(array_column(Scope::global()->resolve(), 'id'))->not->toContain('mx.clabe');
    foreach ([Scope::country(Iso::MX), Scope::kind(Kind::Bank)] as $scope) {
        // Banxico Circular 12/2018 Annex 4 worked illustration, not an existence claim.
        $candidate = Stdnum::detect('002180032240946700', $scope)->best();
        expect($candidate?->id)->toBe(Clabe::class)->and($candidate?->iso)->toBe(Iso::MX)
            ->and($candidate?->kinds)->toBe([Kind::Bank])
            ->and($candidate?->corroborations)->toBe([Corroboration::Checksum])
            ->and($candidate?->parsed?->compact())->toBe('002180032240946700');
    }
});

it('retains all CLABE zeros in codecs and masks HTTP presentation', function (): void {
    expect(class_exists(Clabe::class))->toBeTrue();
    $codec = new IdentifierCodec('mx.clabe');
    $number = $codec->parse('002180032240946700');
    $presenter = new IdentifierPresenter();
    expect($number)->toBeInstanceOf(Clabe::class)->and($number->compact())->toBe('002180032240946700')
        ->and($codec->parse($number)->compact())->toBe($number->compact())
        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"002180032240946700"')
        ->and($presenter->present($number, 'masked'))->toBe('******************')
        ->and($presenter->present($number, ClabeFormat::Masked))->toBe('******************')
        ->and($presenter->present($number, 'canonical'))->toBe('002180032240946700')
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'mx.clabe', 'iso' => 'MX', 'scheme' => null, 'kinds' => ['bank'],
        ]);
    expect($codec->check('002180032240946701'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('002 180 03224094670 0'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check(' 002180032240946700 '))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps the selected bank identifier type exact without numeric coercion', function (): void {
    expect(class_exists(Clabe::class))->toBeTrue();
    foreach ([['mx.clabe', Bic::parse('ABCDBE22')], ['global.bic', Clabe::parse('002180032240946700')]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('The codec must retain the selected identifier type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    expect(fn () => (new IdentifierCodec('mx.clabe'))->parse(2180032240946700))->toThrow(InputTypeException::class);
});
