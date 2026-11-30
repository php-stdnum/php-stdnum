<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchFaceted;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\RO\Onrc;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Onrc representations and boundaries', function (): void {
    expect(class_exists(Onrc::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ro-onrc.json');
    expect($rows)->toHaveCount(159);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Onrc::check($row['input']))->toBe($reason)
            ->and(Onrc::isValid($row['input']))->toBe($row['valid']);
    }
    // The nationwide allocation began during 2024; the old year is inclusive.
    expect(Onrc::check('C7/00023/2024'))->toBeNull()
        ->and(Onrc::check('F2023000001008'))->toBe(GenericInvalidReason::InvalidComponent);
    expect(Onrc::corroboration())->toBe([]);
});

it('preserves canonical Onrc text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Onrc::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Onrc::class, 'J01/00019/91', 'j 01/00019/91', 'J01/00019/91!', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Onrc::parse('j 01/00019/91'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('uses the trade register section to distinguish legal entities and individual or family registrations', function (): void {
    foreach (['J01/00019/91', 'C2024000001006', 'F9/007/24', 'f2024000001009'] as $input) {
        $value = Onrc::parse($input);
        expect($value)->toBeInstanceOf(BranchFaceted::class)
            ->and($value->kinds())->toBe(strtoupper($input[0]) === 'F' ? [Kind::Company, Kind::Person] : [Kind::Company]);
    }
});
