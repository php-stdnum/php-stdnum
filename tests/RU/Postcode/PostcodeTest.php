<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\RU\InvalidPostcodeException;
use Stdnum\RU\Postcode;

it('preserves the Russian postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Russian postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    $code = Postcode::parse('125075');
    expect($code->value())->toBe('125075')
        ->and($code->compact())->toBe('125075')
        ->and($code->format())->toBe('125075')
        ->and($code->format(PostalFormat::Separated))->toBe('125075')
        ->and($code->format(PostalFormat::Masked))->toBe('******')
        ->and((string) $code)->toBe('125075')
        ->and($code->jsonSerialize())->toBe('125075');
    foreach (['247112', '125040', '109156', '000000', '999999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Russian postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['12-5075', '12507A', '', '125075 ', '１２３４', "125075\n"]],
        [GenericInvalidReason::InvalidLength, ['12507', '1250750']],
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

it('reproduces the independently calculated Russian postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '125266', 42 => '125601', -42 => '125088', 1216 => '125000', 43 => '125999'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
