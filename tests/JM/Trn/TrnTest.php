<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\JM\Trn;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Trn field and its boundaries', function (): void {
    expect(class_exists(Trn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/jm-trn.json');
    expect($rows)->toHaveCount(46);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => Trn::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Trn::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Trn::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Trn::corroboration())->toBe([])
        ->and(method_exists(Trn::class, 'fake'))->toBeTrue();
});

it('preserves the Trn field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Trn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Trn::class, '000000042', '000-000-042', '00000004X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Trn::parse('000000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
