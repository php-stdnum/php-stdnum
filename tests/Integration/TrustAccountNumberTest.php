<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\TrustAccountNumber;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\ReasonCode;

it('keeps independent trust format reasons and lexical presentation at the generic boundary', function (): void {
    $codec = new IdentifierCodec('ca.trust_account_number');
    foreach (['X12345678' => 'invalid_format', 'T' => 'invalid_length', 'T12-345-678' => 'invalid_format'] as $input => $reason) {
        expect(ReasonCode::for($codec->check($input)))->toBe($reason);
    }
    expect($codec->check('T12345679'))->toBeNull()
        ->and($codec->check('T00000000'))->toBeNull()
        ->and($codec->check('T1234567'))->toBe(GenericInvalidReason::InvalidLength);

    $object = $codec->parse('t01-2345-67');
    $presenter = new IdentifierPresenter();
    expect($object)->toBeInstanceOf(TrustAccountNumber::class)
        ->and($object->compact())->toBe('T01234567')
        ->and($presenter->present($object, 'masked'))->toBe('T*******7')
        ->and($presenter->present($object, 'separated'))->toBe('T01-2345-67')
        ->and($presenter->present($object, 'canonical'))->toBe('T01234567')
        ->and($presenter->metadata($object, ['type', 'iso', 'kinds']))->toBe([
            'type' => 'ca.trust_account_number', 'iso' => 'CA', 'kinds' => ['tax'],
        ])
        ->and($presenter->metadata($object))->toBe([]);
});
