<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\SePersonnummer;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\SE\Personnummer;
use Stdnum\SE\PersonnummerFormat;
use Throwable;
use TypeError;

/*
 * Authored before the Faker from Skatteverket SKV 704 utgåva 8, pp. 1-2:
 * twelve-digit storage centuries 18/19/20; birth serial 001..999, odd male/even
 * female; control calculated on YYMMDDNNN with alternating 2/1 and digit sums.
 * All vectors below are algorithm-constructed except the explicitly published
 * SKV worked example. No numbers were obtained from a person's records.
 */

/** Independent left-to-right product digit sums, never the production Luhn. */
function sum(string $core): int
{
    $total = 0;
    foreach (str_split($core) as $position => $digit) {
        foreach (str_split((string) ((int) $digit * ($position % 2 === 0 ? 2 : 1))) as $part) {
            $total += (int) $part;
        }
    }

    return $total;
}

function formation(string $value, DateTimeImmutable $now, ?string $date = null, ?string $sex = null): bool
{
    if (preg_match('/^(18|19|20)[0-9]{10}$/D', $value) !== 1) {
        return false;
    }
    $written = substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2);
    $serial = (int) substr($value, 8, 3);

    return checkdate((int) substr($value, 4, 2), (int) substr($value, 6, 2), (int) substr($value, 0, 4))
        && $written <= $now->format('Y-m-d') && ($date === null || $date === $written)
        && $serial >= 1 && $serial <= 999
        && ($sex === null || $serial % 2 === ($sex === 'male' ? 1 : 0))
        && sum(substr($value, 2)) % 10 === 0;
}

it('anchors the SE personal formation oracle with independent synthetic and published controls', function (string $value, string $date, string $sex): void {
    $now = new DateTimeImmutable('2150-01-01');
    expect(formation($value, $now, $date, $sex))->toBeTrue()
        ->and(Personnummer::check($value, $now))->toBeNull()
        ->and(formation(substr($value, 0, 11).(((int) $value[11] + 1) % 10), $now))->toBeFalse();
})->with([
    '1800 first serial synthetic' => ['180001010016', '1800-01-01', 'male'],
    '1900 first female serial synthetic' => ['190001010024', '1900-01-01', 'female'],
    '1999 last serial synthetic' => ['199912319994', '1999-12-31', 'male'],
    '2000 leap last female serial synthetic' => ['200002299980', '2000-02-29', 'female'],
    '2004 leap synthetic' => ['200402290019', '2004-02-29', 'male'],
    'Skatteverket explicitly worked example' => ['196408233234', '1964-08-23', 'male'],
]);

it('exposes the optional dated SE personal Faker API', function (): void {
    expect(is_a(Personnummer::class, Fakeable::class, true))->toBeTrue();
    $method = new ReflectionMethod(Personnummer::class, 'fake');
    expect(array_map(static fn ($p): string => $p->getName(), $method->getParameters()))->toBe(['birthDate', 'sex', 'seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(Personnummer::fake())->toBeInstanceOf(Personnummer::class);
});

it('checks 2000 SE personal seeds independently over the complete documented date domain', function (): void {
    $now = new DateTimeImmutable('2150-06-15');
    $failures = [];
    $centuries = [];
    $controls = [];
    $parities = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Personnummer::fake(seed: $seed, now: $now);
            $value = $number->value();
            if (! formation($value, $now) || $value !== Personnummer::fake(seed: $seed, now: $now)->value()
                || Personnummer::check($value, $now) !== null
                || Personnummer::parse($number->format(PersonnummerFormat::Separated), $now)->value() !== $value) {
                $failures[] = $seed;
            }
            $centuries[substr($value, 0, 2)] = true;
            $controls[(int) $value[11]] = true;
            $parities[(int) $value[10] % 2] = true;
        } catch (Throwable $exception) {
            $failures[] = [$seed, $exception::class];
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

it('preserves every explicitly requested SE personal century leap date and sex', function (string $date): void {
    $now = new DateTimeImmutable('2150-06-15');
    foreach (['male', 'female'] as $sex) {
        foreach ([0, 1, 42, 43, 781, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            $value = Personnummer::fake(birthDate: new DateTimeImmutable($date), sex: $sex, seed: $seed, now: $now)->value();
            expect(formation($value, $now, $date, $sex))->toBeTrue();
        }
    }
})->with(['1800-01-01', '1899-12-31', '1900-01-01', '1900-03-01', '1999-12-31', '2000-01-01', '2000-02-29', '2024-02-29', '2099-12-31']);

it('reaches SE serial endpoints while excluding zero and keeping the century out of Luhn', function (): void {
    $date = new DateTimeImmutable('2000-01-01');
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([['male', 781, '001'], ['male', 43, '999'], ['female', 781, '002'], ['female', 43, '998']] as [$sex, $seed, $serial]) {
        $value = Personnummer::fake(birthDate: $date, sex: $sex, seed: $seed, now: $now)->value();
        expect(substr($value, 8, 3))->toBe($serial)
            ->and(formation($value, $now, '2000-01-01', $sex))->toBeTrue()
            ->and(sum($value) % 10)->not->toBe(0);
    }
});

it('clips SE default dates at now and keeps the civil date supplied in any timezone', function (): void {
    $first = new DateTimeImmutable('1800-01-01');
    for ($seed = 0; $seed < 100; $seed++) {
        expect(substr(Personnummer::fake(seed: $seed, now: $first)->value(), 0, 8))->toBe('18000101');
    }
    foreach (['+14:00', '-11:00'] as $zone) {
        $now = new DateTimeImmutable('2024-02-29 23:59:59', new DateTimeZone($zone));
        $date = new DateTimeImmutable('2024-02-29 00:01:00', new DateTimeZone($zone));
        expect(substr(Personnummer::fake(birthDate: $date, seed: 42, now: $now)->value(), 0, 8))->toBe('20240229');
    }
});

it('refuses impossible SE dates and selectors before an unseeded random draw', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $calls = [
        static fn () => Personnummer::fake(birthDate: new DateTimeImmutable('1799-12-31'), now: $now),
        static fn () => Personnummer::fake(birthDate: new DateTimeImmutable('2100-01-01'), now: new DateTimeImmutable('2150-01-01')),
        static fn () => Personnummer::fake(birthDate: $now->modify('+1 day'), now: $now),
        static fn () => Personnummer::fake(now: new DateTimeImmutable('1799-12-31')),
        static fn () => Personnummer::fake(now: $now->setDate(10000, 1, 1)),
        static fn () => Personnummer::fake(birthDate: $now->setDate(10000, 1, 1), now: $now),
    ];
    foreach (['', 'Male', 'FEMALE', 'm', 'female ', 'other'] as $sex) {
        $calls[] = static fn () => Personnummer::fake(sex: $sex, now: $now);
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

it('keeps SE refusals seed-independent and strict argument handling and seeded RNG isolation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $messages = [];
    for ($seed = 0; $seed < 20; $seed++) {
        try {
            Personnummer::fake(birthDate: new DateTimeImmutable('1799-12-31'), seed: $seed, now: $now);
        } catch (InvalidArgumentException $e) {
            $messages[$e->getMessage()] = true;
        }
    }
    expect($messages)->toHaveCount(1);
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338]] as [$left, $right]) {
        expect(Personnummer::fake(seed: $left, now: $now)->value())->toBe(Personnummer::fake(seed: $right, now: $now)->value());
    }
    $calls = [
        [static fn () => Personnummer::fake(seed: '42'), TypeError::class],
        [static fn () => Personnummer::fake(sex: 1), TypeError::class],
        [static fn () => Personnummer::fake(birthDate: '2000-01-01'), TypeError::class],
        [static fn () => Personnummer::fake(now: '2026-06-15'), TypeError::class],
        [static fn () => Personnummer::fake(serial: 1), Error::class],
        [static fn () => Personnummer::fake(reserved: true), Error::class],
        [static fn () => Personnummer::fake(seed: 42, now: $now), null],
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
