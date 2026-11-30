<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AM\InvalidPostcodeException;
use Stdnum\AM\Postcode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the Armenian postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Armenian postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    $code = Postcode::parse('0002');
    expect($code->value())->toBe('0002')
        ->and($code->compact())->toBe('0002')
        ->and($code->format())->toBe('0002')
        ->and($code->format(PostalFormat::Separated))->toBe('0002')
        ->and($code->format(PostalFormat::Masked))->toBe('****')
        ->and((string) $code)->toBe('0002')
        ->and($code->jsonSerialize())->toBe('0002');
    foreach (['0001', '0601', '0010', '3101', '0000', '9999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Armenian postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['00-02', '000A', '', '0002 ', '１２３４', "0002\n"]],
        [GenericInvalidReason::InvalidLength, ['000', '00020', '375026']],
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

it('reproduces the independently calculated Armenian postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '0027', 42 => '0060', -42 => '0009', 35 => '0001', 43 => '0099'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
