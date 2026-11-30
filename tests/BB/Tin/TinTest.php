<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BB\Tin;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the BB TIN field and its boundaries', function (): void {
    expect(class_exists(Tin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/bb-tin.json');
    expect($rows)->toHaveCount(49);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Tin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Tin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Tin::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Tin::corroboration())->toBe([])
        ->and(method_exists(Tin::class, 'fake'))->toBeTrue();
});

it('preserves the BB TIN field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Tin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Tin::class, '1000000000042', '1000000000042', 'REG101364', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Tin::parse('1000000000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
