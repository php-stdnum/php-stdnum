<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CY\InvalidPostalCodeException;
use Stdnum\CY\PostalCode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Cyprus Post postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Cyprus Post postcode.
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach (['6036', '6036'] as $input) {
        $code = PostalCode::parse($input);
        expect($code->value())->toBe('6036')
            ->and($code->compact())->toBe('6036')
            ->and($code->format())->toBe('6036')
            ->and($code->format(PostalFormat::Separated))->toBe('6036')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('6036')))
            ->and((string) $code)->toBe('6036')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('6036');
    }
    foreach (['2008', '3304', '0000', '9999'] as $value) {
        expect(PostalCode::check($value))->toBeNull();
    }
    expect(PostalCode::corroboration())->toBe([]);
});

it('reports typed Cyprus Post postcode rejection boundaries', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['CY-6036', '', '6036 '], '１２３４', "6036\n"]],
        [GenericInvalidReason::InvalidLength, ['036', '60361']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostalCode::check($input))->toBe($reason)
                ->and(PostalCode::isValid($input))->toBeFalse()
                ->and(PostalCode::tryParse($input))->toBeNull();
            expect(fn () => PostalCode::parse($input))->toThrow(InvalidPostalCodeException::class);
        }
    }
});

it('reproduces the independently calculated Cyprus Post postcode Faker sequence', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([0 => '2664', 42 => '6011', -42 => '0886', 362 => '9827', 27615 => '9182', 45196 => '9999'] as $seed => $expected) {
        expect(PostalCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
