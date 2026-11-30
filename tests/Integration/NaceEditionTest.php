<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\TypeRegistry;
use Stdnum\Detection\Scope;
use Stdnum\Doctrine\IdentifierConversionException;
use Stdnum\Doctrine\IdentifierTypeRegistry;
use Stdnum\EU\NaceRev2;
use Stdnum\EU\NaceRev21;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\RO\CaenRev2;
use Stdnum\RO\CaenRev3;
use Stdnum\Stdnum;
use Stdnum\US\Naics2022;

it('binds economic activity text to the exact national or EU edition selected by each field', function (string $id, string $class, array $examples, string $rejected, string $otherId, string $otherText, string $unversioned): void {
    expect(array_column(Registry::all(), 'id'))->toContain($id);
    $codec = new IdentifierCodec($id);
    $other = (new IdentifierCodec($otherId))->parse($otherText);
    $presenter = new IdentifierPresenter();
    $registry = new TypeRegistry();
    IdentifierTypeRegistry::registerAll($registry);
    $type = $registry->get('stdnum_'.str_replace('.', '_', $id));
    $platform = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->getDatabasePlatform();

    foreach ($examples as $text) {
        $value = $codec->parse($text);
        expect($value)->toBeInstanceOf($class)
            ->and($presenter->metadata($value, ['type', 'kinds']))->toBe(['type' => $id, 'kinds' => ['economic_activity']])
            ->and($presenter->present($value, 'canonical'))->toBe($text)
            ->and(json_encode($value, JSON_THROW_ON_ERROR))->toBe('"'.$text.'"')
            ->and($type->convertToDatabaseValue($value, $platform))->toBe($text);
        $loaded = $type->convertToPHPValue($text, $platform);
        expect($loaded)->toBeInstanceOf($class)->and($loaded->compact())->toBe($text);
    }
    expect(fn () => $codec->parse($other))->toThrow(InputTypeException::class)
        ->and(fn () => $type->convertToDatabaseValue($other, $platform))->toThrow(IdentifierConversionException::class)
        ->and(fn () => $type->convertToPHPValue($rejected, $platform))->toThrow(IdentifierConversionException::class)
        ->and(fn () => new IdentifierCodec($unversioned))->toThrow(InvalidArgumentException::class);
})->with([
    'NACE Rev. 2' => ['eu.nace_rev2', NaceRev2::class, ['47.91', '01.11', '47.19'], '47.12', 'eu.nace_rev2_1', '47.91', 'eu.nace'],
    'NACE Rev. 2.1' => ['eu.nace_rev2_1', NaceRev21::class, ['47.91', '01.11', '47.12'], '47.19', 'eu.nace_rev2', '47.91', 'eu.nace'],
    'CAEN Rev. 2' => ['ro.caen_rev2', CaenRev2::class, ['4791', '0111', '4719'], '4712', 'ro.caen_rev3', '4791', 'ro.caen'],
    'CAEN Rev. 3' => ['ro.caen_rev3', CaenRev3::class, ['4791', '0111', '4712'], '4719', 'ro.caen_rev2', '4791', 'ro.caen'],
    'US NAICS 2022' => ['us.naics_2022', Naics2022::class, ['111110', '441222', '928120'], '111111', 'ro.cod_postal', '111110', 'us.naics'],
]);

it('preserves ambiguity between national editions and keeps industry codes in their issuing scope', function (): void {
    $scope = Scope::kind(Kind::EconomicActivity);
    $both = Stdnum::detect('0111', $scope);
    expect($both->isAmbiguous())->toBeTrue()
        ->and($both->best())->toBeNull()
        ->and(array_column($both->top(), 'id'))->toBe([CaenRev2::class, CaenRev3::class])
        ->and(array_column(Stdnum::detect('01.11', $scope)->top(), 'id'))->toBe([NaceRev2::class, NaceRev21::class])
        ->and(Stdnum::detect('4719', $scope)->best()?->id)->toBe(CaenRev2::class)
        ->and(Stdnum::detect('4712', $scope)->best()?->id)->toBe(CaenRev3::class)
        ->and(Stdnum::detect('111110', $scope)->best()?->id)->toBe(Naics2022::class)
        ->and(array_column(Stdnum::detect('111110', Scope::everything())->all(), 'id'))->toContain(Naics2022::class, \Stdnum\RO\CodPostal::class);
});
