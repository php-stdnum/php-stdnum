<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\TT\InvalidPostalCodeException;
use Stdnum\TT\PostalCode;

it('preserves the Trinidad and Tobago postal code field and its postal presentation', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Trinidad and Tobago postal code.
    foreach ([
        ['500234', '500234', '50 0234'],
        ['12 0110', '120110', '12 0110'],
        ['350462', '350462', '35 0462'],
        ['150123', '150123', '15 0123'],
        ['000001', '000001', '00 0001'],
    ] as [$input, $canonical, $formatted]) {
        $code = PostalCode::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($formatted)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(PostalCode::corroboration())->toBe([]);
});

it('checks the Trinidad and Tobago postal code reason boundaries', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['50023', '5002345']],
        [GenericInvalidReason::InvalidFormat, ['12 01 10', '120 110', '12-0110']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "500234\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostalCode::check($input))->toBe($reason)
                ->and(PostalCode::tryParse($input))->toBeNull();
            expect(fn () => PostalCode::parse($input))->toThrow(InvalidPostalCodeException::class);
        }
    }
});

it('reproduces the independent Trinidad and Tobago postal code generation anchors', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([0 => '120126', 42 => '120160', -42 => '120108', 35 => '120100', 43 => '120199'] as $seed => $expected) {
        expect(PostalCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
