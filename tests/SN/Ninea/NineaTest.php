<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SN\Ninea;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Ninea field and its boundaries', function (): void {
    expect(class_exists(Ninea::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/sn-ninea.json');
    expect($rows)->toHaveCount(58);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Ninea::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ninea::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ninea::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Ninea::corroboration())->toBe([])
        ->and(method_exists(Ninea::class, 'fake'))->toBeTrue();
});

it('preserves the Ninea field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Ninea::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ninea::class, '000000007', '000000007', '00000000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Ninea::parse('000000007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
