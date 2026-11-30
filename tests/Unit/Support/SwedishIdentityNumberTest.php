<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Carbon\CarbonImmutable;
use Stdnum\SE\Personnummer;
use Stdnum\SE\Samordningsnummer;
use Stdnum\Support\SwedishIdentityNumber;

/*
 * The century-resolution mechanism the personnummer and samordningsnummer share
 * (folkbokföringslagen 1991:481 §18). The date-domain policy is abstracted as the
 * `$usable` predicate, so these cases exercise the mechanism directly with an
 * explicit reference year that is NOT the current year (2000, so a `+`-centenarian
 * result differs from what "now" would give — pinning that the passed reference is
 * used). Expected years are computed from the §18 rule, not from the code.
 */

$now2000 = new DateTimeImmutable('2000-06-15', new DateTimeZone('UTC'));
$always = static fn (int $y): bool => true;

it('reads the explicit century from a 12-digit core', function () use ($now2000, $always): void {
    expect(SwedishIdentityNumber::resolveYear('200001011234', false, $now2000, $always))->toBe(2000);
});

it('resolves the short form most-recent-non-future — the 2000s reading first', function () use ($now2000, $always): void {
    // Both 2000 and 1900 pass $usable; the 2000s reading must win (the loop breaks
    // on the first usable candidate, it does not fall through to the 1900s).
    expect(SwedishIdentityNumber::resolveYear('0001011234', false, $now2000, $always))->toBe(2000);
});

it('falls back to the 1900s reading when only it is usable', function () use ($now2000): void {
    expect(SwedishIdentityNumber::resolveYear('0001011234', false, $now2000, static fn (int $y): bool => $y < 2000))
        ->toBe(1900);
});

it('returns null when no base century is usable and the marker is absent', function () use ($now2000): void {
    expect(SwedishIdentityNumber::resolveYear('0001011234', false, $now2000, static fn (int $y): bool => false))
        ->toBeNull();
});

it('returns null when no base century is usable even with the + marker present', function () use ($now2000): void {
    // The base loop finds nothing, so the null is returned before the centenarian
    // block runs — otherwise a `+` value with no usable base would wrongly resolve.
    expect(SwedishIdentityNumber::resolveYear('9901011234', true, $now2000, static fn (int $y): bool => $y < 1900))
        ->toBeNull();
});

it('reads the + centenarian century from the reference year (§18), at year granularity', function (string $digits, int $expected) use ($now2000, $always): void {
    // Reference year 2000 → limit 1900. yy at or before the limit's last two digits
    // stays in the 1900s; a later yy rolls a further century back. yy 01 straddles
    // the `year > limit` boundary (1901 > 1900 → roll back to 1801), pinning the
    // exact -100 in the limit.
    expect(SwedishIdentityNumber::resolveYear($digits, true, $now2000, $always))->toBe($expected);
})->with([
    'yy 00 → 1900' => ['0001011234', 1900],
    'yy 01 → 1801' => ['0101011234', 1801],
    'yy 26 → 1826' => ['2601011234', 1826],
    'yy 99 → 1899' => ['9901011234', 1899],
]);

it('reads the + centenarian century against a distant reference year', function () use ($always): void {
    // Reference year 2085 → limit 1985; yy 90 gives base 1900 + 90 = 1990 > 1985,
    // rolled back to 1890 — pinning the century base (intdiv over 100) exactly.
    $now2085 = new DateTimeImmutable('2085-06-15', new DateTimeZone('UTC'));

    expect(SwedishIdentityNumber::resolveYear('9001011234', true, $now2085, $always))->toBe(1890);
});

it('uses the local civil year when a Swedish reference has a custom presentation format', function (): void {
    // It is already 2026 locally, while UTC still reads 2025. The +26 holder
    // turns 100 during this calendar year. An administrative date uses the year alone.
    $civil = new DateTimeImmutable('2026-01-01 00:15:00', new DateTimeZone('+14:00'));
    $now = CarbonImmutable::instance($civil)->settings([
        'formatFunction' => static fn (string $format): string => '['.$civil->format($format).']',
    ]);

    expect([
        Personnummer::tryParse('261001+2391', $now)?->value(),
        Samordningsnummer::tryParse('880380+0013', $now)?->value(),
        Samordningsnummer::tryParse('8803600017', $now)?->value(),
    ])->toBe(['192610012391', '188803800013', '198803600017']);
});

it('offers only representable four-digit centenarian years to the caller', function (int $referenceYear, int $yy, ?int $expected): void {
    $now = (new DateTimeImmutable('2000-01-01', new DateTimeZone('UTC')))->setDate($referenceYear, 1, 1);
    $seen = [];
    $usable = static function (int $candidate) use (&$seen): bool {
        $seen[] = $candidate;

        return true;
    };

    $year = SwedishIdentityNumber::resolveYear(sprintf('%02d01011234', $yy), true, $now, $usable);
    expect($year)->toBe($expected)
        ->and($seen)->toBe($expected === null ? [2000 + $yy] : [2000 + $yy, $expected]);
})->with([
    'before 0099 turns one hundred' => [198, 99, null],
    'first representable century' => [199, 99, 99],
    'zero-padded year 0000' => [100, 0, 0],
    'caller permits a year outside the national storage domain' => [3100, 0, 3000],
    'last century for year ending 99' => [10198, 99, 9999],
    'next occurrence has five digits' => [10199, 99, null],
    'minimum integer reference year' => [PHP_INT_MIN, 0, null],
    'maximum integer reference year' => [PHP_INT_MAX, 99, null],
]);
