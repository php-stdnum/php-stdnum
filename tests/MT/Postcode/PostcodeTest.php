<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MT\InvalidPostcodeException;
use Stdnum\MT\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Maltese postcode and its supported presentation', function (): void {
    // Published examples and synthetic boundaries are identified in Maltese postcode.
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['ZTN1073', 'ZTN 1073', 'ztn 1073'] as $input) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe('ZTN1073')
            ->and($code->compact())->toBe('ZTN1073')
            ->and($code->format())->toBe('ZTN1073')
            ->and($code->format(PostalFormat::Separated))->toBe('ZTN 1073')
            ->and($code->format(PostalFormat::Masked))->toBe('*******')
            ->and((string) $code)->toBe('ZTN1073')
            ->and($code->jsonSerialize())->toBe('ZTN1073');
    }
    foreach (['HMR1428', 'SLM1000', 'aaa 0000', 'ZZZ9999'] as $value) {
        expect(Postcode::check($value))->toBeNull();
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('reports typed Maltese postcode rejection boundaries', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['1TN 1073', 'ZT 1073', 'ZTN  1073', 'ZTN-1073', 'ZTN 1A73', 'ŻTN1073', '', 'ZTN1073 ', '１２３４', "ZTN1073\n"]],
        [GenericInvalidReason::InvalidLength, ['ZTN12', 'ZTN123', 'ZTN12345']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(Postcode::isValid($input))->toBeFalse();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('reproduces the independently calculated Maltese postcode Faker anchors', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0 => 'ZTN1266', 42 => 'ZTN1601', -42 => 'ZTN1088', 1216 => 'ZTN1000', 43 => 'ZTN1999'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296)->value())->toBe($expected);
    }
});
