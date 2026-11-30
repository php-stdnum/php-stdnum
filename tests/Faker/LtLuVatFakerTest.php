<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker\LtLu;

use DateTimeImmutable;
use Error;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\EU\Vat as EuVat;
use Stdnum\LT\Vat as LtVat;
use Stdnum\LU\Vat as LuVat;
use Throwable;
use TypeError;

/*
 * Authored before the generators from BMF's November 2020 UID construction
 * publication, p. 24 (LT Format 2) and p. 13 (LU). BMF is an official
 * cross-country publication, not either country's issuing authority (Authority and scope).
 * VMI order 178, current point 23, independently establishes LT's ten-digit
 * sequence + index 1 + check. No historical nine-digit generation is requested.
 * https://www.bmf.gv.at/dam/jcr:d6794f8f-d321-43df-9840-1a841f9bf5dc/BMF_UID_Konstruktionsregeln_Stand_November%202020.pdf
 * Expected checks use explicit spec weights, not production helpers/constants.
 * All controls are constructed, never copied from a registered holder.
 */

/** @return array<string, array{class-string, string}> */
function cases(): array
{
    return ['LT' => [LtVat::class, 'LT'], 'LU' => [LuVat::class, 'LU']];
}

/** @return array{int, int} First and second residues for LT's eleven-digit body. */
function ltResidues(string $body): array
{
    $digits = array_map('intval', str_split($body));
    $first = $digits[0] + 2 * $digits[1] + 3 * $digits[2] + 4 * $digits[3]
        + 5 * $digits[4] + 6 * $digits[5] + 7 * $digits[6] + 8 * $digits[7]
        + 9 * $digits[8] + $digits[9] + 2 * $digits[10];
    $second = 3 * $digits[0] + 4 * $digits[1] + 5 * $digits[2] + 6 * $digits[3]
        + 7 * $digits[4] + 8 * $digits[5] + 9 * $digits[6] + $digits[7]
        + 2 * $digits[8] + 3 * $digits[9] + 4 * $digits[10];

    return [$first % 11, $second % 11];
}

function control(string $country, string $body): string
{
    if ($country === 'LU') {
        return sprintf('%02d', (int) $body % 89);
    }
    [$first, $second] = ltResidues($body);

    return (string) ($first === 10 ? ($second === 10 ? 0 : $second) : $first);
}

function hasFormation(string $country, string $value): bool
{
    if ($country === 'LT') {
        return preg_match('/^[0-9]{10}1[0-9]$/D', $value) === 1
            && substr($value, -1) === control('LT', substr($value, 0, 11));
    }

    return preg_match('/^[0-9]{8}$/D', $value) === 1
        && substr($value, -2) === control('LU', substr($value, 0, 6));
}

it('anchors independent LT arithmetic at the first pass and both fallback boundaries', function (string $body, int $first, int $second, string $check): void {
    expect(ltResidues($body))->toBe([$first, $second])
        ->and(control('LT', $body))->toBe($check)
        ->and(hasFormation('LT', $body.$check))->toBeTrue()
        ->and(hasFormation('LT', $body.((int) $check + 1) % 10))->toBeFalse();
})->with([
    // Every digit before the fixed index is zero: 2*1 = 2, 4*1 = 4.
    'zero sequence' => ['00000000001', 2, 4, '2'],
    'first pass zero: 9+2=11' => ['00000000101', 0, 6, '0'],
    'first pass nine: 7+2=9' => ['00000000071', 9, 3, '9'],
    'fallback: 8+2=10, 24+4=28' => ['00000000081', 10, 6, '6'],
    'fallback zero: 18+1+2=21, 4+3+4=11' => ['00000000211', 10, 0, '0'],
    'both ten: 54+9+2=65, 12+27+4=43' => ['00000000691', 10, 10, '0'],
]);

it('anchors independent LU modulo-89 arithmetic and control width', function (string $body, string $check): void {
    expect(control('LU', $body))->toBe($check)
        ->and(hasFormation('LU', $body.$check))->toBeTrue()
        ->and(hasFormation('LU', $body.sprintf('%02d', ((int) $check + 1) % 100)))->toBeFalse();
})->with([
    'six zeroes' => ['000000', '00'],
    'one padded' => ['000001', '01'],
    'highest control' => ['000088', '88'],
    'first wrap' => ['000089', '00'],
    'double wrap' => ['000178', '00'],
    'maximum body: 999999=89*11235+84' => ['999999', '84'],
]);

it('rejects wrong widths and a wrong LT index independently of the checksum', function (): void {
    foreach (['00000000', '00000000012', '0000000000120', '000000000022'] as $value) {
        expect(hasFormation('LT', $value))->toBeFalse();
    }
    // This eleven-digit body has index 2 and a correct first-pass check 4.
    expect(control('LT', '00000000002'))->toBe('4')
        ->and(hasFormation('LT', '000000000024'))->toBeFalse();
    foreach (['0000000', '000000000', '000000', 'LU00000000', '00000089', '00000099'] as $value) {
        expect(hasFormation('LU', $value))->toBeFalse();
    }
});

it('exposes only optional seed and now for the LT and LU VAT fakers', function (string $class): void {
    expect(is_a($class, Fakeable::class, true))->toBeTrue();
    $method = new ReflectionMethod($class, 'fake');
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $method->getParameters()))->toBe(['seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect($class::check($class::fake()->value()))->toBeNull();
})->with(cases());

it('independently verifies formation and repeatability over 2000 seeds for LT and LU', function (string $class, string $country): void {
    $failures = [];
    $leading = [];
    $controls = [];
    $branches = [];
    $now = new DateTimeImmutable('2026-06-15');
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = $class::fake(seed: $seed, now: $now);
            $value = $number->value();
            if (! hasFormation($country, $value) || $value !== $class::fake(seed: $seed, now: $now)->value()
                || $class::check($value) !== null || $class::parse($value)->value() !== $value) {
                $failures[] = $seed;
            }
            $leading[(int) $value[0]] = true;
            $controls[(int) substr($value, $country === 'LT' ? -1 : -2)] = true;
            if ($country === 'LT') {
                [$first, $second] = ltResidues(substr($value, 0, 11));
                $branches[$first !== 10 ? 'first' : ($second === 10 ? 'second-ten' : 'second')] = true;
            }
        } catch (Throwable $e) {
            $failures[] = [$seed, $e::class];
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $seenLeading = array_keys($leading);
    sort($seenLeading);
    $seenControls = array_keys($controls);
    sort($seenControls);
    expect($failures)->toBe([])
        ->and($seenLeading)->toBe(range(0, 9))
        ->and($seenControls)->toBe($country === 'LT' ? range(0, 9) : range(0, 88));
    if ($country === 'LT') {
        $seenBranches = array_keys($branches);
        sort($seenBranches);
        expect($seenBranches)->toBe(['first', 'second', 'second-ten']);
    }
})->with(cases());

it('round-trips LT and LU generated values nationally and through EU VAT', function (string $class, string $country): void {
    foreach ([0, 1, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $value = $class::fake(seed: $seed)->value();
        $eu = EuVat::parse($country.$value);
        expect($eu->delegateType())->toBe($class)
            ->and($eu->value())->toBe($country.$value)
            ->and($eu->existenceNationalNumber())->toBe($value)
            ->and($class::fromNationalNumber($value)->value())->toBe($value)
            ->and($class::parse($country.$value)->value())->toBe($value);
    }
})->with(cases());

it('ignores historical clocks and preserves signed 32-bit seeds for LT and LU', function (string $class): void {
    $ordinary = new DateTimeImmutable('2026-06-15');
    $clocks = [new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('2000-02-29'), new DateTimeImmutable('2099-12-31'), $ordinary->setDate(10000, 1, 1)];
    foreach ([PHP_INT_MIN, -1, 0, 42, 4_294_967_295, PHP_INT_MAX] as $seed) {
        $value = $class::fake(seed: $seed)->value();
        foreach ($clocks as $clock) {
            expect($class::fake(seed: $seed, now: $clock)->value())->toBe($value);
        }
    }
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338]] as [$a, $b]) {
        expect($class::fake(seed: $a)->value())->toBe($class::fake(seed: $b)->value());
    }
})->with(cases());

it('refuses unsupported LT and LU options and wrong types before drawing', function (string $class): void {
    $calls = [
        [static fn () => $class::fake(length: 9), Error::class],
        [static fn () => $class::fake(body: '000000'), Error::class],
        [static fn () => $class::fake(historical: true), Error::class],
        [static fn () => $class::fake(seed: 'invalid'), TypeError::class],
        [static fn () => $class::fake(now: '2000-01-01'), TypeError::class],
    ];
    foreach ($calls as [$call, $exception]) {
        mt_srand(867);
        $next = mt_rand();
        mt_srand(867);
        try {
            expect($call)->toThrow($exception);
            expect(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
})->with(cases());
