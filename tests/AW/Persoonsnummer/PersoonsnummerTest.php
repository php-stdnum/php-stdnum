<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AW\Persoonsnummer;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Tin field and its boundaries', function (): void {
    expect(class_exists(Persoonsnummer::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/aw-persoonsnummer.json');
    expect($rows)->toHaveCount(43);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Persoonsnummer::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Persoonsnummer::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Persoonsnummer::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Persoonsnummer::corroboration())->toBe([])
        ->and(method_exists(Persoonsnummer::class, 'fake'))->toBeTrue();
});

it('preserves the Persoonsnummer field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Persoonsnummer::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Persoonsnummer::class, '0001234', '0001234', '000123X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Persoonsnummer::parse('0001234'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
