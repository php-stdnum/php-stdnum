<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BA\Jib;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Jib field and its boundaries', function (): void {
    expect(class_exists(Jib::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ba-jib.json');
    expect($rows)->toHaveCount(49);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Jib::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Jib::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Jib::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Jib::corroboration())->toBe([])
        ->and(method_exists(Jib::class, 'fake'))->toBeTrue();
});

it('preserves the Jib field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Jib::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Jib::class, '4200000000017', '4200000000017', '420000000001X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Jib::parse('4200000000017'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
