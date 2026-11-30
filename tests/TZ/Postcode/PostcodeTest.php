<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\TZ\InvalidPostcodeException;
use Stdnum\TZ\Postcode;

it('preserves the Tanzanian postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Tanzanian postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    $code = Postcode::parse('11101');
    expect($code->value())->toBe('11101')
        ->and($code->compact())->toBe('11101')
        ->and($code->format())->toBe('11101')
        ->and($code->format(PostalFormat::Separated))->toBe('11101')
        ->and($code->format(PostalFormat::Masked))->toBe('*****')
        ->and((string) $code)->toBe('11101')
        ->and($code->jsonSerialize())->toBe('11101');
    foreach (['14111', '23100', '71000', '75000', '10000', '79999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([Corroboration::RegionTable]);
});

it('reports typed Tanzanian postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['11-101', '1110A', '', '11101 ', '１２３４', "11101\n"]],
        [GenericInvalidReason::InvalidLength, ['1110', '111010']],
        [GenericInvalidReason::InvalidComponent, ['00000', '89999', '90000']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(Postcode::isValid($input))->toBeFalse();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independently calculated Tanzanian postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '11127', 42 => '11160', -42 => '11109', 35 => '11101', 43 => '11199'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
