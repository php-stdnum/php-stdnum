<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Registry;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('ships an oracle corpus for every registered type, or declares why not', function (): void {
    Registry::flush();

    $present = array_map('basename', (new FixtureCorpusRunner())->corpora(__DIR__.'/fixtures'));

    // Document registered classes for which neither pinned oracle supplies a counterpart.
    $exempt = [
        'Stdnum\RO\CaenRev2' => 'No matching national edition in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent national catalog vectors cover membership.',
        'Stdnum\RO\CaenRev3' => 'No matching national edition in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent national catalog vectors cover membership.',
        'Stdnum\US\Naics2022' => 'No matching national edition in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent national catalog vectors cover membership.',
        'Stdnum\Global\AirWaybill' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (IATA airline air waybill number).',
        'Stdnum\Global\Ror' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (Research Organization Registry identifier).',
        'Stdnum\Global\Uetr' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (Swift Unique End-to-end Transaction Reference).',
        'Stdnum\Global\Upi' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (ISO 4914).',
        'Stdnum\US\Mbi' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (US Medicare Beneficiary Identifier).',
        'Stdnum\Global\Duns' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (D&B D-U-N-S Number).',
        'Stdnum\JP\InvoiceRegistrationNumber' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (Japan qualified invoice issuer registration number).',
        'Stdnum\IN\Ifsc' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (Indian Financial System Code).',
        'Stdnum\GB\SortCode' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (Pay.UK domestic sort code).',
        'Stdnum\SK\Ico' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (Slovak IČO).',
        'Stdnum\OM\Vatin' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Independent authority vectors cover the qualified field (Oman VAT identification number).',
        'Stdnum\Global\Mic' => 'No MIC module in the pinned Python2.2/stdnum-js1.16.0 inventories; source-first RA FAQ/XSD grammar, fictional examples and register specimens in tests/Global/Mic qualify the separate lexical type (Market Identifier Code).',
        'Stdnum\Global\PaymentCardPan' => 'No standalone payment-card PAN module in pinned Python2.2/stdnum-js1.16.0; in.pan is India tax PAN and Luhn helpers are not PAN validators. Independent ISO/provider specimens and constructor controls in tests/Global/PaymentCardPan (Payment card PAN).',
        'Stdnum\EU\Eori' => 'No module in the pinned Python2.2 or stdnum-js1.16.0 inventories; independent official-source grammar and construction fixtures in tests/EU/Eori instead (EORI envelope and qualified UK construction)',
        'Stdnum\LU\LegalMatricule' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Native tests qualify the separate field (Luxembourg legal-entity matricule check series).',
        'Stdnum\RO\Nif' => 'No matching validator in pinned python-stdnum 2.2 or stdnum-js 1.16.0. Native tests qualify the separate field (Romanian individual tax number (NIF) and CNP districts).',
        'Stdnum\RO\CodPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Romanian cod poștal).',
        'Stdnum\DE\Postleitzahl' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (German Postleitzahl).',
        'Stdnum\FR\CodePostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (French code postal).',
        'Stdnum\GB\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (United Kingdom postcode).',
        'Stdnum\US\ZipCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (United States ZIP Code and ZIP+4).',
        'Stdnum\CA\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Canadian postal code).',
        'Stdnum\IT\Cap' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Italian codice di avviamento postale).',
        'Stdnum\PL\Pna' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Polish Pocztowy Numer Adresowy).',
        'Stdnum\BE\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Belgian postcode).',
        'Stdnum\CH\Plz' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Swiss addressing Postleitzahl).',
        'Stdnum\AU\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Australian postcode).',
        'Stdnum\JP\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Japanese postal code).',
        'Stdnum\IN\Pin' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Indian Postal Index Number).',
        'Stdnum\BR\Cep' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Brazilian Código de Endereçamento Postal).',
        'Stdnum\PT\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Portuguese código postal).',
        'Stdnum\CZ\Psc' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Czech poštovní směrovací číslo).',
        'Stdnum\DK\Postnummer' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Danish postnummer).',
        'Stdnum\FI\Postinumero' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Finnish postinumero).',
        'Stdnum\NO\Postnummer' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Norwegian postnummer).',
        'Stdnum\IE\Eircode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Irish Eircode).',
        'Stdnum\NZ\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (New Zealand postcode).',
        'Stdnum\CN\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (China postal code).',
        'Stdnum\KR\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (South Korean postal code).',
        'Stdnum\TW\ZipCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Taiwan postal code).',
        'Stdnum\SG\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Singapore postal code).',
        'Stdnum\MY\Poskod' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Malaysian poskod).',
        'Stdnum\MX\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Mexican código postal).',
        'Stdnum\AD\CodiPostal' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Andorran postal code).',
        'Stdnum\AL\KodiPostar' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Albanian postal code).',
        'Stdnum\AM\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Armenian postcode).',
        'Stdnum\AZ\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Azerbaijani postal index).',
        'Stdnum\BA\PostanskiBroj' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Bosnian and Herzegovinian postcode).',
        'Stdnum\BB\PostalCode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Barbadian postal code).',
        'Stdnum\BH\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Bahraini postcode).',
        'Stdnum\BN\Poskod' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Brunei postcode).',
        'Stdnum\BY\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Belarusian postal index).',
        'Stdnum\CU\CodigoPostal' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Cuban postcode).',
        'Stdnum\GH\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Ghanaian postcode).',
        'Stdnum\IQ\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Iraqi post office postcode).',
        'Stdnum\IR\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Iranian postcode).',
        'Stdnum\JO\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Jordanian postcode).',
        'Stdnum\KG\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Kyrgyz postcode).',
        'Stdnum\KW\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Kuwaiti postcode).',
        'Stdnum\LA\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Lao postcode).',
        'Stdnum\MD\CodPostal' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Moldovan postal code).',
        'Stdnum\ME\PostanskiBroj' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Montenegrin postcode).',
        'Stdnum\MK\PostenskiBroj' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (North Macedonian postcode).',
        'Stdnum\MM\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Myanmar quarter or village tract postcode).',
        'Stdnum\MN\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Mongolian postcode).',
        'Stdnum\MT\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Maltese postcode).',
        'Stdnum\MU\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Mauritian postcode).',
        'Stdnum\NA\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Namibian postcode).',
        'Stdnum\NI\CodigoPostal' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Nicaraguan postal code).',
        'Stdnum\NP\PostalCode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Nepalese postal code).',
        'Stdnum\OM\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Omani postcode).',
        'Stdnum\RU\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Russian postcode).',
        'Stdnum\SN\CodePostal' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Senegalese postal code).',
        'Stdnum\AF\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Afghan postcode).',
        'Stdnum\PS\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Palestinian postcode).',
        'Stdnum\CD\CodePostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Postal code of the Democratic Republic of the Congo).',
        'Stdnum\MW\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Malawian postcode).',
        'Stdnum\MZ\Cep' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Mozambican postal addressing code, 2019 edition).',
        'Stdnum\SD\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Sudanese postcode).',
        'Stdnum\GY\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Guyanese postcode).',
        'Stdnum\HT\CodePostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Haitian postal code).',
        'Stdnum\MV\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Maldivian postcode).',
        'Stdnum\MG\CodePostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Malagasy postal code).',
        'Stdnum\PG\PostalCode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Papua New Guinean postal code).',
        'Stdnum\BT\PostalCode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Bhutanese postal code).',
        'Stdnum\TJ\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Tajik postcode).',
        'Stdnum\TM\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Turkmen postcode).',
        'Stdnum\NE\CodePostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Nigerien postal code).',
        'Stdnum\LR\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Liberian postcode).',
        'Stdnum\LS\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Lesotho postcode).',
        'Stdnum\SZ\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Eswatini postcode).',
        'Stdnum\CV\CodigoPostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Cabo Verde national postal code).',
        'Stdnum\DJ\CodePostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Djibouti postcode).',
        'Stdnum\TL\CodigoPostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Timor-Leste postal code).',
        'Stdnum\BM\PostalCode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Bermuda postal code).',
        'Stdnum\KY\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Cayman Islands postcode).',
        'Stdnum\LC\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Saint Lucia postcode).',
        'Stdnum\KN\PostalCode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Saint Kitts and Nevis postal code).',
        'Stdnum\VC\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Saint Vincent and the Grenadines postcode).',
        'Stdnum\VG\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (British Virgin Islands postcode).',
        'Stdnum\MS\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Montserrat postcode).',
        'Stdnum\KI\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Kiribati postcode).',
        'Stdnum\WS\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Samoan postcode).',
        'Stdnum\AI\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Anguillan postcode).',
        'Stdnum\FO\Postnummar' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Faroese postnummar).',
        'Stdnum\NR\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Nauru ordinary-mail postcode).',
        'Stdnum\NU\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Niuean postcode).',
        'Stdnum\BF\CodePostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Burkinabè postal code).',
        'Stdnum\KM\CodePostal' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Comorian postal code).',
        'Stdnum\ET\Postcode' => 'Neither pinned release exports this postal field. The authority vectors are covered in tests/ET/Postcode (Ethiopian locality postcode).',
        'Stdnum\GW\Postcode' => 'Neither pinned release exports this postal field. The authority vectors are covered in tests/GW/Postcode (Guinea-Bissau postcode).',
        'Stdnum\HN\CodigoPostal' => 'Neither pinned release exports this postal field. The authority vectors are covered in tests/HN/CodigoPostal (Honduran postcode by period).',
        'Stdnum\LB\Postcode' => 'Neither pinned release exports this postal field. The authority vectors are covered in tests/LB/Postcode (Lebanese postcode, September 2004 addressing profile).',
        'Stdnum\XK\Postcode' => 'Neither pinned release exports this postal field. UPU formation and Kosovo Post office examples are covered in tests/XK/Postcode (Kosovo postcode).',
        'Stdnum\TV\Postcode' => 'Neither pinned upstream release exports this postal field. Postal-authority vectors cover its qualified scope (Tuvaluan postcode).',
        'Stdnum\SV\CodigoPostal' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Salvadoran postal code).',
        'Stdnum\TT\PostalCode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Trinidad and Tobago postal code).',
        'Stdnum\TZ\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Tanzanian postcode).',
        'Stdnum\UG\Postcode' => 'Neither pinned upstream release exports this postal field. National and UPU vectors cover its qualified scope (Ugandan postcode).',
        'Stdnum\BD\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Bangladeshi postcode).',
        'Stdnum\CR\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Costa Rican código postal).',
        'Stdnum\CY\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Cyprus Post postcode).',
        'Stdnum\DO\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Dominican postcode).',
        'Stdnum\DZ\CodePostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Algerian code postal).',
        'Stdnum\EC\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Ecuadorian código postal).',
        'Stdnum\EE\Sihtnumber' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Estonian postcode).',
        'Stdnum\EG\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Egyptian geographic postcode).',
        'Stdnum\GE\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Georgian postcode).',
        'Stdnum\GT\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Guatemalan postcode).',
        'Stdnum\IS\Postnumer' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Icelandic postcode).',
        'Stdnum\KE\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Kenyan delivery post office code).',
        'Stdnum\KH\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Cambodian postal code).',
        'Stdnum\KZ\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Kazakhstani postcode).',
        'Stdnum\LK\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Sri Lankan postcode).',
        'Stdnum\LT\PastoKodas' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Lithuanian postcode).',
        'Stdnum\LU\CodePostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Luxembourg postcode).',
        'Stdnum\LV\PastaIndekss' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Latvian postcode).',
        'Stdnum\MA\CodePostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Moroccan code postal).',
        'Stdnum\NG\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Nigerian conventional postcode).',
        'Stdnum\PK\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Pakistani postcode).',
        'Stdnum\PY\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Paraguayan postcode).',
        'Stdnum\RS\Pak' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Serbian postal address code).',
        'Stdnum\SI\PostnaStevilka' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Slovenian postcode).',
        'Stdnum\TH\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Thai postcode).',
        'Stdnum\TN\CodePostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Tunisian code postal).',
        'Stdnum\UA\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Ukrainian postcode).',
        'Stdnum\UY\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Uruguayan public código postal).',
        'Stdnum\UZ\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Uzbek postal index).',
        'Stdnum\VE\ZonaPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Venezuelan zona postal).',
        'Stdnum\VN\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Vietnamese national postal code).',
        'Stdnum\AR\Cpa' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Argentine Código Postal Argentino).',
        'Stdnum\CL\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Chilean código postal).',
        'Stdnum\CO\CodigoPostal' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Colombian código postal).',
        'Stdnum\PE\Cpn' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Peruvian Código Postal Nacional).',
        'Stdnum\HU\Iranyitoszam' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Hungarian irányítószám).',
        'Stdnum\SK\Psc' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Slovak poštové smerovacie číslo).',
        'Stdnum\GR\Tk' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Greek ταχυδρομικός κώδικας).',
        'Stdnum\BG\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Bulgarian national пощенски код).',
        'Stdnum\HR\PostanskiBroj' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Croatian poštanski broj).',
        'Stdnum\TR\PostaKodu' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Turkish posta kodu).',
        'Stdnum\IL\Mikud' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Israeli mikud).',
        'Stdnum\SA\PostalCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Saudi postal code).',
        'Stdnum\ZA\Postcode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (South African postcode).',
        'Stdnum\ID\KodePos' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Indonesian numeric kode pos).',
        'Stdnum\PH\ZipCode' => 'No postal export in either pinned upstream release. Postal-authority vectors and native tests qualify this national field (Philippine four-digit ZIP Code).',
    ];

    // Fixtures using a scheme-specific filename instead of the <iso>-<class>.json convention.
    // Keyed by class (the stable identity), so a class rename surfaces here rather
    // than silently pointing at a fixture that no longer maps to any type.
    $legacyNames = [
        'Stdnum\NG\JtbTin' => 'ng-jtb-tin.json',
        'Stdnum\TW\TaxCode' => 'tw-tax-code.json',
        'Stdnum\CA\BcPst' => 'ca-bc-pst.json',
        'Stdnum\CA\BcPhn' => 'ca-bc-phn.json',
        'Stdnum\AT\Firmenbuchnummer' => 'at-businessid.json',
        'Stdnum\IE\CroCompanyNumber' => 'ie-cro-company-number.json',
        'Stdnum\ZA\EnterpriseRegistrationNumber' => 'za-enterprise-registration-number.json',
        'Stdnum\Global\SepaCreditorIdentifier' => 'global-sepa-creditor-identifier.json',
        'Stdnum\CZ\BankAccount' => 'cz-bank-account.json',
        'Stdnum\GH\OrganisationalTin' => 'gh-organisational-tin.json',
        'Stdnum\AE\EmiratesId' => 'ae-emirates-id.json',
        'Stdnum\SA\NationalId' => 'sa-national-id.json',
        'Stdnum\EG\NationalId' => 'eg-national-id.json',
        'Stdnum\PT\CitizenCard' => 'pt-citizen-card.json',
        'Stdnum\NZ\BankAccount' => 'nz-bank-account.json',
        'Stdnum\ES\ReferenciaCatastral' => 'es-referencia-catastral.json',
        'Stdnum\Global\CasRn' => 'global-cas-rn.json',
        'Stdnum\JP\CorporateNumber' => 'jp-corporate-number.json',
        'Stdnum\DE\LeitwegId' => 'de-leitweg-id.json',
        'Stdnum\JP\IndividualNumber' => 'jp-individual-number.json',
        'Stdnum\IT\CodiceFiscale\CodiceFiscale' => 'it-cf.json',
        'Stdnum\IT\PartitaIva\PartitaIva' => 'it-iva.json',
        'Stdnum\LT\AsmensKodas' => 'lt-asmens.json',
        'Stdnum\LV\PersonasKods' => 'lv-personas-kods.json',
        'Stdnum\MT\IdentityCard' => 'mt-identity-card.json',
    ];

    $classes = array_column(Registry::all(), 'class');

    // Every exemption / legacy-override key must name a real registered type, so a
    // stale hand-written entry cannot quietly stand in for a missing fixture.
    foreach ([...array_keys($exempt), ...array_keys($legacyNames)] as $declared) {
        expect($classes)->toContain($declared);
    }

    // Population comes from the registry, not a hand list: every registered type
    // resolves to a committed fixture (by the naming convention, or its legacy
    // override) unless it is an explicitly reasoned exemption. A new type with no
    // fixture and no exemption fails here.
    $expected = [];
    foreach (Registry::all() as $entry) {
        $class = $entry['class'];
        if (isset($exempt[$class])) {
            continue;
        }

        $shortName = basename(str_replace('\\', '/', $class));
        $fixture = $legacyNames[$class] ?? strtolower(($entry['iso'] ?? $entry['scheme']).'-'.$shortName).'.json';

        expect($present)->toContain($fixture);
        $expected[$fixture] = $class;
    }

    // No orphan corpora: every committed fixture is claimed by a registered type,
    // so the 23 fixtures the old hand list never mentioned are now all accounted
    // for (and a deleted fixture is caught by the toContain above).
    foreach ($present as $name) {
        expect(array_keys($expected))->toContain($name);
    }
});

it('loads and normalizes a corpus row shape', function (): void {
    $tmp = tempnam(sys_get_temp_dir(), 'stdnum-corpus');
    file_put_contents($tmp, (string) json_encode([
        ['input' => '000', 'valid' => false, 'reason' => 'invalid_checksum'],
        ['input' => '001', 'valid' => true],
    ]));

    $cases = (new FixtureCorpusRunner())->load($tmp);
    unlink($tmp);

    expect($cases)->toHaveCount(2)
        ->and($cases[0])->toBe(['input' => '000', 'valid' => false, 'reason' => 'invalid_checksum'])
        ->and($cases[1])->toBe(['input' => '001', 'valid' => true, 'reason' => null]);
});
