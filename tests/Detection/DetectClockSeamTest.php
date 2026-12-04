<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CN\Ric;
use Stdnum\Contract\TemporalDetectable;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Iso;
use Stdnum\KR\Rrn;
use Stdnum\MX\Curp;
use Stdnum\Stdnum;
use Stdnum\TW\TaxCode;

/*
 * The clock seam of detect(): an injectable reference instant, read once per call.
 *
 * detect() had no way to be told "now": it read the wall clock inside every
 * date-bearing candidate — up to eleven reads in one call — so two calls a
 * millisecond apart across midnight could disagree about the same input, and a
 * caller could not pin the scan to a reference instant. detect() now accepts a
 * `?DateTimeImmutable $now`, resolves it ONCE, and threads that single instant to
 * every TemporalDetectable candidate.
 */

it('detect() exposes an injectable reference instant on both the facade and the detector', function (): void {
    expect((new ReflectionMethod(Stdnum::class, 'detect'))->getNumberOfParameters())->toBe(3)
        ->and((new ReflectionMethod(Detector::class, 'detect'))->getNumberOfParameters())->toBe(3)
        ->and((string) (new ReflectionMethod(Stdnum::class, 'detect'))->getParameters()[2]->getType())->toBe('?DateTimeImmutable');
});

it('detect() judges a date-bearing candidate against the injected instant, not the wall clock', function (): void {
    // The codice fiscale XQZKWY91D08F205J decodes to a 1991-04-08 birth date; it is
    // future — and therefore NOT a valid CF — for any reference before it. Pinning
    // `now` to 1990 must make detect() find nothing; pinning it after must find the
    // CF. Without the seam the scan used the real clock and could not be pinned.
    $cf = 'XQZKWY91D08F205J';
    $before = new DateTimeImmutable('1990-01-01', new DateTimeZone('UTC'));
    $after = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));

    expect(Stdnum::detect($cf, Scope::country(Iso::IT), $before)->isEmpty())->toBeTrue()
        ->and(Stdnum::detect($cf, Scope::country(Iso::IT), $after)->best()?->id)->toBe(\Stdnum\IT\CodiceFiscale\CodiceFiscale::class)
        // A scan is a pure function of the injected instant — deterministic, no
        // second clock read to disagree across a midnight.
        ->and(Stdnum::detect($cf, Scope::country(Iso::IT), $before)->isEmpty())
            ->toBe(Stdnum::detect($cf, Scope::country(Iso::IT), $before)->isEmpty());
});

it('a time-independent type is unaffected by the injected instant', function (): void {
    // A German VAT carries no date; detection must find it regardless of `now`.
    $de = 'DE891132456';
    $a = Stdnum::detect($de, Scope::country(Iso::DE), new DateTimeImmutable('1970-01-01', new DateTimeZone('UTC')));
    $b = Stdnum::detect($de, Scope::country(Iso::DE), new DateTimeImmutable('2200-01-01', new DateTimeZone('UTC')));

    expect($a->best()?->iso)->toBe(Iso::DE)
        ->and($b->best()?->iso)->toBe(Iso::DE);
});

it('matches direct parsing on the civil day of birth and the day before', function (Iso $iso, string $class, string $value, string $birthDate): void {
    // At local midnight on the birthday, the same instant is still the previous day in UTC.
    $birthday = new DateTimeImmutable($birthDate.'T00:00:00+01:00');
    $before = $birthday->setTimezone(new DateTimeZone('UTC'));
    $scope = Scope::country($iso);

    expect($class::tryParse($value, now: $before))->toBeNull()
        ->and($class::tryParse($value, now: $birthday)?->compact())->toBe($value);

    $early = Stdnum::detect($value, $scope, now: $before);
    $onBirthday = Stdnum::detect($value, $scope, now: $birthday);
    expect(array_column($early->all(), 'id'))->not->toContain($class);
    $candidate = array_column($onBirthday->all(), null, 'id')[$class] ?? null;
    expect($candidate?->parsed)->toBeInstanceOf($class);

    $parsed = $candidate->parsed;
    $fields = ['value' => $value, 'day' => '+'.$birthDate];
    expect($parsed)->toBeInstanceOf(TemporalDetectable::class)
        ->and($parsed->compact())->toBe($value)
        ->and($candidate->corroborations)->toBe($class::corroboration())
        ->and($parsed->__serialize())->toBe($fields);
    $restored = unserialize(serialize($parsed), ['allowed_classes' => [$class]]);
    expect($restored)->toBeInstanceOf($class)
        ->and($restored->__serialize())->toBe($fields);
})->with([
    // Synthetic RIC: GB 11643-1999 §5.1.4 gives check digit 5 for this 17-digit body.
    '18-digit RIC' => [Iso::CN, Ric::class, '000000201806010015', '2018-06-01'],
    'RRN with category 3' => [Iso::KR, Rrn::class, '1806013000000', '2018-06-01'],
    'CURP with letter differentiator' => [Iso::MX, Curp::class, 'XAXX800601XNEBCDA0', '2080-06-01'],
    '10-character tax code' => [Iso::TW, TaxCode::class, '20800601ZZ', '2080-06-01'],
]);

it('accepts a possible birth date without inferring a century', function (Iso $iso, string $class, string $value): void {
    $historical = new DateTimeImmutable('1900-01-01 UTC');
    expect($class::tryParse($value, now: $historical)?->compact())->toBe($value);
    $matches = Stdnum::detect($value, Scope::country($iso), now: $historical);
    expect(array_column($matches->all(), 'id'))->toContain($class);
})->with([
    '15-digit RIC' => [Iso::CN, Ric::class, '000000180601001'],
    'CURP with numeric differentiator' => [Iso::MX, Curp::class, 'XAXX180601XNEBCD00'],
    '7-character tax code' => [Iso::TW, TaxCode::class, '9180601'],
]);

it('retains the current UTC day when the scan reference is omitted', function (string $zone): void {
    $originalZone = date_default_timezone_get();
    try {
        date_default_timezone_set($zone);
        $before = gmdate('X-m-d');
        $matches = Stdnum::detect('9180601', Scope::country(Iso::TW));
        $after = gmdate('X-m-d');
        $parsed = array_column($matches->all(), 'parsed', 'id')[TaxCode::class];
        expect($parsed->__serialize()['day'])->toBeIn([$before, $after]);
    } finally {
        date_default_timezone_set($originalZone);
    }
})->with(['Etc/GMT+12', 'Pacific/Kiritimati']);
