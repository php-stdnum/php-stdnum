<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\ZA\Idnr;

beforeEach(function (): void {
    expect(class_exists(Idnr::class))->toBeTrue();
});

it('checks the SARS national ID worked example, its grouped spelling and independent mod-ten vectors', function (): void {
    // SARS MSC Appendix L, p. 149. The remaining numbers are arithmetic constructions
    // from its worked column formula, including doubling exactly five and a year-00 leap day.
    foreach (['800101 5009 087', '0002290000195', '0402294999105', '9912315000171', '0402290000007', '0505055505059', '0402290000130'] as $input) {
        expect(Idnr::check($input))->toBeNull()
            ->and(Outcome::of(fn () => Idnr::parse($input)->compact()))->toBe(str_replace(' ', '', $input));
    }
    expect(Idnr::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Idnr::class, 'fake'))->toBeTrue();
});

it('distinguishes impossible dates, citizenship codes and incorrect national ID check digits', function (): void {
    foreach (['0402300000005', '0102290000003', '9913320000180', '0000000000000'] as $input) {
        expect(Idnr::check($input))->toBe(Reason::InvalidDate);
    }
    foreach (range(2, 9) as $code) {
        expect(Idnr::check('0002290000'.$code.'03'))->toBe(Reason::InvalidComponent);
    }
    foreach (str_split('012345689') as $digit) {
        expect(Idnr::check('800101500908'.$digit))->toBe(Reason::InvalidChecksum);
    }
    expect(Idnr::check('0505055505050'))->toBe(Reason::InvalidChecksum);
});

it('bounds national ID separators and protects explicit disclosure', function (): void {
    foreach (['', '800101-5009-087', '80010 15009 087', '800101 500 9087', '800101 5009 87', '800101 5009 0087', '800101  5009 087', '800101500908X', "8001015009087\n", '８００１０１５００９０８７'] as $bad) {
        expect(Idnr::check($bad))->toBe(Reason::InvalidFormat);
    }
    foreach (['800101500908', '80010150090870', str_repeat('0', 128)] as $bad) {
        expect(Idnr::check($bad))->toBe(Reason::InvalidLength);
    }
    expect(Idnr::check(str_repeat('!', 129)))->toBe(InputRejection::TooLarge);
    expect(Outcome::of(fn () => Disclosure::verify(Idnr::class, '8001015009087', '800101 5009 087', '8001015009086', Reason::InvalidChecksum)))->toBeNull();
});

it('distinguishes a non-leap 02 year from the leap-year suffix 20 before accepting the SARS control', function (): void {
    // The Appendix L control is correct. February 29 cannot occur in a year ending in 02.
    expect(Idnr::check('0202292468081'))->toBe(Reason::InvalidDate);
});
