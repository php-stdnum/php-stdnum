<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BY\Unp;
use Stdnum\Contract\BranchFaceted;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Unp field and its boundaries', function (): void {
    expect(class_exists(Unp::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/by-unp.json');
    expect($rows)->toHaveCount(47);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Unp::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Unp::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Unp::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(is_subclass_of(Unp::class, BranchFaceted::class))->toBeTrue()
        ->and(Unp::parse('BB9999999')->kinds())->toBe([Kind::Tax, Kind::Person])
        ->and(Unp::parse('123456789')->kinds())->toBe([Kind::Tax, Kind::Company, Kind::Person])
        ->and(Unp::corroboration())->toBe([])
        ->and(method_exists(Unp::class, 'fake'))->toBeTrue();
});

it('preserves the Unp field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Unp::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Unp::class, 'BB9999999', 'BB9999999', 'B19999999', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Unp::parse('BB9999999'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
