<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Tfn;
use Stdnum\AU\TfnFormat;
use Stdnum\Support\Random;
use Stdnum\Tests\AU\Tfn\TestVectors;

function generatedTfn(array $arguments = []): Tfn
{
    try {
        return Tfn::fake(...$arguments);
    } catch (Throwable $exception) {
        test()->fail('Structural TFN construction must succeed: '.$exception::class);
    }
}

/** Enumerate the finite two-body construction with the independent decimal search. */
function independentlyConstructedTfn(int $seed): array
{
    $rng = new Random($seed);
    $body = (string) $rng->nextInt(10_000_000, 99_999_999);
    $candidates = [$body, substr($body, 0, 7).(((int) $body[7] + 1) % 10)];
    foreach ($candidates as $index => $candidate) {
        $controls = TestVectors::decimalControls($candidate);
        if ($controls !== []) {
            return [$candidate.$controls[0], $index];
        }
    }
    test()->fail('Two adjacent last-body digits cannot both require a ten control.');
}

beforeEach(function (): void {
    expect(class_exists(Tfn::class))->toBeTrue();
});

it('constructs a one-draw finite nine-digit structural TFN for seeds zero through1999', function (): void {
    $now = new DateTimeImmutable('2026-11-08T10:00:00Z');
    $controls = [];
    $fallbacks = 0;
    foreach (range(0, 1999) as $seed) {
        $number = generatedTfn(['seed' => $seed, 'now' => $now]);
        $value = $number->value();
        [$expected, $alternative] = independentlyConstructedTfn($seed);
        $fallbacks += $alternative;
        $controls[$value[8]] = true;
        expect(preg_match('/\A[1-9][0-9]{8}\z/', $value))->toBe(1)->and(strlen($value))->toBe(9)
            ->and($value)->toBe($expected)->and(TestVectors::fullSum($value) % 11)->toBe(0)
            ->and(in_array($value, TestVectors::PLACEHOLDERS, true))->toBeFalse()
            ->and(Tfn::parse($value)->value())->toBe($value)->and(Tfn::check($value))->toBeNull()
            ->and(generatedTfn(['seed' => $seed, 'now' => $now])->value())->toBe($value)
            ->and($number->format(TfnFormat::Masked))->toBe($value[0].'*******'.$value[8]);
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9))->and($fallbacks)->toBeGreaterThan(0)->and($fallbacks)->toBeLessThan(2000);
});

it('preserves positional named signed normalized and extreme Faker seed behavior', function (): void {
    $now = new DateTimeImmutable('2026-11-08T10:00:00Z');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $value = generatedTfn(['seed' => $seed, 'now' => $now])->value();
        expect(generatedTfn([$seed, $now])->value())->toBe($value)
            ->and(generatedTfn(['seed' => $seed & 0xFFFFFFFF, 'now' => $now])->value())->toBe($value)
            ->and($value)->toBe(independentlyConstructedTfn($seed)[0]);
    }
});

it('ignores omitted explicit and extreme reference clocks without inspecting their methods', function (): void {
    $expected = generatedTfn(['seed' => 42])->value();
    foreach ([null, new DateTimeImmutable('1900-01-01T00:00:00Z'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(generatedTfn(['seed' => 42, 'now' => $now])->value())->toBe($expected);
    }
    $ignored = new class ('2026-11-08') extends DateTimeImmutable {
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
    expect(generatedTfn(['seed' => 42, 'now' => $ignored])->value())->toBe($expected)->and($ignored->inspections)->toBe(0);
});

it('preserves seeded global MT state and consumes exactly one MT seed draw when unseeded', function (): void {
    mt_srand(852731);
    $first = mt_rand();
    $second = mt_rand();
    mt_srand(852731);
    generatedTfn(['seed' => 42]);
    expect(mt_rand())->toBe($first)->and(mt_rand())->toBe($second);
    mt_srand(852731);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(852731);
    $number = generatedTfn();
    expect($number->value())->toBe(generatedTfn(['seed' => $seed])->value())->and(mt_rand())->toBe($next);
});
