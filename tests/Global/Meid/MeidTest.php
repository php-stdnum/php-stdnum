<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Meid;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the independent Meid corpus through its public entry points', function (): void {
    expect(class_exists(Meid::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-meid.json');
    expect($rows)->toHaveCount(207);
    foreach ($rows as $row) {
        $raw = $row['input'];
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Meid::check($raw)))->toBe($reason)
            ->and(Outcome::of(fn () => Meid::isValid($raw)))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Meid::tryParse($raw) !== null))->toBe($row['valid']);
    }
    expect(method_exists(Meid::class, 'fake'))->toBeFalse();
});

it('protects explicit and implicit Meid disclosures', function (): void {
    expect(class_exists(Meid::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Meid::class, 'AF0123450ABCDE', 'AF0123450ABCDE', 'AF0123450ABCDEF', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = (array) Meid::parse('AF0123450ABCDE');
    expect(array_values($properties)[0])->toBeInstanceOf(SensitiveParameterValue::class)
        ->and(Meid::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves the MEID fields and reports the evidence supplied with the input', function (): void {
    expect(class_exists(Meid::class))->toBeTrue();
    foreach (['af0123450abcde', 'AF 01 23 45 0A BC DE', 'urn:3gpp2:meid:AF012345-0ABCDE',
        '29360 87365 0070 3710', '293608736500703710', 'AF0123450ABCDEC', '2936087365007037100'] as $value) {
        $number = Meid::parse($value);
        $checked = in_array($value, ['AF0123450ABCDEC', '2936087365007037100'], true);
        expect($number->compact())->toBe('AF0123450ABCDE')
            ->and($number->corroborations())->toBe($checked ? [Corroboration::Checksum] : []);
    }
    // Annex B: for A0000000000008 the hex digit sum is 10 + 1 (twice 8 = 0x10).
    // Its 18-digit decimal rendering has weighted decimal digit sum 43.
    foreach (['A00000000000085', '2684354560000000087'] as $printed) {
        expect(Outcome::of(fn () => Meid::parse($printed)->compact()))->toBe('A0000000000008');
    }
    foreach (['429496729516777215' => 'FFFFFFFFFFFFFF', '268435456000000000' => 'A0000000000000',
        '293608736500000001' => 'AF012345000001'] as $decimal => $canonical) {
        expect(Meid::parse((string) $decimal)->value())->toBe($canonical);
    }
});
