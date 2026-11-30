<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\IsbnFaker;
use Stdnum\Global\Isbn10;
use Stdnum\Global\Isbn13;
use Stdnum\Support\Random;

function isbnFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(8)->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}

function requireIsbnFaker(string $class): void
{
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue()->and(method_exists($class, 'fake'))->toBeTrue();
}

function isbnFakerSum(#[SensitiveParameter] string $value): int
{
    if (strlen($value) === 10) {
        // Two running sums reproduce full10..1 independently of body-only completion.
        $running = 0;
        $total = 0;
        foreach (str_split($value) as $character) {
            $running += $character === 'X' ? 10 : (int) $character;
            $total += $running;
        }

        return $total % 11;
    }
    $digits = array_map('intval', str_split($value));
    $odd = array_filter($digits, static fn (int $index): bool => $index % 2 === 0, ARRAY_FILTER_USE_KEY);
    $even = array_filter($digits, static fn (int $index): bool => $index % 2 === 1, ARRAY_FILTER_USE_KEY);

    return (array_sum($odd) + 3 * array_sum($even)) % 10;
}

it('matches independently constructed ISBN seeds zero through 1999 and closes parsing', function (int $width, string $class): void {
    requireIsbnFaker($class);
    $controls = [];
    $tails = [];
    foreach (array_slice(isbnFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $expected = $row['isbn'.$width];
        $number = $class::fake(seed: $seed, now: new DateTimeImmutable('2026-11-10'));
        $raw = $number->compact();
        expect($number::class)->toBe($class)->and($raw)->toBe($expected)
            ->and(strlen($raw))->toBe($width)->and(isbnFakerSum($raw))->toBe(0)
            ->and(str_starts_with($raw, $width === 10 ? '0' : '9780'))->toBeTrue()
            ->and($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::parse($raw)->compact())->toBe($raw)->and($class::check($raw))->toBeNull();
        $controls[substr($raw, -1)] = true;
        $tails[$raw[$width === 10 ? 1 : 4]] = true;
    }
    ksort($controls);
    ksort($tails);
    expect(implode('', array_keys($controls)))->toBe($width === 10 ? '0123456789X' : '0123456789')
        ->and(implode('', array_keys($tails)))->toBe('0123456789');
})->with([[10, Isbn10::class], [13, Isbn13::class]]);

it('preserves ISBN signed extreme uint32-equivalent and positional seeds', function (int $width, string $class): void {
    requireIsbnFaker($class);
    $rows = isbnFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $expected = $row['isbn'.$width];
        $now = new DateTimeImmutable('1800-01-01');
        expect($class::fake($seed)->compact())->toBe($expected)->and($class::fake($seed, $now)->compact())->toBe($expected)
            ->and($class::fake(now: $now, seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($expected);
    }
})->with([[10, Isbn10::class], [13, Isbn13::class]]);

it('consumes exactly eight local ISBN decimal draws without a retry or nested seed', function (int $width, string $class): void {
    requireIsbnFaker($class);
    expect(class_exists(IsbnFaker::class))->toBeTrue();
    $method = 'build'.$width;
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(isbnFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1);
        $expected = new Random($seed);
        for ($index = 0; $index < 8; $index++) {
            $expected->nextFloat();
        }
        $random = new Random($seed);
        expect(IsbnFaker::$method($random))->toBe($rows[0]['isbn'.$width])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
})->with([[10, Isbn10::class], [13, Isbn13::class]]);

it('ignores ISBN null omitted supplied extreme and hostile clocks without inspection', function (int $width, string $class): void {
    requireIsbnFaker($class);
    $expected = isbnFakerFixture()[42]['isbn'.$width];
    $clock = new class ('2026-11-10') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('ISBN generation must not inspect a supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('ISBN generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('ISBN generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect($class::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect($class::fake(seed: 42)->compact())->toBe($expected);
})->with([[10, Isbn10::class], [13, Isbn13::class]]);

it('preserves explicit ISBN global MT and consumes one global seed draw for null seed', function (int $width, string $class): void {
    requireIsbnFaker($class);
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $class::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $raw = $class::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe($class::fake(seed: $seed)->compact());
    }
})->with([[10, Isbn10::class], [13, Isbn13::class]]);

it('protects ISBN Faker signatures and actual wrongly typed arguments', function (int $width, string $class): void {
    requireIsbnFaker($class);
    $method = new ReflectionMethod($class, 'fake');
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
    $marker = 'private-isbn-faker-26847091';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                $class::fake(...$arguments);
                test()->fail('ISBN Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class && ($frame['function'] ?? '') === 'fake'));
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
})->with([[10, Isbn10::class], [13, Isbn13::class]]);

it('records bounded ISBN source and control dimensions without allocation guarantees', function (int $width, string $class): void {
    requireIsbnFaker($class);
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.isbn'.$width));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe($class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toHaveCount(1)->and($row['control_rules'])->toHaveCount(1)
        ->and($row['control_applicability'])->toBe('ALL')->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['control_rules'][0]['evidence_grade'])->toBe('SOURCED')
        ->and($row['formation_rules'][0]['evidence_grade'])->toBe('SOURCED')
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['rng']['local_draws'])->toBe('8')->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
})->with([[10, Isbn10::class], [13, Isbn13::class]]);

it('protects the supplied ISBN construction stream on helper misuse', function (int $width): void {
    expect(class_exists(IsbnFaker::class))->toBeTrue();
    $method = 'build'.$width;
    expect((new ReflectionMethod(IsbnFaker::class, $method))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-isbn-stream-826471';
    try {
        $error = null;
        try {
            IsbnFaker::$method([$marker]);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class)->and((string) $error)->not->toContain($marker);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === IsbnFaker::class));
        expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
})->with([10, 13]);
