<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EE\InvalidSihtnumberException;
use Stdnum\EE\Sihtnumber;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Estonian postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Estonian postcode.
    expect(class_exists(Sihtnumber::class))->toBeTrue();
    foreach (['69501', '69501'] as $input) {
        $code = Sihtnumber::parse($input);
        expect($code->value())->toBe('69501')
            ->and($code->compact())->toBe('69501')
            ->and($code->format())->toBe('69501')
            ->and($code->format(PostalFormat::Separated))->toBe('69501')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('69501')))
            ->and((string) $code)->toBe('69501')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('69501');
    }
    foreach (['11212', '00000', '99999'] as $value) {
        expect(Sihtnumber::check($value))->toBeNull();
    }
    expect(Sihtnumber::corroboration())->toBe([]);
});

it('reports typed Estonian postcode rejection boundaries', function (): void {
    expect(class_exists(Sihtnumber::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['EE-69501', '', '69501 '], '１２３４', "69501\n"]],
        [GenericInvalidReason::InvalidLength, ['9501', '695011']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Sihtnumber::check($input))->toBe($reason)
                ->and(Sihtnumber::isValid($input))->toBeFalse()
                ->and(Sihtnumber::tryParse($input))->toBeNull();
            expect(fn () => Sihtnumber::parse($input))->toThrow(InvalidSihtnumberException::class);
        }
    }
});

it('reproduces the independently calculated Estonian postcode Faker sequence', function (): void {
    expect(class_exists(Sihtnumber::class))->toBeTrue();
    foreach ([0 => '26642', 42 => '60110', -42 => '08863', 362 => '98277', 27615 => '91820', 45196 => '99999'] as $seed => $expected) {
        expect(Sihtnumber::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Sihtnumber::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Sihtnumber::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
