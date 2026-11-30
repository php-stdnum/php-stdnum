<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Bic;
use Stdnum\Global\Iban;
use Stdnum\Global\RfCreditorReference;
use Stdnum\Global\RfCreditorReferenceFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('selects RF creditor references through global Bank scopes without treating RF as a jurisdiction', function (): void {
    expect(class_exists(RfCreditorReference::class))->toBeTrue();
    $entry = Registry::resolve('global.rf_creditor_reference');
    expect($entry['class'])->toBe(RfCreditorReference::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['bank'])
        ->and(Registry::resolve(RfCreditorReference::class))->toBe($entry)
        ->and(Registry::idFor(RfCreditorReference::class))->toBe('global.rf_creditor_reference')
        ->and(is_a(RfCreditorReference::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(RfCreditorReference::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.rf_creditor_reference', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Bank);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.rf_creditor_reference');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.rf_creditor_reference');
    }
    foreach ([Scope::global(), Scope::kind(Kind::Bank), Scope::everything()] as $scope) {
        // ISO11649:2009 AnnexB.1.7 arithmetic illustration; no invoice or payment claim.
        $candidate = Stdnum::detect('RF712348231', $scope)->best();
        expect($candidate?->id)->toBe(RfCreditorReference::class)->and($candidate?->iso)->toBeNull()
            ->and($candidate?->scheme())->toBe(Scheme::Global)->and($candidate?->kinds)->toBe([Kind::Bank])
            ->and($candidate?->corroborations)->toBe([Corroboration::Checksum])
            ->and($candidate?->parsed?->compact())->toBe('RF712348231');
    }
});

it('retains RF spelling zeros and complete masking in the shared codec and presenter', function (string $raw, string $printed, string $body, string $control): void {
    expect(class_exists(RfCreditorReference::class))->toBeTrue();
    $codec = new IdentifierCodec('global.rf_creditor_reference');
    $reference = $codec->parse(" \t".$printed."\r\n");
    $presenter = new IdentifierPresenter();
    expect($reference)->toBeInstanceOf(RfCreditorReference::class)
        ->and($reference->compact())->toBe($raw)->and($reference->getReference())->toBe($body)
        ->and($reference->getCheckDigits())->toBe($control)
        ->and($codec->parse($reference)->compact())->toBe($raw)
        ->and(json_encode($reference, JSON_THROW_ON_ERROR))->toBe('"'.$raw.'"')
        ->and($presenter->present($reference, 'masked'))->toBe(str_repeat('*', strlen($raw)))
        ->and($presenter->present($reference, 'canonical'))->toBe($raw)
        ->and($presenter->present($reference, RfCreditorReferenceFormat::Separated))->toBe($printed)
        ->and($presenter->metadata($reference, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'global.rf_creditor_reference', 'iso' => null, 'scheme' => 'global', 'kinds' => ['bank'],
        ]);
})->with([
    'ISO Annex B arithmetic illustration' => ['RF712348231', 'RF71 2348 231', '2348231', '71'],
    'constructed mixed case and leading zeros' => ['RF1100000aZ0', 'RF11 0000 0aZ0', '00000aZ0', '11'],
]);

it('refuses wrong banking objects and malformed RF strings without raw diagnostic disclosure', function (): void {
    expect(class_exists(RfCreditorReference::class))->toBeTrue();
    $reference = RfCreditorReference::parse('RF712348231');
    foreach ([['global.rf_creditor_reference', Iban::parse('DE44000000010000000001')],
        ['global.rf_creditor_reference', Bic::parse('ABCDBE22')], ['global.iban', $reference], ['global.bic', $reference]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('Every banking context must retain its exact selected native type.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($wrong->compact());
        }
    }
    $codec = new IdentifierCodec('global.rf_creditor_reference');
    expect($codec->check('RF722348231'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('RF71  2348 231'))->toBe(GenericInvalidReason::InvalidFormat);
    expect(fn () => $codec->parse(712348231))->toThrow(InputTypeException::class);
});
