<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\LI\Peid;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Peid field and its boundaries', function (): void {
    expect(class_exists(Peid::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/li-peid.json');
    expect($rows)->toHaveCount(57);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Peid::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Peid::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Peid::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Peid::corroboration())->toBe([])
        ->and(method_exists(Peid::class, 'fake'))->toBeTrue();
});

it('preserves the Peid field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Peid::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Peid::class, '000000000017', '000000000017', '00000000001X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Peid::parse('000000000017'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
