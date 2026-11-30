<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\SE\InvalidSamordningsnummerException;
use Stdnum\SE\Personnummer;
use Stdnum\SE\Samordningsnummer;
use Stdnum\SE\SamordningsnummerFormat;
use Stdnum\Tests\SE\Samordningsnummer\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates samordningsnummer synthetics across the band, centuries and leap day', function (string $n) use ($now): void {
    expect(Samordningsnummer::isValid($n, $now))->toBeTrue()
        ->and(Samordningsnummer::check($n, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes whitespace / separators and resolves the century', function (string $input, string $canonical) use ($now): void {
    $n = Samordningsnummer::parse($input, $now);

    expect($n->value())->toBe($canonical)
        ->and($n->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong Luhn check digit as InvalidChecksum', function (string $n) use ($now): void {
    expect(Samordningsnummer::check($n, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $n) use ($now): void {
    expect(Samordningsnummer::check($n, $now))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit body or wrong separator as InvalidFormat', function (string $n) use ($now): void {
    expect(Samordningsnummer::check($n, $now))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a day field outside the 60..91 band as InvalidComponent', function (string $n) use ($now): void {
    expect(Samordningsnummer::check($n, $now))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('accepts individual number 000, which no current source names as unassigned', function () use ($now): void {
    // Lag (2022:1697) om samordningsnummer, 2 kap. 8 §: "Därefter anges ett
    // tresiffrigt individnummer, som är udda för män och jämnt för kvinnor, samt en
    // kontrollsiffra." The 001-999 series came from SKV 707 and SKV M 2010:3, both
    // withdrawn, so refusing 000 rejected a value the statute admits. 8803800005 has
    // a valid check digit, so its verdict turns on the 000 rule alone; 8803800014 is
    // the same body with a wrong check digit and stays invalid.
    expect(Samordningsnummer::check('8803800005', $now))->toBeNull()
        ->and(Samordningsnummer::parse('880380-0005', $now)->value())->toBe('198803800005')
        ->and(Samordningsnummer::check('8803800006', $now))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('rejects a month field above 12, or a real future date, as InvalidDate', function (string $n) use ($now): void {
    expect(Samordningsnummer::check($n, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $n = new Samordningsnummer('7010632391', $now);

    expect($n)->toBeInstanceOf(Validator::class)
        ->and($n)->toBeInstanceOf(Formattable::class)
        ->and($n)->toBeInstanceOf(Detectable::class)
        ->and($n->value())->toBe('197010632391')
        ->and($n->compact())->toBe('197010632391')
        ->and((string) $n)->toBe('197010632391')
        ->and($n->jsonSerialize())->toBe('197010632391');
});

it('corroborates the Luhn checksum and the embedded (de-offset) date', function (): void {
    expect(Samordningsnummer::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('computes the Luhn over the +60 day, matching Skatteverket SKV 707', function () use ($now): void {
    // SKV 707's own worked example: 1970-10-03 -> day 63, individnummer 239,
    // check digit 1 -> 701063-2391. The check depends on the RAISED day: the same
    // number with the un-raised day (03) would carry a different check digit.
    expect(Samordningsnummer::isValid('7010632391', $now))->toBeTrue()
        ->and(Samordningsnummer::isValid('7010032391', $now))->toBeFalse(); // day 03 -> not even in-band, and different check
});

it('formats raw / masked / separated', function () use ($now): void {
    $n = new Samordningsnummer('7010632391', $now);

    expect($n->format())->toBe('197010632391')
        ->and($n->format(SamordningsnummerFormat::Raw))->toBe('197010632391')
        ->and($n->format(SamordningsnummerFormat::Masked))->toBe('********2391')
        ->and($n->format(SamordningsnummerFormat::Separated))->toBe('19701063-2391');
});

it('reads the `+` marker as one century older (age 100+)', function () use ($now): void {
    expect(Samordningsnummer::parse('880380-0013', $now)->value())->toBe('198803800013')
        ->and(Samordningsnummer::parse('880380+0013', $now)->value())->toBe('188803800013');
});

it('accepts only the centuries 18, 19 and 20 in the 12-digit form', function () use ($now): void {
    // Skatteverket's SKV 270 (utgåva 14, 2025-11-05) names the samordningsnummer in
    // the sentence that lists the 12-digit form's century digits: 20, 19 and 18. The
    // same body under a 17 or a 16 century is outside that set.
    expect(Samordningsnummer::check('170001610013', $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Samordningsnummer::check('160001610013', $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Samordningsnummer::check('180001610013', $now))->toBeNull()
        ->and(Samordningsnummer::check('190001610013', $now))->toBeNull()
        ->and(Samordningsnummer::check('200001610013', $now))->toBeNull();
});

it('accepts a separator inside the 12-digit form, as the personnummer does (declared, not sourced)', function () use ($now): void {
    // No source gives a separator in the 12-digit form a meaning, and none forbids
    // it (se-samordningsnummer-separators); the explicit century decides the year.
    expect(Samordningsnummer::parse('19880380-0013', $now)->value())->toBe('198803800013')
        ->and(Samordningsnummer::parse('19880380+0013', $now)->value())->toBe('198803800013');
});

it('rejects future dates via future-birth-date rule (explicit long form)', function () use ($now): void {
    // 2027-01-01 (day field 61) is after now = 2026-06-15. This is the case that
    // gives Coordination-number date and personnummer limits's relaxation teeth: the value IS a calendar date, so it is
    // judged as one and must NOT fall back to the administrative year comparison.
    expect(Samordningsnummer::check('202701611234', $now))->toBe(GenericInvalidReason::InvalidDate);
});

it('accepts the authority administrative forms, corroborating the checksum only', function (string $n) use ($now): void {
    // MM=00, day 00, and an in-range impossible day-in-month are all forms
    // Skatteverket's own published corpus carries (192 of 4,088 rows). Each is
    // accepted, and each credits no embedded date -- there is no date to credit.
    expect(Samordningsnummer::check($n, $now))->toBeNull()
        ->and(Samordningsnummer::parse($n, $now)->corroborations())->toBe([Corroboration::Checksum]);
})->with(TestVectors::ADMINISTRATIVE_DATE);

it('still credits the embedded date when the value carries a real one', function () use ($now): void {
    expect(Samordningsnummer::parse('7010632391', $now)->corroborations())
        ->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => Samordningsnummer::parse('8803800014', $now))->toThrow(InvalidSamordningsnummerException::class);
    expect(Samordningsnummer::tryParse('8803800014', $now))->toBeNull();

    $reason = null;
    try {
        Samordningsnummer::parse('8803800014', $now);
    } catch (InvalidSamordningsnummerException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is mutually exclusive with the personnummer — no value is ever both (SE samordningsnummer (coordination number))', function () use ($now): void {
    // The day field disjointly separates the two: a samordningsnummer carries a +60
    // offset (field 61..91), a personnummer carries the real day (01..31). Neither
    // is a false negative on the other.
    expect(Samordningsnummer::isValid('7010632391', $now))->toBeTrue()      // valid samordningsnummer (field 63)
        ->and(Personnummer::isValid('7010632391', $now))->toBeFalse()        // ... not a personnummer
        ->and(Personnummer::isValid('8803208472', $now))->toBeTrue()         // valid personnummer (field 20)
        ->and(Samordningsnummer::isValid('8803208472', $now))->toBeFalse();  // ... not a samordningsnummer
});

it('is registered as a Swedish Person + Tax number, distinct from the personnummer and the VAT', function (): void {
    Registry::flush();

    $se = array_column(Registry::byIso(Stdnum\Iso::SE), 'class');
    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($se)->toContain(Samordningsnummer::class)
        ->and($se)->toContain(Personnummer::class)
        ->and($se)->toContain(Stdnum\SE\Vat::class)
        ->and($person)->toContain(Samordningsnummer::class)
        ->and($tax)->toContain(Samordningsnummer::class);
});

it('requires a resolved centenarian coordination number to fit the twelve-digit storage form', function (string $lastShort, string $lastCanonical, string $nextShort): void {
    $last = new DateTimeImmutable('2199-12-31', new DateTimeZone('UTC'));
    $firstOutside = new DateTimeImmutable('2200-01-01', new DateTimeZone('UTC'));
    $value = Samordningsnummer::parse($lastShort, $last)->value();

    expect($value)->toBe($lastCanonical)
        ->and(Samordningsnummer::tryParse($value, $last)?->value())->toBe($value)
        ->and(Samordningsnummer::check($nextShort, $firstOutside))->toBe(GenericInvalidReason::InvalidDate);
})->with([
    // Short bodies from Skatteverket's published test coordination numbers.
    'calendar date' => ['990190+2396', '209901902396', '000287+2380'],
    'administrative date' => ['990088+2391', '209900882391', '000067+2386'],
]);
