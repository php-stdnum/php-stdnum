<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\SeVat;

use DateTimeImmutable;
use Error;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\EU\Vat as EuVat;
use Stdnum\GenericInvalidReason;
use Stdnum\SE\Vat;
use Stdnum\SE\VatFormat;
use Throwable;
use TypeError;

/*
 * Source-derived synthetics, authored before generation support.
 * Skatteverket's VAT guidance: SE + ten-digit organisation/person number +01.
 * Its organisationsnummer guidance: the third digit is at least2.
 * BMF's November2020 country table, p19, independently states the exact VAT
 * C10 formula over C1..C9. Its older01..94 suffix allowance is not used;
 * current Skatteverket fixes01. No registered holder supplied these controls.
 */

/** Independent positional digit-sum form, without the production Luhn helper. */
function coreSum(string $core): int
{
    $sum = 0;
    foreach (str_split($core) as $index => $character) {
        $product = (int) $character * ($index % 2 === 0 ? 2 : 1);
        $sum += intdiv($product, 10) + $product % 10;
    }

    return $sum;
}

function hasFormation(string $value): bool
{
    return preg_match('/^[0-9]{2}[2-9][0-9]{7}01$/D', $value) === 1
        && coreSum(substr($value, 0, 10)) % 10 === 0;
}

it('anchors every SE VAT control independently at the ninth payload digit', function (string $body, int $sum, string $control): void {
    expect(coreSum($body.'0'))->toBe($sum)
        ->and(coreSum($body.$control) % 10)->toBe(0)
        ->and(hasFormation($body.$control.'01'))->toBeTrue()
        ->and(Vat::check($body.$control.'01'))->toBeNull()
        ->and(hasFormation($body.(((int) $control + 1) % 10).'01'))->toBeFalse();
})->with([
    // Third digit2 contributes4. Ninth-position doubling contributes0,2,4,6,8,1,3,5,7,9.
    'control6' => ['002000000', 4, '6'],
    'control4' => ['002000001', 6, '4'],
    'control2' => ['002000002', 8, '2'],
    'control0' => ['002000003', 10, '0'],
    'control8' => ['002000004', 12, '8'],
    'control5' => ['002000005', 5, '5'],
    'control3' => ['002000006', 7, '3'],
    'control1' => ['002000007', 9, '1'],
    'control9' => ['002000008', 11, '9'],
    'control7' => ['002000009', 13, '7'],
    'nine nines: five doubled9s plus four9s' => ['999999999', 81, '9'],
]);

it('distinguishes the generated organisation shape from broader parser acceptance', function (): void {
    // Pure Luhn synthetics: the validator has no third-digit restriction.
    expect(Vat::check('000000000001'))->toBeNull()
        ->and(Vat::check('001000000801'))->toBeNull()
        ->and(hasFormation('000000000001'))->toBeFalse()
        ->and(hasFormation('001000000801'))->toBeFalse();
    foreach (['00200000601', '0020000000601', 'SE002000000601', '0020000006', '002000000602'] as $value) {
        expect(hasFormation($value))->toBeFalse();
    }
});

it('exposes the optional seed and ignored now SE VAT Faker contract', function (): void {
    expect(is_a(Vat::class, Fakeable::class, true))->toBeTrue();
    $method = new ReflectionMethod(Vat::class, 'fake');
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $method->getParameters()))->toBe(['seed', 'now']);
    foreach ($method->getParameters() as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(Vat::fake())->toBeInstanceOf(Vat::class);
});

it('independently checks 2000 SE VAT seeds at every control and allowed third digit', function (): void {
    $failures = [];
    $leading = [];
    $third = [];
    $controls = [];
    $now = new DateTimeImmutable('2026-06-15');
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $value = Vat::fake(seed: $seed, now: $now)->value();
            if (! hasFormation($value) || $value !== Vat::fake(seed: $seed, now: $now)->value()
                || Vat::check($value) !== null || Vat::parse($value)->value() !== $value) {
                $failures[] = $seed;
            }
            $leading[(int) $value[0]] = true;
            $third[(int) $value[2]] = true;
            $controls[(int) $value[9]] = true;
        } catch (Throwable $exception) {
            $failures[] = [$seed, $exception::class];
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $seenLeading = array_keys($leading);
    $seenThird = array_keys($third);
    $seenControls = array_keys($controls);
    sort($seenLeading);
    sort($seenThird);
    sort($seenControls);
    expect($failures)->toBe([])
        ->and($seenLeading)->toBe(range(0, 9))
        ->and($seenThird)->toBe(range(2, 9))
        ->and($seenControls)->toBe(range(0, 9));
});

it('keeps the SE VAT suffix outside Luhn and refuses every other suffix', function (): void {
    $value = Vat::fake(seed: 42)->value();
    // Appending01 preserves the doubling parity, but adds1 to a valid core.
    // Thus applying Luhn to all twelve digits must fail for every generated value.
    expect(coreSum(substr($value, 0, 10)) % 10)->toBe(0)
        ->and(coreSum($value) % 10)->toBe(1);
    $unexpected = [];
    for ($suffix = 0; $suffix < 100; $suffix++) {
        if ($suffix === 1) {
            continue;
        }
        $wrong = substr($value, 0, 10).sprintf('%02d', $suffix);
        if (Vat::check($wrong) !== GenericInvalidReason::InvalidFormat || hasFormation($wrong)) {
            $unexpected[] = $suffix;
        }
    }
    expect($unexpected)->toBe([]);
});

it('round-trips SE VAT national width, separators and the EU country prefix', function (): void {
    foreach ([0, 1, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $number = Vat::fake(seed: $seed);
        $value = $number->value();
        $eu = EuVat::parse('SE'.$value);
        expect(strlen($value))->toBe(12)
            ->and($eu->delegateType())->toBe(Vat::class)
            ->and($eu->value())->toBe('SE'.$value)
            ->and($eu->existenceNationalNumber())->toBe($value)
            ->and($number->existenceCountryCode())->toBe('SE')
            ->and(Vat::fromNationalNumber($value)->value())->toBe($value)
            ->and(Vat::parse('SE'.$value)->value())->toBe($value)
            ->and(Vat::parse('se '.$value)->value())->toBe($value)
            ->and(Vat::parse($number->format(VatFormat::Separated))->value())->toBe($value)
            ->and(Vat::tryParse('SESE'.$value))->toBeNull()
            ->and(EuVat::tryParse('SESE'.$value))->toBeNull();
    }
});

it('ignores SE VAT clocks and supports positional, signed and equivalent uint32 seeds', function (): void {
    $ordinary = new DateTimeImmutable('2026-06-15');
    $clocks = [new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('2000-02-29'), new DateTimeImmutable('2099-12-31'), $ordinary->setDate(10000, 1, 1)];
    foreach ([PHP_INT_MIN, -1, 0, 42, 4_294_967_295, PHP_INT_MAX] as $seed) {
        $value = Vat::fake(seed: $seed)->value();
        expect(Vat::fake($seed, $ordinary)->value())->toBe($value);
        foreach ($clocks as $clock) {
            expect(Vat::fake(seed: $seed, now: $clock)->value())->toBe($value);
        }
    }
    foreach ([[-1, 4_294_967_295], [0, 4_294_967_296], [42, 4_294_967_338]] as [$left, $right]) {
        expect(Vat::fake(seed: $left)->value())->toBe(Vat::fake(seed: $right)->value());
    }
});

it('rejects SE VAT unknown options and strict argument errors before drawing', function (): void {
    $calls = [
        [static fn () => Vat::fake(suffix: '02'), Error::class],
        [static fn () => Vat::fake(body: '002000000'), Error::class],
        [static fn () => Vat::fake(personal: true), Error::class],
        [static fn () => Vat::fake(seed: '42'), TypeError::class],
        [static fn () => Vat::fake(now: '2000-01-01'), TypeError::class],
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
});
