<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AL\Nipt;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Nipt field and its boundaries', function (): void {
    expect(class_exists(Nipt::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/al-nipt.json');
    expect($rows)->toHaveCount(77);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Nipt::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nipt::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nipt::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nipt::corroboration())->toBe([])
        ->and(method_exists(Nipt::class, 'fake'))->toBeTrue();
});

it('preserves the Nipt field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nipt::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nipt::class, 'J12345678N', 'J12345678N', 'J12345678n', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nipt::parse('J12345678N'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
