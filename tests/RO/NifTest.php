<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\InvalidNifException;
use Stdnum\RO\Nif;
use Stdnum\RO\NifFormat;

/*
 * The ANAF non-resident NIF. Every vector here comes from the jurisdiction-supplied
 * Romania TIN sheet, section "ROMANIA TIN2 NATURAL PERSONS - ISSUED BY THE TAX
 * ADMINISTRATION", which gives: thirteen numeric characters, C1 = 9, C2..C4 = 0,
 * C5..C13 "In the range 0...9", specimen 9000123456789.
 *
 * There is no differential oracle: python-stdnum and stdnum-js do not model this
 * identifier (python-stdnum runs a leading-9 value through its CNP checksum, which
 * is precisely the category error this type exists to undo).
 */

it('accepts the specimen the authority publishes', function (): void {
    // The whole point: the previous Cnp(allowNif: true) path returned
    // invalid_checksum for this exact value, because it applied a CNP checksum to
    // a number that has none.
    expect(Nif::check('9000123456789'))->toBeNull()
        ->and(Nif::isValid('9000123456789'))->toBeTrue()
        ->and(Nif::parse('9000123456789')->assigned)->toBe('123456789');
});

it('enforces no unsourced check rule — a tail digit cannot change the verdict', function (): void {
    // The Tax Identification Number sheet gives the alphabet at each position.
    // The two published specimens disagree on the last digit. The ANAF form control applies to generation.
    foreach (range(0, 9) as $d) {
        expect(Nif::isValid('900012345678'.$d))->toBeTrue();
    }

    expect(Nif::isValid('9000000000000'))->toBeTrue()
        ->and(Nif::isValid('9000999999999'))->toBeTrue();
});

it('rejects a value whose fixed positions are not 9000', function (string $value): void {
    expect(Nif::check($value))->toBe(GenericInvalidReason::InvalidComponent);
})->with([
    '1850314011238',  // a valid CNP — 13 digits, but C1 = 1
    '9850314121234',  // a leading nine with nonzero positions 2–4
    '9001123456789',  // C4 != 0
    '9100123456789',  // C2 != 0
    '9010123456789',  // C3 != 0
]);

it('rejects a wrong length as InvalidLength', function (string $value): void {
    expect(Nif::check($value))->toBe(GenericInvalidReason::InvalidLength);
})->with(['900012345678', '90001234567890']);

it('rejects a non-digit or empty value as InvalidFormat', function (string $value): void {
    expect(Nif::check($value))->toBe(GenericInvalidReason::InvalidFormat);
})->with(['9000X23456789', '', '   ']);

it('normalizes whitespace and dashes', function (): void {
    expect(Nif::parse('9000-123-456-789')->value())->toBe('9000123456789')
        ->and(Nif::parse(' 9000 123 456 789 ')->compact())->toBe('9000123456789');
});

it('is disjoint from the CNP in both directions', function (): void {
    // A NIF is never a CNP (S must be 1..8) and a CNP is never a NIF (C1 != 9).
    // There is no input either type accepts, and no option that blurs the line.
    expect(Cnp::isValid('9000123456789'))->toBeFalse()
        ->and(Nif::isValid('1850314011238'))->toBeFalse();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $nif = new Nif('9000123456789');

    expect($nif)->toBeInstanceOf(Validator::class)
        ->and($nif)->toBeInstanceOf(Formattable::class)
        ->and($nif)->toBeInstanceOf(Detectable::class)
        ->and($nif->value())->toBe('9000123456789')
        ->and($nif->compact())->toBe('9000123456789')
        ->and((string) $nif)->toBe('9000123456789')
        ->and($nif->jsonSerialize())->toBe('9000123456789');
});

it('corroborates nothing — the structure is all there is', function (): void {
    // An empty corroboration surface is the honest answer for a fixed prefix plus
    // nine free digits, and keeps the NIF at the bottom of the detect() ladder.
    expect(Nif::corroboration())->toBe([]);
});

it('formats raw / masked / separated', function (): void {
    $nif = new Nif('9000123456789');

    expect($nif->format())->toBe('9000123456789')
        ->and($nif->format(NifFormat::Raw))->toBe('9000123456789')
        ->and($nif->format(NifFormat::Masked))->toBe('9000*********')
        ->and($nif->format(NifFormat::Separated))->toBe('9 000 123456789');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Nif::parse('1850314011238'))->toThrow(InvalidNifException::class);
    expect(Nif::tryParse('1850314011238'))->toBeNull();

    $reason = null;
    try {
        Nif::parse('1850314011238');
    } catch (InvalidNifException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidComponent);
});
