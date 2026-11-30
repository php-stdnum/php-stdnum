<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\JM\Passport;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the Jamaican ordinary passport number and its boundaries', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/jm-passport.json');
    expect($rows)->toHaveCount(72);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Passport::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Passport::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Passport::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Passport::corroboration())->toBe([])
        ->and(method_exists(Passport::class, 'fake'))->toBeTrue();
});

it('preserves the Jamaican ordinary passport number under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Passport::class, 'A0000042', 'A0000042', 'A00000042', GenericInvalidReason::InvalidLength)))->toBeNull();
    $properties = array_values((array) Passport::parse('A0000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
