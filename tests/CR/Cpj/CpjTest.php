<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CR\Cpj;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Cpj field and its boundaries', function (): void {
    expect(class_exists(Cpj::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cr-cpj.json');
    expect($rows)->toHaveCount(77);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => Cpj::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Cpj::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cpj::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Cpj::corroboration())->toBe([])
        ->and(method_exists(Cpj::class, 'fake'))->toBeTrue();
});

it('preserves the Cpj field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Cpj::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cpj::class, '3101A00001', '3-101-A00001', '31-01-A00001', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Cpj::parse('3-101-A00001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
