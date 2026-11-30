<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\OgmVcs;
use Stdnum\BE\OgmVcsFormat;
use Stdnum\CH\QrReference;
use Stdnum\CH\QrReferenceFormat;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Gtin12;
use Stdnum\Global\PaymentCardPan;
use Stdnum\Global\RfCreditorReference;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers Belgian and Swiss references independently in their national Bank scopes', function (): void {
    foreach ([['be.ogm_vcs', OgmVcs::class, Iso::BE], ['ch.qr_reference', QrReference::class, Iso::CH]] as [$id, $class, $iso]) {
        expect(class_exists($class))->toBeTrue();
        $row = Registry::resolve($id);
        expect($row['class'])->toBe($class)->and($row['iso'])->toBe($iso->value)
            ->and($row)->not->toHaveKey('scheme')->and(Registry::kindsOf($row))->toBe(['bank'])
            ->and(Registry::idFor($class))->toBe($id)->and(Registry::resolve($class))->toBe($row)
            ->and($class::corroboration())->toBe([Corroboration::Checksum])
            ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
            ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse()
            ->and(array_column(Scope::country($iso)->resolve(), 'class'))->toContain($class)
            ->and(array_column(Scope::kind(Kind::Bank)->resolve(), 'class'))->toContain($class)
            ->and(array_column(Scope::global()->resolve(), 'class'))->not->toContain($class);
    }
});

it('retains Belgian body and control zeros through codec presentation and JSON', function (): void {
    expect(class_exists(OgmVcs::class))->toBeTrue();
    // Independently constructed: body zero has remainder zero, encoded as97.
    $codec = new IdentifierCodec('be.ogm_vcs');
    $reference = $codec->parse('+++000/0000/00097+++');
    $presenter = new IdentifierPresenter();
    expect($reference)->toBeInstanceOf(OgmVcs::class)->and($reference->compact())->toBe('000000000097')
        ->and($reference->getReference())->toBe('0000000000')->and($reference->getCheckDigits())->toBe('97')
        ->and($codec->parse($reference)->compact())->toBe('000000000097')
        ->and($presenter->present($reference, 'masked'))->toBe('************')
        ->and($presenter->present($reference, 'canonical'))->toBe('000000000097')
        ->and($presenter->present($reference, OgmVcsFormat::Separated))->toBe('+++000/0000/00097+++')
        ->and(json_encode($reference, JSON_THROW_ON_ERROR))->toBe('"000000000097"');
});

it('retains the SIX leading-zero specimen through codec presentation and JSON', function (): void {
    expect(class_exists(QrReference::class))->toBeTrue();
    // SIX QR-bill v2.3/v2.4 AnnexA table17 example1; no invoice or payment claim.
    $codec = new IdentifierCodec('ch.qr_reference');
    $reference = $codec->parse('00 00082 07791 22585 74212 86694');
    $presenter = new IdentifierPresenter();
    expect($reference)->toBeInstanceOf(QrReference::class)->and($reference->compact())->toBe('000008207791225857421286694')
        ->and($reference->getReference())->toBe('00000820779122585742128669')->and($reference->getCheckDigit())->toBe('4')
        ->and($codec->parse($reference)->compact())->toBe('000008207791225857421286694')
        ->and($presenter->present($reference, 'masked'))->toBe(str_repeat('*', 27))
        ->and($presenter->present($reference, 'canonical'))->toBe('000008207791225857421286694')
        ->and($presenter->present($reference, QrReferenceFormat::Separated))->toBe('00 00082 07791 22585 74212 86694')
        ->and(json_encode($reference, JSON_THROW_ON_ERROR))->toBe('"000008207791225857421286694"');
});

it('keeps domestic and RF reference objects distinct and diagnostics safe', function (): void {
    expect(class_exists(OgmVcs::class))->toBeTrue()->and(class_exists(QrReference::class))->toBeTrue();
    $objects = [OgmVcs::parse('000000000097'), QrReference::parse('000008207791225857421286694'), RfCreditorReference::parse('RF712348231')];
    foreach (['be.ogm_vcs', 'ch.qr_reference', 'global.rf_creditor_reference'] as $id) {
        foreach ($objects as $object) {
            if (Registry::idFor($object::class) === $id) {
                continue;
            }
            try {
                (new IdentifierCodec($id))->parse($object);
                test()->fail('A selected payment reference must retain its own type.');
            } catch (InputTypeException $error) {
                expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                    ->and($error->getMessage())->not->toContain($object->compact());
            }
        }
    }
    expect((new IdentifierCodec('be.ogm_vcs'))->check('000000000098'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and((new IdentifierCodec('ch.qr_reference'))->check('000008207791225857421286695'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('adds numeric OGM collisions without changing the existing candidate relative order', function (): void {
    expect(class_exists(OgmVcs::class))->toBeTrue();
    // Synthetic body5/control05. Before this addition the GTIN12 and PAN candidates
    // occur in that order; a new checksum candidate must preserve that projection.
    $matches = Stdnum::detect('000000000505', Scope::everything());
    expect(array_column($matches->all(), 'id'))->toBe([OgmVcs::class, Gtin12::class, PaymentCardPan::class, \Stdnum\PT\CitizenCard::class, \Stdnum\BA\Vat::class, \Stdnum\BO\Ci::class, \Stdnum\CO\Nit::class, \Stdnum\CR\Cpj::class, \Stdnum\ES\Nss::class, \Stdnum\ET\Fin::class, \Stdnum\FI\Veronumero::class, \Stdnum\GT\Nit::class, \Stdnum\Global\Eui48::class, \Stdnum\Global\Imsi::class, \Stdnum\LI\Peid::class, \Stdnum\LK\Nic::class, \Stdnum\NG\Rc::class, \Stdnum\PY\Cedula::class, \Stdnum\SK\Ico::class, \Stdnum\SM\Coe::class, \Stdnum\VN\Mst::class, \Stdnum\ZA\EnterpriseRegistrationNumber::class])
        ->and($matches->isAmbiguous())->toBeTrue()->and($matches->best())->toBeNull();
    $national = Stdnum::detect('000000000505', Scope::country(Iso::BE));
    expect($national->best()?->id)->toBe(OgmVcs::class)
        ->and($national->best()?->parsed?->compact())->toBe('000000000505');
});

it('detects full QR references under explicit scopes without accepting shortened ESR or RF', function (): void {
    expect(class_exists(QrReference::class))->toBeTrue();
    foreach ([Scope::country(Iso::CH), Scope::kind(Kind::Bank), Scope::everything()] as $scope) {
        $matches = array_values(array_filter(Stdnum::detect('210000000003139471430009017', $scope)->all(), static fn ($candidate): bool => $candidate->id === QrReference::class));
        expect($matches)->toHaveCount(1)->and($matches[0]->corroborations)->toBe([Corroboration::Checksum])
            ->and($matches[0]->parsed?->compact())->toBe('210000000003139471430009017');
    }
    $codec = new IdentifierCodec('ch.qr_reference');
    expect($codec->check('3139471430009017'))->not->toBeNull()
        ->and($codec->check('RF712348231'))->toBe(GenericInvalidReason::InvalidFormat);
});
