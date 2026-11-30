<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use Stdnum\Contract\Fakeable;
use Stdnum\EU\Vat as EuVat;
use Stdnum\SK\Vat;
use Stdnum\SK\VatFormat;
use TypeError;

/*
 * Source-first: BMF UID-Konstruktionsregeln, November2020, p29, SK.
 * Introduction: the respective Member State approved publication under bilateral
 * agreements. Thus issuer-approved historical construction, distinct from the
 * current issuer's syntax-only validation policy. C1=1..9,C3=2,3,4,7,8,9;
 * whole ten-digit number divisible11. No rule is added to the validator.
 * https://www.bmf.gv.at/dam/jcr:d6794f8f-d321-43df-9840-1a841f9bf5dc/BMF_UID_Konstruktionsregeln_Stand_November%202020.pdf
 */
function skFakerSpecRemainder(string $value): int
{
    $remainder = 0;
    foreach (str_split($value) as $digit) {
        $remainder = ($remainder * 10 + (int) $digit) % 11;
    }

    return $remainder;
}

function skFakerSpecFormation(string $value): bool
{
    return preg_match('/^[1-9][0-9][234789][0-9]{7}$/D', $value) === 1
        && skFakerSpecRemainder($value) === 0;
}

it('anchors Slovak issuer-approved historical construction using synthetic arithmetic', function (): void {
    foreach (['1020000003', '9999999999', '1222222221'] as $value) {
        expect(skFakerSpecFormation($value))->toBeTrue()->and(Vat::check($value))->toBeNull();
    }
    // A decimal control cannot represent residue10; it is excluded by construction.
    expect(skFakerSpecRemainder('1020000070'))->toBe(1);
    // Current validation deliberately has no checksum or historical positional gate.
    expect(Vat::check('0000000000'))->toBeNull()->and(Vat::check('2004567890'))->toBeNull();
});

it('declares Slovak historical-compatible construction without changing syntax acceptance', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue()
        ->and(array_map(static fn ($p): string => $p->getName(), (new \ReflectionMethod(Vat::class, 'fake'))->getParameters()))->toBe(['seed', 'now'])
        ->and(skFakerSpecFormation((string) Vat::fake()))->toBeTrue()
        ->and(Vat::fake(42)->value())->toBe(Vat::fake(seed: 42)->value());
});

it('independently verifies 2000 Slovak seeds and national EU round trips', function (): void {
    $failures = $thirdDigits = $checks = $residues = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $number = Vat::fake(seed: $seed);
            $value = $number->value();
            $thirdDigits[$value[2]] = true;
            $checks[$value[9]] = true;
            $residues[skFakerSpecRemainder(substr($value, 0, 9).'0')] = true;
            if (! skFakerSpecFormation($value)
                || Vat::fake(seed: $seed)->value() !== $value
                || Vat::parse($value)->value() !== $value
                || Vat::fromNationalNumber($value)->value() !== $value
                || Vat::parse($number->format(VatFormat::Separated))->value() !== $value
                || EuVat::parse('SK'.$value)->value() !== 'SK'.$value
                || $number->compact() !== $value || $number->jsonSerialize() !== $value || (string) $number !== $value
                || $number->existenceCountryCode() !== 'SK' || $number->existenceNationalNumber() !== $value) {
                $failures[] = $seed;
            }
        } catch (\Throwable $error) {
            $failures[] = [$seed, $error::class];
        }
    }
    $thirds = array_keys($thirdDigits);
    sort($thirds);
    expect($failures)->toBe([])->and($thirds)->toBe([2, 3, 4, 7, 8, 9])
        ->and($checks)->toHaveCount(10)->and($residues)->toHaveCount(10)
        ->and($residues)->not->toHaveKey(1);
});

it('ignores historical and extreme Slovak reference clocks without simulating issuance', function (): void {
    $base = new DateTimeImmutable('2026-06-15');
    foreach ([PHP_INT_MIN, -1, 0, 42, PHP_INT_MAX] as $seed) {
        $value = Vat::fake(seed: $seed)->value();
        foreach ([new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('2020-11-02'), new DateTimeImmutable('2025-01-01'), $base->setDate(10000, 1, 1), $base->setDate(PHP_INT_MIN, 1, 1)] as $clock) {
            expect(Vat::fake(seed: $seed, now: $clock)->value())->toBe($value);
        }
    }
});

it('refuses unsupported Slovak generation selectors and strict argument types before draws', function (): void {
    foreach ([
        [static fn () => Vat::fake(birthDate: new DateTimeImmutable('2000-01-01')), Error::class],
        [static fn () => Vat::fake(sex: 'male'), Error::class],
        [static fn () => Vat::fake(historical: false), Error::class],
        [static fn () => Vat::fake(reserved: true), Error::class],
        [static fn () => Vat::fake(seed: '42'), TypeError::class],
        [static fn () => Vat::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $error]) {
        mt_srand(765);
        $next = mt_rand();
        mt_srand(765);
        try {
            expect($call)->toThrow($error)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('isolates Slovak RNG and preserves equivalent uint32 seeds', function (): void {
    mt_srand(987);
    $next = mt_rand();
    mt_srand(987);
    try {
        $value = Vat::fake(seed: 42)->value();
        expect(mt_rand())->toBe($next)->and(Vat::fake(seed: 4_294_967_338)->value())->toBe($value)
            ->and(Vat::fake(seed: -1)->value())->toBe(Vat::fake(seed: 4_294_967_295)->value());
    } finally {
        mt_srand();
    }
});

it('preserves the seeded Slovak prefix, serial draw and decimal completion', function (): void {
    foreach ([0 => '3031462049', 1 => '6079810594', 4 => '9330818431', 5 => '7736231701', 7 => '1096990246'] as $seed => $expected) {
        expect(Vat::fake(seed: $seed)->value())->toBe($expected);
    }
});
