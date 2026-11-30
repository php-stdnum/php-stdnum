<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Carbon\CarbonImmutable;
use Stdnum\Support\BirthDate;
use Stdnum\Support\BirthDateViolation;

function bdNow(string $iso = '2026-06-15'): DateTimeImmutable
{
    return new DateTimeImmutable($iso, new DateTimeZone('UTC'));
}

it('accepts a real, past calendar date', function (): void {
    $result = BirthDate::check(1970, 9, 25, bdNow());

    expect($result->isValid())->toBeTrue()
        ->and($result->violation)->toBeNull()
        ->and($result->date)->not->toBeNull()
        ->and($result->date->format('Y-m-d'))->toBe('1970-09-25')
        ->and($result->reference->format('Y-m-d'))->toBe('2026-06-15');
});

it('normalizes the returned date to midnight UTC', function (): void {
    $result = BirthDate::check(1988, 7, 15, bdNow());

    expect($result->date?->format('Y-m-d H:i:s'))->toBe('1988-07-15 00:00:00')
        ->and($result->date?->getTimezone()->getName())->toBe('UTC');
});

it('preserves the validated year and compares the civil day in the reference zone', function (
    int $year,
    int $month,
    int $day,
    ?string $expected,
    ?BirthDateViolation $violation,
): void {
    $reference = (new DateTimeImmutable('2000-02-29 00:15:00', new DateTimeZone('+14:00')))->setDate(10000, 2, 29);
    $result = BirthDate::check($year, $month, $day, $reference);

    expect($result->date?->format('Y-m-d H:i:s e'))->toBe($expected)
        ->and($result->violation)->toBe($violation)
        ->and($result->reference)->toBe($reference);
})->with([
    'last four-digit year' => [9999, 12, 31, '9999-12-31 00:00:00 UTC', null],
    'leap day in the first five-digit year' => [10000, 2, 29, '10000-02-29 00:00:00 UTC', null],
    'next civil day' => [10000, 3, 1, '10000-03-01 00:00:00 UTC', BirthDateViolation::InFuture],
    'last calendar year accepted by checkdate' => [32767, 12, 31, '32767-12-31 00:00:00 UTC', BirthDateViolation::InFuture],
    'year beyond checkdate' => [32768, 1, 1, null, BirthDateViolation::NotACalendarDate],
]);

it('accepts a date equal to now (born today is not future)', function (): void {
    $result = BirthDate::check(2026, 6, 15, bdNow('2026-06-15'));

    expect($result->isValid())->toBeTrue()
        ->and($result->violation)->toBeNull();
});

it('uses the local civil day even when the reference has a presentation formatter', function (): void {
    $now = (new CarbonImmutable('2026-06-15 00:15:00', new DateTimeZone('+14:00')))
        ->settings(['formatFunction' => 'isoFormat']);

    $today = BirthDate::check(2026, 6, 15, $now);
    expect($today->violation)->toBeNull()
        ->and($today->date?->format('Y-m-d H:i:s e'))->toBe('2026-06-15 00:00:00 UTC')
        ->and($today->reference)->toBe($now)
        ->and(BirthDate::check(2026, 6, 16, $now)->violation)->toBe(BirthDateViolation::InFuture);
});

/*
 * The shared future-birth-date rule rule. Every date-bearing type (BE\Rrn, BE\Bis, BG\Egn,
 * CZ\Rc, DK\Cpr, EE\Isikukood, FI\Hetu, HU\Adoazonosito, LT\AsmensKodas,
 * LU\Matricule, LV\PersonasKods, PL\Pesel, RO\Cnp, SE\Personnummer,
 * SE\Samordningsnummer, SI\Emso, SK\Rc and the VAT branches that embed one)
 * delegates its "not after now" check here, so removing the rule below takes all
 * of them down with it — measured at 110 tests across 50 test classes.
 */
it('flags a strictly-future date as InFuture but still carries the date', function (): void {
    $result = BirthDate::check(2099, 6, 15, bdNow());

    expect($result->isValid())->toBeFalse()
        ->and($result->violation)->toBe(BirthDateViolation::InFuture)
        ->and($result->date)->not->toBeNull()          // the future date is a real calendar date
        ->and($result->date->format('Y-m-d'))->toBe('2099-06-15')
        ->and($result->reference->format('Y-m-d'))->toBe('2026-06-15');
});

it('flags an impossible calendar date as NotACalendarDate with a null date', function (int $y, int $m, int $d): void {
    $result = BirthDate::check($y, $m, $d, bdNow());

    expect($result->isValid())->toBeFalse()
        ->and($result->violation)->toBe(BirthDateViolation::NotACalendarDate)
        ->and($result->date)->toBeNull();
})->with([
    'Feb 30' => [1985, 2, 30],
    'month 0' => [1985, 0, 1],
    'month 13' => [1985, 13, 1],
    'day 0' => [1985, 1, 0],
    'non-leap century Feb 29' => [1900, 2, 29],
]);

it('applies the century leap rule (2000 is leap, 1900 is not)', function (): void {
    expect(BirthDate::check(2000, 2, 29, bdNow())->isValid())->toBeTrue()
        ->and(BirthDate::check(1900, 2, 29, bdNow())->violation)->toBe(BirthDateViolation::NotACalendarDate);
});

it('defaults the reference to the current time, so the future guard is active without an explicit now', function (): void {
    // No $now passed: a far-future year must still be rejected, a past year accepted.
    expect(BirthDate::check(3000, 1, 1)->violation)->toBe(BirthDateViolation::InFuture)
        ->and(BirthDate::check(1990, 1, 1)->isValid())->toBeTrue();
});

it('reflects the passed reference date verbatim', function (): void {
    $result = BirthDate::check(1980, 1, 1, bdNow('2001-02-03'));

    expect($result->reference->format('Y-m-d'))->toBe('2001-02-03');
});

/*
 * A birth date encoded in an identifier is a CIVIL CALENDAR DATE, not an
 * instant. Poland's PESEL register description and Romania's OUG 97/2005 art. 14
 * both define the encoded field as the date of birth; neither carries a timezone.
 *
 * Comparing the decoded date as a midnight-UTC instant against a reference that
 * keeps its own offset misclassifies the same civil day: shortly after local
 * midnight in any UTC-positive zone, a number bearing today's local date is
 * "in the future". These tests walk the full offset range UTC-12 .. UTC+14.
 */

it('accepts a birth date bearing today in the reference zone, at every UTC offset', function (string $zone): void {
    // 00:30 local on 2026-06-15: in every positive-offset zone this instant is
    // still the previous calendar date in UTC.
    $now = new DateTimeImmutable('2026-06-15 00:30:00', new DateTimeZone($zone));
    $result = BirthDate::check(2026, 6, 15, $now);

    expect($result->isValid())->toBeTrue()
        ->and($result->violation)->toBeNull();
})->with(['UTC', '+14:00', '+13:00', '+12:00', '+05:45', '+02:00', 'Europe/Warsaw', 'Pacific/Kiritimati', '-05:00', '-11:00', '-12:00']);

it('still rejects tomorrow in the reference zone, at every UTC offset', function (string $zone): void {
    // 23:30 local on 2026-06-15: in negative-offset zones this instant is already
    // 2026-06-16 in UTC, so an instant comparison would wrongly ACCEPT tomorrow.
    $now = new DateTimeImmutable('2026-06-15 23:30:00', new DateTimeZone($zone));
    $result = BirthDate::check(2026, 6, 16, $now);

    expect($result->isValid())->toBeFalse()
        ->and($result->violation)->toBe(BirthDateViolation::InFuture);
})->with(['UTC', '+14:00', '+02:00', '-05:00', 'America/New_York', '-11:00', '-12:00']);
