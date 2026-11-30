<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Cbu;
use Stdnum\AR\CbuFormat;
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
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('selects CBU through Argentina and Bank scopes with two local controls', function (): void {
    expect(class_exists(Cbu::class))->toBeTrue();
    $entry = Registry::resolve('ar.cbu');
    expect($entry['class'])->toBe(Cbu::class)->and($entry['iso'])->toBe('AR')
        ->and(Registry::resolve(Cbu::class))->toBe($entry)
        ->and(Registry::idFor(Cbu::class))->toBe('ar.cbu')
        ->and(Registry::kindsOf($entry))->toBe(['bank'])
        ->and(is_a(Cbu::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Cbu::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('ar.cbu', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Bank);
    }
    expect(array_column(Scope::country(Iso::AR)->resolve(), 'id'))->toBe(['ar.cbu', 'ar.cpa', 'ar.cuit', 'ar.cvu', 'ar.dni', 'ar.passport'])
        ->and(array_column(Scope::global()->resolve(), 'id'))->not->toContain('ar.cbu');
    foreach ([Scope::country(Iso::AR), Scope::kind(Kind::Bank)] as $scope) {
        // BCRA published CBU illustration; no account existence or ownership claim.
        $candidate = Stdnum::detect('0110138202011100377664', $scope)->best();
        expect($candidate?->id)->toBe(Cbu::class)->and($candidate?->iso)->toBe(Iso::AR)
            ->and($candidate?->kinds)->toBe([Kind::Bank])
            ->and($candidate?->corroborations)->toBe([Corroboration::Checksum])
            ->and($candidate?->parsed?->compact())->toBe('0110138202011100377664');
    }
    $broad = Stdnum::detect('0110138202011100377664', Scope::everything());
    expect(array_column($broad->all(), 'id'))->toBe([Cbu::class, \Stdnum\BO\Ci::class, \Stdnum\CR\Cpj::class, \Stdnum\NG\Rc::class, \Stdnum\PY\Cedula::class])
        ->and($broad->top()[0]->parsed?->compact())->toBe('0110138202011100377664')
        ->and($broad->isAmbiguous())->toBeTrue()->and($broad->best())->toBeNull();
});

it('retains fixed width CBU fields in codecs and masks HTTP presentation', function (): void {
    expect(class_exists(Cbu::class))->toBeTrue();
    $codec = new IdentifierCodec('ar.cbu');
    $number = $codec->parse('0110138202011100377664');
    $presenter = new IdentifierPresenter();
    expect($number)->toBeInstanceOf(Cbu::class)->and($number->compact())->toBe('0110138202011100377664')
        ->and($codec->parse($number)->compact())->toBe($number->compact())
        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"0110138202011100377664"')
        ->and($presenter->present($number, 'masked'))->toBe(str_repeat('*', 22))
        ->and($presenter->present($number, CbuFormat::Masked))->toBe(str_repeat('*', 22))
        ->and($presenter->present($number, 'canonical'))->toBe('0110138202011100377664')
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'ar.cbu', 'iso' => 'AR', 'scheme' => null, 'kinds' => ['bank'],
        ]);
    expect($codec->check('0110138302011100377664'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('0110138202011100377665'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('01101382 02011100377664'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check(' 0110138202011100377664 '))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps CVU identity outside CBU parsing and scoped detection', function (): void {
    expect(class_exists(Cbu::class))->toBeTrue();
    // Constructed checksum-correct 000-prefix shape; no valid or issued CVU is asserted.
    $cvuShape = str_repeat('0', 22);
    expect(Cbu::check($cvuShape))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Cbu::tryParse($cvuShape))->toBeNull();
    foreach ([Scope::country(Iso::AR), Scope::kind(Kind::Bank), Scope::everything()] as $scope) {
        expect(array_column(Stdnum::detect($cvuShape, $scope)->all(), 'id'))->not->toContain(Cbu::class);
    }
    expect(array_column(Registry::all(), 'id'))->toContain('ar.cbu', 'ar.cvu');
    foreach ([Scope::country(Iso::MX), Scope::country(Iso::US), Scope::global()] as $scope) {
        expect(array_column(Stdnum::detect('0110138202011100377664', $scope)->all(), 'id'))->not->toContain(Cbu::class);
    }
});

it('keeps the selected CBU type exact at integration boundaries', function (): void {
    expect(class_exists(Cbu::class))->toBeTrue();
    foreach ([['ar.cbu', Bic::parse('ABCDBE22')], ['global.bic', Cbu::parse('0110138202011100377664')]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('The codec must retain the selected identifier type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    expect(fn () => (new IdentifierCodec('ar.cbu'))->parse(110138202011100377664.0))->toThrow(InputTypeException::class);
});
