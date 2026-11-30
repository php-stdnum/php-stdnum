<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\NR\InvalidPostcodeException;
use Stdnum\NR\Postcode;
use Stdnum\Postal\PostalFormat;

it('preserves the Nauruan postcode published in Nauru ordinary-mail postcode', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    $number = Postcode::parse('nru68');
    expect($number->value())->toBe('NRU68')
        ->and($number->compact())->toBe('NRU68')
        ->and((string) $number)->toBe('NRU68')
        ->and($number->jsonSerialize())->toBe('NRU68')
        ->and($number->format())->toBe('NRU68')
        ->and($number->format(PostalFormat::Separated))->toBe('NRU68')
        ->and($number->format(PostalFormat::Masked))->toBe('*****')
        ->and(Postcode::corroboration())->toBe([]);
});

it('limits the Nauruan field to its documented mailing profile', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        ['NRU70', GenericInvalidReason::InvalidComponent],
        ['NRU6', GenericInvalidReason::InvalidLength],
        ['NRU688', GenericInvalidReason::InvalidLength],
        ['NRU 68', GenericInvalidReason::InvalidFormat],
        ['NRU68 ', GenericInvalidReason::InvalidFormat],
        ['１２３４', GenericInvalidReason::InvalidFormat],
        ['', GenericInvalidReason::InvalidFormat],
        [str_repeat('7', 129), InputRejection::TooLarge],
    ] as [$invalid, $reason]) {
        expect(Postcode::check($invalid))->toBe($reason)
            ->and(Postcode::tryParse($invalid))->toBeNull()
            ->and(fn () => new Postcode($invalid))->toThrow(InvalidPostcodeException::class);
    }
});

it('generates the one Nauruan routing value independently of seed and clock', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([null, 0, 42, -42, 4294967296, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        expect(Postcode::fake(seed: $seed)->compact())->toBe('NRU68')
            ->and(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe('NRU68');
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
