<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\US\InvalidZipCodeException;
use Stdnum\US\ZipCode;

it('preserves the US postal examples and their exact printed groups', function (string $display): void {
    $raw = str_replace([' ', '-'], '', $display);
    foreach ([$display, $raw] as $input) {
        $code = ZipCode::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Raw))->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and(ZipCode::isValid($input))->toBeTrue()
            ->and(ZipCode::check($input))->toBeNull();
    }
})->with(['22162', '00501', '22162-1010', '09001-5275', '96606-2783', '34035-4198', '00001-0004', '00000', '99999-9999']);

it('rejects unsupported US postal forms through every entry point', function (string $value): void {
    expect(ZipCode::tryParse($value))->toBeNull()
        ->and(ZipCode::isValid($value))->toBeFalse()
        ->and(ZipCode::check($value))->not->toBeNull()
        ->and(fn () => ZipCode::parse($value))->toThrow(InvalidZipCodeException::class);
})->with(['', '1234', '123456', '12345678', '1234567890', '12345 6789', '1234-56789', '12345-678', '12345--6789', '22162–1010', '２2162', ' 00501', "00501\n"]);

it('bounds raw US postal input and preserves its synthetic seeded sequence', function (): void {
    expect(ZipCode::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
    foreach ([5 => '772742197', -42 => '23855', 0 => '00032', 42 => '448298524', 99 => '80482', 4294967296 => '00032'] as $seed => $expected) {
        expect(ZipCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(ZipCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
