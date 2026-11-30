<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\EU\Oss;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the three special-scheme fields and issuing jurisdictions', function (): void {
    expect(class_exists(Oss::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/eu-oss.json');
    expect($rows)->toHaveCount(137);
    foreach ($rows as $row) {
        $input = $row['input'];
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Oss::check($input)))->toBe($reason)
            ->and(Outcome::of(fn () => Oss::isValid($input)))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Oss::tryParse($input)?->compact()))->toBe($row['valid'] ? $input : null);
    }
    expect(Oss::corroboration())->toBe([Corroboration::RegionTable])
        ->and(method_exists(Oss::class, 'fake'))->toBeTrue();
});

it('protects OSS registrations and distinguishes the intermediary role', function (): void {
    expect(class_exists(Oss::class))->toBeTrue();
    foreach (['EU040000173', 'IM0400000173', 'IN0400000173'] as $canonical) {
        expect(Outcome::of(fn () => Disclosure::verify(Oss::class, $canonical, $canonical, $canonical.'X', GenericInvalidReason::InvalidFormat)))->toBeNull();
        $number = Oss::parse($canonical);
        expect($number->kinds())->toBe(str_starts_with($canonical, 'IN') ? [Kind::Tax] : [Kind::Tax, Kind::Vat]);
        $properties = array_values((array) $number);
        expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
    }
});
