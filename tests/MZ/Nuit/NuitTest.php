<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\MZ\Nuit;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Nuit field and its boundaries', function (): void {
    expect(class_exists(Nuit::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/mz-nuit.json');
    expect($rows)->toHaveCount(64);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $canonical = str_replace(' ', '', $row['input']);
        $expected = $row['valid'] ? $canonical : null;
        expect(Outcome::of(fn () => Nuit::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Nuit::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Nuit::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Nuit::corroboration())->toBe([])
        ->and(method_exists(Nuit::class, 'fake'))->toBeTrue();
});

it('preserves the Nuit field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Nuit::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nuit::class, '000000042', '000 000 042', '0000000X2', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nuit::parse('000000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
