<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AZ\InvalidPostcodeException;
use Stdnum\AZ\Postcode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Azerbaijani postal index and retains its canonical text', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['AZ1010', 'az1010', 'Az 1010', 'az-1010'] as $input) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe('AZ1010')
            ->and($code->compact())->toBe('AZ1010')
            ->and($code->format())->toBe('AZ1010')
            ->and($code->format(PostalFormat::Separated))->toBe('AZ1010')
            ->and($code->format(PostalFormat::Masked))->toBe('******')
            ->and((string) $code)->toBe('AZ1010')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('AZ1010');
    }
    // Source specimens and unallocated lexical boundaries are documented in Azerbaijani postal index.
    foreach (['AZ0100', 'AZ6715', 'AZ1014', 'AZ0000', 'AZ9999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports the Azerbaijani postal index rejection reasons', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['1010', 'AZ--1010', 'AZ  1010', 'AZ10O0', 'ÅZ1010', '', '１２３４', "AZ1010\n"]],
        [GenericInvalidReason::InvalidLength, ['AZ101', 'AZ10100']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::isValid($input))->toBeFalse()
                ->and(Postcode::tryParse($input))->toBeNull();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the Azerbaijani postal index generation boundaries and seeds', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => 'AZ1026', 42 => 'AZ1060', -42 => 'AZ1008', 35 => 'AZ1000', 43 => 'AZ1099'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
