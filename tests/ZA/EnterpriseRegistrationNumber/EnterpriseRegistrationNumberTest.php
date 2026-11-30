<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\ZA\EnterpriseRegistrationNumber;
use Stdnum\ZA\EnterpriseRegistrationNumberFormat;

it('applies the source-qualified EnterpriseRegistrationNumber representations and boundaries', function (): void {
    expect(class_exists(EnterpriseRegistrationNumber::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/za-enterprise-registration-number.json');
    expect($rows)->toHaveCount(66);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(EnterpriseRegistrationNumber::check($row['input']))->toBe($reason)
            ->and(EnterpriseRegistrationNumber::isValid($row['input']))->toBe($row['valid']);
    }
    expect(EnterpriseRegistrationNumber::corroboration())->toBe([])
        ->and(is_subclass_of(EnterpriseRegistrationNumber::class, Fakeable::class))->toBeTrue();
});

it('protects the EnterpriseRegistrationNumber across implicit disclosure surfaces', function (): void {
    expect(class_exists(EnterpriseRegistrationNumber::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(EnterpriseRegistrationNumber::class, '200500001907', '2005/000019/07', '2005/000019-07', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) EnterpriseRegistrationNumber::parse('2005/000019/07'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('retains historical registration numbers without converting the assigned identity', function (): void {
    expect(class_exists(EnterpriseRegistrationNumber::class))->toBeTrue();
    foreach ([
        ['2005-000019-07', '200500001907', '2005/000019/07'],
        ['03/00042/07', '030004207', '03/00042/07'],
        ['ck03/00042/23', 'CK030004223', 'CK03/00042/23'],
    ] as [$input, $compact, $printed]) {
        $number = EnterpriseRegistrationNumber::parse($input);
        expect($number->compact())->toBe($compact)
            ->and($number->format(EnterpriseRegistrationNumberFormat::Separated))->toBe($printed);
    }
});
