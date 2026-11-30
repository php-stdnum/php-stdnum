<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\NG\Rc;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Rc representations and boundaries', function (): void {
    expect(class_exists(Rc::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ng-rc.json');
    expect($rows)->toHaveCount(56);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Rc::check($row['input']))->toBe($reason)
            ->and(Rc::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Rc::corroboration())->toBe([])
        ->and(is_subclass_of(Rc::class, Fakeable::class))->toBeTrue();
});

it('protects the Rc across implicit disclosure surfaces', function (): void {
    expect(class_exists(Rc::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Rc::class, '0000049', 'rc 0000049', 'BN0000049', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Rc::parse('rc 0000049'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('preserves the seeded seven-position certificate spelling across interior draws', function (): void {
    // The independent commercial lexical reference includes a padded signed-seed case.
    foreach ([-42 => '0886306', 3 => '7202267', 42 => '6011037'] as $seed => $expected) {
        expect(Rc::fake(seed: $seed)->compact() === $expected)->toBeTrue();
    }
});
