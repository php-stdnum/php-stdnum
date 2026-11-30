<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MN\InvalidPostcodeException;
use Stdnum\MN\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Mongolian postcode field and its postal presentation', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Authority specimens and constructed lexical boundaries are identified in Mongolian postcode.
    foreach ([
        ['15120', '15120', '15120'],
        ['21011', '21011', '21011'],
        ['15160-0065', '151600065', '15160-0065'],
        ['151600065', '151600065', '15160-0065'],
        ['00000-0001', '000000001', '00000-0001'],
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

it('checks the Mongolian postcode reason boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidLength, ['1512', '151600', '15160006', '1516000651']],
        [GenericInvalidReason::InvalidFormat, ['1516-00065', '15160 0065', '15160-006']],
        [GenericInvalidReason::InvalidFormat, ['', '１２３４', "15120\n"]],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independent Mongolian postcode generation anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => '15266', 42 => '15601', -42 => '15088', 1216 => '15000', 43 => '15999'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
