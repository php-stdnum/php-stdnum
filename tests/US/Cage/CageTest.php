<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\US\Cage;

it('applies the source-qualified Cage representations and boundaries', function (): void {
    expect(class_exists(Cage::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/us-cage.json');
    expect($rows)->toHaveCount(139);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Cage::check($row['input']))->toBe($reason)
            ->and(Cage::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Cage::corroboration())->toBe([])
        ->and(is_subclass_of(Cage::class, Fakeable::class))->toBeTrue();
});

it('preserves canonical Cage text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Cage::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cage::class, '0Q9Z0', '0q9z0', '0Q9ZA', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Cage::parse('0Q9Z0'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
