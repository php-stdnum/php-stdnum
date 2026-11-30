<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BR\Internal\CnpjChecksum;
use Stdnum\BR\Internal\CnpjFaker;
use Stdnum\Support\Random;
use Stdnum\Tests\BR\Cnpj\TestVectors;

beforeEach(function (): void {
    expect(class_exists(CnpjChecksum::class))->toBeTrue()->and(class_exists(CnpjFaker::class))->toBeTrue();
});

it('builds the two independent CNPJ controls directly before any validator can repair them', function (): void {
    try {
        foreach (TestVectors::native() as $row) {
            $controls = CnpjChecksum::digits($row['body']);
            expect($controls)->toBe(substr($row['value'], 12))->and(strlen($controls))->toBe(2);
        }
    } catch (\PHPUnit\Framework\AssertionFailedError $error) {
        throw $error;
    } catch (Throwable $error) {
        test()->fail('CNPJ control construction raised '.$error::class);
    }
});

it('returns the complete independently expected CNPJ construction after exactly twelve local draws', function (): void {
    try {
        foreach (TestVectors::faker() as $row) {
            $rng = new Random($row['seed']);
            $expectedRng = new Random($row['seed']);
            foreach (range(1, 12) as $draw) {
                $expectedRng->nextFloat();
            }
            $raw = CnpjFaker::build($rng, $row['alphanumeric']);
            expect($raw)->toBe($row['value'])->and(strlen($raw))->toBe(14)
                ->and(TestVectors::hasControls($raw))->toBeTrue()
                ->and($rng->nextFloat())->toBe($expectedRng->nextFloat());
        }
    } catch (\PHPUnit\Framework\AssertionFailedError $error) {
        throw $error;
    } catch (Throwable $error) {
        test()->fail('CNPJ Faker construction raised '.$error::class);
    }
});

it('protects CNPJ helper arguments before PHP type checks', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        foreach ([(new ReflectionMethod(CnpjChecksum::class, 'digits'))->getParameters()[0], ...(new ReflectionMethod(CnpjFaker::class, 'build'))->getParameters()] as $parameter) {
            expect($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
        $marker = 'private-cnpj-helper-input';
        foreach (['checksum', 'faker-rng', 'faker-domain'] as $entry) {
            try {
                match ($entry) {
                    'checksum' => CnpjChecksum::digits([$marker]),
                    'faker-rng' => CnpjFaker::build([$marker]),
                    'faker-domain' => CnpjFaker::build(new Random(42), [$marker]),
                };
                test()->fail('CNPJ helpers must retain their typed arguments.');
            } catch (TypeError $error) {
                expect((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => in_array($frame['class'] ?? '', [CnpjChecksum::class, CnpjFaker::class], true)));
                expect($frames)->not->toBeEmpty();
                foreach ($frames as $frame) {
                    foreach ($frame['args'] as $argument) {
                        expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
