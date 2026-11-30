<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Stdnum\Contract\Fakeable;
use Stdnum\RO\Nif;
use Stdnum\RO\NifFormat;
use Throwable;

/* ANAF's current D112 explicitly attaches validateCNP to the13-digit 'CNP / NIF'
 * field cnp_asig. Leading9 is included. D300's named isCnpNif leading9 branch
 * independently repeats the same checksum. This is NIF evidence, not a rule
 * borrowed merely because the neighbouring CNP uses the same arithmetic.
 * https://static.anaf.ro/static/10/Anaf/Declaratii_R/AplicatiiDec/D112_XML_2026_0726_070926.pdf
 * https://www.oecd.org/content/dam/oecd/en/topics/policy-issue-focus/aeoi/romania-tin.pdf
 * Constructed vectors precede the generator; no personal existence service used. */
function roNifFakerSpecRemainder(string $body): int
{
    return (2 * (int) $body[0] + 7 * (int) $body[1] + 9 * (int) $body[2]
        + (int) $body[3] + 4 * (int) $body[4] + 6 * (int) $body[5]
        + 3 * (int) $body[6] + 5 * (int) $body[7] + 8 * (int) $body[8]
        + 2 * (int) $body[9] + 7 * (int) $body[10] + 9 * (int) $body[11]) % 11;
}

it('pins synthetic NIF equations independently of the format only parser', function (string $body, int $remainder, int $check): void {
    expect(roNifFakerSpecRemainder($body))->toBe($remainder)
        ->and($check)->toBe($remainder === 10 ? 1 : $remainder)
        ->and(Nif::parse($body.$check)->value())->toBe($body.$check);
})->with([
    ['900000000000', 7, 7], ['900012345678', 5, 5], ['900099999999', 7, 7],
    ['900000000005', 8, 8], ['900000000004', 10, 1], ['900000000009', 0, 0],
]);

it('distinguishes the two authority specimens without changing parser acceptance', function (): void {
    // The sheet's certificate and its structure-table example disagree under
    // the deployed ANAF equation. Both remain accepted by the broad parser.
    expect(roNifFakerSpecRemainder('900012345678'))->toBe(5)
        ->and(Nif::isValid('9000123456785'))->toBeTrue()
        ->and(Nif::isValid('9000123456789'))->toBeTrue();
});

it('generates 2000 NIF formations conforming to the deployed issuer equation', function (): void {
    expect(is_subclass_of(Nif::class, Fakeable::class))->toBeTrue();
    $errors = $residues = $digits = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $n = Nif::fake(seed: $seed);
            $v = $n->value();
            $r = roNifFakerSpecRemainder(substr($v, 0, 12));
            $residues[$r] = true;
            $digits[$v[4]] = true;
            if (preg_match('/^9000[0-9]{9}$/D', $v) !== 1 || (int) $v[12] !== ($r === 10 ? 1 : $r)
                || Nif::fake(seed: $seed)->value() !== $v
                || Nif::parse($n->format(NifFormat::Separated))->value() !== $v) {
                $errors[] = $seed;
            }
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class];
        }
    }
    ksort($residues);
    expect($errors)->toBe([])->and(array_keys($residues))->toBe(range(0, 10))
        ->and($digits)->toHaveCount(10);
});

it('keeps NIF seeds positional normalized isolated and independent of clocks', function (int $seed): void {
    mt_srand(818);
    $next = mt_rand();
    mt_srand(818);
    $v = Nif::fake($seed, new DateTimeImmutable('-10000-01-01'))->value();
    expect(Nif::fake(seed: $seed, now: new DateTimeImmutable('+10000-01-01'))->value())->toBe($v)
        ->and(Nif::fake(seed: $seed & 0xFFFFFFFF)->value())->toBe($v)
        ->and(mt_rand())->toBe($next);
})->with([0, 42, -1, -4294967296, 4294967296, PHP_INT_MIN, PHP_INT_MAX]);

it('keeps NIF options strict and offers no fictitious date or sex semantics', function (): void {
    expect(Nif::fake()->value())->toMatch('/^9000[0-9]{9}$/D')
        ->and(fn () => Nif::fake(seed: '42'))->toThrow(\TypeError::class)
        ->and(fn () => Nif::fake(now: '2026-01-01'))->toThrow(\TypeError::class)
        ->and(fn () => Nif::fake(birthDate: new DateTimeImmutable('2000-01-01')))->toThrow(\Error::class)
        ->and(fn () => Nif::fake(sex: 'male'))->toThrow(\Error::class)
        ->and(fn () => Nif::fake(reserved: true))->toThrow(\Error::class);
});
