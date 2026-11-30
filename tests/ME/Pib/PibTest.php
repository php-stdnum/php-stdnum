<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\ME\Pib;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Pib field and its boundaries', function (): void {
    expect(class_exists(Pib::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/me-pib.json');
    expect($rows)->toHaveCount(41);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Pib::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Pib::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Pib::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Pib::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Pib::class, 'fake'))->toBeTrue();
});

it('preserves the Pib field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Pib::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Pib::class, '00000007', '00000007', '0000000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Pib::parse('00000007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('reports the ISO 7064 control only for matching PIBs across both generations', function (): void {
    expect(Pib::parse('00000007'))->toBeInstanceOf(BranchCorroborated::class);
    foreach (['00000007', '00000015', '02010651'] as $synthetic) {
        expect(Pib::parse($synthetic)->corroborations())->toBe([Corroboration::Checksum]);
    }
    foreach (['02010658', '91806031', '00000008'] as $withoutIsoMatch) {
        expect(Pib::parse($withoutIsoMatch)->corroborations())->toBe([]);
    }
});
