<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\NL\Onderwijsnummer;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Onderwijsnummer field and its boundaries', function (): void {
    expect(class_exists(Onderwijsnummer::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/nl-onderwijsnummer.json');
    expect($rows)->toHaveCount(133);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Onderwijsnummer::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Onderwijsnummer::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Onderwijsnummer::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Onderwijsnummer::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Onderwijsnummer::class, 'fake'))->toBeTrue();
});

it('preserves the Onderwijsnummer field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Onderwijsnummer::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Onderwijsnummer::class, '000000031', '000000031', '000000032', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Onderwijsnummer::parse('000000031'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
