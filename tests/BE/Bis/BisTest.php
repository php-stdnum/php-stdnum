<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Bis;
use Stdnum\BE\BisFormat;
use Stdnum\BE\InvalidBisException;
use Stdnum\BE\Rrn;
use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\BE\Bis\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates BIS synthetics across both month bands, centuries and unknown-date forms', function (string $bis) use ($now): void {
    expect(Bis::isValid($bis, $now))->toBeTrue()
        ->and(Bis::check($bis, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes dots, dashes and whitespace', function (string $input, string $canonical): void {
    $bis = Bis::parse($input);

    expect($bis->value())->toBe($canonical)
        ->and($bis->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a checksum that matches neither century as InvalidChecksum', function (string $bis) use ($now): void {
    expect(Bis::check($bis, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $bis): void {
    expect(Bis::check($bis))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit, empty or all-zero value as InvalidFormat', function (string $bis): void {
    expect(Bis::check($bis))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a month field outside the +20/+40 bands as InvalidComponent', function (string $bis) use ($now): void {
    expect(Bis::check($bis, $now))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('rejects an impossible-known or future birth date as InvalidDate', function (string $bis) use ($now): void {
    expect(Bis::check($bis, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('implements the core contracts and exposes value/compact', function (): void {
    $bis = new Bis('85473003317');

    expect($bis)->toBeInstanceOf(Validator::class)
        ->and($bis)->toBeInstanceOf(Formattable::class)
        ->and($bis)->toBeInstanceOf(Detectable::class)
        ->and($bis->value())->toBe('85473003317')
        ->and($bis->compact())->toBe('85473003317')
        ->and((string) $bis)->toBe('85473003317')
        ->and($bis->jsonSerialize())->toBe('85473003317');
});

it('corroborates the checksum and the embedded date', function (): void {
    expect(Bis::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('drops EmbeddedDate for an incomplete-date form — credits only what it validated', function () use ($now): void {
    // A complete calendar date clears both dimensions; an unknown month (field
    // 20/40) or day (00) is accepted on the year + a future lower-bound alone, so
    // the permissive branch corroborates the checksum only.
    expect(new Bis('85473003317', $now))->toBeInstanceOf(BranchCorroborated::class)
        ->and((new Bis('85473003317', $now))->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]) // complete
        ->and((new Bis('90200007218', $now))->corroborations())->toBe([Corroboration::Checksum])  // field 20: month unknown
        ->and((new Bis('93400008910', $now))->corroborations())->toBe([Corroboration::Checksum])  // field 40: month unknown
        ->and((new Bis('88400000190', $now))->corroborations())->toBe([Corroboration::Checksum]); // Art. 5 overflow: field 40, day 01
});

it('refuses a known month with day 00 — Art. 5 zeroes both or neither', function () use ($now): void {
    // A former false positive. One unknown component zeroes the month AND the day,
    // so the decree provides no July + day 00 combination.
    expect(Bis::check('88470004595', $now))->toBe(GenericInvalidReason::InvalidDate);

    // ...while every shape the decree DOES provide keeps working: the wholly
    // incomplete forms, the exhaustion overflow that increments the day-units
    // digit, and the year-unknown form.
    foreach (['90200007218', '93400008910', '88400000190', '88400000982', '00400001175', '00200001132'] as $decreeShape) {
        expect(Bis::check($decreeShape, $now))->toBeNull();
    }
});

it('accepts an even counter in the sex-unknown band — the decree conditions parity on sex being known', function () use ($now): void {
    // The decree permits even counters when sex is unknown. BCSS describes current practice.
    expect(Bis::check(TestVectors::UNKNOWN_SEX_EVEN_COUNTER, $now))->toBeNull();
});

it('accepts the creation-date form of Art. 5/1 — month + 60, the date the number was created', function () use ($now): void {
    // Royal Decree of 22 June 2010 (in force 14-07-2010) inserting Art. 5/1: with no
    // basic identification element known, "Un premier groupe de ce numéro comprend six
    // chiffres et représente la date de création du numéro d'identification. Les troisième
    // et quatrième chiffres indiquent le mois, augmenté de 60." The order number is the
    // registration rank (no sex, so no parity) and the check number follows Art. 4.
    // Synthetic values; check numbers computed under each Art. 4 convention.
    foreach (['15631000196', '15631000167', '15631000295', '10671400193'] as $bis) {
        expect(Bis::check($bis, $now))->toBeNull()
            ->and(Bis::parse($bis, $now)->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
    }

    // A creation date must be one: real, not after `now`, and not before the article
    // came into force. A month field of 60 (month 0) or 73 is no month.
    expect(Bis::check('10671300126', $now))->toBe(GenericInvalidReason::InvalidDate)   // 2010-07-13
        ->and(Bis::check('26702700160', $now))->toBe(GenericInvalidReason::InvalidDate) // 2026-10-27, after now
        ->and(Bis::check('25622900120', $now))->toBe(GenericInvalidReason::InvalidDate) // 2025-02-29
        ->and(Bis::check('15630000108', $now))->toBe(GenericInvalidReason::InvalidDate) // day 00
        ->and(Bis::check('15601000175', $now))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Bis::check('15731000169', $now))->toBe(GenericInvalidReason::InvalidComponent)
        // It is a BIS number, not a national-register number.
        ->and(Rrn::check('15631000196', $now))->toBe(GenericInvalidReason::InvalidComponent);
});

it('formats raw / masked / separated', function (): void {
    $bis = new Bis('85473003317');

    expect($bis->format())->toBe('85473003317')
        ->and($bis->format(BisFormat::Raw))->toBe('85473003317')
        ->and($bis->format(BisFormat::Masked))->toBe('******033.17')
        ->and($bis->format(BisFormat::Separated))->toBe('85.47.30-033.17');
});

it('resolves the century from the checksum (1900s vs 2000s convention)', function () use ($now): void {
    // Same YYMMDD-field+serial, the check digits alone select the century.
    expect(Bis::isValid('85473003317', $now))->toBeTrue()   // 1985 (+40, 1900s)
        ->and(Bis::isValid('01490700284', $now))->toBeTrue(); // 2001 (+40, prepend 2)
});

it('accepts the +20 and +40 month bands and reads the real month as field mod 20', function () use ($now): void {
    // +20 = sex unknown at assignment; +40 = sex known. Both decode month 03.
    expect(Bis::isValid('75231512495', $now))->toBeTrue()   // field 23 = 03+20
        ->and(Bis::isValid((static function () {
            // field 43 = 03+40, same 1975-03-15, sex-known: independent control.
            $first9 = '75'.'43'.'15'.'124';
            $check = 97 - (int) ($first9) % 97;

            return $first9.sprintf('%02d', $check);
        })(), $now))->toBeTrue();
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Bis::parse('85473003318'))->toThrow(InvalidBisException::class);
    expect(Bis::tryParse('85473003318'))->toBeNull();

    $reason = null;
    try {
        Bis::parse('85473003318');
    } catch (InvalidBisException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is mutually exclusive with the RRN — a BIS is not an RRN and vice versa (Validation and typed failures)', function () use ($now): void {
    // The month field disjointly separates the two: a BIS carries +20/+40 (field
    // > 12), an RRN carries 00..12. No value is ever both, so neither is a false
    // negative on the other.
    expect(Bis::isValid('85473003317', $now))->toBeTrue()          // valid BIS (field 47)
        ->and(Rrn::isValid('85473003317', $now))->toBeFalse()       // ... not an RRN
        ->and(Rrn::isValid('85073051927', $now))->toBeTrue()        // valid RRN (field 07)
        ->and(Bis::isValid('85073051927', $now))->toBeFalse();      // ... not a BIS
});

it('is registered as a Belgian Person number, distinct from the RRN and the VAT', function (): void {
    Registry::flush();

    $be = array_column(Registry::byIso(Stdnum\Iso::BE), 'class');
    $person = array_column(Registry::byKind(Kind::Person), 'class');

    expect($be)->toContain(Bis::class)
        ->and($be)->toContain(Rrn::class)
        ->and($be)->toContain(Stdnum\BE\Vat::class)
        ->and($person)->toContain(Bis::class);
});
