<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\LU\CodePostal;
use Stdnum\LU\InvalidCodePostalException;
use Stdnum\Postal\PostalFormat;

it('reads the Luxembourg postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Luxembourg postcode.
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach (['3311', 'L-3311', 'l-3311'] as $input) {
        $code = CodePostal::parse($input);
        expect($code->value())->toBe('3311')
            ->and($code->compact())->toBe('3311')
            ->and($code->format())->toBe('3311')
            ->and($code->format(PostalFormat::Separated))->toBe('L-3311')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('3311')))
            ->and((string) $code)->toBe('3311')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('3311');
    }
    foreach (['1234', '9874', '2998', '0000', '9999'] as $value) {
        expect(CodePostal::check($value))->toBeNull();
    }
    expect(CodePostal::corroboration())->toBe([]);
});

it('reports typed Luxembourg postcode rejection boundaries', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['LU-3311', 'L3311', 'L--3311', '', '3311 '], '１２３４', "3311\n"]],
        [GenericInvalidReason::InvalidLength, ['311', '33111']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(CodePostal::check($input))->toBe($reason)
                ->and(CodePostal::isValid($input))->toBeFalse()
                ->and(CodePostal::tryParse($input))->toBeNull();
            expect(fn () => CodePostal::parse($input))->toThrow(InvalidCodePostalException::class);
        }
    }
});

it('reproduces the independently calculated Luxembourg postcode Faker sequence', function (): void {
    expect(class_exists(CodePostal::class))->toBeTrue();
    foreach ([0 => '3397', 42 => '6409', -42 => '1797', 362 => '9844', 27615 => '9263', 45196 => '9999'] as $seed => $expected) {
        expect(CodePostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
