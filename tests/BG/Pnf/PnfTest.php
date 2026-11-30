<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BG\Pnf;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Pnf field and its boundaries', function (): void {
    expect(class_exists(Pnf::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/bg-pnf.json');
    expect($rows)->toHaveCount(46);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Pnf::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Pnf::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Pnf::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Pnf::corroboration())->toBe([])
        ->and(method_exists(Pnf::class, 'fake'))->toBeTrue();
});

it('preserves the Pnf field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Pnf::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Pnf::class, '0000000019', '0000000019', '00000000X9', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Pnf::parse('0000000019'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
