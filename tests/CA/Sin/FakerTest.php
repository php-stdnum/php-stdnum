<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\Sin;
use Stdnum\CA\SinFormat;
use Stdnum\Support\Random;
use Stdnum\Tests\CA\Sin\TestVectors;

/** Turn a malformed generated result into a behavioral assertion failure. */
function generatedSin(array $arguments = []): Sin
{
    try {
        return Sin::fake(...$arguments);
    } catch (Throwable $exception) {
        test()->fail('Structural SIN construction must succeed: '.$exception::class);
    }
}

beforeEach(function (): void {
    expect(class_exists(Sin::class))->toBeTrue();
});

it('forms a bounded two-draw structural SIN for every seed from zero through 1999', function (): void {
    $now = new DateTimeImmutable('2026-11-08T10:00:00Z');
    $controls = [];
    $prefixes = [];
    foreach (range(0, 1999) as $seed) {
        $number = generatedSin(['seed' => $seed, 'now' => $now]);
        $value = $number->value();
        expect(preg_match('/\A[1-7][0-9]{8}\z/', $value))->toBe(1)->and(strlen($value))->toBe(9);
        $body = substr($value, 0, 8);
        $controls[$value[8]] = true;
        $prefixes[$value[0]] = true;
        expect($value[8])->toBe(TestVectors::control($body))->and(TestVectors::fullSum($value) % 10)->toBe(0)
            ->and(Sin::parse($value)->value())->toBe($value)->and(Sin::check($value))->toBeNull()
            ->and(generatedSin(['seed' => $seed, 'now' => $now])->value())->toBe($value);
        $rng = new Random($seed);
        $expectedBody = (string) $rng->nextInt(1, 7).sprintf('%07d', $rng->nextInt(0, 9_999_999));
        expect($body)->toBe($expectedBody)->and($number->format(SinFormat::Masked))->toBe($value[0].'*******'.$value[8])
            ->and($number->format(SinFormat::Separated))->toBe(substr($value, 0, 3).'-'.substr($value, 3, 3).'-'.substr($value, 6, 3));
    }
    ksort($controls);
    ksort($prefixes);
    expect(array_keys($controls))->toBe(range(0, 9))->and(array_keys($prefixes))->toBe(range(1, 7));
});

it('preserves named positional signed normalized and extreme SIN Faker seed contracts', function (): void {
    $now = new DateTimeImmutable('2026-11-08T10:00:00Z');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $named = generatedSin(['seed' => $seed, 'now' => $now])->value();
        $rng = new Random($seed);
        $body = (string) $rng->nextInt(1, 7).sprintf('%07d', $rng->nextInt(0, 9_999_999));
        expect(generatedSin([$seed, $now])->value())->toBe($named)
            ->and(generatedSin(['seed' => $seed & 0xFFFFFFFF, 'now' => $now])->value())->toBe($named)
            ->and($named)->toBe($body.TestVectors::control($body));
    }
});

it('ignores omitted explicit and extreme SIN clocks without inspecting the supplied object', function (): void {
    $expected = generatedSin(['seed' => 42])->value();
    foreach ([null, new DateTimeImmutable('1900-01-01T00:00:00Z'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(generatedSin(['seed' => 42, 'now' => $now])->value())->toBe($expected);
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
    expect(generatedSin(['seed' => 42, 'now' => $ignored])->value())->toBe($expected)->and($ignored->inspections)->toBe(0);
});

it('preserves global RNG state when seeded and consumes exactly one seed draw when unseeded', function (): void {
    mt_srand(852731);
    $expectedFirst = mt_rand();
    $expectedSecond = mt_rand();
    mt_srand(852731);
    generatedSin(['seed' => 42]);
    expect(mt_rand())->toBe($expectedFirst)->and(mt_rand())->toBe($expectedSecond);
    mt_srand(852731);
    $chosenSeed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(852731);
    $unseeded = generatedSin();
    expect($unseeded->value())->toBe(generatedSin(['seed' => $chosenSeed])->value())->and(mt_rand())->toBe($expectedNext);
});
