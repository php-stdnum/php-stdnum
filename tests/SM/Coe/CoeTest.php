<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SM\Coe;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Coe field and its boundaries', function (): void {
    expect(class_exists(Coe::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/sm-coe.json');
    expect($rows)->toHaveCount(56);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Coe::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Coe::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Coe::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Coe::corroboration())->toBe([])
        ->and(method_exists(Coe::class, 'fake'))->toBeTrue();
});

it('preserves the Coe field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Coe::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Coe::class, 'SM00042', 'SM42', 'SM 00042', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Coe::parse('SM00042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independently computed Coe seed anchors with either clock', function (): void {
    expect(class_exists(Coe::class))->toBeTrue();
    $anchors = [0 => 'SM00123', 1 => 'SM01234', 2 => 'SM01234', 42 => 'SM01234', 87 => 'SM00123', -1 => 'SM01234', 2147483647 => 'SM00123'];
    foreach ($anchors as $seed => $expected) {
        expect(Outcome::of(fn () => Coe::fake(seed: $seed)->value()))->toBe($expected)
            ->and(Outcome::of(fn () => Coe::fake(seed: $seed, now: new DateTimeImmutable('2000-01-01'))->value()))->toBe($expected);
    }
});

it('preserves the full SM identity across omitted country and padding fields', function (): void {
    expect(class_exists(Coe::class))->toBeTrue();
    foreach (['42', '0042', 'SM42', 'SM0042', 'SM00042', '00000000042'] as $input) {
        expect(Outcome::of(fn () => Coe::parse($input)->compact()))->toBe('SM00042');
    }
});
