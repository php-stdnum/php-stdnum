<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\CZ\BankAccount;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('counts nonzero digits in the Czech main field before considering its control', function (): void {
    expect(BankAccount::check('19/0007'))->toBeNull()
        ->and(BankAccount::check('10/1000'))->toBe(GenericInvalidReason::InvalidComponent);
});

it('completes both Czech components when the missing units would be ten', function (): void {
    // Each expected field was built by the independent ČNB polynomial in
    // tests/Faker/Arithmetic/build-expectations.py. Each component exercises
    // a zero and a positive penultimate digit before the adjustment.
    foreach ([
        6 => ['525747', '0023435461', '6631'],
        13 => ['566311', '3601171626', '0705'],
        14 => ['447953', '4258096618', '5107'],
        116 => ['956918', '8767798755', '3339'],
    ] as $seed => [$prefix, $main, $bank]) {
        $expected = $prefix.$main.$bank;
        expect(BankAccount::check($expected))->toBeNull();
        expect(Outcome::of(fn () => BankAccount::fake(seed: $seed)->compact()))->toBe($expected);
    }
    expect(BankAccount::corroboration())->toBe([Corroboration::Checksum]);
});

it('checks cz-bank-account against the authority examples and independent boundary fixtures', function (): void {
    expect(class_exists(BankAccount::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cz-bank-account.json');
    expect($rows)->toHaveCount(266);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(BankAccount::check($row['input']))->toBe($reason)
            ->and(BankAccount::isValid($row['input']))->toBe($row['valid']);
    }
});

it('preserves canonical cz-bank-account fields and protects disclosure surfaces', function (): void {
    expect(class_exists(BankAccount::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(BankAccount::class, '00001900001234570710', '19-123457/0710', '19/123457/0710', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $storage = array_values((array) BankAccount::parse('19-123457/0710'));
    expect($storage)->toHaveCount(1)->and($storage[0])->toBeInstanceOf(SensitiveParameterValue::class);
});


it('pads both national components independently and retains the four-digit bank code', function (): void {
    expect(class_exists(BankAccount::class))->toBeTrue();
    foreach (['19/0007', '000019/0007', '000000-0000000019/0007', '0-19/0007'] as $spelling) {
        expect(BankAccount::parse($spelling)->value())->toBe('00000000000000190007');
    }
    expect(BankAccount::parse('19-19/0007')->compact())->toBe('00001900000000190007');
});
