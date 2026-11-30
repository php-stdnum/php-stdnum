<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use ReflectionMethod;
use Stdnum\BG\Vat;
use Stdnum\Contract\Fakeable;
use Stdnum\EU\Vat as EuVat;
use Throwable;
use TypeError;

/* Synthetic equations/vectors authored before generation from Registry Agency
 * BULSTAT, “Структура на ЕИК и алгоритъм за изчисляване на контролните числа”:
 * https://web.archive.org/web/20160111055052/http://bulstat.registryagency.bg/Fr-about2.html
 * VAT attachment: ППЗДДС additional provisions §1(1)(1)(a), (4).
 * No output was submitted to a register. */
function bgVatFakerSpec(string $body): array
{
    $d = array_map(intval(...), str_split($body));
    $first = ($d[0] + 2 * $d[1] + 3 * $d[2] + 4 * $d[3] + 5 * $d[4] + 6 * $d[5] + 7 * $d[6] + 8 * $d[7]) % 11;
    $second = (3 * $d[0] + 4 * $d[1] + 5 * $d[2] + 6 * $d[3] + 7 * $d[4] + 8 * $d[5] + 9 * $d[6] + 10 * $d[7]) % 11;

    return [$first < 10 ? $first : ($second < 10 ? $second : 0), $first, $second];
}

it('pins synthetic Bulgarian EIK controls independently before generation', function (string $body, int $control): void {
    expect(bgVatFakerSpec($body)[0])->toBe($control)
        ->and(Vat::parse($body.$control)->value())->toBe($body.$control)
        ->and(EuVat::parse('BG'.$body.$control)->existenceNationalNumber())->toBe($body.$control);
})->with([['00000000', 0], ['99999999', 5], ['00000004', 7], ['00000281', 0]]);

it('exposes only optional seed and clock for the Bulgarian nine digit EIK subset', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue();
    expect(array_map(static fn ($p): string => $p->getName(), (new ReflectionMethod(Vat::class, 'fake'))->getParameters()))->toBe(['seed', 'now']);
    expect(Vat::fake()->value())->toMatch('/^[0-9]{9}$/D');
});

it('checks both Bulgarian passes and every control across 2000 reproducible seeds', function (): void {
    $errors = $paths = $controls = $leading = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $number = Vat::fake(seed: $seed);
            $v = $number->value();
            [$check, $a, $b] = bgVatFakerSpec(substr($v, 0, 8));
            $paths[$a < 10 ? 'first' : ($b < 10 ? 'second' : 'double10')] = true;
            $controls[$check] = true;
            $leading[$v[0]] = true;
            if (strlen($v) !== 9 || ! ctype_digit($v) || (int) $v[8] !== $check
                || Vat::fake(seed: $seed)->value() !== $v
                || Vat::fromNationalNumber($v)->value() !== $v
                || Vat::parse('BG'.$v)->value() !== $v
                || EuVat::parse('BG'.$v)->existenceNationalNumber() !== $v) {
                $errors[] = $seed;
            }
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class];
        }
    }
    expect($errors)->toBe([])->and($paths)->toHaveCount(3)->and($controls)->toHaveCount(10)->and($leading)->toHaveCount(10);
});

it('preserves Bulgarian extreme seeds, positional calls, ignored clocks and the global RNG', function (int $seed): void {
    mt_srand(159);
    $expected = mt_rand();
    mt_srand(159);
    $v = Vat::fake($seed, new DateTimeImmutable('-10000-01-01'))->value();
    expect(Vat::fake(seed: $seed, now: new DateTimeImmutable('+10000-01-01'))->value())->toBe($v)
        ->and(Vat::fake(seed: $seed & 0xFFFFFFFF)->value())->toBe($v)
        ->and(mt_rand())->toBe($expected);
})->with([0, 42, -1, -4294967296, 4294967296, PHP_INT_MIN, PHP_INT_MAX]);

it('keeps Bulgarian strict types and unsupported selectors explicit', function (): void {
    expect(fn () => Vat::fake(seed: '42'))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(now: '2026-01-01'))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(birthDate: new DateTimeImmutable('2000-01-01')))->toThrow(Error::class)
        ->and(fn () => Vat::fake(egn: true))->toThrow(Error::class)
        ->and(fn () => Vat::fake(reserved: true))->toThrow(Error::class);
});
