<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\GH\InvalidPostcodeException;
use Stdnum\GH\Postcode;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the Ghanaian postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Ghanaian postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['AK039', 'AK-039', 'ak-039'] as $input) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe('AK039')
            ->and($code->compact())->toBe('AK039')
            ->and($code->format())->toBe('AK039')
            ->and($code->format(PostalFormat::Separated))->toBe('AK-039')
            ->and($code->format(PostalFormat::Masked))->toBe('*****')
            ->and((string) $code)->toBe('AK039')
            ->and($code->jsonSerialize())->toBe('AK039');
    }
    foreach (['GT-372', 'GA-183', 'EN-200', 'a2-1234', 'Z9000', 'AA0000'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Ghanaian postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['1K-039', 'AK--039', 'AK 039', 'AK-03A', 'AK-039-5028', '200543', 'AK_039', '', 'AK039 ', '１２３４', "AK039\n"]],
        [GenericInvalidReason::InvalidLength, ['AK12', 'AK12345']],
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

it('reproduces the independently calculated Ghanaian postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => 'AK266', 42 => 'AK601', -42 => 'AK088', 1216 => 'AK000', 43 => 'AK999'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
