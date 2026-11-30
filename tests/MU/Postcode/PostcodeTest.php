<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MU\InvalidPostcodeException;
use Stdnum\MU\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Mauritian postcode field and its postal presentation', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Mauritian postcode.
    foreach ([
        ['42602', '42602', '42602'],
        ['r0000', 'R0000', 'R0000'],
        ['R4101', 'R4101', 'R4101'],
        ['a1101', 'A1101', 'A1101'],
        ['A2101', 'A2101', 'A2101'],
        ['00100', '00100', '00100'],
    ] as [$input, $canonical, $formatted]) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($formatted)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('checks the Mauritian postcode reason boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['4260', '426020', 'A110']],
        [GenericInvalidReason::InvalidFormat, ['Z1101', '4R602', 'R-0000']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "42602\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independent Mauritian postcode generation anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '11266', 42 => '11601', -42 => '11088', 1216 => '11000', 43 => '11999'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
