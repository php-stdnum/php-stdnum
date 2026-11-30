<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CO\Nuip;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Nuip representations and boundaries', function (): void {
    expect(class_exists(Nuip::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/co-nuip.json');
    expect($rows)->toHaveCount(44);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Nuip::check($row['input']))->toBe($reason)
            ->and(Nuip::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Nuip::corroboration())->toBe([])
        ->and(method_exists(Nuip::class, 'fake'))->toBeTrue();
});

it('preserves canonical Nuip text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Nuip::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nuip::class, '2000000007', '2.000.000.007', '123456789', GenericInvalidReason::InvalidLength)))->toBeNull();
    $properties = array_values((array) Nuip::parse('2.000.000.007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('preserves both short cédula values and historical office series without numerical conversion', function (): void {
    expect(class_exists(Nuip::class))->toBeTrue();
    expect(Nuip::parse('007')->compact())->toBe('007')
        ->and(Nuip::parse('0120000001')->compact())->toBe('0120000001')
        ->and(Nuip::parse('a0z0000001')->compact())->toBe('A0Z0000001');
});

it('reproduces independent Nuip Faker anchors including seed wrapping', function (): void {
    expect(class_exists(Nuip::class))->toBeTrue();
    foreach ([0 => '2266429208', 1 => '2627073940', 2 => '2734250944', 7 => '2011704753', 42 => '2601103751', -1 => '2896422614', 268 => '2978561229', 324 => '2212336549'] as $seed => $value) {
        expect(Outcome::of(fn () => Nuip::fake(seed: $seed)->compact()))->toBe($value)
            ->and(Outcome::of(fn () => Nuip::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($value);
    }
});
