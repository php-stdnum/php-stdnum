<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\PG\InvalidPostalCodeException;
use Stdnum\PG\PostalCode;
use Stdnum\Postal\PostalFormat;

it('preserves the Papua New Guinean postal code field and its postal presentation', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Papua New Guinean postal code.
    foreach (['111', '635', '541', '511', '139', '000', '999'] as $input) {
        $canonical = $input;
        $code = PostalCode::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($canonical)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(PostalCode::corroboration())->toBe([]);
});

it('checks the Papua New Guinean postal code reason boundaries', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['11', '1111']],
        [GenericInvalidReason::InvalidFormat, [' 111', '111 ', '1-11', '1 11', '111 NCD']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "111\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostalCode::check($input))->toBe($reason)
                ->and(PostalCode::tryParse($input))->toBeNull();
            expect(fn () => PostalCode::parse($input))->toThrow(InvalidPostalCodeException::class);
        }
    }
});

it('reproduces the independent Papua New Guinean postal code generation anchors', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([0 => '126', 42 => '160', -42 => '108', 35 => '100', 43 => '199'] as $seed => $expected) {
        expect(PostalCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
