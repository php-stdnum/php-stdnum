<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\EU\Vat;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\ManifestGenerator;
use Stdnum\Registry\Registry;

function registeredIdentifierIds(): array
{
    $ids = [
        'gb.sort_code' => 'Stdnum\GB\SortCode',
        'global.air_waybill' => 'Stdnum\Global\AirWaybill',
        'global.ror' => 'Stdnum\Global\Ror',
        'global.uetr' => 'Stdnum\Global\Uetr',
        'global.upi' => 'Stdnum\Global\Upi',
        'us.mbi' => 'Stdnum\US\Mbi',
        'global.duns' => 'Stdnum\Global\Duns',
        'in.ifsc' => 'Stdnum\IN\Ifsc',
        'jp.invoice_registration_number' => 'Stdnum\JP\InvoiceRegistrationNumber',
        'om.vatin' => 'Stdnum\OM\Vatin',
        'sk.ico' => 'Stdnum\SK\Ico',
        'ru.postcode' => 'Stdnum\RU\Postcode',
        'ir.postcode' => 'Stdnum\IR\Postcode',
        'mt.postcode' => 'Stdnum\MT\Postcode',
        'kw.postcode' => 'Stdnum\KW\Postcode',
        'tz.postcode' => 'Stdnum\TZ\Postcode',
        'gh.postcode' => 'Stdnum\GH\Postcode',
        'om.postcode' => 'Stdnum\OM\Postcode',
        'am.postcode' => 'Stdnum\AM\Postcode',
        'jo.postcode' => 'Stdnum\JO\Postcode',
        'az.postcode' => 'Stdnum\AZ\Postcode',
        'ba.postanski_broj' => 'Stdnum\BA\PostanskiBroj',
        'np.postal_code' => 'Stdnum\NP\PostalCode',
        'bh.postcode' => 'Stdnum\BH\Postcode',
        'md.cod_postal' => 'Stdnum\MD\CodPostal',
        'by.postcode' => 'Stdnum\BY\Postcode',
        'mm.postcode' => 'Stdnum\MM\Postcode',
        'al.kodi_postar' => 'Stdnum\AL\KodiPostar',
        'iq.postcode' => 'Stdnum\IQ\Postcode',
        'bn.poskod' => 'Stdnum\BN\Poskod',
        'mu.postcode' => 'Stdnum\MU\Postcode',
        'mk.postenski_broj' => 'Stdnum\MK\PostenskiBroj',
        'me.postanski_broj' => 'Stdnum\ME\PostanskiBroj',
        'tt.postal_code' => 'Stdnum\TT\PostalCode',
        'mn.postcode' => 'Stdnum\MN\Postcode',
        'cu.codigo_postal' => 'Stdnum\CU\CodigoPostal',
        'sv.codigo_postal' => 'Stdnum\SV\CodigoPostal',
        'ni.codigo_postal' => 'Stdnum\NI\CodigoPostal',
        'kg.postcode' => 'Stdnum\KG\Postcode',
        'na.postcode' => 'Stdnum\NA\Postcode',
        'la.postcode' => 'Stdnum\LA\Postcode',
        'bb.postal_code' => 'Stdnum\BB\PostalCode',
        'ad.codi_postal' => 'Stdnum\AD\CodiPostal',
        'sn.code_postal' => 'Stdnum\SN\CodePostal',
        'af.postcode' => 'Stdnum\AF\Postcode',
        'ps.postcode' => 'Stdnum\PS\Postcode',
        'cd.code_postal' => 'Stdnum\CD\CodePostal',
        'mw.postcode' => 'Stdnum\MW\Postcode',
        'mz.cep' => 'Stdnum\MZ\Cep',
        'sd.postcode' => 'Stdnum\SD\Postcode',
        'gy.postcode' => 'Stdnum\GY\Postcode',
        'ht.code_postal' => 'Stdnum\HT\CodePostal',
        'mv.postcode' => 'Stdnum\MV\Postcode',
        'mg.code_postal' => 'Stdnum\MG\CodePostal',
        'pg.postal_code' => 'Stdnum\PG\PostalCode',
        'bt.postal_code' => 'Stdnum\BT\PostalCode',
        'tj.postcode' => 'Stdnum\TJ\Postcode',
        'tm.postcode' => 'Stdnum\TM\Postcode',
        'ne.code_postal' => 'Stdnum\NE\CodePostal',
        'lr.postcode' => 'Stdnum\LR\Postcode',
        'ls.postcode' => 'Stdnum\LS\Postcode',
        'sz.postcode' => 'Stdnum\SZ\Postcode',
        'cv.codigo_postal' => 'Stdnum\CV\CodigoPostal',
        'dj.code_postal' => 'Stdnum\DJ\CodePostal',
        'tl.codigo_postal' => 'Stdnum\TL\CodigoPostal',
        'bm.postal_code' => 'Stdnum\BM\PostalCode',
        'ky.postcode' => 'Stdnum\KY\Postcode',
        'lc.postcode' => 'Stdnum\LC\Postcode',
        'kn.postal_code' => 'Stdnum\KN\PostalCode',
        'vc.postcode' => 'Stdnum\VC\Postcode',
        'vg.postcode' => 'Stdnum\VG\Postcode',
        'ms.postcode' => 'Stdnum\MS\Postcode',
        'ki.postcode' => 'Stdnum\KI\Postcode',
        'ws.postcode' => 'Stdnum\WS\Postcode',
        'ai.postcode' => 'Stdnum\AI\Postcode',
        'fo.postnummar' => 'Stdnum\FO\Postnummar',
        'nr.postcode' => 'Stdnum\NR\Postcode',
        'nu.postcode' => 'Stdnum\NU\Postcode',
        'bf.code_postal' => 'Stdnum\BF\CodePostal',
        'km.code_postal' => 'Stdnum\KM\CodePostal',
        'tv.postcode' => 'Stdnum\TV\Postcode',
        'ug.postcode' => 'Stdnum\UG\Postcode',
        'mk.jmbg' => 'Stdnum\MK\Jmbg',
        'me.jmbg' => 'Stdnum\ME\Jmbg',
        'ng.jtb_tin' => 'Stdnum\NG\JtbTin',
        'fj.tin' => 'Stdnum\FJ\Tin',
        'bb.tin' => 'Stdnum\BB\Tin',
        'cw.crib' => 'Stdnum\CW\Crib',
        'aw.persoonsnummer' => 'Stdnum\AW\Persoonsnummer',
        'ai.tin' => 'Stdnum\AI\Tin',
        'bz.tin' => 'Stdnum\BZ\Tin',
        'ck.rmd' => 'Stdnum\CK\Rmd',
        'gh.passport' => 'Stdnum\GH\Passport',
        'tz.passport' => 'Stdnum\TZ\Passport',
        'ao.passport' => 'Stdnum\AO\Passport',
        'tt.passport' => 'Stdnum\TT\Passport',
        'uy.passport' => 'Stdnum\UY\Passport',
        'fj.passport' => 'Stdnum\FJ\Passport',
        'jm.passport' => 'Stdnum\JM\Passport',
        'dz.passport' => 'Stdnum\DZ\Passport',
        'lk.passport' => 'Stdnum\LK\Passport',
        'af.passport' => 'Stdnum\AF\Passport',
        'sn.passport' => 'Stdnum\SN\Passport',
        'tn.passport' => 'Stdnum\TN\Passport',
        'zm.passport' => 'Stdnum\ZM\Passport',
        'do.passport' => 'Stdnum\DO\Passport',
        'ht.passport' => 'Stdnum\HT\Passport',
        'cu.passport' => 'Stdnum\CU\Passport',
        'ci.passport' => 'Stdnum\CI\Passport',
        'bs.passport' => 'Stdnum\BS\Passport',
        've.passport' => 'Stdnum\VE\Passport',
        'gt.passport' => 'Stdnum\GT\Passport',
        'ag.passport' => 'Stdnum\AG\Passport',
        'lb.passport' => 'Stdnum\LB\Passport',
        'om.passport' => 'Stdnum\OM\Passport',
        'ws.passport' => 'Stdnum\WS\Passport',
        'gy.passport' => 'Stdnum\GY\Passport',
        'kh.passport' => 'Stdnum\KH\Passport',
        'cr.passport' => 'Stdnum\CR\Passport',
        'sv.passport' => 'Stdnum\SV\Passport',
        'tj.passport' => 'Stdnum\TJ\Passport',
        'bz.passport' => 'Stdnum\BZ\Passport',
        'gd.passport' => 'Stdnum\GD\Passport',
        'et.postcode' => 'Stdnum\ET\Postcode',
        'gw.postcode' => 'Stdnum\GW\Postcode',
        'hn.codigo_postal' => 'Stdnum\HN\CodigoPostal',
        'lb.postcode' => 'Stdnum\LB\Postcode',
        'xk.postcode' => 'Stdnum\XK\Postcode',
        'eg.passport' => 'Stdnum\EG\Passport',
        'xk.passport' => 'Stdnum\XK\Passport',
        'mt.passport' => 'Stdnum\MT\Passport',
        'ug.passport' => 'Stdnum\UG\Passport',
        'sa.passport' => 'Stdnum\SA\Passport',
        'ye.passport' => 'Stdnum\YE\Passport',
        'bd.postcode' => 'Stdnum\BD\Postcode',
        'cr.codigo_postal' => 'Stdnum\CR\CodigoPostal',
        'cy.postal_code' => 'Stdnum\CY\PostalCode',
        'do.codigo_postal' => 'Stdnum\DO\CodigoPostal',
        'dz.code_postal' => 'Stdnum\DZ\CodePostal',
        'ec.codigo_postal' => 'Stdnum\EC\CodigoPostal',
        'ee.sihtnumber' => 'Stdnum\EE\Sihtnumber',
        'eg.postcode' => 'Stdnum\EG\Postcode',
        'ge.postcode' => 'Stdnum\GE\Postcode',
        'gt.codigo_postal' => 'Stdnum\GT\CodigoPostal',
        'is.postnumer' => 'Stdnum\IS\Postnumer',
        'ke.postcode' => 'Stdnum\KE\Postcode',
        'kh.postal_code' => 'Stdnum\KH\PostalCode',
        'kz.postcode' => 'Stdnum\KZ\Postcode',
        'lk.postcode' => 'Stdnum\LK\Postcode',
        'lt.pasto_kodas' => 'Stdnum\LT\PastoKodas',
        'lu.code_postal' => 'Stdnum\LU\CodePostal',
        'lv.pasta_indekss' => 'Stdnum\LV\PastaIndekss',
        'ma.code_postal' => 'Stdnum\MA\CodePostal',
        'ng.postcode' => 'Stdnum\NG\Postcode',
        'pk.postcode' => 'Stdnum\PK\Postcode',
        'py.codigo_postal' => 'Stdnum\PY\CodigoPostal',
        'rs.pak' => 'Stdnum\RS\Pak',
        'si.postna_stevilka' => 'Stdnum\SI\PostnaStevilka',
        'th.postcode' => 'Stdnum\TH\Postcode',
        'tn.code_postal' => 'Stdnum\TN\CodePostal',
        'ua.postcode' => 'Stdnum\UA\Postcode',
        'uy.codigo_postal' => 'Stdnum\UY\CodigoPostal',
        'uz.postcode' => 'Stdnum\UZ\Postcode',
        've.zona_postal' => 'Stdnum\VE\ZonaPostal',
        'vn.postal_code' => 'Stdnum\VN\PostalCode',
        'ar.cpa' => 'Stdnum\AR\Cpa',
        'bg.postcode' => 'Stdnum\BG\Postcode',
        'cl.codigo_postal' => 'Stdnum\CL\CodigoPostal',
        'cn.postal_code' => 'Stdnum\CN\PostalCode',
        'co.codigo_postal' => 'Stdnum\CO\CodigoPostal',
        'dk.postnummer' => 'Stdnum\DK\Postnummer',
        'fi.postinumero' => 'Stdnum\FI\Postinumero',
        'gr.tk' => 'Stdnum\GR\Tk',
        'hr.postanski_broj' => 'Stdnum\HR\PostanskiBroj',
        'hu.iranyitoszam' => 'Stdnum\HU\Iranyitoszam',
        'id.kode_pos' => 'Stdnum\ID\KodePos',
        'ie.eircode' => 'Stdnum\IE\Eircode',
        'il.mikud' => 'Stdnum\IL\Mikud',
        'kr.postal_code' => 'Stdnum\KR\PostalCode',
        'mx.codigo_postal' => 'Stdnum\MX\CodigoPostal',
        'my.poskod' => 'Stdnum\MY\Poskod',
        'no.postnummer' => 'Stdnum\NO\Postnummer',
        'nz.postcode' => 'Stdnum\NZ\Postcode',
        'pe.cpn' => 'Stdnum\PE\Cpn',
        'ph.zip_code' => 'Stdnum\PH\ZipCode',
        'sa.postal_code' => 'Stdnum\SA\PostalCode',
        'sg.postal_code' => 'Stdnum\SG\PostalCode',
        'sk.psc' => 'Stdnum\SK\Psc',
        'tr.posta_kodu' => 'Stdnum\TR\PostaKodu',
        'tw.zip_code' => 'Stdnum\TW\ZipCode',
        'za.postcode' => 'Stdnum\ZA\Postcode',
        'at.postleitzahl' => 'Stdnum\AT\Postleitzahl',
        'au.postcode' => 'Stdnum\AU\Postcode',
        'be.postcode' => 'Stdnum\BE\Postcode',
        'br.cep' => 'Stdnum\BR\Cep',
        'ca.postal_code' => 'Stdnum\CA\PostalCode',
        'ch.plz' => 'Stdnum\CH\Plz',
        'cz.psc' => 'Stdnum\CZ\Psc',
        'de.postleitzahl' => 'Stdnum\DE\Postleitzahl',
        'es.postal_code' => 'Stdnum\ES\PostalCode',
        'fr.code_postal' => 'Stdnum\FR\CodePostal',
        'gb.postcode' => 'Stdnum\GB\Postcode',
        'in.pin' => 'Stdnum\IN\Pin',
        'it.cap' => 'Stdnum\IT\Cap',
        'jp.postcode' => 'Stdnum\JP\Postcode',
        'nl.postcode' => 'Stdnum\NL\Postcode',
        'pl.pna' => 'Stdnum\PL\Pna',
        'pt.codigo_postal' => 'Stdnum\PT\CodigoPostal',
        'ro.cod_postal' => 'Stdnum\RO\CodPostal',
        'se.postnummer' => 'Stdnum\SE\Postnummer',
        'us.zip_code' => 'Stdnum\US\ZipCode',
        'dm.passport' => 'Stdnum\DM\Passport',
        'py.passport' => 'Stdnum\PY\Passport',
        'ec.passport' => 'Stdnum\EC\Passport',
        'la.passport' => 'Stdnum\LA\Passport',
        'gd.tin' => 'Stdnum\GD\Tin',
        'af.tin' => 'Stdnum\AF\Tin',
        'am.tin' => 'Stdnum\AM\Tin',
        'jm.trn' => 'Stdnum\JM\Trn',
        'sc.tin' => 'Stdnum\SC\Tin',
        'tt.bir' => 'Stdnum\TT\Bir',
        'az.fin' => 'Stdnum\AZ\Fin',
        'de.personalausweis' => 'Stdnum\DE\Personalausweis',
        'ao.bi' => 'Stdnum\AO\Bi',
        'mz.bi' => 'Stdnum\MZ\Bi',
        'tw.tax_code' => 'Stdnum\TW\TaxCode',
        'ao.nif' => 'Stdnum\AO\Nif',
        'ba.vat' => 'Stdnum\BA\Vat',
        'bh.vat' => 'Stdnum\BH\Vat',
        'bo.ci' => 'Stdnum\BO\Ci',
        'gt.cui' => 'Stdnum\GT\Cui',
        'pe.ce' => 'Stdnum\PE\Ce',
        'py.cedula' => 'Stdnum\PY\Cedula',
        'rs.jmbg' => 'Stdnum\RS\Jmbg',
        'tz.nin' => 'Stdnum\TZ\Nin',
        'uy.nie' => 'Stdnum\UY\Nie',
        'ba.jib' => 'Stdnum\BA\Jib',
        'ba.jmbg' => 'Stdnum\BA\Jmbg',
        'ca.bc_pst' => 'Stdnum\CA\BcPst',
        'ca.qst' => 'Stdnum\CA\Qst',
        'eu.banknote' => 'Stdnum\EU\Banknote',
        'fi.associationid' => 'Stdnum\FI\AssociationId',
        'ge.nid' => 'Stdnum\GE\Nid',
        'global.bitcoin' => 'Stdnum\Global\Bitcoin',
        'np.nid' => 'Stdnum\NP\Nid',
        'za.vat' => 'Stdnum\ZA\Vat',
        'be.eid' => 'Stdnum\BE\Eid',
        'ca.bc_phn' => 'Stdnum\CA\BcPhn',
        'es.cae' => 'Stdnum\ES\Cae',
        'eu.ecnumber' => 'Stdnum\EU\EcNumber',
        'ro.caen_rev2' => 'Stdnum\RO\CaenRev2',
        'ro.caen_rev3' => 'Stdnum\RO\CaenRev3',
        'us.naics_2022' => 'Stdnum\US\Naics2022',
        'eu.nace_rev2' => 'Stdnum\EU\NaceRev2',
        'eu.nace_rev2_1' => 'Stdnum\EU\NaceRev21',
        'eu.oss' => 'Stdnum\EU\Oss',
        'fi.veronumero' => 'Stdnum\FI\Veronumero',
        'global.grid' => 'Stdnum\Global\Grid',
        'nl.brin' => 'Stdnum\NL\Brin',
        'sn.ninea' => 'Stdnum\SN\Ninea',
        'az.voen' => 'Stdnum\AZ\Voen',
        'cr.dimex' => 'Stdnum\CR\Dimex',
        'cu.ni' => 'Stdnum\CU\Ni',
        'gb.upn' => 'Stdnum\GB\Upn',
        'gn.nifp' => 'Stdnum\GN\Nifp',
        'global.isil' => 'Stdnum\Global\Isil',
        'global.meid' => 'Stdnum\Global\Meid',
        'li.peid' => 'Stdnum\LI\Peid',
        'sm.coe' => 'Stdnum\SM\Coe',
        'tn.mf' => 'Stdnum\TN\Mf',
        'th.moa' => 'Stdnum\TH\Moa',
        'pe.cui' => 'Stdnum\PE\Cui',
        'nl.onderwijsnummer' => 'Stdnum\NL\Onderwijsnummer',
        'sv.nit' => 'Stdnum\SV\Nit',
        'mk.edb' => 'Stdnum\MK\Edb',
        'mz.nuit' => 'Stdnum\MZ\Nuit',
        'ad.nrt' => 'Stdnum\AD\Nrt',
        'mu.nid' => 'Stdnum\MU\Nid',
        'fo.vn' => 'Stdnum\FO\Vn',
        'us.npi' => 'Stdnum\US\Npi',
        'pt.citizen_card' => 'Stdnum\PT\CitizenCard',
        'es.cups' => 'Stdnum\ES\Cups',
        'nz.bank_account' => 'Stdnum\NZ\BankAccount',
        'no.kontonummer' => 'Stdnum\NO\Kontonummer',
        'global.imsi' => 'Stdnum\Global\Imsi',
        'al.nipt' => 'Stdnum\AL\Nipt',
        'at.tin' => 'Stdnum\AT\Tin',
        'by.unp' => 'Stdnum\BY\Unp',
        'cr.cpj' => 'Stdnum\CR\Cpj',
        'do.cedula' => 'Stdnum\DO\Cedula',
        'do.ncf' => 'Stdnum\DO\Ncf',
        'fr.nif' => 'Stdnum\FR\Nif',
        'at.businessid' => 'Stdnum\AT\Firmenbuchnummer',
        'il.hp' => 'Stdnum\IL\Hp',
        'eg.tn' => 'Stdnum\EG\Tn',
        'it.aic' => 'Stdnum\IT\Aic',
        'ec.ci' => 'Stdnum\EC\Ci',
        'cr.cpf' => 'Stdnum\CR\Cpf',
        'bg.pnf' => 'Stdnum\BG\Pnf',
        'is.vsk' => 'Stdnum\IS\Vsk',
        'me.pib' => 'Stdnum\ME\Pib',
        'dz.nif' => 'Stdnum\DZ\Nif',
        'gt.nit' => 'Stdnum\GT\Nit',
        'py.ruc' => 'Stdnum\PY\Ruc',
        've.rif' => 'Stdnum\VE\Rif',
        'ro.onrc' => 'Stdnum\RO\Onrc',
        'tr.tckimlik' => 'Stdnum\TR\TcKimlik',
        'ru.inn' => 'Stdnum\RU\Inn',
        'ua.edrpou' => 'Stdnum\UA\Edrpou',
        'ua.rntrc' => 'Stdnum\UA\Rntrc',
        'ar.dni' => 'Stdnum\AR\Dni',
        'cl.rut' => 'Stdnum\CL\Rut',
        'md.idno' => 'Stdnum\MD\Idno',
        'rs.pib' => 'Stdnum\RS\Pib',
        'do.rnc' => 'Stdnum\DO\Rnc',
        'pl.krs' => 'Stdnum\PL\Krs',
        'de.w_idnr' => 'Stdnum\DE\WIdNr',
        'nl.rsin' => 'Stdnum\NL\Rsin',
        'tr.mersis' => 'Stdnum\TR\Mersis',
        'ie.cro_company_number' => 'Stdnum\IE\CroCompanyNumber',
        'us.cage' => 'Stdnum\US\Cage',
        'ng.rc' => 'Stdnum\NG\Rc',
        'za.enterprise_registration_number' => 'Stdnum\ZA\EnterpriseRegistrationNumber',
        'global.sepa_creditor_identifier' => 'Stdnum\Global\SepaCreditorIdentifier',
        'global.eid' => 'Stdnum\Global\Eid',
        'us.uei' => 'Stdnum\US\Uei',
        'in.udyam' => 'Stdnum\IN\Udyam',
        'in.llpin' => 'Stdnum\IN\Llpin',
        'ma.ice' => 'Stdnum\MA\Ice',
        'ec.ruc' => 'Stdnum\EC\Ruc',
        'uy.rut' => 'Stdnum\UY\Rut',
        'gh.organisational_tin' => 'Stdnum\GH\OrganisationalTin',
        'cz.bank_account' => 'Stdnum\CZ\BankAccount',
        'es.ccc' => 'Stdnum\ES\Ccc',
        'au.bsb' => 'Stdnum\AU\Bsb',
        'in.din' => 'Stdnum\IN\Din',
        'us.ptin' => 'Stdnum\US\Ptin',
        'es.referencia_catastral' => 'Stdnum\ES\ReferenciaCatastral',
        'global.eui48' => 'Stdnum\Global\Eui48',
        'kr.rrn' => 'Stdnum\KR\Rrn',
        'za.idnr' => 'Stdnum\ZA\Idnr',
        'my.nric' => 'Stdnum\MY\Nric',
        'hk.hkid' => 'Stdnum\HK\Hkid',
        'id.npwp' => 'Stdnum\ID\Npwp',
        'il.idnr' => 'Stdnum\IL\Idnr',
        'lk.nic' => 'Stdnum\LK\Nic',
        'tw.natid' => 'Stdnum\TW\Natid',
        'uy.cedula' => 'Stdnum\UY\Cedula',
        'is.kennitala' => 'Stdnum\IS\Kennitala',
        'ke.pin' => 'Stdnum\KE\Pin',
        'nz.ird' => 'Stdnum\NZ\Ird',
        'ph.tin' => 'Stdnum\PH\Tin',
        'za.tin' => 'Stdnum\ZA\Tin',
        'ng.tax_id' => 'Stdnum\NG\TaxId',
        'cn.ric' => 'Stdnum\CN\Ric',
        'gb.nhs' => 'Stdnum\GB\Nhs',
        'tw.ui' => 'Stdnum\TW\Ui',
        'de.svnr' => 'Stdnum\DE\Svnr',
        'es.nss' => 'Stdnum\ES\Nss',
        'jp.corporate_number' => 'Stdnum\JP\CorporateNumber',
        'de.steuernummer' => 'Stdnum\DE\Steuernummer',
        'global.eic' => 'Stdnum\Global\Eic',
        'eu.excise' => 'Stdnum\EU\Excise',
        'in.epic' => 'Stdnum\IN\Epic',
        'ph.pcn' => 'Stdnum\PH\Pcn',
        'co.nuip' => 'Stdnum\CO\Nuip',
        'et.fin' => 'Stdnum\ET\Fin',
        'in.cin' => 'Stdnum\IN\Cin',
        'hk.brn' => 'Stdnum\HK\Brn',
        'nl.kvk' => 'Stdnum\NL\Kvk',
        'ae.trn' => 'Stdnum\AE\Trn',
        'de.leitweg_id' => 'Stdnum\DE\LeitwegId',
        'ae.emirates_id' => 'Stdnum\AE\EmiratesId',
        'sa.national_id' => 'Stdnum\SA\NationalId',
        'eg.national_id' => 'Stdnum\EG\NationalId',
        'sg.nric' => 'Stdnum\SG\Nric',
        'sg.fin' => 'Stdnum\SG\Fin',
        'br.nis' => 'Stdnum\BR\Nis',
        'in.tan' => 'Stdnum\IN\Tan',
        'global.vin' => 'Stdnum\Global\Vin',
        'global.iccid' => 'Stdnum\Global\Iccid',
        'global.cas_rn' => 'Stdnum\Global\CasRn',
        'jp.individual_number' => 'Stdnum\JP\IndividualNumber',
        'ng.nin' => 'Stdnum\NG\Nin',
        'bd.nid' => 'Stdnum\BD\Nid',
        'th.pin' => 'Stdnum\TH\Pin',
        'vn.mst' => 'Stdnum\VN\Mst',
        'pe.ruc' => 'Stdnum\PE\Ruc',
        'pk.ntn' => 'Stdnum\PK\Ntn',
        'co.nit' => 'Stdnum\CO\Nit',
        'ru.ogrn' => 'Stdnum\RU\Ogrn',
        'ar.cuit' => 'Stdnum\AR\Cuit',
        'tw.ubn' => 'Stdnum\TW\Ubn',
        'am.passport' => 'Stdnum\\AM\\Passport',
        'in.passport' => 'Stdnum\\IN\\Passport',
        'cn.passport' => 'Stdnum\\CN\\Passport',
        'mx.passport' => 'Stdnum\\MX\\Passport',
        'kr.passport' => 'Stdnum\\KR\\Passport',
        'ar.passport' => 'Stdnum\\AR\\Passport',
        'vn.passport' => 'Stdnum\\VN\\Passport',
        'co.passport' => 'Stdnum\\CO\\Passport',
        'sg.passport' => 'Stdnum\\SG\\Passport',
        'nz.passport' => 'Stdnum\\NZ\\Passport',
        'tw.passport' => 'Stdnum\\TW\\Passport',
        'cl.passport' => 'Stdnum\\CL\\Passport',
        'ir.passport' => 'Stdnum\\IR\\Passport',
        'pe.passport' => 'Stdnum\\PE\\Passport',
        'in.aadhaar' => 'Stdnum\\IN\\Aadhaar',
        'id.nik' => 'Stdnum\\ID\\Nik',
        'mx.curp' => 'Stdnum\\MX\\Curp',
        'pk.cnic' => 'Stdnum\\PK\\Cnic',
        'cn.uscc' => 'Stdnum\\CN\\Uscc',
        'sg.uen' => 'Stdnum\\SG\\Uen',
        'kr.brn' => 'Stdnum\\KR\\Brn',
        'tr.vkn' => 'Stdnum\\TR\\Vkn',
        'qa.passport' => 'Stdnum\\QA\\Passport',
        'my.passport' => 'Stdnum\\MY\\Passport',
        'th.passport' => 'Stdnum\\TH\\Passport',
        'za.passport' => 'Stdnum\\ZA\\Passport',
        'ng.passport' => 'Stdnum\\NG\\Passport',
        'ph.passport' => 'Stdnum\\PH\\Passport',
        'pk.passport' => 'Stdnum\\PK\\Passport',
        'az.passport' => 'Stdnum\\AZ\\Passport',
        'kz.passport' => 'Stdnum\\KZ\\Passport',
        'uz.passport' => 'Stdnum\\UZ\\Passport',
        'by.passport' => 'Stdnum\\BY\\Passport',
        'ru.passport' => 'Stdnum\\RU\\Passport',
        'tr.passport' => 'Stdnum\\TR\\Passport',
        'ge.passport' => 'Stdnum\\GE\\Passport',
        'ad.passport' => 'Stdnum\\AD\\Passport',
        'sm.passport' => 'Stdnum\\SM\\Passport',
        'li.passport' => 'Stdnum\\LI\\Passport',
        'al.passport' => 'Stdnum\\AL\\Passport',
        'ba.passport' => 'Stdnum\\BA\\Passport',
        'me.passport' => 'Stdnum\\ME\\Passport',
        'md.passport' => 'Stdnum\\MD\\Passport',
        'ua.passport' => 'Stdnum\\UA\\Passport',
        'rs.passport' => 'Stdnum\\RS\\Passport',
        'no.passport' => 'Stdnum\\NO\\Passport',
        'ch.passport' => 'Stdnum\\CH\\Passport',
        'lv.passport' => 'Stdnum\\LV\\Passport',
        'bg.passport' => 'Stdnum\\BG\\Passport',
        'hr.passport' => 'Stdnum\\HR\\Passport',
        'cz.passport' => 'Stdnum\\CZ\\Passport',
        'sk.passport' => 'Stdnum\\SK\\Passport',
        'gr.passport' => 'Stdnum\\GR\\Passport',
        'at.passport' => 'Stdnum\\AT\\Passport',
        'hu.passport' => 'Stdnum\\HU\\Passport',
        'lu.passport' => 'Stdnum\\LU\\Passport',
        'si.passport' => 'Stdnum\\SI\\Passport',
        'dk.passport' => 'Stdnum\\DK\\Passport',
        'ee.passport' => 'Stdnum\\EE\\Passport',
        'se.passport' => 'Stdnum\\SE\\Passport',
        'lt.passport' => 'Stdnum\\LT\\Passport',
        'cy.passport' => 'Stdnum\\CY\\Passport',
        'ca.passport' => 'Stdnum\CA\Passport',
        'de.passport' => 'Stdnum\DE\Passport',
        'au.passport' => 'Stdnum\AU\Passport',
        'br.passport' => 'Stdnum\BR\Passport',
        'jp.passport' => 'Stdnum\JP\Passport',
        'fr.passport' => 'Stdnum\FR\Passport',
        'it.passport' => 'Stdnum\IT\Passport',
        'br.cnpj' => 'Stdnum\BR\Cnpj',
        'in.gstin' => 'Stdnum\IN\Gstin',
        'in.pan' => 'Stdnum\IN\Pan',
        'mx.rfc' => 'Stdnum\MX\Rfc',
        'br.cpf' => 'Stdnum\BR\Cpf',
        'be.ogm_vcs' => 'Stdnum\BE\OgmVcs',
        'ch.qr_reference' => 'Stdnum\CH\QrReference',
        'global.cfi' => 'Stdnum\Global\Cfi',
        'global.cusip' => 'Stdnum\Global\Cusip',
        'de.wkn' => 'Stdnum\DE\Wkn',
        'global.figi' => 'Stdnum\Global\Figi',
        'ar.cbu' => 'Stdnum\AR\Cbu',
        'ar.cvu' => 'Stdnum\AR\Cvu',
        'global.gln' => 'Stdnum\Global\Gln',
        'global.sscc' => 'Stdnum\Global\Sscc',
        'global.bic' => 'Stdnum\Global\Bic',
        'global.doi' => 'Stdnum\Global\Doi',
        'global.doi' => 'Stdnum\Global\Doi',
        'global.gtin12' => 'Stdnum\Global\Gtin12',
        'global.gtin13' => 'Stdnum\Global\Gtin13',
        'global.gtin14' => 'Stdnum\Global\Gtin14',
        'global.gtin8' => 'Stdnum\Global\Gtin8',
        'global.iban' => 'Stdnum\Global\Iban',
        'global.imei' => 'Stdnum\Global\Imei',
        'global.imeisv' => 'Stdnum\Global\Imeisv',
        'global.isan' => 'Stdnum\Global\Isan',
        'global.visan' => 'Stdnum\Global\Visan',
        'global.isbn10' => 'Stdnum\Global\Isbn10',
        'global.isbn13' => 'Stdnum\Global\Isbn13',
        'global.isin' => 'Stdnum\Global\Isin',
        'global.ismn' => 'Stdnum\Global\Ismn',
        'global.isni' => 'Stdnum\Global\Isni',
        'global.iso6346' => 'Stdnum\Global\Iso6346',
        'global.imo' => 'Stdnum\Global\Imo',
        'global.mic' => 'Stdnum\Global\Mic',
        'global.orcid' => 'Stdnum\Global\Orcid',
        'global.payment_card_pan' => 'Stdnum\Global\PaymentCardPan',
        'global.rf_creditor_reference' => 'Stdnum\Global\RfCreditorReference',
        'global.sedol' => 'Stdnum\Global\Sedol',
        'global.isrc' => 'Stdnum\Global\Isrc',
        'global.issn' => 'Stdnum\Global\Issn',
        'global.iswc' => 'Stdnum\Global\Iswc',
        'global.lei' => 'Stdnum\Global\Lei',
        'ca.gst_hst' => 'Stdnum\CA\GstHst',
        'ca.business_number' => 'Stdnum\CA\BusinessNumber',
        'ca.itn' => 'Stdnum\CA\Itn',
        'ca.ttn' => 'Stdnum\CA\Ttn',
        'ca.sin' => 'Stdnum\CA\Sin',
        'ca.trust_account_number' => 'Stdnum\CA\TrustAccountNumber',
        'au.abn' => 'Stdnum\AU\Abn',
        'au.acn' => 'Stdnum\AU\Acn',
        'au.arbn' => 'Stdnum\AU\Arbn',
        'au.tfn' => 'Stdnum\AU\Tfn',
        'no.d_nummer' => 'Stdnum\NO\DNummer',
        'no.fodselsnummer' => 'Stdnum\NO\Fodselsnummer',
        'no.organisasjonsnummer' => 'Stdnum\NO\Organisasjonsnummer',
        'no.vat' => 'Stdnum\NO\Vat',
        'us.ssn' => 'Stdnum\US\Ssn',
        'us.ein' => 'Stdnum\US\Ein',
        'us.passport' => 'Stdnum\US\Passport',
        'gb.company_number' => 'Stdnum\GB\CompanyNumber',
        'gb.passport' => 'Stdnum\GB\Passport',
        'gb.vat' => 'Stdnum\GB\Vat',
        'gb.nino' => 'Stdnum\GB\Nino',
        'gb.utr' => 'Stdnum\GB\Utr',
        'us.itin' => 'Stdnum\US\Itin',
        'us.rtn' => 'Stdnum\US\Rtn',
        'mx.clabe' => 'Stdnum\MX\Clabe',
        'ch.ahv' => 'Stdnum\CH\Ahv',
        'ch.uid' => 'Stdnum\CH\Uid',
        'ch.vat' => 'Stdnum\CH\Vat',
        'us.atin' => 'Stdnum\US\Atin',
        'at.vat' => 'Stdnum\AT\Vat', 'at.vnr' => 'Stdnum\AT\Vnr',
        'be.bis' => 'Stdnum\BE\Bis', 'be.rrn' => 'Stdnum\BE\Rrn', 'be.vat' => 'Stdnum\BE\Vat',
        'bg.egn' => 'Stdnum\BG\Egn', 'bg.vat' => 'Stdnum\BG\Vat', 'cy.vat' => 'Stdnum\CY\Vat',
        'cz.ico' => 'Stdnum\\CZ\\Ico',
        'cz.rc' => 'Stdnum\CZ\Rc', 'cz.vat' => 'Stdnum\CZ\Vat',
        'de.id_nr' => 'Stdnum\DE\IdNr', 'de.vat' => 'Stdnum\DE\Vat',
        'dk.cpr' => 'Stdnum\DK\Cpr', 'dk.vat' => 'Stdnum\DK\Vat',
        'ee.registrikood' => 'Stdnum\\EE\\Registrikood',
        'ee.isikukood' => 'Stdnum\EE\Isikukood', 'ee.vat' => 'Stdnum\EE\Vat',
        'es.dni' => 'Stdnum\ES\Dni', 'es.vat' => 'Stdnum\ES\Vat', 'eu.eori' => 'Stdnum\EU\Eori', 'eu.vat' => 'Stdnum\EU\Vat',
        'fi.ytunnus' => 'Stdnum\FI\Ytunnus', 'fi.hetu' => 'Stdnum\FI\Hetu', 'fi.vat' => 'Stdnum\FI\Vat',
        'fr.nir' => 'Stdnum\FR\Nir', 'fr.siren' => 'Stdnum\FR\Siren', 'fr.siret' => 'Stdnum\FR\Siret', 'fr.vat' => 'Stdnum\FR\Vat',
        'gr.amka' => 'Stdnum\GR\Amka', 'gr.vat' => 'Stdnum\GR\Vat', 'hr.vat' => 'Stdnum\HR\Vat',
        'hu.adoazonosito' => 'Stdnum\HU\Adoazonosito', 'hu.vat' => 'Stdnum\HU\Vat',
        'ie.pps' => 'Stdnum\IE\Pps', 'ie.vat' => 'Stdnum\IE\Vat',
        'it.codice_fiscale' => 'Stdnum\IT\CodiceFiscale\CodiceFiscale', 'it.partita_iva' => 'Stdnum\IT\PartitaIva\PartitaIva',
        'lt.asmens_kodas' => 'Stdnum\LT\AsmensKodas', 'lt.vat' => 'Stdnum\LT\Vat',
        'lu.legal_matricule' => 'Stdnum\LU\LegalMatricule', 'lu.matricule' => 'Stdnum\LU\Matricule', 'lu.vat' => 'Stdnum\LU\Vat',
        'lv.personas_kods' => 'Stdnum\LV\PersonasKods', 'lv.vat' => 'Stdnum\LV\Vat',
        'mt.identity_card' => 'Stdnum\MT\IdentityCard', 'mt.vat' => 'Stdnum\MT\Vat',
        'nl.bsn' => 'Stdnum\NL\Bsn', 'nl.vat' => 'Stdnum\NL\Vat',
        'pl.regon' => 'Stdnum\PL\Regon', 'pl.pesel' => 'Stdnum\PL\Pesel\Pesel', 'pl.vat' => 'Stdnum\PL\Vat', 'pt.vat' => 'Stdnum\PT\Vat',
        'ro.cnp' => 'Stdnum\RO\Cnp\Cnp', 'ro.nif' => 'Stdnum\RO\Nif', 'ro.passport' => 'Stdnum\RO\Passport', 'ro.vat' => 'Stdnum\RO\Vat',
        'se.orgnr' => 'Stdnum\SE\Orgnr', 'se.personnummer' => 'Stdnum\SE\Personnummer', 'se.samordningsnummer' => 'Stdnum\SE\Samordningsnummer', 'se.vat' => 'Stdnum\SE\Vat',
        'si.maticna' => 'Stdnum\\SI\\Maticna',
        'si.emso' => 'Stdnum\SI\Emso', 'si.vat' => 'Stdnum\SI\Vat', 'sk.rc' => 'Stdnum\SK\Rc', 'sk.vat' => 'Stdnum\SK\Vat',
        'nl.passport' => 'Stdnum\\NL\\Passport',
        'ie.passport' => 'Stdnum\\IE\\Passport',
        'pl.passport' => 'Stdnum\\PL\\Passport',
        'es.passport' => 'Stdnum\\ES\\Passport',
        'fi.passport' => 'Stdnum\\FI\\Passport',
        'pt.passport' => 'Stdnum\\PT\\Passport',
        'be.passport' => 'Stdnum\\BE\\Passport',
    ];
    // Manifest discovery is sorted by source path/class spelling. The mixed-case
    // Global namespace follows GR, independently of lowercase stable-ID order.
    asort($ids);

    return $ids;
}

it('pins every stable external ID and exact registered class', function (): void {
    $expected = registeredIdentifierIds();
    $actual = array_column(Registry::all(), 'class', 'id');
    expect($actual)->toBe($expected);
    foreach ($expected as $id => $class) {
        expect(Registry::resolve($id)['class'])->toBe($class)
            ->and(Registry::resolve(strtoupper($id)))->toBe(Registry::resolve($class))
            ->and(Registry::resolve('\\'.$class)['id'])->toBe($id)
            ->and(Registry::idFor($class))->toBe($id);
    }
});

it('rejects unsafe unknown aliases and malformed selectors before autoloading', function (): void {
    // Load the registry's own table reader before observing selector-triggered loads.
    Registry::all();
    $attempts = [];
    $loader = static function (string $class) use (&$attempts): void {
        $attempts[] = $class;
    };
    $accepted = [];
    $rejected = 0;
    spl_autoload_register($loader, true, true);
    class_exists('Stdnum\\Unregistered\\AutoloadControl');
    $loaderWorks = $attempts === ['Stdnum\\Unregistered\\AutoloadControl'];
    $attempts = [];
    try {
        foreach (['', 'ro.cui', 'ro.cif', 'it.vat', 'Vat', 'CNP', 'ro/cnp', '../src/RO/Cnp/Cnp.php', 'php://filter', 'strtolower', 'stdnum\\RO\\Cnp\\Cnp', 'Stdnum\\Unregistered\\Trap', '\\\\Stdnum\\RO\\Cnp\\Cnp', "ro.cnp\0", 'rö.cnp', str_repeat('a', 257)] as $selector) {
            try {
                Registry::resolve($selector);
                $accepted[] = $selector;
            } catch (InvalidArgumentException) {
                $rejected++;
            }
        }
        try {
            Registry::idFor('Stdnum\\Unregistered\\Trap');
            $accepted[] = 'unregistered class';
        } catch (InvalidArgumentException) {
            $rejected++;
        }
    } finally {
        spl_autoload_unregister($loader);
    }
    expect($loaderWorks)->toBeTrue()->and($accepted)->toBe([])->and($attempts)->toBe([])->and($rejected)->toBe(17);
});

it('keeps ID and class selectors apart after an earlier lookup', function (): void {
    $entry = Registry::resolve('ro.cnp');

    expect(Registry::resolve('RO.CNP'))->toBe($entry)
        ->and(Registry::resolve('\\Stdnum\\RO\\Cnp\\Cnp'))->toBe($entry)
        ->and(Registry::idFor('Stdnum\\RO\\Cnp\\Cnp'))->toBe('ro.cnp')
        // An ID is not a class name, not even one that has just been found.
        ->and(fn () => Registry::idFor('ro.cnp'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Registry::resolve('\\ro.cnp'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Registry::resolve('stdnum\\ro\\cnp\\cnp'))->toThrow(InvalidArgumentException::class);
});

it('forgets found entries when the registry is flushed', function (): void {
    Registry::resolve('ro.cnp');
    Registry::idFor('Stdnum\\RO\\Cnp\\Cnp');
    Registry::flush();
    // Use an empty process-local manifest. Pest resets it before every test.
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, []);

    expect(fn () => Registry::resolve('ro.cnp'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Registry::idFor('Stdnum\\RO\\Cnp\\Cnp'))->toThrow(InvalidArgumentException::class);
});

it('reads the manifest again after a flush', function (): void {
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, []);
    Registry::flush();

    expect(Registry::resolve('ro.cnp')['class'])->toBe('Stdnum\\RO\\Cnp\\Cnp');
});

it('does not remember a name that it does not know', function (): void {
    foreach (['ro.unknown', 'Stdnum\\RO\\Unknown'] as $name) {
        expect(fn () => Registry::resolve($name))->toThrow(InvalidArgumentException::class)
            ->and(fn () => Registry::idFor($name))->toThrow(InvalidArgumentException::class);
    }

    expect((new ReflectionProperty(Registry::class, 'found'))->getValue())->toBeNull();
});

it('lists the entries of every country in registry order, also when it is asked again', function (): void {
    $expected = [];
    foreach (Registry::all() as $entry) {
        if ($entry['iso'] !== null) {
            $expected[$entry['iso']][] = $entry;
        }
    }

    // Ask for every country before repeating any, so entries kept under a wrong country would show.
    foreach (['first', 'second'] as $lookup) {
        foreach (Iso::cases() as $iso) {
            expect(Registry::byIso($iso))->toBe($expected[$iso->value] ?? [], "{$lookup} lookup of {$iso->value}");
        }
    }
});

it('walks the manifest once for each country until the registry is flushed', function (): void {
    $entries = Registry::byIso(Iso::RO);
    $manifest = new ReflectionProperty(Registry::class, 'entries');
    // Use an empty process-local manifest. Pest resets it before every test.
    $manifest->setValue(null, []);

    expect($entries)->not->toBeEmpty()
        ->and(Registry::byIso(Iso::RO))->toBe($entries)
        ->and(Registry::byIso(Iso::FR))->toBe([]);

    Registry::flush();
    $manifest->setValue(null, []);
    expect(Registry::byIso(Iso::RO))->toBe([]);
});

it('answers a repeated lookup without walking the manifest again', function (): void {
    $vat = Vat::parse('RO11111110');
    $read = static fn (): array => [Registry::resolve('ro.vat'), Registry::idFor(Vat::class), $vat->kinds(), (new IdentifierPresenter())->present($vat)];
    $first = $read();
    // Use an empty process-local manifest. Pest resets it before every test.
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, []);

    expect($read())->toBe($first);
});

it('applies the 256-byte lookup limit even to registered classes', function (): void {
    $generator = new ManifestGenerator();
    $class = str_pad('Stdnum\\DE\\Boundary', 256, 'a');
    $longer = $class.'a';
    $atLimit = $generator->entryFor($class, new NumberType(Iso::DE, Kind::Tax, 'Boundary', id: 'de.boundary'));
    $overLimit = $generator->entryFor($longer, new NumberType(Iso::DE, Kind::Tax, 'Longer', id: 'de.longer'));
    // Use generated entries in the process-local manifest. Pest resets it before every test.
    (new ReflectionProperty(Registry::class, 'entries'))->setValue(null, [$atLimit, $overLimit]);

    expect(Registry::resolve('de.longer'))->toBe($overLimit)
        ->and(fn () => Registry::resolve($longer))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Registry::resolve('\\'.$class))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Registry::idFor($longer))->toThrow(InvalidArgumentException::class)
        ->and(Registry::resolve($class))->toBe($atLimit)
        ->and(Registry::idFor($class))->toBe('de.boundary');
});

it('supports an explicit stable ID and rejects malformed metadata', function (): void {
    $generator = new ManifestGenerator();
    expect($generator->entryFor('Stdnum\\DE\\Renamed', new NumberType(Iso::DE, Kind::Tax, 'Renamed', id: 'de.id_nr'))['id'])->toBe('de.id_nr');
    $longest = str_pad('de.', 256, 'a');
    expect($generator->entryFor('Stdnum\\DE\\Renamed', new NumberType(Iso::DE, Kind::Tax, 'Renamed', id: $longest))['id'])->toBe($longest);
    foreach (['', 'DE.id_nr', 'de.IdNr', 'de.bad__id', 'de.bad-id', 'vat', 'pl.id_nr', $longest.'a'] as $id) {
        expect(fn () => $generator->entryFor('Stdnum\\DE\\Renamed', new NumberType(Iso::DE, Kind::Tax, 'Renamed', id: $id)))->toThrow(InvalidArgumentException::class);
    }
});

it('refuses duplicate generated IDs and classes', function (): void {
    $generator = new ManifestGenerator();
    foreach (['duplicate-id', 'duplicate-class'] as $scenario) {
        $root = sys_get_temp_dir().'/stdnum-registry-'.bin2hex(random_bytes(8));
        mkdir($root.'/FixtureIds', 0777, true);
        $one = $scenario === 'duplicate-id' ? 'FixtureIds\\First' : 'FixtureIds\\SameClass';
        $two = $scenario === 'duplicate-id' ? 'FixtureIds\\Second' : 'FixtureIds\\sameclass';
        // SameClass and sameclass derive different IDs but denote the same PHP class.
        $id = $scenario === 'duplicate-id' ? ', id: "de.duplicate"' : '';
        $files = [];
        foreach ([$one, $two] as $name) {
            $basename = substr($name, (int) strrpos($name, '\\') + 1);
            $file = $root.'/'.str_replace('\\', '/', $name).'.php';
            $files[] = $file;
            file_put_contents($file, '<?php namespace Stdnum\\FixtureIds; #[\\Stdnum\\Attribute\\NumberType(\\Stdnum\\Iso::DE, \\Stdnum\\Kind::Tax, "Fixture"'.$id.')] final class '.$basename.' {}');
        }
        $loader = static function (string $class) use ($root): void {
            if (str_starts_with(strtolower($class), 'stdnum\\fixtureids\\')) {
                require $root.'/'.str_replace('\\', '/', substr($class, 7)).'.php';
            }
        };
        spl_autoload_register($loader, true, true);
        try {
            expect(fn () => $generator->generate($root))->toThrow(InvalidArgumentException::class);
        } finally {
            spl_autoload_unregister($loader);
            foreach ($files as $file) {
                unlink($file);
            }
            rmdir($root.'/FixtureIds');
            rmdir($root);
        }
    }
});

it('discovers number metadata through PHP import aliases and grouped attributes', function (): void {
    $root = sys_get_temp_dir().'/stdnum-metadata-'.bin2hex(random_bytes(8));
    mkdir($root.'/MetadataFixtures', 0777, true);
    $files = [
        'AliasType' => '<?php namespace Stdnum\\MetadataFixtures; use Stdnum\\Attribute\\NumberType as Identifier; #[Identifier(iso: \\Stdnum\\Iso::DE, kind: \\Stdnum\\Kind::Tax, name: "Alias")] final class AliasType {}',
        'GroupedType' => '<?php namespace Stdnum\\MetadataFixtures; #[\\AllowDynamicProperties, \\Stdnum\\Attribute\\NumberType(iso: \\Stdnum\\Iso::DE, kind: \\Stdnum\\Kind::Tax, name: "Grouped")] final class GroupedType {}',
        'Excluded' => '<?php namespace Stdnum\\MetadataFixtures; final class Excluded {}',
        'Procedural' => '<?php namespace Stdnum\\MetadataFixtures; use Stdnum\\Attribute\\NumberType; final class DifferentName {}',
    ];
    foreach ($files as $class => $source) {
        file_put_contents($root.'/MetadataFixtures/'.$class.'.php', $source);
    }
    $attempts = [];
    $loader = static function (string $class) use ($root, &$attempts): void {
        if (str_starts_with($class, 'Stdnum\\MetadataFixtures\\')) {
            $attempts[] = $class;
            require $root.'/'.str_replace('\\', '/', substr($class, 7)).'.php';
        }
    };
    spl_autoload_register($loader, true, true);
    try {
        $entries = (new ManifestGenerator())->generate($root);
        expect(array_column($entries, 'class'))->toBe(['Stdnum\\MetadataFixtures\\AliasType', 'Stdnum\\MetadataFixtures\\GroupedType'])
            ->and(array_column($entries, 'id'))->toBe(['de.alias_type', 'de.grouped_type'])
            ->and($attempts)->toBe(['Stdnum\\MetadataFixtures\\AliasType', 'Stdnum\\MetadataFixtures\\GroupedType']);
    } finally {
        spl_autoload_unregister($loader);
        foreach (array_keys($files) as $class) {
            unlink($root.'/MetadataFixtures/'.$class.'.php');
        }
        rmdir($root.'/MetadataFixtures');
        rmdir($root);
    }
});

it('skips unreadable source files and directories after their filesystem warnings', function (): void {
    $root = sys_get_temp_dir().'/stdnum-scan-'.bin2hex(random_bytes(8));
    mkdir($root);
    mkdir($root.'/Blocked');
    mkdir($root.'/DE');
    // The class exists on the autoload path, but this source cannot establish its metadata.
    $unreadable = $root.'/DE/Vat.php';
    symlink($root.'/missing.php', $unreadable);
    chmod($root.'/Blocked', 0o000);

    try {
        // A privileged account can list the restricted directory, but the dangling link fails for everyone.
        $expectedWarnings = is_readable($root.'/Blocked') ? ['file_get_contents'] : ['scandir', 'file_get_contents'];
        $warnings = [];
        $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$warnings, &$previous): bool {
            $source = strstr($message, '(', true);
            $warnings[] = $source;
            if (in_array($source, ['scandir', 'file_get_contents'], true)) {
                return true;
            }

            return $previous !== null && $previous($level, $message, $file, $line) !== false;
        }, E_WARNING);
        try {
            $entries = (new ManifestGenerator())->generate($root);
        } finally {
            restore_error_handler();
        }
        expect($entries)->toBe([])
            ->and(array_unique($warnings))->toEqualCanonicalizing($expectedWarnings);
    } finally {
        chmod($root.'/Blocked', 0o700);
        unlink($unreadable);
        rmdir($root.'/DE');
        rmdir($root.'/Blocked');
        rmdir($root);
    }
});

it('generates the complete core manifest without loading optional integration classes', function (): void {
    $code = <<<'PHP'
        $root = $argv[1];
        $attempts = [];
        spl_autoload_register(static function (string $class) use ($root, &$attempts): void {
            foreach (['Illuminate\\', 'Symfony\\', 'Doctrine\\', 'Stdnum\\Laravel\\', 'Stdnum\\Symfony\\', 'Stdnum\\RO\\Cnp\\Symfony\\'] as $prefix) {
                if (str_starts_with($class, $prefix)) {
                    $attempts[] = $class;
                    throw new RuntimeException('Optional integration autoload was attempted.');
                }
            }
            if (str_starts_with($class, 'Stdnum\\')) {
                $path = $root.'/src/'.str_replace('\\', '/', substr($class, 7)).'.php';
                if (is_file($path)) { require $path; }
            }
        });
        $entries = (new Stdnum\Registry\ManifestGenerator)->generate($root.'/src');
        echo json_encode(['count' => count($entries), 'optional_attempts' => $attempts], JSON_THROW_ON_ERROR);
        PHP;
    $process = proc_open([PHP_BINARY, '-r', $code, dirname(__DIR__, 2)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    expect(is_resource($process))->toBeTrue();
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    expect($status)->toBe(0)->and($errors)->toBe('')
        ->and(json_decode($output, true, 512, JSON_THROW_ON_ERROR))->toBe(['count' => count(Registry::all()), 'optional_attempts' => []]);
});
