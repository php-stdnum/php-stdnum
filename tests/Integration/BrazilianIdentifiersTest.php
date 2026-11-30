<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BR\Cnpj;
use Stdnum\BR\CnpjFormat;
use Stdnum\BR\Cpf;
use Stdnum\BR\CpfFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers independent Brazilian personal and company identities without VAT aliases', function (): void {
    foreach ([['br.cpf', Cpf::class, Kind::Person, ['person', 'tax']], ['br.cnpj', Cnpj::class, Kind::Company, ['company', 'tax', 'person']]] as [$id, $class, $kind, $kinds]) {
        expect(class_exists($class))->toBeTrue();
        $entry = Registry::resolve($id);
        expect($entry['class'])->toBe($class)->and($entry['iso'])->toBe('BR')
            ->and(Registry::idFor($class))->toBe($id)->and(Registry::resolve($class))->toBe($entry)
            ->and(Registry::kindsOf($entry))->toBe($kinds)
            ->and($class::corroboration())->toBe([Corroboration::Checksum])
            ->and(is_a($class, Fakeable::class, true))->toBeTrue()
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse()
            ->and(array_column(Scope::kind($kind)->resolve(), 'class'))->toContain($class);
    }
    expect(array_column(Scope::country(Iso::BR)->resolve(), 'class'))->toBe([\Stdnum\BR\Cep::class, Cnpj::class, Cpf::class, \Stdnum\BR\Nis::class, \Stdnum\BR\Passport::class]);
});

it('keeps synthetic CPF zeros and masking through the generic codec and presenter', function (): void {
    expect(class_exists(Cpf::class))->toBeTrue();
    // Independent RFB ascending equations: first9=>9; second89=>1.
    $codec = new IdentifierCodec('br.cpf');
    $number = $codec->parse('000.000.001-91');
    $presenter = new IdentifierPresenter();
    expect($number)->toBeInstanceOf(Cpf::class)->and($number->compact())->toBe('00000000191')
        ->and($number->getBody())->toBe('000000001')->and($number->getCheckDigits())->toBe('91')
        ->and($codec->parse($number)->compact())->toBe('00000000191')
        ->and($presenter->present($number, 'masked'))->toBe('0*********1')
        ->and($presenter->present($number, 'canonical'))->toBe('00000000191')
        ->and($presenter->present($number, CpfFormat::Separated))->toBe('000.000.001-91')
        ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe('"00000000191"')
        ->and($codec->check('00000000192'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('retains numeric and alphanumeric CNPJ through the same selected codec', function (): void {
    expect(class_exists(Cnpj::class))->toBeTrue();
    // Independently constructed numeric control91, RFB technical illustration35,
    // and RFB's explicitly published first alphanumeric CNPJ12.
    foreach ([['00.000.000/0001-91', '00000000000191', '00000000', '0001', '91'], ['12.ABC.345/01DE-35', '12ABC34501DE35', '12ABC345', '01DE', '35'], ['00.000.000/E08G-12', '00000000E08G12', '00000000', 'E08G', '12']] as [$printed, $raw, $root, $order, $controls]) {
        $codec = new IdentifierCodec('br.cnpj');
        $number = $codec->parse($printed);
        $presenter = new IdentifierPresenter();
        expect($number)->toBeInstanceOf(Cnpj::class)->and($number->compact())->toBe($raw)
            ->and($number->getRoot())->toBe($root)->and($number->getEstablishmentOrder())->toBe($order)
            ->and($number->getCheckDigits())->toBe($controls)
            ->and($codec->parse($number)->compact())->toBe($raw)
            ->and($presenter->present($number, 'masked'))->toBe('**************')
            ->and($presenter->present($number, 'canonical'))->toBe($raw)
            ->and($presenter->present($number, CnpjFormat::Separated))->toBe($printed)
            ->and(json_encode($number, JSON_THROW_ON_ERROR))->toBe(json_encode($raw, JSON_THROW_ON_ERROR));
    }
    expect((new IdentifierCodec('br.cnpj'))->check('12ABC34501DE36'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and((new IdentifierCodec('br.cnpj'))->check('12ABC34501DE3A'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('refuses objects of the other Brazilian identity without disclosing them in errors', function (): void {
    expect(class_exists(Cpf::class))->toBeTrue()->and(class_exists(Cnpj::class))->toBeTrue();
    foreach ([['br.cpf', Cnpj::parse('12ABC34501DE35')], ['br.cnpj', Cpf::parse('00000000191')]] as [$id, $number]) {
        try {
            (new IdentifierCodec($id))->parse($number);
            test()->fail('A selected Brazilian identifier must retain its own type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($number->compact());
        }
    }
});

it('adds CPF collisions while preserving the previously measured candidate payload order', function (): void {
    expect(class_exists(Cpf::class))->toBeTrue();
    // Synthetic CPF body6: first54/remainder10/control0; second48/control4.
    // The whole string also has Luhn sum10; no shared holder is inferred.
    $matches = Stdnum::detect('00000000604', Scope::everything());
    $old = array_values(array_filter(array_column($matches->all(), 'id'), static fn (string $id): bool => ! in_array($id, [Cpf::class, \Stdnum\BO\Ci::class, \Stdnum\PE\Ce::class, \Stdnum\PY\Cedula::class, \Stdnum\BR\Nis::class, \Stdnum\AR\Cuit::class, \Stdnum\CO\Nit::class, \Stdnum\CR\Cpj::class, \Stdnum\DO\Cedula::class, \Stdnum\GE\Nid::class, \Stdnum\GT\Nit::class, \Stdnum\NG\Nin::class, \Stdnum\PE\Ruc::class, \Stdnum\Global\Imsi::class, \Stdnum\NO\Kontonummer::class, \Stdnum\NG\Rc::class, \Stdnum\CU\Ni::class, \Stdnum\LI\Peid::class, \Stdnum\SM\Coe::class, \Stdnum\Global\AirWaybill::class], true)));
    expect($old)->toBe([\Stdnum\Global\PaymentCardPan::class, \Stdnum\IT\PartitaIva\PartitaIva::class, \Stdnum\MX\Passport::class])
        ->and(array_column($matches->all(), 'id'))->toContain(Cpf::class, \Stdnum\BO\Ci::class, \Stdnum\PE\Ce::class, \Stdnum\PY\Cedula::class, \Stdnum\BR\Nis::class, \Stdnum\AR\Cuit::class, \Stdnum\CO\Nit::class, \Stdnum\CR\Cpj::class, \Stdnum\DO\Cedula::class, \Stdnum\GE\Nid::class, \Stdnum\GT\Nit::class, \Stdnum\NG\Nin::class, \Stdnum\PE\Ruc::class, \Stdnum\Global\Imsi::class, \Stdnum\NO\Kontonummer::class, \Stdnum\NG\Rc::class, \Stdnum\CU\Ni::class, \Stdnum\LI\Peid::class, \Stdnum\SM\Coe::class, \Stdnum\Global\AirWaybill::class)
        ->and($matches->isAmbiguous())->toBeTrue()->and($matches->best())->toBeNull()
        ->and(Stdnum::detect('00000000604', Scope::country(Iso::BR))->best()?->id)->toBe(Cpf::class);
});

it('adds numeric CNPJ collisions and keeps alpha matches in the selected company scope', function (): void {
    expect(class_exists(Cnpj::class))->toBeTrue();
    // Independent numeric CNPJ body6 gives12=>control0, then18=>control4.
    // SIRET/GTIN14/PAN also accept these synthetic digits; they remain independent.
    $matches = Stdnum::detect('00000000000604', Scope::everything());
    $old = array_values(array_filter(array_column($matches->all(), 'id'), static fn (string $id): bool => ! in_array($id, [Cnpj::class, \Stdnum\AO\Bi::class, \Stdnum\BO\Ci::class, \Stdnum\PY\Cedula::class, \Stdnum\CR\Cpj::class, \Stdnum\EG\NationalId::class, \Stdnum\Global\Imsi::class, \Stdnum\NG\Rc::class, \Stdnum\SV\Nit::class, \Stdnum\SM\Coe::class], true)));
    expect($old)->toBe([\Stdnum\FR\Siret::class, \Stdnum\Global\Gtin14::class, \Stdnum\Global\PaymentCardPan::class])
        ->and(array_column($matches->all(), 'id'))->toContain(Cnpj::class, \Stdnum\AO\Bi::class, \Stdnum\BO\Ci::class, \Stdnum\PY\Cedula::class, \Stdnum\CR\Cpj::class, \Stdnum\EG\NationalId::class, \Stdnum\Global\Imsi::class, \Stdnum\NG\Rc::class, \Stdnum\SV\Nit::class, \Stdnum\SM\Coe::class)
        ->and($matches->isAmbiguous())->toBeTrue()->and($matches->best())->toBeNull();
    foreach (['12ABC34501DE35', '00000000E08G12'] as $raw) {
        $matches = Stdnum::detect($raw, Scope::country(Iso::BR));
        expect(array_column($matches->all(), 'id'))->toBe([Cnpj::class])
            ->and($matches->best()?->parsed?->compact())->toBe($raw);
    }
});
