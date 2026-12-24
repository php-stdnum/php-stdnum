<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\CZ\InvalidVatException;
use Stdnum\CZ\Vat;
use Stdnum\CZ\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CZ\Vat\TestVectors;

it('validates the anchors and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('accepts the two permissive divergences python-stdnum rejects (CZ VAT)', function (string $vat): void {
    // 90000005: dropped unsourced leading-9 rule; 612402960: structure-only leading-6.
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID_DIVERGENT);

it('normalizes separators, whitespace, the RČ slash and the CZ prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length (and the post-1953 9-digit era rule) as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong legal / RČ check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects an impossible embedded calendar date as InvalidDate', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('applies future-birth-date rule: a future-dated RČ is InvalidDate, but valid once now passes it', function (): void {
    $future = TestVectors::FUTURE; // decodes to 2030-01-01

    // Relative to the fixed 2026 reference the birth date is in the future.
    expect(Vat::check($future, TestVectors::reference()))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Vat::isValid($future, TestVectors::reference()))->toBeFalse();

    // Move the reference past the encoded date and it becomes valid (checksum + date OK).
    $after = new DateTimeImmutable('2031-01-01', new DateTimeZone('UTC'));
    expect(Vat::check($future, $after))->toBeNull()
        ->and(Vat::isValid($future, $after))->toBeTrue();
});

it('routes all three forms: 8-digit legal, 9-digit leading-6 special, 9/10-digit RČ', function (): void {
    expect(Vat::isValid('81716753'))->toBeTrue()   // legal entity (IČO check)
        ->and(Vat::isValid('612402963'))->toBeTrue()   // special leading-6 (structure-only)
        ->and(Vat::isValid('991231581'))->toBeTrue()   // 9-digit RČ (1899)
        ->and(Vat::isValid('7103194175'))->toBeTrue(); // 10-digit RČ (1971)
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('81716753');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('81716753')
        ->and($vat->compact())->toBe('81716753')
        ->and((string) $vat)->toBe('81716753')
        ->and($vat->jsonSerialize())->toBe('81716753');
});

it('preserves the national number under the CZ prefix', function (): void {
    $vat = new Vat('81716753', now: new DateTimeImmutable('2026-06-15'));
    $eu = Stdnum\EU\Vat::fromNational($vat, now: new DateTimeImmutable('2026-06-15'));

    expect($eu->prefix)->toBe('CZ')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('81716753');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('81716753');

    expect($vat->format())->toBe('81716753')
        ->and($vat->format(VatFormat::Raw))->toBe('81716753')
        ->and($vat->format(VatFormat::Masked))->toBe('*******3')
        ->and($vat->format(VatFormat::Separated))->toBe('CZ81716753');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('81716752'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('81716752'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('81716752');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('accepts the rodné-číslo remainder-10 cohort, as CZ\\Rc does', function (string $value): void {
    expect(Vat::check($value, now: TestVectors::reference()))->toBeNull();
})->with(TestVectors::REMAINDER_TEN_COHORT);

it('maps a computed IČO check value of 10 to the digit 0', function (string $value): void {
    expect(Vat::check($value))->toBeNull();
})->with(TestVectors::LEGAL_CHECK_TEN);

it('accepts any final digit of a nine-digit rodné číslo but still checks its date', function (): void {
    // The nine-digit RČ carries no check digit, so every digit at the last position
    // is accepted; its embedded date is still validated.
    $base = '991231581';   // synthetic, 1899-12-31 (nine digits, YY=99 -> 18YY)
    $accepted = 0;
    foreach (range(0, 9) as $digit) {
        if (Vat::isValid(substr_replace($base, (string) $digit, 8, 1))) {
            $accepted++;
        }
    }

    expect($accepted)->toBe(10)
        ->and(Vat::check(substr_replace($base, '13', 2, 2)))->toBe(GenericInvalidReason::InvalidDate);
});

it('computes the IČO check digit by the Ministry of Finance catalogue formula (data element AA0017)', function (): void {
    // Ministerstvo financí ČR, Katalog datových prvků (ISPSP), verze 2026-06, data
    // element AA0017 "IDENTIFIKAČNÍ ČÍSLO OSOBY (IČO)": eight digits, a seven-digit
    // serial and a check digit. The serial digits are multiplied from the right by
    // 2, 3, 4, 5, 6, 7, 8 and the products summed; the remainder of the sum divided
    // by 11 is subtracted from 11 and the difference is the check digit, except that
    // a remainder of 0 or 10 gives 1 and a remainder of 1 gives 0. This is an
    // independent implementation of that text, not the class's own arithmetic.
    $catalogue = static function (string $serial): array {
        $sum = 0;
        foreach (array_reverse(str_split($serial)) as $i => $digit) {
            $sum += (int) $digit * ($i + 2);
        }
        $remainder = $sum % 11;
        $check = match ($remainder) {
            0, 10 => 1,
            1 => 0,
            default => 11 - $remainder,
        };

        return [$check, $remainder];
    };

    $remainders = [];
    mt_srand(17);
    for ($n = 0; $n < 2_000; $n++) {
        $serial = str_pad((string) mt_rand(0, 9_999_999), 7, '0', STR_PAD_LEFT);
        [$check, $remainder] = $catalogue($serial);
        $remainders[$remainder] = true;
        for ($digit = 0; $digit <= 9; $digit++) {
            expect(Vat::isValid($serial.$digit))->toBe($digit === $check, "{$serial}{$digit}");
        }
    }

    // The sweep reaches every remainder, including the three the catalogue maps
    // specially (0 → 1, 10 → 1, 1 → 0).
    ksort($remainders);
    expect(array_keys($remainders))->toBe(range(0, 10));
});
