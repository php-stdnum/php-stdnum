<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\UY\Nie;

it('validates the qualified Nie field and its boundaries', function (): void {
    expect(class_exists(Nie::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/uy-nie.json');
    expect($rows)->toHaveCount(51);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Nie::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nie::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nie::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nie::corroboration())->toBe([])
        ->and(method_exists(Nie::class, 'fake'))->toBeTrue();
});

it('preserves the Nie field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nie::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nie::class, '900000427', '900000427', '800000427', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Nie::parse('900000427'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
