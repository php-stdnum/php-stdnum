<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;
use Stdnum\RO\CodPostal;
use Stdnum\RO\InvalidCodPostalException;

it('preserves the RO postal examples and their exact printed groups', function (string $display): void {
    $raw = str_replace([' ', '-'], '', $display);
    foreach ([$display, $raw] as $input) {
        $code = CodPostal::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Raw))->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and(CodPostal::isValid($input))->toBeTrue()
            ->and(CodPostal::check($input))->toBeNull();
    }
})->with(['327256', '615200', '615202', '611156', '510128', '041255', '060274', '061357', '200716', '069999', '327000', '005100']);

it('rejects unsupported RO postal forms through every entry point', function (string $value): void {
    expect(CodPostal::tryParse($value))->toBeNull()
        ->and(CodPostal::isValid($value))->toBeFalse()
        ->and(CodPostal::check($value))->not->toBeNull()
        ->and(fn () => CodPostal::parse($value))->toThrow(InvalidCodPostalException::class);
})->with(['', '1234', '0123456', '06027A', '０60274', '060 274', ' 060274', "060274\n", 'RO-060274', '094000', '329256', '615002', '618099', '616000']);

it('bounds raw RO postal input and preserves its synthetic seeded sequence', function (): void {
    expect(CodPostal::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
    foreach ([5 => '066897', -42 => '060886', 0 => '062664', 42 => '066011', 99 => '062604', 4294967296 => '062664'] as $seed => $expected) {
        expect(CodPostal::fake(seed: $seed)->compact())->toBe($expected)
            ->and(CodPostal::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
