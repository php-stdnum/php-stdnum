<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\BG\Egn;
use Stdnum\BG\EgnFormat;
use Stdnum\Contract\Fakeable;

/*
 * Spec-first: GRAO, ordinance RD-02-20-9, art.104(2)-(3), DV15/2025.
 * https://www.grao.bg/normact/NaredbaFunkcESGR.pdf
 * Synthetic controls are fixed dot products; no production constant/helper is read.
 */
function egnFakerSpecRemainder(string $value): int
{
    return (2 * (int) $value[0] + 4 * (int) $value[1] + 8 * (int) $value[2]
        + 5 * (int) $value[3] + 10 * (int) $value[4] + 9 * (int) $value[5]
        + 7 * (int) $value[6] + 3 * (int) $value[7] + 6 * (int) $value[8]) % 11;
}

function egnFakerSpecDate(string $value): string
{
    $encoded = (int) substr($value, 2, 2);
    [$century, $month] = $encoded >= 41 ? [2000, $encoded - 40] : ($encoded >= 21 ? [1800, $encoded - 20] : [1900, $encoded]);

    return sprintf('%04d-%02d-%s', $century + (int) substr($value, 0, 2), $month, substr($value, 4, 2));
}

function egnFakerSpecValid(string $value): bool
{
    if (preg_match('/^\d{10}$/D', $value) !== 1) {
        return false;
    }
    $date = egnFakerSpecDate($value);
    $remainder = egnFakerSpecRemainder($value);

    return checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
        && (int) $value[9] === ($remainder === 10 ? 0 : $remainder);
}

it('anchors EGN source arithmetic and exceptional remainder ten', function (string $value, string $date, int $remainder): void {
    expect(egnFakerSpecRemainder($value))->toBe($remainder)
        ->and(egnFakerSpecValid($value))->toBeTrue()
        ->and(egnFakerSpecDate($value))->toBe($date)
        ->and(Egn::check($value, new DateTimeImmutable('2150-01-01')))->toBeNull()
        ->and(egnFakerSpecValid(substr($value, 0, 9).(((int) $value[9] + 1) % 10)))->toBeFalse();
})->with([
    ['0021010008', '1800-01-01', 8],
    ['9912319992', '1999-12-31', 2],
    ['0042290000', '2000-02-29', 0],
    ['0042290090', '2000-02-29', 10],
    ['0001010003', '1900-01-01', 3],
]);

it('generates 2000 independent EGN formations with every century and residue', function (): void {
    expect(is_subclass_of(Egn::class, Fakeable::class))->toBeTrue();
    $now = new DateTimeImmutable('2150-06-15');
    $failures = [];
    $centuries = $residues = [];
    foreach (range(0, 1999) as $seed) {
        $sex = $seed % 2 === 0 ? 'male' : 'female';
        $value = Egn::fake(sex: $sex, seed: $seed, now: $now)->value();
        $date = egnFakerSpecDate($value);
        $centuries[substr($date, 0, 2)] = true;
        $residues[egnFakerSpecRemainder($value)] = true;
        if (! egnFakerSpecValid($value) || $date < '1800-01-01' || $date > '2099-12-31'
            || ((int) $value[8]) % 2 !== ($sex === 'male' ? 0 : 1)
            || Egn::check($value, $now) !== null
            || Egn::fake(sex: $sex, seed: $seed, now: $now)->value() !== $value) {
            $failures[] = $seed;
        }
    }
    ksort($centuries);
    ksort($residues);
    expect($failures)->toBe([])->and(array_keys($centuries))->toBe([18, 19, 20])
        ->and(array_keys($residues))->toBe(range(0, 10));
});

it('honours EGN explicit dates at all month-offset seams', function (string $iso, string $month): void {
    $now = new DateTimeImmutable('2099-12-31');
    foreach (['male', 'female'] as $sex) {
        $value = Egn::fake(birthDate: new DateTimeImmutable($iso.' 00:01:00', new DateTimeZone('Pacific/Kiritimati')), sex: $sex, seed: 42, now: $now);
        expect(egnFakerSpecDate($value->value()))->toBe($iso)
            ->and(substr($value->value(), 2, 2))->toBe($month)
            ->and(egnFakerSpecValid($value->value()))->toBeTrue()
            ->and(Egn::parse($value->format(EgnFormat::Separated), $now)->value())->toBe($value->value());
    }
})->with([
    ['1800-01-01', '21'], ['1899-12-31', '32'], ['1900-01-01', '01'],
    ['1900-03-01', '03'], ['1999-12-31', '12'], ['2000-01-01', '41'],
    ['2000-02-29', '42'], ['2099-12-31', '52'],
]);

it('reaches EGN serial endpoints including 000 and 999', function (): void {
    foreach ([781 => 0, 43 => 998] as $seed => $maleCounter) {
        foreach (['male' => $maleCounter, 'female' => $maleCounter + 1] as $sex => $counter) {
            $value = Egn::fake(birthDate: new DateTimeImmutable('2000-02-29'), sex: $sex, seed: $seed, now: new DateTimeImmutable('2026-06-15'))->value();
            expect((int) substr($value, 6, 3))->toBe($counter)->and(egnFakerSpecValid($value))->toBeTrue();
        }
    }
});

it('clips EGN draws to the nonfuture calendar domain', function (): void {
    foreach (['1800-01-01', '1850-06-15', '2024-02-29', '9999-12-31'] as $iso) {
        foreach (range(0, 31) as $seed) {
            $value = Egn::fake(seed: $seed, now: new DateTimeImmutable($iso))->value();
            expect(egnFakerSpecDate($value) <= $iso)->toBeTrue()->and(egnFakerSpecValid($value))->toBeTrue();
            if ($iso === '1800-01-01') {
                expect(egnFakerSpecDate($value))->toBe($iso);
            }
        }
    }
});

it('refuses impossible EGN requests before consuming global randomness', function (array $options): void {
    mt_srand(9802);
    $expected = mt_rand();
    mt_srand(9802);
    expect(fn () => Egn::fake(...$options))->toThrow(InvalidArgumentException::class);
    expect(mt_rand())->toBe($expected);
})->with([
    [['sex' => 'Female']], [['sex' => '']], [['sex' => 'unknown']],
    [['now' => new DateTimeImmutable('1799-12-31')]],
    [['birthDate' => new DateTimeImmutable('1799-12-31')]],
    [['birthDate' => new DateTimeImmutable('2100-01-01'), 'now' => new DateTimeImmutable('2150-01-01')]],
    [['birthDate' => new DateTimeImmutable('2026-06-16'), 'now' => new DateTimeImmutable('2026-06-15')]],
    [['now' => new DateTimeImmutable('+10000-01-01')]],
]);

it('keeps EGN seeded draws isolated and its arguments strict', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    mt_srand(12345);
    $expected = mt_rand();
    mt_srand(12345);
    $value = Egn::fake(seed: 42, now: $now)->value();
    expect(mt_rand())->toBe($expected)
        ->and(Egn::fake(seed: 4294967338, now: $now)->value())->toBe($value)
        ->and(Egn::fake(seed: -4294967254, now: $now)->value())->toBe($value)
        ->and(fn () => Egn::fake(sex: true))->toThrow(\TypeError::class)
        ->and(fn () => Egn::fake(region: 1))->toThrow(\Error::class);
});

it('uses the first seeded draw for sex when only the EGN birth date is supplied', function (): void {
    $date = new DateTimeImmutable('2000-02-29');
    // Mulberry32 starts with 0.448 and 0.627. GRAO assigns even counters
    // to men and odd counters to women.
    expect((int) Egn::fake(birthDate: $date, seed: 14)->value()[8] % 2)->toBe(0)
        ->and((int) Egn::fake(birthDate: $date, seed: 1)->value()[8] % 2)->toBe(1);
});
