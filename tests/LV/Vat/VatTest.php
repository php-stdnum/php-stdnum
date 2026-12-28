<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\LV\InvalidVatException;
use Stdnum\LV\Vat;
use Stdnum\LV\VatFormat;
use Stdnum\Tests\LV\Vat\TestVectors;

it('validates the anchors and synthetics across all three forms', function (string $vat): void {
    expect(Vat::isValid($vat, TestVectors::reference()))->toBeTrue()
        ->and(Vat::check($vat, TestVectors::reference()))->toBeNull();
})->with(TestVectors::VALID);

it('routes all forms: legal (>3), new personal (32…), old personal (date)', function (): void {
    expect(Vat::isValid('52000000000'))->toBeTrue()   // legal entity
        ->and(Vat::isValid('16117512867'))->toBeTrue()   // old personal (1975)
        ->and(Vat::isValid('32729407152'))->toBeTrue();  // new personal (no date)
});

it('normalizes separators, whitespace and the LV prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects an old personal code with an impossible calendar date as InvalidComponent', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('applies future-birth-date rule to the old personal form: a future birth date is InvalidDate, valid once now passes it', function (): void {
    $future = TestVectors::FUTURE; // decodes to 2099-01-01

    expect(Vat::check($future, TestVectors::reference()))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Vat::isValid($future, TestVectors::reference()))->toBeFalse();

    $after = new DateTimeImmutable('2100-01-01', new DateTimeZone('UTC'));
    expect(Vat::check($future, $after))->toBeNull()
        ->and(Vat::isValid($future, $after))->toBeTrue();
});

it('decodes the old-personal century from the seventh digit', function (): void {
    // 16117512867 is a 1975-11-16 birth date (7th digit 1 → 1900s); it validates.
    expect(Vat::isValid('16117512867'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('52000000000');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('52000000000')
        ->and($vat->compact())->toBe('52000000000')
        ->and((string) $vat)->toBe('52000000000')
        ->and($vat->jsonSerialize())->toBe('52000000000');
});

it('preserves the national number under the LV prefix', function (): void {
    $vat = new Vat('52000000000', now: new DateTimeImmutable('2026-06-15'));
    $eu = Stdnum\EU\Vat::fromNational($vat, now: new DateTimeImmutable('2026-06-15'));

    expect($eu->prefix)->toBe('LV')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('52000000000');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('52000000000');

    expect($vat->format())->toBe('52000000000')
        ->and($vat->format(VatFormat::Raw))->toBe('52000000000')
        ->and($vat->format(VatFormat::Masked))->toBe('***********')
        ->and($vat->format(VatFormat::Separated))->toBe('LV52000000000');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('45492660031'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('45492660031'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('45492660031');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

/*
 * Pievienotās vērtības nodokļa likums, art. 56(1): the VAT payers
 * register registers natural persons, and art. 129(8) speaks of a natural person's
 * registration number in it. A person scope must find the type (LV VAT, Registry and detection).
 */
it('is found under a person scope, on its legal-entity and its personal-code forms', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $person = Stdnum\Detection\Scope::kind(Stdnum\Kind::Person);

    // The legal-entity form: no personas kods matches, so LV\Vat stands alone.
    $found = array_values(array_filter(
        Stdnum\Stdnum::detect('52000000000', $person, $now)->all(),
        static fn (Stdnum\Detection\Candidate $c): bool => $c->id === Vat::class,
    ));
    expect($found)->toHaveCount(1)
        ->and($found[0]->hasKind(Stdnum\Kind::Person))->toBeTrue();

    // A personal-code form is the same number as the personas kods: LV\Vat now enters
    // the person scope and collapses into LV\PersonasKods, carrying the VAT facet.
    foreach (['16117512867', '32729407152'] as $value) {
        $base = array_values(array_filter(
            Stdnum\Stdnum::detect($value, $person, $now)->all(),
            static fn (Stdnum\Detection\Candidate $c): bool => $c->id === Stdnum\LV\PersonasKods::class,
        ));
        expect($base)->toHaveCount(1, "{$value}: no personas kods candidate")
            ->and($base[0]->hasKind(Stdnum\Kind::Vat))->toBeTrue("{$value}: the VAT view did not enter the person scope");
    }
});
