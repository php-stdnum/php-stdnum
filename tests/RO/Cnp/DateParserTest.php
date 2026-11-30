<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Internal\DateParser;
use Stdnum\Tests\RO\Cnp\TestVectors;

it('resolves the ambiguous century to 20YY when that full date is not in the future', function (): void {
    // A mid-year date (1 Jan) in a YY ≤ current year is past → the 20YY reading.
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    expect(DateParser::resolveForeignResidentYear(26, 1, 1, $now))->toBe(2026);
    expect(DateParser::resolveForeignResidentYear(25, 6, 30, $now))->toBe(2025);
    expect(DateParser::resolveForeignResidentYear(0, 1, 1, $now))->toBe(2000);
});

it('falls back to 19YY when the 20YY reading is in the future', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    // YY=27 → 2027 is future → 1927.
    expect(DateParser::resolveForeignResidentYear(27, 4, 18, $now))->toBe(1927);
    expect(DateParser::resolveForeignResidentYear(85, 4, 18, $now))->toBe(1985);
    expect(DateParser::resolveForeignResidentYear(99, 4, 18, $now))->toBe(1999);
    // The same-year case: YY=26 but 31 Dec 2026 is future at now=2026-06-15 → 1926.
    expect(DateParser::resolveForeignResidentYear(26, 12, 31, $now))->toBe(1926);
});

it('shifts the resolution forward as `now` advances past the encoded date', function (): void {
    $now2026 = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $now2027 = new DateTimeImmutable('2027-06-15', new DateTimeZone('UTC'));
    expect(DateParser::resolveForeignResidentYear(27, 4, 18, $now2026))->toBe(1927);
    expect(DateParser::resolveForeignResidentYear(27, 4, 18, $now2027))->toBe(2027);
});

it('returns null when neither century reading is a valid calendar date', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    // 30 Feb is not a real date in any century.
    expect(DateParser::resolveForeignResidentYear(80, 2, 30, $now))->toBeNull();
});

it('parses S=1 (M, 1900s) into the expected components', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $parsed = DateParser::parse('1850314011238', now: $now);
    expect($parsed->gender)->toBe(Gender::Male);
    expect($parsed->date->format('Y-m-d'))->toBe('1985-03-14');
    expect($parsed->century)->toBe(20);
    expect($parsed->isHistorical)->toBeFalse();
    expect($parsed->isForeignResident)->toBeFalse();
});

it('parses S=3 (M, 1800s) as historical', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $parsed = DateParser::parse('3500620127897', now: $now);
    expect($parsed->gender)->toBe(Gender::Male);
    expect($parsed->date->format('Y-m-d'))->toBe('1850-06-20');
    expect($parsed->isHistorical)->toBeTrue();
    expect($parsed->century)->toBe(19);
});

it('parses S=8 (F, foreign resident) with sliding window applied', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $parsed = DateParser::parse('8100822123001', now: $now);
    expect($parsed->gender)->toBe(Gender::Female);
    expect($parsed->date->format('Y-m-d'))->toBe('2010-08-22');
    expect($parsed->isForeignResident)->toBeTrue();
});

it('rejects S=9 unconditionally — it is the NIF, not a CNP', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    expect(fn () => DateParser::parse(TestVectors::NIF_SPECIMEN, now: $now))
        ->toThrow(function (\Stdnum\RO\Cnp\Exception\InvalidCnpException $e): void {
            expect($e->getMessage())->toContain('Stdnum\\RO\\Nif', '1...8');
        });
});

it('boundary: now=2026-06-15, S=7 YY=27 → 1927', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $parsed = DateParser::parse('7270418122008', now: $now);
    expect($parsed->date->format('Y'))->toBe('1927');
});

it('boundary: now=2027-06-15, S=7 YY=27 → 2027', function (): void {
    $now = new DateTimeImmutable('2027-06-15', new DateTimeZone('UTC'));
    $parsed = DateParser::parse('7270418122008', now: $now);
    expect($parsed->date->format('Y'))->toBe('2027');
});

it('boundary: now=2026-06-15, S=7 YY=26 → 2026', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $parsed = DateParser::parse('7260418122001', now: $now);
    expect($parsed->date->format('Y'))->toBe('2026');
});

it('S=7 Dec-31 in the current year falls back to the previous century (descending recency)', function (): void {
    // 7261231010018 = S=7, YY=26, 31 Dec. At now=2026-06-15 the 2026 reading is
    // future (31 Dec > 15 Jun), so the resolver must select the most-recent
    // NON-FUTURE valid reading — 1926-12-31 — instead of picking 2026 and
    // rejecting the whole number. Previously it fixed on 2026 and threw.
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $parsed = DateParser::parse('7261231010018', now: $now);
    expect($parsed->date->format('Y-m-d'))->toBe('1926-12-31')
        ->and($parsed->century)->toBe(20);

    expect(Stdnum\RO\Cnp\Cnp::isValid('7261231010018', now: $now))->toBeTrue();

    // Once now passes 31 Dec 2026, the same digits read as the more-recent 2026.
    $after = new DateTimeImmutable('2027-01-01', new DateTimeZone('UTC'));
    expect(DateParser::parse('7261231010018', now: $after)->date->format('Y-m-d'))
        ->toBe('2026-12-31');
});

it('rejects an ambiguous birthday when neither encoded century can supply the date', function (string $date, string $reference): void {
    // DateParser reads S + YYMMDD; county, sequence and checksum are outside its input fields.
    expect(fn () => DateParser::parse('7'.$date.'010010', new DateTimeImmutable($reference)))
        ->toThrow(\Stdnum\RO\Cnp\Exception\InvalidCnpException::class);
})->with([['010229', '2026-06-15 UTC'], ['030229', '2026-06-15 UTC'], ['990101', '1930-01-01 UTC']]);

it('reports the century of the chosen reading and omits a future earlier reading', function (): void {
    $now = new DateTimeImmutable('2026-06-15 UTC');
    expect(DateParser::parse('5000101010010', $now)->century)->toBe(21)
        ->and(DateParser::earlierForeignResidentReading('7990101010010', $now)?->century)->toBe(20)
        ->and(DateParser::earlierForeignResidentReading('7990101010010', new DateTimeImmutable('1998-12-31 UTC')))->toBeNull();
});
