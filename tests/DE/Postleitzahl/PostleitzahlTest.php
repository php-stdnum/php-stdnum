<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\InvalidPostleitzahlException;
use Stdnum\DE\Postleitzahl;
use Stdnum\InputRejection;
use Stdnum\Postal\PostalFormat;

it('preserves the DE postal examples and their exact printed groups', function (string $display): void {
    $raw = str_replace([' ', '-'], '', $display);
    foreach ([$display, $raw] as $input) {
        $code = Postleitzahl::parse($input);
        expect($code->value)->toBe($raw)
            ->and($code->value())->toBe($raw)
            ->and($code->compact())->toBe($raw)
            ->and((string) $code)->toBe($raw)
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe($raw)
            ->and($code->format())->toBe($raw)
            ->and($code->format(PostalFormat::Raw))->toBe($raw)
            ->and($code->format(PostalFormat::Separated))->toBe($display)
            ->and($code->format(PostalFormat::Masked))->toBe(str_repeat('*', strlen($raw)))
            ->and(Postleitzahl::isValid($input))->toBeTrue()
            ->and(Postleitzahl::check($input))->toBeNull();
    }
})->with(['26133', '50939', '12359', '53131', '10724', '68151', '53113', '01234', '00000', '99999']);

it('rejects unsupported DE postal forms through every entry point', function (string $value): void {
    expect(Postleitzahl::tryParse($value))->toBeNull()
        ->and(Postleitzahl::isValid($value))->toBeFalse()
        ->and(Postleitzahl::check($value))->not->toBeNull()
        ->and(fn () => Postleitzahl::parse($value))->toThrow(InvalidPostleitzahlException::class);
})->with(['', '2613', '261331', 'D-53113', 'DE-53113', '26 133', 'W-7140', '２6133', ' 26133', "26133\n"]);

it('bounds raw DE postal input and preserves its synthetic seeded sequence', function (): void {
    expect(Postleitzahl::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
    foreach ([-42 => '08863', 0 => '26642', 42 => '60110', 99 => '26046', 4294967296 => '26642'] as $seed => $expected) {
        expect(Postleitzahl::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Postleitzahl::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected);
    }
});
