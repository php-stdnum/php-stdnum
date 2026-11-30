<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\GT\Nit;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the issuer-derived conventional NIT vectors', function (): void {
    expect(class_exists(Nit::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/gt-nit.json');
    expect($rows)->toHaveCount(155);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Nit::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nit::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nit::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Nit::corroboration())->toBe([])
        ->and(method_exists(Nit::class, 'fake'))->toBeTrue();
});

it('preserves conventional NIT explicitly and protects its implicit disclosure', function (): void {
    expect(class_exists(Nit::class))->toBeTrue();
    foreach (['00-1' => '001', ' 0.0.12 - k . ' => '0012K', '.1 ._ K .' => '1K', '2225555-9' => '22255559'] as $spelling => $canonical) {
        expect(Outcome::of(fn () => Nit::parse((string) $spelling)->compact()))->toBe($canonical);
    }
    expect(Outcome::of(fn () => Disclosure::verify(Nit::class, '0012K', ' 0.0.12 - k . ', '12-K0', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nit::parse(' 0.0.12 - k . '));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
