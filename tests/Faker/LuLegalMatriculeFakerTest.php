<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\LuLegalMatricule;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\LU\LegalMatricule;
use Stdnum\LU\LegalMatriculeFormat;
use Stdnum\LU\LegalMatriculeSeries;
use Throwable;
use TypeError;

/*
 * Authored before the Faker from RGD21.12.1987, Art1(2), replaced16.03.1994,
 * consolidated07.12.2013. Legal-person ordinary series: YYYY FF SSSS C,
 * year0000 when unknown; serial0001..9999, weights5,4,3,2,7,6,5,4,3,2,
 * remainder1 unavailable, remainder0 gives0, otherwise11-r. CTIE's19.01.2023
 * list explicitly identifies24 as SARL. All vectors are synthetic calculations.
 */

/** Direct source equation, independent of production weights/Weighted helpers. */
function remainder(string $body): int
{
    return (5 * (int) $body[0] + 4 * (int) $body[1] + 3 * (int) $body[2]
        + 2 * (int) $body[3] + 7 * (int) $body[4] + 6 * (int) $body[5]
        + 5 * (int) $body[6] + 4 * (int) $body[7] + 3 * (int) $body[8]
        + 2 * (int) $body[9]) % 11;
}

function formed(string $value, ?int $year = null): bool
{
    if (preg_match('/^[0-9]{4}24[0-9]{5}$/D', $value) !== 1
        || ($year !== null && (int) substr($value, 0, 4) !== $year)
        || substr($value, 6, 4) === '0000') {
        return false;
    }
    $rest = remainder($value);

    return $rest !== 1 && (int) $value[10] === ($rest === 0 ? 0 : 11 - $rest);
}

it('anchors independent ordinary LU legal matricule formation on constructed vectors', function (string $value, int $year): void {
    expect(formed($value, $year))->toBeTrue()
        ->and(LegalMatricule::parse($value)->series)->toBe(LegalMatriculeSeries::Ordinary)
        ->and(formed(substr($value, 0, 10).(((int) $value[10] + 1) % 10)))->toBeFalse();
})->with([
    'unknown year first serial' => ['00002400014', 0],
    'unknown year last serial' => ['00002499991', 0],
    'first known year' => ['00012400012', 1],
    'historical first serial' => ['19002400017', 1900],
    'historical last serial' => ['19002499994', 1900],
    'reference year first serial' => ['20262400019', 2026],
    'reference year last serial' => ['20262499996', 2026],
    'maximum year last serial' => ['99992499997', 9999],
]);

it('distinguishes the unavailable LU remainder from zero and proves bounded decimal candidates', function (): void {
    expect(remainder('2026240000'))->toBe(0)
        ->and(remainder('2026240006'))->toBe(1)
        ->and(formed('20262400000'))->toBeFalse()
        ->and(formed('20262400060'))->toBeFalse();
    foreach ([0, 1, 1900, 2026, 9999] as $year) {
        for ($prefix = 0; $prefix <= 999; $prefix++) {
            $count = 0;
            for ($last = 0; $last <= 9; $last++) {
                $body = sprintf('%04d24%03d%d', $year, $prefix, $last);
                $count += ($prefix !== 0 || $last !== 0) && remainder($body) !== 1 ? 1 : 0;
            }
            expect($count)->toBeGreaterThanOrEqual(8);
        }
    }
});

it('exposes an optional year and the shared seed clock contract for LU legal generation', function (): void {
    expect(is_a(LegalMatricule::class, Fakeable::class, true))->toBeTrue();
    $method = new ReflectionMethod(LegalMatricule::class, 'fake');
    expect(array_map(static fn ($p): string => $p->getName(), $method->getParameters()))->toBe(['year', 'seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(LegalMatricule::fake())->toBeInstanceOf(LegalMatricule::class);
});

it('checks 2000 LU ordinary SARL seeds using independent arithmetic and parser series', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $failures = $controls = $rests = $lastDigits = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = LegalMatricule::fake(seed: $seed, now: $now);
            $value = $number->value();
            if (! formed($value, 2026)
                || $value !== LegalMatricule::fake(seed: $seed, now: $now)->value()
                || $number->series !== LegalMatriculeSeries::Ordinary
                || $number->corroborations() !== [Corroboration::Checksum]
                || LegalMatricule::parse($number->format(LegalMatriculeFormat::Raw))->value() !== $value) {
                $failures[] = $seed;
            }
            $controls[(int) $value[10]] = true;
            $rests[remainder($value)] = true;
            $lastDigits[(int) $value[9]] = true;
        } catch (Throwable $e) {
            $failures[] = [$seed, $e::class];
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $seenControls = array_keys($controls);
    $seenRests = array_keys($rests);
    $seenLast = array_keys($lastDigits);
    sort($seenControls);
    sort($seenRests);
    sort($seenLast);
    expect($failures)->toBe([])->and($seenControls)->toBe(range(0, 9))
        ->and($seenRests)->toBe([0, 2, 3, 4, 5, 6, 7, 8, 9, 10])
        ->and($seenLast)->toBe(range(0, 9));
});

it('preserves exact LU constitution years including unknown and structural future values', function (int $year): void {
    foreach ([0, 1, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $number = LegalMatricule::fake(year: $year, seed: $seed, now: new DateTimeImmutable('1900-01-01'));
        expect(formed($number->value(), $year))->toBeTrue()
            ->and($number->series)->toBe(LegalMatriculeSeries::Ordinary)
            ->and(LegalMatricule::fake($year, $seed, new DateTimeImmutable('1900-01-01'))->value())->toBe($number->value());
    }
})->with([0, 1, 1899, 1999, 2000, 2026, 9999]);

it('reaches both LU legal serial boundaries without generating zero', function (): void {
    foreach ([[2980, '0001'], [16885, '9999']] as [$seed, $serial]) {
        $number = LegalMatricule::fake(year: 2026, seed: $seed);
        expect(substr($number->value(), 6, 4))->toBe($serial)
            ->and(formed($number->value(), 2026))->toBeTrue();
    }
});

it('uses the written reference year by default and ignores now when year is explicit', function (): void {
    foreach (['+14:00', '-11:00'] as $zone) {
        $now = new DateTimeImmutable('2000-01-01 00:01:00', new DateTimeZone($zone));
        expect(substr(LegalMatricule::fake(seed: 42, now: $now)->value(), 0, 4))->toBe('2000');
    }
    $normal = new DateTimeImmutable('2026-06-15');
    foreach ([$normal, $normal->setDate(-10000, 1, 1), $normal->setDate(10000, 1, 1)] as $now) {
        expect(LegalMatricule::fake(year: 2020, seed: 42, now: $now)->value())->toBe(LegalMatricule::fake(year: 2020, seed: 42)->value());
    }
});

it('refuses impossible LU years and default clocks before creating an unseeded PRNG', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $calls = [
        static fn () => LegalMatricule::fake(year: -1),
        static fn () => LegalMatricule::fake(year: 10000),
        static fn () => LegalMatricule::fake(year: PHP_INT_MIN),
        static fn () => LegalMatricule::fake(year: PHP_INT_MAX),
        static fn () => LegalMatricule::fake(now: $now->setDate(0, 1, 1)),
        static fn () => LegalMatricule::fake(now: $now->setDate(-1, 1, 1)),
        static fn () => LegalMatricule::fake(now: $now->setDate(10000, 1, 1)),
    ];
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

it('keeps LU year refusal seed-independent with strict argument errors and seeded RNG isolation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $messages = [];
    for ($seed = 0; $seed < 20; $seed++) {
        try {
            LegalMatricule::fake(year: -1, seed: $seed, now: $now);
        } catch (InvalidArgumentException $e) {
            $messages[$e->getMessage()] = true;
        }
    }
    expect($messages)->toHaveCount(1);
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338]] as [$left, $right]) {
        expect(LegalMatricule::fake(seed: $left, now: $now)->value())->toBe(LegalMatricule::fake(seed: $right, now: $now)->value());
    }
    foreach ([
        [static fn () => LegalMatricule::fake(year: '2026'), TypeError::class],
        [static fn () => LegalMatricule::fake(seed: '42'), TypeError::class],
        [static fn () => LegalMatricule::fake(now: '2026-06-15'), TypeError::class],
        [static fn () => LegalMatricule::fake(legalForm: 22), Error::class],
        [static fn () => LegalMatricule::fake(series: LegalMatriculeSeries::Second), Error::class],
        [static fn () => LegalMatricule::fake(birthDate: $now), Error::class],
        [static fn () => LegalMatricule::fake(seed: 42, now: $now), null],
    ] as [$call, $exception]) {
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

it('takes the first and last four-digit known years from the supplied clock', function (): void {
    foreach (['0001', '9999'] as $year) {
        $now = new DateTimeImmutable($year.'-06-15', new DateTimeZone('UTC'));
        expect(LegalMatricule::fake(seed: 42, now: $now)->value())->toStartWith($year.'24');
    }
});
