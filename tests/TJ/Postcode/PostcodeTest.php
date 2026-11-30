<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\TJ\InvalidPostcodeException;
use Stdnum\TJ\Postcode;

it('preserves the Tajik postcode field and its postal presentation', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Tajik postcode.
    foreach (['735450', '734012', '735140', '736000', '000000', '999999'] as $input) {
        $canonical = $input;
        $code = Postcode::parse($input);
        expect($code->value())->toBe($canonical)
            ->and($code->compact())->toBe($canonical)
            ->and($code->format())->toBe($canonical)
            ->and($code->format(PostalFormat::Separated))->toBe($canonical)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($canonical)))
            ->and((string) $code)->toBe($canonical)
            ->and($code->jsonSerialize())->toBe($canonical);
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('checks the Tajik postcode reason boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['73545', '7354501']],
        [GenericInvalidReason::InvalidFormat, [' 735450', '735450 ', '735-450', '735 450']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "735450\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independent Tajik postcode generation anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '734026', 42 => '734060', -42 => '734008', 35 => '734000', 43 => '734099'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
