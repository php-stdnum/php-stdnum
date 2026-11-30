<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BcPst;
use Stdnum\CA\BcPstFormat;
use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified BcPst field and its boundaries', function (): void {
    expect(class_exists(BcPst::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ca-bc-pst.json');
    expect($rows)->toHaveCount(39);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => BcPst::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => BcPst::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => BcPst::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(BcPst::corroboration())->toBe([])
        ->and(is_subclass_of(BcPst::class, Fakeable::class))->toBeTrue();
});

it('preserves the BcPst field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(BcPst::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(BcPst::class, 'PST12345678', "PST-1234-5678", 'PST 1234 5678', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(BcPst::parse('PST12345678')->format(BcPstFormat::Separated))->toBe('PST-1234-5678');
    $properties = array_values((array) BcPst::parse('PST12345678'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
