<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\PE\Cui;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Cui field and its boundaries', function (): void {
    expect(class_exists(Cui::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/pe-cui.json');
    expect($rows)->toHaveCount(52);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? substr($row['input'], 0, 8) : null;
        expect(Outcome::of(fn () => Cui::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Cui::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cui::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Cui::corroboration())->toBe([])
        ->and(method_exists(Cui::class, 'fake'))->toBeTrue();
});

it('preserves the Cui field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Cui::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cui::class, '00000017', '00000017-4', '000A0017', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Cui::parse('00000017-4'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reads the adjoining verifier letter on the historical ISO ID-02 DNI', function (): void {
    expect(Cui::tryParse('00000017B')?->compact())->toBe('00000017')
        ->and(Cui::tryParse('00000017-B')?->compact())->toBe('00000017')
        ->and(Cui::tryParse('000000174'))->toBeNull();
});
