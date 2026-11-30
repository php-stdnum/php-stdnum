<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

function frenchEnterpriseRequire(string $class): void
{
    // Absence is a real assertion failure, before any missing method is called.
    expect(class_exists($class))->toBeTrue();
}

function frenchEnterpriseFixture(string $name = 'native'): array
{
    $data = json_decode(file_get_contents(__DIR__.'/'.$name.'.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1);

    return $data;
}

function frenchEnterpriseLuhn(string $value): int
{
    // Forward decimal-product arithmetic, independently written from complete
    // width; production's right-anchored checksum helper is never called.
    $sum = 0;
    foreach (str_split($value) as $position => $character) {
        $product = (int) $character * ($position % 2 === strlen($value) % 2 ? 2 : 1);
        $sum += intdiv($product, 10) + $product % 10;
    }

    return $sum;
}

function frenchEnterpriseFaker(string $class, string $id): void
{
    frenchEnterpriseRequire($class);
    expect(is_subclass_of($class, Stdnum\Contract\Fakeable::class))->toBeTrue()
        ->and(method_exists($class, 'fake'))->toBeTrue();
    $data = frenchEnterpriseFixture($id.'-faker');
    expect($data['rows'])->toHaveCount(2008)->and($data['id'])->toBe('fr.'.$id)
        ->and($data['local_draws'])->toBe($id === 'siren' ? 1 : 2);
    $controls = [];
    foreach ($data['rows'] as [$seed, $expected]) {
        $number = $class::fake(seed: $seed, now: new DateTimeImmutable('2026-11-09'));
        $raw = $number->compact();
        expect($raw)->toBe($expected)->and($number::class)->toBe($class)
            ->and($class::fake(seed: $seed)->compact())->toBe($raw)
            ->and($class::parse($raw)->compact())->toBe($raw)->and($class::check($raw))->toBeNull()
            ->and(frenchEnterpriseLuhn($raw) % 10)->toBe(0)
            ->and(preg_match($id === 'siren' ? '/\A[1-9][0-9]{8}\z/D' : '/\A[1-9][0-9]{13}\z/D', $raw))->toBe(1);
        if ($id === 'siret') {
            expect(frenchEnterpriseLuhn(substr($raw, 0, 9)) % 10)->toBe(0)
                ->and(substr($raw, 0, 9))->not->toBe('356000000')
                ->and(strlen($number->nic))->toBe(5)->and($number->nic)->toBe(substr($raw, 9));
        }
        $controls[(int) substr($raw, -1)] = true;
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9));
    expect($data['rows'][42])->toBe([42, $id === 'siren' ? '640993374' : '64099337444827']);
}

function frenchEnterpriseFakerContract(string $class, string $id): void
{
    frenchEnterpriseRequire($class);
    expect(method_exists($class, 'fake'))->toBeTrue();
    $method = new ReflectionMethod($class, 'fake');
    expect((string) $method->getReturnType())->toBe('static')->and($method->isStatic())->toBeTrue()
        ->and(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $method->getParameters()))->toBe(['seed', 'now']);
    foreach ($method->getParameters() as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $expected = $id === 'siren' ? '640993374' : '64099337444827';
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect($class::fake(42, $now)->compact())->toBe($expected)
            ->and($class::fake(seed: 42 + 4294967296, now: $now)->compact())->toBe($expected)
            ->and($class::fake(seed: 42 - 4294967296, now: $now)->compact())->toBe($expected);
    }
    $hostile = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('A structural generator must not inspect now.');
        }
        public function getTimestamp(): int
        {
            throw new LogicException('A structural generator must not inspect now.');
        }
        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('A structural generator must not inspect now.');
        }
    };
    expect($class::fake(seed: 42, now: $hostile)->compact())->toBe($expected);
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(618490);
        $next = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        $class::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($next);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => $hostile]] as $arguments) {
        mt_srand(618490);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $next = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        $raw = $class::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($next)->and($raw)->toBe($class::fake(seed: $seed)->compact());
    }
}

function frenchEnterpriseTraces(string $class, string $exception, #[SensitiveParameter] string $invalid): void
{
    frenchEnterpriseRequire($class);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-french-enterprise-3482971';
    try {
        foreach (['__construct', 'parse', 'tryParse', 'isValid', 'check', 'fake'] as $method) {
            $parameters = (new ReflectionMethod($class, $method))->getParameters();
            foreach ($parameters as $parameter) {
                expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
            $arguments = $method === 'fake' ? ['seed' => [$marker]] : [[$marker]];
            try {
                $method === '__construct' ? new $class(...$arguments) : $class::$method(...$arguments);
                test()->fail('Wrong native argument types must fail.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    foreach ($frame['args'] as $argument) {
                        expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
        try {
            $class::parse($invalid);
            test()->fail('A wrong control must throw.');
        } catch (Throwable $error) {
            expect($error)->toBeInstanceOf($exception)->and((string) $error)->not->toContain($invalid);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
}
