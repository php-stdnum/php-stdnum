<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Registry;

/*
 * Every date-bearing type rejects a birth date after the reference instant
 * (Deterministic generation and time) and judges it against the instant the caller injects, never the wall
 * clock. The population is every registered type whose tryParse() takes `now`; the
 * coverage test below fails when a new date-bearing type has no row here.
 *
 * Each value's date is decoded by hand from the identifier's published structure;
 * the value is invalid the day before that date and valid on it. For LU\Matricule
 * the date is 1 January of the encoded year, because the year is all its rule checks.
 */

/** @return array<string, array{class-string, string, string}> [class, value, embedded date] */
function futureDateCases(): array
{
    return [
        'BE\Bis' => [Stdnum\BE\Bis::class, '85473003317', '1985-07-30'],
        'BE\Rrn' => [Stdnum\BE\Rrn::class, '85073051927', '1985-07-30'],
        'BG\Egn' => [Stdnum\BG\Egn::class, '8032050938', '1880-12-05'],
        'BG\Vat (EGN form)' => [Stdnum\BG\Vat::class, '8032050938', '1880-12-05'],
        'CN\Ric' => [Stdnum\CN\Ric::class, '000000200002290002', '2000-02-29'],
        'CZ\Rc' => [Stdnum\CZ\Rc::class, '7103194175', '1971-03-19'],
        'CZ\Vat (rodné číslo form)' => [Stdnum\CZ\Vat::class, '7103194175', '1971-03-19'],
        'DK\Cpr' => [Stdnum\DK\Cpr::class, '2110620578', '1962-10-21'],
        'EE\Isikukood' => [Stdnum\EE\Isikukood::class, '36805287350', '1968-05-28'],
        'EU\Vat (CZ rodné číslo form)' => [Stdnum\EU\Vat::class, 'CZ7103194175', '1971-03-19'],
        'FI\Hetu' => [Stdnum\FI\Hetu::class, '131052-308T', '1952-10-13'],
        'HU\Adoazonosito' => [Stdnum\HU\Adoazonosito::class, '8347566259', '1962-02-28'],
        'IT\CodiceFiscale' => [Stdnum\IT\CodiceFiscale\CodiceFiscale::class, 'XQZKWY91D08F205J', '1991-04-08'],
        'LT\AsmensKodas' => [Stdnum\LT\AsmensKodas::class, '33309240064', '1933-09-24'],
        // The year alone: RGD 28 novembre 2013, Art. 1er makes it the year of birth or the
        // year of entry, so a date later in the current year is valid and the boundary is
        // 1 January of the encoded year (docs/reference/lu.md#lu-matricule-provenance).
        'LU\Matricule' => [Stdnum\LU\Matricule::class, '1893120105732', '1893-01-01'],
        'LV\PersonasKods' => [Stdnum\LV\PersonasKods::class, '16117512867', '1975-11-16'],
        'LV\Vat (personal form)' => [Stdnum\LV\Vat::class, '16117512867', '1975-11-16'],
        'KR\Rrn' => [Stdnum\KR\Rrn::class, '1406153001434', '2014-06-15'],
        'MX\Curp' => [Stdnum\MX\Curp::class, 'AAAA000101MVZLLNA1', '2000-01-01'],
        'PL\Pesel' => [Stdnum\PL\Pesel\Pesel::class, '55030148659', '1955-03-01'],
        'RO\Cnp' => [Stdnum\RO\Cnp\Cnp::class, '1850327414665', '1985-03-27'],
        'SE\Personnummer' => [Stdnum\SE\Personnummer::class, '8803208472', '1988-03-20'],
        'SE\Samordningsnummer' => [Stdnum\SE\Samordningsnummer::class, '7010632391', '1970-10-03'],
        'SI\Emso' => [Stdnum\SI\Emso::class, '0101006500499', '2006-01-01'],
        'SK\Rc' => [Stdnum\SK\Rc::class, '7103194175', '1971-03-19'],
        'TW\TaxCode (full birth date)' => [Stdnum\TW\TaxCode::class, '20000229QX', '2000-02-29'],
    ];
}

dataset('date-bearing types', futureDateCases());

it('rejects a birth date after the injected instant, and accepts it on that date', function (string $class, string $value, string $date): void {
    $on = new DateTimeImmutable($date, new DateTimeZone('UTC'));
    $dayBefore = $on->modify('-1 day');

    $reason = $class::check($value, now: $dayBefore);
    expect($reason instanceof BackedEnum ? $reason->value : $reason)->toBe('invalid_date')
        ->and($class::isValid($value, now: $dayBefore))->toBeFalse()
        ->and($class::tryParse($value, now: $dayBefore))->toBeNull()
        ->and($class::check($value, now: $on))->toBeNull()
        ->and($class::isValid($value, now: $on))->toBeTrue();
})->with('date-bearing types');

it('covers every registered type that takes a reference instant', function (): void {
    $takesNow = [];
    foreach (Registry::all() as $entry) {
        foreach ((new ReflectionMethod($entry['class'], 'tryParse'))->getParameters() as $parameter) {
            if ($parameter->getName() === 'now') {
                $takesNow[] = $entry['class'];
            }
        }
    }
    sort($takesNow);

    $covered = array_values(array_unique(array_map(static fn (array $case): string => $case[0], futureDateCases())));
    sort($covered);

    expect($takesNow)->not->toBeEmpty()
        ->and($covered)->toBe($takesNow);
});
