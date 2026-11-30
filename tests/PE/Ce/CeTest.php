<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\PE\Ce;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Ce field and its boundaries', function (): void {
    expect(class_exists(Ce::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/pe-ce.json');
    expect($rows)->toHaveCount(47);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Ce::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ce::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ce::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Ce::corroboration())->toBe([])
        ->and(method_exists(Ce::class, 'fake'))->toBeTrue();
});

it('preserves the Ce field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Ce::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ce::class, '000000042', '000000042', '000-000-042', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Ce::parse('000000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
