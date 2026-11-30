<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AI\InvalidPostcodeException;
use Stdnum\AI\Postcode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the sole Anguilla Postal Service postcode', function (): void {
    // The Anguilla UPU sheet labels AI-2640 as the postcode and describes the singleton domain.
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach (['AI-2640', 'AI2640', 'ai-2640', 'ai2640'] as $input) {
        $code = Postcode::parse($input);
        expect($code->value())->toBe('AI2640')
            ->and($code->compact())->toBe('AI2640')
            ->and($code->format())->toBe('AI2640')
            ->and($code->format(PostalFormat::Separated))->toBe('AI-2640')
            ->and($code->format(PostalFormat::Masked))->toBe('******')
            ->and((string) $code)->toBe('AI2640')
            ->and($code->jsonSerialize())->toBe('AI2640');
    }
    expect(Postcode::corroboration())->toBe([]);
});

it('distinguishes Anguillan postcode spelling, width and the assigned literal', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', 'AI-', '2640', 'BZ-2640', 'AI 2640', 'AI--2640', 'A-I2640', 'AI２６４０', "AI2640\n"]],
        [GenericInvalidReason::InvalidLength, ['AI264', 'AI-02640', 'AI'.str_repeat('0', 126)]],
        [GenericInvalidReason::InvalidComponent, ['AI0000', 'AI-2641', 'AI9999']],
        [InputRejection::TooLarge, ['AI'.str_repeat('0', 127)]],
    ] as [$reason, $values]) {
        foreach ($values as $input) {
            expect(Postcode::check($input))->toBe($reason)
                ->and(Postcode::tryParse($input))->toBeNull()
                ->and(Postcode::isValid($input))->toBeFalse();
            expect(fn () => Postcode::parse($input))->toThrow(InvalidPostcodeException::class);
        }
    }
});

it('returns the complete Anguillan generation domain for every tested seed and clock', function (): void {
    expect(class_exists(Postcode::class))->toBeTrue();
    expect(Postcode::fake()->compact())->toBe('AI2640');
    foreach ([-42, 0, 42, 4294967338, ...range(1, 256)] as $seed) {
        expect(Postcode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe('AI2640')
            ->and(Postcode::fake(seed: $seed)->format(PostalFormat::Separated))->toBe('AI-2640');
    }
});

it('takes exactly one global seed for unseeded Anguillan generation', function (): void {
    mt_srand(42);
    $first = mt_rand();
    $second = mt_rand();
    try {
        mt_srand(42);
        Postcode::fake(seed: 42);
        expect(mt_rand())->toBe($first);
        mt_srand(42);
        Postcode::fake();
        expect(mt_rand())->toBe($second);
    } finally {
        mt_srand();
    }
});
