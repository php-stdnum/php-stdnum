<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Iccid;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Iccid boundaries against independent authority vectors', function (): void {
    expect(class_exists(Iccid::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-iccid.json');
    expect($rows)->toHaveCount(175);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Iccid::check($row['input']))->toBe($reason)
            ->and(Iccid::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Iccid::corroboration())->toBe([Corroboration::Checksum]);
});

it('protects the Iccid canonical value and every implicit disclosure surface', function (): void {
    expect(class_exists(Iccid::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Iccid::class, '8947010000123456784', '8947010000123456784F', '8947010000123456785', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    expect(array_values((array) Iccid::parse('8947010000123456784F')))->toHaveCount(1)
        ->and(array_values((array) Iccid::parse('8947010000123456784F'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reproduces independently computed Iccid Faker anchors and seed wrapping', function (): void {
    expect(class_exists(Iccid::class))->toBeTrue();
    foreach ([0 => '8929901012345678905', 1 => '8929901023456789019', 2 => '8929901023456789019', 7 => '8929901012345678905', 42 => '8929901023456789019', -1 => '8929901023456789019'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Iccid::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Iccid::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($canonical);
    }
});
