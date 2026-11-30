<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BR\Nis;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Nis representations and boundaries', function (): void {
    expect(class_exists(Nis::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/br-nis.json');
    expect($rows)->toHaveCount(46);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Nis::check($row['input']))->toBe($reason)
            ->and(Nis::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Nis::corroboration())->toBe([])
        ->and(method_exists(Nis::class, 'fake'))->toBeTrue();
});

it('preserves canonical Nis text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Nis::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nis::class, '00123456789', '001.23456.78-9', '001.23456.78-', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nis::parse('001.23456.78-9'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independent Nis Faker anchors including seed wrapping', function (): void {
    expect(class_exists(Nis::class))->toBeTrue();
    foreach ([-1 => '10689642269', 0 => '10600032970', 1 => '10662707394', 2 => '10673425093', 3 => '10645619210', 4 => '10692363618', 6 => '10652574669', 7 => '10601170471', 15 => '10623784006', 16 => '10663139527', 23 => '10609272265', 33 => '10655076902', 42 => '10660110374'] as $seed => $value) {
        expect(Outcome::of(fn () => Nis::fake(seed: $seed)->compact()))->toBe($value)
            ->and(Outcome::of(fn () => Nis::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($value);
    }
});
