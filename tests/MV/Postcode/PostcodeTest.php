<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MV\InvalidPostcodeException;
use Stdnum\MV\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Maldivian postcode field and its postal presentation', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Maldivian postcode.
    foreach (['09030', '20026', '22000', '23000', '00000', '01999'] as $input) {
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

it('checks the Maldivian postcode reason boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['0903', '090301']],
        [GenericInvalidReason::InvalidFormat, [' 09030', '09030 ', '09-030', '09 030']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "09030\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independent Maldivian postcode generation anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '09026', 42 => '09060', -42 => '09008', 35 => '09000', 43 => '09099'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
