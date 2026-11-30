<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Isrc;
use Stdnum\Global\Iswc;
use Stdnum\Global\IswcFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers exactly one global musical work ISWC identity without recording or publication inference', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.iswc');
    $entry = Registry::resolve('global.iswc');
    expect($entry['class'])->toBe(Iswc::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['musical_work'])
        ->and(Registry::resolve(Iswc::class))->toBe($entry)
        ->and(Registry::idFor(Iswc::class))->toBe('global.iswc')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.iswc')
        ->and(is_a(Iswc::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Iswc::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.iswc', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::MusicalWork);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.iswc');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.iswc');
    }
});

it('preserves leading ISWC work zeros and masks HTTP presentation through the generic codec', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.iswc');
    $codec = new IdentifierCodec('global.iswc');
    $presenter = new IdentifierPresenter();
    // ISO structural illustration, without an allocated or registered-work claim.
    foreach (['T0345246801', 'T-034.524.680-1', 'ISWC T-034.524.680-1', 't0345246801'] as $input) {
        $number = $codec->parse(" \t".$input."\r\n");
        expect($number::class)->toBe(Iswc::class)->and($number->compact())->toBe('T0345246801')
            ->and($codec->parse($number)::class)->toBe(Iswc::class)
            ->and($presenter->present($number, 'masked'))->toBe('T*********1')
            ->and($presenter->present($number, 'canonical'))->toBe('T0345246801')
            ->and($presenter->present($number, IswcFormat::Separated))->toBe('T-034.524.680-1')
            ->and($presenter->present($number, IswcFormat::Printed))->toBe('ISWC T-034.524.680-1')
            ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                'type' => 'global.iswc', 'iso' => null, 'scheme' => 'global', 'kinds' => ['musical_work'],
            ]);
    }
    expect(fn () => $codec->parse(345246801))->toThrow(InputTypeException::class);
    foreach (['getTitle', 'getComposer', 'getAuthor', 'getRightsOwner', 'getPublisher', 'getCopyright', 'getRoyalties', 'getReleaseDate', 'getRecordings', 'getNationality', 'isRegistered', 'isAssigned', 'toIsrc', 'toIsmn'] as $method) {
        expect(method_exists(Iswc::class, $method))->toBeFalse();
    }
});

it('keeps musical work and recording selectors and selected native objects independent', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.iswc');
    expect(array_column(iterator_to_array(Stdnum::detect('T0345246801', Scope::kind(Kind::MusicalWork))), 'id'))->toBe([Iswc::class])
        ->and(array_column(iterator_to_array(Stdnum::detect('T0345246801', Scope::kind(Kind::Recording))), 'id'))->toBe([])
        ->and(array_column(iterator_to_array(Stdnum::detect('USX0A0000000', Scope::kind(Kind::Recording))), 'id'))->toBe([Isrc::class])
        ->and(array_column(iterator_to_array(Stdnum::detect('USX0A0000000', Scope::kind(Kind::MusicalWork))), 'id'))->toBe([]);
    foreach ([['global.iswc', Isrc::parse('USX0A0000000')], ['global.isrc', Iswc::parse('T0345246801')]] as [$id, $wrong]) {
        expect(fn () => (new IdentifierCodec($id))->parse($wrong))->toThrow(InputTypeException::class);
    }
    expect(Registry::kindsOf(Registry::resolve('global.isrc')))->toBe(['recording']);
});
