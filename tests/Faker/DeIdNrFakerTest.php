<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\DE\IdNr;
use Throwable;
use TypeError;

/* Synthetic vectors precede generation. Formation: ELSTER, 02.09.2026,
 * §2.2 pp6–8, including the named IdNr, multiplicities and control arithmetic:
 * https://download.elster.de/download/schnittstellen/Pruefung_der_Steuer_und_Steueridentifikatsnummer.pdf
 * Generate the ordinary double-repeat subset only; no reserved test catalogue. */
function deIdNrFakerSpecControl(string $body): int
{
    $state = 10;
    foreach (str_split($body) as $digit) {
        $state = 2 * (1 + (($state + (int) $digit + 9) % 10)) % 11;
    }

    return (11 - $state) % 10;
}

function deIdNrFakerHasFormation(string $value): bool
{
    if (preg_match('/^[1-9][0-9]{10}$/D', $value) !== 1) {
        return false;
    }
    $counts = array_fill(0, 10, 0);
    foreach (str_split(substr($value, 0, 10)) as $digit) {
        $counts[(int) $digit]++;
    }
    sort($counts);

    return $counts === [0, 1, 1, 1, 1, 1, 1, 1, 1, 2]
        && (int) $value[10] === deIdNrFakerSpecControl(substr($value, 0, 10));
}

it('pins independently computed synthetic ordinary German IdNr controls', function (string $body, int $control): void {
    expect(deIdNrFakerSpecControl($body))->toBe($control)
        ->and(deIdNrFakerHasFormation($body.$control))->toBeTrue()
        ->and(IdNr::parse($body.$control)->value())->toBe($body.$control);
})->with([['1123456789', 0], ['1023456781', 4], ['9890123456', 1]]);

it('exposes seed and ignored clock only for ordinary German IdNr generation', function (): void {
    expect(is_subclass_of(IdNr::class, Fakeable::class))->toBeTrue();
    expect(array_map(static fn ($p): string => $p->getName(), (new ReflectionMethod(IdNr::class, 'fake'))->getParameters()))->toBe(['seed', 'now']);
    expect(deIdNrFakerHasFormation(IdNr::fake()->value()))->toBeTrue();
});

it('checks German multiplicities and independent ISO arithmetic across 2000 seeds', function (): void {
    $errors = $missing = $doubled = $leading = $controls = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $v = IdNr::fake(seed: $seed)->value();
            if (! deIdNrFakerHasFormation($v) || IdNr::fake(seed: $seed)->value() !== $v || IdNr::parse($v)->value() !== $v) {
                $errors[] = $seed;
            }
            $counts = array_count_values(str_split(substr($v, 0, 10)));
            foreach (range(0, 9) as $digit) {
                if (! isset($counts[$digit])) {
                    $missing[$digit] = true;
                } elseif ($counts[$digit] === 2) {
                    $doubled[$digit] = true;
                }
            }
            $leading[$v[0]] = true;
            $controls[$v[10]] = true;
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class];
        }
    }
    expect($errors)->toBe([])->and($missing)->toHaveCount(10)->and($doubled)->toHaveCount(10)
        ->and($leading)->toHaveCount(9)->and($controls)->toHaveCount(10);
});

it('keeps the broader German triple-repeat parser domain outside generation', function (): void {
    // Synthetic nonconsecutive triple; independently compute rather than copy an issuer specimen.
    $body = '1213145678';
    $v = $body.deIdNrFakerSpecControl($body);
    expect(IdNr::isValid($v))->toBeTrue()->and(deIdNrFakerHasFormation($v))->toBeFalse();
    $run = '1112345678';
    expect(IdNr::isValid($run.deIdNrFakerSpecControl($run)))->toBeFalse();
});

it('keeps German extreme seeds, ignored clocks and the global RNG stable', function (int $seed): void {
    mt_srand(159);
    $expected = mt_rand();
    mt_srand(159);
    $v = IdNr::fake($seed, new DateTimeImmutable('-10000-01-01'))->value();
    expect(IdNr::fake(seed: $seed, now: new DateTimeImmutable('+10000-01-01'))->value())->toBe($v)
        ->and(IdNr::fake(seed: $seed & 0xFFFFFFFF)->value())->toBe($v)
        ->and(mt_rand())->toBe($expected);
})->with([0, 42, -1, -4294967296, 4294967296, PHP_INT_MIN, PHP_INT_MAX]);

it('keeps German IdNr strict types and unsupported test modes explicit', function (): void {
    expect(fn () => IdNr::fake(seed: '42'))->toThrow(TypeError::class)
        ->and(fn () => IdNr::fake(now: '2026-01-01'))->toThrow(TypeError::class)
        ->and(fn () => IdNr::fake(reserved: true))->toThrow(Error::class)
        ->and(fn () => IdNr::fake(repetitions: 3))->toThrow(Error::class)
        ->and(fn () => IdNr::fake(birthDate: new DateTimeImmutable('2000-01-01')))->toThrow(Error::class);
});

it('preserves the last portable shuffle and repairs one or two leading zeros', function (): void {
    expect(IdNr::fake(seed: 7)->value())->toBe('81462935716')
        ->and(IdNr::fake(seed: 30)->value())->toBe('70762539147')
        ->and(IdNr::fake(seed: 0)->value())->toBe('50096784139');
});
