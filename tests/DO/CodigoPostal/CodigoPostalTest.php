<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DO\CodigoPostal;
use Stdnum\DO\InvalidCodigoPostalException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Dominican postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Dominican postcode.
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach (['10101', '10101'] as $input) {
        $code = CodigoPostal::parse($input);
        expect($code->value())->toBe('10101')
            ->and($code->compact())->toBe('10101')
            ->and($code->format())->toBe('10101')
            ->and($code->format(PostalFormat::Separated))->toBe('10101')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('10101')))
            ->and((string) $code)->toBe('10101')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('10101');
    }
    foreach (['11903', '10100', '00000', '99999'] as $value) {
        expect(CodigoPostal::check($value))->toBeNull();
    }
    expect(CodigoPostal::corroboration())->toBe([]);
});

it('reports typed Dominican postcode rejection boundaries', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['DO-10101', '', '10101 '], '１２３４', "10101\n"]],
        [GenericInvalidReason::InvalidLength, ['0101', '101011']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(CodigoPostal::check($input))->toBe($reason)
                ->and(CodigoPostal::isValid($input))->toBeFalse()
                ->and(CodigoPostal::tryParse($input))->toBeNull();
            expect(fn () => CodigoPostal::parse($input))->toThrow(InvalidCodigoPostalException::class);
        }
    }
});

it('reproduces the independently calculated Dominican postcode Faker sequence', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach ([0 => '10126', 42 => '10160', -42 => '10108', 362 => '10198', 27615 => '10191', 45196 => '10199'] as $seed => $expected) {
        expect(CodigoPostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
