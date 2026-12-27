<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Stdnum\Doctrine\IdentifierConversionException;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Integration\DoctrineApplication\EntityFixtureGenerator;
use Stdnum\Tests\Integration\DoctrineApplication\IdentifierRecord;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;
use Stdnum\Tests\RO\Cnp\TestVectors;

require_once __DIR__.'/EntityFixtureGenerator.php';
require_once __DIR__.'/entities/IdentifierRecord.generated.php';

it('persists and hydrates scheme-specific examples in typed ORM properties', function (): void {
    IdentifierTypeRegistry::registerAll();
    $samples = [
        ['global_payment_card_pan', \Stdnum\Global\PaymentCardPan::class, '0000000000000000'],
        ['ca_passport', \Stdnum\CA\Passport::class, 'A000000BC'],
        ['de_passport', \Stdnum\DE\Passport::class, 'C01X0006H'],
        ['au_passport', \Stdnum\AU\Passport::class, 'PA1234567'],
        ['ro_passport', \Stdnum\RO\Passport::class, '000123456'],
        ['br_passport', \Stdnum\BR\Passport::class, 'AA000000'],
        ['jp_passport', \Stdnum\JP\Passport::class, 'AA0000000'],
        ['fr_passport', \Stdnum\FR\Passport::class, '00AB00000'],
        ['it_passport', \Stdnum\IT\Passport::class, 'YA0000000'],
        ['nl_passport', \Stdnum\NL\Passport::class, 'NA0000000'],
        ['ie_passport', \Stdnum\IE\Passport::class, 'PA0000000'],
        ['pl_passport', \Stdnum\PL\Passport::class, 'AA0000000'],
        ['be_passport', \Stdnum\BE\Passport::class, 'AA000000'],
        ['gr_passport', \Stdnum\GR\Passport::class, 'AA0000000'],
        ['at_passport', \Stdnum\AT\Passport::class, 'A0000000'],
        ['at_passport', \Stdnum\AT\Passport::class, 'A00000000'],
        ['at_passport', \Stdnum\AT\Passport::class, 'AP0000000'],
        ['hu_passport', \Stdnum\HU\Passport::class, 'AA0000000'],
        ['hu_passport', \Stdnum\HU\Passport::class, 'AA000000'],
        ['lu_passport', \Stdnum\LU\Passport::class, 'A00000'],
        ['lu_passport', \Stdnum\LU\Passport::class, '0000000'],
        ['si_passport', \Stdnum\SI\Passport::class, 'PB0000000'],
        ['si_passport', \Stdnum\SI\Passport::class, 'PL0000000'],
        ['bg_passport', \Stdnum\BG\Passport::class, '000123456'],
        ['hr_passport', \Stdnum\HR\Passport::class, '007007007'],
        ['cz_passport', \Stdnum\CZ\Passport::class, '0012345'],
        ['cz_passport', \Stdnum\CZ\Passport::class, '10000000'],
        ['sk_passport', \Stdnum\SK\Passport::class, 'B0000000'],
        ['lv_passport', \Stdnum\LV\Passport::class, 'LV0000000'],
        ['li_passport', \Stdnum\LI\Passport::class, 'R00536'],
        ['al_passport', \Stdnum\AL\Passport::class, 'XB0003311'],
        ['ba_passport', \Stdnum\BA\Passport::class, 'W0012345'],
        ['me_passport', \Stdnum\ME\Passport::class, 'A00123456'],
        ['by_passport', \Stdnum\BY\Passport::class, 'AA0000001'],
        ['ru_passport', \Stdnum\RU\Passport::class, '621234567'],
        ['tr_passport', \Stdnum\TR\Passport::class, 'U00123456'],
        ['ge_passport', \Stdnum\GE\Passport::class, '25AA12345'],
        ['ad_passport', \Stdnum\AD\Passport::class, 'PP0000001'],
        ['sm_passport', \Stdnum\SM\Passport::class, 'O100001'],
        ['am_passport', \Stdnum\AM\Passport::class, 'AA0200001'],
        ['in_passport', \Stdnum\IN\Passport::class, 'A0000001'],
        ['cn_passport', \Stdnum\CN\Passport::class, 'EA0000000'],
        ['mx_passport', \Stdnum\MX\Passport::class, 'G00000001'],
        ['kr_passport', \Stdnum\KR\Passport::class, 'M000A0000'],
        ['ph_passport', \Stdnum\PH\Passport::class, 'P0000001A'],
        ['pk_passport', \Stdnum\PK\Passport::class, 'AB0000001'],
        ['ar_passport', \Stdnum\AR\Passport::class, 'AAL000001'],
        ['vn_passport', \Stdnum\VN\Passport::class, 'P00000001'],
        ['co_passport', \Stdnum\CO\Passport::class, 'AV000001'],
        ['sg_passport', \Stdnum\SG\Passport::class, 'E0012345A'],
        ['nz_passport', \Stdnum\NZ\Passport::class, 'EA001234'],
        ['tw_passport', \Stdnum\TW\Passport::class, '300123456'],
        ['cl_passport', \Stdnum\CL\Passport::class, 'P00123456'],
        ['ir_passport', \Stdnum\IR\Passport::class, 'S00123456'],
        ['pe_passport', \Stdnum\PE\Passport::class, '000123456'],
        ['in_aadhaar', \Stdnum\IN\Aadhaar::class, '999941057058'],
        ['id_nik', \Stdnum\ID\Nik::class, '3276055708900001'],
        ['mx_curp', \Stdnum\MX\Curp::class, 'AAPR630321HDFLRC09'],
        ['pk_cnic', \Stdnum\PK\Cnic::class, '1234512345670'],
        ['kr_rrn', \Stdnum\KR\Rrn::class, '1406153001434'],
        ['za_idnr', \Stdnum\ZA\Idnr::class, '8001015009087'],
        ['my_nric', \Stdnum\MY\Nric::class, '000229000000'],
        ['hk_hkid', \Stdnum\HK\Hkid::class, 'D8993366'],
        ['id_npwp', \Stdnum\ID\Npwp::class, '123456789072000'],
        ['jp_individual_number', \Stdnum\JP\IndividualNumber::class, '123456789018'],
        ['ng_nin', \Stdnum\NG\Nin::class, '00000000001'],
        ['bd_nid', \Stdnum\BD\Nid::class, '0123405678901'],
        ['th_pin', \Stdnum\TH\Pin::class, '1100101245299'],
        ['vn_mst', \Stdnum\VN\Mst::class, '0100047516'],
        ['pe_ruc', \Stdnum\PE\Ruc::class, '20100066603'],
        ['pk_ntn', \Stdnum\PK\Ntn::class, '0123456'],
        ['co_nit', \Stdnum\CO\Nit::class, '860324218'],
        ['il_idnr', \Stdnum\IL\Idnr::class, '000000018'],
        ['lk_nic', \Stdnum\LK\Nic::class, '000010001V'],
        ['tw_natid', \Stdnum\TW\Natid::class, 'A100000001'],
        ['uy_cedula', \Stdnum\UY\Cedula::class, '10000008'],
        ['is_kennitala', \Stdnum\IS\Kennitala::class, '0209804299'],
        ['ke_pin', \Stdnum\KE\Pin::class, 'A123456789Z'],
        ['nz_ird', \Stdnum\NZ\Ird::class, '049091850'],
        ['ph_tin', \Stdnum\PH\Tin::class, '123456789'],
        ['za_tin', \Stdnum\ZA\Tin::class, '1802042844'],
        ['ng_tax_id', \Stdnum\NG\TaxId::class, '2511444152270'],
        ['cn_ric', \Stdnum\CN\Ric::class, '000000200002290002'],
        ['gb_nhs', \Stdnum\GB\Nhs::class, '9694116422'],
        ['tw_ui', \Stdnum\TW\Ui::class, 'A900000016'],
        ['de_svnr', \Stdnum\DE\Svnr::class, '13010180A009'],
        ['es_nss', \Stdnum\ES\Nss::class, '010000000099'],
        ['jp_corporate_number', \Stdnum\JP\CorporateNumber::class, '8700110005901'],
        ['de_steuernummer', \Stdnum\DE\Steuernummer::class, '2866081508156'],
        ['global_eic', \Stdnum\Global\Eic::class, '11XRWENET12345-2'],
        ['eu_excise', \Stdnum\EU\Excise::class, 'DK31175143300'],
        ['ae_emirates_id', \Stdnum\AE\EmiratesId::class, '784000000000000'],
        ['sa_national_id', \Stdnum\SA\NationalId::class, '1000000000'],
        ['eg_national_id', \Stdnum\EG\NationalId::class, '00000000000000'],
        ['sg_nric', \Stdnum\SG\Nric::class, 'S0000000Q'],
        ['sg_fin', \Stdnum\SG\Fin::class, 'G0000000Q'],
        ['br_nis', \Stdnum\BR\Nis::class, '00123456789'],
        ['in_tan', \Stdnum\IN\Tan::class, 'MUMN12345A'],
        ['global_vin', \Stdnum\Global\Vin::class, '1CPH423GA4G102745'],
        ['global_iccid', \Stdnum\Global\Iccid::class, '8947010000123456784'],
        ['global_imsi', \Stdnum\Global\Imsi::class, '001010123456789'],
        ['es_referencia_catastral', \Stdnum\ES\ReferenciaCatastral::class, '0000000AB0000Z0000WX'],
        ['global_eui48', \Stdnum\Global\Eui48::class, '00005E0053FF'],
        ['us_npi', \Stdnum\US\Npi::class, '1234567893'],
        ['pt_citizen_card', \Stdnum\PT\CitizenCard::class, '000000000ZZ4'],
        ['es_cups', \Stdnum\ES\Cups::class, 'ES0987543210987654ZF'],
        ['nz_bank_account', \Stdnum\NZ\BankAccount::class, '010902000683890000'],
        ['no_kontonummer', \Stdnum\NO\Kontonummer::class, '12341056789'],
        ['de_w_idnr', \Stdnum\DE\WIdNr::class, 'DE12345678900001'],
        ['nl_rsin', \Stdnum\NL\Rsin::class, '001212126'],
        ['tr_mersis', \Stdnum\TR\Mersis::class, '0123456789000007'],
        ['us_cage', \Stdnum\US\Cage::class, '0Q9Z0'],
        ['ng_rc', \Stdnum\NG\Rc::class, '0000049'],
        ['za_enterprise_registration_number', \Stdnum\ZA\EnterpriseRegistrationNumber::class, '200500001907'],
        ['global_sepa_creditor_identifier', \Stdnum\Global\SepaCreditorIdentifier::class, 'DE98X0Y09999999999'],
        ['global_eid', \Stdnum\Global\Eid::class, '89049032123451234512345678901235'],
        ['us_uei', \Stdnum\US\Uei::class, 'N9JAWEY8SJD5'],
        ['in_udyam', \Stdnum\IN\Udyam::class, 'UDYAMZZ010000042'],
        ['in_llpin', \Stdnum\IN\Llpin::class, 'ZZX0004'],
        ['ma_ice', \Stdnum\MA\Ice::class, '000000001000001'],
        ['ec_ruc', \Stdnum\EC\Ruc::class, '0090000000001'],
        ['uy_rut', \Stdnum\UY\Rut::class, '010000000010'],
        ['gh_organisational_tin', \Stdnum\GH\OrganisationalTin::class, 'V0200000000'],
        ['cz_bank_account', \Stdnum\CZ\BankAccount::class, '00001900001234570710'],
        ['es_ccc', \Stdnum\ES\Ccc::class, '00120345030000067890'],
        ['au_bsb', \Stdnum\AU\Bsb::class, '012345'],
        ['in_din', \Stdnum\IN\Din::class, '00000000'],
        ['us_ptin', \Stdnum\US\Ptin::class, 'P12345678'],
        ['in_epic', \Stdnum\IN\Epic::class, 'QZX0000007'],
        ['ph_pcn', \Stdnum\PH\Pcn::class, '0000000000000007'],
        ['co_nuip', \Stdnum\CO\Nuip::class, '2000000007'],
        ['et_fin', \Stdnum\ET\Fin::class, '000000000007'],
        ['in_cin', \Stdnum\IN\Cin::class, 'U01122GJ2022PTC134712'],
        ['hk_brn', \Stdnum\HK\Brn::class, 'C0012345'],
        ['nl_kvk', \Stdnum\NL\Kvk::class, '00001234'],
        ['ae_trn', \Stdnum\AE\Trn::class, '001234567890000'],
        ['de_leitweg_id', \Stdnum\DE\LeitwegId::class, '04011000-1234512345-06'],
        ['ru_ogrn', \Stdnum\RU\Ogrn::class, '1037700000030'],
        ['ar_cuit', \Stdnum\AR\Cuit::class, '30160000011'],
        ['tw_ubn', \Stdnum\TW\Ubn::class, '04595252'],
        ['cn_uscc', \Stdnum\CN\Uscc::class, '91350100M000100Y43'],
        ['sg_uen', \Stdnum\SG\Uen::class, 'T09LL0001B'],
        ['kr_brn', \Stdnum\KR\Brn::class, '1018100016'],
        ['tr_vkn', \Stdnum\TR\Vkn::class, '1230005284'],
        ['gh_passport', \Stdnum\GH\Passport::class, 'H0000042'],
        ['tz_passport', \Stdnum\TZ\Passport::class, 'TZZ000042'],
        ['ao_passport', \Stdnum\AO\Passport::class, 'N0000042'],
        ['tt_passport', \Stdnum\TT\Passport::class, 'TA000042'],
        ['uy_passport', \Stdnum\UY\Passport::class, 'D000042'],
        ['fj_passport', \Stdnum\FJ\Passport::class, '000042'],
        ['jm_passport', \Stdnum\JM\Passport::class, 'A0000042'],
        ['dz_passport', \Stdnum\DZ\Passport::class, '0000042'],
        ['lk_passport', \Stdnum\LK\Passport::class, 'N0000042'],
        ['af_passport', \Stdnum\AF\Passport::class, 'O0000042'],
        ['sn_passport', \Stdnum\SN\Passport::class, '000042'],
        ['tn_passport', \Stdnum\TN\Passport::class, 'Y000042'],
        ['zm_passport', \Stdnum\ZM\Passport::class, 'ZN000042'],
        ['do_passport', \Stdnum\DO\Passport::class, 'SC0000420'],
        ['ht_passport', \Stdnum\HT\Passport::class, 'PP0000042'],
        ['cu_passport', \Stdnum\CU\Passport::class, 'B000042'],
        ['ci_passport', \Stdnum\CI\Passport::class, '58CI00042'],
        ['bs_passport', \Stdnum\BS\Passport::class, 'ER0000042'],
        ['ve_passport', \Stdnum\VE\Passport::class, '000000042'],
        ['gt_passport', \Stdnum\GT\Passport::class, '000000042'],
        ['ag_passport', \Stdnum\AG\Passport::class, 'A000042'],
        ['lb_passport', \Stdnum\LB\Passport::class, 'RL0000042'],
        ['om_passport', \Stdnum\OM\Passport::class, '00000042'],
        ['ws_passport', \Stdnum\WS\Passport::class, 'T161042'],
        ['gy_passport', \Stdnum\GY\Passport::class, 'R0000042'],
        ['kh_passport', \Stdnum\KH\Passport::class, 'N0000042'],
        ['cr_passport', \Stdnum\CR\Passport::class, '102340056'],
        ['sv_passport', \Stdnum\SV\Passport::class, 'A00000042'],
        ['tj_passport', \Stdnum\TJ\Passport::class, '000000042'],
        ['bz_passport', \Stdnum\BZ\Passport::class, 'P0000042'],
        ['gd_passport', \Stdnum\GD\Passport::class, 'G0000047'],
        ['ye_passport', \Stdnum\YE\Passport::class, '00000042'],
        ['dm_passport', \Stdnum\DM\Passport::class, 'R0000042'],
        ['py_passport', \Stdnum\PY\Passport::class, 'A014682'],
        ['ec_passport', \Stdnum\EC\Passport::class, 'B1463001'],
        ['la_passport', \Stdnum\LA\Passport::class, 'P0000042'],
        ['qa_passport', \Stdnum\QA\Passport::class, '00012345'],
        ['my_passport', \Stdnum\MY\Passport::class, 'A00000001'],
        ['th_passport', \Stdnum\TH\Passport::class, 'AA0000001'],
        ['za_passport', \Stdnum\ZA\Passport::class, 'A00123456'],
        ['ng_passport', \Stdnum\NG\Passport::class, 'A00000001'],
        ['az_passport', \Stdnum\AZ\Passport::class, 'C00000001'],
        ['kz_passport', \Stdnum\KZ\Passport::class, 'N00000001'],
        ['uz_passport', \Stdnum\UZ\Passport::class, 'AA0000001'],
        ['md_passport', \Stdnum\MD\Passport::class, 'BP0000000'],
        ['ua_passport', \Stdnum\UA\Passport::class, 'GR000000'],
        ['rs_passport', \Stdnum\RS\Passport::class, '000123456'],
        ['no_passport', \Stdnum\NO\Passport::class, 'CCC002251'],
        ['ch_passport', \Stdnum\CH\Passport::class, 'X0000001'],
        ['ao_nif', \Stdnum\AO\Nif::class, '5000000427'],
        ['ba_vat', \Stdnum\BA\Vat::class, '100000000017'],
        ['bh_vat', \Stdnum\BH\Vat::class, '200000000710003'],
        ['bo_ci', \Stdnum\BO\Ci::class, '0000042-1B'],
        ['gt_cui', \Stdnum\GT\Cui::class, '0000042000099'],
        ['pe_ce', \Stdnum\PE\Ce::class, '000000042'],
        ['py_cedula', \Stdnum\PY\Cedula::class, '000042B'],
        ['rs_jmbg', \Stdnum\RS\Jmbg::class, '2902000704998'],
        ['tz_nin', \Stdnum\TZ\Nin::class, '00000000000000004217'],
        ['uy_nie', \Stdnum\UY\Nie::class, '900000427'],
        ['ba_jib', \Stdnum\BA\Jib::class, '4200000000017'],
        ['ba_jmbg', \Stdnum\BA\Jmbg::class, '2902000014998'],
        ['ca_bc_pst', \Stdnum\CA\BcPst::class, 'PST12345678'],
        ['ca_qst', \Stdnum\CA\Qst::class, '1234567890TQ0001'],
        ['ge_nid', \Stdnum\GE\Nid::class, '01001000042'],
        ['global_bitcoin', \Stdnum\Global\Bitcoin::class, 'bc1qw508d6qejxtdg4y5r3zarvary0c5xw7kv8f3t4'],
        ['np_nid', \Stdnum\NP\Nid::class, '0000042007'],
        ['za_vat', \Stdnum\ZA\Vat::class, '4291163592'],
        ['be_eid', \Stdnum\BE\Eid::class, '595000004260'],
        ['ca_bc_phn', \Stdnum\CA\BcPhn::class, '9698658215'],
        ['es_cae', \Stdnum\ES\Cae::class, 'ES00001C1007Q'],
        ['eu_oss', \Stdnum\EU\Oss::class, 'IM0400000173'],
        ['fi_veronumero', \Stdnum\FI\Veronumero::class, '000000000017'],
        ['sn_ninea', \Stdnum\SN\Ninea::class, '000000007'],
        ['gn_nifp', \Stdnum\GN\Nifp::class, '000000422'],
        ['tn_mf', \Stdnum\TN\Mf::class, '0000042JAE042'],
        ['cr_dimex', \Stdnum\CR\Dimex::class, '10000000007'],
        ['li_peid', \Stdnum\LI\Peid::class, '000000000017'],
        ['cu_ni', \Stdnum\CU\Ni::class, '00133190001'],
        ['sm_coe', \Stdnum\SM\Coe::class, 'SM00042'],
        ['gb_upn', \Stdnum\GB\Upn::class, 'H801200001001'],
        ['global_meid', \Stdnum\Global\Meid::class, 'AF0123450ABCDE'],
        ['az_voen', \Stdnum\AZ\Voen::class, '0000000421'],
    ];
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    try {
        (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
        foreach ($samples as [$property, $class, $raw]) {
            $record = new IdentifierRecord();
            $record->$property = $class::parse($raw);
            $manager->persist($record);
            $manager->flush();
            $id = $record->id;
            $manager->clear();
            $loaded = $manager->find(IdentifierRecord::class, $id)->$property;
            expect($loaded)->toBeInstanceOf($class)->and($loaded->compact())->toBe($raw)
                ->and($connection->fetchOne('SELECT '.$property.' FROM identifier_records WHERE id = ?', [$id]))->toBe($raw);
        }
    } finally {
        $manager->close();
        $connection->close();
    }
});

it('roundtrips CPF and both CNPJ variants through real ORM text columns', function (): void {
    IdentifierTypeRegistry::registerAll();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    try {
        (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
        foreach (['00000000000191', '12ABC34501DE35', '00000000E08G12'] as $raw) {
            $record = new IdentifierRecord();
            $record->br_cnpj = \Stdnum\BR\Cnpj::parse($raw);
            $record->br_cpf = \Stdnum\BR\Cpf::parse('00000000191');
            $manager->persist($record);
            $manager->flush();
            $id = $record->id;
            $manager->clear();
            $loaded = $manager->find(IdentifierRecord::class, $id);
            expect($loaded->br_cnpj)->toBeInstanceOf(\Stdnum\BR\Cnpj::class)
                ->and($loaded->br_cnpj->compact())->toBe($raw)
                ->and($loaded->br_cpf)->toBeInstanceOf(\Stdnum\BR\Cpf::class)
                ->and($loaded->br_cpf->compact())->toBe('00000000191')
                ->and($connection->fetchOne('SELECT br_cnpj FROM identifier_records WHERE id = ?', [$id]))->toBe($raw)
                ->and($connection->fetchOne('SELECT br_cpf FROM identifier_records WHERE id = ?', [$id]))->toBe('00000000191');
        }
    } finally {
        $manager->close();
        $connection->close();
    }
});

it('roundtrips nullable DOI ORM fields with canonical Unicode and suffix zeros', function (): void {
    expect(class_exists(\Stdnum\Global\Doi::class))->toBeTrue();
    IdentifierTypeRegistry::registerAll();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
    $record = new IdentifierRecord();
    $record->id = 1;
    $record->global_doi = \Stdnum\Global\Doi::parse('https://doi.org/10.1000/%C3%84%2F0000');
    $manager->persist($record);
    $manager->flush();
    $manager->clear();
    $loaded = $manager->find(IdentifierRecord::class, 1);
    expect($loaded->global_doi)->toBeInstanceOf(\Stdnum\Global\Doi::class)
        ->and($loaded->global_doi->compact())->toBe("10.1000/\u{00C4}/0000")
        ->and($connection->fetchOne('SELECT global_doi FROM identifier_records WHERE id = 1'))->toBe("10.1000/\u{00C4}/0000");
    $loaded->global_doi = null;
    $manager->flush();
    $manager->clear();
    expect($manager->find(IdentifierRecord::class, 1)->global_doi)->toBeNull();
    $manager->close();
    $connection->close();
});

it('roundtrips separate nullable ISAN work and version ORM fields with exact textual controls', function (): void {
    expect(class_exists(\Stdnum\Global\Isan::class))->toBeTrue();
    expect(class_exists(\Stdnum\Global\Visan::class))->toBeTrue();
    IdentifierTypeRegistry::registerAll();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
    $record = new IdentifierRecord();
    $record->id = 1;
    $record->global_isan = \Stdnum\Global\Isan::parse('ISAN 0000-0000-3A8D-0000-Z');
    $record->global_visan = \Stdnum\Global\Visan::parse('ISAN 0000-0000-3A8D-0000-Z-0000-0000-6');
    $manager->persist($record);
    $manager->flush();
    $manager->clear();
    $loaded = $manager->find(IdentifierRecord::class, 1);
    expect($loaded->global_isan)->toBeInstanceOf(\Stdnum\Global\Isan::class)
        ->and($loaded->global_visan)->toBeInstanceOf(\Stdnum\Global\Visan::class)
        ->and($loaded->global_isan->compact())->toBe('000000003A8D0000Z')
        ->and($loaded->global_visan->compact())->toBe('000000003A8D0000Z000000006')
        ->and($connection->fetchOne('SELECT global_isan FROM identifier_records WHERE id = 1'))->toBe('000000003A8D0000Z')
        ->and($connection->fetchOne('SELECT global_visan FROM identifier_records WHERE id = 1'))->toBe('000000003A8D0000Z000000006');
    $loaded->global_isan = null;
    $loaded->global_visan = null;
    $manager->flush();
    $manager->clear();
    $loaded = $manager->find(IdentifierRecord::class, 1);
    expect($loaded->global_isan)->toBeNull()->and($loaded->global_visan)->toBeNull();
    $manager->close();
    $connection->close();
});

it('roundtrips GST HST full account zeros through its nullable ORM field', function (): void {
    expect(class_exists(\Stdnum\CA\GstHst::class))->toBeTrue();
    IdentifierTypeRegistry::registerAll();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
    foreach (['012345678RT0001', '000000000RT0000', '123456789RT9999'] as $index => $raw) {
        $record = new IdentifierRecord();
        $record->id = $index + 1;
        $record->ca_gst_hst = \Stdnum\CA\GstHst::parse($raw);
        $manager->persist($record);
        $manager->flush();
        $manager->clear();
        $loaded = $manager->find(IdentifierRecord::class, $index + 1);
        expect($loaded->ca_gst_hst)->toBeInstanceOf(\Stdnum\CA\GstHst::class)
            ->and($loaded->ca_gst_hst->compact())->toBe($raw)
            ->and($connection->fetchOne('SELECT ca_gst_hst FROM identifier_records WHERE id = ?', [$index + 1]))->toBe($raw);
        $loaded->ca_gst_hst = null;
        $manager->flush();
        $manager->clear();
        expect($manager->find(IdentifierRecord::class, $index + 1)->ca_gst_hst)->toBeNull();
    }
    $manager->close();
    $connection->close();
});

it('roundtrips Business Number leading zeros and lexical zeros through its nullable ORM field', function (): void {
    expect(class_exists(\Stdnum\CA\BusinessNumber::class))->toBeTrue();
    IdentifierTypeRegistry::registerAll();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
    foreach (['012345678', '000000000'] as $index => $raw) {
        $record = new IdentifierRecord();
        $record->id = $index + 1;
        $record->ca_business_number = \Stdnum\CA\BusinessNumber::parse($raw);
        $manager->persist($record);
        $manager->flush();
        $manager->clear();
        $loaded = $manager->find(IdentifierRecord::class, $index + 1);
        expect($loaded->ca_business_number)->toBeInstanceOf(\Stdnum\CA\BusinessNumber::class)
            ->and($loaded->ca_business_number->compact())->toBe($raw)
            ->and($connection->fetchOne('SELECT ca_business_number FROM identifier_records WHERE id = ?', [$index + 1]))->toBe($raw);
        $loaded->ca_business_number = null;
        $manager->flush();
        $manager->clear();
        expect($manager->find(IdentifierRecord::class, $index + 1)->ca_business_number)->toBeNull();
    }
    $manager->close();
    $connection->close();
});

it('roundtrips Canadian format-only tax numbers through distinct nullable ORM fields', function (): void {
    expect(class_exists(\Stdnum\CA\Itn::class))->toBeTrue();
    expect(class_exists(\Stdnum\CA\Ttn::class))->toBeTrue();
    IdentifierTypeRegistry::registerAll();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
    $record = new IdentifierRecord();
    foreach ([['ca_itn', \Stdnum\CA\Itn::class, '080000000'], ['ca_ttn', \Stdnum\CA\Ttn::class, '010000000']] as [$property, $class, $raw]) {
        $record->$property = $class::parse($raw);
    }
    $manager->persist($record);
    $manager->flush();
    $manager->clear();
    $loaded = $manager->find(IdentifierRecord::class, 1);
    foreach ([['ca_itn', \Stdnum\CA\Itn::class, '080000000'], ['ca_ttn', \Stdnum\CA\Ttn::class, '010000000']] as [$property, $class, $raw]) {
        expect($loaded->$property)->toBeInstanceOf($class)->and($loaded->$property->compact())->toBe($raw)
            ->and($connection->fetchOne('SELECT '.$property.' FROM identifier_records WHERE id = 1'))->toBe($raw);
        $loaded->$property = null;
    }
    $manager->flush();
    $manager->clear();
    $loaded = $manager->find(IdentifierRecord::class, 1);
    expect($loaded->ca_itn)->toBeNull()->and($loaded->ca_ttn)->toBeNull();
    $manager->close();
    $connection->close();
});

it('roundtrips each historical and ordinary TFN width through the generated nullable ORM property', function (): void {
    IdentifierTypeRegistry::registerAll();
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
    foreach (['00000013', '000000019'] as $index => $raw) {
        $record = new IdentifierRecord();
        $record->id = $index + 1;
        $record->au_tfn = \Stdnum\AU\Tfn::parse($raw);
        $manager->persist($record);
        $manager->flush();
        $manager->clear();
        $loaded = $manager->find(IdentifierRecord::class, $index + 1);
        expect($loaded->au_tfn)->toBeInstanceOf(\Stdnum\AU\Tfn::class)
            ->and($loaded->au_tfn->compact())->toBe($raw)
            ->and($connection->fetchOne('SELECT au_tfn FROM identifier_records WHERE id = ?', [$index + 1]))->toBe($raw);
        $loaded->au_tfn = null;
        $manager->flush();
        $manager->clear();
        expect($manager->find(IdentifierRecord::class, $index + 1)->au_tfn)->toBeNull();
    }
    $manager->close();
    $connection->close();
});

it('persists flushes clears and restores exact typed ORM properties for every registered type with DQL conversion', function (): void {
    IdentifierTypeRegistry::registerAll();
    expect(EntityFixtureGenerator::generate())->toBe(file_get_contents(__DIR__.'/entities/IdentifierRecord.generated.php'));
    $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $configuration->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $configuration);
    $metadata = $manager->getClassMetadata(IdentifierRecord::class);
    expect($metadata->fieldMappings)->toHaveCount(count(IdentifierSamples::all()) + 1);
    $tool = new SchemaTool($manager);
    $tool->createSchema([$metadata]);
    expect($tool->getUpdateSchemaSql([$metadata]))->toBe([]);
    $record = new IdentifierRecord();
    foreach (Registry::all() as $entry) {
        $property = str_replace('.', '_', $entry['id']);
        $record->$property = (new IdentifierCodec($entry['id']))->parse(IdentifierSamples::all()[$entry['class']]['normalized']);
    }
    $empty = new IdentifierRecord();
    $empty->id = 2;
    $manager->persist($record);
    $manager->persist($empty);
    $manager->flush();
    $manager->clear();
    $loaded = $manager->find(IdentifierRecord::class, 1);
    $nullable = $manager->find(IdentifierRecord::class, 2);
    $raw = $connection->fetchAssociative('SELECT * FROM identifier_records WHERE id = 1');
    foreach (Registry::all() as $entry) {
        $property = str_replace('.', '_', $entry['id']);
        $value = $loaded->$property;
        expect($value::class)->toBe($entry['class']);
        expect($value->compact())->toBe(IdentifierSamples::all()[$entry['class']]['canonical']);
        expect($raw[$property])->toBe(IdentifierSamples::all()[$entry['class']]['canonical']);
        expect($nullable->$property)->toBeNull();
    }
    $query = $manager->createQuery('SELECT r FROM '.IdentifierRecord::class.' r WHERE r.ro_cnp = :identifier');
    $query->setParameter('identifier', $loaded->ro_cnp, 'stdnum_ro_cnp');
    expect($query->getSingleResult())->toBe($loaded);
    $query->setParameter('identifier', IdentifierSamples::all()[\Stdnum\RO\Cnp\Cnp::class]['invalid'], 'stdnum_ro_cnp');
    expect(fn () => $query->getResult())->toThrow(IdentifierConversionException::class);
    $original = $loaded->ro_cnp;
    $loaded->ro_cnp = \Stdnum\RO\Cnp\Cnp::parse($original->compact());
    expect($loaded->ro_cnp)->not->toBe($original);
    $manager->getUnitOfWork()->computeChangeSets();
    $changes = $manager->getUnitOfWork()->getEntityChangeSet($loaded);
    if (version_compare(\Composer\InstalledVersions::getVersion('doctrine/orm') ?? '', '3.8.0', '>=')) {
        expect($changes)->toBe([]);
    } else {
        expect($changes)->toHaveKey('ro_cnp');
    }
    $manager->flush();
    $manager->clear();
    $loaded = $manager->find(IdentifierRecord::class, 1);
    expect($loaded->ro_cnp->compact())->toBe($original->compact());
    $replacement = TestVectors::VALID_CNPS['S=2 F 1990 Iasi 22'];
    expect($replacement)->not->toBe($original->compact());
    $loaded->ro_cnp = \Stdnum\RO\Cnp\Cnp::parse($replacement);
    $manager->getUnitOfWork()->computeChangeSets();
    expect($manager->getUnitOfWork()->getEntityChangeSet($loaded))->toHaveKey('ro_cnp');
    $manager->flush();
    $manager->clear();
    expect($manager->find(IdentifierRecord::class, 1)->ro_cnp->compact())->toBe($replacement);
    $connection->executeStatement('UPDATE identifier_records SET ro_cnp = ? WHERE id = 1', ['1850327414660']);
    $manager->clear();
    expect(fn () => $manager->find(IdentifierRecord::class, 1))->toThrow(IdentifierConversionException::class);
    $manager->close();
    $connection->close();
});

it('interleaves independent EntityManagers and different identifier mappings without selector state', function (): void {
    IdentifierTypeRegistry::registerAll();
    $managers = [];
    foreach ([11, 22] as $id) {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $configuration = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
        if (PHP_VERSION_ID >= 80400) {
            $configuration->enableNativeLazyObjects(true);
        }
        $manager = new EntityManager($connection, $configuration);
        (new SchemaTool($manager))->createSchema([$manager->getClassMetadata(IdentifierRecord::class)]);
        $record = new IdentifierRecord();
        $record->id = $id;
        $record->ro_cnp = \Stdnum\RO\Cnp\Cnp::parse('1850327414665');
        $record->eu_vat = \Stdnum\EU\Vat::parse('DE135792460');
        $record->ro_vat = \Stdnum\RO\Vat::parse('11111110');
        $manager->persist($record);
        $managers[] = [$manager, $record];
    }
    foreach (array_reverse($managers) as [$manager, $record]) {
        $manager->flush();
        $id = $record->id;
        $manager->clear();
        $loaded = $manager->find(IdentifierRecord::class, $id);
        expect($loaded->ro_cnp)->toBeInstanceOf(\Stdnum\RO\Cnp\Cnp::class);
        expect($loaded->eu_vat->compact())->toBe('DE135792460');
        expect($loaded->ro_vat->compact())->toBe('11111110');
        $manager->close();
        $manager->getConnection()->close();
    }
});

it('keeps interleaved connection columns and generated flyweights independent across identifier types', function (): void {
    $observed = [];
    $failure = null;
    try {
        IdentifierTypeRegistry::registerAll();
        $connections = [
            DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
            DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
        ];
        try {
            foreach (['ro.cnp', 'eu.vat', 'ro.vat', 'ro.cnp'] as $index => $id) {
                $entry = Registry::resolve($id);
                $sample = IdentifierSamples::all()[$entry['class']];
                $connection = $connections[$index % 2];
                $type = 'stdnum_'.str_replace('.', '_', $id);
                $value = $connection->executeQuery('SELECT ?', [$sample['normalized']], [$type])->fetchOne();
                $hydrated = $connection->convertToPHPValue($value, $type);
                $observed[] = [$hydrated::class, $hydrated->compact()];
            }
        } finally {
            foreach ($connections as $connection) {
                $connection->close();
            }
        }
    } catch (Throwable $caught) {
        $failure = $caught;
    }
    expect($failure)->toBeNull();
    $expected = [];
    foreach (['ro.cnp', 'eu.vat', 'ro.vat', 'ro.cnp'] as $id) {
        $entry = Registry::resolve($id);
        $expected[] = [$entry['class'], IdentifierSamples::all()[$entry['class']]['canonical']];
    }
    expect($observed)->toBe($expected);
});

it('preserves the complete zero-leading MVA value through typed ORM and real SQLite text', function (): void {
    $value = \Stdnum\NO\Vat::parse('NO 000 000 019 MVA (VAT)');
    expect($value->compact())->toBe('000000019MVA');
    IdentifierTypeRegistry::registerAll();
    expect(IdentifierTypeRegistry::typeMap())->toHaveKey('stdnum_no_vat', Stdnum\Doctrine\Types\Generated\NoVatType::class);
    $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__.'/entities'], true);
    if (PHP_VERSION_ID >= 80400) {
        $config->enableNativeLazyObjects(true);
    }
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    $manager = new EntityManager($connection, $config);
    try {
        $metadata = $manager->getClassMetadata(IdentifierRecord::class);
        expect($metadata->fieldMappings['no_vat']->type)->toBe('stdnum_no_vat');
        (new SchemaTool($manager))->createSchema([$metadata]);
        $record = new IdentifierRecord();
        $record->no_vat = $value;
        $empty = new IdentifierRecord();
        $empty->id = 2;
        $manager->persist($record);
        $manager->persist($empty);
        $manager->flush();
        $manager->clear();
        $loaded = $manager->find(IdentifierRecord::class, 1);
        expect($loaded->no_vat::class)->toBe(\Stdnum\NO\Vat::class);
        expect($loaded->no_vat->compact())->toBe('000000019MVA');
        expect($manager->find(IdentifierRecord::class, 2)->no_vat)->toBeNull();
        expect($connection->fetchOne('SELECT no_vat FROM identifier_records WHERE id = 1'))->toBe('000000019MVA');
        expect($connection->fetchOne('SELECT length(no_vat) FROM identifier_records WHERE id = 1'))->toBe(12);
        expect($connection->fetchOne('SELECT typeof(no_vat) FROM identifier_records WHERE id = 1'))->toBe('text');
        expect($connection->fetchOne('SELECT ?', ['NO 000 000 019 MVA (VAT)'], ['stdnum_no_vat']))->toBe('000000019MVA');
        $query = $manager->createQuery('SELECT r FROM '.IdentifierRecord::class.' r WHERE r.no_vat = :identifier');
        $query->setParameter('identifier', $value, 'stdnum_no_vat');
        expect($query->getSingleResult())->toBe($loaded);
        $loaded->no_vat = null;
        $manager->flush();
        $manager->clear();
        expect($manager->find(IdentifierRecord::class, 1)->no_vat)->toBeNull();
        expect($connection->fetchOne('SELECT no_vat FROM identifier_records WHERE id = 1'))->toBeNull();
    } finally {
        $manager->close();
        $connection->close();
    }
});
