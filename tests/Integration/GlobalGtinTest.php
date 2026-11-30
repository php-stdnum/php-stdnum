<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Gtin12;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Gtin14;
use Stdnum\Global\Gtin8;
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

function gtinIntegrationSpecimens(): array
{
    // GS1's published retail/EDI format examples. These do not establish product assignment.
    return [
        'GTIN-8' => [Gtin8::class, 'global.gtin8', '95200002', '9******2'],
        'GTIN-12' => [Gtin12::class, 'global.gtin12', '012345000058', '0**********8'],
        'GTIN-13' => [Gtin13::class, 'global.gtin13', '9521101530001', '9***********1'],
        'GTIN-14 padded GTIN-13' => [Gtin14::class, 'global.gtin14', '09521101530001', '0************1'],
    ];
}

it('selects each exact GTIN width using the existing global product scope', function (string $class, string $id): void {
    expect(array_column(Scope::global()->resolve(), 'id'))->toContain($id);
    $entry = Registry::resolve(strtoupper($id));
    expect($entry['class'])->toBe($class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['product'])
        ->and(Registry::resolve($class))->toBe($entry)->and(Registry::idFor($class))->toBe($id)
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
})->with(array_map(static fn (array $row): array => array_slice($row, 0, 2), gtinIntegrationSpecimens()));

it('retains typed GTIN width and leading zeros through the generic codec and presentation boundary', function (string $class, string $id, string $canonical, string $masked): void {
    expect(array_column(Registry::all(), 'id'))->toContain($id);
    $codec = new IdentifierCodec($id);
    $value = $codec->parse(" \t".$canonical."\r\n");
    $presenter = new IdentifierPresenter();
    expect($value::class)->toBe($class)->and($value->compact())->toBe($canonical)
        ->and($codec->parse($value)::class)->toBe($class)
        ->and($presenter->present($value, 'masked'))->toBe($masked)
        ->and($presenter->present($value, 'canonical'))->toBe($canonical)
        ->and($presenter->metadata($value, ['type', 'iso', 'scheme', 'kinds']))->toBe([
            'type' => $id, 'iso' => null, 'scheme' => 'global', 'kinds' => ['product'],
        ]);
    foreach ([Scope::global(), Scope::kind(Kind::Product), Scope::everything()] as $scope) {
        $matches = array_values(array_filter(iterator_to_array(Stdnum::detect($canonical, $scope)), static fn ($candidate): bool => $candidate->id === $class));
        expect($matches)->toHaveCount(1)->and($matches[0]->iso)->toBeNull()
            ->and($matches[0]->scheme())->toBe(Scheme::Global)->and($matches[0]->kinds)->toBe([Kind::Product]);
    }
    foreach (gtinIntegrationSpecimens() as [$otherClass, , $otherValue]) {
        if ($otherClass === $class) {
            continue;
        }
        try {
            $codec->parse($otherClass::parse($otherValue));
            test()->fail('A selected GTIN type must preserve its exact native width.');
        } catch (InputTypeException $error) {
            expect($error->reason)->toBe('wrong_identifier_type')->and($error->getPrevious())->toBeNull()
                ->and($error->getMessage())->not->toContain($otherValue);
        }
    }
})->with(gtinIntegrationSpecimens());
