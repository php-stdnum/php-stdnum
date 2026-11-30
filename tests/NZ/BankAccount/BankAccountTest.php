<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\NZ\BankAccount;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks nz-bank-account against the authority examples and independent boundary fixtures', function (): void {
    expect(class_exists(BankAccount::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/nz-bank-account.json');
    expect($rows)->toHaveCount(1075);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(BankAccount::check($row['input']))->toBe($reason)
            ->and(BankAccount::isValid($row['input']))->toBe($row['valid']);
    }
});

it('preserves canonical nz-bank-account digits and protects disclosure surfaces', function (): void {
    expect(class_exists(BankAccount::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(BankAccount::class, '010902000683890000', '01-902-0068389-00', '01/0902/0068389/00', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $storage = array_values((array) BankAccount::parse('01-902-0068389-00'));
    expect($storage)->toHaveCount(1)->and($storage[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('normalizes domestic and IRD field widths without changing the account or suffix', function (): void {
    expect(class_exists(BankAccount::class))->toBeTrue();
    foreach (['01-902-0068389-00', '1-902-68389-0', '010902006838900', '0109020068389000', '010902000683890000'] as $spelling) {
        expect(BankAccount::parse($spelling)->compact())->toBe('010902000683890000');
    }
    expect(BankAccount::parse('31-0001-10000000-1000')->compact())->toBe('310001100000001000')
        ->and(BankAccount::parse('31-1-1-2')->compact())->toBe('310001000000010002');
    expect(BankAccount::parse('310010000000412')->compact())->toBe('310010000000040012')
        ->and(BankAccount::parse('3100100000004123')->compact())->toBe('310010000000040123');
});

it('applies the branch and suffix weights of the IRD A, E and G controls', function (): void {
    // Synthetic sparse fields isolate A's branch tens (7), E's base tens (3),
    // and G's suffix hundreds (3). The last digit completes each weighted sum.
    foreach ([
        ['01-0010-0000004-12', '01-0010-0000005-12'],
        ['09-0000-0000010-08', '09-0000-0000010-09'],
        ['26-2600-0000000-107', '26-2600-0000000-108'],
    ] as [$valid, $invalid]) {
        expect(BankAccount::check($valid))->toBeNull()
            ->and(BankAccount::check($invalid))->toBe(GenericInvalidReason::InvalidChecksum);
    }
});

it('credits only controls checked by the accepting branch', function (): void {
    expect(BankAccount::corroboration())->toBe([Corroboration::Checksum]);
    foreach (['01-902-0068389-00', '08-6523-1954512-001', '26-2600-0320871-032', '25-0-0-0'] as $input) {
        expect(BankAccount::parse($input)->corroborations())->toBe([Corroboration::Checksum]);
    }
    foreach (['31-1-1-2', '99-1-1-2', '26-2599-0320871-033'] as $input) {
        expect(BankAccount::parse($input)->corroborations())->toBe([]);
    }
});
