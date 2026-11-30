<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BusinessNumber;
use Stdnum\CA\Itn;
use Stdnum\CA\Sin;
use Stdnum\CA\Ttn;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Reality\VatRealityRouting;
use Stdnum\Verification\ExistenceVerifiable;

it('preserves Canadian BN lexical text and requires explicit canonical disclosure', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    $codec = new IdentifierCodec('ca.business_number');
    $presenter = new IdentifierPresenter();
    // Independently constructed FORMAT examples; none asserts issuance or a checksum.
    foreach ([['123456789', '1*******9'], ['012345678', '0*******8'], ['000000000', '0*******0'], ['999999999', '9*******9']] as [$raw, $masked]) {
        $value = $codec->parse(" \t".$raw."\r\n");
        expect($value::class)->toBe(BusinessNumber::class)
            ->and($value->compact())->toBe($raw)
            ->and(strlen($value->compact()))->toBe(9)
            ->and($codec->parse($value)->compact())->toBe($raw)
            ->and($presenter->present($value, 'masked'))->toBe($masked)
            ->and($presenter->present($value, 'canonical'))->toBe($raw)
            ->and($presenter->metadata($value, ['type', 'iso', 'kinds']))->toBe([
                'type' => 'ca.business_number', 'iso' => 'CA', 'kinds' => ['tax'],
            ])
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"');
    }
    expect($presenter->nullable(null))->toBeNull()
        ->and(Registry::resolve('ca.business_number')['class'])->toBe(BusinessNumber::class);
});

it('keeps Canadian BN format and length failures distinct without account coercion', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    $codec = new IdentifierCodec('ca.business_number');
    foreach (['12345678', '1234567890'] as $input) {
        expect($codec->check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['CA123456789', '123456789RT0001', '123456789 RT 0001', '123 456789', '123-456-789', "123456789\0", "\u{00A0}123456789"] as $input) {
        expect($codec->check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    expect(fn () => $codec->parse(123456789))->toThrow(InputTypeException::class);
});

it('refuses wrong selected Canadian BN objects regardless of matching digits', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    $codec = new IdentifierCodec('ca.business_number');
    foreach ([Sin::parse('000000018'), Itn::parse('080000000'), Ttn::parse('010000000')] as $wrong) {
        expect(fn () => $codec->parse($wrong))->toThrow(InputTypeException::class);
        $bn = BusinessNumber::parse($wrong->compact());
        expect(fn () => (new IdentifierCodec($wrong::class))->parse($bn))->toThrow(InputTypeException::class);
    }
});

it('keeps Canadian BN lexical capability outside generation semantics and authority routing', function (): void {
    expect(class_exists(BusinessNumber::class))->toBeTrue();
    $value = new BusinessNumber('123456789');
    foreach ([SemanticExtractor::class, NationalVatNumber::class, ExistenceVerifiable::class] as $capability) {
        expect($value)->not->toBeInstanceOf($capability);
    }
    expect($value)->toBeInstanceOf(Fakeable::class)
        ->and(method_exists($value, 'fake'))->toBeTrue()
        ->and($value->corroboration())->toBe([])
        ->and(VatRealityRouting::viesEligible(BusinessNumber::class))->toBeFalse();
    foreach (['getHolderType', 'getStatus', 'isIssued', 'isRegistered', 'isCompany', 'getTaxAccount', 'getGstHstRegistration'] as $method) {
        expect(method_exists($value, $method))->toBeFalse();
    }
});
