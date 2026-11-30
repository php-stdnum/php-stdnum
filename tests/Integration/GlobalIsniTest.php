<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Detection\Scope;
use Stdnum\Global\Isni;
use Stdnum\Global\IsniFormat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum;
use Stdnum\Verification\ExistenceVerifiable;

it('registers ISNI as exactly one global public identity without person or company classification', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isni');
    $entry = Registry::resolve('global.isni');
    expect($entry['class'])->toBe(Isni::class)->and($entry['iso'])->toBeNull()
        ->and($entry['scheme'])->toBe('global')->and(Registry::kindsOf($entry))->toBe(['public_identity'])
        ->and(Registry::resolve(Isni::class))->toBe($entry)
        ->and(Registry::idFor(Isni::class))->toBe('global.isni')
        ->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.isni')
        ->and(is_a(Isni::class, NationalVatNumber::class, true))->toBeFalse()
        ->and(is_a(Isni::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.isni', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::PublicIdentity);
    }
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.isni');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.isni');
    }
});

it('preserves ISNI zeros and terminal X with masked generic HTTP presentation and explicit canonical disclosure', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isni');
    $codec = new IdentifierCodec('global.isni');
    $presenter = new IdentifierPresenter();
    // ISO27729:2024 Annex A arithmetic illustration; no assignment claim.
    foreach (['1422458635730476', '1422 4586 3573 0476', 'ISNI 1422 4586 3573 0476'] as $input) {
        $number = $codec->parse(" \t".$input."\r\n");
        expect($number::class)->toBe(Isni::class)->and($number->compact())->toBe('1422458635730476')
            ->and($presenter->present($number, 'masked'))->toBe('1**************6')
            ->and($presenter->present($number, 'canonical'))->toBe('1422458635730476')
            ->and($presenter->present($number, IsniFormat::Separated))->toBe('1422 4586 3573 0476')
            ->and($presenter->present($number, IsniFormat::Printed))->toBe('ISNI 1422 4586 3573 0476')
            ->and($presenter->metadata($number, ['type', 'iso', 'scheme', 'kinds']))->toBe([
                'type' => 'global.isni', 'iso' => null, 'scheme' => 'global', 'kinds' => ['public_identity'],
            ]);
    }
    // Synthetic body ending1 has weighted sum2: 2+10 ==1 (mod11).
    $zero = $codec->parse('ISNI 0000 0000 0000 001x');
    expect($zero->compact())->toBe('000000000000001X')->and($presenter->present($zero, 'masked'))->toBe('0**************X')
        ->and($codec->parse($zero)->compact())->toBe('000000000000001X')
        ->and(json_encode($zero, JSON_THROW_ON_ERROR))->toBe('"000000000000001X"');
    expect(fn () => $codec->parse(1422458635730476))->toThrow(InputTypeException::class);
    foreach (['getPerson', 'getCompany', 'getGender', 'getBirthDate', 'getCountry', 'getNationality', 'getLegalForm', 'getCreationYear', 'getPseudonyms', 'isAssigned', 'isRegistered', 'toOrcid', 'toIsrc', 'toIswc', 'toLei'] as $method) {
        expect(method_exists(Isni::class, $method))->toBeFalse();
    }
});

it('keeps explicit ISNI selection independent of ORCID syntax and every existing selected native object', function (): void {
    expect(array_column(Registry::all(), 'id'))->toContain('global.isni');
    expect(array_column(iterator_to_array(Stdnum::detect('1422458635730476', Scope::kind(Kind::PublicIdentity))), 'id'))->toBe([Isni::class, \Stdnum\Global\Orcid::class]);
    $codec = new IdentifierCodec('global.isni');
    foreach (['https://orcid.org/0000-0000-0000-001X', '0000-0000-0000-001X', 'https://isni.org/isni/000000000000001X'] as $input) {
        expect($codec->check($input))->not->toBeNull();
    }
    // Numeric structural overlap proves neither ISNI nor ORCID allocation.
    expect($codec->parse('000000000000001X')->compact())->toBe('000000000000001X')
        ->and(Registry::resolve('global.orcid')['class'])->not->toBe(Isni::class);
    foreach ([\Stdnum\Global\Isrc::parse('USX0A0000000'), \Stdnum\Global\Iswc::parse('T0345246801'), \Stdnum\Global\Lei::parse('00000000000000000098')] as $wrong) {
        expect(fn () => $codec->parse($wrong))->toThrow(InputTypeException::class);
    }
});
