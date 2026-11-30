<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Tfn;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\SemanticExtractor;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Reality\VatRealityRouting;
use Stdnum\Verification\ExistenceVerifiable;

beforeEach(function (): void {
    expect(class_exists(Tfn::class))->toBeTrue();
});

it('preserves each direct-weight TFN width and leading zeros through codec and presentation', function (): void {
    // Direct products: 6*1+9*3=33 at width8; 9*1+10*9=99 at width9.
    $codec = new IdentifierCodec('au.tfn');
    $presenter = new IdentifierPresenter();
    foreach ([['00000013', '000 000 13', '0******3'], ['000000019', '000 000 019', '0*******9']] as [$raw, $separated, $masked]) {
        $object = $codec->parse(" \t".$separated."\r\n");
        expect($object)->toBeInstanceOf(Tfn::class)
            ->and($object->compact())->toBe($raw)
            ->and($presenter->present($object, 'masked'))->toBe($masked)
            ->and($presenter->present($object, 'canonical'))->toBe($raw)
            ->and($presenter->present($object, 'raw'))->toBe($raw)
            ->and($presenter->present($object, 'separated'))->toBe($separated)
            ->and($codec->parse($presenter->present($object, 'separated'))->compact())->toBe($raw)
            ->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
            ->and((string) $object)->toBe($raw)
            ->and($presenter->metadata($object, ['type', 'iso', 'kinds']))->toBe([
                'type' => 'au.tfn', 'iso' => 'AU', 'kinds' => ['tax', 'company', 'person'],
            ]);
    }
    expect($presenter->nullable(null))->toBeNull()
        ->and($codec->check('000000013'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('keeps TFN objects distinct from same-digit identifiers and administrative reporting codes', function (): void {
    $codec = new IdentifierCodec('au.tfn');
    $tfn = Tfn::parse('123456782');
    foreach (['us.ein', 'us.ssn', 'ca.sin'] as $other) {
        $wrong = (new IdentifierCodec($other))->parse('123456782');
        expect(fn () => $codec->parse($wrong))->toThrow(InputTypeException::class)
            ->and(fn () => (new IdentifierCodec($other))->parse($tfn))->toThrow(InputTypeException::class);
    }
    expect($codec->parse($tfn))->toBeInstanceOf(Tfn::class)
        ->and($codec->check('000000000'))->toBe(GenericInvalidReason::InvalidComponent)
        ->and($codec->check('123456783'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('123-456-782'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check('1234567'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Registry::resolve('au.tfn')['class'])->toBe(Tfn::class);
});

it('adds TFN detection with checksum evidence and maximal possible purposes only', function (): void {
    $input = '123456782';
    foreach ([Kind::Tax, Kind::Person, Kind::Company] as $kind) {
        $classes = array_map(static fn ($candidate): string => $candidate->id, Stdnum\Stdnum::detect($input, Scope::kind($kind))->all());
        expect($classes)->toContain(Tfn::class);
    }
    $australian = Stdnum\Stdnum::detect($input, Scope::country(Iso::AU))->all();
    expect($australian)->toHaveCount(1)
        ->and($australian[0]->id)->toBe(Tfn::class)
        ->and($australian[0]->corroborations)->toBe([Corroboration::Checksum])
        ->and($australian[0]->parsed->compact())->toBe($input);
});

it('offers no holder demographic tax-status or existence capability on TFN', function (): void {
    $object = new Tfn('12345679');
    expect($object)->not->toBeInstanceOf(SemanticExtractor::class)
        ->and($object)->not->toBeInstanceOf(NationalVatNumber::class)
        ->and($object)->not->toBeInstanceOf(ExistenceVerifiable::class)
        ->and(VatRealityRouting::viesEligible(Tfn::class))->toBeFalse();
    foreach (['getBirthDate', 'getGender', 'getAge', 'getNationality', 'getLegalForm', 'isIssued', 'isRegistered', 'isTaxEligible', 'isExempt', 'getPensionStatus', 'getImmigrationStatus'] as $method) {
        expect(method_exists($object, $method))->toBeFalse();
    }
});
