<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\NE\CodePostal;
use Stdnum\NE\InvalidCodePostalException;
use Stdnum\Postal\PostalFormat;

it('preserves the Nigerien postal code field and its postal presentation', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Nigerien postal code.
    foreach (['8001', '8000', '1000', '3004', '7005', '0000', '9999'] as $input) {
        $canonical = $input;
        $code = CodePostal::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($canonical)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(CodePostal::corroboration())->toBe([]);
});

it('checks the Nigerien postal code reason boundaries', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['800', '80011']],
        [GenericInvalidReason::InvalidFormat, [' 8001', '8001 ', '80-01', '80 01', 'BP 502']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "8001\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(CodePostal::check($input))->toBe($reason)
                ->and(CodePostal::tryParse($input))->toBeNull();
            expect(fn () => CodePostal::parse($input))->toThrow(InvalidCodePostalException::class);
        }
    }
});

it('reproduces the independent Nigerien postal code generation anchors', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([0 => '8026', 42 => '8060', -42 => '8008', 35 => '8000', 43 => '8099'] as $seed => $expected) {
        expect(CodePostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
