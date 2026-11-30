<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MM\InvalidPostcodeException;
use Stdnum\MM\Postcode;
use Stdnum\Postal\PostalFormat;

it('reads the Myanmar quarter or village tract postcode and retains its canonical text', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['0505001'] as $input) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe('0505001')
            ->and($code->compact())->toBe('0505001')
            ->and($code->format())->toBe('0505001')
            ->and($code->format(PostalFormat::Separated))->toBe('0505001')
            ->and($code->format(PostalFormat::Masked))->toBe('*******')
            ->and((string) $code)->toBe('0505001')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('0505001');
    }
    // Source specimens and unallocated lexical boundaries are documented in Myanmar quarter or village tract postcode.
    foreach (['0213202', '1118001', '0868002', '1501007', '0000000', '9999999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports the Myanmar quarter or village tract postcode rejection reasons', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['05 05 001', '0505-001', ',0505001', '', '１２３４', "0505001\n"]],
        [GenericInvalidReason::InvalidLength, ['08145', '087301', '05050010']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::isValid($input))->toBeFalse()
                ->and(Postcode::tryParse($input))->toBeNull();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the Myanmar quarter or village tract postcode generation boundaries and seeds', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '0505267', 42 => '0505601', -42 => '0505089', 1216 => '0505001', 43 => '0505999'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
