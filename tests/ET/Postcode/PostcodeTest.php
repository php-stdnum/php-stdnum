<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\ET\InvalidPostcodeException;
use Stdnum\ET\Postcode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads Ethiopian locality postcodes as four digits in international addresses', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Ethiopian locality postcode. Published Ethiopian locality fields precede synthetic lexical boundaries.
    foreach (['1000', '1150', '3000', '3020', '0000', '0017', '9999'] as $text) {
        expect(Postcode::check($text))->toBeNull();
        $value = Postcode::parse($text);
        expect($value->value())->toBe($text)
            ->and($value->compact())->toBe($text)
            ->and($value->format())->toBe($text)
            ->and($value->format(PostalFormat::Separated))->toBe($text)
            ->and($value->format(PostalFormat::Masked))->toBe('****')
            ->and((string) $value)->toBe($text)
            ->and(json_decode(json_encode($value, JSON_THROW_ON_ERROR)))->toBe($text);
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('returns typed reasons for values outside the Ethiopian postcode field', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', 'ET1000', '10 00', '1-000', 'A000', '１０００', "1000\n"]],
        [GenericInvalidReason::InvalidLength, ['100', '10000']],
        [InputRejection::TooLarge, [str_repeat('1', 129)]],
    ] as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(Postcode::isValid($input))->toBeFalse()
                ->and(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('samples four published Ethiopian locality examples using one local draw', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Expected indices from an independent JavaScript Mulberry32 first draw.
    foreach ([0 => '1150', 42 => '3000', -42 => '1000', 4 => '3020'] as $seed => $expected) {
        expect(Postcode::fake(seed: $seed)->value())->toBe($expected)
            ->and(Postcode::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('@0'))->value())->toBe($expected);
    }
});
