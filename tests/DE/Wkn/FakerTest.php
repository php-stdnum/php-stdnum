<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\DE\InvalidWknException;
use Stdnum\DE\Wkn;

function wknFakerRows(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['draws'])->toBe(6)->and($fixture['rows'])->toHaveCount(72);

    return $fixture['rows'];
}

beforeEach(function (): void {
    expect(class_exists(Wkn::class))->toBeTrue();
});

it('matches independent WKN synthetic seed expectations and the source constrained subset', function (): void {
    expect(is_subclass_of(Wkn::class, Fakeable::class))->toBeTrue();
    $firstDigits = [];
    foreach (wknFakerRows() as $row) {
        try {
            $number = Wkn::fake(seed: $row['seed']);
        } catch (InvalidWknException|InvalidArgumentException $refusal) {
            $number = $refusal;
        }
        expect($number)->toBeInstanceOf(Wkn::class);
        expect($number::class)->toBe(Wkn::class)->and($number->compact())->toBe($row['value'])
            ->and($number->value())->toBe($row['value'])->and(strlen($number->compact()))->toBe(6)
            ->and(preg_match('/\A[0-9][0-9A-HJ-NP-Z]{5}\z/D', $number->compact()))->toBe(1);
        $firstDigits[$number->compact()[0]] = true;
    }
    ksort($firstDigits);
    expect(array_keys($firstDigits))->toBe(range(0, 9));
});

it('normalizes WKN signed uint32 equivalent seeds and named or positional arguments', function (): void {
    foreach (wknFakerRows() as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Wkn::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(Wkn::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(Wkn::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(Wkn::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores clocks entirely when generating synthetic WKN codes', function (): void {
    $clock = new class ('2026-11-12') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('WKN Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('WKN Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('WKN Faker must not normalize clocks.');
        }
    };
    $expected = wknFakerRows()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Wkn::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('preserves global MT for explicit WKN seeds and consumes exactly one omitted seed draw', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(712349);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(712349);
        Wkn::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(712349);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(712349);
        $raw = Wkn::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(Wkn::fake(seed: $seed)->compact());
    }
});

it('protects WKN Faker parameters and fails wrong types before consuming randomness', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-wkn-faker-173649';
    try {
        $method = new ReflectionMethod(Wkn::class, 'fake');
        expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
        $parameters = $method->getParameters();
        expect(array_column($parameters, 'name'))->toBe(['seed', 'now']);
        foreach ($parameters as $index => $parameter) {
            expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
                ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(712349);
            $expected = mt_rand();
            mt_srand(712349);
            try {
                Wkn::fake(...$arguments);
                test()->fail('Mistyped WKN Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Wkn::class));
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
