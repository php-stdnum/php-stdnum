<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\JO\InvalidPostcodeException;
use Stdnum\JO\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Jordanian postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Jordanian postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    $code = Postcode::parse('11937');
    expect($code->value())->toBe('11937')
        ->and($code->compact())->toBe('11937')
        ->and($code->format())->toBe('11937')
        ->and($code->format(PostalFormat::Separated))->toBe('11937')
        ->and($code->format(PostalFormat::Masked))->toBe('*****')
        ->and((string) $code)->toBe('11937')
        ->and($code->jsonSerialize())->toBe('11937');
    foreach (['11118', '11190', '00000', '99999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Jordanian postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['11-937', '1193A', '', '11937 ', '１２３４', "11937\n"]],
        [GenericInvalidReason::InvalidLength, ['1193', '119370']],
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

it('reproduces the independently calculated Jordanian postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '11126', 42 => '11160', -42 => '11108', 35 => '11100', 43 => '11199'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
