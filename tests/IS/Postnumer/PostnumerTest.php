<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\IS\InvalidPostnumerException;
use Stdnum\IS\Postnumer;
use Stdnum\Postal\PostalFormat;

it('reads the Icelandic postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Icelandic postcode.
    expect(class_exists(Postnumer::class))->toBeTrue();
    foreach (['220', '220'] as $input) {
        $code = Postnumer::parse($input);
        expect($code->value())->toBe('220')
            ->and($code->compact())->toBe('220')
            ->and($code->format())->toBe('220')
            ->and($code->format(PostalFormat::Separated))->toBe('220')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('220')))
            ->and((string) $code)->toBe('220')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('220');
    }
    foreach (['121', '101', '000', '999'] as $value) {
        expect(Postnumer::check($value))->toBeNull();
    }
    expect(Postnumer::corroboration())->toBe([]);
});

it('reports typed Icelandic postcode rejection boundaries', function (): void {
    expect(class_exists(Postnumer::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['IS-220', '', '220 '], '１２３４', "220\n"]],
        [GenericInvalidReason::InvalidLength, ['20', '2201']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postnumer::check($input))->toBe($reason)
                ->and(Postnumer::isValid($input))->toBeFalse()
                ->and(Postnumer::tryParse($input))->toBeNull();
            expect(fn () => Postnumer::parse($input))->toThrow(InvalidPostnumerException::class);
        }
    }
});

it('reproduces the independently calculated Icelandic postcode Faker sequence', function (): void {
    expect(class_exists(Postnumer::class))->toBeTrue();
    foreach ([0 => '339', 42 => '640', -42 => '179', 362 => '984', 27615 => '926', 45196 => '999'] as $seed => $expected) {
        expect(Postnumer::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postnumer::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postnumer::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
