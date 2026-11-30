<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\NO\Kontonummer;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks no-kontonummer against the authority examples and independent boundary fixtures', function (): void {
    expect(class_exists(Kontonummer::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/no-kontonummer.json');
    expect($rows)->toHaveCount(326);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Kontonummer::check($row['input']))->toBe($reason)
            ->and(Kontonummer::isValid($row['input']))->toBe($row['valid']);
    }
});

it('preserves canonical no-kontonummer digits and protects disclosure surfaces', function (): void {
    expect(class_exists(Kontonummer::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Kontonummer::class, '12341056789', '1234.10.56789', '1234-10-56789', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $storage = array_values((array) Kontonummer::parse('1234.10.56789'));
    expect($storage)->toHaveCount(1)->and($storage[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('credits only controls checked by the accepting branch', function (): void {
    expect(Kontonummer::corroboration())->toBe([Corroboration::Checksum]);
    foreach (['1234.10.56789', '0000.90.00003'] as $input) {
        expect(Kontonummer::parse($input)->corroborations())->toBe([Corroboration::Checksum]);
    }
    foreach (['0000.00.00000', '0000.00.00001'] as $input) {
        expect(Kontonummer::parse($input)->corroborations())->toBe([]);
    }
});
