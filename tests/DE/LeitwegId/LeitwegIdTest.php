<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\DE\LeitwegId;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the version two routing components and the complete ISO 7064 word', function (): void {
    expect(class_exists(LeitwegId::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/de-leitweg-id.json');
    expect($rows)->toHaveCount(367);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(LeitwegId::check($row['input']))->toBe($reason)
            ->and(LeitwegId::isValid($row['input']))->toBe($row['valid']);
    }
    expect(LeitwegId::corroboration())->toBe([Corroboration::Checksum, Corroboration::RegionTable]);
});

it('preserves significant zeros, separators and recipient spelling while masking a Leitweg-ID', function (): void {
    expect(class_exists(LeitwegId::class))->toBeTrue();
    foreach (['04011000-1234512345-06', '99661-webServiceOzg-28'] as $value) {
        expect(Outcome::of(fn () => Disclosure::verify(LeitwegId::class, $value, $value, '99661-webServiceOzg-29', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    }
    $stored = array_values((array) LeitwegId::parse('99661-WEBSERVICEOZG-28'));
    expect($stored)->toHaveCount(1)->and($stored[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('draws only the KoSIT worked example and the federal test receiver', function (): void {
    expect(class_exists(LeitwegId::class))->toBeTrue();
    foreach ([0 => '04011000-1234512345-06', 1 => '99661-WEBSERVICEOZG-28', 7 => '04011000-1234512345-06', 42 => '99661-WEBSERVICEOZG-28', -1 => '99661-WEBSERVICEOZG-28'] as $seed => $canonical) {
        expect(Outcome::of(fn () => LeitwegId::fake(seed: $seed)->compact()))->toBe($canonical)
            ->and(Outcome::of(fn () => LeitwegId::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2000-01-01'))->compact()))->toBe($canonical);
    }
});
