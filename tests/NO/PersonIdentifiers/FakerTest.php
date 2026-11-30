<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NO\DNummer;
use Stdnum\NO\Fodselsnummer;
use Stdnum\NO\PersonalChecksumPolicy;
use Stdnum\Support\Random;
use Stdnum\Tests\NO\PersonIdentifiers\TestVectors;

it('constructs two thousand deterministic source-qualified Norwegian structural specimens without demographic promises', function (string $class, bool $dNumber): void {
    expect(class_exists($class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T00:00:00Z');
    foreach (range(0, 1999) as $seed) {
        $value = $class::fake(seed: $seed, now: $now)->value();
        expect(preg_match('/\A[0-9]{11}\z/', $value))->toBe(1)
            ->and(strlen($value))->toBe(11)
            ->and(checkdate((int) substr($value, 2, 2), (int) substr($value, 0, 2) - ($dNumber ? 40 : 0), 2000 + (int) substr($value, 4, 2)))->toBeTrue()
            ->and((TestVectors::sum1(substr($value, 0, 9)) + (int) $value[9]) % 11)->toBe(0)
            ->and((TestVectors::sum2(substr($value, 0, 10)) + (int) $value[10]) % 11)->toBe(0)
            ->and($class::parse($value)->compact())->toBe($value)
            ->and($class::check($value, checksumPolicy: PersonalChecksumPolicy::Legacy))->toBeNull()
            ->and($class::fake(seed: $seed, now: $now)->value())->toBe($value);

        // Four agreed draws; a finite cyclic candidate domain, independent
        // expanded arithmetic, and no production checksum/Faker helper.
        $rng = new Random($seed);
        $yy = $rng->nextInt(0, 99);
        $month = $rng->nextInt(1, 12);
        $lastDay = [31, $yy % 4 === 0 ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][$month - 1];
        $day = $rng->nextInt(1, $lastDay);
        $start = $rng->nextInt(0, 999);
        $expected = null;
        for ($offset = 0; $offset < 1000; $offset++) {
            $body = sprintf('%02d%02d%02d%03d', $day + ($dNumber ? 40 : 0), $month, $yy, ($start + $offset) % 1000);
            $k1 = (-TestVectors::sum1($body)) % 11;
            $k1 = ($k1 + 11) % 11;
            if ($k1 === 10) {
                continue;
            }
            $k2 = ((-TestVectors::sum2($body.$k1)) % 11 + 11) % 11;
            if ($k2 !== 10) {
                $expected = $body.$k1.$k2;
                break;
            }
        }
        expect($expected)->not->toBeNull()->and($value)->toBe($expected);
    }
})->with([[Fodselsnummer::class, false], [DNummer::class, true]]);

it('preserves Norwegian Faker named positional signed and normalized seed reconstruction', function (string $class): void {
    expect(class_exists($class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T00:00:00Z');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $expected = $class::fake(seed: $seed, now: $now)->value();
        expect($class::fake($seed, $now)->value())->toBe($expected)
            ->and($class::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($expected);
    }
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), (new ReflectionMethod($class, 'fake'))->getParameters()))->toBe(['seed', 'now']);
})->with([[Fodselsnummer::class], [DNummer::class]]);

it('ignores all supplied clocks and has no hidden temporal Norwegian validation seam', function (string $class): void {
    expect(class_exists($class))->toBeTrue();
    $expected = $class::fake(seed: 42)->value();
    foreach ([null, new DateTimeImmutable('1900-01-01Z'), new DateTimeImmutable('2031-12-31T23:59:59Z'), new DateTimeImmutable('2032-01-01T00:00:00Z'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect($class::fake(seed: 42, now: $now)->value())->toBe($expected);
    }
    $clock = new class ('2026-11-08') extends DateTimeImmutable {
        public int $inspections = 0;

        public function format(string $format): string
        {
            $this->inspections++;

            return parent::format($format);
        }

        public function getTimestamp(): int
        {
            $this->inspections++;

            return parent::getTimestamp();
        }
    };
    expect($class::fake(seed: 42, now: $clock)->value())->toBe($expected)->and($clock->inspections)->toBe(0);
})->with([[Fodselsnummer::class], [DNummer::class]]);

it('preserves exact global RNG effects for both Norwegian structural Fakers', function (string $class): void {
    expect(class_exists($class))->toBeTrue();
    mt_srand(913247);
    $first = mt_rand();
    $second = mt_rand();
    mt_srand(913247);
    $class::fake(seed: 42);
    expect(mt_rand())->toBe($first)->and(mt_rand())->toBe($second);
    mt_srand(913247);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(913247);
    $value = $class::fake()->value();
    expect($value)->toBe($class::fake(seed: $seed)->value())->and(mt_rand())->toBe($next);
})->with([[Fodselsnummer::class], [DNummer::class]]);
