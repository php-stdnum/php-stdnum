<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AE\Trn;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the complete UAE TRN field independently of VAT invoice rules and the TIN', function (): void {
    expect(class_exists(Trn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ae-trn.json');
    expect($rows)->toHaveCount(26);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Trn::check($row['input']))->toBe($reason)
            ->and(Trn::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Trn::corroboration())->toBe([]);
});

it('keeps every TRN position on explicit disclosure and redacts its other surfaces', function (): void {
    expect(class_exists(Trn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Trn::class, '001234567890000', '001234567890000', '1234567890', GenericInvalidReason::InvalidLength)))->toBeNull();
    $stored = array_values((array) Trn::parse('001234567890000'));
    expect($stored)->toHaveCount(1)->and($stored[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('draws only the seller and buyer TRNs in the Ministry of Finance sample invoice', function (): void {
    expect(class_exists(Trn::class))->toBeTrue();
    // Seeds 14 and 1 distinguish the two halves from a three-way or shifted draw.
    foreach ([14 => '123456789012003', 1 => '124578091212003', 0 => '123456789012003', 7 => '123456789012003', 42 => '124578091212003', -1 => '124578091212003'] as $seed => $canonical) {
        expect(Outcome::of(fn () => Trn::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => Trn::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2000-01-01'))->compact()))->toBe($canonical);
    }
});
