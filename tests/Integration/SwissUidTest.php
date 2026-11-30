<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\Ahv;
use Stdnum\CH\Uid;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Registry\Registry;

it('resolves Swiss UID structure without accepting another registered object or adding VAT capacity', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('ch.uid');
    $codec = new IdentifierCodec('ch.uid');
    $object = $codec->parse('che-123.456.788');
    expect($object)->toBeInstanceOf(Uid::class)
        ->and($object->compact())->toBe('CHE123456788')
        ->and($codec->check('123456788'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and($codec->check('CHE123456789'))->toBe(GenericInvalidReason::InvalidChecksum);
    expect(fn () => $codec->parse(new Ahv('7560000000002')))->toThrow(InputTypeException::class)
        ->and(fn () => (new IdentifierCodec('ch.ahv'))->parse($object))->toThrow(InputTypeException::class);
    $presenter = new IdentifierPresenter();
    expect($presenter->metadata($object, ['type', 'iso', 'kinds']))->toBe([
        'type' => 'ch.uid', 'iso' => 'CH', 'kinds' => ['company'],
    ]);
});

it('preserves declared Swiss UID leading zeros across codec and masked explicit presentation', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('ch.uid');
    // Independent arithmetic: body00000001 has weighted sum4 and control7.
    $codec = new IdentifierCodec('ch.uid');
    $object = $codec->parse("\tche-000.000.017\r");
    $presenter = new IdentifierPresenter();
    expect($object->compact())->toBe('CHE000000017')
        ->and($presenter->present($object, 'masked'))->toBe('CHE0*******7')
        ->and($presenter->present($object, 'canonical'))->toBe('CHE000000017')
        ->and($presenter->present($object, 'separated'))->toBe('CHE-000.000.017')
        ->and(json_encode($object, JSON_THROW_ON_ERROR))->toBe('"CHE000000017"');
    foreach (['raw', 'separated'] as $format) {
        expect($codec->parse($presenter->present($object, $format))->compact())->toBe('CHE000000017');
    }
    expect($presenter->nullable(null))->toBeNull();
});

it('keeps the independently calculated ordinary Swiss UID mask and native format roundtrip', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('ch.uid');
    $codec = new IdentifierCodec('ch.uid');
    $object = $codec->parse('CHE123456788');
    $presenter = new IdentifierPresenter();
    expect($presenter->present($object, 'masked'))->toBe('CHE1*******8')
        ->and($presenter->present($object, 'separated'))->toBe('CHE-123.456.788')
        ->and($presenter->present($object, 'canonical'))->toBe('CHE123456788')
        ->and($codec->parse($object)->compact())->toBe('CHE123456788');
});
