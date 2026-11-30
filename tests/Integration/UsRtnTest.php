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
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\US\Rtn;
use Stdnum\US\RtnFormat;
use Stdnum\Verification\ExistenceVerifiable;

it('selects ABA routing numbers through US and Bank scopes with checksum evidence only', function (): void {
    expect(class_exists(Rtn::class))->toBeTrue();
    $entry = Registry::resolve('us.rtn');
    expect($entry['class'])->toBe(Rtn::class)->and($entry['iso'])->toBe('US')
        ->and(Registry::resolve(Rtn::class))->toBe($entry)
        ->and(Registry::idFor(Rtn::class))->toBe('us.rtn')
        ->and(Registry::kindsOf($entry))->toBe(['bank'])
        ->and(is_a(Rtn::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Rtn::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('us.rtn', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Bank);
    }
    expect(array_column(Scope::country(Iso::US)->resolve(), 'id'))->toContain('us.rtn')
        ->and(array_column(Scope::region(Region::EU)->resolve(), 'id'))->not->toContain('us.rtn')
        ->and(array_column(Scope::global()->resolve(), 'id'))->not->toContain('us.rtn');
    foreach ([Scope::country(Iso::US), Scope::kind(Kind::Bank)] as $scope) {
        // First Citizens NACHA Rev02/2024 printed p14 worked checksum, not a bank-status assertion.
        $candidate = Stdnum::detect('076401251', $scope)->best();
        expect($candidate?->id)->toBe(Rtn::class)->and($candidate?->iso)->toBe(Iso::US)
            ->and($candidate?->kinds)->toBe([Kind::Bank])
            ->and($candidate?->corroborations)->toBe([Corroboration::Checksum])
            ->and($candidate?->parsed?->compact())->toBe('076401251');
    }
    expect(array_column(Stdnum::detect('076401251', Scope::everything())->all(), 'id'))->toContain(Rtn::class);
});

it('preserves every routing digit through the shared codec and masks HTTP presentation completely', function (): void {
    expect(class_exists(Rtn::class))->toBeTrue();
    $codec = new IdentifierCodec('us.rtn');
    $number = $codec->parse('076401251');
    $presenter = new IdentifierPresenter();
    expect($number)->toBeInstanceOf(Rtn::class)->and($number->compact())->toBe('076401251')
        ->and($codec->parse($number)->compact())->toBe($number->compact())
        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"076401251"')
        ->and($presenter->present($number, 'masked'))->toBe('*********')
        ->and($presenter->present($number, RtnFormat::Masked))->toBe('*********')
        ->and($presenter->present($number, 'canonical'))->toBe('076401251')
        ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'us.rtn', 'iso' => 'US', 'scheme' => null, 'kinds' => ['bank'],
        ]);
    expect($codec->check('076401252'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('076 401 251'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check(' 076401251 '))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps domestic and international bank selectors exact and refuses integer coercion', function (): void {
    expect(class_exists(Rtn::class))->toBeTrue();
    foreach ([['us.rtn', Bic::parse('ABCDBE22')], ['global.bic', Rtn::parse('076401251')]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('The selected banking identifier must retain its exact native type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    expect(fn () => (new IdentifierCodec('us.rtn'))->parse(76401251))->toThrow(InputTypeException::class);
});
