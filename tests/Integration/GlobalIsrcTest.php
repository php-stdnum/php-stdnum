<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Isin;
use Stdnum\Global\Isrc;
use Stdnum\Global\IsrcFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers exactly one global recording ISRC identity without a country or product inference', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isrc');
    $entry = Registry::resolve('global.isrc');
    expect($entry['class'])->toBe(Isrc::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['recording'])
        ->and(Registry::resolve(Isrc::class))->toBe($entry)
        ->and(Registry::idFor(Isrc::class))->toBe('global.isrc')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.isrc')
        ->and(is_a(Isrc::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Isrc::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.isrc', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Recording);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.isrc');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.isrc');
    }
});

it('preserves ISRC designation zeros and masks HTTP presentation through the generic codec', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isrc');
    $codec = new IdentifierCodec('global.isrc');
    $presenter = new IdentifierPresenter();
    // Independently constructed fields; neither prefix allocation nor an issued recording is asserted.
    foreach (['USX0A0000000', 'US-X0A-00-00000', 'ISRC US-X0A-00-00000', 'usx0a0000000'] as $input) {
        $number = $codec->parse(" \t".$input."\r\n");
        expect($number::class)->toBe(Isrc::class)->and($number->compact())->toBe('USX0A0000000')
            ->and($codec->parse($number)::class)->toBe(Isrc::class)
            ->and($presenter->present($number, 'masked'))->toBe('U**********0')
            ->and($presenter->present($number, 'canonical'))->toBe('USX0A0000000')
            ->and($presenter->present($number, IsrcFormat::Separated))->toBe('US-X0A-00-00000')
            ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                'type' => 'global.isrc', 'iso' => null, 'scheme' => 'global', 'kinds' => ['recording'],
            ]);
    }
    expect(fn () => $codec->parse(123456789012))->toThrow(InputTypeException::class);
    foreach (['getCountry', 'getOwner', 'getRightsOwner', 'getArtist', 'getTitle', 'getRecordingDate', 'getReleaseDate', 'getCopyrightDate', 'getYear', 'getAssignmentYear', 'isRegistered', 'isAssigned', 'getCheckDigit'] as $method) {
        expect(method_exists(Isrc::class, $method))->toBeFalse();
    }
});

it('retains separate ISIN and ISRC identities and existing evidence ordering on a shared structural string', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isrc');
    // Existing independently constructed ISIN DE +000+123456+control5 also has ISRC fields DE/000/12/34565.
    foreach ([Scope::global(), Scope::everything()] as $scope) {
        $matches = iterator_to_array(Stdnum::detect('DE0001234565', $scope));
        expect(array_column($matches, 'id'))->toContain(Isin::class, Isrc::class);
        $ids = array_column($matches, 'id');
        expect(array_search(Isin::class, $ids, true))->toBeLessThan(array_search(Isrc::class, $ids, true));
    }
    expect(array_column(iterator_to_array(Stdnum::detect('DE0001234565', Scope::kind(Kind::Recording))), 'id'))->toBe([Isrc::class])
        ->and(array_column(iterator_to_array(Stdnum::detect('DE0001234565', Scope::kind(Kind::Security))), 'id'))->toBe([Isin::class]);
    foreach ([['global.isrc', Isin::parse('DE0001234565')], ['global.isin', Isrc::parse('DE0001234565')]] as [$id, $wrong]) {
        expect(fn () => (new IdentifierCodec($id))->parse($wrong))->toThrow(InputTypeException::class);
    }
    expect(Isrc::parse('DE0001234565')->corroboration())->toBe([]);
});
