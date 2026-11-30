<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BR\Cpf;
use Stdnum\BR\CpfFormat;
use Stdnum\Support\Random;
use Stdnum\Tests\BR\Cpf\TestVectors;

/** Treat a broken construction as an assertion failure in applied fault controls. */
function generatedCpf(array $arguments = []): Cpf
{
    try {
        return Cpf::fake(...$arguments);
    } catch (Throwable $exception) {
        test()->fail('CPF construction must succeed: '.$exception::class);
    }
}

beforeEach(function (): void {
    expect(class_exists(Cpf::class))->toBeTrue();
});

it('matches independent Python CPF anchors including repeated-prefix exclusions and extreme seeds', function (): void {
    $rows = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($rows)->toHaveCount(29);
    foreach ($rows as $row) {
        $value = generatedCpf(['seed' => $row['seed']])->value();
        expect($value)->toBe($row['value'])->and(substr($value, 0, 9))->toBe($row['body'])
            ->and(substr($value, 9))->toBe($row['controls'])->and(TestVectors::controls($row['body']))->toBe($row['controls']);
    }
});

it('constructs synthetic CPF controls independently across two thousand deterministic seeds', function (): void {
    $now = new DateTimeImmutable('2026-11-12T10:00:00Z');
    $firstRemainders = [];
    $secondRemainders = [];
    $leadingZeros = 0;
    foreach (range(0, 1999) as $seed) {
        $number = generatedCpf(['seed' => $seed, 'now' => $now]);
        $value = $number->value();
        expect(preg_match('/\A[0-9]{11}\z/', $value))->toBe(1);
        $body = substr($value, 0, 9);
        $firstRemainders[TestVectors::firstSum($body) % 11] = true;
        $secondRemainders[TestVectors::secondSum($body, $value[9]) % 11] = true;
        $leadingZeros += (int) ($body[0] === '0');
        expect(substr($value, 9))->toBe(TestVectors::controls($body))
            ->and(count(array_unique(str_split($value))))->toBeGreaterThan(1)
            ->and(Cpf::parse($value)->value())->toBe($value)->and(Cpf::check($value))->toBeNull()
            ->and(generatedCpf(['seed' => $seed, 'now' => $now])->value())->toBe($value)
            ->and($number->format(CpfFormat::Masked))->toBe($value[0].'*********'.$value[10]);
        // Independent generation policy check, with the already qualified PRNG.
        $rng = new Random($seed);
        $prefix = sprintf('%08d', $rng->nextInt(0, 99_999_999));
        $candidates = [];
        foreach (range(0, 9) as $digit) {
            if ($prefix !== str_repeat((string) $digit, 8)) {
                $candidates[] = (string) $digit;
            }
        }
        expect($body)->toBe($prefix.$candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
    ksort($firstRemainders);
    ksort($secondRemainders);
    expect(array_keys($firstRemainders))->toBe(range(0, 10))->and(array_keys($secondRemainders))->toBe(range(0, 10))
        ->and($leadingZeros)->toBeGreaterThan(0);
});

it('preserves CPF positional named signed and normalized Faker seeds', function (): void {
    $now = new DateTimeImmutable('2026-11-12T10:00:00Z');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $named = generatedCpf(['seed' => $seed, 'now' => $now])->value();
        expect(generatedCpf([$seed, $now])->value())->toBe($named)
            ->and(generatedCpf(['seed' => $seed & 0xFFFFFFFF, 'now' => $now])->value())->toBe($named);
    }
});

it('ignores all CPF clocks without inspecting the supplied clock object', function (): void {
    $expected = generatedCpf(['seed' => 42])->value();
    foreach ([null, new DateTimeImmutable('1900-01-01T00:00:00Z'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(generatedCpf(['seed' => 42, 'now' => $now])->value())->toBe($expected);
    }
    $ignored = new class ('2026-11-12') extends DateTimeImmutable {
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
    expect(generatedCpf(['seed' => 42, 'now' => $ignored])->value())->toBe($expected)->and($ignored->inspections)->toBe(0);
});

it('preserves global RNG for seeded CPF generation and consumes exactly one seed draw when unseeded', function (): void {
    mt_srand(324157);
    $expectedFirst = mt_rand();
    $expectedSecond = mt_rand();
    mt_srand(324157);
    generatedCpf(['seed' => 42]);
    expect(mt_rand())->toBe($expectedFirst)->and(mt_rand())->toBe($expectedSecond);
    mt_srand(324157);
    $chosenSeed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(324157);
    $unseeded = generatedCpf();
    expect($unseeded->value())->toBe(generatedCpf(['seed' => $chosenSeed])->value())->and(mt_rand())->toBe($expectedNext);
});
