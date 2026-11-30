<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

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

it('preserves Canadian personal tax lexical text and explicit masking through selected codecs', function (): void {
    $presenter = new IdentifierPresenter();
    // Constructed FORMAT endpoints, not issued or guaranteed unassigned values.
    foreach ([['ca.itn', Itn::class, '080000000', '099999999'], ['ca.ttn', Ttn::class, '010000000', '039999999']] as [$id, $class, $first, $last]) {
        expect(Registry::resolve($id)['class'])->toBe($class);
        $codec = new IdentifierCodec($id);
        foreach ([$first, $last] as $raw) {
            $value = $codec->parse(" \t".$raw."\r\n");
            expect($value::class)->toBe($class)->and($value->compact())->toBe($raw)
                ->and($codec->parse($value)->compact())->toBe($raw)
                ->and($presenter->present($value, 'masked'))->toBe('0*******'.substr($raw, -1))
                ->and($presenter->present($value, 'canonical'))->toBe($raw)
                ->and($presenter->present($value, 'raw'))->toBe($raw)
                ->and($presenter->metadata($value, ['type', 'iso', 'kinds']))->toBe([
                    'type' => $id, 'iso' => 'CA', 'kinds' => ['person', 'tax'],
                ])
                ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"');
        }
        expect($codec->check(substr($first, 1)))->toBe(GenericInvalidReason::InvalidLength)
            ->and($codec->check('00'.substr($first, 2)))->toBe(GenericInvalidReason::InvalidComponent)
            ->and($codec->check(substr($first, 0, 3).'-'.substr($first, 3)))->toBe(GenericInvalidReason::InvalidFormat);
        expect(fn () => $codec->parse(80000000))->toThrow(InputTypeException::class);
    }
    expect($presenter->nullable(null))->toBeNull();
});

it('refuses wrong selected ITN TTN and SIN objects even when their strings overlap', function (): void {
    // Each lexical specimen also satisfies existing SIN arithmetic; the object
    // class remains part of the selected contract regardless of digit overlap.
    $itn = Itn::parse('080000003');
    $ttn = Ttn::parse('010000008');
    $sin = Sin::parse('080000003');
    foreach ([['ca.itn', $ttn], ['ca.ttn', $itn], ['ca.sin', $itn], ['ca.sin', $ttn], ['ca.itn', $sin]] as [$id, $wrong]) {
        $codec = new IdentifierCodec($id);
        expect(fn () => $codec->parse($wrong))->toThrow(InputTypeException::class);
    }
});

it('keeps Canadian ITN and TTN format-only capability outside generation and authority routing', function (): void {
    foreach ([Itn::class => '080000000', Ttn::class => '010000000'] as $class => $raw) {
        $value = new $class($raw);
        foreach ([SemanticExtractor::class, NationalVatNumber::class, ExistenceVerifiable::class] as $capability) {
            expect($value)->not->toBeInstanceOf($capability);
        }
        expect(is_a($class, Fakeable::class, true))->toBeTrue()
            ->and(method_exists($class, 'fake'))->toBeTrue()
            ->and($class::corroboration())->toBe([])
            ->and(VatRealityRouting::viesEligible($class))->toBeFalse();
        foreach (['getBirthDate', 'getGender', 'getAge', 'getStatus', 'getExpiryDate', 'isIssued', 'isRegistered', 'getResidence', 'getImmigrationStatus'] as $method) {
            expect(method_exists($value, $method))->toBeFalse();
        }
    }
});
