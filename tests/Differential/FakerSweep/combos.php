<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

const ABSURD_WRAP_VALID_MAX = 584554049318;
const ABSURD_WRAP_GARBAGE = 584554049289;
// Extreme age bounds exercise calendar arithmetic and overflow handling.
const ABSURD_WRAP_SAME_DAY = 35197752967722426;

$combinations = [
    // ---- CNP, drawn birth date ----
    ['cnp defaults @2026-06-15', 'cnp', ['now' => '2026-06-15']],
    ['cnp defaults @2024-02-29', 'cnp', ['now' => '2024-02-29']],
    ['cnp defaults @2026-10-26', 'cnp', ['now' => '2026-10-26']],
    ['cnp defaults @2026-06-15 23:30 New_York', 'cnp', ['now' => ['2026-06-15 23:30:00', 'America/New_York']]],
    ['cnp female [25,30] @2026-06-15', 'cnp', ['gender' => 'F', 'minAge' => 25, 'maxAge' => 30, 'now' => '2026-06-15']],
    ['cnp [18,18] @2024-02-29', 'cnp', ['minAge' => 18, 'maxAge' => 18, 'now' => '2024-02-29']],
    ['cnp [99,99] @2024-02-29', 'cnp', ['minAge' => 99, 'maxAge' => 99, 'now' => '2024-02-29']],
    ['cnp [0,300] @2026-06-15', 'cnp', ['minAge' => 0, 'maxAge' => 300, 'now' => '2026-06-15']],
    ['cnp [150,300] @2026-06-15', 'cnp', ['minAge' => 150, 'maxAge' => 300, 'now' => '2026-06-15']],
    ['cnp [5,1] invalid', 'cnp', ['minAge' => 5, 'maxAge' => 1, 'now' => '2026-06-15']],
    ['cnp foreign @2026-06-15', 'cnp', ['foreignResident' => true, 'now' => '2026-06-15']],
    ['cnp foreign @2024-02-29', 'cnp', ['foreignResident' => true, 'now' => '2024-02-29']],
    ['cnp foreign @2000-02-29', 'cnp', ['foreignResident' => true, 'now' => '2000-02-29']],
    ['cnp foreign @1950-06-15', 'cnp', ['foreignResident' => true, 'now' => '1950-06-15']],
    ['cnp foreign @2099-12-31', 'cnp', ['foreignResident' => true, 'now' => '2099-12-31']],
    ['cnp foreign @2150-06-15', 'cnp', ['foreignResident' => true, 'now' => '2150-06-15']],
    ['cnp foreign female @2026-10-26', 'cnp', ['foreignResident' => true, 'gender' => 'F', 'now' => '2026-10-26']],
    ['cnp foreign [99,100] @2026-06-15', 'cnp', ['foreignResident' => true, 'minAge' => 99, 'maxAge' => 100, 'now' => '2026-06-15']],
    ['cnp foreign [100,100] @2026-06-15', 'cnp', ['foreignResident' => true, 'minAge' => 100, 'maxAge' => 100, 'now' => '2026-06-15']],
    ['cnp foreign [0,300] @2026-06-15', 'cnp', ['foreignResident' => true, 'minAge' => 0, 'maxAge' => 300, 'now' => '2026-06-15']],
    ['cnp county47 @2026-06-15', 'cnp', ['county' => '47', 'now' => '2026-06-15']],
    ['cnp county48 male @2024-02-29', 'cnp', ['county' => '48', 'gender' => 'M', 'now' => '2024-02-29']],
    ['cnp county47 foreign @2026-06-15', 'cnp', ['county' => '47', 'foreignResident' => true, 'now' => '2026-06-15']],
    ['cnp county47 [0,40] @2026-06-15', 'cnp', ['county' => '47', 'minAge' => 0, 'maxAge' => 40, 'now' => '2026-06-15']],
    ['cnp county47 foreign @2080-01-01', 'cnp', ['county' => '47', 'foreignResident' => true, 'now' => '2080-01-01']],
    ['cnp county22 @2026-06-15', 'cnp', ['county' => '22', 'now' => '2026-06-15']],
    ['cnp county80 @2026-06-15', 'cnp', ['county' => '80', 'now' => '2026-06-15']],
    ['cnp county00 unknown', 'cnp', ['county' => '00', 'now' => '2026-06-15']],
    ['cnp defaults @1850-06-15', 'cnp', ['now' => '1850-06-15']],
    ['cnp defaults @1800-03-01', 'cnp', ['now' => '1800-03-01']],
    ['cnp defaults @1799-12-31', 'cnp', ['now' => '1799-12-31']],
    ['cnp defaults @2099-12-31', 'cnp', ['now' => '2099-12-31']],
    ['cnp defaults @2150-06-15', 'cnp', ['now' => '2150-06-15']],
    ['cnp [0,wrap-valid] @2026-06-15', 'cnp', ['minAge' => 0, 'maxAge' => ABSURD_WRAP_VALID_MAX, 'now' => '2026-06-15']],
    ['cnp [0,PHP_INT_MAX] @2026-06-15', 'cnp', ['minAge' => 0, 'maxAge' => PHP_INT_MAX, 'now' => '2026-06-15']],
    ['cnp [0,1e15] @2026-06-15', 'cnp', ['minAge' => 0, 'maxAge' => 1000000000000000, 'now' => '2026-06-15']],
    ['cnp [wrap-garbage x2] @2026-06-15', 'cnp', ['minAge' => ABSURD_WRAP_GARBAGE, 'maxAge' => ABSURD_WRAP_GARBAGE, 'now' => '2026-06-15']],
    ['cnp [30,wrap-same-day] @2026-06-15', 'cnp', ['minAge' => 30, 'maxAge' => ABSURD_WRAP_SAME_DAY, 'now' => '2026-06-15']],
    // ---- CNP, explicit birth date ----
    ['cnp bd 1985-04-18 @2026-06-15', 'cnp', ['birthDate' => '1985-04-18', 'now' => '2026-06-15']],
    ['cnp bd 1985-04-18 foreign @2026-06-15', 'cnp', ['birthDate' => '1985-04-18', 'foreignResident' => true, 'now' => '2026-06-15']],
    ['cnp bd tomorrow @2026-06-15', 'cnp', ['birthDate' => 'tomorrow', 'now' => '2026-06-15']],
    ['cnp bd tomorrow foreign @2026-06-15', 'cnp', ['birthDate' => 'tomorrow', 'foreignResident' => true, 'now' => '2026-06-15']],
    ['cnp bd today @2026-06-15', 'cnp', ['birthDate' => 'today', 'now' => '2026-06-15']],
    ['cnp bd 1925-07-01 foreign @2026-06-15', 'cnp', ['birthDate' => '1925-07-01', 'foreignResident' => true, 'now' => '2026-06-15']],
    ['cnp bd 1926-06-16 foreign @2026-06-15', 'cnp', ['birthDate' => '1926-06-16', 'foreignResident' => true, 'now' => '2026-06-15']],
    ['cnp bd 1926-06-15 foreign @2026-06-15', 'cnp', ['birthDate' => '1926-06-15', 'foreignResident' => true, 'now' => '2026-06-15']],
    ['cnp bd 1979-08-03 county47 @2026-06-15', 'cnp', ['birthDate' => '1979-08-03', 'county' => '47', 'now' => '2026-06-15']],
    ['cnp bd 1979-08-04 county47 @2026-06-15', 'cnp', ['birthDate' => '1979-08-04', 'county' => '47', 'now' => '2026-06-15']],
    ['cnp bd 1920-03-15 county47 foreign @2026-10-26', 'cnp', ['birthDate' => '1920-03-15', 'county' => '47', 'foreignResident' => true, 'now' => '2026-10-26']],
    ['cnp bd 1700-01-01 @2026-06-15', 'cnp', ['birthDate' => '1700-01-01', 'now' => '2026-06-15']],
    ['cnp bd 2100-01-01 @2150-06-15', 'cnp', ['birthDate' => '2100-01-01', 'now' => '2150-06-15']],
    ['cnp bd 2000-01-01 minAge80 (precedence)', 'cnp', ['birthDate' => '2000-01-01', 'minAge' => 80, 'now' => '2026-06-15']],
    ['cnp bd 1988-07-15+03:00 @2026-06-15', 'cnp', ['birthDate' => ['1988-07-15 00:00:00', '+03:00'], 'now' => '2026-06-15']],
    ['cnp bd today+14:00 @00:30+14:00', 'cnp', ['birthDate' => ['2026-06-15 00:00:00', '+14:00'], 'now' => ['2026-06-15 00:30:00', '+14:00']]],
    // ---- PESEL ----
    ['pesel defaults @2026-06-15', 'pesel', ['now' => '2026-06-15']],
    ['pesel defaults @2024-02-29', 'pesel', ['now' => '2024-02-29']],
    ['pesel female [25,30] @2026-06-15', 'pesel', ['sex' => 'F', 'minAge' => 25, 'maxAge' => 30, 'now' => '2026-06-15']],
    ['pesel [99,99] @2024-02-29', 'pesel', ['minAge' => 99, 'maxAge' => 99, 'now' => '2024-02-29']],
    ['pesel defaults @1850-06-15', 'pesel', ['now' => '1850-06-15']],
    ['pesel defaults @1800-01-01', 'pesel', ['now' => '1800-01-01']],
    ['pesel defaults @1799-12-31', 'pesel', ['now' => '1799-12-31']],
    ['pesel defaults @2299-12-31', 'pesel', ['now' => '2299-12-31']],
    ['pesel defaults @2300-01-01', 'pesel', ['now' => '2300-01-01']],
    ['pesel defaults @2350-06-15', 'pesel', ['now' => '2350-06-15']],
    ['pesel [0,300] @2026-06-15', 'pesel', ['minAge' => 0, 'maxAge' => 300, 'now' => '2026-06-15']],
    ['pesel [5,1] invalid', 'pesel', ['minAge' => 5, 'maxAge' => 1, 'now' => '2026-06-15']],
    ['pesel [0,wrap-valid] @2026-06-15', 'pesel', ['minAge' => 0, 'maxAge' => ABSURD_WRAP_VALID_MAX, 'now' => '2026-06-15']],
    ['pesel [0,PHP_INT_MAX] @2026-06-15', 'pesel', ['minAge' => 0, 'maxAge' => PHP_INT_MAX, 'now' => '2026-06-15']],
    ['pesel [wrap-garbage x2] @2026-06-15', 'pesel', ['minAge' => ABSURD_WRAP_GARBAGE, 'maxAge' => ABSURD_WRAP_GARBAGE, 'now' => '2026-06-15']],
    ['pesel [30,wrap-same-day] @2026-06-15', 'pesel', ['minAge' => 30, 'maxAge' => ABSURD_WRAP_SAME_DAY, 'now' => '2026-06-15']],
    ['pesel bd 1988-07-15 @2026-06-15', 'pesel', ['birthDate' => '1988-07-15', 'now' => '2026-06-15']],
    ['pesel bd tomorrow @2026-06-15', 'pesel', ['birthDate' => 'tomorrow', 'now' => '2026-06-15']],
    ['pesel bd 1700-01-01 @2026-06-15', 'pesel', ['birthDate' => '1700-01-01', 'now' => '2026-06-15']],
    ['pesel bd 2300-01-01 @2350-06-15', 'pesel', ['birthDate' => '2300-01-01', 'now' => '2350-06-15']],
    ['pesel bd 1850-03-01 @2026-06-15', 'pesel', ['birthDate' => '1850-03-01', 'now' => '2026-06-15']],
    // ---- Partita IVA (seed-only and pinned clocks) ----
    ['piva seed only', 'piva', []],
];

// Stable two-clock profiles retain their order so captures have reproducible keys.
foreach ([
    'Stdnum\\AT\\Vat', 'Stdnum\\AT\\Vnr',
    'Stdnum\\AU\\Abn', 'Stdnum\\AU\\Acn', 'Stdnum\\AU\\Arbn', 'Stdnum\\AU\\Tfn',
    'Stdnum\\BE\\Bis', 'Stdnum\\BE\\Rrn', 'Stdnum\\BE\\Vat',
    'Stdnum\\BG\\Egn', 'Stdnum\\BG\\Vat', 'Stdnum\\CA\\Sin', 'Stdnum\\CA\\BusinessNumber', 'Stdnum\\CA\\GstHst', 'Stdnum\\CA\\Itn', 'Stdnum\\CA\\TrustAccountNumber', 'Stdnum\\CA\\Ttn', 'Stdnum\\CH\\Uid', 'Stdnum\\CH\\Vat', 'Stdnum\\CZ\\Rc', 'Stdnum\\CZ\\Vat',
    'Stdnum\\DE\\IdNr', 'Stdnum\\DE\\Vat', 'Stdnum\\DK\\Cpr', 'Stdnum\\DK\\Vat',
    'Stdnum\\EE\\Vat', 'Stdnum\\ES\\Dni', 'Stdnum\\ES\\Vat', 'Stdnum\\EU\\Eori', 'Stdnum\\EU\\Vat',
    'Stdnum\\FI\\Hetu', 'Stdnum\\FI\\Vat', 'Stdnum\\FR\\Nir', 'Stdnum\\FR\\Siren', 'Stdnum\\FR\\Siret', 'Stdnum\\FR\\Vat', 'Stdnum\\GB\\CompanyNumber', 'Stdnum\\GB\\Nino', 'Stdnum\\GB\\Utr', 'Stdnum\\GB\\Vat',
    'Stdnum\\Global\\Imei', 'Stdnum\\Global\\Imeisv', 'Stdnum\\Global\\Iso6346',
    'Stdnum\\Global\\Gln', 'Stdnum\\Global\\Sscc', 'Stdnum\\Global\\Doi', 'Stdnum\\Global\\Bic', 'Stdnum\\Global\\Iban', 'Stdnum\\Global\\Lei', 'Stdnum\\Global\\Isin',
    'Stdnum\\Global\\Gtin8', 'Stdnum\\Global\\Gtin12', 'Stdnum\\Global\\Gtin13', 'Stdnum\\Global\\Gtin14',
    'Stdnum\\Global\\Isbn10', 'Stdnum\\Global\\Isbn13', 'Stdnum\\Global\\Issn', 'Stdnum\\Global\\Ismn', 'Stdnum\\Global\\Isrc', 'Stdnum\\Global\\Iswc', 'Stdnum\\Global\\Isni', 'Stdnum\\Global\\Orcid', 'Stdnum\\Global\\Isan', 'Stdnum\\Global\\Visan',
    'Stdnum\\GR\\Amka', 'Stdnum\\GR\\Vat', 'Stdnum\\HR\\Vat', 'Stdnum\\HU\\Adoazonosito', 'Stdnum\\HU\\Vat',
    'Stdnum\\IE\\Pps', 'Stdnum\\IE\\Vat', 'Stdnum\\IT\\CodiceFiscale\\CodiceFiscale',
    'Stdnum\\LT\\AsmensKodas', 'Stdnum\\LT\\Vat', 'Stdnum\\LU\\LegalMatricule',
    'Stdnum\\LU\\Matricule', 'Stdnum\\LU\\Vat', 'Stdnum\\LV\\PersonasKods', 'Stdnum\\LV\\Vat',
    'Stdnum\\MT\\IdentityCard', 'Stdnum\\NL\\Bsn', 'Stdnum\\NL\\Vat',
    'Stdnum\\NO\\DNummer', 'Stdnum\\NO\\Fodselsnummer', 'Stdnum\\NO\\Organisasjonsnummer', 'Stdnum\\NO\\Vat', 'Stdnum\\PL\\Vat', 'Stdnum\\PT\\Vat',
    'Stdnum\\RO\\Nif', 'Stdnum\\RO\\Vat', 'Stdnum\\SE\\Personnummer',
    'Stdnum\\SE\\Samordningsnummer', 'Stdnum\\SE\\Vat', 'Stdnum\\SI\\Emso', 'Stdnum\\SI\\Vat',
    'Stdnum\\SK\\Rc', 'Stdnum\\SK\\Vat', 'Stdnum\\US\\Atin', 'Stdnum\\US\\Ein',
    'Stdnum\\US\\Itin', 'Stdnum\\US\\Ssn',
] as $class) {
    foreach (['2026-06-15', '2024-02-29'] as $reference) {
        $combinations[] = [$class.' defaults @'.$reference, $class, ['now' => $reference]];
    }
}

// The country-first banking selectors are observed as their own supported
// and unsupported profiles; their ordinary DE defaults above remain intact.
foreach ([Stdnum\Global\Bic::class, Stdnum\Global\Iban::class] as $class) {
    foreach (['2026-06-15', '2024-02-29'] as $reference) {
        foreach (['DE', 'RO', 'de', 'FR'] as $country) {
            $combinations[] = [$class.' country '.$country.' @'.$reference, $class, ['country' => $country, 'now' => $reference]];
        }
    }
}

foreach (['2026-06-15', '2024-02-29'] as $reference) {
    $combinations[] = [Stdnum\Global\Imo::class.' defaults @'.$reference, Stdnum\Global\Imo::class, ['now' => $reference]];
}

foreach (['2026-06-15', '2024-02-29'] as $reference) {
    $combinations[] = [Stdnum\Global\PaymentCardPan::class.' defaults @'.$reference, Stdnum\Global\PaymentCardPan::class, ['now' => $reference]];
}

foreach (['2026-06-15', '2024-02-29'] as $reference) {
    $combinations[] = [Stdnum\Global\RfCreditorReference::class.' defaults @'.$reference, Stdnum\Global\RfCreditorReference::class, ['now' => $reference]];
}

if (isset($baselineFakers)) {
    $aliases = ['cnp' => Stdnum\RO\Cnp\Cnp::class, 'pesel' => Stdnum\PL\Pesel\Pesel::class, 'piva' => Stdnum\IT\PartitaIva\PartitaIva::class];
    $profiled = array_map(static fn (array $row): string => $aliases[$row[1]] ?? $row[1], $combinations);
    $remaining = array_diff($baselineFakers, $profiled);
    sort($remaining, SORT_STRING);
    foreach ($remaining as $class) {
        $combinations[] = [$class.' defaults @2026-06-15', $class, ['now' => '2026-06-15']];
    }
}

return $combinations;
