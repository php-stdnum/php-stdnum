<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BusinessNumber;
use Stdnum\CA\GstHst;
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

it('preserves complete Canadian GST HST account text and explicit disclosure', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    $codec = new IdentifierCodec('ca.gst_hst');
    $presenter = new IdentifierPresenter();
    // Independently constructed FORMAT illustrations; these assert no assignment or status.
    foreach ([['123456789RT0001', '1********RT***1'], ['012345678RT0001', '0********RT***1'], ['000000000RT0000', '0********RT***0'], ['123456789RT9999', '1********RT***9']] as [$raw, $masked]) {
        $separated = substr($raw, 0, 9).' RT '.substr($raw, 11);
        $value = $codec->parse(" \t".strtolower($separated)."\r\n");
        expect($value::class)->toBe(GstHst::class)
            ->and($value->compact())->toBe($raw)
            ->and(strlen($value->compact()))->toBe(15)
            ->and($codec->parse($value)->compact())->toBe($raw)
            ->and($presenter->present($value, 'masked'))->toBe($masked)
            ->and($presenter->present($value, 'canonical'))->toBe($raw)
            ->and($presenter->present($value, 'separated'))->toBe($separated)
            ->and($presenter->metadata($value, ['type', 'iso', 'kinds']))->toBe([
                'type' => 'ca.gst_hst', 'iso' => 'CA', 'kinds' => ['vat', 'tax'],
            ])
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"');
    }
    expect($presenter->nullable(null))->toBeNull()
        ->and(Registry::resolve('ca.gst_hst')['class'])->toBe(GstHst::class);
});

it('keeps GST HST lexical failure reasons and selected BN identity distinct', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    $account = new IdentifierCodec('ca.gst_hst');
    $bn = new IdentifierCodec('ca.business_number');
    foreach (['12345678RT0001', '123456789RT000', '123456789RT00001'] as $input) {
        expect($account->check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['123456789', '123456789RP0001', '123456789RC0001', '123456789RTABCD', '123456789 RT0001', '123456789RT 0001', 'CA123456789RT0001', "123456789\tRT\t0001"] as $input) {
        expect($account->check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
    expect(fn () => $account->parse(1234567890001))->toThrow(InputTypeException::class)
        ->and(fn () => $account->parse(BusinessNumber::parse('012345678')))->toThrow(InputTypeException::class)
        ->and(fn () => $bn->parse(GstHst::parse('012345678RT0001')))->toThrow(InputTypeException::class)
        ->and($bn->check('012345678RT0001'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('keeps GST HST format evidence outside checksum generation and registration capabilities', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    $value = new GstHst('000000000RT0000');
    foreach ([SemanticExtractor::class, NationalVatNumber::class, ExistenceVerifiable::class] as $capability) {
        expect($value)->not->toBeInstanceOf($capability);
    }
    expect($value)->toBeInstanceOf(Fakeable::class)
        ->and(method_exists($value, 'fake'))->toBeTrue()
        ->and($value->corroboration())->toBe([])
        ->and(VatRealityRouting::viesEligible(GstHst::class))->toBeFalse();
    foreach (['getHolderType', 'getStatus', 'isIssued', 'isRegistered', 'isCompany', 'isSimplified', 'isOrdinary', 'getRegistrationDate'] as $method) {
        expect(method_exists($value, $method))->toBeFalse();
    }
});
