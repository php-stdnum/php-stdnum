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
use Stdnum\ZA\Tin;

it('checks the South African income tax reference against independent authority examples and synthetic boundaries', function (): void {
    expect(class_exists(Tin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/za-tin.json');
    expect($rows)->toHaveCount(32);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Tin::check($row['input']))->toBe($reason)
            ->and(Tin::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Tin::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Tin::class, 'fake'))->toBeTrue();
});

it('preserves the South African income tax reference canonical digits and protects every disclosure surface', function (): void {
    expect(class_exists(Tin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Tin::class, '1802042844', '1802042844', '180-204-2844', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $value = Tin::parse('1802042844');
    expect(array_values((array) $value))->toHaveCount(1)
        ->and(array_values((array) $value)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
