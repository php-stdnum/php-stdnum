<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchFaceted;
use Stdnum\Detection\Scope;
use Stdnum\Kind;
use Stdnum\Registry\Registry;

/*
 * The kind facets one VALUE carries.
 *
 * A type's maximal facet set — what its authority issues the identifier for — is
 * pinned per type in RegistryManifestTest and as exact `Registry::byKind()` lists
 * in ScaffoldTest (Person, Tax, Company) and ScopeTest (Vat). This file pins what a
 * single parsed value answers: a `Contract\BranchFaceted` type reports the facets of
 * the branch the value was accepted on (one row per branch below); every other type
 * reports its whole maximal set for every value. The sources behind each facet are
 * recorded in the type's identifier reference, under "Sources, rules and limitations".
 *
 * Company means the identifier is issued to a holder that is not a natural person
 * (ES VAT (NIF), PT VAT (NIF), CZ VAT): an entity branch reports Company,
 * a natural-person branch reports Person, and a branch the authority issues to both
 * reports both.
 *
 * For global LEI, Company denotes legal-entity identification purpose and includes
 * eligible individuals acting in business; no holder class is inferred.
 *
 * Every value is a published example or a synthetic value constructed by the
 * algorithm; none is a real person's identifier.
 */

const KIND_FACET_NOW = '2026-06-15';

/** @return list<string> the facets this value carries, sorted */
function kindFacetsOf(string $class, string $value): array
{
    $now = new DateTimeImmutable(KIND_FACET_NOW, new DateTimeZone('UTC'));
    $wantsNow = false;
    foreach ((new ReflectionMethod($class, 'tryParse'))->getParameters() as $parameter) {
        if ($parameter->getName() === 'now') {
            $wantsNow = true;
        }
    }

    $parsed = $wantsNow ? $class::tryParse($value, now: $now) : $class::tryParse($value);
    expect($parsed)->not->toBeNull("{$value} no longer validates as {$class}");

    if ($parsed instanceof BranchFaceted) {
        $facets = array_map(static fn (Kind $kind): string => $kind->value, $parsed->kinds());
    } else {
        $facets = [];
        foreach (Registry::all() as $entry) {
            if ($entry['class'] === $class) {
                $facets = Registry::kindsOf($entry);
            }
        }
    }
    sort($facets);

    return $facets;
}

/**
 * [class, value, expected facets (sorted)]. BranchFaceted types carry one row per
 * branch whose facets differ.
 *
 * @return array<string, array{class-string, string, list<string>}>
 */
function kindFacetCases(): array
{
    return [
        'GB\SortCode' => [Stdnum\GB\SortCode::class, '012345', ['bank']],
        'Global\AirWaybill' => [Stdnum\Global\AirWaybill::class, '12012345675', ['document']],
        'Global\Ror' => [Stdnum\Global\Ror::class, '02mhbdp94', ['public_identity']],
        'Global\Uetr' => [Stdnum\Global\Uetr::class, '01234567-89ab-4cde-9f01-23456789abcd', ['bank']],
        'Global\Upi' => [Stdnum\Global\Upi::class, 'QZNX2JD91QCG', ['security']],
        'US\Mbi' => [Stdnum\US\Mbi::class, '1EG4TE5MK73', ['person']],
        'Global\Duns' => [Stdnum\Global\Duns::class, '001234569', ['company']],
        'IN\Ifsc' => [Stdnum\IN\Ifsc::class, 'ABCZ00000A1', ['bank']],
        'JP\InvoiceRegistrationNumber' => [Stdnum\JP\InvoiceRegistrationNumber::class, 'T1234567890123', ['company', 'person', 'tax', 'vat']],
        'OM\Vatin' => [Stdnum\OM\Vatin::class, 'OM1234567890', ['company', 'person', 'tax', 'vat']],
        'SK\Ico' => [Stdnum\SK\Ico::class, '12345678', ['company', 'person']],
        'RU\Postcode' => [Stdnum\RU\Postcode::class, '125075', ['postal_routing']],
        'IR\Postcode' => [Stdnum\IR\Postcode::class, '1631713911', ['postal_routing']],
        'MT\Postcode' => [Stdnum\MT\Postcode::class, 'ZTN1073', ['postal_routing']],
        'KW\Postcode' => [Stdnum\KW\Postcode::class, '54404', ['postal_routing']],
        'TZ\Postcode' => [Stdnum\TZ\Postcode::class, '11101', ['postal_routing']],
        'GH\Postcode' => [Stdnum\GH\Postcode::class, 'AK039', ['postal_routing']],
        'OM\Postcode' => [Stdnum\OM\Postcode::class, '133', ['postal_routing']],
        'AM\Postcode' => [Stdnum\AM\Postcode::class, '0002', ['postal_routing']],
        'JO\Postcode' => [Stdnum\JO\Postcode::class, '11937', ['postal_routing']],
        'AZ\Postcode' => [Stdnum\AZ\Postcode::class, 'AZ1010', ['postal_routing']],
        'BA\PostanskiBroj' => [Stdnum\BA\PostanskiBroj::class, '71000', ['postal_routing']],
        'NP\PostalCode' => [Stdnum\NP\PostalCode::class, '7050205', ['postal_routing']],
        'BH\Postcode' => [Stdnum\BH\Postcode::class, '317', ['postal_routing']],
        'MD\CodPostal' => [Stdnum\MD\CodPostal::class, 'MD2012', ['postal_routing']],
        'BY\Postcode' => [Stdnum\BY\Postcode::class, '220050', ['postal_routing']],
        'MM\Postcode' => [Stdnum\MM\Postcode::class, '0505001', ['postal_routing']],
        'AL\KodiPostar' => [Stdnum\AL\KodiPostar::class, '1001', ['postal_routing']],
        'IQ\Postcode' => [Stdnum\IQ\Postcode::class, '61002', ['postal_routing']],
        'BN\Poskod' => [Stdnum\BN\Poskod::class, 'BT2328', ['postal_routing']],
        'MU\Postcode' => [Stdnum\MU\Postcode::class, 'R0000', ['postal_routing']],
        'MK\PostenskiBroj' => [Stdnum\MK\PostenskiBroj::class, '1020', ['postal_routing']],
        'ME\PostanskiBroj' => [Stdnum\ME\PostanskiBroj::class, '81000', ['postal_routing']],
        'TT\PostalCode' => [Stdnum\TT\PostalCode::class, '120110', ['postal_routing']],
        'MN\Postcode' => [Stdnum\MN\Postcode::class, '151600065', ['postal_routing']],
        'CU\CodigoPostal' => [Stdnum\CU\CodigoPostal::class, '10600', ['postal_routing']],
        'SV\CodigoPostal' => [Stdnum\SV\CodigoPostal::class, '1101', ['postal_routing']],
        'NI\CodigoPostal' => [Stdnum\NI\CodigoPostal::class, '12005', ['postal_routing']],
        'KG\Postcode' => [Stdnum\KG\Postcode::class, '720001', ['postal_routing']],
        'NA\Postcode' => [Stdnum\NA\Postcode::class, '12004', ['postal_routing']],
        'LA\Postcode' => [Stdnum\LA\Postcode::class, '01160', ['postal_routing']],
        'BB\PostalCode' => [Stdnum\BB\PostalCode::class, 'BB26028', ['postal_routing']],
        'AD\CodiPostal' => [Stdnum\AD\CodiPostal::class, 'AD501', ['postal_routing']],
        'SN\CodePostal' => [Stdnum\SN\CodePostal::class, '12500', ['postal_routing']],
        'AF\Postcode' => [Stdnum\AF\Postcode::class, '100208', ['postal_routing']],
        'PS\Postcode' => [Stdnum\PS\Postcode::class, 'P6100154', ['postal_routing']],
        'CD\CodePostal' => [Stdnum\CD\CodePostal::class, '1003071', ['postal_routing']],
        'MW\Postcode' => [Stdnum\MW\Postcode::class, '312225', ['postal_routing']],
        'MZ\Cep' => [Stdnum\MZ\Cep::class, '010207', ['postal_routing']],
        'SD\Postcode' => [Stdnum\SD\Postcode::class, '11111', ['postal_routing']],
        'GY\Postcode' => [Stdnum\GY\Postcode::class, '2210201', ['postal_routing']],
        'HT\CodePostal' => [Stdnum\HT\CodePostal::class, 'HT6120', ['postal_routing']],
        'MV\Postcode' => [Stdnum\MV\Postcode::class, '09030', ['postal_routing']],
        'MG\CodePostal' => [Stdnum\MG\CodePostal::class, '501', ['postal_routing']],
        'PG\PostalCode' => [Stdnum\PG\PostalCode::class, '111', ['postal_routing']],
        'BT\PostalCode' => [Stdnum\BT\PostalCode::class, '11001', ['postal_routing']],
        'TJ\Postcode' => [Stdnum\TJ\Postcode::class, '735450', ['postal_routing']],
        'TM\Postcode' => [Stdnum\TM\Postcode::class, '744000', ['postal_routing']],
        'NE\CodePostal' => [Stdnum\NE\CodePostal::class, '8001', ['postal_routing']],
        'LR\Postcode' => [Stdnum\LR\Postcode::class, '1000', ['postal_routing']],
        'LS\Postcode' => [Stdnum\LS\Postcode::class, '100', ['postal_routing']],
        'SZ\Postcode' => [Stdnum\SZ\Postcode::class, 'H100', ['postal_routing']],
        'CV\CodigoPostal' => [Stdnum\CV\CodigoPostal::class, '1176001', ['postal_routing']],
        'DJ\CodePostal' => [Stdnum\DJ\CodePostal::class, '77101', ['postal_routing']],
        'TL\CodigoPostal' => [Stdnum\TL\CodigoPostal::class, 'TL10001', ['postal_routing']],
        'BM\PostalCode' => [Stdnum\BM\PostalCode::class, 'FL02', ['postal_routing']],
        'KY\Postcode' => [Stdnum\KY\Postcode::class, 'KY11103', ['postal_routing']],
        'LC\Postcode' => [Stdnum\LC\Postcode::class, 'LC04101', ['postal_routing']],
        'KN\PostalCode' => [Stdnum\KN\PostalCode::class, 'KN0101', ['postal_routing']],
        'VC\Postcode' => [Stdnum\VC\Postcode::class, 'VC0120', ['postal_routing']],
        'VG\Postcode' => [Stdnum\VG\Postcode::class, 'VG1110', ['postal_routing']],
        'MS\Postcode' => [Stdnum\MS\Postcode::class, 'MSR1110', ['postal_routing']],
        'KI\Postcode' => [Stdnum\KI\Postcode::class, 'KI0107', ['postal_routing']],
        'WS\Postcode' => [Stdnum\WS\Postcode::class, 'WS1190', ['postal_routing']],
        'AI\Postcode' => [Stdnum\AI\Postcode::class, 'AI2640', ['postal_routing']],
        'FO\Postnummar' => [Stdnum\FO\Postnummar::class, '100', ['postal_routing']],
        'NR\Postcode' => [Stdnum\NR\Postcode::class, 'NRU68', ['postal_routing']],
        'NU\Postcode' => [Stdnum\NU\Postcode::class, '9974', ['postal_routing']],
        'BF\CodePostal' => [Stdnum\BF\CodePostal::class, '10010', ['postal_routing']],
        'KM\CodePostal' => [Stdnum\KM\CodePostal::class, '99000', ['postal_routing']],
        'TV\Postcode' => [Stdnum\TV\Postcode::class, 'TUV150', ['postal_routing']],
        'UG\Postcode' => [Stdnum\UG\Postcode::class, '10001', ['postal_routing']],
        'KR\Rrn' => [Stdnum\KR\Rrn::class, '1406153001434', ['person', 'tax']],
        'ZA\Idnr' => [Stdnum\ZA\Idnr::class, '8001015009087', ['person']],
        'MY\Nric' => [Stdnum\MY\Nric::class, '000229000000', ['person', 'tax']],
        'HK\Hkid' => [Stdnum\HK\Hkid::class, 'D8993366', ['person', 'tax']],
        'ID\Npwp' => [Stdnum\ID\Npwp::class, '123456789072000', ['tax']],
        'IL\Idnr' => [Stdnum\IL\Idnr::class, '000000018', ['person', 'tax']],
        'LK\Nic' => [Stdnum\LK\Nic::class, '000010001V', ['person']],
        'TW\Natid' => [Stdnum\TW\Natid::class, 'A100000001', ['person', 'tax']],
        'UY\Cedula' => [Stdnum\UY\Cedula::class, '10000008', ['person', 'tax']],
        'IS\Kennitala' => [Stdnum\IS\Kennitala::class, '0209804299', ['company', 'person', 'tax']],
        'KE\Pin' => [Stdnum\KE\Pin::class, 'A123456789Z', ['company', 'person', 'tax']],
        'NZ\Ird' => [Stdnum\NZ\Ird::class, '049091850', ['company', 'person', 'tax']],
        'PH\Tin' => [Stdnum\PH\Tin::class, '123456789', ['company', 'person', 'tax']],
        'ZA\Tin' => [Stdnum\ZA\Tin::class, '1802042844', ['company', 'person', 'tax']],
        'NG\TaxId' => [Stdnum\NG\TaxId::class, '2511444152270', ['company', 'person', 'tax']],
        'CN\Ric' => [Stdnum\CN\Ric::class, '000000200002290002', ['person', 'tax']],
        'GB\Nhs' => [Stdnum\GB\Nhs::class, '9694116422', ['person']],
        'TW\Ui' => [Stdnum\TW\Ui::class, 'A900000016', ['person', 'tax']],
        'DE\Svnr' => [Stdnum\DE\Svnr::class, '13010180A009', ['person']],
        'ES\Nss' => [Stdnum\ES\Nss::class, '010000000099', ['person']],
        'JP\CorporateNumber' => [Stdnum\JP\CorporateNumber::class, '8700110005901', ['company', 'tax']],
        'DE\Steuernummer' => [Stdnum\DE\Steuernummer::class, '2866081508156', ['tax']],
        'Global\Eic' => [Stdnum\Global\Eic::class, '11XRWENET12345-2', ['object']],
        'RO\CaenRev2' => [Stdnum\RO\CaenRev2::class, '4719', ['economic_activity']],
        'RO\CaenRev3' => [Stdnum\RO\CaenRev3::class, '4712', ['economic_activity']],
        'US\Naics2022' => [Stdnum\US\Naics2022::class, '111110', ['economic_activity']],
        'EU\NaceRev2' => [Stdnum\EU\NaceRev2::class, '47.19', ['economic_activity']],
        'EU\NaceRev21' => [Stdnum\EU\NaceRev21::class, '47.12', ['economic_activity']],
        'EU\Excise' => [Stdnum\EU\Excise::class, 'DK31175143300', ['tax']],
        'IN\Epic' => [Stdnum\IN\Epic::class, 'QZX0000007', ['document', 'person']],
        'PH\Pcn' => [Stdnum\PH\Pcn::class, '0000000000000007', ['document', 'person']],
        'CO\Nuip' => [Stdnum\CO\Nuip::class, '2000000007', ['person']],
        'ET\Fin' => [Stdnum\ET\Fin::class, '000000000007', ['person']],
        'IN\Cin' => [Stdnum\IN\Cin::class, 'U01122GJ2022PTC134712', ['company']],
        'HK\Brn' => [Stdnum\HK\Brn::class, 'C0012345', ['company']],
        'NL\Kvk' => [Stdnum\NL\Kvk::class, '00001234', ['company']],
        'AE\Trn' => [Stdnum\AE\Trn::class, '001234567890000', ['tax']],
        'DE\LeitwegId' => [Stdnum\DE\LeitwegId::class, '04011000-1234512345-06', ['object']],
        'US\Npi' => [Stdnum\US\Npi::class, '1234567893', ['company', 'person']],
        'PT\CitizenCard' => [Stdnum\PT\CitizenCard::class, '000000000ZZ4', ['document']],
        'ES\Cups' => [Stdnum\ES\Cups::class, 'ES0987543210987654ZF', ['object']],
        'NZ\BankAccount' => [Stdnum\NZ\BankAccount::class, '010902000683890000', ['bank']],
        'NO\Kontonummer' => [Stdnum\NO\Kontonummer::class, '12341056789', ['bank']],
        'Global\Imsi' => [Stdnum\Global\Imsi::class, '001010123456789', ['object']],
        'RO\Onrc legal entity' => [Stdnum\RO\Onrc::class, 'J01/00019/91', ['company']],
        'RO\Onrc individual or family' => [Stdnum\RO\Onrc::class, 'F9/007/24', ['company', 'person']],
        'TR\TcKimlik' => [Stdnum\TR\TcKimlik::class, '82345678902', ['person', 'tax']],
        'RU\Inn organisation' => [Stdnum\RU\Inn::class, '0123456788', ['company', 'tax']],
        'RU\Inn individual' => [Stdnum\RU\Inn::class, '012345678943', ['person', 'tax']],
        'UA\Edrpou' => [Stdnum\UA\Edrpou::class, '12345678', ['company', 'tax']],
        'UA\Rntrc' => [Stdnum\UA\Rntrc::class, '1234567890', ['person', 'tax']],
        'AR\Dni' => [Stdnum\AR\Dni::class, 'F1000007', ['person']],
        'CL\Rut' => [Stdnum\CL\Rut::class, '555555555', ['company', 'person', 'tax']],
        'MD\Idno' => [Stdnum\MD\Idno::class, '1012001123456', ['company', 'tax']],
        'RS\Pib' => [Stdnum\RS\Pib::class, '100000016', ['company', 'person', 'tax']],
        'PY\Ruc' => [Stdnum\PY\Ruc::class, '44444401', ['company', 'person', 'tax']],
        'BY\Unp organisation or entrepreneur' => [Stdnum\BY\Unp::class, '123456789', ['company', 'person', 'tax']],
        'BY\Unp private individual' => [Stdnum\BY\Unp::class, 'BB9999999', ['person', 'tax']],
        'AL\Nipt' => [Stdnum\AL\Nipt::class, 'J12345678N', ['company', 'person', 'tax']],
        'DO\Cedula' => [Stdnum\DO\Cedula::class, '00100000009', ['person', 'tax']],
        'CR\Cpj' => [Stdnum\CR\Cpj::class, '3101A00001', ['company']],
        'VE\Rif natural person' => [Stdnum\VE\Rif::class, 'V000000000', ['person', 'tax']],
        'VE\Rif legal person' => [Stdnum\VE\Rif::class, 'J000000000', ['company', 'tax']],
        'VE\Rif government body' => [Stdnum\VE\Rif::class, 'G000000000', ['tax']],
        'FR\Nif' => [Stdnum\FR\Nif::class, '3023217600053', ['person', 'tax']],
        'AT\Tin' => [Stdnum\AT\Tin::class, '269135729', ['company', 'person', 'tax']],
        'DO\Ncf' => [Stdnum\DO\Ncf::class, 'B0100000001', ['document']],
        'MK\Jmbg' => [Stdnum\MK\Jmbg::class, '2902000414998', ['person', 'tax']],
        'ME\Jmbg' => [Stdnum\ME\Jmbg::class, '0101999210016', ['person', 'tax']],
        'NG\JtbTin' => [Stdnum\NG\JtbTin::class, '0000000042', ['company', 'person', 'tax']],
        'FJ\Tin' => [Stdnum\FJ\Tin::class, '010000042', ['company', 'person', 'tax']],
        'BB\Tin' => [Stdnum\BB\Tin::class, '1000000000042', ['company', 'person', 'tax']],
        'CW\Crib' => [Stdnum\CW\Crib::class, '123456789', ['company', 'person', 'tax']],
        'AW\Persoonsnummer' => [Stdnum\AW\Persoonsnummer::class, '0001234', ['company', 'person', 'tax']],
        'AI\Tin' => [Stdnum\AI\Tin::class, '1000000042', ['company', 'person', 'tax']],
        'BZ\Tin' => [Stdnum\BZ\Tin::class, '000042', ['company', 'person', 'tax']],
        'CK\Rmd' => [Stdnum\CK\Rmd::class, '00042', ['company', 'person', 'tax']],
        'GH\Passport' => [Stdnum\GH\Passport::class, 'H0000042', ['document', 'person']],
        'TZ\Passport' => [Stdnum\TZ\Passport::class, 'TZZ000042', ['document', 'person']],
        'AO\Passport' => [Stdnum\AO\Passport::class, 'N0000042', ['document', 'person']],
        'TT\Passport' => [Stdnum\TT\Passport::class, 'TA000042', ['document', 'person']],
        'UY\Passport' => [Stdnum\UY\Passport::class, 'D000042', ['document', 'person']],
        'FJ\Passport' => [Stdnum\FJ\Passport::class, '000042', ['document', 'person']],
        'JM\Passport' => [Stdnum\JM\Passport::class, 'A0000042', ['document', 'person']],
        'DZ\Passport' => [Stdnum\DZ\Passport::class, '0000042', ['document', 'person']],
        'LK\Passport' => [Stdnum\LK\Passport::class, 'N0000042', ['document', 'person']],
        'AF\Passport' => [Stdnum\AF\Passport::class, 'O0000042', ['document', 'person']],
        'SN\Passport' => [Stdnum\SN\Passport::class, '000042', ['document', 'person']],
        'TN\Passport' => [Stdnum\TN\Passport::class, 'Y000042', ['document', 'person']],
        'ZM\Passport' => [Stdnum\ZM\Passport::class, 'ZN000042', ['document', 'person']],
        'DO\Passport' => [Stdnum\DO\Passport::class, 'SC0000420', ['document', 'person']],
        'HT\Passport' => [Stdnum\HT\Passport::class, 'PP0000042', ['document', 'person']],
        'CU\Passport' => [Stdnum\CU\Passport::class, 'B000042', ['document', 'person']],
        'CI\Passport' => [Stdnum\CI\Passport::class, '58CI00042', ['document', 'person']],
        'BS\Passport' => [Stdnum\BS\Passport::class, 'ER0000042', ['document', 'person']],
        'VE\Passport' => [Stdnum\VE\Passport::class, '000000042', ['document', 'person']],
        'GT\Passport' => [Stdnum\GT\Passport::class, '000000042', ['document', 'person']],
        'AG\Passport' => [Stdnum\AG\Passport::class, 'A000042', ['document', 'person']],
        'LB\Passport' => [Stdnum\LB\Passport::class, 'RL0000042', ['document', 'person']],
        'OM\Passport' => [Stdnum\OM\Passport::class, '00000042', ['document', 'person']],
        'WS\Passport' => [Stdnum\WS\Passport::class, 'T161042', ['document', 'person']],
        'GY\Passport' => [Stdnum\GY\Passport::class, 'R0000042', ['document', 'person']],
        'KH\Passport' => [Stdnum\KH\Passport::class, 'N0000042', ['document', 'person']],
        'CR\Passport' => [Stdnum\CR\Passport::class, '102340056', ['document', 'person']],
        'SV\Passport' => [Stdnum\SV\Passport::class, 'A00000042', ['document', 'person']],
        'TJ\Passport' => [Stdnum\TJ\Passport::class, '000000042', ['document', 'person']],
        'BZ\Passport' => [Stdnum\BZ\Passport::class, 'P0000042', ['document', 'person']],
        'GD\Passport' => [Stdnum\GD\Passport::class, 'G0000047', ['document', 'person']],
        'ET\Postcode' => [Stdnum\ET\Postcode::class, '0017', ['postal_routing']],
        'GW\Postcode' => [Stdnum\GW\Postcode::class, '0012', ['postal_routing']],
        'HN\CodigoPostal' => [Stdnum\HN\CodigoPostal::class, '00123', ['postal_routing']],
        'LB\Postcode' => [Stdnum\LB\Postcode::class, '00010002', ['postal_routing']],
        'XK\Postcode' => [Stdnum\XK\Postcode::class, '00123', ['postal_routing']],
        'EG\Passport' => [Stdnum\EG\Passport::class, 'A00000042', ['document', 'person']],
        'XK\Passport' => [Stdnum\XK\Passport::class, 'P00000042', ['document', 'person']],
        'MT\Passport' => [Stdnum\MT\Passport::class, '0000042', ['document', 'person']],
        'UG\Passport' => [Stdnum\UG\Passport::class, 'A00000042', ['document', 'person']],
        'SA\Passport' => [Stdnum\SA\Passport::class, 'G000042', ['document', 'person']],
        'YE\Passport' => [Stdnum\YE\Passport::class, '00000042', ['document', 'person']],
        'BD\Postcode' => [Stdnum\BD\Postcode::class, '1340', ['postal_routing']],
        'CR\CodigoPostal' => [Stdnum\CR\CodigoPostal::class, '40501', ['postal_routing']],
        'CY\PostalCode' => [Stdnum\CY\PostalCode::class, '6036', ['postal_routing']],
        'DO\CodigoPostal' => [Stdnum\DO\CodigoPostal::class, '10101', ['postal_routing']],
        'DZ\CodePostal' => [Stdnum\DZ\CodePostal::class, '16027', ['postal_routing']],
        'EC\CodigoPostal' => [Stdnum\EC\CodigoPostal::class, '090306', ['postal_routing']],
        'EE\Sihtnumber' => [Stdnum\EE\Sihtnumber::class, '69501', ['postal_routing']],
        'EG\Postcode' => [Stdnum\EG\Postcode::class, '3759914', ['postal_routing']],
        'GE\Postcode' => [Stdnum\GE\Postcode::class, '0160', ['postal_routing']],
        'GT\CodigoPostal' => [Stdnum\GT\CodigoPostal::class, '01067', ['postal_routing']],
        'IS\Postnumer' => [Stdnum\IS\Postnumer::class, '220', ['postal_routing']],
        'KE\Postcode' => [Stdnum\KE\Postcode::class, '00100', ['postal_routing']],
        'KH\PostalCode' => [Stdnum\KH\PostalCode::class, '010201', ['postal_routing']],
        'KZ\Postcode' => [Stdnum\KZ\Postcode::class, 'Z00Y5M3', ['postal_routing']],
        'LK\Postcode' => [Stdnum\LK\Postcode::class, '00100', ['postal_routing']],
        'LT\PastoKodas' => [Stdnum\LT\PastoKodas::class, '04340', ['postal_routing']],
        'LU\CodePostal' => [Stdnum\LU\CodePostal::class, '3311', ['postal_routing']],
        'LV\PastaIndekss' => [Stdnum\LV\PastaIndekss::class, 'LV1002', ['postal_routing']],
        'MA\CodePostal' => [Stdnum\MA\CodePostal::class, '10000', ['postal_routing']],
        'NG\Postcode' => [Stdnum\NG\Postcode::class, '900001', ['postal_routing']],
        'PK\Postcode' => [Stdnum\PK\Postcode::class, '09001', ['postal_routing']],
        'PY\CodigoPostal' => [Stdnum\PY\CodigoPostal::class, '001518', ['postal_routing']],
        'RS\Pak' => [Stdnum\RS\Pak::class, '456769', ['postal_routing']],
        'SI\PostnaStevilka' => [Stdnum\SI\PostnaStevilka::class, '4000', ['postal_routing']],
        'TH\Postcode' => [Stdnum\TH\Postcode::class, '10110', ['postal_routing']],
        'TN\CodePostal' => [Stdnum\TN\CodePostal::class, '1002', ['postal_routing']],
        'UA\Postcode' => [Stdnum\UA\Postcode::class, '01055', ['postal_routing']],
        'UY\CodigoPostal' => [Stdnum\UY\CodigoPostal::class, '15600', ['postal_routing']],
        'UZ\Postcode' => [Stdnum\UZ\Postcode::class, '100123', ['postal_routing']],
        'VE\ZonaPostal' => [Stdnum\VE\ZonaPostal::class, '1010', ['postal_routing']],
        'VN\PostalCode' => [Stdnum\VN\PostalCode::class, '11517', ['postal_routing']],
        'AR\Cpa' => [Stdnum\AR\Cpa::class, 'C1000WAE', ['postal_routing']],
        'BG\Postcode' => [Stdnum\BG\Postcode::class, '4000', ['postal_routing']],
        'CL\CodigoPostal' => [Stdnum\CL\CodigoPostal::class, '8720019', ['postal_routing']],
        'CN\PostalCode' => [Stdnum\CN\PostalCode::class, '010098', ['postal_routing']],
        'CO\CodigoPostal' => [Stdnum\CO\CodigoPostal::class, '050001', ['postal_routing']],
        'DK\Postnummer' => [Stdnum\DK\Postnummer::class, '0800', ['postal_routing']],
        'FI\Postinumero' => [Stdnum\FI\Postinumero::class, '00550', ['postal_routing']],
        'GR\Tk' => [Stdnum\GR\Tk::class, '15124', ['postal_routing']],
        'HR\PostanskiBroj' => [Stdnum\HR\PostanskiBroj::class, '10000', ['postal_routing']],
        'HU\Iranyitoszam' => [Stdnum\HU\Iranyitoszam::class, '1037', ['postal_routing']],
        'ID\KodePos' => [Stdnum\ID\KodePos::class, '40198', ['postal_routing']],
        'IE\Eircode' => [Stdnum\IE\Eircode::class, 'A65F4E2', ['postal_routing']],
        'IL\Mikud' => [Stdnum\IL\Mikud::class, '7178437', ['postal_routing']],
        'KR\PostalCode' => [Stdnum\KR\PostalCode::class, '06043', ['postal_routing']],
        'MX\CodigoPostal' => [Stdnum\MX\CodigoPostal::class, '02860', ['postal_routing']],
        'MY\Poskod' => [Stdnum\MY\Poskod::class, '01000', ['postal_routing']],
        'NO\Postnummer' => [Stdnum\NO\Postnummer::class, '0025', ['postal_routing']],
        'NZ\Postcode' => [Stdnum\NZ\Postcode::class, '6011', ['postal_routing']],
        'PE\Cpn' => [Stdnum\PE\Cpn::class, '01001', ['postal_routing']],
        'PH\ZipCode' => [Stdnum\PH\ZipCode::class, '1008', ['postal_routing']],
        'SA\PostalCode' => [Stdnum\SA\PostalCode::class, '12643', ['postal_routing']],
        'SG\PostalCode' => [Stdnum\SG\PostalCode::class, '408600', ['postal_routing']],
        'SK\Psc' => [Stdnum\SK\Psc::class, '05806', ['postal_routing']],
        'TR\PostaKodu' => [Stdnum\TR\PostaKodu::class, '06101', ['postal_routing']],
        'TW\ZipCode' => [Stdnum\TW\ZipCode::class, '106409', ['postal_routing']],
        'ZA\Postcode' => [Stdnum\ZA\Postcode::class, '0083', ['postal_routing']],
        'AT\Postleitzahl' => [Stdnum\AT\Postleitzahl::class, '1011', ['postal_routing']],
        'AU\Postcode' => [Stdnum\AU\Postcode::class, '0800', ['postal_routing']],
        'BE\Postcode' => [Stdnum\BE\Postcode::class, '0612', ['postal_routing']],
        'BR\Cep' => [Stdnum\BR\Cep::class, '85070200', ['postal_routing']],
        'CA\PostalCode' => [Stdnum\CA\PostalCode::class, 'K1A0T6', ['postal_routing']],
        'CH\Plz' => [Stdnum\CH\Plz::class, '2544', ['postal_routing']],
        'CZ\Psc' => [Stdnum\CZ\Psc::class, '10000', ['postal_routing']],
        'DE\Postleitzahl' => [Stdnum\DE\Postleitzahl::class, '01234', ['postal_routing']],
        'ES\PostalCode' => [Stdnum\ES\PostalCode::class, '09692', ['postal_routing']],
        'FR\CodePostal' => [Stdnum\FR\CodePostal::class, '01000', ['postal_routing']],
        'GB\Postcode' => [Stdnum\GB\Postcode::class, 'W1P1BB', ['postal_routing']],
        'IN\Pin' => [Stdnum\IN\Pin::class, '110003', ['postal_routing']],
        'IT\Cap' => [Stdnum\IT\Cap::class, '00122', ['postal_routing']],
        'JP\Postcode' => [Stdnum\JP\Postcode::class, '1120001', ['postal_routing']],
        'NL\Postcode' => [Stdnum\NL\Postcode::class, '6832AM', ['postal_routing']],
        'PL\Pna' => [Stdnum\PL\Pna::class, '00950', ['postal_routing']],
        'PT\CodigoPostal' => [Stdnum\PT\CodigoPostal::class, '2725079', ['postal_routing']],
        'RO\CodPostal' => [Stdnum\RO\CodPostal::class, '060274', ['postal_routing']],
        'SE\Postnummer' => [Stdnum\SE\Postnummer::class, '11181', ['postal_routing']],
        'US\ZipCode' => [Stdnum\US\ZipCode::class, '090015275', ['postal_routing']],
        'DM\Passport' => [Stdnum\DM\Passport::class, 'R0000042', ['document', 'person']],
        'PY\Passport' => [Stdnum\PY\Passport::class, 'A014682', ['document', 'person']],
        'EC\Passport' => [Stdnum\EC\Passport::class, 'B1463001', ['document', 'person']],
        'LA\Passport' => [Stdnum\LA\Passport::class, 'P0000042', ['document', 'person']],
        'GD\Tin' => [Stdnum\GD\Tin::class, '000042', ['company', 'person', 'tax']],
        'AF\Tin' => [Stdnum\AF\Tin::class, '0000000042', ['company', 'person', 'tax']],
        'AM\Tin' => [Stdnum\AM\Tin::class, '00000042', ['company', 'person', 'tax']],
        'JM\Trn' => [Stdnum\JM\Trn::class, '000000042', ['company', 'person', 'tax']],
        'SC\Tin' => [Stdnum\SC\Tin::class, '000000042', ['company', 'person', 'tax']],
        'TT\Bir' => [Stdnum\TT\Bir::class, '0000000042', ['company', 'person', 'tax']],
        'AZ\Fin' => [Stdnum\AZ\Fin::class, '0AZ7K2Q', ['person']],
        'DE\Personalausweis' => [Stdnum\DE\Personalausweis::class, 'L7C4MN2RX', ['document']],
        'AO\Bi' => [Stdnum\AO\Bi::class, '000000042AB017', ['document', 'person', 'tax']],
        'MZ\Bi' => [Stdnum\MZ\Bi::class, '010100000042A', ['person']],
        'TW\TaxCode' => [Stdnum\TW\TaxCode::class, '20000229QX', ['person', 'tax']],
        'AO\Nif' => [Stdnum\AO\Nif::class, '5000000427', ['company', 'person', 'tax']],
        'BA\Vat' => [Stdnum\BA\Vat::class, '100000000017', ['tax', 'vat']],
        'BH\Vat' => [Stdnum\BH\Vat::class, '200000000710003', ['tax', 'vat']],
        'BO\Ci' => [Stdnum\BO\Ci::class, '0000042-1B', ['person']],
        'GT\Cui' => [Stdnum\GT\Cui::class, '0000042000099', ['person', 'tax']],
        'PE\Ce' => [Stdnum\PE\Ce::class, '000000042', ['document']],
        'PY\Cedula' => [Stdnum\PY\Cedula::class, '000042B', ['person']],
        'RS\Jmbg' => [Stdnum\RS\Jmbg::class, '2902000704998', ['person', 'tax']],
        'TZ\Nin' => [Stdnum\TZ\Nin::class, '00000000000000004217', ['person']],
        'UY\Nie' => [Stdnum\UY\Nie::class, '900000427', ['person', 'tax']],
        'BA\Jib' => [Stdnum\BA\Jib::class, '4200000000017', ['company', 'person', 'tax']],
        'BA\Jmbg' => [Stdnum\BA\Jmbg::class, '2902000014998', ['person', 'tax']],
        'CA\BcPst' => [Stdnum\CA\BcPst::class, 'PST12345678', ['tax']],
        'CA\Qst' => [Stdnum\CA\Qst::class, '1234567890TQ0001', ['tax', 'vat']],
        'EU\Banknote' => [Stdnum\EU\Banknote::class, 'VA0750485684', ['object']],
        'FI\AssociationId' => [Stdnum\FI\AssociationId::class, '123456', ['company']],
        'GE\Nid' => [Stdnum\GE\Nid::class, '01001000042', ['person', 'tax']],
        'Global\Bitcoin' => [Stdnum\Global\Bitcoin::class, 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4', ['object']],
        'NP\Nid' => [Stdnum\NP\Nid::class, '0000042007', ['person']],
        'ZA\Vat' => [Stdnum\ZA\Vat::class, '4291163592', ['tax', 'vat']],
        'BE\Eid' => [Stdnum\BE\Eid::class, '595000004260', ['document']],
        'CA\BcPhn' => [Stdnum\CA\BcPhn::class, '9698658215', ['person']],
        'ES\Cae' => [Stdnum\ES\Cae::class, 'ES00001C1007Q', ['tax']],
        'EU\EcNumber' => [Stdnum\EU\EcNumber::class, '200-001-8', ['object']],
        'EU\Oss' => [Stdnum\EU\Oss::class, 'IM0400000173', ['tax', 'vat']],
        'EU\Oss intermediary' => [Stdnum\EU\Oss::class, 'IN0400000173', ['tax']],
        'FI\Veronumero' => [Stdnum\FI\Veronumero::class, '000000000017', ['person', 'tax']],
        'Global\Grid' => [Stdnum\Global\Grid::class, 'A12425GABC1234002M', ['object']],
        'NL\Brin' => [Stdnum\NL\Brin::class, '06SS', ['public_identity']],
        'SN\Ninea' => [Stdnum\SN\Ninea::class, '000000007', ['company', 'tax']],
        'GN\Nifp' => [Stdnum\GN\Nifp::class, '000000422', ['company', 'person', 'tax']],
        'TN\Mf' => [Stdnum\TN\Mf::class, '0000042JAE042', ['company', 'person', 'tax']],
        'CR\Dimex' => [Stdnum\CR\Dimex::class, '10000000007', ['person', 'tax']],
        'LI\Peid' => [Stdnum\LI\Peid::class, '000000000017', ['company', 'person', 'tax']],
        'CU\Ni' => [Stdnum\CU\Ni::class, '00133190001', ['person', 'tax']],
        'SM\Coe' => [Stdnum\SM\Coe::class, 'SM00042', ['company', 'person', 'tax']],
        'GB\Upn' => [Stdnum\GB\Upn::class, 'H801200001001', ['person']],
        'Global\Meid' => [Stdnum\Global\Meid::class, 'AF0123450ABCDE', ['object']],
        'Global\Isil' => [Stdnum\Global\Isil::class, 'FI-Qx07', ['public_identity']],
        'AZ\Voen' => [Stdnum\AZ\Voen::class, '0000000421', ['company', 'person', 'tax']],
        'TH\Moa' => [Stdnum\TH\Moa::class, '0104569000018', ['company']],
        'PE\Cui' => [Stdnum\PE\Cui::class, '00000017', ['person']],
        'NL\Onderwijsnummer' => [Stdnum\NL\Onderwijsnummer::class, '000000031', ['person']],
        'SV\Nit' => [Stdnum\SV\Nit::class, '00003112999991', ['company', 'person', 'tax']],
        'MK\Edb' => [Stdnum\MK\Edb::class, '0000000000042', ['company', 'person', 'tax']],
        'MZ\Nuit' => [Stdnum\MZ\Nuit::class, '000000042', ['company', 'person', 'tax']],
        'AD\Nrt' => [Stdnum\AD\Nrt::class, 'F099999G', ['company', 'person', 'tax', 'vat']],
        'MU\Nid' => [Stdnum\MU\Nid::class, 'Q290200000000Z', ['person']],
        'FO\Vn' => [Stdnum\FO\Vn::class, '000042', ['company', 'person', 'tax', 'vat']],
        'AT\Firmenbuchnummer' => [Stdnum\AT\Firmenbuchnummer::class, '17a', ['company', 'person']],
        'IL\Hp' => [Stdnum\IL\Hp::class, '510000003', ['company', 'tax']],
        'EG\Tn' => [Stdnum\EG\Tn::class, '123456789', ['company', 'person', 'tax', 'vat']],
        'IT\Aic' => [Stdnum\IT\Aic::class, '051436018', ['product']],
        'EC\Ci' => [Stdnum\EC\Ci::class, '3000000001', ['person']],
        'CR\Cpf' => [Stdnum\CR\Cpf::class, '900010002', ['person', 'tax']],
        'BG\Pnf' => [Stdnum\BG\Pnf::class, '0000000019', ['person', 'tax']],
        'IS\Vsk' => [Stdnum\IS\Vsk::class, '00017', ['company', 'person', 'tax', 'vat']],
        'ME\Pib' => [Stdnum\ME\Pib::class, '00000007', ['company', 'person', 'tax']],
        'DZ\Nif' => [Stdnum\DZ\Nif::class, '000000000000123', ['company', 'person', 'tax']],
        'GT\Nit' => [Stdnum\GT\Nit::class, '0012K', ['company', 'person', 'tax']],
        'DO\Rnc' => [Stdnum\DO\Rnc::class, '130999991', ['company', 'person', 'tax']],
        'PL\Krs' => [Stdnum\PL\Krs::class, '0000000001', ['company']],
        'DE\WIdNr' => [Stdnum\DE\WIdNr::class, 'DE12345678900001', ['tax']],
        'NL\Rsin' => [Stdnum\NL\Rsin::class, '001212126', ['company']],
        'TR\Mersis' => [Stdnum\TR\Mersis::class, '0123456789000007', ['company']],
        'IE\CroCompanyNumber' => [Stdnum\IE\CroCompanyNumber::class, '0000049', ['company']],
        'US\Cage' => [Stdnum\US\Cage::class, '0Q9Z0', ['company', 'person']],
        'NG\Rc' => [Stdnum\NG\Rc::class, '0000049', ['company']],
        'ZA\EnterpriseRegistrationNumber' => [Stdnum\ZA\EnterpriseRegistrationNumber::class, '200500001907', ['company']],
        'Global\SepaCreditorIdentifier' => [Stdnum\Global\SepaCreditorIdentifier::class, 'DE98X0Y09999999999', ['bank']],
        'Global\Eid' => [Stdnum\Global\Eid::class, '89049032123451234512345678901235', ['object']],
        'US\Uei' => [Stdnum\US\Uei::class, 'N9JAWEY8SJD5', ['company', 'person']],
        'IN\Udyam' => [Stdnum\IN\Udyam::class, 'UDYAMZZ010000042', ['company']],
        'IN\Llpin' => [Stdnum\IN\Llpin::class, 'ZZX0004', ['company']],
        'MA\Ice' => [Stdnum\MA\Ice::class, '000000001000001', ['company', 'person']],
        'EC\Ruc' => [Stdnum\EC\Ruc::class, '0090000000001', ['company', 'person', 'tax']],
        'UY\Rut' => [Stdnum\UY\Rut::class, '010000000010', ['company', 'person', 'tax']],
        'GH\OrganisationalTin' => [Stdnum\GH\OrganisationalTin::class, 'V0200000000', ['company', 'tax']],
        'CZ\BankAccount' => [Stdnum\CZ\BankAccount::class, '00001900001234570710', ['bank']],
        'ES\Ccc' => [Stdnum\ES\Ccc::class, '00120345030000067890', ['bank']],
        'AU\Bsb' => [Stdnum\AU\Bsb::class, '012345', ['bank']],
        'IN\Din' => [Stdnum\IN\Din::class, '00000000', ['person']],
        'US\Ptin' => [Stdnum\US\Ptin::class, 'P12345678', ['person', 'tax']],
        'ES\ReferenciaCatastral' => [Stdnum\ES\ReferenciaCatastral::class, '0000000AB0000Z0000WX', ['object']],
        'Global\Eui48' => [Stdnum\Global\Eui48::class, '00005E0053FF', ['object']],
        'AE\EmiratesId' => [Stdnum\AE\EmiratesId::class, '784000000000000', ['person']],
        'SA\NationalId' => [Stdnum\SA\NationalId::class, '1000000000', ['person']],
        'EG\NationalId' => [Stdnum\EG\NationalId::class, '00000000000000', ['person']],
        'SG\Nric' => [Stdnum\SG\Nric::class, 'S0000000Q', ['person', 'tax']],
        'SG\Fin' => [Stdnum\SG\Fin::class, 'F0000000Q', ['person', 'tax']],
        'BR\Nis' => [Stdnum\BR\Nis::class, '00123456789', ['person']],
        'IN\Tan' => [Stdnum\IN\Tan::class, 'MUMN12345A', ['tax']],
        'Global\Vin' => [Stdnum\Global\Vin::class, '1CPH423GA4G102745', ['object']],
        'Global\Iccid' => [Stdnum\Global\Iccid::class, '8947010008', ['object']],
        'Global\CasRn' => [Stdnum\Global\CasRn::class, '10004', ['object']],
        'JP\IndividualNumber' => [Stdnum\JP\IndividualNumber::class, '123456789018', ['person', 'tax']],
        'NG\Nin' => [Stdnum\NG\Nin::class, '00000000001', ['person']],
        'BD\Nid' => [Stdnum\BD\Nid::class, '0123405678901', ['person']],
        'TH\Pin' => [Stdnum\TH\Pin::class, '1100101245299', ['person', 'tax']],
        'VN\Mst' => [Stdnum\VN\Mst::class, '0100047516', ['company', 'person', 'tax']],
        'PE\Ruc' => [Stdnum\PE\Ruc::class, '20100066603', ['company', 'person', 'tax']],
        'PK\Ntn' => [Stdnum\PK\Ntn::class, '0123456', ['company', 'person', 'tax']],
        'CO\Nit' => [Stdnum\CO\Nit::class, '860324218', ['company', 'person', 'tax']],
        'RU\Ogrn' => [Stdnum\RU\Ogrn::class, '1037700000030', ['company']],
        'AR\Cuit' => [Stdnum\AR\Cuit::class, '30160000011', ['tax']],
        'TW\Ubn' => [Stdnum\TW\Ubn::class, '04595252', ['company', 'tax']],
        'AM\Passport' => [Stdnum\AM\Passport::class, 'AA0200001', ['document', 'person']],
        'CL\Passport' => [Stdnum\CL\Passport::class, 'P00123456', ['document', 'person']],
        'IR\Passport' => [Stdnum\IR\Passport::class, 'S00123456', ['document', 'person']],
        'PE\Passport' => [Stdnum\PE\Passport::class, '000123456', ['document', 'person']],
        'IN\Aadhaar' => [Stdnum\IN\Aadhaar::class, '999941057058', ['person']],
        'ID\Nik' => [Stdnum\ID\Nik::class, '3276055708900001', ['person', 'tax']],
        'MX\Curp' => [Stdnum\MX\Curp::class, 'AAPR630321HDFLRC09', ['person']],
        'PK\Cnic' => [Stdnum\PK\Cnic::class, '1234512345670', ['person', 'tax']],
        'CN\Uscc' => [Stdnum\CN\Uscc::class, '91350100M000100Y43', ['company', 'tax']],
        'SG\Uen' => [Stdnum\SG\Uen::class, 'T09LL0001B', ['company', 'tax']],
        'KR\Brn' => [Stdnum\KR\Brn::class, '1018100016', ['company', 'person', 'tax']],
        'TR\Vkn' => [Stdnum\TR\Vkn::class, '1230005284', ['company', 'person', 'tax']],
        'QA\Passport' => [Stdnum\QA\Passport::class, '00012345', ['document', 'person']],
        'IN\Passport' => [Stdnum\IN\Passport::class, 'A0000001', ['document', 'person']],
        'CN\Passport' => [Stdnum\CN\Passport::class, 'EA0000000', ['document', 'person']],
        'MX\Passport' => [Stdnum\MX\Passport::class, 'G00000001', ['document', 'person']],
        'KR\Passport' => [Stdnum\KR\Passport::class, 'M000A0000', ['document', 'person']],
        'AR\Passport' => [Stdnum\AR\Passport::class, 'AAL000001', ['document', 'person']],
        'NZ\Passport' => [Stdnum\NZ\Passport::class, 'EA001234', ['document', 'person']],
        'SG\Passport' => [Stdnum\SG\Passport::class, 'E0012345A', ['document', 'person']],
        'TW\Passport' => [Stdnum\TW\Passport::class, '300123456', ['document', 'person']],
        'VN\Passport' => [Stdnum\VN\Passport::class, 'P00000001', ['document', 'person']],
        'CO\Passport' => [Stdnum\CO\Passport::class, 'AV000001', ['document', 'person']],
        'MY\Passport' => [Stdnum\MY\Passport::class, 'A00000001', ['document', 'person']],
        'TH\Passport' => [Stdnum\TH\Passport::class, 'AA0000001', ['document', 'person']],
        'ZA\Passport' => [Stdnum\ZA\Passport::class, 'A00123456', ['document', 'person']],
        'NG\Passport' => [Stdnum\NG\Passport::class, 'A00000001', ['document', 'person']],
        'PH\Passport' => [Stdnum\PH\Passport::class, 'P0000001A', ['document', 'person']],
        'PK\Passport' => [Stdnum\PK\Passport::class, 'AB0000001', ['document', 'person']],
        'AZ\Passport' => [Stdnum\AZ\Passport::class, 'C00000001', ['document', 'person']],
        'KZ\Passport' => [Stdnum\KZ\Passport::class, 'N00000001', ['document', 'person']],
        'UZ\Passport' => [Stdnum\UZ\Passport::class, 'AA0000001', ['document', 'person']],
        'BY\Passport' => [Stdnum\BY\Passport::class, 'AA0000001', ['document', 'person']],
        'RU\Passport' => [Stdnum\RU\Passport::class, '621234567', ['document', 'person']],
        'TR\Passport' => [Stdnum\TR\Passport::class, 'U00123456', ['document', 'person']],
        'GE\Passport' => [Stdnum\GE\Passport::class, '25AA12345', ['document', 'person']],
        'AD\Passport' => [Stdnum\AD\Passport::class, 'PP0000001', ['document', 'person']],
        'SM\Passport' => [Stdnum\SM\Passport::class, 'O100001', ['document', 'person']],
        'LI\Passport' => [Stdnum\LI\Passport::class, 'R00536', ['document', 'person']],
        'AL\Passport' => [Stdnum\AL\Passport::class, 'XB0003311', ['document', 'person']],
        'BA\Passport' => [Stdnum\BA\Passport::class, 'W0012345', ['document', 'person']],
        'ME\Passport' => [Stdnum\ME\Passport::class, 'A00123456', ['document', 'person']],
        'MD\Passport' => [Stdnum\MD\Passport::class, 'BP0000000', ['document', 'person']],
        'UA\Passport' => [Stdnum\UA\Passport::class, 'GR000000', ['document', 'person']],
        'RS\Passport' => [Stdnum\RS\Passport::class, '000123456', ['document', 'person']],
        'NO\Passport' => [Stdnum\NO\Passport::class, 'CCC002251', ['document', 'person']],
        'CH\Passport' => [Stdnum\CH\Passport::class, 'X0000001', ['document', 'person']],
        'LV\Passport' => [Stdnum\LV\Passport::class, 'LV0000000', ['document', 'person']],
        'BG\Passport' => [Stdnum\BG\Passport::class, '000123456', ['document', 'person']],
        'HR\Passport' => [Stdnum\HR\Passport::class, '007007007', ['document', 'person']],
        'CZ\Passport' => [Stdnum\CZ\Passport::class, '0012345', ['document', 'person']],
        'SK\Passport' => [Stdnum\SK\Passport::class, 'B0000000', ['document', 'person']],
        'GR\Passport' => [Stdnum\GR\Passport::class, 'AA0000000', ['document', 'person']],
        'AT\Passport' => [Stdnum\AT\Passport::class, 'AP0000000', ['document', 'person']],
        'HU\Passport' => [Stdnum\HU\Passport::class, 'AA0000000', ['document', 'person']],
        'LU\Passport' => [Stdnum\LU\Passport::class, '0000000', ['document', 'person']],
        'SI\Passport' => [Stdnum\SI\Passport::class, 'PL0000000', ['document', 'person']],
        'DK\Passport' => [Stdnum\DK\Passport::class, '000123456', ['document', 'person']],
        'EE\Passport' => [Stdnum\EE\Passport::class, 'KG0000000', ['document', 'person']],
        'SE\Passport' => [Stdnum\SE\Passport::class, 'XA0000001', ['document', 'person']],
        'BR\Cpf' => [Stdnum\BR\Cpf::class, '00000000191', ['person', 'tax']],
        'IN\Pan' => [Stdnum\IN\Pan::class, 'AAAPA0001A', ['company', 'person', 'tax']],
        'IN\Gstin' => [Stdnum\IN\Gstin::class, '22AAAAA0000A1Z5', ['company', 'person', 'tax', 'vat']],
        'MX\Rfc' => [Stdnum\MX\Rfc::class, 'XAXX010101000', ['company', 'person', 'tax']],
        'BR\Cnpj numeric' => [Stdnum\BR\Cnpj::class, '00000000000191', ['company', 'person', 'tax']],
        'BR\Cnpj alphanumeric' => [Stdnum\BR\Cnpj::class, '12ABC34501DE35', ['company', 'person', 'tax']],
        // Synthetic OGM remainder97 and SIX AnnexA example1; payment-reference purpose.
        'BE\OgmVcs' => [Stdnum\BE\OgmVcs::class, '000000000097', ['bank']],
        'CZ\Ico' => [Stdnum\CZ\Ico::class, '00000001', ['company']],
        'EE\Registrikood' => [Stdnum\EE\Registrikood::class, '00000000', ['company']],
        'SI\Maticna' => [Stdnum\SI\Maticna::class, '0000019000', ['company']],
        'CH\QrReference' => [Stdnum\CH\QrReference::class, '000008207791225857421286694', ['bank']],
        // BCRA published CBU illustration; bank-account purpose, no holder/assignment claim.
        'AR\Cbu' => [Stdnum\AR\Cbu::class, '0110138202011100377664', ['bank']],
        'AR\Cvu' => [Stdnum\AR\Cvu::class, '0000000000000000000000', ['bank']],
        'EU\Eori' => [Stdnum\EU\Eori::class, 'GB123456789000', ['customs']],
        'Global\Gtin8' => [Stdnum\Global\Gtin8::class, '95200002', ['product']],
        'Global\Gtin12' => [Stdnum\Global\Gtin12::class, '012345000058', ['product']],
        'Global\Gtin13' => [Stdnum\Global\Gtin13::class, '9521101530001', ['product']],
        'Global\Gtin14' => [Stdnum\Global\Gtin14::class, '09521101530001', ['product']],
        'Global\Isbn10' => [Stdnum\Global\Isbn10::class, '000000006X', ['product']],
        'Global\Isbn13' => [Stdnum\Global\Isbn13::class, '9780000000002', ['product']],
        'Global\Isin' => [Stdnum\Global\Isin::class, 'DE0001234565', ['security']],
        'Global\Cfi' => [Stdnum\Global\Cfi::class, 'ESVUFR', ['security']],
        'Global\Cusip' => [Stdnum\Global\Cusip::class, '837649128', ['security']],
        'DE\Wkn' => [Stdnum\DE\Wkn::class, 'PAG911', ['security']],
        'Global\Figi' => [Stdnum\Global\Figi::class, 'BBG000BLNQ16', ['security']],
        'Global\Sedol' => [Stdnum\Global\Sedol::class, 'B1F3M59', ['security']],
        'Global\Ismn' => [Stdnum\Global\Ismn::class, '9790000000001', ['product']],
        'Global\Isni' => [Stdnum\Global\Isni::class, '1422458635730476', ['public_identity']],
        'Global\Mic' => [Stdnum\Global\Mic::class, 'ABCD', ['security']],
        'Global\Orcid' => [Stdnum\Global\Orcid::class, '000000000000001X', ['public_identity']],
        'Global\Isrc' => [Stdnum\Global\Isrc::class, 'USX0A0000000', ['recording']],
        'Global\Iswc' => [Stdnum\Global\Iswc::class, 'T0345246801', ['musical_work']],
        'Global\Issn' => [Stdnum\Global\Issn::class, '0000006X', ['product']],
        'Global\Lei' => [Stdnum\Global\Lei::class, '00000000000000000098', ['company']],
        'Global\Iban' => [Stdnum\Global\Iban::class, 'DE44000000010000000001', ['bank']],
        'Global\Isan' => [Stdnum\Global\Isan::class, '000000003A8D0000Z', ['audiovisual_work']],
        'Global\Visan' => [Stdnum\Global\Visan::class, '000000003A8D0000Z000000006', ['audiovisual_work']],
        'Global\Bic' => [Stdnum\Global\Bic::class, 'ABCDBE22', ['bank']],
        'Global\Doi' => [Stdnum\Global\Doi::class, '10.1000/182', ['object']],
        'Global\Imei' => [Stdnum\Global\Imei::class, '000000000000000', ['object']],
        'Global\Imeisv' => [Stdnum\Global\Imeisv::class, '0000000000000000', ['object']],
        'Global\Iso6346' => [Stdnum\Global\Iso6346::class, 'BICU1234565', ['object']],
        'Global\Imo' => [Stdnum\Global\Imo::class, '7654329', ['object']],
        'Global\PaymentCardPan' => [Stdnum\Global\PaymentCardPan::class, '0000000000000000', ['bank']],
        'Global\RfCreditorReference' => [Stdnum\Global\RfCreditorReference::class, 'RF712348231', ['bank']],
        'US\Rtn' => [Stdnum\US\Rtn::class, '076401251', ['bank']],
        'MX\Clabe' => [Stdnum\MX\Clabe::class, '002180032240946700', ['bank']],
        'Global\Gln' => [Stdnum\Global\Gln::class, '0123456789012', ['object']],
        'Global\Sscc' => [Stdnum\Global\Sscc::class, '012345678901234560', ['object']],
        'GB\Vat' => [Stdnum\GB\Vat::class, 'GB234567847', ['vat']],
        'CA\GstHst' => [Stdnum\CA\GstHst::class, '012345678RT0001', ['tax', 'vat']],
        'CA\BusinessNumber' => [Stdnum\CA\BusinessNumber::class, '012345678', ['tax']],
        'CA\Itn' => [Stdnum\CA\Itn::class, '080000000', ['person', 'tax']],
        'CA\Ttn' => [Stdnum\CA\Ttn::class, '010000000', ['person', 'tax']],
        'CA\Sin' => [Stdnum\CA\Sin::class, '000000018', ['person', 'tax']],
        'CA\TrustAccountNumber' => [Stdnum\CA\TrustAccountNumber::class, 'T12345678', ['tax']],
        'AU\Abn' => [Stdnum\AU\Abn::class, '18123456789', ['company','person','tax']],
        'AU\Acn' => [Stdnum\AU\Acn::class, '123456780', ['company']],
        'AU\Arbn' => [Stdnum\AU\Arbn::class, '010000003', ['company']],
        'AU\Tfn' => [Stdnum\AU\Tfn::class, '000000019', ['company', 'person', 'tax']],
        'NO\Vat' => [Stdnum\NO\Vat::class, '123456785MVA', ['vat']],
        'NO\Fodselsnummer' => [Stdnum\NO\Fodselsnummer::class, '01010000110', ['person', 'tax']],
        'NO\DNummer' => [Stdnum\NO\DNummer::class, '41010000023', ['person', 'tax']],
        'NO\Organisasjonsnummer' => [Stdnum\NO\Organisasjonsnummer::class, '100000008', ['company']],
        'US\Ssn' => [Stdnum\US\Ssn::class, '001010001', ['person','tax']],
        'US\Ein' => [Stdnum\US\Ein::class, '001000001', ['company','person','tax']],
        // Passport purposes describe the document type, not any particular holder.
        'CA\Passport' => [Stdnum\CA\Passport::class, 'A000000BC', ['document', 'person']],
        'DE\Passport' => [Stdnum\DE\Passport::class, 'C01X0006H', ['document', 'person']],
        'AU\Passport' => [Stdnum\AU\Passport::class, 'PA1234567', ['document', 'person']],
        'US\Passport' => [Stdnum\US\Passport::class, 'E00007734', ['document', 'person']],
        'GB\Passport' => [Stdnum\GB\Passport::class, '000123456', ['document', 'person']],
        'RO\Passport' => [Stdnum\RO\Passport::class, '050000028', ['document', 'person']],
        'BR\Passport' => [Stdnum\BR\Passport::class, 'AA000000', ['document', 'person']],
        'JP\Passport' => [Stdnum\JP\Passport::class, 'AA0000000', ['document', 'person']],
        'FR\Passport' => [Stdnum\FR\Passport::class, '00AB00000', ['document', 'person']],
        'IT\Passport' => [Stdnum\IT\Passport::class, 'YA0000000', ['document', 'person']],
        'NL\Passport' => [Stdnum\NL\Passport::class, 'NA0000000', ['document', 'person']],
        'IE\Passport' => [Stdnum\IE\Passport::class, 'PA0000000', ['document', 'person']],
        'PL\Passport' => [Stdnum\PL\Passport::class, 'AA0000000', ['document', 'person']],
        'ES\Passport' => [Stdnum\ES\Passport::class, 'AAA000000', ['document', 'person']],
        'FI\Passport' => [Stdnum\FI\Passport::class, 'AA0000000', ['document', 'person']],
        'LT\Passport' => [Stdnum\LT\Passport::class, '00123456', ['document', 'person']],
        'CY\Passport' => [Stdnum\CY\Passport::class, 'L00000000', ['document', 'person']],
        'PT\Passport' => [Stdnum\PT\Passport::class, 'AA000000', ['document', 'person']],
        'BE\Passport' => [Stdnum\BE\Passport::class, 'AA000000', ['document', 'person']],
        'GB\CompanyNumber' => [Stdnum\GB\CompanyNumber::class, '00007312', ['company']],
        'GB\Nino' => [Stdnum\GB\Nino::class, 'AB123456A', ['person','tax']],
        // HMRC technical illustration; no holder category can be inferred.
        'GB\Utr' => [Stdnum\GB\Utr::class, '2234567890', ['tax']],
        'US\Itin' => [Stdnum\US\Itin::class, '900500000', ['person','tax']],
        'CH\Ahv' => [Stdnum\CH\Ahv::class, '7560000000002', ['person']],
        'CH\Uid' => [Stdnum\CH\Uid::class, 'CHE123456788', ['company']],
        'CH\Vat' => [Stdnum\CH\Vat::class, 'CHE123456788MWST', ['vat']],
        'US\Atin' => [Stdnum\US\Atin::class, '900930000', ['person','tax']],
        'AT\Vat' => [Stdnum\AT\Vat::class, 'U12345675', ['company', 'vat']],
        'AT\Vnr' => [Stdnum\AT\Vnr::class, '7241010180', ['person']],
        'BE\Bis' => [Stdnum\BE\Bis::class, '85473003317', ['person']],
        'BE\Rrn' => [Stdnum\BE\Rrn::class, '85073051927', ['person', 'tax']],
        'BE\Vat' => [Stdnum\BE\Vat::class, '0700000005', ['company', 'vat']],
        'BG\Egn' => [Stdnum\BG\Egn::class, '8032050938', ['person', 'tax']],
        // ППЗДДС ДР § 1 т. 1 в), т. 4 and § 37 of its 2023 amendment: natural persons
        // registered under the ЗДДС hold a BG VAT number. No branch is entity-only (a
        // sole trader's or a BULSTAT-registered individual's number is BG + ЕИК), so
        // every value reports Person.
        'BG\Vat nine-digit ЕИК form' => [Stdnum\BG\Vat::class, '700000007', ['person', 'vat']],
        'BG\Vat ten-digit ЛНЧ form' => [Stdnum\BG\Vat::class, '5000000005', ['person', 'vat']],
        'CY\Vat individual range' => [Stdnum\CY\Vat::class, '00112233T', ['person', 'vat']],
        'CY\Vat entity range' => [Stdnum\CY\Vat::class, '18260022B', ['vat']],
        'CZ\Rc' => [Stdnum\CZ\Rc::class, '7103194175', ['person', 'tax']],
        // § 130 odst. 3 daňového řádu: the IČO is a legal person's general identifier;
        // the leading-6 VČP is issued to individuals without a birth number and to
        // legal entities without an IČO (OECD Czechia TIN sheet, § II).
        'CZ\Vat IČO' => [Stdnum\CZ\Vat::class, '81716753', ['company', 'tax', 'vat']],
        'CZ\Vat leading-6' => [Stdnum\CZ\Vat::class, '612402963', ['company', 'person', 'tax', 'vat']],
        'CZ\Vat rodné číslo' => [Stdnum\CZ\Vat::class, '7103194175', ['person', 'tax', 'vat']],
        'DE\IdNr' => [Stdnum\DE\IdNr::class, '11234567890', ['person', 'tax']],
        'DE\Vat' => [Stdnum\DE\Vat::class, '135792460', ['company', 'vat']],
        'DK\Cpr' => [Stdnum\DK\Cpr::class, '2110620578', ['person', 'tax']],
        // Den juridiske vejledning 2026-2, A.B.1.2.8.6.6.2.3.3.3: for a Danish entity the
        // VAT number equals the CVR/SE number, which is its tax registration number.
        'DK\Vat' => [Stdnum\DK\Vat::class, '31000009', ['tax', 'vat']],
        'EE\Isikukood' => [Stdnum\EE\Isikukood::class, '36805287350', ['person', 'tax']],
        'EE\Vat' => [Stdnum\EE\Vat::class, '123456780', ['vat']],
        'ES\Dni' => [Stdnum\ES\Dni::class, '12345678Z', ['person', 'tax']],
        'ES\Vat DNI' => [Stdnum\ES\Vat::class, '53668586H', ['person', 'tax', 'vat']],
        'ES\Vat K/L/M' => [Stdnum\ES\Vat::class, 'K0000000T', ['person', 'tax', 'vat']],
        'ES\Vat NIE' => [Stdnum\ES\Vat::class, 'X1234567L', ['person', 'tax', 'vat']],
        // RD 1065/2007 art. 22 / Orden EHA/451/2008 art. 2: the NIF of personas
        // jurídicas y entidades sin personalidad jurídica.
        'ES\Vat entity' => [Stdnum\ES\Vat::class, 'B60637865', ['company', 'tax', 'vat']],
        'EU\Vat IT delegate' => [Stdnum\EU\Vat::class, 'IT70000000011', ['vat']],
        'EU\Vat DE delegate' => [Stdnum\EU\Vat::class, 'DE135792460', ['company', 'vat']],
        'EU\Vat EL delegate' => [Stdnum\EU\Vat::class, 'EL123456783', ['company', 'person', 'tax', 'vat']],
        'FI\Hetu' => [Stdnum\FI\Hetu::class, '131052-308T', ['person', 'tax']],
        'FI\Ytunnus' => [Stdnum\FI\Ytunnus::class, '00000000', ['company']],
        'FI\Vat' => [Stdnum\FI\Vat::class, '30000001', ['company', 'vat']],
        'FR\Siren' => [Stdnum\FR\Siren::class, '001234566', ['company']],
        'FR\Siret' => [Stdnum\FR\Siret::class, '00123456600014', ['company']],
        'FR\Nir' => [Stdnum\FR\Nir::class, '295109912608918', ['person']],
        'FR\Vat' => [Stdnum\FR\Vat::class, '73700000003', ['company', 'vat']],
        'GR\Amka' => [Stdnum\GR\Amka::class, '01013021512', ['person']],
        'GR\Vat' => [Stdnum\GR\Vat::class, '060000009', ['company', 'person', 'tax', 'vat']],
        'HR\Vat' => [Stdnum\HR\Vat::class, '70000000004', ['company', 'person', 'tax', 'vat']],
        'HU\Adoazonosito' => [Stdnum\HU\Adoazonosito::class, '8347566259', ['person', 'tax']],
        // 2017. évi CL. törvény 7. § 2.: the közösségi adószám is an adóazonosító szám.
        'HU\Vat' => [Stdnum\HU\Vat::class, '71000000', ['company', 'tax', 'vat']],
        'IE\Pps' => [Stdnum\IE\Pps::class, '6238994G', ['person', 'tax']],
        // TCA 1997 s. 885(1): an individual's VAT registration number is one of their
        // tax reference numbers. Revenue eBrief 03/13: a ninth letter H marks a
        // non-individual (company, trust, partnership, unincorporated body), so that
        // branch never reports Person.
        'IE\Vat' => [Stdnum\IE\Vat::class, '1234567T', ['person', 'tax', 'vat']],
        'IE\Vat non-individual (ninth letter H)' => [Stdnum\IE\Vat::class, '6238994JH', ['tax', 'vat']],
        'IT\CodiceFiscale' => [Stdnum\IT\CodiceFiscale\CodiceFiscale::class, 'XQZKWY91D08F205J', ['person', 'tax']],
        'IT\PartitaIva' => [Stdnum\IT\PartitaIva\PartitaIva::class, '70000000011', ['vat']],
        'LT\AsmensKodas' => [Stdnum\LT\AsmensKodas::class, '33309240064', ['person', 'tax']],
        'LT\Vat' => [Stdnum\LT\Vat::class, '210000011', ['vat']],
        'LU\LegalMatricule' => [Stdnum\LU\LegalMatricule::class, '20242000014', ['company', 'tax']],
        'LU\Matricule' => [Stdnum\LU\Matricule::class, '1893120105732', ['person', 'tax']],
        'LU\Vat' => [Stdnum\LU\Vat::class, '70000015', ['vat']],
        'LV\PersonasKods' => [Stdnum\LV\PersonasKods::class, '16117512867', ['person', 'tax']],
        // PVN likums art. 56(1): the VAT payers register registers natural persons. The
        // leading-4…9 form is not entity-only (an individual merchant's register code,
        // or a VID code for a person without a personal code), so every value reports
        // Person.
        'LV\Vat legal-entity form' => [Stdnum\LV\Vat::class, '52000000000', ['person', 'vat']],
        'LV\Vat old personal-code form' => [Stdnum\LV\Vat::class, '16117512867', ['person', 'vat']],
        'MT\IdentityCard residence card' => [Stdnum\MT\IdentityCard::class, '0000001A', ['person']],
        'MT\IdentityCard national card' => [Stdnum\MT\IdentityCard::class, '0000002B', ['person', 'tax']],
        'MT\Vat' => [Stdnum\MT\Vat::class, '12345671', ['vat']],
        'NL\Bsn' => [Stdnum\NL\Bsn::class, '111222333', ['person', 'tax']],
        'NL\Vat' => [Stdnum\NL\Vat::class, '000099998B57', ['vat']],
        'PL\Pesel' => [Stdnum\PL\Pesel\Pesel::class, '55030148659', ['person', 'tax']],
        'PL\Regon' => [Stdnum\PL\Regon::class, '000000000', ['company']],
        'PL\Vat' => [Stdnum\PL\Vat::class, '2234567895', ['company', 'person', 'tax', 'vat']],
        'PT\Vat natural person' => [Stdnum\PT\Vat::class, '111111110', ['person', 'tax', 'vat']],
        // Decreto-Lei 14/2013 art. 4.º(2) puts natural persons on 1–4; the rest is
        // entity space (NIPC, AT-assigned entities, undivided estates).
        'PT\Vat entity' => [Stdnum\PT\Vat::class, '500000000', ['company', 'tax', 'vat']],
        'RO\Cnp' => [Stdnum\RO\Cnp\Cnp::class, '1850327414665', ['person', 'tax']],
        'RO\Nif' => [Stdnum\RO\Nif::class, '9000123456789', ['person', 'tax']],
        'RO\Vat' => [Stdnum\RO\Vat::class, '11111110', ['person', 'tax', 'vat']],
        'SE\Orgnr' => [Stdnum\SE\Orgnr::class, '0020000006', ['company']],
        'SE\Personnummer' => [Stdnum\SE\Personnummer::class, '8803208472', ['person', 'tax']],
        'SE\Samordningsnummer' => [Stdnum\SE\Samordningsnummer::class, '7010632391', ['person', 'tax']],
        'SE\Vat' => [Stdnum\SE\Vat::class, '222222222201', ['vat']],
        'SI\Emso' => [Stdnum\SI\Emso::class, '0101006500499', ['person']],
        'SI\Vat' => [Stdnum\SI\Vat::class, '30000009', ['company', 'person', 'tax', 'vat']],
        'SK\Rc' => [Stdnum\SK\Rc::class, '7103194175', ['person', 'tax']],
        'SK\Vat' => [Stdnum\SK\Vat::class, '1122334455', ['company', 'person', 'vat']],
    ];
}

dataset('kind facet cases', kindFacetCases());

it('reports, for each value, the facets its authority issues it for', function (string $class, string $value, array $expected): void {
    expect(kindFacetsOf($class, $value))->toBe($expected);
})->with('kind facet cases');

it('covers every registered type, and every facet-distinct branch of a branch-faceted type', function (): void {
    $cases = kindFacetCases();
    $covered = array_unique(array_map(static fn (array $case): string => $case[0], $cases));
    sort($covered);
    $registered = array_column(Registry::all(), 'class');
    sort($registered);
    expect($covered)->toBe($registered);

    // A branch-faceted type whose rows all carry the same facets would be a no-op
    // refinement: the class-wide set would say the same thing.
    foreach ($registered as $class) {
        if (! is_a($class, BranchFaceted::class, true)) {
            continue;
        }
        $sets = [];
        foreach ($cases as [$caseClass, , $expected]) {
            if ($caseClass === $class) {
                $sets[implode(',', $expected)] = true;
            }
        }
        expect(count($sets))->toBeGreaterThan(1, "{$class} is branch-faceted but every row carries the same facets");
    }
});

it('returns every facet a type declares for at least one valid value', function (): void {
    $returned = [];
    foreach (kindFacetCases() as [$class, $value]) {
        foreach (kindFacetsOf($class, $value) as $facet) {
            $returned[$class][$facet] = true;
        }
    }

    $unreached = [];
    foreach (Registry::all() as $entry) {
        $missing = array_values(array_diff(Registry::kindsOf($entry), array_keys($returned[$entry['class']] ?? [])));
        if ($missing !== []) {
            sort($missing);
            $unreached[$entry['class']] = $missing;
        }
    }

    expect($unreached)->toBe([]);
});

it('declares the existing global facets and explicit GTIN ISBN ISSN and ISMN representations', function (): void {
    Registry::flush();

    expect(array_column(Registry::byKind(Kind::Bank), 'id'))->toBe(['ar.cbu', 'ar.cvu', 'au.bsb', 'be.ogm_vcs', 'ch.qr_reference', 'cz.bank_account', 'es.ccc', 'gb.sort_code', 'global.bic', 'global.iban', 'global.payment_card_pan', 'global.rf_creditor_reference', 'global.sepa_creditor_identifier', 'global.uetr', 'in.ifsc', 'mx.clabe', 'no.kontonummer', 'nz.bank_account', 'us.rtn'])
        ->and(array_column(Registry::byKind(Kind::Security), 'id'))->toBe(['de.wkn', 'global.cfi', 'global.cusip', 'global.figi', 'global.isin', 'global.mic', 'global.sedol', 'global.upi'])
        ->and(array_column(Registry::byKind(Kind::Recording), 'id'))->toBe(['global.isrc'])
        ->and(array_column(Registry::byKind(Kind::Product), 'id'))->toBe(['global.gtin12', 'global.gtin13', 'global.gtin14', 'global.gtin8', 'global.isbn10', 'global.isbn13', 'global.ismn', 'global.issn', 'it.aic']);
});

it('finds the Turkish citizen identity in tax scope while preserving the other candidates and their order', function (): void {
    $candidates = \Stdnum\Stdnum::detect('82345678902', Scope::kind(Kind::Tax))->all();
    expect(array_column($candidates, 'id'))->toBe([
        \Stdnum\DE\IdNr::class,
        \Stdnum\HR\Vat::class,
        \Stdnum\TR\TcKimlik::class,
        \Stdnum\AR\Cuit::class,
        \Stdnum\CO\Nit::class,
        \Stdnum\CR\Dimex::class,
        \Stdnum\CU\Ni::class,
        \Stdnum\DO\Cedula::class,
        \Stdnum\GE\Nid::class,
        \Stdnum\GT\Nit::class,
        \Stdnum\LI\Peid::class,
        \Stdnum\LU\LegalMatricule::class,
    ])->and($candidates[2]->kinds)->toBe([Kind::Person, Kind::Tax]);
});

it('filters Russian INN candidates by their tax and width-specific holder facets', function (): void {
    foreach ([['0123456788', Kind::Company, Kind::Person], ['012345678943', Kind::Person, Kind::Company]] as [$value, $holder, $other]) {
        foreach ([Kind::Tax, $holder, $other] as $requested) {
            $candidates = \Stdnum\Stdnum::detect($value, Scope::kind($requested))->all();
            $matching = array_values(array_filter($candidates, static fn ($candidate): bool => $candidate->id === \Stdnum\RU\Inn::class));
            if ($requested === $other) {
                expect($matching)->toBe([]);

                continue;
            }
            expect($matching)->toHaveCount(1)
                ->and($matching[0]->kinds)->toBe([Kind::Tax, $holder])
                ->and($matching[0]->matchedFacet)->toBe($requested);
        }
    }
});
