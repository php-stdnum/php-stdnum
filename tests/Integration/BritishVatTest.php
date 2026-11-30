<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Scope;
use Stdnum\GB\CompanyNumber;
use Stdnum\GB\Nino;
use Stdnum\GB\Vat;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Registry\Registry;
use Stdnum\Registry\UnsupportedIdentifiers;

it('keeps national British VAT NINO and Companies House objects exact in selected codecs', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.vat');
    $vat = new Vat('012345620');
    $codec = new IdentifierCodec('gb.vat');
    foreach (['gb.company_number' => new CompanyNumber('00007312'), 'gb.nino' => new Nino('AB123456A')] as $id => $other) {
        expect(fn () => $codec->parse($other))->toThrow(InputTypeException::class)
            ->and(fn () => (new IdentifierCodec($id))->parse($vat))->toThrow(InputTypeException::class);
    }
    expect($codec->parse($vat))->toBeInstanceOf(Vat::class)
        ->and(Registry::resolve('GB.VAT')['class'])->toBe(Vat::class);
});

it('preserves British VAT zeros branch and special identity with canonical output and explicit masking', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.vat');
    $codec = new IdentifierCodec('gb.vat');
    $presenter = new IdentifierPresenter();
    foreach ([
        ['GB012345620', 'GB0*******0', 'GB 012 3456 20'],
        ['GB012345620000', 'GB0**********0', 'GB 012 3456 20 000'],
        ['GBGD123', 'GBGD***', 'GB GD123'],
        ['GBHA567', 'GBHA***', 'GB HA567'],
    ] as [$canonical, $masked, $separated]) {
        $object = $codec->parse(strtolower($separated));
        expect($object::class)->toBe(Vat::class)->and($object->compact())->toBe($canonical)
            ->and($presenter->present($object, 'masked'))->toBe($masked)
            ->and($presenter->present($object, 'canonical'))->toBe($canonical)
            ->and($presenter->present($object, 'separated'))->toBe($separated)
            ->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('"'.$canonical.'"')
            ->and($presenter->metadata($object, ['type', 'iso', 'kinds']))->toBe([
                'type' => 'gb.vat', 'iso' => 'GB', 'kinds' => ['vat'],
            ]);
        foreach (['raw', 'separated'] as $format) {
            expect($codec->parse($presenter->present($object, $format))->compact())->toBe($canonical);
        }
    }
    expect($presenter->nullable(null))->toBeNull();
});

it('declares the national British XI context gap without changing the EU dispatcher', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.vat');
    foreach (['XI234567847', 'xi 234 5678 47', 'XI234567848'] as $input) {
        expect(UnsupportedIdentifiers::isDeclaredClass(Vat::class, $input))->toBeTrue()
            ->and((new IdentifierCodec('gb.vat'))->check($input))->toBe(GenericInvalidReason::UnsupportedIdentifierClass);
    }
    expect(Stdnum\EU\Vat::isValid('GB234567847'))->toBeFalse()
        ->and(Stdnum\EU\Vat::isValid('XI234567847'))->toBeFalse();
});

it('detects numeric British VAT with a checked core and special series with no checksum evidence', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('gb.vat');
    foreach (['GB234567847' => [Corroboration::Checksum], 'GBGD123' => [], 'GBHA567' => []] as $value => $expected) {
        $candidates = Stdnum\Stdnum::detect($value, Scope::country(Iso::GB));
        $vat = array_values(array_filter($candidates->all(), static fn ($candidate): bool => $candidate->id === Vat::class));
        expect($vat)->toHaveCount(1)->and($vat[0]->corroborations)->toBe($expected)
            ->and($vat[0]->parsed->compact())->toBe($value);
    }
});
