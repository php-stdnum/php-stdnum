<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CR\Dimex;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Dimex field and its boundaries', function (): void {
    expect(class_exists(Dimex::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cr-dimex.json');
    expect($rows)->toHaveCount(50);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Dimex::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Dimex::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Dimex::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Dimex::corroboration())->toBe([])
        ->and(method_exists(Dimex::class, 'fake'))->toBeTrue();
});

it('preserves the Dimex field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Dimex::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Dimex::class, '10000000007', '10000000007', '1000000000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Dimex::parse('10000000007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
