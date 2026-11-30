<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\Steuernummer;
use Stdnum\DE\SteuernummerPolicy;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\DE\Steuernummer\TestVectors;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

beforeEach(function (): void {
    expect(class_exists(Steuernummer::class))->toBeTrue();
});

it('preserves the federal spelling and leaves historical checks independent of the modern policy', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/de-steuernummer.json');
    expect($rows)->toHaveCount(81);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : Reason::from($row['reason']);
        expect(Steuernummer::check($row['input']))->toBe($reason)
            ->and(Steuernummer::isValid($row['input']))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Steuernummer::tryParse($row['input'])?->value()))
            ->toBe($row['valid'] ? $row['input'] : null);
    }
    expect(Steuernummer::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge)
        ->and(Steuernummer::corroboration())->toBe([]);
});

it('qualifies each September 2026 state equation and Berlin office and district branch', function (): void {
    $policy = SteuernummerPolicy::Elster2026Checksum;
    foreach (TestVectors::CURRENT as $expected) {
        $body = substr($expected, 0, 12);
        foreach (range(0, 9) as $digit) {
            $value = $body.$digit;
            $valid = $value === $expected;
            expect(Outcome::of(fn () => Steuernummer::check($value, policy: $policy)))->toBe($valid ? null : Reason::InvalidChecksum);
        }
    }
    foreach (TestVectors::TWO_DIGIT_CONTROL_BODIES as $body) {
        foreach (range(0, 9) as $digit) {
            expect(Outcome::of(fn () => Steuernummer::check($body.$digit, $policy)))->toBe(Reason::InvalidChecksum);
        }
    }
    foreach (TestVectors::UNKNOWN_OFFICE_PROCEDURE as $unknown) {
        expect(Steuernummer::isValid($unknown))->toBeTrue()
            ->and(Outcome::of(fn () => Steuernummer::check($unknown, $policy)))->toBe(Reason::InvalidComponent);
    }
    foreach ([['2866081508156', true], ['2866081508155', false], ['1100081508151', false]] as [$value, $valid]) {
        expect(Outcome::of(fn () => Steuernummer::isValid($value, policy: $policy)))->toBe($valid)
            ->and(Outcome::of(fn () => Steuernummer::tryParse($value, policy: $policy)?->compact()))->toBe($valid ? $value : null);
        if ($valid) {
            expect(Outcome::of(fn () => Steuernummer::parse($value, policy: $policy)->value()))->toBe($value);
        } else {
            expect(fn () => Steuernummer::parse($value, policy: $policy))->toThrow(Stdnum\DE\InvalidSteuernummerException::class);
        }
    }
});

it('protects tax case references and requires explicit disclosure', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Steuernummer::class, '2866081508156', '2866081508156', '2866181508156', Reason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Steuernummer::parse('2866081508156'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('draws complete official training records without consuming more than one global seed', function (): void {
    foreach ([0 => '2497012301233', 1 => '2799081508152', 42 => '5400081508159', -1 => '2138081508154', 43 => '4198081508152'] as $seed => $expected) {
        expect(Outcome::of(fn () => Steuernummer::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Steuernummer::fake(seed: $seed, now: new DateTimeImmutable('1900-01-01'))->compact()))->toBe($expected);
    }
    mt_srand(101);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(101);
    expect(Outcome::of(fn () => Steuernummer::fake()->value()))->toBe(Outcome::of(fn () => Steuernummer::fake(seed: $seed)->value()))
        ->and(mt_rand())->toBe($next);
});
