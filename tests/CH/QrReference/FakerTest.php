<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\Internal\QrReferenceFaker;
use Stdnum\CH\QrReference;
use Stdnum\Contract\Fakeable;
use Stdnum\Support\Random;

function qrReferenceFakerFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['algorithm'])->toBe('mulberry32')
        ->and($data['body_width'])->toBe(26)->and($data['rows'])->toHaveCount(264);

    return $data['rows'];
}

it('matches independently computed SIX controls and decimal mulberry32 seed expectations', function (): void {
    try {
        expect(is_subclass_of(QrReference::class, Fakeable::class))->toBeTrue();
        $controls = $firstDigits = [];
        foreach (qrReferenceFakerFixture() as $row) {
            $number = QrReference::fake(seed: $row['seed']);
            expect($number::class)->toBe(QrReference::class)->and($number->compact())->toBe($row['value'])
                ->and($number->getReference())->toBe(substr($row['value'], 0, 26))->and($number->getCheckDigit())->toBe($row['value'][26])
                ->and($number->compact())->toMatch('/\A[0-9]{27}\z/D')->and($number->getReference())->not->toBe(str_repeat('0', 26));
            $controls[$row['value'][26]] = true;
            $firstDigits[$row['value'][0]] = true;
        }
        ksort($controls);
        ksort($firstDigits);
        expect(array_keys($controls))->toBe(range(0, 9))->and(array_keys($firstDigits))->toBe(range(0, 9));
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('uses exactly twenty six decimal draws without a nested seed or an extra check digit draw', function (): void {
    try {
        $rows = qrReferenceFakerFixture();
        foreach ([0, 1, 42, 255, 256, 262, 263] as $index) {
            $row = $rows[$index];
            $reference = new Random($row['seed']);
            foreach ($row['draws_u32'] as $word) {
                expect($reference->nextFloat())->toBe($word / 4294967296);
            }
            $actual = new Random($row['seed']);
            expect(QrReferenceFaker::build($actual))->toBe($row['value'])->and($actual->nextFloat())->toBe($reference->nextFloat());
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('retains uint32 signed extreme named and positional QR Reference seed behavior', function (): void {
    try {
        foreach (array_merge(array_slice(qrReferenceFakerFixture(), 0, 2), [qrReferenceFakerFixture()[42]], array_slice(qrReferenceFakerFixture(), 255)) as $row) {
            $now = new DateTimeImmutable('1800-01-01');
            expect(QrReference::fake($row['seed'])->compact())->toBe($row['value'])
                ->and(QrReference::fake($row['seed'], $now)->compact())->toBe($row['value'])
                ->and(QrReference::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
                ->and(QrReference::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('ignores null extreme and hostile clocks for synthetic QR References', function (): void {
    try {
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('QR Reference Faker must not inspect clocks.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('QR Reference Faker must not inspect timestamps.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('QR Reference Faker must not normalize clocks.');
            }
        };
        $expected = qrReferenceFakerFixture()[42]['value'];
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
            expect(QrReference::fake(seed: 42, now: $now)->compact())->toBe($expected);
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('leaves global MT untouched for explicit QR seeds and draws exactly one global seed for null', function (): void {
    try {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(491738);
            QrReference::fake(seed: $seed);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = QrReference::fake(...$arguments)->compact();
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(QrReference::fake(seed: $seed)->compact());
        }
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});

it('protects QR Faker signature and mistyped input trace arguments before RNG consumption', function (): void {
    try {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
        $marker = 'private-qr-faker-58174';
        try {
            $method = new ReflectionMethod(QrReference::class, 'fake');
            expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
            $parameters = $method->getParameters();
            expect(array_column($parameters, 'name'))->toBe(['seed', 'now']);
            foreach ($parameters as $index => $parameter) {
                expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
                    ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                    ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
            foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
                mt_srand(491738);
                $expected = mt_rand();
                mt_srand(491738);
                try {
                    QrReference::fake(...$arguments);
                    test()->fail('Mistyped QR Faker input must throw.');
                } catch (TypeError $error) {
                    expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === QrReference::class));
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
    } catch (Throwable $exception) {
        test()->fail('Unexpected QR Reference failure: '.$exception::class.': '.$exception->getMessage());
    }
});
