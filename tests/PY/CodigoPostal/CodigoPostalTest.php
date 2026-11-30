<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\PY\CodigoPostal;
use Stdnum\PY\InvalidCodigoPostalException;

it('reads the Paraguayan postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Paraguayan postcode.
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach (['001518', '001518'] as $input) {
        $code = CodigoPostal::parse($input);
        expect($code->value())->toBe('001518')
            ->and($code->compact())->toBe('001518')
            ->and($code->format())->toBe('001518')
            ->and($code->format(PostalFormat::Separated))->toBe('001518')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('001518')))
            ->and((string) $code)->toBe('001518')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('001518');
    }
    foreach (['001218', '120203', '110309', '000000', '179999'] as $value) {
        expect(CodigoPostal::check($value))->toBeNull();
    }
    expect(CodigoPostal::corroboration())->toBe([Corroboration::RegionTable]);
});

it('reports typed Paraguayan postcode rejection boundaries', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['00-15-18', '', '001518 '], '１２３４', "001518\n"]],
        [GenericInvalidReason::InvalidLength, ['01518', '0015181']],
        [GenericInvalidReason::InvalidComponent, ['180000', '999999']],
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

it('reproduces the independently calculated Paraguayan postcode Faker sequence', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach ([0 => '047957', 42 => '108198', -42 => '015953', 362 => '176899', 27615 => '165277', 45196 => '179998'] as $seed => $expected) {
        expect(CodigoPostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
