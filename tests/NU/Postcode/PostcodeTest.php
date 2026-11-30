<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\NU\InvalidPostcodeException;
use Stdnum\NU\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Niuean postcode published in Niuean postcode', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $number = Postcode::parse('9974');
    expect($number->value())->toBe('9974')
        ->and($number->compact())->toBe('9974')
        ->and((string) $number)->toBe('9974')
        ->and($number->jsonSerialize())->toBe('9974')
        ->and($number->format())->toBe('9974')
        ->and($number->format(PostalFormat::Separated))->toBe('9974')
        ->and($number->format(PostalFormat::Masked))->toBe('****')
        ->and(Postcode::corroboration())->toBe([]);
});

it('limits the Niuean field to its documented mailing profile', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        ['9973', GenericInvalidReason::InvalidComponent],
        ['997', GenericInvalidReason::InvalidLength],
        ['99744', GenericInvalidReason::InvalidLength],
        ['99 74', GenericInvalidReason::InvalidFormat],
        ['9974 ', GenericInvalidReason::InvalidFormat],
        ['１２３４', GenericInvalidReason::InvalidFormat],
        ['', GenericInvalidReason::InvalidFormat],
        [str_repeat('7', 129), InputRejection::TooLarge],
    ] as [$invalid, $reason]) {
        expect(Postcode::check($invalid))->toBe($reason)
            ->and(Postcode::tryParse($invalid))->toBeNull()
            ->and(fn () => new Postcode($invalid))->toThrow(InvalidPostcodeException::class);
    }
});

it('generates the one Niuean routing value independently of seed and clock', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([null, 0, 42, -42, 4294967296, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe('9974')
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe('9974');
    }
    mt_srand(4268);
    $first = mt_rand();
    mt_srand(4268);
    Postcode::fake(seed: 42);
    expect(mt_rand())->toBe($first);

    mt_srand(4268);
    mt_rand(0, 0x7FFFFFFF);
    $afterSeed = mt_rand();
    mt_srand(4268);
    Postcode::fake();
    expect(mt_rand())->toBe($afterSeed);
});
