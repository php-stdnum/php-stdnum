<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\InvalidVatException;
use Stdnum\BE\Vat;
use Stdnum\BE\VatFormat;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\BE\Vat\TestVectors;

it('validates the 0-series and 1-series anchors', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, the (0) form, the BE prefix and the legacy 9-digit form', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a leading digit other than 0/1 that is no establishment unit as InvalidComponent', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('rejects a bad mod-97 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('derives the mod-97 check over the first-8 + last-2 split', function (): void {
    // (int(first 8) + int(last 2)) mod 97 == 0.
    expect((7000000 + 5) % 97)->toBe(0)
        ->and(Vat::isValid('0700000005'))->toBeTrue();
});

it('rejects the all-zero number on the control rule, not on an int>0 guard', function (): void {
    // A zero body requires control 97.
    //
    // The unsourced guard is still declined, and the distinction is observable:
    // `int > 0` would say nothing about `0000000097`, which is structurally
    // well-formed and which we still accept. KBO does not adjudicate either
    // spelling -- both return its generic error page -- so this rests on the rule
    // the authority confirmed on three other bodies, not on a probe of this one.
    expect(Vat::check('0000000000'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and(Vat::isValid('0000000097'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('0700000005');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('0700000005')
        ->and($vat->compact())->toBe('0700000005')
        ->and((string) $vat)->toBe('0700000005')
        ->and($vat->jsonSerialize())->toBe('0700000005');
});

it('preserves the national number under the BE prefix', function (): void {
    $vat = new Vat('0700000005');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('BE')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('0700000005');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('0700000005');

    expect($vat->format())->toBe('0700000005')
        ->and($vat->format(VatFormat::Raw))->toBe('0700000005')
        ->and($vat->format(VatFormat::Masked))->toBe('********05')
        ->and($vat->format(VatFormat::Separated))->toBe('0700.000.005');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('1700000005'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('1700000005'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('1700000005');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('rejects the control values KBO calls ONGELDIG', function (string $vat): void {
    // `(body + control) mod 97 == 0` has two solutions in a two-digit
    // control field when `body mod 97` is 0, 95 or 96. Only one is producible.
    expect(Stdnum\BE\Vat::isValid($vat))->toBeFalse()
        ->and(Stdnum\BE\Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::AUTHORITY_ONGELDIG);

it('accepts the well-formed but unallocated companions', function (string $vat): void {
    // NIET TOEGEWEZEN is an existence answer, not a structural one. A format
    // validator must accept these; existence is VIES's job (Vat and online verification).
    expect(Stdnum\BE\Vat::isValid($vat))->toBeTrue();
})->with(TestVectors::AUTHORITY_NIET_TOEGEWEZEN);

it('counts a written leading zero once and groups the middle three digits in order', function (): void {
    expect(Vat::check('(0)0424242465'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Vat::tryParse('0700000005')?->format(VatFormat::Separated))->toBe('0700.000.005')
        ->and(Vat::tryParse('0424242465')?->format(VatFormat::Separated))->toBe('0424.242.465')
        ->and(Vat::corroboration())->toBe([\Stdnum\Contract\Corroboration::Checksum]);
});
