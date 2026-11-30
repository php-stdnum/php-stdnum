<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\SE\Personnummer;
use Stdnum\SE\Samordningsnummer;

it('distinguishes a shortened separated Swedish number from a malformed full-width number', function (string $class): void {
    // A separator already in its place still leaves one date digit missing.
    foreach (['12345-1234', '12345+1234'] as $short) {
        expect($class::check($short))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['1X', '12345678901', '12345--1234'] as $malformed) {
        expect($class::check($malformed))->toBe(GenericInvalidReason::InvalidFormat);
    }
})->with([Personnummer::class, Samordningsnummer::class]);

it('compares real coordination dates by day and administrative dates by year', function (): void {
    // Navet day 61 is January 1; day 60 and month 00 are administrative unknowns (SE samordningsnummer (coordination number) / Coordination-number date and personnummer limits).
    // Luhn synthetic bodies 260161123 and 260060123 give checks 5 and 7 respectively.
    $january = new DateTimeImmutable('2026-01-01 UTC');
    expect(Samordningsnummer::tryParse('202601611235', now: $january)?->corroborations())
        ->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and(Samordningsnummer::check('202601621234', now: $january))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Samordningsnummer::tryParse('202600601237', now: $january)?->corroborations())->toBe([Corroboration::Checksum])
        ->and(Samordningsnummer::check('179912901239', now: $january))->toBe(GenericInvalidReason::InvalidDate);
});
