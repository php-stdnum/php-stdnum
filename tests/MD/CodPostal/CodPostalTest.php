<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MD\CodPostal;
use Stdnum\MD\InvalidCodPostalException;
use Stdnum\Postal\PostalFormat;

it('reads the Moldovan postal code and retains its canonical text', function (): void {
    expect(class_exists(CodPostal::class))->toBeTrue();
    foreach (['MD2012', 'md-2012'] as $input) {
        $code = CodPostal::parse($input);
        expect($code->value())->toBe('MD2012')
            ->and($code->compact())->toBe('MD2012')
            ->and($code->format())->toBe('MD2012')
            ->and($code->format(PostalFormat::Separated))->toBe('MD-2012')
            ->and($code->format(PostalFormat::Masked))->toBe('******')
            ->and((string) $code)->toBe('MD2012')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('MD2012');
    }
    // Source specimens and unallocated lexical boundaries are documented in Moldovan postal code.
    foreach (['2012', 'mD3436', 'MD-3121', 'MD-0000', '9999'] as $value) {
        expect(CodPostal::check($value))->toBeNull();
    }
    expect(CodPostal::corroboration())->toBe([]);
});

it('reports the Moldovan postal code rejection reasons', function (): void {
    expect(class_exists(CodPostal::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['MD 2012', '-2012', 'RO-2012', '2012,', 'MD--2012', '', '１２３４', "MD2012\n"]],
        [GenericInvalidReason::InvalidLength, ['MD912', '02012', 'MD-02012']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(CodPostal::check($input))->toBe($reason)
                ->and(CodPostal::isValid($input))->toBeFalse()
                ->and(CodPostal::tryParse($input))->toBeNull();
            expect(fn () => CodPostal::parse($input))->toThrow(InvalidCodPostalException::class);
        }
    }
});

it('reproduces the Moldovan postal code generation boundaries and seeds', function (): void {
    expect(class_exists(CodPostal::class))->toBeTrue();
    foreach ([0 => 'MD2026', 42 => 'MD2060', -42 => 'MD2008', 35 => 'MD2000', 43 => 'MD2099'] as $seed => $expected) {
        expect(CodPostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodPostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodPostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
