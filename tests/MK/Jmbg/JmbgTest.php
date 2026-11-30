<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\MK\Jmbg;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified MK Jmbg field and its boundaries', function (): void {
    expect(class_exists(Jmbg::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/mk-jmbg.json');
    expect($rows)->toHaveCount(73);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Jmbg::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Jmbg::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Jmbg::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Jmbg::corroboration())->toBe([Corroboration::EmbeddedDate, Corroboration::RegionTable])
        ->and(method_exists(Jmbg::class, 'fake'))->toBeTrue();
});

it('preserves the MK Jmbg field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Jmbg::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Jmbg::class, '2902000414998', '2902000414998', '290200041499X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Jmbg::parse('2902000414998'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
