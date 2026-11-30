<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TT\Bir;

it('validates the qualified Bir field and its boundaries', function (): void {
    expect(class_exists(Bir::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tt-bir.json');
    expect($rows)->toHaveCount(39);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_pad($row['input'], 10, '0', STR_PAD_LEFT) : null;
        expect(Outcome::of(fn () => Bir::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Bir::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Bir::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Bir::corroboration())->toBe([])
        ->and(method_exists(Bir::class, 'fake'))->toBeTrue();
});

it('preserves the Bir field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Bir::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Bir::class, '0000000042', '0000042', '000000004X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Bir::parse('0000000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
