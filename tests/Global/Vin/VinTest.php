<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Vin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Vin boundaries against independent authority vectors', function (): void {
    expect(class_exists(Vin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-vin.json');
    expect($rows)->toHaveCount(78);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Vin::check($row['input']))->toBe($reason)
            ->and(Vin::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Vin::corroboration())->toBe([]);
});

it('protects the Vin canonical value and every implicit disclosure surface', function (): void {
    expect(class_exists(Vin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Vin::class, '1CPH423GA4G102745', '1CPH423GA4G102745', '1CPH423GI4G102745', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(array_values((array) Vin::parse('1CPH423GA4G102745')))->toHaveCount(1)
        ->and(array_values((array) Vin::parse('1CPH423GA4G102745'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independently computed Vin Faker anchors and seed wrapping', function (): void {
    expect(class_exists(Vin::class))->toBeTrue();
    foreach ([0 => 'VFR1331AA40266429', 1 => 'VFR1331AA40627073', 2 => 'VFR1331AA40734250', 7 => 'VFR1331AA40011704', 42 => 'VFR1331AA40601103', -1 => 'VFR1331AA40896422'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Vin::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Vin::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($canonical);
    }
});
