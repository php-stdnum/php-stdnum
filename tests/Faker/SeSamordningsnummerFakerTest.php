<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\SeSamordningsnummer;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\SE\Personnummer;
use Stdnum\SE\Samordningsnummer;
use Stdnum\SE\SamordningsnummerFormat;
use Throwable;
use TypeError;

/*
 * Authored before the Faker from Lag (2022:1697) 2 kap. 8 § and Skatteverket
 * SKV 707 edition 2 pp. 1-2: day +60, odd male/even female, historical series
 * 001..999, century 18/19/20 and Luhn over the raised day. SKV 270 edition14
 * p.8 independently names those storage centuries. Historical serial subset,
 * not a claim that current allocation excludes000. All vectors constructed
 * independently except SKV707's expressly illustrative worked example.
 */

/** Independent left-to-right product digit sums, never production Luhn. */
function controlSum(string $core): int
{
    $sum = 0;
    foreach (str_split($core) as $index => $digit) {
        $product = (int) $digit * ($index % 2 === 0 ? 2 : 1);
        $sum += intdiv($product, 10) + $product % 10;
    }

    return $sum;
}

function formed(string $value, DateTimeImmutable $now, ?string $date = null, ?string $sex = null): bool
{
    if (preg_match('/^(18|19|20)[0-9]{10}$/D', $value) !== 1) {
        return false;
    }
    $year = (int) substr($value, 0, 4);
    $month = (int) substr($value, 4, 2);
    $day = (int) substr($value, 6, 2) - 60;
    $written = sprintf('%04d-%02d-%02d', $year, $month, $day);
    $serial = (int) substr($value, 8, 3);

    return checkdate($month, $day, $year)
        && $written <= $now->format('Y-m-d') && ($date === null || $date === $written)
        && $serial >= 1 && $serial <= 999
        && ($sex === null || $serial % 2 === ($sex === 'male' ? 1 : 0))
        && controlSum(substr($value, 2)) % 10 === 0;
}

it('anchors SE coordination formation with independent synthetic and published vectors', function (string $value, string $date, string $sex): void {
    $now = new DateTimeImmutable('2150-01-01');
    expect(formed($value, $now, $date, $sex))->toBeTrue()
        ->and(Samordningsnummer::check($value, $now))->toBeNull()
        ->and(Personnummer::isValid($value, $now))->toBeFalse()
        ->and(formed(substr($value, 0, 11).(((int) $value[11] + 1) % 10), $now))->toBeFalse();
})->with([
    '1800 first male synthetic' => ['180001610013', '1800-01-01', 'male'],
    '1900 first female synthetic' => ['190001610021', '1900-01-01', 'female'],
    '1999 last male synthetic' => ['199912919991', '1999-12-31', 'male'],
    '2000 leap last female synthetic' => ['200002899987', '2000-02-29', 'female'],
    '2004 leap synthetic' => ['200402890016', '2004-02-29', 'male'],
    '2099 last date synthetic' => ['209912910024', '2099-12-31', 'female'],
    'SKV707 pedagogical example' => ['197010632391', '1970-10-03', 'male'],
]);

it('exposes the optional complete-date SE coordination Faker contract', function (): void {
    expect(is_a(Samordningsnummer::class, Fakeable::class, true))->toBeTrue();
    $method = new ReflectionMethod(Samordningsnummer::class, 'fake');
    expect(array_map(static fn ($p): string => $p->getName(), $method->getParameters()))->toBe(['birthDate', 'sex', 'seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(Samordningsnummer::fake())->toBeInstanceOf(Samordningsnummer::class);
});

it('checks 2000 SE coordination seeds with independent formation arithmetic and round trips', function (): void {
    $now = new DateTimeImmutable('2150-06-15');
    $failures = $centuries = $controls = $parities = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Samordningsnummer::fake(seed: $seed, now: $now);
            $value = $number->value();
            if (! formed($value, $now)
                || $value !== Samordningsnummer::fake(seed: $seed, now: $now)->value()
                || Samordningsnummer::check($value, $now) !== null
                || Samordningsnummer::parse($number->format(SamordningsnummerFormat::Separated), $now)->value() !== $value) {
                $failures[] = $seed;
            }
            $centuries[substr($value, 0, 2)] = true;
            $controls[(int) $value[11]] = true;
            $parities[(int) $value[10] % 2] = true;
        } catch (Throwable $e) {
            $failures[] = [$seed, $e::class];
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $seenCenturies = array_keys($centuries);
    $seenControls = array_keys($controls);
    $seenParities = array_keys($parities);
    sort($seenCenturies);
    sort($seenControls);
    sort($seenParities);
    expect($failures)->toBe([])->and($seenCenturies)->toBe([18, 19, 20])
        ->and($seenControls)->toBe(range(0, 9))->and($seenParities)->toBe([0, 1]);
});

it('keeps exact SE coordination dates and sex across century and leap seams', function (string $date): void {
    $now = new DateTimeImmutable('2150-06-15');
    foreach (['male', 'female'] as $sex) {
        foreach ([0, 1, 42, 43, 781, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            $value = Samordningsnummer::fake(birthDate: new DateTimeImmutable($date), sex: $sex, seed: $seed, now: $now)->value();
            expect(formed($value, $now, $date, $sex))->toBeTrue();
        }
    }
})->with(['1800-01-01', '1899-12-31', '1900-01-01', '1900-03-01', '1999-12-31', '2000-01-01', '2000-02-29', '2024-02-29', '2099-12-31']);

it('reaches historical coordination serial endpoints and computes Luhn on the raised day without century', function (): void {
    $date = new DateTimeImmutable('2000-01-01');
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([['male', 781, '001'], ['male', 43, '999'], ['female', 781, '002'], ['female', 43, '998']] as [$sex, $seed, $serial]) {
        $value = Samordningsnummer::fake(birthDate: $date, sex: $sex, seed: $seed, now: $now)->value();
        $unraised = substr($value, 2, 4).'01'.substr($value, 8);
        expect(substr($value, 8, 3))->toBe($serial)
            ->and(formed($value, $now, '2000-01-01', $sex))->toBeTrue()
            ->and(controlSum($value) % 10)->not->toBe(0)
            ->and(controlSum($unraised) % 10)->not->toBe(0);
    }
});

it('clips coordination dates at now and retains supplied civil dates across timezones', function (): void {
    $first = new DateTimeImmutable('1800-01-01');
    for ($seed = 0; $seed < 100; $seed++) {
        expect(substr(Samordningsnummer::fake(seed: $seed, now: $first)->value(), 0, 8))->toBe('18000161');
    }
    foreach (['+14:00', '-11:00'] as $zone) {
        $now = new DateTimeImmutable('2024-02-29 23:59:59', new DateTimeZone($zone));
        $date = new DateTimeImmutable('2024-02-29 00:01:00', new DateTimeZone($zone));
        expect(substr(Samordningsnummer::fake(birthDate: $date, seed: 42, now: $now)->value(), 0, 8))->toBe('20240289');
    }
});

it('refuses impossible coordination dates and selectors before drawing', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $calls = [
        static fn () => Samordningsnummer::fake(birthDate: new DateTimeImmutable('1799-12-31'), now: $now),
        static fn () => Samordningsnummer::fake(birthDate: new DateTimeImmutable('2100-01-01'), now: new DateTimeImmutable('2150-01-01')),
        static fn () => Samordningsnummer::fake(birthDate: $now->modify('+1 day'), now: $now),
        static fn () => Samordningsnummer::fake(now: new DateTimeImmutable('1799-12-31')),
        static fn () => Samordningsnummer::fake(now: $now->setDate(10000, 1, 1)),
        static fn () => Samordningsnummer::fake(birthDate: $now->setDate(10000, 1, 1), now: $now),
    ];
    foreach (['', 'Male', 'FEMALE', 'm', 'female ', 'other'] as $sex) {
        $calls[] = static fn () => Samordningsnummer::fake(sex: $sex, now: $now);
    }
    foreach ($calls as $call) {
        mt_srand(9867);
        $next = mt_rand();
        mt_srand(9867);
        try {
            expect($call)->toThrow(InvalidArgumentException::class)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('keeps coordination refusals seed-independent with strict arguments and RNG isolation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $messages = [];
    for ($seed = 0; $seed < 20; $seed++) {
        try {
            Samordningsnummer::fake(birthDate: new DateTimeImmutable('1799-12-31'), seed: $seed, now: $now);
        } catch (InvalidArgumentException $e) {
            $messages[$e->getMessage()] = true;
        }
    }
    expect($messages)->toHaveCount(1);
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338]] as [$left, $right]) {
        expect(Samordningsnummer::fake(seed: $left, now: $now)->value())->toBe(Samordningsnummer::fake(seed: $right, now: $now)->value());
    }
    $calls = [
        [static fn () => Samordningsnummer::fake(seed: '42'), TypeError::class],
        [static fn () => Samordningsnummer::fake(sex: 1), TypeError::class],
        [static fn () => Samordningsnummer::fake(birthDate: '2000-01-01'), TypeError::class],
        [static fn () => Samordningsnummer::fake(now: '2026-06-15'), TypeError::class],
        [static fn () => Samordningsnummer::fake(serial: 1), Error::class],
        [static fn () => Samordningsnummer::fake(reserved: true), Error::class],
        [static fn () => Samordningsnummer::fake(seed: 42, now: $now), null],
    ];
    foreach ($calls as [$call, $exception]) {
        mt_srand(6767);
        $next = mt_rand();
        mt_srand(6767);
        try {
            if ($exception === null) {
                $call();
            } else {
                expect($call)->toThrow($exception);
            }
            expect(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});
