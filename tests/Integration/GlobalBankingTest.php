<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Scope;
use Stdnum\Global\Bic;
use Stdnum\Global\Iban;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;
use Stdnum\Stdnum;

it('keeps international metadata separate from the embedded national banking component', function (string $id, string $class, string $value, string $mask, string $country, array $corroborations): void {
    expect(class_exists($class))->toBeTrue();
    $object = (new IdentifierCodec($id))->parse($value);
    $presenter = new IdentifierPresenter();
    expect($object::class)->toBe($class)->and($object->compact())->toBe($value)
        ->and($object->countryCode())->toBe($country)
        ->and($presenter->present($object, 'masked'))->toBe($mask)
        ->and($presenter->present($object, 'canonical'))->toBe($value)
        ->and($presenter->metadata($object))->toBe([])
        ->and($presenter->metadata($object, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => $id, 'iso' => null, 'scheme' => 'global', 'kinds' => ['bank'],
        ]);
    $row = Registry::resolve($id);
    expect($row['iso'])->toBeNull()->and($row['scheme'])->toBe('global')
        ->and(array_column(Registry::byIso(Iso::from($country)), 'id'))->not->toContain($id)
        ->and(array_column(Registry::byRegion(Region::EU), 'id'))->not->toContain($id)
        ->and(array_column(Registry::byScheme(Scheme::Global), 'id'))->toContain($id);
    $matches = Stdnum::detect($value, Scope::global());
    expect($matches->best()?->id)->toBe($class)
        ->and($matches->best()?->iso)->toBeNull()
        ->and($matches->best()?->scheme())->toBe(Scheme::Global)
        ->and($matches->best()?->corroborations)->toBe($corroborations)
        ->and($matches->best()?->hasKind(Kind::Bank))->toBeTrue();
})->with([
    'IBAN significant bank and account zeroes' => ['global.iban', Iban::class, 'DE44000000010000000001', 'D********************1', 'DE', [Corroboration::Checksum]],
    'BIC official fictional MyBank' => ['global.bic', Bic::class, 'ABCDBE22', 'A******2', 'BE', []],
]);

it('refuses cross-selected IBAN and BIC objects without string coercion or raw diagnostics', function (): void {
    expect(class_exists(Iban::class))->toBeTrue()->and(class_exists(Bic::class))->toBeTrue();
    $iban = Iban::parse('DE44000000010000000001');
    $bic = Bic::parse('ABCDBE22');
    foreach ([['global.iban', $bic], ['global.bic', $iban]] as [$id, $other]) {
        try {
            (new IdentifierCodec($id))->parse($other);
            test()->fail('A global scheme must retain the exact selected native object.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')
                ->and($error->getMessage())->not->toContain($other->compact())
                ->and($error->getPrevious())->toBeNull();
        }
    }
});
