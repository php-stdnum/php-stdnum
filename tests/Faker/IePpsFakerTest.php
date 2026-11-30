<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\IePps;

use DateTimeImmutable;
use Error;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\IE\Pps;
use TypeError;

/*
 * Spec-first: DG TAXUD FS-TIN v7.00 (22 November 2024), Table 21, seven body
 * weights 8..2, blank C9=0, mod23 map 0=W and 1..22=A..V. Ireland's own OECD
 * submission identifies its personal TIN as the DSP-issued PPS number; Revenue's
 * 2013 LPT specification explicitly applies modulus23 to old and new PPS numbers.
 * DSP range-extension guidance retains all existing eight-character PPS numbers.
 * No Irish VAT rule is used as evidence. All vectors are synthetic.
 */
function control(string $body): string
{
    $sum = 0;
    foreach (str_split(strrev($body)) as $position => $digit) {
        $sum += (int) $digit * ($position + 2);
    }
    $residue = $sum % 23;

    return $residue === 0 ? 'W' : chr(64 + $residue);
}

function formation(string $value): bool
{
    return preg_match('/^[0-9]{7}[A-W]$/D', $value) === 1
        && $value[7] === control(substr($value, 0, 7));
}

it('pins PPS specific control mathematics with independently calculated synthetic vectors', function (string $body, string $check): void {
    expect(control($body))->toBe($check)
        ->and(formation($body.$check))->toBeTrue()
        ->and(Pps::parse($body.$check)->value())->toBe($body.$check)
        ->and(formation($body.($check === 'A' ? 'B' : 'A')))->toBeFalse();
})->with([
    ['0000000', 'W'], ['0000001', 'B'], ['1000000', 'H'],
    ['1234567', 'T'], ['9999999', 'P'],
]);

it('exposes only optional seed and now for the ordinary PPS subset', function (): void {
    expect(is_subclass_of(Pps::class, Fakeable::class))->toBeTrue();
    $parameters = (new ReflectionMethod(Pps::class, 'fake'))->getParameters();
    expect(array_map(static fn ($p): string => $p->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(formation((string) Pps::fake()))->toBeTrue();
});

it('checks ordinary PPS formation independently over 2000 seeds', function (): void {
    $failures = [];
    $letters = [];
    $leading = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        $value = Pps::fake(seed: $seed)->value();
        if (! formation($value) || $value !== Pps::fake(seed: $seed)->value()
            || Pps::check($value) !== null || Pps::parse($value)->value() !== $value
            || Pps::tryParse($value)?->value() !== $value) {
            $failures[] = $seed;
        }
        $letters[$value[7]] = true;
        $leading[$value[0]] = true;
    }
    $controls = array_keys($letters);
    sort($controls);
    $starts = array_keys($leading);
    sort($starts);
    expect($failures)->toBe([])->and($controls)->toBe(range('A', 'W'))
        ->and($starts)->toBe(range(0, 9));
});

it('keeps PPS clocks irrelevant and signed seeds equivalent', function (): void {
    $clock = new DateTimeImmutable('2026-06-15');
    foreach ([PHP_INT_MIN, -1, 0, 42, PHP_INT_MAX] as $seed) {
        $value = Pps::fake(seed: $seed)->value();
        expect(Pps::fake($seed, $clock)->value())->toBe($value);
        foreach ([new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('2012-12-31'), $clock->setDate(10000, 1, 1)] as $now) {
            expect(Pps::fake(seed: $seed, now: $now)->value())->toBe($value);
        }
    }
    foreach ([[-1, 4294967295], [0, 4294967296], [42, 4294967338]] as [$a, $b]) {
        expect(Pps::fake(seed: $a)->value())->toBe(Pps::fake(seed: $b)->value());
    }
});

it('rejects unsupported PPS selectors and wrong strict types before drawing', function (): void {
    foreach ([
        [static fn () => Pps::fake(suffix: 'A'), Error::class],
        [static fn () => Pps::fake(birthDate: new DateTimeImmutable('2000-01-01')), Error::class],
        [static fn () => Pps::fake(seed: '42'), TypeError::class],
        [static fn () => Pps::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $error]) {
        mt_srand(94);
        $next = mt_rand();
        mt_srand(94);
        try {
            expect($call)->toThrow($error)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('keeps seeded PPS generation isolated from global random state', function (): void {
    mt_srand(93);
    $next = mt_rand();
    mt_srand(93);
    try {
        Pps::fake(seed: 42);
        expect(mt_rand())->toBe($next);
    } finally {
        mt_srand();
    }
});
