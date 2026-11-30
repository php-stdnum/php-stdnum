<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Isbn10;
use Stdnum\Global\Isbn13;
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

function isbnIntegrationSpecimens(): array
{
    // Algorithm-constructed from the ISBN Agency's MOD11 and MOD10 equations.
    // Zero body preserves significant zeros; neither specimen asserts allocation.
    return [
        'historical ISBN-10' => [Isbn10::class, 'global.isbn10', '000000006X', '0********X', '0-0000-0006-x'],
        'current ISBN-13' => [Isbn13::class, 'global.isbn13', '9780000000002', '9***********2', '978-0-0000-0000-2'],
    ];
}

it('registers separate ISBN identities in the existing global product scope', function (string $class, string $id): void {
    expect(array_column(Registry::all(), 'id'))->toContain($id);
    $entry = Registry::resolve($id);
    expect($entry['class'])->toBe($class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['product'])
        ->and(Registry::resolve($class))->toBe($entry)->and(Registry::idFor($class))->toBe($id)
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain($id)
        ->and(is_a($class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a($class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array($id, array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Product);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain($id);
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain($id);
    }
})->with(array_map(static fn (array $row): array => array_slice($row, 0, 2), isbnIntegrationSpecimens()));

it('preserves selected ISBN text privacy and canonical width through generic boundaries', function (string $class, string $id, string $canonical, string $masked, string $printed): void {
    expect(array_column(Registry::all(), 'id'))->toContain($id);
    $codec = new IdentifierCodec($id);
    $value = $codec->parse(" \t".$printed."\r\n");
    $presenter = new IdentifierPresenter();
    expect($value::class)->toBe($class)->and($value->compact())->toBe($canonical)
        ->and($codec->parse($value)::class)->toBe($class)
        ->and($presenter->present($value, 'masked'))->toBe($masked)
        ->and($presenter->present($value, 'canonical'))->toBe($canonical)
        ->and($presenter->metadata($value, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => $id, 'iso' => null, 'scheme' => 'global', 'kinds' => ['product'],
        ]);
    foreach (Scope::global()->resolve() as $entry) {
        if ($entry['class'] === $class) {
            expect($entry['scheme'])->toBe(Scheme::Global->value);
        }
    }
    foreach (isbnIntegrationSpecimens() as [$otherClass, , $otherValue]) {
        if ($otherClass === $class) {
            continue;
        }
        try {
            $codec->parse($otherClass::parse($otherValue));
            test()->fail('An ISBN selector must require its exact native object.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($otherValue);
        }
    }
})->with(isbnIntegrationSpecimens());

it('retains ISBN13 and GTIN13 as separate overlapping global candidates', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isbn13');
    $canonical = '9780000000002';
    foreach ([Scope::global(), Scope::kind(Kind::Product), Scope::everything()] as $scope) {
        $candidates = iterator_to_array(Stdnum::detect($canonical, $scope));
        $classes = array_column($candidates, 'id');
        expect($classes)->toContain(Isbn13::class, Gtin13::class)->not->toContain(Isbn10::class);
        $selected = array_values(array_filter($candidates, static fn ($candidate): bool => in_array($candidate->id, [Isbn13::class, Gtin13::class], true)));
        expect($selected)->toHaveCount(2)->and($selected[0]->confidence())->toBe($selected[1]->confidence());
    }
    expect((new IdentifierCodec('global.isbn13'))->parse($canonical)::class)->toBe(Isbn13::class)
        ->and((new IdentifierCodec('global.gtin13'))->parse($canonical)::class)->toBe(Gtin13::class)
        ->and((new IdentifierCodec('global.isbn10'))->check($canonical))->not->toBeNull();
    foreach ([['global.isbn13', Gtin13::parse($canonical)], ['global.gtin13', Isbn13::parse($canonical)]] as [$id, $value]) {
        expect(fn () => (new IdentifierCodec($id))->parse($value))->toThrow(InputTypeException::class);
    }
});
