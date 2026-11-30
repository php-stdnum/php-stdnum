<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\InvalidReason;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;

it('exposes generic invalid reasons implementing the marker', function (): void {
    expect(GenericInvalidReason::InvalidChecksum)->toBeInstanceOf(InvalidReason::class)
        ->and(GenericInvalidReason::InvalidChecksum->value)->toBe('invalid_checksum');
});

it('exposes the kind facet enum', function (): void {
    expect(Kind::Person->value)->toBe('person');
});

it('knows ISO 3166-1 alpha-2 codes and rejects unknown ones', function (): void {
    expect(Iso::RO->value)->toBe('RO')
        ->and(Iso::tryFrom('ZZ'))->toBeNull();
});

it('indexes the landed number types by ISO and kind', function (): void {
    Registry::flush();

    // Element-identity gate (was per-ISO + per-kind counts): each ISO
    // grouping and each kind facet must resolve to EXACTLY this set of registered
    // classes. A count is blind to which types answer it — a swap that preserves
    // arity, or a new type the moment the count is bumped, slips through. Keying
    // on the class (the stable identity) makes any add/remove/swap fail here.
    expect(Registry::all())->not->toBe([])
        ->and(array_column(Registry::byIso(Iso::FJ), 'class'))->toBe(['Stdnum\FJ\Passport', 'Stdnum\FJ\Tin'])
        ->and(array_column(Registry::byIso(Iso::BB), 'class'))->toBe(['Stdnum\BB\PostalCode', 'Stdnum\BB\Tin'])
        ->and(array_column(Registry::byIso(Iso::CW), 'class'))->toBe(['Stdnum\CW\Crib'])
        ->and(array_column(Registry::byIso(Iso::AW), 'class'))->toBe(['Stdnum\AW\Persoonsnummer'])
        ->and(array_column(Registry::byIso(Iso::AI), 'class'))->toBe(['Stdnum\AI\Postcode', 'Stdnum\AI\Tin'])
        ->and(array_column(Registry::byIso(Iso::BZ), 'class'))->toBe(['Stdnum\BZ\Passport', 'Stdnum\BZ\Tin'])
        ->and(array_column(Registry::byIso(Iso::CK), 'class'))->toBe(['Stdnum\CK\Rmd'])
        ->and(array_column(Registry::byIso(Iso::ZM), 'class'))->toBe(['Stdnum\ZM\Passport'])
        ->and(array_column(Registry::byIso(Iso::AG), 'class'))->toBe(['Stdnum\AG\Passport'])
        ->and(array_column(Registry::byIso(Iso::ET), 'class'))->toBe(['Stdnum\ET\Fin', 'Stdnum\ET\Postcode'])
        ->and(array_column(Registry::byIso(Iso::GW), 'class'))->toBe(['Stdnum\GW\Postcode'])
        ->and(array_column(Registry::byIso(Iso::HN), 'class'))->toBe(['Stdnum\HN\CodigoPostal'])
        ->and(array_column(Registry::byIso(Iso::LB), 'class'))->toBe(['Stdnum\LB\Passport', 'Stdnum\LB\Postcode'])
        ->and(array_column(Registry::byIso(Iso::OM), 'class'))->toBe(['Stdnum\OM\Passport', 'Stdnum\OM\Postcode', 'Stdnum\OM\Vatin'])
        ->and(array_column(Registry::byIso(Iso::WS), 'class'))->toBe(['Stdnum\WS\Passport', 'Stdnum\WS\Postcode'])
        ->and(array_column(Registry::byIso(Iso::KH), 'class'))->toBe(['Stdnum\KH\Passport', 'Stdnum\KH\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::TJ), 'class'))->toBe(['Stdnum\TJ\Passport', 'Stdnum\TJ\Postcode'])
        ->and(array_column(Registry::byIso(Iso::XK), 'class'))->toBe(['Stdnum\XK\Passport', 'Stdnum\XK\Postcode'])
        ->and(array_column(Registry::byIso(Iso::UG), 'class'))->toBe(['Stdnum\UG\Passport', 'Stdnum\UG\Postcode'])
        ->and(array_column(Registry::byIso(Iso::YE), 'class'))->toBe(['Stdnum\YE\Passport'])
        ->and(array_column(Registry::byIso(Iso::GY), 'class'))->toBe(['Stdnum\GY\Passport', 'Stdnum\GY\Postcode'])
        ->and(array_column(Registry::byIso(Iso::DM), 'class'))->toBe(['Stdnum\DM\Passport'])
        ->and(array_column(Registry::byIso(Iso::BS), 'class'))->toBe(['Stdnum\BS\Passport'])
        ->and(array_column(Registry::byIso(Iso::CI), 'class'))->toBe(['Stdnum\CI\Passport'])
        ->and(array_column(Registry::byIso(Iso::HT), 'class'))->toBe(['Stdnum\HT\CodePostal', 'Stdnum\HT\Passport'])
        ->and(array_column(Registry::byIso(Iso::LA), 'class'))->toBe(['Stdnum\LA\Passport', 'Stdnum\LA\Postcode'])
        ->and(array_column(Registry::byIso(Iso::CU), 'class'))->toBe(['Stdnum\CU\CodigoPostal', 'Stdnum\CU\Ni', 'Stdnum\CU\Passport'])
        ->and(array_column(Registry::byIso(Iso::TN), 'class'))->toBe(['Stdnum\TN\CodePostal', 'Stdnum\TN\Mf', 'Stdnum\TN\Passport'])
        ->and(array_column(Registry::byIso(Iso::SN), 'class'))->toBe(['Stdnum\SN\CodePostal', 'Stdnum\SN\Ninea', 'Stdnum\SN\Passport'])
        ->and(array_column(Registry::byIso(Iso::PS), 'class'))->toBe(['Stdnum\PS\Postcode'])
        ->and(array_column(Registry::byIso(Iso::CD), 'class'))->toBe(['Stdnum\CD\CodePostal'])
        ->and(array_column(Registry::byIso(Iso::MW), 'class'))->toBe(['Stdnum\MW\Postcode'])
        ->and(array_column(Registry::byIso(Iso::SD), 'class'))->toBe(['Stdnum\SD\Postcode'])
        ->and(array_column(Registry::byIso(Iso::MV), 'class'))->toBe(['Stdnum\MV\Postcode'])
        ->and(array_column(Registry::byIso(Iso::MG), 'class'))->toBe(['Stdnum\MG\CodePostal'])
        ->and(array_column(Registry::byIso(Iso::PG), 'class'))->toBe(['Stdnum\PG\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::BT), 'class'))->toBe(['Stdnum\BT\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::TM), 'class'))->toBe(['Stdnum\TM\Postcode'])
        ->and(array_column(Registry::byIso(Iso::NE), 'class'))->toBe(['Stdnum\NE\CodePostal'])
        ->and(array_column(Registry::byIso(Iso::LR), 'class'))->toBe(['Stdnum\LR\Postcode'])
        ->and(array_column(Registry::byIso(Iso::LS), 'class'))->toBe(['Stdnum\LS\Postcode'])
        ->and(array_column(Registry::byIso(Iso::SZ), 'class'))->toBe(['Stdnum\SZ\Postcode'])
        ->and(array_column(Registry::byIso(Iso::CV), 'class'))->toBe(['Stdnum\CV\CodigoPostal'])
        ->and(array_column(Registry::byIso(Iso::DJ), 'class'))->toBe(['Stdnum\DJ\CodePostal'])
        ->and(array_column(Registry::byIso(Iso::TL), 'class'))->toBe(['Stdnum\TL\CodigoPostal'])
        ->and(array_column(Registry::byIso(Iso::BM), 'class'))->toBe(['Stdnum\BM\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::KY), 'class'))->toBe(['Stdnum\KY\Postcode'])
        ->and(array_column(Registry::byIso(Iso::LC), 'class'))->toBe(['Stdnum\LC\Postcode'])
        ->and(array_column(Registry::byIso(Iso::KN), 'class'))->toBe(['Stdnum\KN\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::VC), 'class'))->toBe(['Stdnum\VC\Postcode'])
        ->and(array_column(Registry::byIso(Iso::VG), 'class'))->toBe(['Stdnum\VG\Postcode'])
        ->and(array_column(Registry::byIso(Iso::MS), 'class'))->toBe(['Stdnum\MS\Postcode'])
        ->and(array_column(Registry::byIso(Iso::KI), 'class'))->toBe(['Stdnum\KI\Postcode'])
        ->and(array_column(Registry::byIso(Iso::NR), 'class'))->toBe(['Stdnum\NR\Postcode'])
        ->and(array_column(Registry::byIso(Iso::NU), 'class'))->toBe(['Stdnum\NU\Postcode'])
        ->and(array_column(Registry::byIso(Iso::BF), 'class'))->toBe(['Stdnum\BF\CodePostal'])
        ->and(array_column(Registry::byIso(Iso::KM), 'class'))->toBe(['Stdnum\KM\CodePostal'])
        ->and(array_column(Registry::byIso(Iso::TV), 'class'))->toBe(['Stdnum\TV\Postcode'])
        ->and(array_column(Registry::byIso(Iso::GD), 'class'))->toBe(['Stdnum\GD\Passport', 'Stdnum\GD\Tin'])
        ->and(array_column(Registry::byIso(Iso::TT), 'class'))->toBe(['Stdnum\TT\Bir', 'Stdnum\TT\Passport', 'Stdnum\TT\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::SC), 'class'))->toBe(['Stdnum\SC\Tin'])
        ->and(array_column(Registry::byIso(Iso::JM), 'class'))->toBe(['Stdnum\JM\Passport', 'Stdnum\JM\Trn'])
        ->and(array_column(Registry::byIso(Iso::AF), 'class'))->toBe(['Stdnum\AF\Passport', 'Stdnum\AF\Postcode', 'Stdnum\AF\Tin'])
        ->and(array_column(Registry::byIso(Iso::TZ), 'class'))->toBe(['Stdnum\TZ\Nin', 'Stdnum\TZ\Passport', 'Stdnum\TZ\Postcode'])
        ->and(array_column(Registry::byIso(Iso::BO), 'class'))->toBe(['Stdnum\BO\Ci'])
        ->and(array_column(Registry::byIso(Iso::BH), 'class'))->toBe(['Stdnum\BH\Postcode', 'Stdnum\BH\Vat'])
        ->and(array_column(Registry::byIso(Iso::AO), 'class'))->toBe(['Stdnum\AO\Bi', 'Stdnum\AO\Nif', 'Stdnum\AO\Passport'])
        ->and(array_column(Registry::byIso(Iso::NP), 'class'))->toBe(['Stdnum\NP\Nid', 'Stdnum\NP\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::SV), 'class'))->toBe(['Stdnum\SV\CodigoPostal', 'Stdnum\SV\Nit', 'Stdnum\SV\Passport'])
        ->and(array_column(Registry::byIso(Iso::MK), 'class'))->toBe(['Stdnum\MK\Edb', 'Stdnum\MK\Jmbg', 'Stdnum\MK\PostenskiBroj'])
        ->and(array_column(Registry::byIso(Iso::MZ), 'class'))->toBe(['Stdnum\MZ\Bi', 'Stdnum\MZ\Cep', 'Stdnum\MZ\Nuit'])
        ->and(array_column(Registry::byIso(Iso::MU), 'class'))->toBe(['Stdnum\MU\Nid', 'Stdnum\MU\Postcode'])
        ->and(array_column(Registry::byIso(Iso::FO), 'class'))->toBe(['Stdnum\FO\Postnummar', 'Stdnum\FO\Vn'])
        ->and(array_column(Registry::byIso(Iso::DO), 'class'))->toBe(['Stdnum\DO\Cedula', 'Stdnum\DO\CodigoPostal', 'Stdnum\DO\Ncf', 'Stdnum\DO\Passport', 'Stdnum\DO\Rnc'])
        ->and(array_column(Registry::byIso(Iso::RO), 'class'))->toBe(['Stdnum\RO\CaenRev2', 'Stdnum\RO\CaenRev3', 'Stdnum\RO\Cnp\Cnp', 'Stdnum\RO\CodPostal', 'Stdnum\RO\Nif', 'Stdnum\RO\Onrc', 'Stdnum\RO\Passport', 'Stdnum\RO\Vat'])
        ->and(array_column(Registry::byIso(Iso::PL), 'class'))->toBe(['Stdnum\PL\Krs', 'Stdnum\PL\Passport', 'Stdnum\PL\Pesel\Pesel', 'Stdnum\PL\Pna', 'Stdnum\PL\Regon', 'Stdnum\PL\Vat'])
        ->and(array_column(Registry::byIso(Iso::IT), 'class'))->toBe(['Stdnum\IT\Aic', 'Stdnum\IT\Cap', 'Stdnum\IT\CodiceFiscale\CodiceFiscale', 'Stdnum\IT\PartitaIva\PartitaIva', 'Stdnum\IT\Passport'])
        ->and(array_column(Registry::byIso(Iso::DE), 'class'))->toBe(['Stdnum\DE\IdNr', 'Stdnum\DE\LeitwegId', 'Stdnum\DE\Passport', 'Stdnum\DE\Personalausweis', 'Stdnum\DE\Postleitzahl', 'Stdnum\DE\Steuernummer', 'Stdnum\DE\Svnr', 'Stdnum\DE\Vat', 'Stdnum\DE\WIdNr', 'Stdnum\DE\Wkn'])
        ->and(array_column(Registry::byIso(Iso::NL), 'class'))->toBe(['Stdnum\NL\Brin', 'Stdnum\NL\Bsn', 'Stdnum\NL\Kvk', 'Stdnum\NL\Onderwijsnummer', 'Stdnum\NL\Passport', 'Stdnum\NL\Postcode', 'Stdnum\NL\Rsin', 'Stdnum\NL\Vat'])
        ->and(array_column(Registry::byIso(Iso::FR), 'class'))->toBe(['Stdnum\FR\CodePostal', 'Stdnum\FR\Nif', 'Stdnum\FR\Nir', 'Stdnum\FR\Passport', 'Stdnum\FR\Siren', 'Stdnum\FR\Siret', 'Stdnum\FR\Vat'])
        ->and(array_column(Registry::byIso(Iso::ES), 'class'))->toBe(['Stdnum\ES\Cae', 'Stdnum\ES\Ccc',
'Stdnum\ES\Cups',
'Stdnum\ES\Dni', 'Stdnum\ES\Nss', 'Stdnum\ES\Passport', 'Stdnum\ES\PostalCode', 'Stdnum\ES\ReferenciaCatastral', 'Stdnum\ES\Vat'])
        ->and(array_column(Registry::byIso(Iso::ID), 'class'))->toBe(['Stdnum\ID\KodePos', 'Stdnum\ID\Nik', 'Stdnum\ID\Npwp'])
        ->and(array_column(Registry::byIso(Iso::IN), 'class'))->toBe(['Stdnum\IN\Aadhaar', 'Stdnum\IN\Cin', 'Stdnum\IN\Din', 'Stdnum\IN\Epic', 'Stdnum\IN\Gstin', 'Stdnum\IN\Ifsc', 'Stdnum\IN\Llpin', 'Stdnum\IN\Pan', 'Stdnum\IN\Passport', 'Stdnum\IN\Pin', 'Stdnum\IN\Tan', 'Stdnum\IN\Udyam'])
        ->and(array_column(Registry::byIso(Iso::MX), 'class'))->toBe(['Stdnum\MX\Clabe', 'Stdnum\MX\CodigoPostal', 'Stdnum\MX\Curp', 'Stdnum\MX\Passport', 'Stdnum\MX\Rfc'])
        ->and(array_column(Registry::byIso(Iso::BR), 'class'))->toBe(['Stdnum\BR\Cep', 'Stdnum\BR\Cnpj', 'Stdnum\BR\Cpf', 'Stdnum\BR\Nis', 'Stdnum\BR\Passport'])
        ->and(array_column(Registry::byIso(Iso::AE), 'class'))->toBe(['Stdnum\AE\EmiratesId', 'Stdnum\AE\Trn'])
        ->and(array_column(Registry::byIso(Iso::EC), 'class'))->toBe(['Stdnum\EC\Ci', 'Stdnum\EC\CodigoPostal', 'Stdnum\EC\Passport', 'Stdnum\EC\Ruc'])
        ->and(array_column(Registry::byIso(Iso::GH), 'class'))->toBe(['Stdnum\GH\OrganisationalTin', 'Stdnum\GH\Passport', 'Stdnum\GH\Postcode'])
        ->and(array_column(Registry::byIso(Iso::MA), 'class'))->toBe(['Stdnum\MA\CodePostal', 'Stdnum\MA\Ice'])
        ->and(array_column(Registry::byIso(Iso::DZ), 'class'))->toBe(['Stdnum\DZ\CodePostal', 'Stdnum\DZ\Nif', 'Stdnum\DZ\Passport'])
        ->and(array_column(Registry::byIso(Iso::EG), 'class'))->toBe(['Stdnum\EG\NationalId', 'Stdnum\EG\Passport', 'Stdnum\EG\Postcode', 'Stdnum\EG\Tn'])
        ->and(array_column(Registry::byIso(Iso::SA), 'class'))->toBe(['Stdnum\SA\NationalId', 'Stdnum\SA\Passport', 'Stdnum\SA\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::JP), 'class'))->toBe(['Stdnum\JP\CorporateNumber', 'Stdnum\JP\IndividualNumber', 'Stdnum\JP\InvoiceRegistrationNumber', 'Stdnum\JP\Passport', 'Stdnum\JP\Postcode'])
        ->and(array_column(Registry::byIso(Iso::BE), 'class'))->toBe(['Stdnum\BE\Bis', 'Stdnum\BE\Eid', 'Stdnum\BE\OgmVcs', 'Stdnum\BE\Passport', 'Stdnum\BE\Postcode', 'Stdnum\BE\Rrn', 'Stdnum\BE\Vat'])
        ->and(array_column(Registry::byIso(Iso::SE), 'class'))->toBe(['Stdnum\SE\Orgnr', 'Stdnum\SE\Passport', 'Stdnum\SE\Personnummer', 'Stdnum\SE\Postnummer', 'Stdnum\SE\Samordningsnummer', 'Stdnum\SE\Vat'])
        ->and(array_column(Registry::byIso(Iso::AT), 'class'))->toBe(['Stdnum\AT\Firmenbuchnummer', 'Stdnum\AT\Passport', 'Stdnum\AT\Postleitzahl', 'Stdnum\AT\Tin', 'Stdnum\AT\Vat', 'Stdnum\AT\Vnr'])
        ->and(array_column(Registry::byIso(Iso::PT), 'class'))->toBe(['Stdnum\PT\CitizenCard',
'Stdnum\PT\CodigoPostal',
'Stdnum\PT\Passport', 'Stdnum\PT\Vat'])
        ->and(array_column(Registry::byIso(Iso::FI), 'class'))->toBe(['Stdnum\FI\AssociationId', 'Stdnum\FI\Hetu', 'Stdnum\FI\Passport', 'Stdnum\FI\Postinumero', 'Stdnum\FI\Vat', 'Stdnum\FI\Veronumero', 'Stdnum\FI\Ytunnus'])
        ->and(array_column(Registry::byIso(Iso::DK), 'class'))->toBe(['Stdnum\DK\Cpr', 'Stdnum\DK\Passport', 'Stdnum\DK\Postnummer', 'Stdnum\DK\Vat'])
        ->and(array_column(Registry::byIso(Iso::GR), 'class'))->toBe(['Stdnum\GR\Amka', 'Stdnum\GR\Passport', 'Stdnum\GR\Tk', 'Stdnum\GR\Vat'])
        ->and(array_column(Registry::byIso(Iso::HR), 'class'))->toBe(['Stdnum\HR\Passport', 'Stdnum\HR\PostanskiBroj', 'Stdnum\HR\Vat'])
        ->and(array_column(Registry::byIso(Iso::IE), 'class'))->toBe(['Stdnum\IE\CroCompanyNumber', 'Stdnum\IE\Eircode', 'Stdnum\IE\Passport', 'Stdnum\IE\Pps', 'Stdnum\IE\Vat'])
        ->and(array_column(Registry::byIso(Iso::CZ), 'class'))->toBe(['Stdnum\CZ\BankAccount',
'Stdnum\CZ\Ico', 'Stdnum\CZ\Passport', 'Stdnum\CZ\Psc', 'Stdnum\CZ\Rc', 'Stdnum\CZ\Vat'])
        ->and(array_column(Registry::byIso(Iso::HU), 'class'))->toBe(['Stdnum\HU\Adoazonosito', 'Stdnum\HU\Iranyitoszam', 'Stdnum\HU\Passport', 'Stdnum\HU\Vat'])
        ->and(array_column(Registry::byIso(Iso::SK), 'class'))->toBe(['Stdnum\SK\Ico', 'Stdnum\SK\Passport', 'Stdnum\SK\Psc', 'Stdnum\SK\Rc', 'Stdnum\SK\Vat'])
        ->and(array_column(Registry::byIso(Iso::SI), 'class'))->toBe(['Stdnum\SI\Emso', 'Stdnum\SI\Maticna', 'Stdnum\SI\Passport', 'Stdnum\SI\PostnaStevilka', 'Stdnum\SI\Vat'])
        ->and(array_column(Registry::byIso(Iso::BG), 'class'))->toBe(['Stdnum\BG\Egn', 'Stdnum\BG\Passport', 'Stdnum\BG\Pnf', 'Stdnum\BG\Postcode', 'Stdnum\BG\Vat'])
        ->and(array_column(Registry::byIso(Iso::EE), 'class'))->toBe(['Stdnum\EE\Isikukood', 'Stdnum\EE\Passport', 'Stdnum\EE\Registrikood', 'Stdnum\EE\Sihtnumber', 'Stdnum\EE\Vat'])
        ->and(array_column(Registry::byIso(Iso::MT), 'class'))->toBe(['Stdnum\MT\IdentityCard', 'Stdnum\MT\Passport', 'Stdnum\MT\Postcode', 'Stdnum\MT\Vat'])
        ->and(array_column(Registry::byIso(Iso::CY), 'class'))->toBe(['Stdnum\CY\Passport', 'Stdnum\CY\PostalCode', 'Stdnum\CY\Vat'])
        ->and(array_column(Registry::byIso(Iso::LV), 'class'))->toBe(['Stdnum\LV\Passport', 'Stdnum\LV\PastaIndekss', 'Stdnum\LV\PersonasKods', 'Stdnum\LV\Vat'])
        ->and(array_column(Registry::byIso(Iso::LT), 'class'))->toBe(['Stdnum\LT\AsmensKodas', 'Stdnum\LT\Passport', 'Stdnum\LT\PastoKodas', 'Stdnum\LT\Vat'])
        ->and(array_column(Registry::byIso(Iso::LU), 'class'))->toBe(['Stdnum\LU\CodePostal', 'Stdnum\LU\LegalMatricule', 'Stdnum\LU\Matricule', 'Stdnum\LU\Passport', 'Stdnum\LU\Vat'])
        ->and(array_column(Registry::byIso(Iso::BY), 'class'))->toBe(['Stdnum\BY\Passport', 'Stdnum\BY\Postcode', 'Stdnum\BY\Unp'])
        ->and(array_column(Registry::byIso(Iso::RU), 'class'))->toBe(['Stdnum\RU\Inn',
        'Stdnum\RU\Ogrn', 'Stdnum\RU\Passport', 'Stdnum\RU\Postcode'])
        ->and(array_column(Registry::byIso(Iso::TR), 'class'))->toBe(['Stdnum\TR\Mersis',
'Stdnum\TR\Passport', 'Stdnum\TR\PostaKodu', 'Stdnum\TR\TcKimlik', 'Stdnum\TR\Vkn'])
        ->and(array_column(Registry::byIso(Iso::GE), 'class'))->toBe(['Stdnum\GE\Nid', 'Stdnum\GE\Passport', 'Stdnum\GE\Postcode'])
        ->and(array_column(Registry::byIso(Iso::AD), 'class'))->toBe(['Stdnum\AD\CodiPostal', 'Stdnum\AD\Nrt', 'Stdnum\AD\Passport'])
        ->and(array_column(Registry::byIso(Iso::SM), 'class'))->toBe(['Stdnum\SM\Coe', 'Stdnum\SM\Passport'])
        ->and(array_column(Registry::byIso(Iso::AM), 'class'))->toBe(['Stdnum\AM\Passport', 'Stdnum\AM\Postcode', 'Stdnum\AM\Tin'])
        ->and(array_column(Registry::byIso(Iso::CN), 'class'))->toBe(['Stdnum\CN\Passport', 'Stdnum\CN\PostalCode', 'Stdnum\CN\Ric', 'Stdnum\CN\Uscc'])
        ->and(array_column(Registry::byIso(Iso::KR), 'class'))->toBe(['Stdnum\KR\Brn', 'Stdnum\KR\Passport', 'Stdnum\KR\PostalCode', 'Stdnum\KR\Rrn'])
        ->and(array_column(Registry::byIso(Iso::AR), 'class'))->toBe(['Stdnum\AR\Cbu', 'Stdnum\AR\Cpa', 'Stdnum\AR\Cuit', 'Stdnum\AR\Cvu', 'Stdnum\AR\Dni', 'Stdnum\AR\Passport'])
        ->and(array_column(Registry::byIso(Iso::VN), 'class'))->toBe(['Stdnum\VN\Mst', 'Stdnum\VN\Passport', 'Stdnum\VN\PostalCode'])
        ->and(array_column(Registry::byIso(Iso::CO), 'class'))->toBe(['Stdnum\CO\CodigoPostal', 'Stdnum\CO\Nit', 'Stdnum\CO\Nuip', 'Stdnum\CO\Passport'])
        ->and(array_column(Registry::byIso(Iso::SG), 'class'))->toBe(['Stdnum\SG\Fin', 'Stdnum\SG\Nric', 'Stdnum\SG\Passport', 'Stdnum\SG\PostalCode', 'Stdnum\SG\Uen'])
        ->and(array_column(Registry::byIso(Iso::NZ), 'class'))->toBe(['Stdnum\NZ\BankAccount',
'Stdnum\NZ\Ird', 'Stdnum\NZ\Passport', 'Stdnum\NZ\Postcode'])
        ->and(array_column(Registry::byIso(Iso::TW), 'class'))->toBe(['Stdnum\TW\Natid', 'Stdnum\TW\Passport', 'Stdnum\TW\TaxCode', 'Stdnum\TW\Ubn', 'Stdnum\TW\Ui', 'Stdnum\TW\ZipCode'])
        ->and(array_column(Registry::byIso(Iso::CL), 'class'))->toBe(['Stdnum\CL\CodigoPostal', 'Stdnum\CL\Passport', 'Stdnum\CL\Rut'])
        ->and(array_column(Registry::byIso(Iso::IR), 'class'))->toBe(['Stdnum\IR\Passport', 'Stdnum\IR\Postcode'])
        ->and(array_column(Registry::byIso(Iso::PE), 'class'))->toBe(['Stdnum\PE\Ce', 'Stdnum\PE\Cpn', 'Stdnum\PE\Cui', 'Stdnum\PE\Passport', 'Stdnum\PE\Ruc'])
        ->and(array_column(Registry::byIso(Iso::QA), 'class'))->toBe(['Stdnum\QA\Passport'])
        ->and(array_column(Registry::byIso(Iso::MY), 'class'))->toBe(['Stdnum\MY\Nric', 'Stdnum\MY\Passport', 'Stdnum\MY\Poskod'])
        ->and(array_column(Registry::byIso(Iso::TH), 'class'))->toBe(['Stdnum\TH\Moa', 'Stdnum\TH\Passport', 'Stdnum\TH\Pin', 'Stdnum\TH\Postcode'])
        ->and(array_column(Registry::byIso(Iso::ZA), 'class'))->toBe(['Stdnum\ZA\EnterpriseRegistrationNumber', 'Stdnum\ZA\Idnr', 'Stdnum\ZA\Passport', 'Stdnum\ZA\Postcode', 'Stdnum\ZA\Tin', 'Stdnum\ZA\Vat'])
        ->and(array_column(Registry::byIso(Iso::NG), 'class'))->toBe(['Stdnum\NG\JtbTin', 'Stdnum\NG\Nin', 'Stdnum\NG\Passport', 'Stdnum\NG\Postcode', 'Stdnum\NG\Rc', 'Stdnum\NG\TaxId'])
        ->and(array_column(Registry::byIso(Iso::PH), 'class'))->toBe(['Stdnum\PH\Passport', 'Stdnum\PH\Pcn', 'Stdnum\PH\Tin', 'Stdnum\PH\ZipCode'])
        ->and(array_column(Registry::byIso(Iso::PK), 'class'))->toBe(['Stdnum\PK\Cnic', 'Stdnum\PK\Ntn', 'Stdnum\PK\Passport', 'Stdnum\PK\Postcode'])
        ->and(array_column(Registry::byIso(Iso::AZ), 'class'))->toBe(['Stdnum\AZ\Fin', 'Stdnum\AZ\Passport', 'Stdnum\AZ\Postcode', 'Stdnum\AZ\Voen'])
        ->and(array_column(Registry::byIso(Iso::KZ), 'class'))->toBe(['Stdnum\KZ\Passport', 'Stdnum\KZ\Postcode'])
        ->and(array_column(Registry::byIso(Iso::UZ), 'class'))->toBe(['Stdnum\UZ\Passport', 'Stdnum\UZ\Postcode'])
        ->and(array_column(Registry::byIso(Iso::LI), 'class'))->toBe(['Stdnum\LI\Passport', 'Stdnum\LI\Peid'])
        ->and(array_column(Registry::byIso(Iso::AL), 'class'))->toBe(['Stdnum\AL\KodiPostar', 'Stdnum\AL\Nipt', 'Stdnum\AL\Passport'])
        ->and(array_column(Registry::byIso(Iso::BA), 'class'))->toBe(['Stdnum\BA\Jib', 'Stdnum\BA\Jmbg', 'Stdnum\BA\Passport', 'Stdnum\BA\PostanskiBroj', 'Stdnum\BA\Vat'])
        ->and(array_column(Registry::byIso(Iso::ME), 'class'))->toBe(['Stdnum\ME\Jmbg', 'Stdnum\ME\Passport', 'Stdnum\ME\Pib', 'Stdnum\ME\PostanskiBroj'])
        ->and(array_column(Registry::byIso(Iso::MD), 'class'))->toBe(['Stdnum\MD\CodPostal', 'Stdnum\MD\Idno',
        'Stdnum\MD\Passport'])
        ->and(array_column(Registry::byIso(Iso::UA), 'class'))->toBe(['Stdnum\UA\Edrpou', 'Stdnum\UA\Passport', 'Stdnum\UA\Postcode', 'Stdnum\UA\Rntrc'])
        ->and(array_column(Registry::byIso(Iso::RS), 'class'))->toBe(['Stdnum\RS\Jmbg', 'Stdnum\RS\Pak', 'Stdnum\RS\Passport', 'Stdnum\RS\Pib'])
        ->and(array_column(Registry::byIso(Iso::NO), 'class'))->toBe(['Stdnum\NO\DNummer', 'Stdnum\NO\Fodselsnummer', 'Stdnum\NO\Kontonummer', 'Stdnum\NO\Organisasjonsnummer', 'Stdnum\NO\Passport', 'Stdnum\NO\Postnummer', 'Stdnum\NO\Vat'])
        ->and(array_column(Registry::byIso(Iso::CH), 'class'))->toBe(['Stdnum\CH\Ahv', 'Stdnum\CH\Passport', 'Stdnum\CH\Plz', 'Stdnum\CH\QrReference', 'Stdnum\CH\Uid', 'Stdnum\CH\Vat'])
        ->and(array_column(Registry::byIso(Iso::IL), 'class'))->toBe(['Stdnum\IL\Hp', 'Stdnum\IL\Idnr', 'Stdnum\IL\Mikud'])
        ->and(array_column(Registry::byIso(Iso::LK), 'class'))->toBe(['Stdnum\LK\Nic', 'Stdnum\LK\Passport', 'Stdnum\LK\Postcode'])
        ->and(array_column(Registry::byIso(Iso::UY), 'class'))->toBe(['Stdnum\UY\Cedula', 'Stdnum\UY\CodigoPostal', 'Stdnum\UY\Nie', 'Stdnum\UY\Passport', 'Stdnum\UY\Rut'])
        ->and(array_column(Registry::byIso(Iso::IS), 'class'))->toBe(['Stdnum\IS\Kennitala', 'Stdnum\IS\Postnumer', 'Stdnum\IS\Vsk'])
        ->and(array_column(Registry::byIso(Iso::KE), 'class'))->toBe(['Stdnum\KE\Pin', 'Stdnum\KE\Postcode'])
        ->and(array_column(Registry::byIso(Iso::CR), 'class'))->toBe(['Stdnum\CR\CodigoPostal', 'Stdnum\CR\Cpf', 'Stdnum\CR\Cpj', 'Stdnum\CR\Dimex', 'Stdnum\CR\Passport'])
        ->and(array_column(Registry::byIso(Iso::GT), 'class'))->toBe(['Stdnum\GT\CodigoPostal', 'Stdnum\GT\Cui', 'Stdnum\GT\Nit', 'Stdnum\GT\Passport'])
        ->and(array_column(Registry::byIso(Iso::PY), 'class'))->toBe(['Stdnum\PY\Cedula', 'Stdnum\PY\CodigoPostal', 'Stdnum\PY\Passport', 'Stdnum\PY\Ruc'])
        ->and(array_column(Registry::byIso(Iso::VE), 'class'))->toBe(['Stdnum\VE\Passport', 'Stdnum\VE\Rif', 'Stdnum\VE\ZonaPostal'])
        ->and(array_column(Registry::byIso(Iso::EU), 'class'))->toBe(['Stdnum\EU\Banknote', 'Stdnum\EU\EcNumber', 'Stdnum\EU\Eori', 'Stdnum\EU\Excise', 'Stdnum\EU\NaceRev2', 'Stdnum\EU\NaceRev21', 'Stdnum\EU\Oss', 'Stdnum\EU\Vat'])
        ->and(array_column(Registry::byKind(Kind::Person), 'class'))->toBe([
        'Stdnum\AD\Nrt',
        'Stdnum\AD\Passport',
        'Stdnum\AE\EmiratesId',
        'Stdnum\AF\Passport',
        'Stdnum\AF\Tin',
        'Stdnum\AG\Passport',
        'Stdnum\AI\Tin',
        'Stdnum\AL\Nipt',
        'Stdnum\AL\Passport',
        'Stdnum\AM\Passport',
        'Stdnum\AM\Tin',
        'Stdnum\AO\Bi',
        'Stdnum\AO\Nif',
        'Stdnum\AO\Passport',
        'Stdnum\AR\Dni',
        'Stdnum\AR\Passport',
        'Stdnum\AT\Firmenbuchnummer',
        'Stdnum\AT\Passport',
        'Stdnum\AT\Tin',
        'Stdnum\AT\Vnr',
        'Stdnum\AU\Abn',
        'Stdnum\AU\Passport',
        'Stdnum\AU\Tfn',
        'Stdnum\AW\Persoonsnummer',
        'Stdnum\AZ\Fin',
        'Stdnum\AZ\Passport',
        'Stdnum\AZ\Voen',
        'Stdnum\BA\Jib',
        'Stdnum\BA\Jmbg',
        'Stdnum\BA\Passport',
        'Stdnum\BB\Tin',
        'Stdnum\BD\Nid',
        'Stdnum\BE\Bis',
        'Stdnum\BE\Passport',
        'Stdnum\BE\Rrn',
        'Stdnum\BG\Egn',
        'Stdnum\BG\Passport',
        'Stdnum\BG\Pnf',
        'Stdnum\BG\Vat',
        'Stdnum\BO\Ci',
        'Stdnum\BR\Cnpj',
        'Stdnum\BR\Cpf',
        'Stdnum\BR\Nis',
        'Stdnum\BR\Passport',
        'Stdnum\BS\Passport',
        'Stdnum\BY\Passport',
        'Stdnum\BY\Unp',
        'Stdnum\BZ\Passport',
        'Stdnum\BZ\Tin',
        'Stdnum\CA\BcPhn',
        'Stdnum\CA\Itn',
        'Stdnum\CA\Passport',
        'Stdnum\CA\Sin',
        'Stdnum\CA\Ttn',
        'Stdnum\CH\Ahv',
        'Stdnum\CH\Passport',
        'Stdnum\CI\Passport',
        'Stdnum\CK\Rmd',
        'Stdnum\CL\Passport',
        'Stdnum\CL\Rut',
        'Stdnum\CN\Passport',
        'Stdnum\CN\Ric',
        'Stdnum\CO\Nit',
        'Stdnum\CO\Nuip',
        'Stdnum\CO\Passport',
        'Stdnum\CR\Cpf',
        'Stdnum\CR\Dimex',
        'Stdnum\CR\Passport',
        'Stdnum\CU\Ni',
        'Stdnum\CU\Passport',
        'Stdnum\CW\Crib',
        'Stdnum\CY\Passport',
        'Stdnum\CY\Vat',
        'Stdnum\CZ\Passport',
        'Stdnum\CZ\Rc',
        'Stdnum\CZ\Vat',
        'Stdnum\DE\IdNr',
        'Stdnum\DE\Passport',
        'Stdnum\DE\Svnr',
        'Stdnum\DK\Cpr',
        'Stdnum\DK\Passport',
        'Stdnum\DM\Passport',
        'Stdnum\DO\Cedula',
        'Stdnum\DO\Passport',
        'Stdnum\DO\Rnc',
        'Stdnum\DZ\Nif',
        'Stdnum\DZ\Passport',
        'Stdnum\EC\Ci',
        'Stdnum\EC\Passport',
        'Stdnum\EC\Ruc',
        'Stdnum\EE\Isikukood',
        'Stdnum\EE\Passport',
        'Stdnum\EG\NationalId',
        'Stdnum\EG\Passport',
        'Stdnum\EG\Tn',
        'Stdnum\ES\Dni',
        'Stdnum\ES\Nss',
        'Stdnum\ES\Passport',
        'Stdnum\ES\Vat',
        'Stdnum\ET\Fin',
        'Stdnum\FI\Hetu',
        'Stdnum\FI\Passport',
        'Stdnum\FI\Veronumero',
        'Stdnum\FJ\Passport',
        'Stdnum\FJ\Tin',
        'Stdnum\FO\Vn',
        'Stdnum\FR\Nif',
        'Stdnum\FR\Nir',
        'Stdnum\FR\Passport',
        'Stdnum\GB\Nhs',
        'Stdnum\GB\Nino',
        'Stdnum\GB\Passport',
        'Stdnum\GB\Upn',
        'Stdnum\GD\Passport',
        'Stdnum\GD\Tin',
        'Stdnum\GE\Nid',
        'Stdnum\GE\Passport',
        'Stdnum\GH\Passport',
        'Stdnum\GN\Nifp',
        'Stdnum\GR\Amka',
        'Stdnum\GR\Passport',
        'Stdnum\GR\Vat',
        'Stdnum\GT\Cui',
        'Stdnum\GT\Nit',
        'Stdnum\GT\Passport',
        'Stdnum\GY\Passport',
        'Stdnum\HK\Hkid',
        'Stdnum\HR\Passport',
        'Stdnum\HR\Vat',
        'Stdnum\HT\Passport',
        'Stdnum\HU\Adoazonosito',
        'Stdnum\HU\Passport',
        'Stdnum\ID\Nik',
        'Stdnum\IE\Passport',
        'Stdnum\IE\Pps',
        'Stdnum\IE\Vat',
        'Stdnum\IL\Idnr',
        'Stdnum\IN\Aadhaar',
        'Stdnum\IN\Din',
        'Stdnum\IN\Epic',
        'Stdnum\IN\Gstin',
        'Stdnum\IN\Pan',
        'Stdnum\IN\Passport',
        'Stdnum\IR\Passport',
        'Stdnum\IS\Kennitala',
        'Stdnum\IS\Vsk',
        'Stdnum\IT\CodiceFiscale\CodiceFiscale',
        'Stdnum\IT\Passport',
        'Stdnum\JM\Passport',
        'Stdnum\JM\Trn',
        'Stdnum\JP\IndividualNumber',
        'Stdnum\JP\InvoiceRegistrationNumber',
        'Stdnum\JP\Passport',
        'Stdnum\KE\Pin',
        'Stdnum\KH\Passport',
        'Stdnum\KR\Brn',
        'Stdnum\KR\Passport',
        'Stdnum\KR\Rrn',
        'Stdnum\KZ\Passport',
        'Stdnum\LA\Passport',
        'Stdnum\LB\Passport',
        'Stdnum\LI\Passport',
        'Stdnum\LI\Peid',
        'Stdnum\LK\Nic',
        'Stdnum\LK\Passport',
        'Stdnum\LT\AsmensKodas',
        'Stdnum\LT\Passport',
        'Stdnum\LU\Matricule',
        'Stdnum\LU\Passport',
        'Stdnum\LV\Passport',
        'Stdnum\LV\PersonasKods',
        'Stdnum\LV\Vat',
        'Stdnum\MA\Ice',
        'Stdnum\MD\Passport',
        'Stdnum\ME\Jmbg',
        'Stdnum\ME\Passport',
        'Stdnum\ME\Pib',
        'Stdnum\MK\Edb',
        'Stdnum\MK\Jmbg',
        'Stdnum\MT\IdentityCard',
        'Stdnum\MT\Passport',
        'Stdnum\MU\Nid',
        'Stdnum\MX\Curp',
        'Stdnum\MX\Passport',
        'Stdnum\MX\Rfc',
        'Stdnum\MY\Nric',
        'Stdnum\MY\Passport',
        'Stdnum\MZ\Bi',
        'Stdnum\MZ\Nuit',
        'Stdnum\NG\JtbTin',
        'Stdnum\NG\Nin',
        'Stdnum\NG\Passport',
        'Stdnum\NG\TaxId',
        'Stdnum\NL\Bsn',
        'Stdnum\NL\Onderwijsnummer',
        'Stdnum\NL\Passport',
        'Stdnum\NO\DNummer',
        'Stdnum\NO\Fodselsnummer',
        'Stdnum\NO\Passport',
        'Stdnum\NP\Nid',
        'Stdnum\NZ\Ird',
        'Stdnum\NZ\Passport',
        'Stdnum\OM\Passport',
        'Stdnum\OM\Vatin',
        'Stdnum\PE\Cui',
        'Stdnum\PE\Passport',
        'Stdnum\PE\Ruc',
        'Stdnum\PH\Passport',
        'Stdnum\PH\Pcn',
        'Stdnum\PH\Tin',
        'Stdnum\PK\Cnic',
        'Stdnum\PK\Ntn',
        'Stdnum\PK\Passport',
        'Stdnum\PL\Passport',
        'Stdnum\PL\Pesel\Pesel',
        'Stdnum\PL\Vat',
        'Stdnum\PT\Passport',
        'Stdnum\PT\Vat',
        'Stdnum\PY\Cedula',
        'Stdnum\PY\Passport',
        'Stdnum\PY\Ruc',
        'Stdnum\QA\Passport',
        'Stdnum\RO\Cnp\Cnp',
        'Stdnum\RO\Nif',
        'Stdnum\RO\Onrc',
        'Stdnum\RO\Passport',
        'Stdnum\RO\Vat',
        'Stdnum\RS\Jmbg',
        'Stdnum\RS\Passport',
        'Stdnum\RS\Pib',
        'Stdnum\RU\Inn',
        'Stdnum\RU\Passport',
        'Stdnum\SA\NationalId',
        'Stdnum\SA\Passport',
        'Stdnum\SC\Tin',
        'Stdnum\SE\Passport',
        'Stdnum\SE\Personnummer',
        'Stdnum\SE\Samordningsnummer',
        'Stdnum\SG\Fin',
        'Stdnum\SG\Nric',
        'Stdnum\SG\Passport',
        'Stdnum\SI\Emso',
        'Stdnum\SI\Passport',
        'Stdnum\SI\Vat',
        'Stdnum\SK\Ico',
        'Stdnum\SK\Passport',
        'Stdnum\SK\Rc',
        'Stdnum\SK\Vat',
        'Stdnum\SM\Coe',
        'Stdnum\SM\Passport',
        'Stdnum\SN\Passport',
        'Stdnum\SV\Nit',
        'Stdnum\SV\Passport',
        'Stdnum\TH\Passport',
        'Stdnum\TH\Pin',
        'Stdnum\TJ\Passport',
        'Stdnum\TN\Mf',
        'Stdnum\TN\Passport',
        'Stdnum\TR\Passport',
        'Stdnum\TR\TcKimlik',
        'Stdnum\TR\Vkn',
        'Stdnum\TT\Bir',
        'Stdnum\TT\Passport',
        'Stdnum\TW\Natid',
        'Stdnum\TW\Passport',
        'Stdnum\TW\TaxCode',
        'Stdnum\TW\Ui',
        'Stdnum\TZ\Nin',
        'Stdnum\TZ\Passport',
        'Stdnum\UA\Passport',
        'Stdnum\UA\Rntrc',
        'Stdnum\UG\Passport',
        'Stdnum\US\Atin',
        'Stdnum\US\Cage',
        'Stdnum\US\Ein',
        'Stdnum\US\Itin',
        'Stdnum\US\Mbi',
        'Stdnum\US\Npi',
        'Stdnum\US\Passport',
        'Stdnum\US\Ptin',
        'Stdnum\US\Ssn',
        'Stdnum\US\Uei',
        'Stdnum\UY\Cedula',
        'Stdnum\UY\Nie',
        'Stdnum\UY\Passport',
        'Stdnum\UY\Rut',
        'Stdnum\UZ\Passport',
        'Stdnum\VE\Passport',
        'Stdnum\VE\Rif',
        'Stdnum\VN\Mst',
        'Stdnum\VN\Passport',
        'Stdnum\WS\Passport',
        'Stdnum\XK\Passport',
        'Stdnum\YE\Passport',
        'Stdnum\ZA\Idnr',
        'Stdnum\ZA\Passport',
        'Stdnum\ZA\Tin',
        'Stdnum\ZM\Passport',
    ])
        ->and(array_column(Registry::byKind(Kind::Tax), 'class'))->toBe([
        'Stdnum\AD\Nrt',
        'Stdnum\AE\Trn',
        'Stdnum\AF\Tin',
        'Stdnum\AI\Tin',
        'Stdnum\AL\Nipt',
        'Stdnum\AM\Tin',
        'Stdnum\AO\Bi',
        'Stdnum\AO\Nif',
        'Stdnum\AR\Cuit',
        'Stdnum\AT\Tin',
        'Stdnum\AU\Abn',
        'Stdnum\AU\Tfn',
        'Stdnum\AW\Persoonsnummer',
        'Stdnum\AZ\Voen',
        'Stdnum\BA\Jib',
        'Stdnum\BA\Jmbg',
        'Stdnum\BA\Vat',
        'Stdnum\BB\Tin',
        'Stdnum\BE\Rrn',
        'Stdnum\BG\Egn',
        'Stdnum\BG\Pnf',
        'Stdnum\BH\Vat',
        'Stdnum\BR\Cnpj',
        'Stdnum\BR\Cpf',
        'Stdnum\BY\Unp',
        'Stdnum\BZ\Tin',
        'Stdnum\CA\BcPst',
        'Stdnum\CA\BusinessNumber',
        'Stdnum\CA\GstHst',
        'Stdnum\CA\Itn',
        'Stdnum\CA\Qst',
        'Stdnum\CA\Sin',
        'Stdnum\CA\TrustAccountNumber',
        'Stdnum\CA\Ttn',
        'Stdnum\CK\Rmd',
        'Stdnum\CL\Rut',
        'Stdnum\CN\Ric',
        'Stdnum\CN\Uscc',
        'Stdnum\CO\Nit',
        'Stdnum\CR\Cpf',
        'Stdnum\CR\Dimex',
        'Stdnum\CU\Ni',
        'Stdnum\CW\Crib',
        'Stdnum\CZ\Rc',
        'Stdnum\CZ\Vat',
        'Stdnum\DE\IdNr',
        'Stdnum\DE\Steuernummer',
        'Stdnum\DE\WIdNr',
        'Stdnum\DK\Cpr',
        'Stdnum\DK\Vat',
        'Stdnum\DO\Cedula',
        'Stdnum\DO\Rnc',
        'Stdnum\DZ\Nif',
        'Stdnum\EC\Ruc',
        'Stdnum\EE\Isikukood',
        'Stdnum\EG\Tn',
        'Stdnum\ES\Cae',
        'Stdnum\ES\Dni',
        'Stdnum\ES\Vat',
        'Stdnum\EU\Excise',
        'Stdnum\EU\Oss',
        'Stdnum\FI\Hetu',
        'Stdnum\FI\Veronumero',
        'Stdnum\FJ\Tin',
        'Stdnum\FO\Vn',
        'Stdnum\FR\Nif',
        'Stdnum\GB\Nino',
        'Stdnum\GB\Utr',
        'Stdnum\GD\Tin',
        'Stdnum\GE\Nid',
        'Stdnum\GH\OrganisationalTin',
        'Stdnum\GN\Nifp',
        'Stdnum\GR\Vat',
        'Stdnum\GT\Cui',
        'Stdnum\GT\Nit',
        'Stdnum\HK\Hkid',
        'Stdnum\HR\Vat',
        'Stdnum\HU\Adoazonosito',
        'Stdnum\HU\Vat',
        'Stdnum\ID\Nik',
        'Stdnum\ID\Npwp',
        'Stdnum\IE\Pps',
        'Stdnum\IE\Vat',
        'Stdnum\IL\Hp',
        'Stdnum\IL\Idnr',
        'Stdnum\IN\Gstin',
        'Stdnum\IN\Pan',
        'Stdnum\IN\Tan',
        'Stdnum\IS\Kennitala',
        'Stdnum\IS\Vsk',
        'Stdnum\IT\CodiceFiscale\CodiceFiscale',
        'Stdnum\JM\Trn',
        'Stdnum\JP\CorporateNumber',
        'Stdnum\JP\IndividualNumber',
        'Stdnum\JP\InvoiceRegistrationNumber',
        'Stdnum\KE\Pin',
        'Stdnum\KR\Brn',
        'Stdnum\KR\Rrn',
        'Stdnum\LI\Peid',
        'Stdnum\LT\AsmensKodas',
        'Stdnum\LU\LegalMatricule',
        'Stdnum\LU\Matricule',
        'Stdnum\LV\PersonasKods',
        'Stdnum\MD\Idno',
        'Stdnum\ME\Jmbg',
        'Stdnum\ME\Pib',
        'Stdnum\MK\Edb',
        'Stdnum\MK\Jmbg',
        'Stdnum\MT\IdentityCard',
        'Stdnum\MX\Rfc',
        'Stdnum\MY\Nric',
        'Stdnum\MZ\Nuit',
        'Stdnum\NG\JtbTin',
        'Stdnum\NG\TaxId',
        'Stdnum\NL\Bsn',
        'Stdnum\NO\DNummer',
        'Stdnum\NO\Fodselsnummer',
        'Stdnum\NZ\Ird',
        'Stdnum\OM\Vatin',
        'Stdnum\PE\Ruc',
        'Stdnum\PH\Tin',
        'Stdnum\PK\Cnic',
        'Stdnum\PK\Ntn',
        'Stdnum\PL\Pesel\Pesel',
        'Stdnum\PL\Vat',
        'Stdnum\PT\Vat',
        'Stdnum\PY\Ruc',
        'Stdnum\RO\Cnp\Cnp',
        'Stdnum\RO\Nif',
        'Stdnum\RO\Vat',
        'Stdnum\RS\Jmbg',
        'Stdnum\RS\Pib',
        'Stdnum\RU\Inn',
        'Stdnum\SC\Tin',
        'Stdnum\SE\Personnummer',
        'Stdnum\SE\Samordningsnummer',
        'Stdnum\SG\Fin',
        'Stdnum\SG\Nric',
        'Stdnum\SG\Uen',
        'Stdnum\SI\Vat',
        'Stdnum\SK\Rc',
        'Stdnum\SM\Coe',
        'Stdnum\SN\Ninea',
        'Stdnum\SV\Nit',
        'Stdnum\TH\Pin',
        'Stdnum\TN\Mf',
        'Stdnum\TR\TcKimlik',
        'Stdnum\TR\Vkn',
        'Stdnum\TT\Bir',
        'Stdnum\TW\Natid',
        'Stdnum\TW\TaxCode',
        'Stdnum\TW\Ubn',
        'Stdnum\TW\Ui',
        'Stdnum\UA\Edrpou',
        'Stdnum\UA\Rntrc',
        'Stdnum\US\Atin',
        'Stdnum\US\Ein',
        'Stdnum\US\Itin',
        'Stdnum\US\Ptin',
        'Stdnum\US\Ssn',
        'Stdnum\UY\Cedula',
        'Stdnum\UY\Nie',
        'Stdnum\UY\Rut',
        'Stdnum\VE\Rif',
        'Stdnum\VN\Mst',
        'Stdnum\ZA\Tin',
        'Stdnum\ZA\Vat',
    ])
        ->and(array_column(Registry::byKind(Kind::Company), 'class'))->toBe([
        'Stdnum\AD\Nrt',
        'Stdnum\AF\Tin',
        'Stdnum\AI\Tin',
        'Stdnum\AL\Nipt',
        'Stdnum\AM\Tin',
        'Stdnum\AO\Nif',
        'Stdnum\AT\Firmenbuchnummer',
        'Stdnum\AT\Tin',
        'Stdnum\AT\Vat',
        'Stdnum\AU\Abn',
        'Stdnum\AU\Acn',
        'Stdnum\AU\Arbn',
        'Stdnum\AU\Tfn',
        'Stdnum\AW\Persoonsnummer',
        'Stdnum\AZ\Voen',
        'Stdnum\BA\Jib',
        'Stdnum\BB\Tin',
        'Stdnum\BE\Vat',
        'Stdnum\BR\Cnpj',
        'Stdnum\BY\Unp',
        'Stdnum\BZ\Tin',
        'Stdnum\CH\Uid',
        'Stdnum\CK\Rmd',
        'Stdnum\CL\Rut',
        'Stdnum\CN\Uscc',
        'Stdnum\CO\Nit',
        'Stdnum\CR\Cpj',
        'Stdnum\CW\Crib',
        'Stdnum\CZ\Ico',
        'Stdnum\CZ\Vat',
        'Stdnum\DE\Vat',
        'Stdnum\DO\Rnc',
        'Stdnum\DZ\Nif',
        'Stdnum\EC\Ruc',
        'Stdnum\EE\Registrikood',
        'Stdnum\EG\Tn',
        'Stdnum\ES\Vat',
        'Stdnum\FI\AssociationId',
        'Stdnum\FI\Vat',
        'Stdnum\FI\Ytunnus',
        'Stdnum\FJ\Tin',
        'Stdnum\FO\Vn',
        'Stdnum\FR\Siren',
        'Stdnum\FR\Siret',
        'Stdnum\FR\Vat',
        'Stdnum\GB\CompanyNumber',
        'Stdnum\GD\Tin',
        'Stdnum\GH\OrganisationalTin',
        'Stdnum\GN\Nifp',
        'Stdnum\GR\Vat',
        'Stdnum\GT\Nit',
        'Stdnum\Global\Duns',
        'Stdnum\Global\Lei',
        'Stdnum\HK\Brn',
        'Stdnum\HR\Vat',
        'Stdnum\HU\Vat',
        'Stdnum\IE\CroCompanyNumber',
        'Stdnum\IL\Hp',
        'Stdnum\IN\Cin',
        'Stdnum\IN\Gstin',
        'Stdnum\IN\Llpin',
        'Stdnum\IN\Pan',
        'Stdnum\IN\Udyam',
        'Stdnum\IS\Kennitala',
        'Stdnum\IS\Vsk',
        'Stdnum\JM\Trn',
        'Stdnum\JP\CorporateNumber',
        'Stdnum\JP\InvoiceRegistrationNumber',
        'Stdnum\KE\Pin',
        'Stdnum\KR\Brn',
        'Stdnum\LI\Peid',
        'Stdnum\LU\LegalMatricule',
        'Stdnum\MA\Ice',
        'Stdnum\MD\Idno',
        'Stdnum\ME\Pib',
        'Stdnum\MK\Edb',
        'Stdnum\MX\Rfc',
        'Stdnum\MZ\Nuit',
        'Stdnum\NG\JtbTin',
        'Stdnum\NG\Rc',
        'Stdnum\NG\TaxId',
        'Stdnum\NL\Kvk',
        'Stdnum\NL\Rsin',
        'Stdnum\NO\Organisasjonsnummer',
        'Stdnum\NZ\Ird',
        'Stdnum\OM\Vatin',
        'Stdnum\PE\Ruc',
        'Stdnum\PH\Tin',
        'Stdnum\PK\Ntn',
        'Stdnum\PL\Krs',
        'Stdnum\PL\Regon',
        'Stdnum\PL\Vat',
        'Stdnum\PT\Vat',
        'Stdnum\PY\Ruc',
        'Stdnum\RO\Onrc',
        'Stdnum\RS\Pib',
        'Stdnum\RU\Inn',
        'Stdnum\RU\Ogrn',
        'Stdnum\SC\Tin',
        'Stdnum\SE\Orgnr',
        'Stdnum\SG\Uen',
        'Stdnum\SI\Maticna',
        'Stdnum\SI\Vat',
        'Stdnum\SK\Ico',
        'Stdnum\SK\Vat',
        'Stdnum\SM\Coe',
        'Stdnum\SN\Ninea',
        'Stdnum\SV\Nit',
        'Stdnum\TH\Moa',
        'Stdnum\TN\Mf',
        'Stdnum\TR\Mersis',
        'Stdnum\TR\Vkn',
        'Stdnum\TT\Bir',
        'Stdnum\TW\Ubn',
        'Stdnum\UA\Edrpou',
        'Stdnum\US\Cage',
        'Stdnum\US\Ein',
        'Stdnum\US\Npi',
        'Stdnum\US\Uei',
        'Stdnum\UY\Rut',
        'Stdnum\VE\Rif',
        'Stdnum\VN\Mst',
        'Stdnum\ZA\EnterpriseRegistrationNumber',
        'Stdnum\ZA\Tin',
    ]);
});
