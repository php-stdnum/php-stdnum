<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\ES\Cae;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Cae field and its boundaries', function (): void {
    expect(class_exists(Cae::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/es-cae.json');
    expect($rows)->toHaveCount(89);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Cae::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Cae::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cae::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Cae::corroboration())->toBe([])
        ->and(method_exists(Cae::class, 'fake'))->toBeTrue();
});

it('preserves the Cae field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Cae::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cae::class, 'ES00001C1007Q', 'ES00001C1007Q', 'ES00001C10070', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Cae::parse('ES00001C1007Q'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
