<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\MU\Nid;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Nid field and its boundaries', function (): void {
    expect(class_exists(Nid::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/mu-nid.json');
    expect($rows)->toHaveCount(57);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? strtoupper($row['input']) : null;
        expect(Outcome::of(fn () => Nid::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nid::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nid::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nid::corroboration())->toBe([])
        ->and(method_exists(Nid::class, 'fake'))->toBeTrue();
});

it('preserves the Nid field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nid::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nid::class, 'Q290200000000Z', 'q290200000000z', 'Q290X00000000Z', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nid::parse('q290200000000z'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
