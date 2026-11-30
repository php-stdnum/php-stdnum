<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\NO\Organisasjonsnummer;
use Stdnum\NO\Vat;
use Stdnum\Registry\Registry;

// Independently reconstructed Brreg table: 138 mod 11 = 6, control 5.
// Leading-zero body 00000001 has sum 2 and control 9. No issuance claim.
it('resolves the marked Norwegian VAT domain without converting organisation objects', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('no.vat');
    $codec = new IdentifierCodec('no.vat');
    expect($codec->parse('no 123 456 785 mva')->compact())->toBe('123456785MVA')
        ->and($codec->check('123456785'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check('123456784MVA'))->toBe(GenericInvalidReason::InvalidChecksum)
        ->and($codec->check('MVA'))->toBe(GenericInvalidReason::InvalidLength);
    expect(fn () => $codec->parse(new Organisasjonsnummer('123456785')))->toThrow(InputTypeException::class);
    expect(fn () => (new IdentifierCodec('no.organisasjonsnummer'))->parse($codec->parse('123456785MVA')))->toThrow(InputTypeException::class);
});

it('preserves Norwegian VAT context zeros and explicit disclosure through the presenter', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('no.vat');
    $object = (new IdentifierCodec('no.vat'))->parse('NO 000 000 019 MVA (VAT)');
    $presenter = new IdentifierPresenter();
    expect($object)->toBeInstanceOf(Vat::class)
        ->and($object->compact())->toBe('000000019MVA')
        ->and(strlen($object->compact()))->toBe(12)
        ->and($presenter->present($object, 'masked'))->toBe('0*******9MVA')
        ->and($presenter->present($object, 'canonical'))->toBe('000000019MVA')
        ->and($presenter->present($object, 'separated'))->toBe('000 000 019 MVA')
        ->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('"000000019MVA"')
        ->and($presenter->metadata($object, ['type'])['type'])->toBe('no.vat');
    foreach (['raw', 'separated'] as $format) {
        expect((new IdentifierCodec('no.vat'))->parse($presenter->present($object, $format))->compact())->toBe('000000019MVA');
    }
    expect($presenter->nullable(null))->toBeNull();
    foreach (['getVatRegistrationStatus', 'getLegalForm', 'verifyExistence'] as $method) {
        expect(method_exists($object, $method))->toBeFalse();
    }
});
