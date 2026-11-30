<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Stdnum\Contract\Fakeable;
use Stdnum\EU\Vat as EuVat;
use Stdnum\RO\Vat;
use Throwable;

/* ANAF D300 v12.0.2, 12 February 2026, field cif -> valid.isCUI:
 * https://static.anaf.ro/static/10/Anaf/Declaratii_R/AplicatiiDec/D300_v12.0.2_12022026.pdf
 * Independent synthetic controls: right-aligned key753217532; ×10 mod11;10→0.
 * These equations do not call the production check-digit implementation. */
function roVatFakerSpecRemainder(string $body): int
{
    $b = str_pad($body, 9, '0', STR_PAD_LEFT);

    return (10 * (7 * (int) $b[0] + 5 * (int) $b[1] + 3 * (int) $b[2]
        + 2 * (int) $b[3] + (int) $b[4] + 7 * (int) $b[5]
        + 5 * (int) $b[6] + 3 * (int) $b[7] + 2 * (int) $b[8])) % 11;
}

it('anchors independent CUI controls including raw remainder ten', function (string $body, int $remainder, int $check): void {
    expect(roVatFakerSpecRemainder($body))->toBe($remainder)
        ->and($check)->toBe($remainder === 10 ? 0 : $remainder)
        ->and(Vat::parse($body.$check)->value())->toBe($body.$check)
        ->and(EuVat::parse('RO'.$body.$check)->existenceNationalNumber())->toBe($body.$check);
})->with([
    ['1', 9, 9], ['1111111', 10, 0], ['1234567', 4, 4],
    ['999999999', 4, 4], ['234567890', 3, 3], ['100000000', 4, 4],
]);

it('generates 2000 independent CUI formations across every width and residue', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue();
    $errors = $widths = $residues = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $n = Vat::fake(seed: $seed);
            $v = $n->value();
            $r = roVatFakerSpecRemainder(substr($v, 0, -1));
            $widths[strlen($v)] = true;
            $residues[$r] = true;
            if (preg_match('/^[1-9][0-9]{1,9}$/D', $v) !== 1 || (int) substr($v, -1) !== ($r === 10 ? 0 : $r)
                || Vat::fake(seed: $seed)->value() !== $v
                || Vat::fromNationalNumber($v)->value() !== $v
                || Vat::parse('RO'.$v)->value() !== $v
                || EuVat::parse('RO'.$v)->existenceNationalNumber() !== $v) {
                $errors[] = $seed;
            }
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class];
        }
    }
    ksort($widths);
    ksort($residues);
    expect($errors)->toBe([])->and(array_keys($widths))->toBe(range(2, 10))
        ->and(array_keys($residues))->toBe(range(0, 10));
});

it('keeps CUI seeds isolated positional and independent of the ignored reference clock', function (int $seed): void {
    mt_srand(818);
    $next = mt_rand();
    mt_srand(818);
    $v = Vat::fake($seed, new DateTimeImmutable('-10000-01-01'))->value();
    expect(Vat::fake(seed: $seed, now: new DateTimeImmutable('+10000-01-01'))->value())->toBe($v)
        ->and(Vat::fake(seed: $seed & 0xFFFFFFFF)->value())->toBe($v)
        ->and(mt_rand())->toBe($next);
})->with([0, 42, -1, -4294967296, 4294967296, PHP_INT_MIN, PHP_INT_MAX]);

it('keeps CUI option types strict and does not offer personal branches', function (): void {
    expect(Vat::fake()->value())->toMatch('/^[1-9][0-9]{1,9}$/D')
        ->and(fn () => Vat::fake(seed: '42'))->toThrow(\TypeError::class)
        ->and(fn () => Vat::fake(now: '2026-01-01'))->toThrow(\TypeError::class)
        ->and(fn () => Vat::fake(cnp: true))->toThrow(\Error::class)
        ->and(fn () => Vat::fake(reserved: true))->toThrow(\Error::class);
});

it('preserves the portable seeded CUI formation including the first and subsequent digit ranges', function (): void {
    // Independent mulberry32 width and decimal draws followed by the D300 control.
    expect(Vat::fake(seed: 0)->value())->toBe('1219')
        ->and(Vat::fake(seed: 1)->value())->toBe('1599260')
        ->and(Vat::fake(seed: 42)->value())->toBe('5861524');
});
