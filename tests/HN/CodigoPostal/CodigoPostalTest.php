<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\HN\CodigoPostal;
use Stdnum\HN\InvalidCodigoPostalException;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the five-digit Honduran postal field', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    // Honduran postcode by period. The ministry publishes 11101. The remaining values test lexical boundaries.
    foreach (['11101', '00000', '00123', '99999'] as $text) {
        expect(CodigoPostal::check($text))->toBeNull();
        $value = CodigoPostal::parse($text);
        expect($value->value())->toBe($text)
            ->and($value->compact())->toBe($text)
            ->and($value->format())->toBe($text)
            ->and($value->format(PostalFormat::Separated))->toBe($text)
            ->and($value->format(PostalFormat::Masked))->toBe('*****')
            ->and($value->jsonSerialize())->toBe($text)
            ->and((string) $value)->toBe($text);
    }
    expect(CodigoPostal::corroboration())->toBe([]);
});

it('distinguishes historical Honduran routing from the five-digit profile', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach ([
        [GenericInvalidReason::InvalidFormat, ['', 'CM1102', '11 101', '１１１０１', "11101\n"]],
        [GenericInvalidReason::InvalidLength, ['1110', '111011']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ] as [$reason, $inputs]) {
        foreach ($inputs as $input) {
            expect(CodigoPostal::check($input))->toBe($reason)
                ->and(CodigoPostal::tryParse($input))->toBeNull()
                ->and(fn () => new CodigoPostal($input))->toThrow(InvalidCodigoPostalException::class);
        }
    }
});

it('generates the published Honduran institutional example', function (): void {
    expect(class_exists(CodigoPostal::class))->toBeTrue();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        expect(CodigoPostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->value())->toBe('11101');
    }
    mt_srand(644);
    $first = mt_rand();
    $second = mt_rand();
    mt_srand(644);
    CodigoPostal::fake(seed: 42);
    expect(mt_rand())->toBe($first);
    mt_srand(644);
    expect(CodigoPostal::fake()->value())->toBe('11101')->and(mt_rand())->toBe($second);
    mt_srand(644);
    expect(CodigoPostal::fake(seed: null)->value())->toBe('11101')->and(mt_rand())->toBe($second);
});
