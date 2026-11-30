<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\KW\InvalidPostcodeException;
use Stdnum\KW\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Kuwaiti postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Kuwaiti postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    $code = Postcode::parse('54404');
    expect($code->value())->toBe('54404')
        ->and($code->compact())->toBe('54404')
        ->and($code->format())->toBe('54404')
        ->and($code->format(PostalFormat::Separated))->toBe('54404')
        ->and($code->format(PostalFormat::Masked))->toBe('*****')
        ->and((string) $code)->toBe('54404')
        ->and($code->jsonSerialize())->toBe('54404');
    foreach (['54551', '13009', '00020', '00000', '99999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Kuwaiti postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['54-404', '5440A', '', '54404 ', '１２３４', "54404\n"]],
        [GenericInvalidReason::InvalidLength, ['5440', '544040']],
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

it('reproduces the independently calculated Kuwaiti postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '54403', 42 => '54406', -42 => '54401', 7 => '54401', 4 => '54409'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
