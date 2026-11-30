<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DZ\Nif;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Nif field and its boundaries', function (): void {
    expect(class_exists(Nif::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/dz-nif.json');
    expect($rows)->toHaveCount(97);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace([' ', '.'], '', $row['input']) : null;
        expect(Outcome::of(fn () => Nif::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nif::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nif::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nif::corroboration())->toBe([])
        ->and(method_exists(Nif::class, 'fake'))->toBeTrue();
});

it('preserves the Nif field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nif::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nif::class, '000000000000123', '0 000 00 0000001 23', '0-000-00-0000001-23', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nif::parse('0 000 00 0000001 23'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
