<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AD\Nrt;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Nrt field and its boundaries', function (): void {
    expect(class_exists(Nrt::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ad-nrt.json');
    expect($rows)->toHaveCount(92);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? strtoupper(str_replace(['-', ' ', '–'], '', $row['input'])) : null;
        expect(Outcome::of(fn () => Nrt::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nrt::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nrt::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nrt::corroboration())->toBe([])
        ->and(method_exists(Nrt::class, 'fake'))->toBeTrue();
});

it('preserves the Nrt field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nrt::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nrt::class, 'F099999G', 'F - 099999 - G', 'F-09999X-G', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nrt::parse('F - 099999 - G'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
