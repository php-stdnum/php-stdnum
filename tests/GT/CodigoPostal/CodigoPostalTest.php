<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\GT\CodigoPostal;
use Stdnum\GT\InvalidCodigoPostalException;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Guatemalan postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Guatemalan postcode.
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach (['01067', '01067'] as $input) {
        $code = CodigoPostal::parse($input);
        expect($code->value())->toBe('01067')
            ->and($code->compact())->toBe('01067')
            ->and($code->format())->toBe('01067')
            ->and($code->format(PostalFormat::Separated))->toBe('01067')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('01067')))
            ->and((string) $code)->toBe('01067')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('01067');
    }
    foreach (['01000', '01001', '09001', '22000', '00000', '99999'] as $value) {
        expect(CodigoPostal::check($value))->toBeNull();
    }
    expect(CodigoPostal::corroboration())->toBe([]);
});

it('reports typed Guatemalan postcode rejection boundaries', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['01067-', '01-067', '', '01067 '], '１２３４', "01067\n"]],
        [GenericInvalidReason::InvalidLength, ['1067', '010671']],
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

it('reproduces the independently calculated Guatemalan postcode Faker sequence', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach ([0 => '01055', 42 => '01061', -42 => '01052', 362 => '01068', 27615 => '01067', 45196 => '01068'] as $seed => $expected) {
        expect(CodigoPostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
