<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\MK\Edb;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Edb field and its boundaries', function (): void {
    expect(class_exists(Edb::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/mk-edb.json');
    expect($rows)->toHaveCount(67);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $canonical = str_starts_with($row['input'], 'MK') ? substr($row['input'], 2) : $row['input'];
        $expected = $row['valid'] ? $canonical : null;
        expect(Outcome::of(fn () => Edb::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Edb::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Edb::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Edb::corroboration())->toBe([])
        ->and(method_exists(Edb::class, 'fake'))->toBeTrue();
});

it('preserves the Edb field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Edb::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Edb::class, '0000000000042', 'MK0000000000042', '00000000000X2', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Edb::parse('0000000000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
