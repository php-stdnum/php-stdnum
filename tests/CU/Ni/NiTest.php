<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CU\Ni;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Ni field and its boundaries', function (): void {
    expect(class_exists(Ni::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cu-ni.json');
    expect($rows)->toHaveCount(51);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Ni::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ni::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ni::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Ni::corroboration())->toBe([])
        ->and(method_exists(Ni::class, 'fake'))->toBeTrue();
});

it('preserves the Ni field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Ni::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ni::class, '00133190001', '00133190001', '0013319000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Ni::parse('00133190001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
