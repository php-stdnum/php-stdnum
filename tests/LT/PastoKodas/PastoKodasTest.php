<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\LT\InvalidPastoKodasException;
use Stdnum\LT\PastoKodas;
use Stdnum\Postal\PostalFormat;

it('reads the Lithuanian postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Lithuanian postcode.
    expect(class_exists(PastoKodas::class))->toBeTrue();
    foreach (['04340', '04340'] as $input) {
        $code = PastoKodas::parse($input);
        expect($code->value())->toBe('04340')
            ->and($code->compact())->toBe('04340')
            ->and($code->format())->toBe('04340')
            ->and($code->format(PostalFormat::Separated))->toBe('04340')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('04340')))
            ->and((string) $code)->toBe('04340')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('04340');
    }
    foreach (['60249', '04340', '00000', '99999'] as $value) {
        expect(PastoKodas::check($value))->toBeNull();
    }
    expect(PastoKodas::corroboration())->toBe([]);
});

it('reports typed Lithuanian postcode rejection boundaries', function (): void {
    expect(class_exists(PastoKodas::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['LT-04340', '', '04340 '], '１２３４', "04340\n"]],
        [GenericInvalidReason::InvalidLength, ['4340', '043401']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PastoKodas::check($input))->toBe($reason)
                ->and(PastoKodas::isValid($input))->toBeFalse()
                ->and(PastoKodas::tryParse($input))->toBeNull();
            expect(fn () => PastoKodas::parse($input))->toThrow(InvalidPastoKodasException::class);
        }
    }
});

it('reproduces the independently calculated Lithuanian postcode Faker sequence', function (): void {
    expect(class_exists(PastoKodas::class))->toBeTrue();
    foreach ([0 => '26642', 42 => '60110', -42 => '08863', 362 => '98277', 27615 => '91820', 45196 => '99999'] as $seed => $expected) {
        expect(PastoKodas::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PastoKodas::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PastoKodas::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
