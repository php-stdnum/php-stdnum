<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Global\Eui48;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Global Eui48 representations and boundaries', function (): void {
    expect(class_exists(Eui48::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-eui48.json');
    expect($rows)->toHaveCount(294);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Eui48::check($row['input']))->toBe($reason)
            ->and(Eui48::isValid($row['input']))->toBe($row['valid']);
        if ($row['valid']) {
            expect(Eui48::parse($row['input'])->compact())->toBe(strtoupper(str_replace([':', '-', '.'], '', $row['input'])));
        }
    }
    expect(Eui48::corroboration())->toBe([]);
});

it('preserves canonical Global Eui48 text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Eui48::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Eui48::class, '00005E0053FF', '00:00:5e:00:53:ff', '02005E0053FF', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Eui48::parse('00005E0053FF'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('selects Eui48 documentation specimens reproducibly', function (): void {
    expect(class_exists(Eui48::class))->toBeTrue();
    foreach ([0 => '00005E005344', 1 => '00005E0053A0', 2 => '00005E0053BB', 7 => '00005E005302', 42 => '00005E005399', -1 => '00005E0053E5', 307 => '00005E005300', 43 => '00005E0053FF'] as $seed => $expected) {
        expect(Outcome::of(fn () => Eui48::fake(seed: $seed)->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => Eui48::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-01-01'))->compact()))->toBe($expected);
    }
});
