<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\JP\CorporateNumber;
use Stdnum\JP\InvoiceRegistrationNumber;
use Stdnum\JP\InvoiceRegistrationNumberFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('accepts the NTA invoice and receipt examples and preserves the thirteen-digit body', function (): void {
    // NTA Q&A 18 and Japan Invoice System, sample qualified invoice and simplified receipt.
    $invoice = 'T1234567890123';
    $receipt = 'T2345678901234';
    expect(class_exists(InvoiceRegistrationNumber::class) ? Outcome::of(fn () => InvoiceRegistrationNumber::tryParse($invoice)?->compact()) : null)->toBe($invoice);
    foreach ([
        $invoice => $invoice,
        'T-1234567890123' => $invoice,
        'Ｔ－１２３４５６７８９０１２３' => $invoice,
        'Ｔ2345678901234' => $receipt,
        'T-２345678901234' => $receipt,
        'T0000000000000' => 'T0000000000000',
        'T-0000000000007' => 'T0000000000007',
    ] as $printed => $expected) {
        expect(InvoiceRegistrationNumber::check($printed))->toBeNull()
            ->and(InvoiceRegistrationNumber::isValid($printed))->toBeTrue()
            ->and(Outcome::of(fn () => InvoiceRegistrationNumber::tryParse($printed)?->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => InvoiceRegistrationNumber::parse($printed)->format(InvoiceRegistrationNumberFormat::Separated)))
            ->toBe('T-'.substr($expected, 1));
    }
    expect(CorporateNumber::isValid(substr($invoice, 1)))->toBeFalse()
        ->and(InvoiceRegistrationNumber::corroboration())->toBe([]);
});

it('distinguishes documented invoice spellings from other tax and Unicode inputs', function (): void {
    expect(class_exists(InvoiceRegistrationNumber::class))->toBeTrue();
    foreach (['', 'T', 't1234567890123', '0123456789012', 'Ｔ１２-３４５６７８９０１２３',
        'T--1234567890123', 'T 1234567890123', 'T—1234567890123', 'T123456789012٣',
        'Ｔー１２３４５６７８９０１２３', 'T⓪123456789012', "T1234567890123\0", "T1234567890123\n",
        ' T1234567890123', "T123456789012\xFF"] as $malformed) {
        expect(InvoiceRegistrationNumber::check($malformed))->toBe(Reason::InvalidFormat)
            ->and(InvoiceRegistrationNumber::isValid($malformed))->toBeFalse()
            ->and(InvoiceRegistrationNumber::tryParse($malformed))->toBeNull();
    }
    foreach (['T123456789012', 'Ｔ－１２３４５６７８９０１２３４', 'T'.str_repeat('0', 127)] as $wrongLength) {
        expect(InvoiceRegistrationNumber::check($wrongLength))->toBe(Reason::InvalidLength);
    }
    expect(InvoiceRegistrationNumber::check('T'.str_repeat('0', 128)))->toBe(InputRejection::TooLarge);
});

it('protects invoice registrations while allowing intentional raw or printed disclosure', function (): void {
    expect(class_exists(InvoiceRegistrationNumber::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(InvoiceRegistrationNumber::class, 'T1234567890123', 'Ｔ－１２３４５６７８９０１２３', 'B1234567890123', Reason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) InvoiceRegistrationNumber::parse('T1234567890123'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('draws only the two NTA illustrative invoice registrations in publication order', function (): void {
    expect(class_exists(InvoiceRegistrationNumber::class))->toBeTrue();
    // Independent first mulberry32 draw, split at 0.5 in brochure order.
    foreach ([14 => 'T1234567890123', 0 => 'T1234567890123', 7 => 'T1234567890123',
        42 => 'T2345678901234', 1 => 'T2345678901234', -1 => 'T2345678901234'] as $seed => $expected) {
        expect(Outcome::of(fn () => InvoiceRegistrationNumber::fake(seed: $seed)->compact()))->toBe($expected)
            ->and(Outcome::of(fn () => InvoiceRegistrationNumber::fake(seed: $seed + 4294967296, now: new DateTimeImmutable('2001-03-07'))->value()))->toBe($expected);
    }
    mt_srand(121);
    $seed = mt_rand(0, 0x7FFFFFFF);
    $next = mt_rand();
    mt_srand(121);
    expect(InvoiceRegistrationNumber::fake()->compact())->toBe(InvoiceRegistrationNumber::fake(seed: $seed)->compact())
        ->and(mt_rand())->toBe($next);
});
