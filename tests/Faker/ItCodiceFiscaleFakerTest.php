<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Contract\Fakeable;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\CodiceFiscale\Enum\CodiceFiscaleFormat;
use Throwable;

/* D.M.23 December1976 n13813 arts2–7, Ministry of Finance, in force13Jan1977;
 * current MEF article versions, not an oracle implementation. T4 gives H501ROMA.
 * https://def.finanze.it/DocTribFrontend/getAttoNormativoDetail.do?ACTION=getArticolo&id={8D93A450-E5FE-47FC-A6F0-F938769051BF}&codiceOrdinamento=200000700000000&articolo=Articolo%207
 * Synthetic artificial names have exactly3 consonants, e.g.BACADA→BCD and
 * FAGAHI→FGH. No issued identity or reserved identifier is assumed. */
function cfFakerSpecControl(string $body): string
{
    $odd = [
        'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9, 'F' => 13, 'G' => 15,
        'H' => 17, 'I' => 19, 'J' => 21, 'K' => 2, 'L' => 4, 'M' => 18,
        'N' => 20, 'O' => 11, 'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12,
        'T' => 14, 'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23,
    ];
    $digits = [1, 0, 5, 7, 9, 13, 15, 17, 19, 21];
    $total = 0;
    foreach (str_split($body) as $i => $c) {
        $total += $i % 2 === 0
            ? (ctype_digit($c) ? $digits[(int) $c] : $odd[$c])
            : (ctype_digit($c) ? (int) $c : ord($c) - ord('A'));
    }

    return chr(ord('A') + $total % 26);
}

function cfFakerSpecDate(string $value): string
{
    $month = array_search($value[8], [1 => 'A', 'B', 'C', 'D', 'E', 'H', 'L', 'M', 'P', 'R', 'S', 'T'], true);
    $day = (int) substr($value, 9, 2);

    return sprintf('20%s-%02d-%02d', substr($value, 6, 2), $month, $day > 40 ? $day - 40 : $day);
}

it('pins independent synthetic codice fiscale controls and implicit artificial names', function (string $body, string $control): void {
    expect(cfFakerSpecControl($body))->toBe($control)
        ->and(CodiceFiscale::parse($body.$control, new DateTimeImmutable('2099-12-31'))->value())->toBe($body.$control);
})->with([
    ['BCDFGH00B69H501', 'G'], ['ZVTRSQ99T31H501', 'O'],
    ['BBBBBB00A01H501', 'Z'], ['BCDFGH00A01H501', 'G'],
]);

it('generates 2000 independent ordinary codice fiscale formations', function (): void {
    expect(is_subclass_of(CodiceFiscale::class, Fakeable::class))->toBeTrue();
    $errors = $controls = $months = $letters = [];
    $now = new DateTimeImmutable('2099-12-31');
    foreach (range(0, 1999) as $seed) {
        try {
            $sex = $seed % 2 === 0 ? 'male' : 'female';
            $n = CodiceFiscale::fake(sex: $sex, seed: $seed, now: $now);
            $v = $n->value();
            $date = cfFakerSpecDate($v);
            $controls[$v[15]] = true;
            $months[$v[8]] = true;
            foreach (str_split(substr($v, 0, 6)) as $letter) {
                $letters[$letter] = true;
            }
            // An independent forward projection of each artificial CVCVCV name:
            // every third character sequence is exactly its three consonants.
            foreach ([substr($v, 0, 3), substr($v, 3, 3)] as $code) {
                $name = $code[0].'A'.$code[1].'A'.$code[2].'A';
                if (preg_replace('/[AEIOU]/', '', $name) !== $code) {
                    $errors[] = [$seed, 'name'];
                }
            }
            if (preg_match('/^[BCDFGHLMNPQRSTVZ]{6}[0-9]{2}[ABCDEHLMPRST][0-9]{2}H501[A-Z]$/D', $v) !== 1
                || $v[15] !== cfFakerSpecControl(substr($v, 0, 15))
                || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
                || $n->getBirthDate()->format('Y-m-d') !== $date
                || $n->getSex()->value !== ($sex === 'male' ? 'M' : 'F')
                || $n->getPlaceOfBirthCode() !== 'H501' || $n->getPlaceOfBirth() !== 'ROMA'
                || CodiceFiscale::fake(sex: $sex, seed: $seed, now: $now)->value() !== $v
                || CodiceFiscale::parse($n->format(CodiceFiscaleFormat::Separated), $now)->value() !== $v) {
                $errors[] = $seed;
            }
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class];
        }
    }
    expect($errors)->toBe([])->and($controls)->toHaveCount(26)->and($months)->toHaveCount(12)
        ->and($letters)->toHaveCount(16);
});

it('preserves complete codice fiscale input dates and sex at every month and century seam', function (string $date): void {
    $birth = new DateTimeImmutable($date.' 00:01:00', new DateTimeZone('Pacific/Kiritimati'));
    $now = new DateTimeImmutable('2099-12-31');
    foreach (['male', 'female'] as $sex) {
        $n = CodiceFiscale::fake(birthDate: $birth, sex: $sex, seed: 42, now: $now);
        expect($n->getBirthDate()->format('Y-m-d'))->toBe($date)
            ->and(cfFakerSpecDate($n->value()))->toBe($date)
            ->and($n->getSex()->value)->toBe($sex === 'male' ? 'M' : 'F')
            ->and($n->centuryIsInferred)->toBeTrue()
            ->and(array_map(static fn (DateTimeImmutable $d): string => $d->format('Y-m-d'), $n->getBirthDateCandidates()))->toContain($date);
    }
})->with([
    '2000-01-01', '2000-02-29', '2000-03-31', '2000-04-30', '2000-05-31', '2000-06-30',
    '2000-07-31', '2000-08-31', '2000-09-30', '2000-10-31', '2000-11-30', '2000-12-31', '2099-12-31',
]);

it('clips codice fiscale draws to the nonfuture exact getter subset', function (): void {
    foreach (['2000-01-01', '2000-02-29', '2026-06-15', '9999-12-31'] as $clock) {
        $now = new DateTimeImmutable($clock);
        foreach (range(0, 31) as $seed) {
            $n = CodiceFiscale::fake(seed: $seed, now: $now);
            $date = $n->getBirthDate()->format('Y-m-d');
            expect($date >= '2000-01-01' && $date <= min($clock, '2099-12-31'))->toBeTrue();
            if ($clock === '2000-01-01') {
                expect($date)->toBe($clock);
            }
        }
    }
});

it('refuses an impossible codice fiscale request before drawing', function (array $options): void {
    mt_srand(787);
    $next = mt_rand();
    mt_srand(787);
    expect(fn () => CodiceFiscale::fake(...$options))->toThrow(InvalidArgumentException::class)
        ->and(mt_rand())->toBe($next);
})->with([
    [['sex' => 'Male']], [['sex' => '']],
    [['now' => new DateTimeImmutable('1999-12-31')]],
    [['birthDate' => new DateTimeImmutable('1999-12-31')]],
    [['birthDate' => new DateTimeImmutable('2100-01-01'), 'now' => new DateTimeImmutable('2150-01-01')]],
    [['birthDate' => new DateTimeImmutable('2026-06-16'), 'now' => new DateTimeImmutable('2026-06-15')]],
    [['now' => new DateTimeImmutable('+10000-01-01')]],
]);

it('keeps codice fiscale options strict positional and seeded draws isolated', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    expect(CodiceFiscale::fake()->value())->toHaveLength(16);
    foreach ([0, 42, -1, 4294967296, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(787);
        $next = mt_rand();
        mt_srand(787);
        $v = CodiceFiscale::fake(null, null, $seed, $now)->value();
        expect(CodiceFiscale::fake(seed: $seed, now: $now)->value())->toBe($v)
            ->and(CodiceFiscale::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($v)
            ->and(mt_rand())->toBe($next);
    }
    expect(fn () => CodiceFiscale::fake(seed: '42'))->toThrow(\TypeError::class)
        ->and(fn () => CodiceFiscale::fake(sex: 'M'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => CodiceFiscale::fake(surname: 'BACADA'))->toThrow(\Error::class)
        ->and(fn () => CodiceFiscale::fake(omocodia: 1))->toThrow(\Error::class)
        ->and(fn () => CodiceFiscale::fake(reserved: true))->toThrow(\Error::class);
});

it('preserves the seeded sex and artificial name draws for a supplied birth date', function (int $seed, string $body): void {
    // Portability and shared primitives Mulberry32 draws, then the independent ministerial control calculation above.
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $birth = new DateTimeImmutable('2020-01-01', new DateTimeZone('UTC'));
    expect(CodiceFiscale::fake(birthDate: $birth, seed: $seed, now: $now)->value())
        ->toBe($body.cfFakerSpecControl($body));
})->with([[0, 'BFDMNP20A01H501'], [1, 'BNZZGP20A41H501'], [14, 'LNHFLQ20A01H501']]);
