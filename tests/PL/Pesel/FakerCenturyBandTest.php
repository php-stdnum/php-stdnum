<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PL\Pesel\Pesel;
use Stdnum\Tests\PL\Pesel\TestVectors;

/*
 * The PESEL faker folds the birth century into the month field; the 1800s band
 * (18 -> +80) is a normal reachable generation path (per the faker docblock) yet
 * was untested. A wrong band constant would silently generate a PESEL that
 * decodes back to the wrong century.
 */

it('generates a PESEL for an 1800s birth date using the +80 month band', function (): void {
    $birth = new DateTimeImmutable('1850-03-01', new DateTimeZone('UTC'));

    $pesel = Pesel::fake(birthDate: $birth, seed: 7);

    // The generated month field carries the 1800s band (03 + 80 = 83) and decodes
    // back to the requested century — a wrong band would round-trip to the 1900s.
    expect($pesel->getBirthDate()->format('Y-m-d'))->toBe('1850-03-01')
        ->and((int) substr($pesel->value(), 2, 2))->toBe(83);
});

it('encodes a January birth in the 2100s as month 41', function (): void {
    $utc = new DateTimeZone('UTC');
    $birth = new DateTimeImmutable('2110-01-02', $utc);
    $now = new DateTimeImmutable(TestVectors::NOW_FAR_FUTURE_ISO, $utc);
    $pesel = Pesel::fake(birthDate: $birth, seed: 7, now: $now);

    expect(substr($pesel->value(), 2, 2))->toBe('41')
        ->and($pesel->getBirthDate()->format('Y-m-d'))->toBe('2110-01-02');
});

it('refuses an explicit birth date outside the five encodable centuries', function (string $day): void {
    $birth = new DateTimeImmutable($day);
    $now = new DateTimeImmutable('2301-01-01');

    expect(fn () => Pesel::fake(birthDate: $birth, seed: 42, now: $now))
        ->toThrow(InvalidArgumentException::class);
})->with(['1799-12-31', '2300-01-01']);
