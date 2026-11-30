<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FR\CodePostal;
use Stdnum\FR\InvalidCodePostalException;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the FR postal examples and their exact printed groups', function (string $display): void {
    $raw = str_replace([' ', '-'], '', $display);
    foreach ([$display, $raw] as $input) {
        $code = CodePostal::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Raw))->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and(CodePostal::isValid($input))->toBeTrue()
            ->and(CodePostal::check($input))->toBeNull();
    }
})->with(['33380', '34092', '33506', '33500', '01000', '97100', '98000', '00000', '99999']);

it('rejects unsupported FR postal forms through every entry point', function (string $value): void {
    expect(CodePostal::tryParse($value))->toBeNull()
        ->and(CodePostal::isValid($value))->toBeFalse()
        ->and(CodePostal::check($value))->not->toBeNull()
        ->and(fn () => CodePostal::parse($value))->toThrow(InvalidCodePostalException::class);
})->with(['', '33', '3338', '333800', '2A000', '2B000', '33 380', '34092 CEDEX 5', 'Ｆ3380', ' 33380', "33380\n"]);

it('bounds raw FR postal input and preserves its synthetic seeded sequence', function (): void {
    expect(CodePostal::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
    foreach ([-42 => '08863', 0 => '26642', 42 => '60110', 99 => '26046', 4294967296 => '26642'] as $seed => $expected) {
        expect(CodePostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodePostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
