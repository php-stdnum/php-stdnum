<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\LV\InvalidPastaIndekssException;
use Stdnum\LV\PastaIndekss;
use Stdnum\Postal\PostalFormat;

it('reads the Latvian postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Latvian postcode.
    expect(class_exists(PastaIndekss::class))->toBeTrue();
    foreach (['LV1002', 'LV-1002', 'lv-1002'] as $input) {
        $code = PastaIndekss::parse($input);
        expect($code->value())->toBe('LV1002')
            ->and($code->compact())->toBe('LV1002')
            ->and($code->format())->toBe('LV1002')
            ->and($code->format(PostalFormat::Separated))->toBe('LV-1002')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('LV1002')))
            ->and((string) $code)->toBe('LV1002')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('LV1002');
    }
    foreach (['LV1046', 'LV4035', 'LV0000', 'LV9999'] as $value) {
        expect(PastaIndekss::check($value))->toBeNull();
    }
    expect(PastaIndekss::corroboration())->toBe([]);
});

it('reports typed Latvian postcode rejection boundaries', function (): void {
    expect(class_exists(PastaIndekss::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['1002', 'LV--1002', 'LA-1002', 'LV_1002', '', 'LV1002 '], '１２３４', "LV1002\n"]],
        [GenericInvalidReason::InvalidLength, ['LV101', 'LV10100']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PastaIndekss::check($input))->toBe($reason)
                ->and(PastaIndekss::isValid($input))->toBeFalse()
                ->and(PastaIndekss::tryParse($input))->toBeNull();
            expect(fn () => PastaIndekss::parse($input))->toThrow(InvalidPastaIndekssException::class);
        }
    }
});

it('reproduces the independently calculated Latvian postcode Faker sequence', function (): void {
    expect(class_exists(PastaIndekss::class))->toBeTrue();
    foreach ([0 => 'LV1266', 42 => 'LV1601', -42 => 'LV1088', 362 => 'LV1982', 27615 => 'LV1918', 45196 => 'LV1999'] as $seed => $expected) {
        expect(PastaIndekss::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PastaIndekss::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PastaIndekss::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
