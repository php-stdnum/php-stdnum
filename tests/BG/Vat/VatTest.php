<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BG\InvalidVatException;
use Stdnum\BG\Vat;
use Stdnum\BG\VatFormat;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\BG\Vat\TestVectors;

it('validates the anchor and one synthetic per form', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('routes all forms: 9-digit legal, 10-digit EGN / PNF / other', function (): void {
    expect(Vat::isValid('700000007'))->toBeTrue()   // 9-digit legal (ЕИК)
        ->and(Vat::isValid('0203150001'))->toBeTrue()   // 10-digit EGN (1902)
        ->and(Vat::isValid('5000000005'))->toBeTrue()   // 10-digit PNF (foreigner)
        ->and(Vat::isValid('5001000006'))->toBeTrue();  // 10-digit "other"
});

it('normalizes separators, whitespace and the BG prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a number matching no scheme as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('applies future-birth-date rule to the EGN form: a future EGN (matching no other scheme) is InvalidDate, valid once now passes it', function (): void {
    $future = TestVectors::FUTURE; // EGN decoding to 2075-02-01, not PNF/other

    expect(Vat::check($future, TestVectors::reference()))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Vat::isValid($future, TestVectors::reference()))->toBeFalse();

    $after = new DateTimeImmutable('2076-01-01', new DateTimeZone('UTC'));
    expect(Vat::check($future, $after))->toBeNull()
        ->and(Vat::isValid($future, $after))->toBeTrue();
});

it('decodes the EGN century offset (+40 → 2000s, +20 → 1800s, plain → 1900s)', function (): void {
    // 0203150001 is a 1902 EGN (plain month); 8823150002 is an 1888 EGN (+20).
    expect(Vat::isValid('0203150001'))->toBeTrue()
        ->and(Vat::isValid('8823150002'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('700000007');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('700000007')
        ->and($vat->compact())->toBe('700000007')
        ->and((string) $vat)->toBe('700000007')
        ->and($vat->jsonSerialize())->toBe('700000007');
});

it('preserves the national number under the BG prefix', function (): void {
    $vat = new Vat('700000007', now: new DateTimeImmutable('2026-06-15'));
    $eu = Stdnum\EU\Vat::fromNational($vat, now: new DateTimeImmutable('2026-06-15'));

    expect($eu->prefix)->toBe('BG')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('700000007');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('700000007');

    expect($vat->format())->toBe('700000007')
        ->and($vat->format(VatFormat::Raw))->toBe('700000007')
        ->and($vat->format(VatFormat::Masked))->toBe('*********')
        ->and($vat->format(VatFormat::Separated))->toBe('BG700000007');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('889940482'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('889940482'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('889940482');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

/*
 * ППЗДДС (Minister of Finance regulation), ДР § 1 т. 4: the VAT number of
 * a person registered under the ЗДДС is the т. 1 identification number with BG in
 * front, and т. 1 в) gives one to natural persons; § 37 of the 2023 amendment
 * (ДВ бр. 55/2023) moved natural persons' VAT numbers from BG + ЕГН/ЛНЧ to BG + an
 * NRA service number from 1 January 2024. Either way natural persons hold one, so
 * a person scope must find the type (BG VAT, Registry and detection).
 */
it('is found under a person scope, on its nine-digit and its ten-digit forms', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $person = Stdnum\Detection\Scope::kind(Stdnum\Kind::Person);

    // The nine-digit ЕИК form and the ten-digit ЛНЧ form, which BG\Egn rejects, so
    // BG\Vat stands as its own candidate.
    foreach (['700000007', '5000000005'] as $value) {
        $found = array_values(array_filter(
            Stdnum\Stdnum::detect($value, $person, $now)->all(),
            static fn (Stdnum\Detection\Candidate $c): bool => $c->id === Vat::class,
        ));

        expect($found)->toHaveCount(1, "{$value} is not a person-scope candidate")
            ->and($found[0]->hasKind(Stdnum\Kind::Person))->toBeTrue()
            ->and($found[0]->hasKind(Stdnum\Kind::Vat))->toBeTrue();
    }

    // An EGN-shaped value is the same number as the ЕГН: BG\Vat now enters the person
    // scope and collapses into BG\Egn, which carries the VAT facet with it.
    $egn = array_values(array_filter(
        Stdnum\Stdnum::detect('0203150001', $person, $now)->all(),
        static fn (Stdnum\Detection\Candidate $c): bool => $c->id === Stdnum\BG\Egn::class,
    ));
    expect($egn)->toHaveCount(1)
        ->and($egn[0]->hasKind(Stdnum\Kind::Vat))->toBeTrue();
});

it('maps the other VAT branch remainder zero to zero and leaves ten unrepresentable', function (): void {
    // The synthetic first-nine fields have other-branch weighted sums 11 and
    // 12 respectively. Neither PNF nor EGN computes a zero control for them.
    expect(Vat::check('1000000120'))->toBeNull()
        ->and(Vat::check('1000000040'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('requires an EGN checksum match before diagnosing a future Bulgarian VAT date', function (): void {
    // The future fixture ends in EGN control 1; both alternative schemes need 2.
    expect(Vat::check('7542015573', TestVectors::reference()))->toBe(GenericInvalidReason::InvalidChecksum);
});
