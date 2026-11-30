<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Bsb;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks au-bsb against the authority examples and independent boundary fixtures', function (): void {
    expect(class_exists(Bsb::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/au-bsb.json');
    expect($rows)->toHaveCount(28);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Bsb::check($row['input']))->toBe($reason)
            ->and(Bsb::isValid($row['input']))->toBe($row['valid']);
    }
});

it('preserves canonical au-bsb fields and protects disclosure surfaces', function (): void {
    expect(class_exists(Bsb::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Bsb::class, '012345', '012-345', '012/345', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $storage = array_values((array) Bsb::parse('012-345'));
    expect($storage)->toHaveCount(1)->and($storage[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
