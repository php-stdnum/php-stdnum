<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CW\Crib;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified CRIB field and its boundaries', function (): void {
    expect(class_exists(Crib::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cw-crib.json');
    expect($rows)->toHaveCount(36);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Crib::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Crib::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Crib::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Crib::corroboration())->toBe([])
        ->and(method_exists(Crib::class, 'fake'))->toBeTrue();
});

it('preserves the CRIB field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Crib::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Crib::class, '123456789', '123456789', '12345678X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Crib::parse('123456789'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
