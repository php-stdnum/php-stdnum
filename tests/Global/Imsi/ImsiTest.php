<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Imsi;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Global Imsi representations and boundaries', function (): void {
    expect(class_exists(Imsi::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-imsi.json');
    expect($rows)->toHaveCount(47);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Imsi::check($row['input']))->toBe($reason)
            ->and(Imsi::isValid($row['input']))->toBe($row['valid']);
        if ($row['valid']) {
            expect(Outcome::of(fn () => Imsi::parse($row['input'])->compact()))->toBe($row['input']);
        }
    }
    expect(Imsi::corroboration())->toBe([]);
});

it('preserves canonical Global Imsi text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Imsi::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Imsi::class, '001010123456789', '001010123456789', '00101012345678X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Imsi::parse('001010123456789'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('selects Imsi documentation specimens reproducibly', function (): void {
    expect(class_exists(Imsi::class))->toBeTrue();
    foreach ([14 => '001010123456789', 1 => '001010011223344', 0 => '001010123456789', 2 => '001010011223344', 7 => '001010123456789', 42 => '001010011223344', -1 => '001010011223344'] as $seed => $expected) {
        expect(Outcome::of(fn () => Imsi::fake(seed: $seed)->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => Imsi::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($expected);
    }
});
