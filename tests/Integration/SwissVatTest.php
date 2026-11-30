<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\Uid;
use Stdnum\CH\Vat;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Registry\Registry;

it('keeps Swiss UID and marked VAT objects distinct in both selected codecs', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('ch.vat');
    $uid = new Uid('CHE123456788');
    $vat = new Vat('CHE123456788TVA');
    $uidCodec = new IdentifierCodec('ch.uid');
    $vatCodec = new IdentifierCodec('ch.vat');
    expect(fn () => $vatCodec->parse($uid))->toThrow(InputTypeException::class)
        ->and(fn () => $uidCodec->parse($vat))->toThrow(InputTypeException::class)
        ->and($vatCodec->parse($vat)->compact())->toBe('CHE123456788MWST')
        ->and($uidCodec->parse($uid)->compact())->toBe('CHE123456788')
        ->and($vatCodec->check('CHE123456788'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($uidCodec->check('CHE123456788MWST'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('retains Swiss VAT leading zeros context and explicit disclosure across shared presentations', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('ch.vat');
    // Independent body00000001 sum4/control7; supplied tax context is separate.
    $codec = new IdentifierCodec('ch.vat');
    $object = $codec->parse("\tche-000.000.017 iva\r");
    $presenter = new IdentifierPresenter();
    expect($object::class)->toBe(Vat::class)
        ->and($object->compact())->toBe('CHE000000017MWST')
        ->and($presenter->present($object, 'masked'))->toBe('CHE0*******7MWST')
        ->and($presenter->present($object, 'canonical'))->toBe('CHE000000017MWST')
        ->and($presenter->present($object, 'separated'))->toBe('CHE-000.000.017 MWST')
        ->and($presenter->metadata($object, ['type', 'iso', 'kinds']))->toBe([
            'type' => 'ch.vat', 'iso' => 'CH', 'kinds' => ['vat'],
        ])
        ->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('"CHE000000017MWST"');
    foreach (['raw', 'separated'] as $format) {
        expect($codec->parse($presenter->present($object, $format))->compact())->toBe('CHE000000017MWST');
    }
    expect($presenter->nullable(null))->toBeNull();
});

it('keeps the independently calculated Swiss VAT mask and source language normalization', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('ch.vat');
    $presenter = new IdentifierPresenter();
    foreach (['MWST', 'TVA', 'IVA'] as $suffix) {
        $object = (new IdentifierCodec('ch.vat'))->parse('CHE 123 456 788 '.$suffix);
        expect($presenter->present($object, 'masked'))->toBe('CHE1*******8MWST')
            ->and($presenter->present($object, 'canonical'))->toBe('CHE123456788MWST')
            ->and($presenter->present($object, 'separated'))->toBe('CHE-123.456.788 MWST');
    }
});
