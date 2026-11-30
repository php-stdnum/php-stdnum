<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\SI\InvalidPostnaStevilkaException;
use Stdnum\SI\PostnaStevilka;

it('reads the Slovenian postcode field and its documented presentations', function (): void {
    // Issuer examples and constructed lexical boundaries are distinguished in Slovenian postcode.
    expect(class_exists(PostnaStevilka::class))->toBeTrue();
    foreach (['4000', '4000'] as $input) {
        $code = PostnaStevilka::parse($input);
        expect($code->value())->toBe('4000')
            ->and($code->compact())->toBe('4000')
            ->and($code->format())->toBe('4000')
            ->and($code->format(PostalFormat::Separated))->toBe('4000')
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen('4000')))
            ->and((string) $code)->toBe('4000')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('4000');
    }
    foreach (['1001', '6000', '6999', '8000', '9999'] as $value) {
        expect(PostnaStevilka::check($value))->toBeNull();
    }
    expect(PostnaStevilka::corroboration())->toBe([Corroboration::RegionTable]);
});

it('reports typed Slovenian postcode rejection boundaries', function (): void {
    expect(class_exists(PostnaStevilka::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, [...['SI-4000', '', '4000 '], '１２３４', "4000\n"]],
        [GenericInvalidReason::InvalidLength, ['000', '40001']],
        [GenericInvalidReason::InvalidComponent, ['0000', '0999', '7000', '7999']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostnaStevilka::check($input))->toBe($reason)
                ->and(PostnaStevilka::isValid($input))->toBeFalse()
                ->and(PostnaStevilka::tryParse($input))->toBeNull();
            expect(fn () => PostnaStevilka::parse($input))->toThrow(InvalidPostnaStevilkaException::class);
        }
    }
});

it('reproduces the independently calculated Slovenian postcode Faker sequence', function (): void {
    expect(class_exists(PostnaStevilka::class))->toBeTrue();
    foreach ([0 => '1266', 42 => '1601', -42 => '1088', 362 => '1982', 27615 => '1918', 45196 => '1999'] as $seed => $expected) {
        expect(PostnaStevilka::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostnaStevilka::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostnaStevilka::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
