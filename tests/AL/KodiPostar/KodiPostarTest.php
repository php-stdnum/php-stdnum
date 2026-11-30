<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AL\InvalidKodiPostarException;
use Stdnum\AL\KodiPostar;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('reads the Albanian postal code and retains its canonical text', function (): void {
    expect(class_exists(KodiPostar::class))->toBeTrue();
    foreach (['1001'] as $input) {
        $code = KodiPostar::parse($input);
        expect($code->value())->toBe('1001')
            ->and($code->compact())->toBe('1001')
            ->and($code->format())->toBe('1001')
            ->and($code->format(PostalFormat::Separated))->toBe('1001')
            ->and($code->format(PostalFormat::Masked))->toBe('****')
            ->and((string) $code)->toBe('1001')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('1001');
    }
    // Source specimens and unallocated lexical boundaries are documented in Albanian postal code.
    foreach (['1002', '1010', '1041', '0000', '9999'] as $value) {
        expect(KodiPostar::check($value))->toBeNull();
    }
    expect(KodiPostar::corroboration())->toBe([]);
});

it('reports the Albanian postal code rejection reasons', function (): void {
    expect(class_exists(KodiPostar::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['AL-1001', '10 01', '10O1', '', '１２３４', "1001\n"]],
        [GenericInvalidReason::InvalidLength, ['101', '10010']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(KodiPostar::check($input))->toBe($reason)
                ->and(KodiPostar::isValid($input))->toBeFalse()
                ->and(KodiPostar::tryParse($input))->toBeNull();
            expect(fn () => KodiPostar::parse($input))->toThrow(InvalidKodiPostarException::class);
        }
    }
});

it('reproduces the Albanian postal code generation boundaries and seeds', function (): void {
    expect(class_exists(KodiPostar::class))->toBeTrue();
    foreach ([0 => '1003', 42 => '1007', -42 => '1001', 7 => '1001', 4 => '1010'] as $seed => $expected) {
        expect(KodiPostar::fake(seed: $seed)->compact())->toBe($expected)
            ->and(KodiPostar::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(KodiPostar::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
