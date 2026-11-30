<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\TM\InvalidPostcodeException;
use Stdnum\TM\Postcode;

it('preserves the Turkmen postcode field and its postal presentation', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Turkmen postcode.
    foreach (['744000', '744027', '745100', '746150', '744005', '000000', '999999'] as $input) {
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

it('checks the Turkmen postcode reason boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['74400', '7440001']],
        [GenericInvalidReason::InvalidFormat, [' 744000', '744000 ', '744-000', '744 000']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "744000\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independent Turkmen postcode generation anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '744026', 42 => '744060', -42 => '744008', 35 => '744000', 43 => '744099'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
