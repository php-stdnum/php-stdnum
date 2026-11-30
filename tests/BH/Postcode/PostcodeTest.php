<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BH\InvalidPostcodeException;
use Stdnum\BH\Postcode;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Bahraini postcode and retains its canonical text', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['317'] as $input) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe('317')
            ->and($code->compact())->toBe('317')
            ->and($code->format())->toBe('317')
            ->and($code->format(PostalFormat::Separated))->toBe('317')
            ->and($code->format(PostalFormat::Masked))->toBe('***')
            ->and((string) $code)->toBe('317')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('317');
    }
    // Source specimens and unallocated lexical boundaries are documented in Bahraini postcode.
    foreach (['100', '926', '999', '1000', '1099', '1199', '1200', '1212', '1299'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([Corroboration::RegionTable]);
});

it('reports the Bahraini postcode rejection reasons', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['3-17', '1 212', '31A', '', '１２３４', "317\n"]],
        [GenericInvalidReason::InvalidLength, ['99', '10000']],
        [GenericInvalidReason::InvalidComponent, ['099', '000', '0317', '0999', '1300', '9999']],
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

it('reproduces the Bahraini postcode generation boundaries and seeds', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '419', 42 => '821', -42 => '206', 1216 => '100', 43 => '1299'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
