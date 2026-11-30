<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Iso;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum as Numbers;

it('registers the geographic IDs without EU VAT delegation or aliases', function (): void {
    $expected = [
        'ad.codi_postal' => Stdnum\AD\CodiPostal::class,
        'ad.nrt' => Stdnum\AD\Nrt::class,
        'ad.passport' => Stdnum\AD\Passport::class,
        'al.kodi_postar' => Stdnum\AL\KodiPostar::class,
        'al.nipt' => Stdnum\AL\Nipt::class, 'al.passport' => Stdnum\AL\Passport::class,
        'au.abn' => Stdnum\AU\Abn::class, 'au.acn' => Stdnum\AU\Acn::class, 'au.arbn' => Stdnum\AU\Arbn::class, 'au.bsb' => Stdnum\AU\Bsb::class, 'au.passport' => Stdnum\AU\Passport::class, 'au.postcode' => Stdnum\AU\Postcode::class, 'au.tfn' => Stdnum\AU\Tfn::class,
        'ba.jib' => Stdnum\BA\Jib::class,
        'ba.jmbg' => Stdnum\BA\Jmbg::class,
        'ba.passport' => Stdnum\BA\Passport::class,
        'ba.postanski_broj' => Stdnum\BA\PostanskiBroj::class,
        'ba.vat' => Stdnum\BA\Vat::class,
        'by.passport' => Stdnum\BY\Passport::class, 'by.postcode' => Stdnum\BY\Postcode::class, 'by.unp' => Stdnum\BY\Unp::class,
        'ca.bc_phn' => Stdnum\CA\BcPhn::class,
        'ca.bc_pst' => Stdnum\CA\BcPst::class,
        'ca.business_number' => Stdnum\CA\BusinessNumber::class, 'ca.gst_hst' => Stdnum\CA\GstHst::class,
        'ca.itn' => Stdnum\CA\Itn::class, 'ca.passport' => Stdnum\CA\Passport::class, 'ca.postal_code' => Stdnum\CA\PostalCode::class, 'ca.qst' => Stdnum\CA\Qst::class,
        'ca.sin' => Stdnum\CA\Sin::class,
        'ca.trust_account_number' => Stdnum\CA\TrustAccountNumber::class, 'ca.ttn' => Stdnum\CA\Ttn::class,
        'ch.ahv' => Stdnum\CH\Ahv::class, 'ch.passport' => Stdnum\CH\Passport::class, 'ch.plz' => Stdnum\CH\Plz::class, 'ch.qr_reference' => Stdnum\CH\QrReference::class, 'ch.uid' => Stdnum\CH\Uid::class, 'ch.vat' => Stdnum\CH\Vat::class,
        'gb.company_number' => Stdnum\GB\CompanyNumber::class, 'gb.nhs' => Stdnum\GB\Nhs::class, 'gb.nino' => Stdnum\GB\Nino::class,
        'gb.passport' => Stdnum\GB\Passport::class,
        'gb.postcode' => Stdnum\GB\Postcode::class, 'gb.sort_code' => Stdnum\GB\SortCode::class, 'gb.upn' => Stdnum\GB\Upn::class,
        'gb.utr' => Stdnum\GB\Utr::class, 'gb.vat' => Stdnum\GB\Vat::class,
        'ge.nid' => Stdnum\GE\Nid::class,
        'ge.passport' => Stdnum\GE\Passport::class,
        'ge.postcode' => Stdnum\GE\Postcode::class,
        'li.passport' => Stdnum\LI\Passport::class,
        'li.peid' => Stdnum\LI\Peid::class,
        'me.jmbg' => Stdnum\ME\Jmbg::class, 'me.passport' => Stdnum\ME\Passport::class, 'me.pib' => Stdnum\ME\Pib::class,
        'me.postanski_broj' => Stdnum\ME\PostanskiBroj::class,
        'mx.clabe' => Stdnum\MX\Clabe::class, 'mx.codigo_postal' => Stdnum\MX\CodigoPostal::class, 'mx.curp' => Stdnum\MX\Curp::class, 'mx.passport' => Stdnum\MX\Passport::class, 'mx.rfc' => Stdnum\MX\Rfc::class,
        'no.d_nummer' => Stdnum\NO\DNummer::class, 'no.fodselsnummer' => Stdnum\NO\Fodselsnummer::class,
        'no.kontonummer' => Stdnum\NO\Kontonummer::class,
        'no.organisasjonsnummer' => Stdnum\NO\Organisasjonsnummer::class,
        'no.passport' => Stdnum\NO\Passport::class,
        'no.postnummer' => Stdnum\NO\Postnummer::class,
        'no.vat' => Stdnum\NO\Vat::class,
        'ru.inn' => Stdnum\RU\Inn::class, 'ru.ogrn' => Stdnum\RU\Ogrn::class, 'ru.passport' => Stdnum\RU\Passport::class,
        'ru.postcode' => Stdnum\RU\Postcode::class,
        'sm.coe' => Stdnum\SM\Coe::class,
        'sm.passport' => Stdnum\SM\Passport::class,
        'tr.mersis' => Stdnum\TR\Mersis::class, 'tr.passport' => Stdnum\TR\Passport::class, 'tr.posta_kodu' => Stdnum\TR\PostaKodu::class, 'tr.tckimlik' => Stdnum\TR\TcKimlik::class, 'tr.vkn' => Stdnum\TR\Vkn::class,
        'us.atin' => Stdnum\US\Atin::class, 'us.cage' => Stdnum\US\Cage::class, 'us.ein' => Stdnum\US\Ein::class,
        'us.itin' => Stdnum\US\Itin::class, 'us.mbi' => Stdnum\US\Mbi::class, 'us.naics_2022' => Stdnum\US\Naics2022::class, 'us.npi' => Stdnum\US\Npi::class, 'us.passport' => Stdnum\US\Passport::class, 'us.ptin' => Stdnum\US\Ptin::class, 'us.rtn' => Stdnum\US\Rtn::class, 'us.ssn' => Stdnum\US\Ssn::class, 'us.uei' => Stdnum\US\Uei::class, 'us.zip_code' => Stdnum\US\ZipCode::class,
    ];
    $actual = [];
    foreach ([Iso::AD, Iso::AL, Iso::AU, Iso::BA, Iso::BY, Iso::CA, Iso::CH, Iso::GB, Iso::GE, Iso::LI, Iso::ME, Iso::MX, Iso::NO, Iso::RU, Iso::SM, Iso::TR, Iso::US] as $iso) {
        foreach (Registry::byIso($iso) as $entry) {
            $actual[$entry['id']] = $entry['class'];
        }
    }
    ksort($actual);
    expect($actual)->toBe($expected)
        ->and(array_column(Registry::byIso(Iso::CA), 'id'))->toBe(['ca.bc_phn', 'ca.bc_pst', 'ca.business_number', 'ca.gst_hst', 'ca.itn', 'ca.passport', 'ca.postal_code', 'ca.qst', 'ca.sin', 'ca.trust_account_number', 'ca.ttn']);
    foreach ($expected as $id => $class) {
        expect(Registry::resolve($id)['class'])->toBe($class)
            ->and(Registry::idFor($class))->toBe($id)
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, Fakeable::class, true))->toBe($id !== 'ch.ahv');
    }
    foreach (['uk.nino', 'no.mva', 'au.vat', 'ch.mwst'] as $alias) {
        expect(fn () => Registry::resolve($alias))->toThrow(InvalidArgumentException::class);
    }
});

it('preserves separate ACN and ARBN candidate identities and their actual checksum depth', function (): void {
    $candidates = iterator_to_array(Numbers::detect('010000003', Scope::country(Iso::AU)));
    expect(array_map(fn ($candidate): string => $candidate->id, $candidates))->toBe([Stdnum\AU\Acn::class, Stdnum\AU\Arbn::class]);
    foreach ($candidates as $candidate) {
        expect($candidate->confidence())->toBe(1);
    }
});

it('detects every new exact class from its independent specimen including validator-only AHV', function (): void {
    $fixtures = Stdnum\Tests\Integration\Fixtures\IdentifierSamples::all();
    $ids = ['au.abn', 'au.acn', 'au.arbn', 'ch.ahv', 'gb.nino', 'no.organisasjonsnummer', 'us.atin', 'us.ein', 'us.itin', 'us.ssn'];
    $checksummed = ['au.abn', 'au.acn', 'au.arbn', 'ch.ahv', 'no.organisasjonsnummer'];
    $executed = [];
    foreach ($ids as $id) {
        $entry = Registry::resolve($id);
        $class = $entry['class'];
        $sample = $fixtures[$class]['canonical'];
        $matches = array_values(array_filter(iterator_to_array(Numbers::detect($sample, Scope::country(Iso::from(strtoupper(explode('.', $id)[0]))))), static fn ($candidate): bool => $candidate->id === $class));
        expect($matches)->toHaveCount(1);
        $candidate = $matches[0];
        expect($candidate->parsed::class)->toBe($class)
            ->and($candidate->parsed->compact())->toBe($sample)
            ->and($candidate->corroborations)->toBe(in_array($id, $checksummed, true) ? [Stdnum\Contract\Corroboration::Checksum] : [])
            ->and($candidate->broadScan)->toBeFalse();
        $executed[] = $id;
    }
    expect($executed)->toBe($ids);
});
