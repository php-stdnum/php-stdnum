<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\IS\Vsk;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the issuer-derived is-vsk vectors', function (): void {
    expect(class_exists(Vsk::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/is-vsk.json');
    expect($rows)->toHaveCount(73);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Vsk::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Vsk::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Vsk::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Vsk::corroboration())->toBe([]);
});

it('preserves is-vsk explicitly and protects its implicit disclosure', function (): void {
    expect(class_exists(Vsk::class))->toBeTrue();
    expect(Vsk::parse('IS00017')->compact())->toBe('00017')
        ->and(Vsk::parse('IS000017')->compact())->toBe('000017');
    expect(Outcome::of(fn () => Disclosure::verify(Vsk::class, '00017', 'IS00017', '000017!', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Vsk::parse('IS00017'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
