<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Contract;

use ReflectionClass;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Registry\Registry;

/**
 * Representative invalid inputs of ordinary length for every registered type, and
 * the test of whether a message or a stack trace gives any part of an input away.
 *
 * The inputs are the fixed population of the exception contract tests
 * (`ExceptionMessageTest`, `ExceptionTraceTest`) and of the exception surface
 * (`tests/Differential/ExceptionSurface`). They are derived by text alone — no
 * library call decides which ones are kept — so the same list can be handed to two
 * trees and each tree's answers compared: a population chosen by the tree under
 * test would make the two sides answer different questions. A consumer skips an
 * input its tree accepts.
 *
 * Per type, from one valid sample ({@see SAMPLES}): every single-character
 * substitution with a digit, `A` or `Z` (the edits that reach the checksum, date,
 * component and county checks); the sample one character short and one or two
 * long; a character no type accepts in the middle; the spellings callers send
 * (surrounding whitespace, lower case, grouped with spaces, dashes or dots, behind
 * the country prefix, padded to exactly the 128-byte bound); and every string the
 * type's own `TestVectors` class lists under a constant whose name begins
 * `INVALID`. Nothing longer than the input bound is included: an over-length input
 * is refused before it is inspected, and its preview is tested separately.
 */
final class InvalidInputs
{
    /** The reference instant every consumer pins, so a time-dependent type answers alike on both sides. */
    public const NOW = '2026-06-15 12:00:00';

    /** The longest input kept: the input bound (`Support\InputBound::MAX_INPUT_LENGTH`). */
    public const MAX_LENGTH = 128;

    /**
     * One valid value per registered type, each already committed as a synthetic or
     * published illustrative vector in that type's oracle fixture or unit test.
     *
     * @var array<class-string, string>
     */
    public const SAMPLES = [
        \Stdnum\OM\Vatin::class => 'OM012345678X',
        \Stdnum\SK\Ico::class => '00135791',
        \Stdnum\GB\SortCode::class => '012345',
        \Stdnum\IN\Ifsc::class => 'ABCZ00000A1',
        \Stdnum\JP\InvoiceRegistrationNumber::class => 'T1234567890123',
        \Stdnum\Global\AirWaybill::class => '12012345675',
        \Stdnum\Global\Ror::class => '02mhbdp94',
        \Stdnum\Global\Uetr::class => '01234567-89ab-4cde-9f01-23456789abcd',
        \Stdnum\Global\Upi::class => 'QZNX2JD91QCG',
        \Stdnum\US\Mbi::class => '1EG4TE5MK73',
        \Stdnum\Global\Duns::class => '001234569',
        \Stdnum\AD\CodiPostal::class => 'AD501',
        \Stdnum\AL\KodiPostar::class => '1001',
        \Stdnum\AM\Postcode::class => '0002',
        \Stdnum\AZ\Postcode::class => 'AZ1010',
        \Stdnum\BA\PostanskiBroj::class => '71000',
        \Stdnum\BB\PostalCode::class => 'BB26028',
        \Stdnum\BH\Postcode::class => '317',
        \Stdnum\BN\Poskod::class => 'BT2328',
        \Stdnum\BY\Postcode::class => '220050',
        \Stdnum\CU\CodigoPostal::class => '10600',
        \Stdnum\GH\Postcode::class => 'AK039',
        \Stdnum\IQ\Postcode::class => '61002',
        \Stdnum\IR\Postcode::class => '1631713911',
        \Stdnum\JO\Postcode::class => '11937',
        \Stdnum\KG\Postcode::class => '720001',
        \Stdnum\KW\Postcode::class => '54404',
        \Stdnum\LA\Postcode::class => '01160',
        \Stdnum\MD\CodPostal::class => 'MD2012',
        \Stdnum\ME\PostanskiBroj::class => '81000',
        \Stdnum\MK\PostenskiBroj::class => '1020',
        \Stdnum\MM\Postcode::class => '0505001',
        \Stdnum\MN\Postcode::class => '151600065',
        \Stdnum\MT\Postcode::class => 'ZTN1073',
        \Stdnum\MU\Postcode::class => 'R0000',
        \Stdnum\NA\Postcode::class => '12004',
        \Stdnum\NI\CodigoPostal::class => '12005',
        \Stdnum\NP\PostalCode::class => '7050205',
        \Stdnum\OM\Postcode::class => '133',
        \Stdnum\RU\Postcode::class => '125075',
        \Stdnum\SN\CodePostal::class => '12500',
        \Stdnum\AF\Postcode::class => '100208',
        \Stdnum\PS\Postcode::class => 'P6100154',
        \Stdnum\CD\CodePostal::class => '1003071',
        \Stdnum\MW\Postcode::class => '312225',
        \Stdnum\MZ\Cep::class => '010207',
        \Stdnum\SD\Postcode::class => '11111',
        \Stdnum\GY\Postcode::class => '2210201',
        \Stdnum\HT\CodePostal::class => 'HT6120',
        \Stdnum\MV\Postcode::class => '09030',
        \Stdnum\MG\CodePostal::class => '501',
        \Stdnum\PG\PostalCode::class => '111',
        \Stdnum\BT\PostalCode::class => '11001',
        \Stdnum\TJ\Postcode::class => '735450',
        \Stdnum\TM\Postcode::class => '744000',
        \Stdnum\NE\CodePostal::class => '8001',
        \Stdnum\LR\Postcode::class => '1000',
        \Stdnum\LS\Postcode::class => '100',
        \Stdnum\SZ\Postcode::class => 'H100',
        \Stdnum\CV\CodigoPostal::class => '1176001',
        \Stdnum\DJ\CodePostal::class => '77101',
        \Stdnum\TL\CodigoPostal::class => 'TL10001',
        \Stdnum\BM\PostalCode::class => 'FL02',
        \Stdnum\KY\Postcode::class => 'KY11103',
        \Stdnum\LC\Postcode::class => 'LC04101',
        \Stdnum\KN\PostalCode::class => 'KN0101',
        \Stdnum\VC\Postcode::class => 'VC0120',
        \Stdnum\VG\Postcode::class => 'VG1110',
        \Stdnum\MS\Postcode::class => 'MSR1110',
        \Stdnum\KI\Postcode::class => 'KI0107',
        \Stdnum\WS\Postcode::class => 'WS1190',
        \Stdnum\AI\Postcode::class => 'AI2640',
        \Stdnum\FO\Postnummar::class => '100',
        \Stdnum\NR\Postcode::class => 'NRU68',
        \Stdnum\NU\Postcode::class => '9974',
        \Stdnum\BF\CodePostal::class => '10010',
        \Stdnum\KM\CodePostal::class => '99000',
        \Stdnum\TV\Postcode::class => 'TUV150',
        \Stdnum\SV\CodigoPostal::class => '1101',
        \Stdnum\TT\PostalCode::class => '120110',
        \Stdnum\TZ\Postcode::class => '11101',
        \Stdnum\UG\Postcode::class => '10001',
        \Stdnum\BD\Postcode::class => '1340',
        \Stdnum\CR\CodigoPostal::class => '40501',
        \Stdnum\CY\PostalCode::class => '6036',
        \Stdnum\DO\CodigoPostal::class => '10101',
        \Stdnum\DZ\CodePostal::class => '16027',
        \Stdnum\EC\CodigoPostal::class => '090306',
        \Stdnum\EE\Sihtnumber::class => '69501',
        \Stdnum\EG\Postcode::class => '3759914',
        \Stdnum\GE\Postcode::class => '0160',
        \Stdnum\GT\CodigoPostal::class => '01067',
        \Stdnum\IS\Postnumer::class => '220',
        \Stdnum\KE\Postcode::class => '00100',
        \Stdnum\KH\PostalCode::class => '010201',
        \Stdnum\KZ\Postcode::class => 'Z00Y5M3',
        \Stdnum\LK\Postcode::class => '00100',
        \Stdnum\LT\PastoKodas::class => '04340',
        \Stdnum\LU\CodePostal::class => '3311',
        \Stdnum\LV\PastaIndekss::class => 'LV1002',
        \Stdnum\MA\CodePostal::class => '10000',
        \Stdnum\NG\Postcode::class => '900001',
        \Stdnum\PK\Postcode::class => '09001',
        \Stdnum\PY\CodigoPostal::class => '001518',
        \Stdnum\RS\Pak::class => '456769',
        \Stdnum\SI\PostnaStevilka::class => '4000',
        \Stdnum\TH\Postcode::class => '10110',
        \Stdnum\TN\CodePostal::class => '1002',
        \Stdnum\UA\Postcode::class => '01055',
        \Stdnum\UY\CodigoPostal::class => '15600',
        \Stdnum\UZ\Postcode::class => '100123',
        \Stdnum\VE\ZonaPostal::class => '1010',
        \Stdnum\VN\PostalCode::class => '11517',
        \Stdnum\AR\Cpa::class => 'C1000WAE',
        \Stdnum\BG\Postcode::class => '4000',
        \Stdnum\CL\CodigoPostal::class => '8720019',
        \Stdnum\CN\PostalCode::class => '010098',
        \Stdnum\CO\CodigoPostal::class => '050001',
        \Stdnum\DK\Postnummer::class => '0800',
        \Stdnum\FI\Postinumero::class => '00550',
        \Stdnum\GR\Tk::class => '15124',
        \Stdnum\HR\PostanskiBroj::class => '10000',
        \Stdnum\HU\Iranyitoszam::class => '1037',
        \Stdnum\ID\KodePos::class => '40198',
        \Stdnum\IE\Eircode::class => 'A65F4E2',
        \Stdnum\IL\Mikud::class => '7178437',
        \Stdnum\KR\PostalCode::class => '06043',
        \Stdnum\MX\CodigoPostal::class => '02860',
        \Stdnum\MY\Poskod::class => '01000',
        \Stdnum\NO\Postnummer::class => '0025',
        \Stdnum\NZ\Postcode::class => '6011',
        \Stdnum\PE\Cpn::class => '01001',
        \Stdnum\PH\ZipCode::class => '1008',
        \Stdnum\SA\PostalCode::class => '12643',
        \Stdnum\SG\PostalCode::class => '408600',
        \Stdnum\SK\Psc::class => '05806',
        \Stdnum\TR\PostaKodu::class => '06101',
        \Stdnum\TW\ZipCode::class => '106409',
        \Stdnum\ZA\Postcode::class => '0083',
        \Stdnum\AT\Postleitzahl::class => '1011',
        \Stdnum\AU\Postcode::class => '0800',
        \Stdnum\BE\Postcode::class => '0612',
        \Stdnum\BR\Cep::class => '85070200',
        \Stdnum\CA\PostalCode::class => 'K1A0T6',
        \Stdnum\CH\Plz::class => '2544',
        \Stdnum\CZ\Psc::class => '10000',
        \Stdnum\DE\Postleitzahl::class => '01234',
        \Stdnum\ES\PostalCode::class => '09692',
        \Stdnum\FR\CodePostal::class => '01000',
        \Stdnum\GB\Postcode::class => 'W1P1BB',
        \Stdnum\IN\Pin::class => '110003',
        \Stdnum\IT\Cap::class => '00122',
        \Stdnum\JP\Postcode::class => '1120001',
        \Stdnum\NL\Postcode::class => '6832AM',
        \Stdnum\PL\Pna::class => '00950',
        \Stdnum\PT\CodigoPostal::class => '2725079',
        \Stdnum\RO\CodPostal::class => '060274',
        \Stdnum\SE\Postnummer::class => '11181',
        \Stdnum\US\ZipCode::class => '090015275',
        \Stdnum\MK\Jmbg::class => '2902000414998',
        \Stdnum\ME\Jmbg::class => '0101999210016',
        \Stdnum\NG\JtbTin::class => '0000000042',
        \Stdnum\FJ\Tin::class => '010000042',
        \Stdnum\BB\Tin::class => '1000000000042',
        \Stdnum\CW\Crib::class => '123456789',
        \Stdnum\AW\Persoonsnummer::class => '0001234',
        \Stdnum\AI\Tin::class => '1000000042',
        \Stdnum\BZ\Tin::class => '000042',
        \Stdnum\CK\Rmd::class => '00042',
        \Stdnum\GH\Passport::class => 'H0000042',
        \Stdnum\TZ\Passport::class => 'TZZ000042',
        \Stdnum\AO\Passport::class => 'N0000042',
        \Stdnum\TT\Passport::class => 'TA000042',
        \Stdnum\UY\Passport::class => 'D000042',
        \Stdnum\FJ\Passport::class => '000042',
        \Stdnum\JM\Passport::class => 'A0000042',
        \Stdnum\DZ\Passport::class => '0000042',
        \Stdnum\LK\Passport::class => 'N0000042',
        \Stdnum\AF\Passport::class => 'O0000042',
        \Stdnum\SN\Passport::class => '000042',
        \Stdnum\TN\Passport::class => 'Y000042',
        \Stdnum\ZM\Passport::class => 'ZN000042',
        \Stdnum\DO\Passport::class => 'SC0000420',
        \Stdnum\HT\Passport::class => 'PP0000042',
        \Stdnum\CU\Passport::class => 'B000042',
        \Stdnum\CI\Passport::class => '58CI00042',
        \Stdnum\BS\Passport::class => 'ER0000042',
        \Stdnum\VE\Passport::class => '000000042',
        \Stdnum\GT\Passport::class => '000000042',
        \Stdnum\AG\Passport::class => 'A000042',
        \Stdnum\LB\Passport::class => 'RL0000042',
        \Stdnum\OM\Passport::class => '00000042',
        \Stdnum\WS\Passport::class => 'T161042',
        \Stdnum\GY\Passport::class => 'R0000042',
        \Stdnum\KH\Passport::class => 'N0000042',
        \Stdnum\CR\Passport::class => '102340056',
        \Stdnum\SV\Passport::class => 'A00000042',
        \Stdnum\TJ\Passport::class => '000000042',
        \Stdnum\BZ\Passport::class => 'P0000042',
        \Stdnum\GD\Passport::class => 'G0000047',
        \Stdnum\ET\Postcode::class => '0017',
        \Stdnum\GW\Postcode::class => '0012',
        \Stdnum\HN\CodigoPostal::class => '00123',
        \Stdnum\LB\Postcode::class => '00010002',
        \Stdnum\XK\Postcode::class => '00123',
        \Stdnum\EG\Passport::class => 'A00000042',
        \Stdnum\XK\Passport::class => 'P00000042',
        \Stdnum\MT\Passport::class => '0000042',
        \Stdnum\UG\Passport::class => 'A00000042',
        \Stdnum\SA\Passport::class => 'G000042',
        \Stdnum\YE\Passport::class => '00000042',
        \Stdnum\DM\Passport::class => 'R0000042',
        \Stdnum\PY\Passport::class => 'A014682',
        \Stdnum\EC\Passport::class => 'B1463001',
        \Stdnum\LA\Passport::class => 'P0000042',
        \Stdnum\GD\Tin::class => '000042',
        \Stdnum\AF\Tin::class => '0000000042',
        \Stdnum\AM\Tin::class => '00000042',
        \Stdnum\JM\Trn::class => '000000042',
        \Stdnum\SC\Tin::class => '000000042',
        \Stdnum\TT\Bir::class => '0000000042',
        \Stdnum\AZ\Fin::class => '0AZ7K2Q',
        \Stdnum\DE\Personalausweis::class => 'L7C4MN2RX',
        \Stdnum\AO\Bi::class => '000000042AB017',
        \Stdnum\MZ\Bi::class => '010100000042A',
        \Stdnum\TW\TaxCode::class => '20000229QX',
        \Stdnum\AO\Nif::class => '5000000427',
        \Stdnum\BA\Vat::class => '100000000017',
        \Stdnum\BH\Vat::class => '200000000710003',
        \Stdnum\BO\Ci::class => '0000042-1B',
        \Stdnum\GT\Cui::class => '0000042000099',
        \Stdnum\PE\Ce::class => '000000042',
        \Stdnum\PY\Cedula::class => '000042B',
        \Stdnum\RS\Jmbg::class => '2902000704998',
        \Stdnum\TZ\Nin::class => '00000000000000004217',
        \Stdnum\UY\Nie::class => '900000427',
        \Stdnum\BA\Jib::class => '4200000000017',
        \Stdnum\BA\Jmbg::class => '2902000014998',
        \Stdnum\CA\BcPst::class => 'PST12345678',
        \Stdnum\CA\Qst::class => '1234567890TQ0001',
        \Stdnum\EU\Banknote::class => 'VA0750485684',
        \Stdnum\FI\AssociationId::class => '123456',
        \Stdnum\GE\Nid::class => '01001000042',
        \Stdnum\Global\Bitcoin::class => 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4',
        \Stdnum\NP\Nid::class => '0000042007',
        \Stdnum\ZA\Vat::class => '4291163592',
        \Stdnum\BE\Eid::class => '595000004260',
        \Stdnum\CA\BcPhn::class => '9698658215',
        \Stdnum\ES\Cae::class => 'ES00001C1007Q',
        \Stdnum\EU\EcNumber::class => '200-001-8',
        \Stdnum\EU\Oss::class => 'IM0400000173',
        \Stdnum\FI\Veronumero::class => '000000000017',
        \Stdnum\Global\Grid::class => 'A12425GABC1234002M',
        \Stdnum\NL\Brin::class => '06SS',
        \Stdnum\SN\Ninea::class => '000000007',
        \Stdnum\GN\Nifp::class => '000000422',
        \Stdnum\TN\Mf::class => '0000042JAE042',
        \Stdnum\CR\Dimex::class => '10000000007',
        \Stdnum\LI\Peid::class => '000000000017',
        \Stdnum\CU\Ni::class => '00133190001',
        \Stdnum\SM\Coe::class => 'SM00042',
        \Stdnum\GB\Upn::class => 'H801200001001',
        \Stdnum\Global\Meid::class => 'AF0123450ABCDE',
        \Stdnum\Global\Isil::class => 'FI-Qx07',
        \Stdnum\AZ\Voen::class => '0000000421',
        \Stdnum\TH\Moa::class => '0104569000018',
        \Stdnum\PE\Cui::class => '00000017',
        \Stdnum\NL\Onderwijsnummer::class => '000000031',
        \Stdnum\SV\Nit::class => '00003112999991',
        \Stdnum\MK\Edb::class => '0000000000042',
        \Stdnum\MZ\Nuit::class => '000000042',
        \Stdnum\AD\Nrt::class => 'F099999G',
        \Stdnum\MU\Nid::class => 'Q290200000000Z',
        \Stdnum\FO\Vn::class => '000042',
        \Stdnum\KR\Rrn::class => '1406153001434',
        \Stdnum\ZA\Idnr::class => '8001015009087',
        \Stdnum\MY\Nric::class => '000229000000',
        \Stdnum\HK\Hkid::class => 'D8993366',
        \Stdnum\ID\Npwp::class => '123456789072000',
        \Stdnum\IL\Idnr::class => '000000018',
        \Stdnum\LK\Nic::class => '000010001V',
        \Stdnum\TW\Natid::class => 'A100000001',
        \Stdnum\UY\Cedula::class => '10000008',
        \Stdnum\IS\Kennitala::class => '0209804299',
        \Stdnum\KE\Pin::class => 'A123456789Z',
        \Stdnum\NZ\Ird::class => '049091850',
        \Stdnum\PH\Tin::class => '123456789',
        \Stdnum\ZA\Tin::class => '1802042844',
        \Stdnum\NG\TaxId::class => '2511444152270',
        \Stdnum\CN\Ric::class => '000000200002290002',
        \Stdnum\GB\Nhs::class => '9694116422',
        \Stdnum\TW\Ui::class => 'A900000016',
        \Stdnum\DE\Svnr::class => '13010180A009',
        \Stdnum\ES\Nss::class => '010000000099',
        \Stdnum\JP\CorporateNumber::class => '8700110005901',
        \Stdnum\DE\Steuernummer::class => '2866081508156',
        \Stdnum\Global\Eic::class => '11XRWENET12345-2',
        \Stdnum\RO\CaenRev2::class => '4719',
        \Stdnum\RO\CaenRev3::class => '4712',
        \Stdnum\US\Naics2022::class => '111110',
        \Stdnum\EU\NaceRev2::class => '47.19',
        \Stdnum\EU\NaceRev21::class => '47.12',
        \Stdnum\EU\Excise::class => 'DK31175143300',
        \Stdnum\IN\Epic::class => 'QZX0000007',
        \Stdnum\PH\Pcn::class => '0000000000000007',
        \Stdnum\CO\Nuip::class => '2000000007',
        \Stdnum\ET\Fin::class => '000000000007',
        \Stdnum\IN\Cin::class => 'U01122GJ2022PTC134712',
        \Stdnum\HK\Brn::class => 'C0012345',
        \Stdnum\NL\Kvk::class => '00001234',
        \Stdnum\AE\Trn::class => '001234567890000',
        \Stdnum\DE\LeitwegId::class => '04011000-1234512345-06',
        \Stdnum\AE\EmiratesId::class => '784000000000000',
        \Stdnum\SA\NationalId::class => '1000000000',
        \Stdnum\US\Npi::class => '1234567893',
        \Stdnum\PT\CitizenCard::class => '000000000ZZ4',
        \Stdnum\ES\Cups::class => 'ES0987543210987654ZF',
        \Stdnum\NZ\BankAccount::class => '010902000683890000',
        \Stdnum\NO\Kontonummer::class => '12341056789',
        \Stdnum\Global\Imsi::class => '001010123456789',
        \Stdnum\PY\Ruc::class => '44444401',
        \Stdnum\BY\Unp::class => 'BB9999999',
        \Stdnum\AL\Nipt::class => 'J12345678N',
        \Stdnum\DO\Cedula::class => '00100000009',
        \Stdnum\CR\Cpj::class => '3101A00001',
        \Stdnum\VE\Rif::class => 'V000000000',
        \Stdnum\FR\Nif::class => '3023217600053',
        \Stdnum\AT\Tin::class => '269135729',
        \Stdnum\DO\Ncf::class => 'B0100000001',
        \Stdnum\AT\Firmenbuchnummer::class => 'FN 000017-a',
        \Stdnum\IL\Hp::class => '510000003',
        \Stdnum\EG\Tn::class => '123456789',
        \Stdnum\IT\Aic::class => '051436018',
        \Stdnum\EC\Ci::class => '3000000001',
        \Stdnum\CR\Cpf::class => '900010002',
        \Stdnum\BG\Pnf::class => '0000000019',
        \Stdnum\IS\Vsk::class => 'IS000017',
        \Stdnum\ME\Pib::class => '00000007',
        \Stdnum\DZ\Nif::class => '000000000000123',
        \Stdnum\GT\Nit::class => '000000000000',
        \Stdnum\RO\Onrc::class => 'J01/00019/91',
        \Stdnum\TR\TcKimlik::class => '82345678902',
        \Stdnum\RU\Inn::class => '0123456788',
        \Stdnum\UA\Edrpou::class => '12345678',
        \Stdnum\UA\Rntrc::class => '1234567890',
        \Stdnum\AR\Dni::class => 'F1000007',
        \Stdnum\CL\Rut::class => '555555555',
        \Stdnum\MD\Idno::class => '1012001123456',
        \Stdnum\RS\Pib::class => '100000016',
        \Stdnum\DO\Rnc::class => '130999991',
        \Stdnum\PL\Krs::class => '0000000001',
        \Stdnum\DE\WIdNr::class => 'DE12345678900001',
        \Stdnum\NL\Rsin::class => '001212126',
        \Stdnum\TR\Mersis::class => '0123456789000007',
        \Stdnum\IE\CroCompanyNumber::class => '0000049',
        \Stdnum\US\Cage::class => '0Q9Z0',
        \Stdnum\NG\Rc::class => '0000049',
        \Stdnum\ZA\EnterpriseRegistrationNumber::class => '200500001907',
        \Stdnum\Global\SepaCreditorIdentifier::class => 'DE98X0Y09999999999',
        \Stdnum\Global\Eid::class => '89049032123451234512345678901235',
        \Stdnum\US\Uei::class => 'N9JAWEY8SJD5',
        \Stdnum\IN\Udyam::class => 'UDYAMZZ010000042',
        \Stdnum\IN\Llpin::class => 'ZZX0004',
        \Stdnum\MA\Ice::class => '000000001000001',
        \Stdnum\EC\Ruc::class => '0090000000001',
        \Stdnum\UY\Rut::class => '010000000010',
        \Stdnum\GH\OrganisationalTin::class => 'V0200000000',
        \Stdnum\CZ\BankAccount::class => '00001900001234570710',
        \Stdnum\ES\Ccc::class => '00120345030000067890',
        \Stdnum\AU\Bsb::class => '012345',
        \Stdnum\IN\Din::class => '00000000',
        \Stdnum\US\Ptin::class => 'P12345678',
        \Stdnum\ES\ReferenciaCatastral::class => '0000000AB0000Z0000WX',
        \Stdnum\Global\Eui48::class => '00005E0053FF',
        \Stdnum\EG\NationalId::class => '00000000000000',
        \Stdnum\SG\Nric::class => 'S0000000Q',
        \Stdnum\SG\Fin::class => 'F0000000Q',
        \Stdnum\BR\Nis::class => '00123456789',
        \Stdnum\IN\Tan::class => 'MUMN12345A',
        \Stdnum\Global\Vin::class => '1CPH423GA4G102745',
        \Stdnum\Global\Iccid::class => '8947010008',
        \Stdnum\Global\CasRn::class => '0000000215',
        \Stdnum\JP\IndividualNumber::class => '123456789018',
        \Stdnum\NG\Nin::class => '00000000001',
        \Stdnum\BD\Nid::class => '0123405678901',
        \Stdnum\TH\Pin::class => '1100101245299',
        \Stdnum\VN\Mst::class => '0100047516',
        \Stdnum\PE\Ruc::class => '20100066603',
        \Stdnum\PK\Ntn::class => '0123456',
        \Stdnum\CO\Nit::class => '860324218',
        \Stdnum\RU\Ogrn::class => '1037700000030',
        \Stdnum\AR\Cuit::class => '30160000011',
        \Stdnum\TW\Ubn::class => '04595252',
        \Stdnum\IN\Aadhaar::class => '999941057058',
        \Stdnum\ID\Nik::class => '3276055708900001',
        \Stdnum\MX\Curp::class => 'AAPR630321HDFLRC09',
        \Stdnum\PK\Cnic::class => '1234512345670',
        \Stdnum\CN\Uscc::class => '91350100M000100Y43',
        \Stdnum\SG\Uen::class => 'T09LL0001B',
        \Stdnum\KR\Brn::class => '1018100016',
        \Stdnum\TR\Vkn::class => '1230005284',
        \Stdnum\AM\Passport::class => 'AA0200001',
        \Stdnum\IN\Passport::class => 'A0000001',
        \Stdnum\CN\Passport::class => 'EA0000000',
        \Stdnum\MX\Passport::class => 'G00000001',
        \Stdnum\KR\Passport::class => 'M000A0000',
        \Stdnum\AR\Passport::class => 'AAL000001',
        \Stdnum\VN\Passport::class => 'P00000001',
        \Stdnum\CO\Passport::class => 'AV000001',
        \Stdnum\SG\Passport::class => 'E0012345A',
        \Stdnum\NZ\Passport::class => 'EA001234',
        \Stdnum\TW\Passport::class => '300123456',
        \Stdnum\CL\Passport::class => 'P00123456',
        \Stdnum\IR\Passport::class => 'S00123456',
        \Stdnum\PE\Passport::class => '000123456',
        \Stdnum\QA\Passport::class => '00012345',
        \Stdnum\MY\Passport::class => 'A00000001',
        \Stdnum\TH\Passport::class => 'AA0000001',
        \Stdnum\ZA\Passport::class => 'A00123456',
        \Stdnum\NG\Passport::class => 'A00000001',
        \Stdnum\PH\Passport::class => 'P0000001A',
        \Stdnum\PK\Passport::class => 'AB0000001',
        \Stdnum\AZ\Passport::class => 'C00000001',
        \Stdnum\KZ\Passport::class => 'N00000001',
        \Stdnum\UZ\Passport::class => 'AA0000001',
        \Stdnum\BY\Passport::class => 'AA0000001',
        \Stdnum\RU\Passport::class => '621234567',
        \Stdnum\TR\Passport::class => 'U00123456',
        \Stdnum\GE\Passport::class => '25AA12345',
        \Stdnum\AD\Passport::class => 'PP0000001',
        \Stdnum\SM\Passport::class => 'O100001',
        \Stdnum\LI\Passport::class => 'R00536',
        \Stdnum\AL\Passport::class => 'XB0003311',
        \Stdnum\BA\Passport::class => 'W0012345',
        \Stdnum\ME\Passport::class => 'A00123456',
        \Stdnum\MD\Passport::class => 'BP0000000',
        \Stdnum\UA\Passport::class => 'GR000000',
        \Stdnum\RS\Passport::class => '000123456',
        \Stdnum\NO\Passport::class => 'CCC002251',
        \Stdnum\CH\Passport::class => 'X0000001',
        \Stdnum\LV\Passport::class => 'LV0000000',
        \Stdnum\BG\Passport::class => '000123456',
        \Stdnum\HR\Passport::class => '007007007',
        \Stdnum\CZ\Passport::class => '0012345',
        \Stdnum\SK\Passport::class => 'B0000000',
        \Stdnum\GR\Passport::class => 'AA0000000',
        \Stdnum\AT\Passport::class => 'AP0000000',
        \Stdnum\HU\Passport::class => 'AA0000000',
        \Stdnum\LU\Passport::class => '0123456',
        \Stdnum\SI\Passport::class => 'PL0000000',
        \Stdnum\DK\Passport::class => '000123456',
        \Stdnum\EE\Passport::class => 'KG0000000',
        \Stdnum\SE\Passport::class => 'XA0000001',
        \Stdnum\LT\Passport::class => '00123456',
        \Stdnum\CY\Passport::class => 'L00000000',
        \Stdnum\IN\Pan::class => 'AAAPA0001A',
        \Stdnum\IN\Gstin::class => '22AAAAA0000A1Z5',
        \Stdnum\MX\Rfc::class => 'XAXX010101000',
        // Independently constructed CPF body1/control91 and RFB technical CNPJ illustration.
        \Stdnum\BR\Cpf::class => '00000000191',
        \Stdnum\BR\Cnpj::class => '12ABC34501DE35',
        \Stdnum\EE\Registrikood::class => '00000000',
        \Stdnum\CZ\Ico::class => '00000001',
        \Stdnum\SI\Maticna::class => '0000019000',
        // Independently constructed company controls; no assignment or registration claim.
        \Stdnum\PL\Regon::class => '000000000',
        \Stdnum\FI\Ytunnus::class => '00000000',
        \Stdnum\SE\Orgnr::class => '0020000006',
        // Febelfin AOS1.2 and SIX QR-bill AnnexA published payment-reference illustrations.
        \Stdnum\BE\OgmVcs::class => '010806817183',
        \Stdnum\CH\QrReference::class => '000008207791225857421286694',
        // Lexical reference-code specimens; no instrument assignment or market registration claim.
        \Stdnum\Global\Cfi::class => 'ESVUFR',
        \Stdnum\Global\Mic::class => 'ABCD',
        \Stdnum\Global\Cusip::class => '837649128',
        \Stdnum\DE\Wkn::class => 'PAG911',
        \Stdnum\Global\Figi::class => 'BBG000BLNQ16',
        // LSEG v8.9 section9.3 checksum illustration, not evidence of assignment.
        // Independent LSEG table:11+36+13+105+48+153=366, control4.
        \Stdnum\Global\Sedol::class => 'BCDFGH4',
        // Constructed CVU zero bodies and controls; no assignment or account claim.
        \Stdnum\AR\Cvu::class => '0000000000000000000000',
        // BCRA illustrative CBU, not an account-existence or ownership claim.
        \Stdnum\AR\Cbu::class => '0110138202011100377664',
        // Banxico Circular12/2018 Annex4 worked CLABE illustration, not account existence.
        \Stdnum\MX\Clabe::class => '002180032240946700',
        // First Citizens NACHA Rev02/2024 worked checksum example; no assignment claim.
        \Stdnum\US\Rtn::class => '076401251',
        // ISO11649:2009 AnnexB.1.7 arithmetic illustration, not payment/assignment evidence.
        \Stdnum\Global\RfCreditorReference::class => 'RF712348231',
        \Stdnum\Global\PaymentCardPan::class => '0000000000000000',
        // BIC identification-number illustration, not an allocated-container claim.
        \Stdnum\Global\Iso6346::class => 'BICU1234565',
        // Revenue AIS BR7040 worked arithmetic illustration; no vessel assignment claim.
        \Stdnum\Global\Imo::class => 'IMO7654329',
        // ETSI TS23.003 AnnexB arithmetic illustration and synthetic same-body SVN00.
        // Neither specimen establishes TAC authorization, real device identity or allocation.
        \Stdnum\Global\Imei::class => '260531793113837',
        \Stdnum\Global\Imeisv::class => '2605317931138300',
        // Official GS1 illustrations: General Specifications26.0 section1.4.2/page70 and GS1 Denmark SSCC page.
        // These source specimens establish no universal allocation or issuance promise.
        \Stdnum\Global\Gln::class => '9521234500018',
        \Stdnum\Global\Sscc::class => '357123450000000015',
        // DOI Foundation illustrative value; structural reference, no live resolution.
        \Stdnum\Global\Doi::class => '10.1000/182',
        // ISAN User Guide v2.4 p9 illustrations, not evidence of work registration.
        \Stdnum\Global\Isan::class => '000000003A8D0000Z',
        \Stdnum\Global\Visan::class => '000000003A8D0000Z000000006',
        // GS1 retail guideline table 4-2 official format examples, not assignment claims.
        \Stdnum\Global\Gtin8::class => '95200002',
        \Stdnum\Global\Gtin12::class => '012345000058',
        \Stdnum\Global\Gtin13::class => '9521101530001',
        \Stdnum\Global\Gtin14::class => '09521101530001',
        // Independently constructed DE000 + numeric WKN123456 + international control5.
        \Stdnum\Global\Isbn10::class => '000000006X',
        \Stdnum\Global\Isbn13::class => '9780000000002',
        \Stdnum\Global\Isin::class => 'DE0001234565',
        // Constructed zero body: current prefix sum39/control1; no assignment claim.
        \Stdnum\Global\Ismn::class => '9790000000001',
        // ISO27729:2024 Annex A arithmetic illustration, no assignment claim.
        \Stdnum\Global\Isni::class => '1422458635730476',
        // Constructed zero-leading ORCID body and MOD11-2 control; no assignment claim.
        \Stdnum\Global\Orcid::class => '000000000000001X',
        \Stdnum\Global\Isrc::class => 'USX0A0000000',
        \Stdnum\Global\Iswc::class => 'T0345246801',
        // ISSN Centre's structural checksum illustration, no current title claim.
        \Stdnum\Global\Issn::class => '03178471',
        // Independent eighteen-zero body with forward control98; no issued identity.
        \Stdnum\Global\Lei::class => '00000000000000000098',
        // Frozen independent IBAN boundary: bank00000001/account0000000001.
        \Stdnum\Global\Iban::class => 'DE44000000010000000001',
        // ISO TC68 fictional MyBank SA specimen, not an allocated-BIC claim.
        \Stdnum\Global\Bic::class => 'ABCDBE22',
        // Independently constructed complete GST HST FORMAT account, not issued-number evidence.
        \Stdnum\CA\GstHst::class => '012345678RT0001',
        // CRA FAQ lexical illustration, not an issued-account assertion.
        // Synthetic SIN: body00000001 has sum2/control8; no issued-person evidence.
        // Constructed ITN/TTN FORMAT examples, not issued-number witnesses.
        // Independently constructed BN FORMAT example; every zero is significant.
        \Stdnum\CA\BusinessNumber::class => '012345678',
        \Stdnum\CA\Itn::class => '080000000',
        \Stdnum\CA\Ttn::class => '010000000',
        \Stdnum\CA\Sin::class => '000000018',
        \Stdnum\CA\TrustAccountNumber::class => 'T12345678',
        // Independently constructed geographic formation witnesses.
        \Stdnum\AU\Abn::class => '18123456789',
        \Stdnum\AU\Acn::class => '123456780',
        \Stdnum\AU\Arbn::class => '010000003',
        \Stdnum\AU\Tfn::class => '000000019',
        // Reconstructed Brreg arithmetic illustration, no issuance claim.
        \Stdnum\NO\Vat::class => '123456785MVA',
        \Stdnum\NO\Organisasjonsnummer::class => '100000008',
        // Independent current-equation constructions; not asserted allocated.
        \Stdnum\NO\Fodselsnummer::class => '01010000110',
        \Stdnum\NO\DNummer::class => '41010000023',
        \Stdnum\US\Ssn::class => '001010001',
        \Stdnum\US\Ein::class => '001000001',
        // State Department SPECIMEN and independent GB lexical construction.
        \Stdnum\US\Passport::class => 'E00007734',
        \Stdnum\GB\Passport::class => '000123456',
        // DGP2019 teaching illustration; separate MRZ control9 is excluded.
        \Stdnum\RO\Passport::class => '050000028',
        // Independent bare lexical constructions; no allocation or holder claim.
        \Stdnum\BR\Passport::class => 'AA000000',
        \Stdnum\JP\Passport::class => 'AA0000000',
        \Stdnum\FR\Passport::class => '00AB00000',
        \Stdnum\IT\Passport::class => 'YA0000000',
        \Stdnum\ES\Passport::class => 'AAA000000',
        \Stdnum\FI\Passport::class => 'AA0000000',
        \Stdnum\PT\Passport::class => 'AA000000',
        \Stdnum\NL\Passport::class => 'NA0000000',
        \Stdnum\IE\Passport::class => 'PA0000000',
        \Stdnum\PL\Passport::class => 'AA0000000',
        \Stdnum\BE\Passport::class => 'AA000000',
        \Stdnum\CA\Passport::class => 'A000000BC',
        \Stdnum\DE\Passport::class => 'C01X0006H',
        \Stdnum\AU\Passport::class => 'PA1234567',
        \Stdnum\GB\Nino::class => 'AB123456A',
        \Stdnum\GB\Utr::class => '2234567890',
        // Independently constructed eight-character company representation.
        \Stdnum\GB\CompanyNumber::class => '00007312',
        // Constructed: first-seven weighted sum77 plus control20 equals97.
        \Stdnum\GB\Vat::class => 'GB012345620',
        \Stdnum\US\Itin::class => '900500000',
        \Stdnum\CH\Ahv::class => '7560000000002',
        // Independently constructed UID body12345678, sum168/control8.
        \Stdnum\CH\Uid::class => 'CHE123456788',
        \Stdnum\CH\Vat::class => 'CHE123456788MWST',
        \Stdnum\US\Atin::class => '900930000',
        \Stdnum\AT\Vat::class => 'U12345675',
        \Stdnum\AT\Vnr::class => '7241010180',
        \Stdnum\BE\Bis::class => '85473003317',
        \Stdnum\BE\Rrn::class => '85073051927',
        \Stdnum\BE\Vat::class => '0700000005',
        \Stdnum\BG\Egn::class => '8032050938',
        \Stdnum\BG\Vat::class => '700000007',
        \Stdnum\CY\Vat::class => '00112233T',
        \Stdnum\CZ\Rc::class => '7103194175',
        \Stdnum\CZ\Vat::class => '81716753',
        \Stdnum\DE\IdNr::class => '11234567890',
        \Stdnum\DE\Vat::class => '135792460',
        \Stdnum\DK\Cpr::class => '2110620578',
        \Stdnum\DK\Vat::class => '31000009',
        \Stdnum\EE\Isikukood::class => '36805287350',
        \Stdnum\EE\Vat::class => '123456780',
        \Stdnum\ES\Dni::class => '12345678Z',
        \Stdnum\ES\Vat::class => '53668586H',
        \Stdnum\EU\Vat::class => 'DE135792460',
        // HMRC published EORI illustration; no assignment claim.
        \Stdnum\EU\Eori::class => 'GB123456789000',
        \Stdnum\FI\Hetu::class => '131052-308T',
        \Stdnum\FI\Vat::class => '30000001',
        // Independent ordinary controls; no assignment or holder claim.
        \Stdnum\FR\Siren::class => '001234566',
        \Stdnum\FR\Siret::class => '00123456600014',
        \Stdnum\FR\Nir::class => '295109912608918',
        \Stdnum\FR\Vat::class => '73700000003',
        \Stdnum\GR\Amka::class => '01013021512',
        \Stdnum\GR\Vat::class => '060000009',
        \Stdnum\HR\Vat::class => '70000000004',
        \Stdnum\HU\Adoazonosito::class => '8347566259',
        \Stdnum\HU\Vat::class => '71000000',
        \Stdnum\IE\Pps::class => '6238994G',
        \Stdnum\IE\Vat::class => '1234567T',
        \Stdnum\IT\CodiceFiscale\CodiceFiscale::class => 'XQZKWY91D08F205J',
        \Stdnum\IT\PartitaIva\PartitaIva::class => '70000000011',
        \Stdnum\LT\AsmensKodas::class => '33309240064',
        \Stdnum\LT\Vat::class => '210000011',
        \Stdnum\LU\LegalMatricule::class => '20242000014',
        \Stdnum\LU\Matricule::class => '1893120105732',
        \Stdnum\LU\Vat::class => '70000015',
        \Stdnum\LV\PersonasKods::class => '16117512867',
        \Stdnum\LV\Vat::class => '52000000000',
        \Stdnum\MT\IdentityCard::class => '0000001A',
        \Stdnum\MT\Vat::class => '12345671',
        \Stdnum\NL\Bsn::class => '111222333',
        \Stdnum\NL\Vat::class => '000099998B57',
        \Stdnum\PL\Pesel\Pesel::class => '55030148659',
        \Stdnum\PL\Vat::class => '2234567895',
        \Stdnum\PT\Vat::class => '111111110',
        \Stdnum\RO\Cnp\Cnp::class => '1850327414665',
        \Stdnum\RO\Nif::class => '9000123456789',
        \Stdnum\RO\Vat::class => '11111110',
        \Stdnum\SE\Personnummer::class => '198803208472',
        \Stdnum\SE\Samordningsnummer::class => '198803800013',
        \Stdnum\SE\Vat::class => '222222222201',
        \Stdnum\SI\Emso::class => '0101006500499',
        \Stdnum\SI\Vat::class => '30000009',
        \Stdnum\SK\Rc::class => '7103194175',
        \Stdnum\SK\Vat::class => '1122334455',
    ];

    /**
     * Every registered type's inputs, keyed by class, in registry order.
     *
     * @return array<class-string, list<string>>
     */
    public static function all(): array
    {
        $all = [];
        foreach (Registry::all() as $entry) {
            $all[$entry['class']] = self::for($entry['class']);
        }

        return $all;
    }

    /**
     * The inputs for one type, deduplicated, in a fixed order.
     *
     * @param  class-string  $class
     * @return list<string>
     */
    public static function for(string $class): array
    {
        $sample = self::SAMPLES[$class] ?? throw new \LogicException("no sample for {$class}: add one to InvalidInputs::SAMPLES");

        $inputs = [];
        $add = static function (string $input) use (&$inputs): void {
            if ($input !== '' && strlen($input) <= self::MAX_LENGTH) {
                $inputs[$input] = true;
            }
        };

        $edited = [];
        for ($i = 0, $n = strlen($sample); $i < $n; $i++) {
            foreach (str_split('0123456789AZ') as $replacement) {
                if ($sample[$i] !== $replacement) {
                    $edited[] = substr_replace($sample, $replacement, $i, 1);
                }
            }
        }
        foreach ($edited as $input) {
            $add($input);
        }
        $add(substr($sample, 0, -1));
        $add($sample.'7');
        $add($sample.'07');
        $add(substr_replace($sample, '#', intdiv(strlen($sample), 2), 1));

        $prefix = is_a($class, NationalVatNumber::class, true) ? self::isoOf($class) : null;
        foreach ([self::lastCharacterShifted($sample, 1), self::lastCharacterShifted($sample, 2)] as $value) {
            $add($value);
            $add('  '.$value.'  ');
            $add("\t".$value."\n");
            $add(strtolower($value));
            $add(implode(' ', str_split($value, 3)));
            $add(implode('-', str_split($value, 4)));
            $add(implode('.', str_split($value, 3)));
            if ($prefix !== null) {
                $add($prefix.$value);
                $add(strtolower($prefix).' '.$value);
            }
            $add(str_pad($value, self::MAX_LENGTH, ' ', STR_PAD_BOTH));
        }

        if (in_array($class, [\Stdnum\AU\Bsb::class, \Stdnum\IE\CroCompanyNumber::class, \Stdnum\IN\Llpin::class, \Stdnum\NG\Rc::class, \Stdnum\PK\Ntn::class, \Stdnum\US\Cage::class], true)) {
            foreach (str_split('!@#?$%&') as $character) {
                for ($position = 0; $position < strlen($sample); $position++) {
                    $add(substr_replace($sample, $character, $position, 1));
                }
            }
        }

        if ($class === \Stdnum\DE\Wkn::class) {
            // WM excludes I/O; punctuation and lowercase are outside bare uppercase WKN.
            foreach (str_split('IOio/@#-*.!?') as $character) {
                for ($position = 0; $position < 6; $position++) {
                    $add(substr_replace($sample, $character, $position, 1));
                }
            }
        }

        if (in_array($class, [\Stdnum\CK\Rmd::class, \Stdnum\FJ\Passport::class, \Stdnum\UY\Passport::class, \Stdnum\Global\Cfi::class, \Stdnum\Global\Mic::class, \Stdnum\LU\Passport::class, \Stdnum\CZ\Passport::class, \Stdnum\CH\Passport::class, \Stdnum\UA\Passport::class, \Stdnum\ME\Passport::class, \Stdnum\LI\Passport::class, \Stdnum\SM\Passport::class], true)) {
            // Reuse the source-first native alphabet boundaries. Checksum-free
            // lexical types accept ordinary letter/digit substitutions.
            foreach (["\0", '-', '_', '/', '.', ' ', "\t", "\n", 'É', 'Ⅰ', '０', '١'] as $character) {
                for ($position = 0; $position < strlen($sample); $position++) {
                    $add(substr_replace($sample, $character, $position, 1));
                }
            }
        }

        foreach (self::testVectorStrings($class, 'INVALID') as $input) {
            $add($input);
        }

        return array_map('strval', array_keys($inputs));
    }

    /**
     * Two inputs that differ only in the last character, both moved off the sample's:
     * a checksum failure for nearly every type, so the two must get the same message.
     *
     * @param  class-string  $class
     * @return array{0: string, 1: string}
     */
    public static function twins(string $class): array
    {
        $sample = self::SAMPLES[$class] ?? throw new \LogicException("no sample for {$class}");

        return [self::lastCharacterShifted($sample, 1), self::lastCharacterShifted($sample, 2)];
    }

    /**
     * Up to two other valid values of the type with the sample's shape (a digit where it
     * has a digit, a letter where it has a letter, every other character the same), from
     * the strings under a constant of the type's own `TestVectors` class whose name is
     * `VALID` or begins `VALID_`: with the sample, two inputs that reach the frames a valid
     * value reaches by the same code path. Chosen by text alone, like every input here.
     *
     * @param  class-string  $class
     * @return list<string>
     */
    public static function partners(string $class): array
    {
        $sample = self::SAMPLES[$class] ?? throw new \LogicException("no sample for {$class}");
        $shape = static fn (string $value): string => (string) preg_replace(['/[0-9]/', '/[A-Za-z]/'], ['9', 'A'], $value);
        $compact = static fn (string $value): string => strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));

        $partners = [];
        foreach (self::testVectorStrings($class, 'VALID') as $value) {
            if ($shape($value) === $shape($sample) && $compact($value) !== $compact($sample) && ! in_array($value, $partners, true)) {
                $partners[] = $value;
            }
        }

        return array_slice($partners, 0, 2);
    }

    /** @return list<class-string> Classes with independent exception-input fixtures, in registry order. */
    public static function sampledClasses(): array
    {
        $classes = array_keys(self::SAMPLES);
        sort($classes, SORT_STRING);

        return $classes;
    }

    /**
     * The throwing public entry points of every registered type: the constructor,
     * parse() and, for a national VAT number, fromNationalNumber().
     *
     * @param  list<class-string>|null  $classes
     * @return list<array{0: class-string, 1: string}>
     */
    public static function throwingEntryPoints(?array $classes = null): array
    {
        $rows = [];
        foreach ($classes ?? array_column(Registry::all(), 'class') as $class) {
            $rows[] = [$class, '__construct'];
            $rows[] = [$class, 'parse'];
            if (is_a($class, NationalVatNumber::class, true)) {
                $rows[] = [$class, 'fromNationalNumber'];
            }
        }

        return $rows;
    }

    /**
     * The first part of `$input` that `$text` gives away, or null when it gives none:
     * the input as written or trimmed; its compact form (letters and digits only,
     * upper-cased), with and without a two-letter prefix; the first or last eight
     * bytes, the preview `Support\Redact` makes of an over-length value; or any run of
     * five consecutive letters and digits of the compact form that holds a digit,
     * looked for in the compact form of the text, so a part re-spaced or re-cased by a
     * message is found as well.
     *
     * Parts shorter than four characters are not looked for: a message that names its
     * type ("EU VAT") would otherwise "contain" an input such as `VAT`.
     */
    public static function leak(string $text, string $input): ?string
    {
        $compact = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));
        $textCompact = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $text));
        $upper = strtoupper($text);

        $parts = [$input, trim($input), $compact];
        if (preg_match('/^[A-Z]{2}/', $compact) === 1) {
            $parts[] = substr($compact, 2);
        }
        if (strlen($input) > 8) {
            $parts[] = trim(substr($input, 0, 8));
            $parts[] = trim(substr($input, -8));
        }
        foreach ($parts as $part) {
            if (strlen($part) >= 4 && str_contains($upper, strtoupper($part))) {
                return $part;
            }
        }

        for ($i = 0, $n = strlen($compact); $i + 5 <= $n; $i++) {
            $window = substr($compact, $i, 5);
            if (preg_match('/\d/', $window) === 1 && str_contains($textCompact, $window)) {
                return $window;
            }
        }

        return null;
    }

    /** The sample with its last character moved `$by` places on (a digit mod 10, a letter mod 26). */
    private static function lastCharacterShifted(string $sample, int $by): string
    {
        $last = substr($sample, -1);
        if (ctype_digit($last)) {
            $next = (string) (((int) $last + $by) % 10);
        } else {
            $next = chr(ord('A') + ((ord(strtoupper($last)) - ord('A') + $by) % 26));
        }

        return substr($sample, 0, -1).$next;
    }

    /** @param class-string $class */
    private static function isoOf(string $class): ?string
    {
        foreach (Registry::all() as $entry) {
            if ($entry['class'] === $class) {
                return strtoupper((string) $entry['iso']);
            }
        }

        return null;
    }

    /**
     * Every string under a constant of the type's TestVectors class whose name begins
     * `INVALID` — or, for `VALID`, is `VALID` or begins `VALID_`.
     *
     * @param  class-string  $class
     * @param  'INVALID'|'VALID'  $prefix
     * @return list<string>
     */
    private static function testVectorStrings(string $class, string $prefix): array
    {
        $segments = explode('\\', $class);   // Stdnum, CC, Type[, Type]
        $candidates = [];
        if (count($segments) === 4) {
            $candidates[] = 'Stdnum\\Tests\\'.$segments[1].'\\'.$segments[2].'\\TestVectors';
        }
        if (count($segments) === 3) {
            $candidates[] = 'Stdnum\\Tests\\'.$segments[1].'\\'.$segments[2].'\\TestVectors';
            $candidates[] = 'Stdnum\\Tests\\'.$segments[1].'\\TestVectors';
        }

        foreach ($candidates as $vectors) {
            if (! class_exists($vectors)) {
                continue;
            }
            $strings = [];
            foreach ((new ReflectionClass($vectors))->getConstants() as $name => $value) {
                if ($prefix === 'INVALID' ? ! str_starts_with($name, 'INVALID') : $name !== 'VALID' && ! str_starts_with($name, 'VALID_')) {
                    continue;
                }
                if (is_string($value)) {
                    $strings[] = $value;
                } elseif (is_array($value)) {
                    array_walk_recursive($value, static function (mixed $leaf) use (&$strings): void {
                        if (is_string($leaf)) {
                            $strings[] = $leaf;
                        }
                    });
                }
            }

            return $strings;
        }

        return [];
    }
}
