<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SV\Nit;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Nit field and its boundaries', function (): void {
    expect(class_exists(Nit::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/sv-nit.json');
    expect($rows)->toHaveCount(46);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => Nit::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nit::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nit::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nit::corroboration())->toBe([])
        ->and(method_exists(Nit::class, 'fake'))->toBeTrue();
});

it('preserves the Nit field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nit::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nit::class, '00003112999991', '0000-311299-999-1', '000X3112999991', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nit::parse('0000-311299-999-1'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
