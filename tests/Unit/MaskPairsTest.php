<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;

/*
 * Two people whose numbers differ in one fact must look the same behind the mask. All
 * numbers are synthetic and valid. The two numbers of a pair differ in the named fact and,
 * where the scheme has them, in the control characters that follow from it.
 */

it('shows the same mask for two people', function (string $type, string $masked, string $first, string $second): void {
    $codec = new IdentifierCodec($type, now: new DateTimeImmutable('2026-06-15 UTC'));
    $presenter = new IdentifierPresenter();
    expect($first)->not->toBe($second);
    foreach ([$first, $second] as $value) {
        $identifier = $codec->parse($value);
        expect($identifier->value())->toBe($value)
            ->and($presenter->present($identifier, 'masked'))->toBe($masked);
        $format = (new ReflectionMethod($identifier, 'format'))->getParameters()[0]->getType()->getName();
        expect($identifier->format(constant($format.'::Masked')))->toBe($masked);
        if (method_exists($identifier, 'mask')) {
            expect($identifier->mask())->toBe($masked);
        }
    }
})->with([
    'ro.cnp, woman or man' => ['ro.cnp', '*************', '2780805408800', '1780805408809'],
    'ro.cnp, born in the 1800s or the 1900s' => ['ro.cnp', '*************', '4211125017024', '2211125017020'],
    'ro.cnp, foreign resident or citizen' => ['ro.cnp', '*************', '8610123010992', '2610123010991'],
    'ro.cnp, county' => ['ro.cnp', '*************', '8721004402501', '8721004122502'],
    'ro.cnp, year of birth' => ['ro.cnp', '*************', '7390210012341', '7200210012341'],
    'ro.cnp, month of birth' => ['ro.cnp', '*************', '4390718129498', '4390318129493'],
    'ro.cnp, day of birth' => ['ro.cnp', '*************', '3020201401790', '3020207401797'],
    'pl.pesel, man or woman' => ['pl.pesel', '***********', '89030434634', '89030434627'],
    'pl.pesel, century' => ['pl.pesel', '***********', '90052352248', '90852352242'],
    'pl.pesel, year of birth' => ['pl.pesel', '***********', '96080118740', '70080118740'],
    'pl.pesel, day of birth' => ['pl.pesel', '***********', '58822246991', '58820446997'],
    'it.codice_fiscale, man or woman' => ['it.codice_fiscale', '****************', 'BNCLRA35M03Z404N', 'BNCLRA35M43Z404R'],
    'it.codice_fiscale, year of birth' => ['it.codice_fiscale', '****************', 'BNCLRA15A18Z404C', 'BNCLRA02A18Z404A'],
    'it.codice_fiscale, month of birth' => ['it.codice_fiscale', '****************', 'VRDGPP94T50Z404Q', 'VRDGPP94C50Z404H'],
    'it.codice_fiscale, day of birth' => ['it.codice_fiscale', '****************', 'VRDGPP22P05Z404U', 'VRDGPP22P04Z404Q'],
    'it.codice_fiscale, place of birth' => ['it.codice_fiscale', '****************', 'BNCLRA72C65Z404T', 'BNCLRA72C65H501W'],
    'it.codice_fiscale, name' => ['it.codice_fiscale', '****************', 'BNCLRA10D16Z404Z', 'RSSMRA10D16Z404U'],
    'ee.isikukood, woman or man' => ['ee.isikukood', '***********', '24912174910', '14912174914'],
    'ee.isikukood, century' => ['ee.isikukood', '***********', '14404149364', '34404149366'],
    'lt.asmens_kodas, man or woman' => ['lt.asmens_kodas', '***********', '31909183162', '41909183163'],
    'lt.asmens_kodas, century' => ['lt.asmens_kodas', '***********', '27506271859', '47506271850'],
    'lv.personas_kods, century' => ['lv.personas_kods', '***********', '06120729654', '06120719659'],
    'lv.vat, century of an individual' => ['lv.vat', '***********', '17118917342', '17118907347'],
    'fi.hetu, man or woman' => ['fi.hetu', '***********', '251076-299E', '251076-298D'],
    'fi.hetu, century' => ['fi.hetu', '***********', '180762-5544', '180762+5544'],
    'se.personnummer, man or woman' => ['se.personnummer', '************', '201201029277', '201201029269'],
    'se.samordningsnummer, man or woman' => ['se.samordningsnummer', '************', '193009832555', '193009832548'],
    'se.vat, man or woman as sole trader' => ['se.vat', '************', '860927135101', '860927134401'],
    'no.fodselsnummer, day of birth' => ['no.fodselsnummer', '***********', '11115419449', '08115419421'],
    'no.d_nummer, day of birth' => ['no.d_nummer', '***********', '44069128103', '62069128179'],
    'dk.cpr, woman or man' => ['dk.cpr', '**********', '0407258508', '0407258509'],
    'dk.cpr, century' => ['dk.cpr', '**********', '2510650252', '2510655252'],
    'be.rrn, woman or man' => ['be.rrn', '***********', '36071959825', '36071959924'],
    'be.bis, man or woman' => ['be.bis', '***********', '46410217944', '46410217845'],
    'fr.nir, woman or man' => ['fr.nir', '***************', '226056912364475', '126056912364428'],
    'fr.nir, place of birth' => ['fr.nir', '***************', '178116912347573', '178112A00447546'],
    'at.vnr, year of birth' => ['at.vnr', '**********', '3976270153', '3975270186'],
    'bg.egn, woman or man' => ['bg.egn', '**********', '8729285378', '8729285362'],
    'bg.vat, woman or man as sole trader' => ['bg.vat', '**********', '2552012117', '2552012101'],
    'cz.rc, man or woman' => ['cz.rc', '*********', '230525871', '235525871'],
    'cz.vat, man or woman as sole trader' => ['cz.vat', '*********', '200617235', '205617235'],
    'sk.rc, man or woman' => ['sk.rc', '*********', '410920984', '415920984'],
    'gr.amka, year of birth' => ['gr.amka', '***********', '24085603421', '24088203427'],
    'hu.adoazonosito, year of birth' => ['hu.adoazonosito', '**********', '8423701840', '8237421841'],
    'lu.matricule, year of birth' => ['lu.matricule', '*************', '1977022356196', '1937022356180'],
    'si.emso, woman or man' => ['si.emso', '*************', '1312993105029', '1312993100027'],
    'si.emso, region of birth' => ['si.emso', '*************', '1608960504129', '1608960104120'],
    'ca.sin, resident or temporary resident' => ['ca.sin', '*********', '111516472', '911516474'],
    'es.dni, citizen or foreigner' => ['es.dni', '*********', '90681099B', 'X0681099T'],
    'es.vat, foreigner or citizen as sole trader' => ['es.vat', '*********', 'X2605944K', '42605944P'],
    'ie.pps, suffix' => ['ie.pps', '*********', '1707684EB', '1707684SA'],
    'mt.identity_card, series' => ['mt.identity_card', '********', '6570301P', '6570301B'],
    'us.ssn, area of issue' => ['us.ssn', '*********', '123070043', '433070043'],
    // An Italian VAT number keeps its control digit, not the office that issued it.
    'it.partita_iva, issuing office' => ['it.partita_iva', '**********1', '01381950151', '01381950581'],
    // The last characters of these accounts are not only a serial.
    'global.iban, man or woman as Swedish holder' => ['global.iban', 'SE**********************', 'SE4330000000001201029277', 'SE6530000000001201029269'],
    'global.iban, man or woman as Polish taxpayer' => ['global.iban', 'PL**************************', 'PL61101000712221890304346340', 'PL11101000712221890304346270'],
    'global.iban, identity number of an Icelandic holder' => ['global.iban', 'IS************************', 'IS100159260076541111111111', 'IS600159260076542222222222'],
    'global.iban, kind and holder of a Brazilian account' => ['global.iban', 'BR***************************', 'BR1800360305000010009795493C1', 'BR7000360305000010009795493P2'],
    'global.iban, currency of a Mauritian account' => ['global.iban', 'MU****************************', 'MU17BOMM0101101030300200000MUR', 'MU68BOMM0101101030300200000USD'],
    'global.iban, currency of a Seychelles account' => ['global.iban', 'SC*****************************', 'SC18SSCB11010000000000001497USD', 'SC68SSCB11010000000000001497EUR'],
]);
