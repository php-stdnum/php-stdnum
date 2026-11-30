<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\PK\Cnic;
use Stdnum\PK\Ntn;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('recognizes the FBR-issued NTN and SBP reporting forms and separates the CNIC tax route', function (): void {
    expect(class_exists(Ntn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/pk-ntn.json');
    expect($rows)->toHaveCount(36);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Ntn::check($row['input']))->toBe($reason)
            ->and(Ntn::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Cnic::isValid('12345-1234567-0'))->toBeTrue()
        ->and(Ntn::isValid('12345-1234567-0'))->toBeFalse()
        ->and(Ntn::corroboration())->toBe([])
        ->and(method_exists(Ntn::class, 'fake'))->toBeTrue();
});

it('retains the seven-place NTN supplied to Iris when a reporting suffix is present', function (): void {
    expect(class_exists(Ntn::class))->toBeTrue();
    expect(Outcome::of(fn () => Ntn::parse('a123456-7')->value()))->toBe('a123456');
    foreach (['0123456', '0123456-7', '01234567', '0123456-0', '01234560'] as $value) {
        expect(Outcome::of(fn () => Ntn::parse($value)->compact()))->toBe('0123456');
    }
});

it('masks NTN and redacts the value in every native failure', function (): void {
    expect(class_exists(Ntn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ntn::class, '0123456', '0123456-7', '01234@6', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(array_values((array) Ntn::parse('1234567')))->toHaveCount(1)
        ->and(array_values((array) Ntn::parse('1234567'))[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
