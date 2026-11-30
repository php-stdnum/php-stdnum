<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\OM\InvalidPostcodeException;
use Stdnum\OM\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Omani postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Omani postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    $code = Postcode::parse('133');
    expect($code->value())->toBe('133')
        ->and($code->compact())->toBe('133')
        ->and($code->format())->toBe('133')
        ->and($code->format(PostalFormat::Separated))->toBe('133')
        ->and($code->format(PostalFormat::Masked))->toBe('***')
        ->and((string) $code)->toBe('133')
        ->and($code->jsonSerialize())->toBe('133');
    foreach (['112', '311', '100', '114', '000', '999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Omani postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['13-3', '13A', '', '133 ', '１２３４', "133\n"]],
        [GenericInvalidReason::InvalidLength, ['13', '1330']],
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

it('reproduces the independently calculated Omani postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '126', 42 => '160', -42 => '108', 35 => '100', 43 => '199'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
