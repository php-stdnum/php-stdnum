<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EU\Eori;
use Stdnum\EU\EoriFormat;
use Stdnum\EU\Vat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;

it('preserves the EORI issuing prefix and hides the complete national identifier', function (string $raw): void {
    expect(class_exists(Eori::class))->toBeTrue();
    // HMRC illustrative GB value and its documented XI prefix counterpart.
    // Structure alone establishes no registration, holder, or customs eligibility.
    $codec = new IdentifierCodec('eu.eori');
    $object = $codec->parse(" \t".$raw."\r\n");
    $presenter = new IdentifierPresenter();
    expect($object)->toBeInstanceOf(Eori::class)
        ->and($object->compact())->toBe($raw)
        ->and($codec->parse($object))->toBeInstanceOf(Eori::class)
        ->and($presenter->present($object, 'masked'))->toBe(substr($raw, 0, 2).str_repeat('*', strlen($raw) - 2))
        ->and($presenter->present($object, 'canonical'))->toBe($raw)
        ->and($presenter->present($object, EoriFormat::Raw))->toBe($raw)
        ->and($presenter->metadata($object, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => 'eu.eori', 'iso' => 'EU', 'scheme' => null, 'kinds' => ['customs'],
        ]);
    expect(fn () => $codec->parse(123456789000))->toThrow(InputTypeException::class);
})->with(['GB123456789000', 'XI123456789000']);

it('keeps a shared EORI and VAT spelling as separate explicitly selected objects', function (): void {
    expect(class_exists(Eori::class))->toBeTrue();
    // Existing independently constructed VAT specimen; EORI envelope acceptance
    // does not turn its VAT checksum into an EORI checksum or prove registration.
    $raw = 'DE135792460';
    $eori = Eori::parse($raw);
    $vat = Vat::parse($raw);
    expect($eori->compact())->toBe($vat->compact());
    foreach ([['eu.eori', $vat], ['eu.vat', $eori]] as [$id, $wrong]) {
        try {
            (new IdentifierCodec($id))->parse($wrong);
            test()->fail('Explicit customs and VAT selections retain their typed identity.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($raw);
        }
    }
});
