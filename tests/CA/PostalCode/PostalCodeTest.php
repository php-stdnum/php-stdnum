<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\InvalidPostalCodeException;
use Stdnum\CA\PostalCode;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the CA postal examples and their exact printed groups', function (string $display): void {
    $raw = str_replace([' ', '-'], '', $display);
    foreach ([$display, $raw, strtolower($display)] as $input) {
        $code = PostalCode::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Raw))->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and(PostalCode::isValid($input))->toBeTrue()
            ->and(PostalCode::check($input))->toBeNull();
    }
})->with(['K1A 0T6', 'M4B 1G5', 'A0A 0A0', 'H0H 0H0', 'X0A 0H0', 'Y1A 0Z9', 'K1W 2Z3']);

it('rejects unsupported CA postal forms through every entry point', function (string $value): void {
    expect(PostalCode::tryParse($value))->toBeNull()
        ->and(PostalCode::isValid($value))->toBeFalse()
        ->and(PostalCode::check($value))->not->toBeNull()
        ->and(fn () => PostalCode::parse($value))->toThrow(InvalidPostalCodeException::class);
})->with(['', 'K1A', 'K1A 1A', 'K1A 1A00', 'W1A 1A1', 'Z1A 1A1', 'D1A 1A1', 'F1A 1A1', 'I1A 1A1', 'O1A 1A1', 'Q1A 1A1', 'U1A 1A1', 'A1D 1A1', 'A1F 1A1', 'A1I 1A1', 'A1O 1A1', 'A1Q 1A1', 'A1U 1A1', 'A1A 1D1', 'A1A 1F1', 'A1A 1I1', 'A1A 1O1', 'A1A 1Q1', 'A1A 1U1', 'A1A-1A1', 'A1A  1A1', 'A1 A1A1', "A1A\t1A1", ' A1A 1A1', "A1A 1A1\n", 'Ｋ1A 0T6']);

it('bounds raw CA postal input and preserves its synthetic seeded sequence', function (): void {
    expect(PostalCode::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
    foreach ([5 => 'R7G6B5', -42 => 'B2G9K4', 0 => 'G0G1M5', 42 => 'N4X6E5', 99 => 'G8N6A8', 4294967296 => 'G0G1M5'] as $seed => $expected) {
        expect(PostalCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});

it('applies the published Canada Post exclusions to each letter position', function (): void {
    foreach (range('A', 'Z') as $letter) {
        $ordinary = ! str_contains('DFIOQU', $letter);
        expect(PostalCode::isValid($letter.'0A 0A0'))->toBe($ordinary && ! str_contains('WZ', $letter))
            ->and(PostalCode::isValid('A0'.$letter.' 0A0'))->toBe($ordinary)
            ->and(PostalCode::isValid('A0A 0'.$letter.'0'))->toBe($ordinary);
    }
});

it('distinguishes an invalid CA postal alphabet from an invalid compact width', function (): void {
    foreach (['0', '1', '9', 'a', str_repeat('0', 5), str_repeat('0', 7), str_repeat('1', 64), str_repeat('0', 64), str_repeat('7', 64)] as $input) {
        expect(PostalCode::check($input))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['', ' ', '!', '-0', str_repeat('0', 6), '０', ' A', 'A  ', 'd', 'f', 'i', 'o', 'q', 'u'] as $input) {
        expect(PostalCode::check($input))->toBe(GenericInvalidReason::InvalidFormat);
    }
});
