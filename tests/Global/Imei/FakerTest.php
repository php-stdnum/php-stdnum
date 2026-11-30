<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Imei;
use Stdnum\Global\Internal\ImeiFaker;
use Stdnum\Support\Random;

beforeEach(function (): void {
    expect(is_subclass_of(Imei::class, Fakeable::class))->toBeTrue()->and(method_exists(Imei::class, 'fake'))->toBeTrue();
});

function imeiFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(14)->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}

it('matches independent IMEI seeds zero through 1999 and qualified decimal boundaries', function (): void {
    $versions = [];
    $leadingZeros = 0;
    foreach (array_slice(imeiFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Imei::fake(seed: $seed, now: new DateTimeImmutable('2026-11-11'));
        $raw = $number->compact();
        expect($number::class)->toBe(Imei::class)->and($raw)->toBe($row['imei'])
            ->and($raw)->toMatch('/\A[0-9]{15}\z/D')->and(Imei::fake(seed: $seed)->compact())->toBe($raw)
            ->and(Imei::parse($raw)->compact())->toBe($raw)->and(Imei::check($raw))->toBeNull();
        $sum = 0;
        $doubled = '0246813579';
        foreach (str_split($raw) as $index => $digit) {
            $sum += (int) ($index % 2 === 1 ? $doubled[(int) $digit] : $digit);
        }
        expect($sum % 10)->toBe(0);
        $versions[(int) $raw[14]] = true;
        $leadingZeros += $raw[0] === '0' ? 1 : 0;
    }
    ksort($versions);
    expect(array_keys($versions))->toBe(range(0, 9))->and($leadingZeros)->toBeGreaterThan(100);
});

it('preserves IMEI signed extreme uint32-equivalent positional and named seeds', function (): void {
    $rows = imeiFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Imei::fake($seed)->compact())->toBe($row['imei'])
            ->and(Imei::fake($seed, $now)->compact())->toBe($row['imei'])
            ->and(Imei::fake(now: $now, seed: $seed)->compact())->toBe($row['imei'])
            ->and(Imei::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['imei']);
    }
});

it('uses exactly 14 IMEI local draws with no retry or nested seed', function (): void {
    expect(class_exists(ImeiFaker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(imeiFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(14);
        $expected = new Random($seed);
        foreach ($rows[0]['draws_u32'] as $draw) {
            expect($expected->nextFloat())->toBe($draw / 4294967296);
        }
        $random = new Random($seed);
        expect(ImeiFaker::build($random))->toBe($rows[0]['imei'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores IMEI null omitted supplied extreme and hostile clocks', function (): void {
    $expected = imeiFakerFixture()[42]['imei'];
    $clock = new class ('2026-11-11') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Device generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Device generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('Device generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Imei::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Imei::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves IMEI explicit seed MT and consumes exactly one global draw for a null seed', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        Imei::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $raw = Imei::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Imei::fake(seed: $seed)->compact());
    }
});

it('protects exact IMEI Faker signatures and rejects actual wrongly typed arguments safely', function (): void {
    $method = new ReflectionMethod(Imei::class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()
        ->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-device-faker-26847091';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                Imei::fake(...$arguments);
                test()->fail('Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Imei::class && ($frame['function'] ?? '') === 'fake'));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
