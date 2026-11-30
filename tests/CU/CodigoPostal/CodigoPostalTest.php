<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CU\CodigoPostal;
use Stdnum\CU\InvalidCodigoPostalException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the Cuban postcode field and its postal presentation', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Cuban postcode.
    foreach ([
        ['10600', '10600', 'CP 10600'],
        ['CP 10600', '10600', 'CP 10600'],
        ['cp 10300', '10300', 'CP 10300'],
        ['99999', '99999', 'CP 99999'],
        ['00001', '00001', 'CP 00001'],
    ] as [$input, $canonical, $formatted]) {
        $code = CodigoPostal::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($formatted)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(CodigoPostal::corroboration())->toBe([]);
});

it('checks the Cuban postcode reason boundaries', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['1060', '106000']],
        [GenericInvalidReason::InvalidFormat, ['CP10600', 'C.P. 10600', 'CP  10600', 'Habana 6']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "10600\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(CodigoPostal::check($input))->toBe($reason)
                ->and(CodigoPostal::tryParse($input))->toBeNull();
            expect(fn () => CodigoPostal::parse($input))->toThrow(InvalidCodigoPostalException::class);
        }
    }
});

it('reproduces the independent Cuban postcode generation anchors', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach ([0 => '12664', 42 => '16011', -42 => '10886', 14056 => '10000', 1951 => '19999'] as $seed => $expected) {
        expect(CodigoPostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodigoPostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
