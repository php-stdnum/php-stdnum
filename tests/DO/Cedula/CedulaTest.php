<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DO\Cedula;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Cedula field and its boundaries', function (): void {
    expect(class_exists(Cedula::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/do-cedula.json');
    expect($rows)->toHaveCount(52);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => Cedula::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Cedula::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cedula::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Cedula::corroboration())->toBe([])
        ->and(method_exists(Cedula::class, 'fake'))->toBeTrue();
});

it('preserves the Cedula field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Cedula::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cedula::class, '00100000009', '001-0000000-9', '001-000000-09', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Cedula::parse('001-0000000-9'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
