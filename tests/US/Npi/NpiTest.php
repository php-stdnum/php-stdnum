<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\US\Npi;

it('applies the source-qualified Npi representations and boundaries', function (): void {
    expect(class_exists(Npi::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/us-npi.json');
    expect($rows)->toHaveCount(73);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Npi::check($row['input']))->toBe($reason)
            ->and(Npi::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Npi::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves canonical Npi text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Npi::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Npi::class, '1234567893', '1234567893', '1234567894', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Npi::parse('1234567893'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('draws from the four CMS DPC sandbox practitioner NPIs', function (): void {
    expect(class_exists(Npi::class))->toBeTrue();
    foreach ([0 => '1232131239', 1 => '1232125215', 2 => '1232125215', 3 => '1232125215', 4 => '2323232225', 7 => '1234329724', 42 => '1232125215', -1 => '2323232225'] as $seed => $expected) {
        expect(Outcome::of(fn () => Npi::fake(seed: $seed)->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => Npi::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($expected);
    }
});
