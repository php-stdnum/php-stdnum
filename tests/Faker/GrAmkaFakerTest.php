<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\GrAmka;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\GR\Amka;
use TypeError;

/*
 * DPA decision24/2013 §11: AMKA is DDMMYY + four-digit sequential entry + control.
 * https://www.dpa.gr/sites/default/files/2019-10/24_2013_2_-_12_12a_14.pdf
 * Attica operational manual, 13 June2024 p11: exact AMKA checked with Luhn.
 * https://www.socialattica.gr/sites/default/files/field/file/apps/paradoteo_iii_egheiridio_hrisis_-stelehi_domon_1.pdf
 * Positive counter0001..9999 is a subset, not an allocation range promise.
 * No century can be read from YY. No sex selector is claimed without independently
 * retrieved primary parity evidence. Synthetic expected digits precede generator.
 */
function luhn(string $value): bool
{
    $sum = 0;
    foreach (str_split(strrev($value)) as $position => $digit) {
        $weighted = (int) $digit * ($position % 2 === 1 ? 2 : 1);
        $sum += intdiv($weighted, 10) + $weighted % 10;
    }

    return $sum % 10 === 0;
}

function formation(string $value, ?DateTimeImmutable $birth = null): bool
{
    if (preg_match('/^[0-9]{11}$/D', $value) !== 1 || ! luhn($value)
        || (int) substr($value, 6, 4) < 1) {
        return false;
    }
    $d = (int) substr($value, 0, 2);
    $m = (int) substr($value, 2, 2);
    $y = (int) substr($value, 4, 2);

    return (checkdate($m, $d, 1900 + $y) || checkdate($m, $d, 2000 + $y))
        && ($birth === null || substr($value, 0, 6) === $birth->format('dmy'));
}

it('pins AMKA formation independently at synthetic counter and ambiguous century seams', function (string $value): void {
    expect(formation($value))->toBeTrue()->and(Amka::check($value))->toBeNull()
        ->and(formation(substr($value, 0, 10).((int) $value[10] + 1) % 10))->toBeFalse();
})->with(['01010000014', '31129999996', '29020000021']);

it('exposes optional complete date seed and now without claiming a full encoded century', function (): void {
    expect(is_subclass_of(Amka::class, Fakeable::class))->toBeTrue();
    $parameters = (new ReflectionMethod(Amka::class, 'fake'))->getParameters();
    expect(array_map(static fn ($p): string => $p->getName(), $parameters))->toBe(['birthDate', 'seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(formation(Amka::fake()->value()))->toBeTrue();
});

it('checks AMKA independent formation over 2000 seeds for defaults and both same YY centuries', function (): void {
    $clock = new DateTimeImmutable('2150-01-01');
    $failures = [];
    foreach ([null, new DateTimeImmutable('1900-02-28'), new DateTimeImmutable('2000-02-29')] as $birth) {
        for ($seed = 0; $seed < 2000; $seed++) {
            $value = Amka::fake(birthDate: $birth, seed: $seed, now: $clock)->value();
            if (! formation($value, $birth) || $value !== Amka::fake($birth, $seed, $clock)->value()
                || Amka::check($value) !== null || Amka::parse($value)->value() !== $value) {
                $failures[] = [$seed, $birth?->format('Y-m-d')];
            }
        }
    }
    expect($failures)->toBe([]);
});

it('uses the supplied AMKA civil date exactly at supported boundaries', function (string $day): void {
    $birth = new DateTimeImmutable($day.' 00:30:00', new DateTimeZone('Pacific/Kiritimati'));
    $clock = new DateTimeImmutable('2150-01-01');
    foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        expect(formation(Amka::fake($birth, $seed, $clock)->value(), $birth))->toBeTrue();
    }
})->with(['1900-01-01', '1900-02-28', '1999-12-31', '2000-01-01', '2000-02-29', '2099-12-31']);

it('does not invent AMKA century information from two year digits', function (): void {
    $clock = new DateTimeImmutable('2150-01-01');
    foreach ([0, 1, 42, 1999] as $seed) {
        expect(Amka::fake(new DateTimeImmutable('1900-01-01'), $seed, $clock)->value())
            ->toBe(Amka::fake(new DateTimeImmutable('2000-01-01'), $seed, $clock)->value());
    }
});

it('clips AMKA default dates at the reference civil day', function (): void {
    $birth = new DateTimeImmutable('1900-01-01');
    foreach ([0, 42, -1] as $seed) {
        expect(formation(Amka::fake(seed: $seed, now: $birth)->value(), $birth))->toBeTrue();
    }
});

it('refuses unsupported and future AMKA dates consistently before drawing', function (): void {
    $clock = new DateTimeImmutable('2026-06-15');
    foreach ([
        [new DateTimeImmutable('1899-12-31'), $clock],
        [new DateTimeImmutable('2100-01-01'), new DateTimeImmutable('2150-01-01')],
        [new DateTimeImmutable('2026-06-16'), $clock],
        [null, new DateTimeImmutable('1899-12-31')],
    ] as [$birth, $now]) {
        $messages = [];
        foreach ([0, 1, 42, -1] as $seed) {
            try {
                Amka::fake($birth, $seed, $now);
                $messages[] = 'not refused';
            } catch (InvalidArgumentException $e) {
                $messages[] = $e->getMessage();
            }
        }
        expect(array_unique($messages))->toHaveCount(1)->and($messages[0])->not->toBe('not refused');
        mt_srand(77);
        $next = mt_rand();
        mt_srand(77);
        try {
            expect(static fn () => Amka::fake(birthDate: $birth, now: $now))->toThrow(InvalidArgumentException::class)
                ->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('keeps AMKA seeds isolated and equivalent over uint32 normalization', function (): void {
    $birth = new DateTimeImmutable('2000-02-29');
    $clock = new DateTimeImmutable('2026-06-15');
    foreach ([[-1, 4294967295], [0, 4294967296], [42, 4294967338]] as [$a, $b]) {
        expect(Amka::fake($birth, $a, $clock)->value())->toBe(Amka::fake($birth, $b, $clock)->value());
    }
    mt_srand(73);
    $next = mt_rand();
    mt_srand(73);
    try {
        Amka::fake($birth, 42, $clock);
        expect(mt_rand())->toBe($next);
    } finally {
        mt_srand();
    }
});

it('refuses unsupported AMKA selectors and wrong strict types', function (): void {
    expect(static fn () => Amka::fake(sex: 'female'))->toThrow(Error::class)
        ->and(static fn () => Amka::fake(birthDate: '2000-01-01'))->toThrow(TypeError::class)
        ->and(static fn () => Amka::fake(seed: '42'))->toThrow(TypeError::class)
        ->and(static fn () => Amka::fake(now: '2026-06-15'))->toThrow(TypeError::class);
});

it('reaches both ends of the positive AMKA counter interval for the supplied date', function (): void {
    $birth = new DateTimeImmutable('2000-01-01');
    // The first Mulberry32 draws fall below 1/9999 and above 9998/9999.
    // The eleven-digit synthetic values include the independent Luhn controls.
    expect(Amka::fake(birthDate: $birth, seed: 879806)->value())->toBe('01010000014')
        ->and(Amka::fake(birthDate: $birth, seed: 226882)->value())->toBe('01010099990');
});
