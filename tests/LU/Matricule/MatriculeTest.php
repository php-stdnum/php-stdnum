<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\LU\InvalidMatriculeException;
use Stdnum\LU\Matricule;
use Stdnum\LU\MatriculeFormat;
use Stdnum\Registry\Registry;
use Stdnum\Tests\LU\Matricule\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates matricule synthetics', function (string $id) use ($now): void {
    expect(Matricule::isValid($id, $now))->toBeTrue()
        ->and(Matricule::check($id, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes whitespace and dashes', function (string $input, string $canonical): void {
    $id = Matricule::parse($input);

    expect($id->value())->toBe($canonical)
        ->and($id->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong Luhn or Verhoeff check digit as InvalidChecksum', function (string $id) use ($now): void {
    expect(Matricule::check($id, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $id): void {
    expect(Matricule::check($id))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit value as InvalidFormat', function (string $id): void {
    expect(Matricule::check($id))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a year after the current one, a day the month never has and year 0000 as InvalidDate', function (string $id) use ($now): void {
    expect(Matricule::check($id, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('accepts a value valid only with a year of entry, crediting the checksum alone', function (string $id) use ($now): void {
    // Règlement grand-ducal du 28 novembre 2013, Art. 1er: «lorsque l'année de naissance
    // est inconnue, la composante a) indique l'année de saisie» (docs/reference/lu.md#lu-matricule-provenance). A known month and
    // day still ahead this year, or 29 February of a common year, is such a value; the
    // library cannot tell it from a birth year, and it is not a complete birth date.
    expect(Matricule::check($id, $now))->toBeNull()
        ->and(Matricule::parse($id, $now)->value())->toBe($id)
        ->and(Matricule::parse($id, $now)->corroborations())->toBe([Corroboration::Checksum]);
})->with(TestVectors::YEAR_OF_ENTRY_ONLY);

it('accepts an unknown birth month or day written as 00', function (string $id) use ($now): void {
    // Règlement grand-ducal du 28 novembre 2013, Art. 1er (in force): an unknown month or
    // day of birth is written 00 (docs/reference/lu.md#lu-matricule-provenance).
    expect(Matricule::check($id, $now))->toBeNull()
        ->and(Matricule::parse($id, $now)->value())->toBe($id)
        ->and(Matricule::parse($id, $now)->corroborations())->toBe([Corroboration::Checksum]);
})->with(TestVectors::UNKNOWN_MONTH_OR_DAY);

it('still rejects an impossible or future date when a field is 00', function (string $id) use ($now): void {
    expect(Matricule::check($id, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE_WITH_UNKNOWNS);

it('credits the embedded date only when the whole date is known', function () use ($now): void {
    expect(Matricule::parse('1893120105732', $now)->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('treats a month of 1 and a day of 31 as known parts of a complete date', function (string $id) use ($now): void {
    expect(Matricule::check($id, $now))->toBeNull()
        ->and(Matricule::parse($id, $now)->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
})->with(TestVectors::COMPLETE_DATE_EDGES);

it('checks only the year against now: a date later this year is valid, the next year is not', function (): void {
    $utc = new DateTimeZone('UTC');
    $at = static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date, $utc);

    // 2026-01-20 on 2026-01-10: a year of entry; a complete birth date from 2026-01-20 on.
    expect(Matricule::check(TestVectors::JANUARY_2026_20, $at('2026-01-10')))->toBeNull()
        ->and(Matricule::parse(TestVectors::JANUARY_2026_20, $at('2026-01-10'))->corroborations())->toBe([Corroboration::Checksum])
        ->and(Matricule::parse(TestVectors::JANUARY_2026_20, $at('2026-01-20'))->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        // 2026-12-31 on 2026-01-01, the first day of its year.
        ->and(Matricule::check(TestVectors::DECEMBER_2026_31, $at('2026-01-01')))->toBeNull()
        // 2027-01-01: a future year on the last day of 2026, today on the first of 2027.
        ->and(Matricule::check(TestVectors::JANUARY_2027_01, $at('2026-12-31')))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Matricule::check(TestVectors::JANUARY_2027_01, $at('2027-01-01')))->toBeNull()
        ->and(Matricule::parse(TestVectors::JANUARY_2027_01, $at('2027-01-01'))->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('draws the year boundary on the reference date\'s own calendar', function (): void {
    // As Support\BirthDate does: the calendar date of `now` in its own zone, never the instant.
    $newYork = new DateTimeImmutable('2026-12-31 23:30:00', new DateTimeZone('America/New_York'));   // 2027-01-01 04:30 UTC
    $luxembourg = new DateTimeImmutable('2027-01-01 00:30:00', new DateTimeZone('Europe/Luxembourg')); // 2026-12-31 23:30 UTC

    expect(Matricule::check(TestVectors::JANUARY_2027_01, $newYork))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Matricule::check(TestVectors::JANUARY_2027_01, $luxembourg))->toBeNull();
});

it('checks only the year of a value with an unknown month or day', function (): void {
    $utc = new DateTimeZone('UTC');
    $at = static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date, $utc);

    // The current year with both fields unknown, with a month still ahead and the day
    // unknown, and with the month unknown and the 31st known, in January.
    expect(Matricule::check('2026000012366', $at('2026-01-15')))->toBeNull()
        ->and(Matricule::check('2026060012300', $at('2026-05-31')))->toBeNull()
        ->and(Matricule::check(TestVectors::MONTH_UNKNOWN_DAY_31, $at('2026-01-15')))->toBeNull()
        ->and(Matricule::parse(TestVectors::MONTH_UNKNOWN_DAY_31, $at('2026-01-15'))->corroborations())->toBe([Corroboration::Checksum])
        // The next year, both unknown or the day unknown, on its eve.
        ->and(Matricule::check('2027000042130', $at('2026-12-31')))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Matricule::check('2027010042129', $at('2026-12-31')))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Matricule::check('2027010042129', $at('2027-01-01')))->toBeNull();
});

it('accepts 29 February with any year, and no day a month never has', function () use ($now): void {
    // Art. 1er: the month and day are the birth month and day, and 29 February is one; the
    // year may be the year of entry, which need not be a leap year.
    expect(Matricule::check('2025022942106', $now))->toBeNull()
        ->and(Matricule::parse('2025022942106', $now)->corroborations())->toBe([Corroboration::Checksum])
        ->and(Matricule::check('2024022942114', $now))->toBeNull()
        ->and(Matricule::parse('2024022942114', $now)->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and(Matricule::check('2025023042172', $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Matricule::check('2025043142148', $now))->toBe(GenericInvalidReason::InvalidDate);
});

it('ranks a value valid only with a year of entry on its checksum in detect()', function () use ($now): void {
    $candidate = null;
    foreach ((new Detector())->detect('2026092042112', Scope::country(Iso::LU), $now) as $c) {
        if ($c->parsed instanceof Matricule) {
            $candidate = $c;
        }
    }

    expect($candidate)->not->toBeNull()
        ->and($candidate?->corroborations)->toBe([Corroboration::Checksum]);
});

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $id = new Matricule('1893120105732', $now);

    expect($id)->toBeInstanceOf(Validator::class)
        ->and($id)->toBeInstanceOf(Formattable::class)
        ->and($id)->toBeInstanceOf(Detectable::class)
        ->and($id->value())->toBe('1893120105732')
        ->and($id->compact())->toBe('1893120105732')
        ->and((string) $id)->toBe('1893120105732')
        ->and($id->jsonSerialize())->toBe('1893120105732');
});

it('corroborates the checksum and the embedded date', function (): void {
    expect(Matricule::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('formats raw / masked', function () use ($now): void {
    $id = new Matricule('1893120105732', $now);

    expect($id->format())->toBe('1893120105732')
        ->and($id->format(MatriculeFormat::Raw))->toBe('1893120105732')
        ->and($id->format(MatriculeFormat::Masked))->toBe('********05732');
});

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => Matricule::parse('1893120105702', $now))->toThrow(InvalidMatriculeException::class);
    expect(Matricule::tryParse('1893120105702', $now))->toBeNull();

    $reason = null;
    try {
        Matricule::parse('1893120105702', $now);
    } catch (InvalidMatriculeException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Matricule::class)
        ->and($tax)->toContain(Matricule::class);
});

it('is distinct from the LU VAT number', function (): void {
    Registry::flush();

    $lu = array_column(Registry::byIso(Iso::LU), 'class');

    expect($lu)->toContain(Matricule::class)
        ->and($lu)->toContain(Stdnum\LU\Vat::class);
});
