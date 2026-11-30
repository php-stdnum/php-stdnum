<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BY\InvalidPostcodeException;
use Stdnum\BY\Postcode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Belarusian postal index and retains its canonical text', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['220050'] as $input) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe('220050')
            ->and($code->compact())->toBe('220050')
            ->and($code->format())->toBe('220050')
            ->and($code->format(PostalFormat::Separated))->toBe('220050')
            ->and($code->format(PostalFormat::Masked))->toBe('******')
            ->and((string) $code)->toBe('220050')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('220050');
    }
    // Source specimens and unallocated lexical boundaries are documented in Belarusian postal index.
    foreach (['220005', '220068', '223709', '222612', '000000', '999999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports the Belarusian postal index rejection reasons', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['BY-220050', '220 050', '220050,', '', '１２３４', "220050\n"]],
        [GenericInvalidReason::InvalidLength, ['22005', '2200500']],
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

it('reproduces the Belarusian postal index generation boundaries and seeds', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '220026', 42 => '220060', -42 => '220008', 35 => '220000', 43 => '220099'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
