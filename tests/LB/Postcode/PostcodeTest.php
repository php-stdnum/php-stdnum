<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\LB\InvalidPostcodeException;
use Stdnum\LB\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the September 2004 Lebanese short and extended postal fields', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    // Lebanese postcode, September 2004 addressing profile. LibanPost's postal address and the university's mailing instructions witness the first two rows.
    foreach ([
        ['1000', '1000', '1000'],
        ['1107 2020', '11072020', '1107 2020'],
        ['2038 3054', '20383054', '2038 3054'],
        ['0000', '0000', '0000'],
        ['00010002', '00010002', '0001 0002'],
        ['0001 0002', '00010002', '0001 0002'],
    ] as [$input, $compact, $printed]) {
        expect(Postcode::check($input))->toBeNull();
        $value = Postcode::parse($input);
        expect($value->value())->toBe($compact)
            ->and($value->compact())->toBe($compact)
            ->and($value->format())->toBe($compact)
            ->and($value->format(PostalFormat::Separated))->toBe($printed)
            ->and($value->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($compact)))
            ->and($value->jsonSerialize())->toBe($compact)
            ->and((string) $value)->toBe($compact);
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('keeps Lebanese box numbers and other presentations outside the 2004 postcode profile', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', '11-5544', '00 010 002', '0001-0002', '000 10002', '00010 002', '0001  0002', '１２３４', "1000\n"]],
        [GenericInvalidReason::InvalidLength, ['000', '00000', '0000000', '000000000']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(fn () => new Postcode($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('generates the LibanPost sorting centre short example', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        expect(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe('1000');
    }
    mt_srand(657);
    $first = mt_rand();
    $second = mt_rand();
    mt_srand(657);
    Postcode::fake(seed: 42);
    expect(mt_rand())->toBe($first);
    mt_srand(657);
    expect(Postcode::fake()->value())->toBe('1000')->and(mt_rand())->toBe($second);
    mt_srand(657);
    expect(Postcode::fake(seed: null)->value())->toBe('1000')->and(mt_rand())->toBe($second);
});
